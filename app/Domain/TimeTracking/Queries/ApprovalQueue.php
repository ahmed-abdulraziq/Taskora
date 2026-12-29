<?php

namespace App\Domain\TimeTracking\Queries;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The weeks a reviewer has to look at: submitted weeks of the people they
 * review (everyone, for admins), and the ones they reviewed lately.
 */
class ApprovalQueue
{
    public function __construct(private Approvers $approvers, private CurrentCompany $current) {}

    /**
     * @return Collection<int, Timesheet>
     */
    public function pending(User $reviewer): Collection
    {
        return $this->decorate($this->scope($reviewer)
            ->where('status', TimesheetStatus::Submitted)
            ->orderBy('week_start')
            ->orderBy('submitted_at')
            ->limit(200)
            ->get());
    }

    /**
     * @return Collection<int, Timesheet>
     */
    public function recent(User $reviewer): Collection
    {
        return $this->decorate($this->scope($reviewer)
            ->whereIn('status', [TimesheetStatus::Approved, TimesheetStatus::Rejected])
            ->where('reviewed_at', '>=', now()->subDays(30))
            ->orderByDesc('reviewed_at')
            ->limit(50)
            ->get());
    }

    public function pendingCount(User $reviewer): int
    {
        if (! $this->approvers->reviewsAnyone($reviewer)) {
            return 0;
        }

        return $this->scope($reviewer)->where('status', TimesheetStatus::Submitted)->count();
    }

    /**
     * @return Builder<Timesheet>
     */
    private function scope(User $reviewer): Builder
    {
        $query = Timesheet::query();

        if (! $this->approvers->managesAll()) {
            return $query->whereIn('user_id', $this->approvers->reportsOf($reviewer) ?: [0]);
        }

        // Admins review everyone but themselves; an Owner may approve
        // their own week.
        if ($this->current->membership()?->role !== CompanyRole::Owner) {
            $query->where('user_id', '!=', $reviewer->id);
        }

        return $query;
    }

    /**
     * Adds the person's job title and department, and the billable share.
     *
     * @param  Collection<int, Timesheet>  $timesheets
     * @return Collection<int, Timesheet>
     */
    private function decorate(Collection $timesheets): Collection
    {
        $timesheets->load(['user:id,name,avatar_url', 'reviewer:id,name']);

        $members = DB::table('company_user')
            ->leftJoin('departments', 'departments.id', '=', 'company_user.department_id')
            ->where('company_user.company_id', $this->current->id())
            ->whereIn('company_user.user_id', $timesheets->pluck('user_id')->unique())
            ->get(['company_user.user_id', 'company_user.job_title', 'departments.name as department'])
            ->keyBy('user_id');

        $billable = $this->billableByDay($timesheets);

        foreach ($timesheets as $timesheet) {
            $member = $members->get($timesheet->user_id);
            $timesheet->user->setAttribute('job_title', $member->job_title ?? null);
            $timesheet->user->setAttribute('department_name', $member->department ?? null);

            $start = $timesheet->week_start->toDateString();
            $end = $timesheet->week_start->addDays(7)->toDateString();
            $seconds = 0;

            foreach ($billable[$timesheet->user_id] ?? [] as $day => $daySeconds) {
                if ($day >= $start && $day < $end) {
                    $seconds += $daySeconds;
                }
            }

            $timesheet->setAttribute('billable_seconds', $seconds);
        }

        return $timesheets;
    }

    /**
     * Billable time per person and day over all the weeks shown, in one
     * query rather than one per week (T-415).
     *
     * @param  Collection<int, Timesheet>  $timesheets
     * @return array<int, array<string, int>> user id => Y-m-d => seconds
     */
    private function billableByDay(Collection $timesheets): array
    {
        if ($timesheets->isEmpty()) {
            return [];
        }

        $from = (string) $timesheets->min(fn (Timesheet $t) => $t->week_start->toDateString());
        $to = (string) $timesheets->max(fn (Timesheet $t) => $t->week_start->addDays(7)->toDateString());

        $rows = TimeEntry::query()
            ->whereIn('user_id', $timesheets->pluck('user_id')->unique()->values()->all())
            ->where('billable', true)
            ->where('spent_on', '>=', $from)
            ->where('spent_on', '<', $to)
            ->groupBy('user_id', 'spent_on')
            ->selectRaw('user_id, spent_on, sum(duration_seconds) as seconds')
            ->toBase()
            ->get();

        $days = [];

        foreach ($rows as $row) {
            $day = substr((string) $row->spent_on, 0, 10);
            $days[(int) $row->user_id][$day] = ($days[(int) $row->user_id][$day] ?? 0) + (int) $row->seconds;
        }

        return $days;
    }
}
