<?php

namespace App\Http\Requests\Collaboration;

use App\Http\Requests\Files\FileRules;
use App\Rules\FileSizeLimit;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * What a comment may hold (T-401), for the web app and the API.
 */
class CommentRules
{
    /**
     * @return array<string, mixed>
     */
    public static function store(): array
    {
        return [
            ...self::update(),
            'internal' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:'.FileRules::MAX_FILES, FileSizeLimit::forCurrentCompany()],
            'files.*' => ['file'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function update(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:10000'],
            'mention_ids' => ['nullable', 'array', 'max:50'],
            'mention_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<int, UploadedFile>
     */
    public static function files(Request $request): array
    {
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter((array) $request->file('files', []), fn ($f) => $f instanceof UploadedFile));

        return $files;
    }
}
