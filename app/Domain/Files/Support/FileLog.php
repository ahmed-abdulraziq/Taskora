<?php

namespace App\Domain\Files\Support;

use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileActivity;
use App\Domain\Files\Models\Folder;
use App\Models\User;

/**
 * Writes the file access log (T-409): who opened, downloaded, changed or
 * shared which file or folder, and when.
 */
class FileLog
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function record(?User $user, FileAction $action, Folder|File $item, array $data = [], ?string $email = null): FileActivity
    {
        return FileActivity::withoutGlobalScopes()->create([
            'company_id' => $item->company_id,
            'user_id' => $user?->id,
            'email' => $email,
            'action' => $action,
            'subject_type' => $item->getMorphClass(),
            'subject_id' => $item->id,
            'folder_id' => $item instanceof File ? $item->folder_id : $item->id,
            'subject_name' => $item->name,
            'data' => $data ?: null,
            'ip' => request()?->ip(),
        ]);
    }
}
