<?php

namespace App\Domain\Sprints\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Sprints\Models\SprintSnapshot;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * Records how much of each running sprint is left (T-502): once an hour
 * for today in the company's time zone, so the day's last reading is what
 * the burndown shows for that day. Starting and completing a sprint take
 * one too.
 */
class SprintSnapshots
{
    public function __construct(private CurrentCompany $current, private CompanyCalendar $calendar) {}

    /**
     * Every running sprint of every company.
     *
     * @return int sprints recorded
     */
    public function handle(): int
    {
        $companyIds = Sprint::query()->withoutGlobalScopes()
            ->where('status', SprintStatus::Active->value)
            ->distinct()
            ->pluck('company_id');

        $count = 0;

        Company::query()->whereIn('id', $companyIds)->orderBy('id')->each(function (Company $company) use (&$count) {
            $this->current->runAs($company, function () use (&$count) {
                Sprint::query()->where('status', SprintStatus::Active->value)->each(function (Sprint $sprint) use (&$count) {
                    $this->take($sprint);
                    $count++;
                });
            });
        });

        return $count;
    }

    /**
     * Today's reading for one sprint, replacing an earlier one of today.
     */
    public function take(Sprint $sprint): SprintSnapshot
    {
        $day = $this->calendar->today()->toDateString();
        // By date, not by the stored text: SQLite keeps a time on dates.
        $snapshot = SprintSnapshot::query()->where('sprint_id', $sprint->id)->whereDate('day', $day)->first()
            ?? new SprintSnapshot(['company_id' => $sprint->company_id, 'sprint_id' => $sprint->id, 'day' => $day]);

        $snapshot->fill($this->measure($sprint))->save();

        return $snapshot;
    }

    /**
     * The sprint's top-level tasks now: all of them, and the open ones.
     *
     * @return array{total_points: int, remaining_points: int, total_tasks: int, remaining_tasks: int}
     */
    public function measure(Sprint $sprint): array
    {
        $tasks = Task::query()
            ->where('sprint_id', $sprint->id)
            ->whereNull('parent_id')
            ->toBase()
            ->get(['story_points', 'completed_at']);

        $open = $tasks->whereNull('completed_at');

        return [
            'total_points' => (int) $tasks->sum('story_points'),
            'remaining_points' => (int) $open->sum('story_points'),
            'total_tasks' => $tasks->count(),
            'remaining_tasks' => $open->count(),
        ];
    }
}
