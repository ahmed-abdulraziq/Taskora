<?php

namespace App\Domain\Files\Support;

use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;

/**
 * Links into the Files page, for emails and notifications.
 */
class FileLinks
{
    public static function item(string $companySlug, Folder|File $item): string
    {
        $query = $item instanceof Folder
            ? ['folder' => $item->id]
            : ['folder' => $item->folder_id, 'file' => $item->id];

        return url($companySlug.'/files').'?'.http_build_query($query);
    }

    public static function shared(string $token): string
    {
        return route('files.shared.show', ['token' => $token]);
    }
}
