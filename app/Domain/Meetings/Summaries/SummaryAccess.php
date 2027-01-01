<?php

namespace App\Domain\Meetings\Summaries;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Enums\SummaryStatus;
use App\Domain\Meetings\Models\MeetingSummary;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * Whether a company's meetings can be summarized: the server has a key,
 * the company turned it on (the text goes to Anthropic), and it has some
 * left this month.
 */
class SummaryAccess
{
    public const SETTING = 'meetings_summaries';

    public function __construct(private CompanyCalendar $calendar) {}

    public function available(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function on(Company $company): bool
    {
        return $this->available() && ($company->settings[self::SETTING] ?? false) === true;
    }

    public function turn(Company $company, User $actor, bool $on): void
    {
        if (($company->settings[self::SETTING] ?? false) === $on) {
            return;
        }

        $company->settings = [...($company->settings ?? []), self::SETTING => $on];
        $company->save();
        AuditLog::record($actor, $on ? 'company.summaries_on' : 'company.summaries_off', $company);
    }

    /**
     * Ones that failed don't count.
     */
    public function left(): int
    {
        $used = MeetingSummary::query()
            ->where('created_at', '>=', $this->calendar->today()->startOfMonth()->utc())
            ->where('status', '!=', SummaryStatus::Failed)
            ->count();

        return max(0, (int) config('services.anthropic.summaries_per_month') - $used);
    }
}
