<?php

namespace App\Domain\Files\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cleans the names people give files and folders: no slashes or control
 * characters, no leading dots, at most 200 characters, Arabic kept as is.
 */
class FileNames
{
    public static function clean(string $name, string $field = 'name'): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $name = ltrim($name, '. ');

        if ($name === '') {
            throw ValidationException::withMessages([$field => __('files.errors.bad_name')]);
        }

        if (mb_strlen($name) > 200) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $name = Str::limit(pathinfo($name, PATHINFO_FILENAME), 190, '').($extension !== '' ? '.'.$extension : '');
        }

        return $name;
    }

    public static function extension(string $name): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return $extension !== '' && mb_strlen($extension) <= 20 ? $extension : null;
    }
}
