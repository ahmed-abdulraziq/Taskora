<?php

namespace App\Domain\Files\Actions;

use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FileLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deleting moves a file or folder to the trash, where it stays for 30 days
 * (config taskora.files.trash_days) before PurgeItem removes it for good.
 * A folder goes with everything inside it, all stamped with the same time,
 * so restoring it brings back exactly what was deleted with it.
 */
class TrashItem
{
    public function __construct(private FileAccess $access, private FileLog $log) {}

    public function trash(Folder|File $item, User $user): void
    {
        if ($item instanceof Folder && $item->isRoot()) {
            throw ValidationException::withMessages(['folder' => __('files.errors.root_fixed')]);
        }

        if ($item->trashed()) {
            return;
        }

        $at = now();

        DB::transaction(function () use ($item, $at) {
            if ($item instanceof Folder) {
                $ids = Folder::query()->subtreeOf($item)->pluck('id');
                File::query()->whereIn('folder_id', $ids)->update(['deleted_at' => $at]);
                Folder::query()->whereIn('id', $ids)->update(['deleted_at' => $at]);
            } else {
                $item->forceFill(['deleted_at' => $at])->save();
            }
        });

        $this->access->flush();
        $this->log->record($user, FileAction::Deleted, $item);
    }

    public function restore(Folder|File $item, User $user): void
    {
        if (! $item->trashed()) {
            return;
        }

        $parent = $item instanceof Folder ? $item->parent : $item->folder;

        if ($parent?->trashed()) {
            throw ValidationException::withMessages(['item' => __('files.errors.parent_in_trash', ['name' => $parent->name])]);
        }

        $item instanceof Folder
            ? EnsureUniqueName::folder($parent, $item->name, $item->id)
            : EnsureUniqueName::file($parent, $item->name, $item->id);

        $at = $item->deleted_at;

        DB::transaction(function () use ($item, $at) {
            if ($item instanceof Folder) {
                $ids = Folder::onlyTrashed()->subtreeOf($item)->where('deleted_at', $at)->pluck('id');
                File::onlyTrashed()->whereIn('folder_id', $ids)->where('deleted_at', $at)->update(['deleted_at' => null]);
                Folder::onlyTrashed()->whereIn('id', $ids)->update(['deleted_at' => null]);
            } else {
                $item->forceFill(['deleted_at' => null])->save();
            }
        });

        $this->access->flush();
        $this->log->record($user, FileAction::Restored, $item);
    }
}
