<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageAttendance;
use App\Domain\Erp\Enums\AttendanceCheck;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Queries\AttendanceSheet;
use App\Domain\Erp\Queries\PeopleLists;
use App\Domain\Erp\Queries\PeoplePresenter;
use App\Domain\Erp\Support\AttendanceExport;
use App\Domain\Erp\Support\DeviceToken;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\People;
use App\Domain\Erp\Support\Whereabouts;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attendance: everyone's own clock and month, and the month of the people
 * a manager looks after, with its corrections.
 */
class AttendanceController extends Controller
{
    public function __construct(
        private People $people,
        private PeoplePresenter $present,
        private CompanyCalendar $calendar,
        private AttendanceSheet $sheet,
    ) {}

    public function index(Request $request, Company $company, ManageAttendance $manage, Erp $erp, WorkHours $hours, CurrentCompany $current, Whereabouts $whereabouts, PeopleLists $lists): Response
    {
        $user = $request->user();
        $filters = $request->validate(PeopleRules::attendanceFilters());
        $month = $filters['month'] ?? $this->calendar->today()->format('Y-m');
        $reviews = $this->people->reviews($user);
        $view = $reviews ? $filters['view'] ?? 'mine' : 'mine';
        $settings = $erp->settings($company);
        $open = $manage->open($user);
        $team = $view === 'team' ? $this->people->team($user) : null;
        // One person's month, opened from the team's.
        $person = $team !== null ? $team->firstWhere('user_id', (int) ($filters['user'] ?? 0)) : $current->membership();
        abort_if($view === 'team' && isset($filters['user']) && ! $person, 404);
        $sheets = $this->sheet->month($company, $person ? collect([$person]) : collect($team?->all() ?? []), $month);

        return Inertia::render('erp/attendance', [
            'filters' => ['view' => $view, 'month' => $month, 'user' => $person && $view === 'team' ? $person->user_id : null],
            'reviews' => $reviews,
            'runs' => $this->people->runs(),
            'today' => $this->calendar->today()->toDateString(),
            'open' => $open?->isOpen() ? $this->sheet->entry($open) : null,
            'settings' => ['enabled' => $settings->attendance_from !== null],
            'check' => $whereabouts->needs($user, DeviceToken::of($request)),
            'waiting' => ['home' => $lists->homeWaiting($user), 'devices' => $lists->devicesWaiting()],
            'workHours' => $hours->for($company),
            'person' => $person ? [...$this->present->person($person->loadMissing(['user:id,name,avatar_url', 'department:id,name'])), 'can_edit' => $this->people->canReview($user, $person->user_id)] : null,
            'sheet' => $person ? $sheets[$person->user_id] : null,
            'team' => $person || ! $team ? null : $team->map(fn (Membership $m) => ['person' => $this->present->person($m), 'totals' => $sheets[$m->user_id]['totals'], 'today' => $this->today($sheets[$m->user_id]['days'])]),
        ]);
    }

    public function clockIn(Request $request, Company $company, ManageAttendance $manage): RedirectResponse
    {
        $device = DeviceToken::of($request);
        $entry = $manage->clockIn($company, $request->user(), $request->validate(PeopleRules::clock())['location'] ?? null, $device);

        if ($device !== null && $entry->device_id !== null) {
            DeviceToken::keep($device);
        }

        return $this->done($entry->came_from === Whereabouts::HOME ? 'clocked_in_home' : 'clocked_in');
    }

    public function clockOut(Request $request, Company $company, ManageAttendance $manage): RedirectResponse
    {
        $manage->clockOut($company, $request->user(), $request->validate(PeopleRules::clock())['location'] ?? null, DeviceToken::of($request));

        return $this->done('clocked_out');
    }

    public function store(Request $request, Company $company, ManageAttendance $manage): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer'], ...PeopleRules::attendance()]);
        $person = $this->people->employee($request->user(), (int) $data['user_id']);
        abort_unless($this->people->canReview($request->user(), $person->user_id), 403);
        $manage->save(new AttendanceEntry(['company_id' => $company->id, 'user_id' => $person->user_id]), $request->user(), $data);

        return $this->done('saved');
    }

    public function update(Request $request, Company $company, AttendanceEntry $attendanceEntry, ManageAttendance $manage): RedirectResponse
    {
        abort_unless($this->people->canReview($request->user(), $attendanceEntry->user_id), 403);
        $manage->save($attendanceEntry, $request->user(), $request->validate(PeopleRules::attendance()));

        return $this->done('saved');
    }

    public function destroy(Request $request, Company $company, AttendanceEntry $attendanceEntry, ManageAttendance $manage): RedirectResponse
    {
        abort_unless($this->people->canReview($request->user(), $attendanceEntry->user_id), 403);
        $manage->delete($attendanceEntry, $request->user());

        return $this->done('saved');
    }

    public function settings(Request $request, Company $company, ManageAttendance $manage): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $data = $request->validate(PeopleRules::attendanceSettings());
        $manage->settings($company, $request->user(), (bool) $data['enabled'], (int) $data['late_grace_minutes'], AttendanceCheck::tryFrom($data['check'] ?? ''), PeopleRules::networks($data));

        return $this->done('saved');
    }

    public function export(Request $request, Company $company, AttendanceExport $export): StreamedResponse
    {
        abort_unless($this->people->reviews($request->user()), 403);
        $month = $request->validate(PeopleRules::attendanceFilters())['month'] ?? $this->calendar->today()->format('Y-m');
        $team = $this->people->team($request->user());
        $content = $export->csv($team, $this->sheet->month($company, $team, $month));

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, "attendance-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  list<array<string, mixed>>  $days
     * @return array<string, mixed>|null
     */
    private function today(array $days): ?array
    {
        return collect($days)->firstWhere('day', $this->calendar->today()->toDateString());
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.people.'.$message)]);

        return back();
    }
}
