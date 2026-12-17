<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Notifications\TimesheetReminder;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * On each company's last work day of the week, from the afternoon on,
 * reminds the members who haven't submitted that week. Once per person
 * and week. Runs hourly from the scheduler, so every time zone gets its
 * reminder on its own day.
 */
class RemindTimesheets
{
    public const FROM_HOUR = 14;

    public function __construct(private CurrentCompany $current, private CompanyCalendar $calendar) {}

    public function handle(): int
    {
        $sent = 0;

        Company::query()->orderBy('id')->chunkById(100, function ($companies) use (&$sent) {
            foreach ($companies as $company) {
                $sent += $this->current->runAs($company, fn () => $this->remindIn($company));
            }
        });

        return $sent;
    }

    private function remindIn(Company $company): int
    {
        $now = $this->calendar->now();
        $weekStart = $this->calendar->weekStart($now);

        if ($now->hour < self::FROM_HOUR || $this->calendar->lastWorkDay($weekStart)->toDateString() !== $now->toDateString()) {
            return 0;
        }

        $done = Timesheet::query()
            ->whereDate('week_start', $weekStart->toDateString())
            ->where(fn ($q) => $q->whereIn('status', [TimesheetStatus::Submitted, TimesheetStatus::Approved])->orWhereNotNull('reminded_at'))
            ->pluck('user_id');

        $users = User::query()
            ->whereHas('memberships', fn ($q) => $q->where('company_id', $company->id)
                ->where('status', MemberStatus::Active)
                ->where('role', '!=', CompanyRole::Guest))
            ->whereNotIn('id', $done)
            ->get();

        foreach ($users as $user) {
            $timesheet = Timesheet::forWeek($user->id, $weekStart->toDateString());
            $timesheet->reminded_at = now();
            $timesheet->save();

            $user->notify((new TimesheetReminder($company->name, $company->slug, $weekStart->toDateString()))->locale($user->locale ?? $company->locale));
        }

        return $users->count();
    }
}
