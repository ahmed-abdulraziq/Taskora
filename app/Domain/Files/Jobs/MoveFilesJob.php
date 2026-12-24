<?php

namespace App\Domain\Files\Jobs;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Actions\MoveCompanyFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * One batch of moving a company's files to where its new ones go; queues
 * the next until none are left.
 */
class MoveFilesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Time for the last file of a batch to finish. */
    public int $timeout = 900;

    public function __construct(public int $companyId) {}

    public function handle(MoveCompanyFiles $move): void
    {
        $company = Company::query()->find($this->companyId);

        if ($company && $move->batch($company)) {
            self::dispatch($this->companyId);
        }
    }

    public function failed(?Throwable $e): void
    {
        Cache::forget(MoveCompanyFiles::key($this->companyId));
    }
}
