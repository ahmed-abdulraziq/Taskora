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
use App\Domain\Files\Support\VirusScan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Puts an uploaded file in a folder (T-406). A file with the same name in
 * the same folder gets a new version instead of a second copy. The size
 * and the company's storage are checked against its plan, and the file is
 * scanned for viruses when ClamAV is set up.
 */
class UploadFile
{
    public function __construct(
        private FileAccess $access,
        private UsageLimits $limits,
        private FileStorage $storage,
        private FileLog $log,
        private VirusScan $scan,
    ) {}

    /**
     * A file sent with a chat message. Whoever may write in the chat may
     * attach to it, whatever their access to the folder it is kept in, and
     * it never takes the place of another message's file: pasted and phone
     * pictures often have the same name.
     */
    public function attach(Folder $folder, User $user, UploadedFile $upload): File
    {
        return $this->store($folder, $user, $upload, null, attached: true);
    }

    public function handle(Folder $folder, User $user, UploadedFile $upload, ?int $taskId = null): File
    {
        return $this->store($folder, $user, $upload, $taskId, attached: false);
    }

    private function store(Folder $folder, User $user, UploadedFile $upload, ?int $taskId, bool $attached): File
    {
        if ($folder->trashed()) {
            throw ValidationException::withMessages(['folder_id' => __('files.errors.in_trash')]);
        }

        if (! $attached && ! $this->access->can($user, $folder, AccessLevel::Edit)) {
            throw new AuthorizationException;
        }

        $name = FileNames::clean($upload->getClientOriginalName(), 'file');
        $size = (int) $upload->getSize();
        $this->limits->ensureCanStore(Company::query()->findOrFail($folder->company_id), $size);
        $this->scan->check($upload);

        if ($attached) {
            $name = $this->freeName($folder, $name);
        }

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

        try {
            $stored = $this->storage->put($file, $upload);
        } catch (Throwable $e) {
            if (! $existing) {
                $file->forceDelete();
            }

            throw $e;
        }

        try {
            DB::transaction(function () use ($file, $user, $upload, $size, $stored) {
                // Uploads to one company take turns from here to the new
                // version, so two at once can't both fit in the space that
                // was left for one (H9).
                $company = Company::query()->lockForUpdate()->findOrFail($file->company_id);
                $this->limits->ensureCanStore($company, $size);

                if (! $this->storage->knows($stored['disk'])) {
                    throw ValidationException::withMessages(['file' => __('storage.changed')]);
                }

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
            $this->storage->forget($stored['disk'], $stored['path']);

            if (! $existing) {
                $file->forceDelete();
            }

            throw $e;
        }

        $this->log->record($user, $existing ? FileAction::NewVersion : FileAction::Uploaded, $file, ['size' => $size]);

        return $file->refresh();
    }

    /**
     * "photo.jpg", or "photo (2).jpg" when the folder has one already.
     */
    private function freeName(Folder $folder, string $name): string
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = pathinfo($name, PATHINFO_FILENAME);
        $free = $name;

        for ($i = 2; File::query()->where('folder_id', $folder->id)->where('name', $free)->exists(); $i++) {
            $free = $base.' ('.$i.')'.($extension !== '' ? '.'.$extension : '');
        }

        return $free;
    }
}
