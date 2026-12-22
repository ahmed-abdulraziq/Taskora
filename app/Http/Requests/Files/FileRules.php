<?php

namespace App\Http\Requests\Files;

use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileType;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Rules\FileSizeLimit;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the web and API file controllers, and the lookup of
 * a folder or file by type and id (trashed ones too, for the trash).
 */
class FileRules
{
    /** Most files in one upload request. */
    public const MAX_FILES = 20;

    /**
     * @return array<string, mixed>
     */
    public static function upload(bool $many = true): array
    {
        return $many
            ? ['files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES, FileSizeLimit::forCurrentCompany()], 'files.*' => ['required', 'file']]
            : ['file' => ['required', 'file', FileSizeLimit::forCurrentCompany()]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function share(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'required_without:email'],
            'email' => ['nullable', 'email:rfc', 'max:255', 'required_without:user_id'],
            'level' => ['required', Rule::enum(AccessLevel::class)],
            'expires_at' => ['nullable', 'date', 'after_or_equal:today'],
            'allow_download' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function browse(): array
    {
        return [
            'folder' => ['nullable', 'integer'],
            'file' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(FileType::values())],
            'view' => ['nullable', Rule::in(['trash', 'shared'])],
            'info' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function request(): array
    {
        return [
            'level' => ['required', Rule::enum(AccessLevel::class)],
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function find(string $type, int $id, bool $withTrashed = false): Folder|File
    {
        $model = match ($type) {
            Folder::MORPH => Folder::query(),
            File::MORPH => File::query(),
            default => abort(404),
        };

        /** @var Folder|File */
        return $model->when($withTrashed, fn ($q) => $q->withTrashed())->findOrFail($id);
    }
}
