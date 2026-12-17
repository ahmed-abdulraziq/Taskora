<?php

namespace App\Domain\Files\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileNames;
use App\Domain\Files\Support\FileStorage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Puts an uploaded file in a folder (T-406). A file with the same name in
 * the same folder gets a new version instead of a second copy. The size
 * and the company's storage are checked against its plan.
 */
class UploadFile
{
    public function __construct(
        private FileAccess $access,
        private UsageLimits $limits,
        private FileStorage $storage,
        private FileLog $log,
    ) {}

    public function handle(Folder $folder, User $user, UploadedFile $upload, ?int $taskId = null): File
    {
        if ($folder->trashed()) {
            throw ValidationException::withMessages(['folder_id' => __('files.errors.in_trash')]);
        }

        if (! $this->access->can($user, $folder, AccessLevel::Edit)) {
            throw new AuthorizationException;
        }

        $name = FileNames::clean($upload->getClientOriginalName(), 'file');
        $size = (int) $upload->getSize();
        $this->limits->ensureCanStore(Company::query()->findOrFail($folder->company_id), $size);

        $existing = File::query()->where('folder_id', $folder->id)->where('name', $name)->first();

        if ($existing && ! $this->access->can($user, $existing, AccessLevel::Edit)) {
            throw ValidationException::withMessages(['file' => __('files.errors.name_taken')]);
        }

        $file = $existing ?? File::create([
            'company_id' => $folder->company_id,
            'folder_id' => $folder->id,
            'name' => $name,
            'extension' => FileNames::extension($name),
            'task_id' => $taskId ?? $folder->task_id,
            'uploaded_by' => $user->id,
        ]);

        $stored = $this->storage->put($file, $upload);

        try {
            DB::transaction(function () use ($file, $user, $upload, $size, $stored) {
                $version = FileVersion::create([
                    'company_id' => $file->company_id,
                    'file_id' => $file->id,
                    'number' => (int) FileVersion::query()->where('file_id', $file->id)->max('number') + 1,
                    'disk' => $stored['disk'],
                    'path' => $stored['path'],
                    'size' => $size,
                    'mime_type' => $upload->getMimeType(),
                    'uploaded_by' => $user->id,
                ]);

                $file->forceFill([
                    'current_version_id' => $version->id,
                    'size' => $size,
                    'mime_type' => $version->mime_type,
                ])->save();
            });
        } catch (Throwable $e) {
            $this->storage->disk($stored['disk'])->delete($stored['path']);

            if (! $existing) {
                $file->forceDelete();
            }

            throw $e;
        }

        $this->log->record($user, $existing ? FileAction::NewVersion : FileAction::Uploaded, $file, ['size' => $size]);

        return $file->refresh();
    }
}
