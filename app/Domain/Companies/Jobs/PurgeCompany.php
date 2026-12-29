<?php

namespace App\Domain\Companies\Jobs;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Tasks\Models\Task;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a deleted company's files from every platform disk they're on, its
 * exports and logo, then the company row, which takes every row it owns
 * with it (H16).
 */
class PurgeCompany implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** A big company on a bucket has many files to delete. */
    public int $timeout = 1800;

    public function __construct(public int $companyId) {}

    public function handle(FileStorage $storage): void
    {
        $company = Company::withTrashed()->find($this->companyId);

        if (! $company) {
            return;
        }

        // Every stored version lives under companies/{id}/ on its disk.
        $disks = FileVersion::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->distinct()
            ->pluck('disk')
            ->push($storage->diskName())
            ->unique()
            // What is in the company's own storage is theirs, and stays.
            ->reject(fn ($disk) => StorageConnection::isCompanyDisk((string) $disk));

        foreach ($disks as $disk) {
            Storage::disk((string) $disk)->deleteDirectory('companies/'.$company->id);
        }

        $storage->disk()->deleteDirectory('exports/'.$company->id);

        if ($company->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
        }

        // Tasks point at their statuses without a cascade, so they go first,
        // subtasks before their parents.
        Task::withoutGlobalScopes()->where('company_id', $company->id)->whereNotNull('parent_id')->delete();
        Task::withoutGlobalScopes()->where('company_id', $company->id)->delete();

        $company->forceDelete();
    }
}
