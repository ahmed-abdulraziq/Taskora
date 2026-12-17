<?php

namespace App\Domain\Companies\Support;

use App\Domain\Companies\Models\Company;
use Closure;

/**
 * Job middleware: runs a queued job inside the company it was dispatched
 * for. The job keeps the company id; if that company is gone (deleted), the
 * job is dropped instead of running without a company.
 *
 * Usage in a job: public function middleware(): array
 * { return [new ScopedToCompany($this->companyId)]; }
 */
class ScopedToCompany
{
    public function __construct(public int $companyId) {}

    public function handle(object $job, Closure $next): mixed
    {
        $company = Company::find($this->companyId);

        if (! $company) {
            if (method_exists($job, 'delete')) {
                $job->delete();
            }

            return null;
        }

        return app(CurrentCompany::class)->runAs($company, fn () => $next($job));
    }
}
