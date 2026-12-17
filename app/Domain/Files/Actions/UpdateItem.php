<?php

namespace App\Domain\Files\Actions;

use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileNames;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renames or moves a folder or file. Moving needs Edit on both ends, and a
 * folder can't move into itself. Root folders keep their place and name.
 */
class UpdateItem
{
    public function __construct(private FileAccess $access, private FileLog $log) {}

    public function rename(Folder|File $item, User $user, string $name): void
    {
        $this->ensureMovable($item);
        $name = FileNames::clean($name);

        if ($name === $item->name) {
            return;
        }

        $parent = $this->parentOf($item);

        $item instanceof Folder
            ? EnsureUniqueName::folder($parent, $name, $item->id)
            : EnsureUniqueName::file($parent, $name, $item->id);

        $old = $item->name;
        $item->name = $name;

        if ($item instanceof File) {
            $item->extension = FileNames::extension($name);
        }

        $item->save();
        $this->log->record($user, FileAction::Renamed, $item, ['from' => $old, 'to' => $name]);
    }

    public function move(Folder|File $item, User $user, Folder $target): void
    {
        $this->ensureMovable($item);

        if ($target->trashed() || $target->company_id !== $item->company_id) {
            throw ValidationException::withMessages(['folder_id' => __('files.errors.bad_target')]);
        }

        if (! $this->access->can($user, $target, AccessLevel::Edit)) {
            throw new AuthorizationException;
        }

        $from = $this->parentOf($item);

        if ($from->id === $target->id) {
            return;
        }

        if ($item instanceof Folder) {
            if ($target->isInside($item)) {
                throw ValidationException::withMessages(['folder_id' => __('files.errors.into_itself')]);
            }

            EnsureUniqueName::folder($target, $item->name, $item->id);

            DB::transaction(function () use ($item, $target) {
                $oldPath = $item->path;
                $newPath = $target->path.$item->id.'/';

                $item->forceFill(['parent_id' => $target->id])->save();

                Folder::withTrashed()
                    ->where('path', 'like', $oldPath.'%')
                    ->get(['id', 'path'])
                    ->each(fn (Folder $f) => $f->forceFill(['path' => $newPath.substr($f->path, strlen($oldPath))])->saveQuietly());
            });
        } else {
            EnsureUniqueName::file($target, $item->name, $item->id);
            $item->forceFill(['folder_id' => $target->id])->save();
        }

        $this->access->flush();
        $this->log->record($user, FileAction::Moved, $item, ['from' => $from->id, 'to' => $target->id]);
    }

    private function ensureMovable(Folder|File $item): void
    {
        if ($item instanceof Folder && $item->isRoot()) {
            throw ValidationException::withMessages(['name' => __('files.errors.root_fixed')]);
        }

        if ($item->trashed()) {
            throw ValidationException::withMessages(['name' => __('files.errors.in_trash')]);
        }
    }

    private function parentOf(Folder|File $item): Folder
    {
        return $item instanceof Folder ? $item->parent : $item->folder;
    }
}
