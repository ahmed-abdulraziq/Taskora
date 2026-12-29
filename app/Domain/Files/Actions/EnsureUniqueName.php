<?php

namespace App\Domain\Files\Actions;

use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use Illuminate\Validation\ValidationException;

/**
 * Two folders, or two files, in one folder can't share a name.
 */
class EnsureUniqueName
{
    public static function folder(Folder $parent, string $name, ?int $except = null): void
    {
        $taken = Folder::query()
            ->where('parent_id', $parent->id)
            ->where('name', $name)
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('files.errors.name_taken')]);
        }
    }

    public static function file(Folder $folder, string $name, ?int $except = null): void
    {
        $taken = File::query()
            ->where('folder_id', $folder->id)
            ->where('name', $name)
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('files.errors.name_taken')]);
        }
    }
}
