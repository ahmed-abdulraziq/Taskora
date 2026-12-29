<?php

namespace App\Http\Controllers\Calendar;

use App\Domain\Calendar\Queries\CalendarFeed;
use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\LeaveDays;
use App\Domain\Meetings\Queries\MeetingFormOptions;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Presenters\TaskDrawer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Calendar (T-303): a month or a week of meetings, task dates and
 * milestones, filtered by project, with Add Schedule (T-301).
 */
class CalendarController extends Controller
{
    public function index(
        Request $request,
        Company $company,
        CompanyCalendar $calendar,
        CalendarFeed $feed,
        MeetingFormOptions $options,
        ProjectAccess $access,
        WorkHours $hours,
        TaskDrawer $drawer,
        Erp $erp,
        LeaveDays $leave,
        CurrentCompany $current,
    ): Response {
        $user = $request->user();
        $filters = $request->validate([
            'view' => ['nullable', Rule::in(['month', 'week'])],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'project' => ['nullable', 'integer'],
            'mine' => ['nullable', 'boolean'],
        ]);

        $view = $filters['view'] ?? 'month';
        $today = $calendar->today();
        $date = isset($filters['date']) ? $calendar->date($filters['date']) : $calendar->date($today);
        [$from, $to] = $this->range($calendar, $view, $date);

        $project = isset($filters['project'])
            ? $access->visibleProjects($user)->whereKey((int) $filters['project'])->first()
            : null;
        $mine = (bool) ($filters['mine'] ?? false);
        $form = $options->for($company, $user);

        return Inertia::render('calendar/index', [
            'view' => $view,
            'date' => $date->toDateString(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => $today->toDateString(),
            'weekStartsOn' => (int) $company->week_starts_on,
            'workWeek' => $company->work_week ?: CompanyCalendar::DEFAULT_WORK_WEEK,
            'holidays' => (object) $calendar->holidays($from, $to),
            // Who's away, for the company's own people while its ERP is on.
            'leave' => (object) ($erp->visibleTo($current->membership()) && $erp->enabled($company)
                ? $leave->names($from->toDateString(), $to->toDateString(), $mine ? $user->id : null)
                : []),
            'workHours' => $hours->for($company),
            'filters' => ['project' => $project?->id, 'mine' => $mine],
            'feed' => fn () => $feed->between($user, $form['timezone'], $from->toDateString(), $to->toDateString(), $project, $mine),
            'editableProjectIds' => fn () => $this->editableProjectIds($access, $user),
            'meetingForm' => $form,
            'drawer' => fn () => $drawer->forRequest($request),
        ]);
    }

    /**
     * Whole weeks around the month, or the week holding the day.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(CompanyCalendar $calendar, string $view, CarbonImmutable $date): array
    {
        if ($view === 'week') {
            $start = $calendar->weekStart($date);

            return [$start, $start->addDays(6)];
        }

        $start = $calendar->weekStart($date->startOfMonth());
        $end = $calendar->weekStart($date->endOfMonth())->addDays(6);

        return [$start, $end];
    }

    /**
     * @return list<int>
     */
    private function editableProjectIds(ProjectAccess $access, User $user): array
    {
        $projects = $access->visibleProjects($user)->whereNull('archived_at')->get(['id', 'company_id', 'archived_at']);
        $access->loadRoles($user, $projects);

        return array_values($projects->filter(fn (Project $p) => $access->canEdit($user, $p))->pluck('id')->all());
    }
}
