<?php

namespace App\Domain\Files\Actions;

use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Support\FileLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Brings back an older version as the newest one. The old bytes are
 * reused, not copied, so it costs no storage.
 */
class RestoreVersion
{
    public function __construct(private FileLog $log) {}

    public function handle(File $file, FileVersion $version, User $user): FileVersion
    {
        if ($version->file_id !== $file->id) {
            throw ValidationException::withMessages(['version' => __('files.errors.unknown_version')]);
        }

        if ($file->current_version_id === $version->id) {
            return $version;
        }

        $restored = DB::transaction(function () use ($file, $version, $user) {
            $copy = FileVersion::create([
                'company_id' => $file->company_id,
                'file_id' => $file->id,
                'number' => (int) FileVersion::query()->where('file_id', $file->id)->max('number') + 1,
                'disk' => $version->disk,
                'path' => $version->path,
                'size' => $version->size,
                'mime_type' => $version->mime_type,
                'copy_of_id' => $version->copy_of_id ?? $version->id,
                'uploaded_by' => $user->id,
            ]);

            $file->forceFill([
                'current_version_id' => $copy->id,
                'size' => $copy->size,
                'mime_type' => $copy->mime_type,
            ])->save();

            return $copy;
        });

        $this->log->record($user, FileAction::VersionRestored, $file, ['number' => $version->number]);

        return $restored;
    }
}
