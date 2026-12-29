<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Enums\TimeEntrySource;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Domain\TimeTracking\Support\TimesheetLock;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Starts the user's timer on a task. A person has one timer: starting a
 * new one stops the one that runs, in whatever company it runs.
 */
class StartTimer
{
    public function __construct(
        private StopTimer $stop,
        private CompanyCalendar $calendar,
        private TimesheetLock $lock,
        private CurrentCompany $current,
    ) {}

    /**
     * @param  bool|null  $billable  null: billable when the task's project is (T-508)
     */
    public function handle(User $user, Task $task, ?string $note = null, ?bool $billable = null): TimeEntry
    {
        $billable ??= (bool) $task->project->billable;
        $today = $this->calendar->today();
        $this->lock->assertOpen($user->id, $today, 'task_id');

        return DB::transaction(function () use ($user, $task, $note, $billable, $today) {
            $this->stopRunningEverywhere($user);

            return TimeEntry::query()->create([
                'user_id' => $user->id,
                'project_id' => $task->project_id,
                'task_id' => $task->id,
                'spent_on' => $today->toDateString(),
                'started_at' => now(),
                'running_user_id' => $user->id,
                'source' => TimeEntrySource::Timer,
                'note' => $note,
                'billable' => $billable,
            ]);
        });
    }

    private function stopRunningEverywhere(User $user): void
    {
        $running = TimeEntry::withoutGlobalScopes()->where('running_user_id', $user->id)->get();

        foreach ($running as $entry) {
            $company = Company::query()->find($entry->company_id);

            if ($company && $company->id !== $this->current->id()) {
                $this->current->runAs($company, fn () => $this->stop->stopEntry($entry));
            } else {
                $this->stop->stopEntry($entry);
            }
        }
    }
}
