<?php

namespace App\Domain\Reports\Jobs;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Reports\Notifications\ReportReady;
use App\Domain\Reports\Queries\CompanyReport;
use App\Domain\Reports\Support\ReportExport;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Builds a large report export in the background and emails the person
 * who asked for it a link, good for two days (T-507). The report is run
 * again as that person, with what they may see when the job runs.
 */
class ExportReport implements ShouldQueue
{
    use Queueable;

    public const LINK_HOURS = 48;

    public int $tries = 1;

    public int $timeout = 900;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        public int $companyId,
        public int $userId,
        public array $filters,
        public string $tab,
        public string $format,
        public string $locale,
    ) {}

    public function handle(CurrentCompany $current, CompanyReport $reports, ReportExport $export, FileStorage $storage): void
    {
        $company = Company::query()->find($this->companyId);
        $user = User::query()->find($this->userId);
        $membership = $company && $user ? $company->activeMembershipFor($user) : null;

        if (! $company || ! $user || ! $membership) {
            return;
        }

        // A sync queue runs this inside a request: put its company back after.
        [$previous, $previousCompany, $previousMembership] = [App::getLocale(), $current->get(), $current->membership()];
        App::setLocale($this->locale);
        $current->set($company, $membership);

        try {
            if (! $current->can(CompanyPermission::ViewReports)) {
                return;
            }

            $report = $reports->run($user, $this->filters);
            $file = Str::uuid()->toString().'.'.$this->format;
            $storage->disk()->put(self::path($company->id, $user->id, $file), $export->build($report, $this->tab, $this->format, $company, $user));

            $link = URL::temporarySignedRoute('reports.exports.download', now()->addHours(self::LINK_HOURS), [
                'company' => $company->slug,
                'report' => $file,
                'name' => $export->fileName($company, $report, $this->tab, $this->format),
            ]);

            $period = __('reports.period', [
                'from' => $export->date($report['filters']['from']),
                'to' => $export->date($report['filters']['to']),
            ]);

            $user->notify((new ReportReady($period, $link))->locale($this->locale));
        } finally {
            $previousCompany ? $current->set($previousCompany, $previousMembership) : $current->clear();
            App::setLocale($previous);
        }
    }

    /**
     * Where a person's export is kept. The company's exports folder is
     * emptied after LINK_HOURS by companies:prune-exports.
     */
    public static function path(int $companyId, int $userId, string $file): string
    {
        return 'exports/'.$companyId.'/reports/'.$userId.'/'.$file;
    }
}
