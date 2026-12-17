<?php

namespace App\Domain\Files\Actions;

use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileNames;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CreateFolder
{
    public function __construct(private FileLog $log) {}

    public function handle(Folder $parent, User $user, string $name): Folder
    {
        if ($parent->trashed()) {
            throw ValidationException::withMessages(['parent_id' => __('files.errors.in_trash')]);
        }

        $name = FileNames::clean($name);
        EnsureUniqueName::folder($parent, $name);

        $folder = Folder::create([
            'company_id' => $parent->company_id,
            'parent_id' => $parent->id,
            'kind' => FolderKind::Folder,
            'name' => $name,
            'created_by' => $user->id,
        ]);

        $this->log->record($user, FileAction::Created, $folder);

        return $folder->refresh();
    }
}
