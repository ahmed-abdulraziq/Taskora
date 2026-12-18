<?php

namespace App\Domain\Files\Policies;

use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Models\User;

/**
 * One policy for folders and files, used by the web app, the API and the
 * download links. The rules themselves are in FileAccess.
 */
class FileItemPolicy
{
    public function __construct(private FileAccess $access) {}

    public function view(User $user, Folder|File $item): bool
    {
        return $this->access->levelFor($user, $item) !== null;
    }

    public function download(User $user, Folder|File $item): bool
    {
        return $this->access->canDownload($user, $item);
    }

    public function comment(User $user, Folder|File $item): bool
    {
        return $this->access->can($user, $item, AccessLevel::Comment);
    }

    /**
     * Upload, add versions, rename, move, make folders.
     */
    public function update(User $user, Folder|File $item): bool
    {
        return $this->access->can($user, $item, AccessLevel::Edit);
    }

    /**
     * Share, restrict, delete and restore.
     */
    public function manage(User $user, Folder|File $item): bool
    {
        return $this->access->can($user, $item, AccessLevel::Manage);
    }
}
