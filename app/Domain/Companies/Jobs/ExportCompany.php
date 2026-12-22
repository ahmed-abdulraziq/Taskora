<?php

namespace App\Domain\Companies\Jobs;

use App\Domain\Companies\Actions\ExportCompanyData;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Notifications\CompanyExportReady;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\URL;

/**
 * Builds a company's export in the background and emails the Owner who
 * asked a link to it, good for two days (H16).
 */
class ExportCompany implements ShouldQueue
{
    use Queueable;

    public const LINK_HOURS = 48;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $companyId, public int $userId) {}

    public function handle(ExportCompanyData $export): void
    {
        $company = Company::query()->find($this->companyId);
        $user = User::query()->find($this->userId);

        if (! $company || ! $user) {
            return;
        }

        $path = $export->handle($company);
        $link = URL::temporarySignedRoute('company.exports.download', now()->addHours(self::LINK_HOURS), [
            'company' => $company->slug,
            'export' => basename($path, '.zip'),
        ]);

        $user->notify((new CompanyExportReady($company->name, $link))->locale($user->locale ?? $company->locale));
    }
}
