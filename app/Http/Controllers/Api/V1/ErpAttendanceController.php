<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageAttendance;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Queries\AttendanceSheet;
use App\Domain\Erp\Queries\MyErp;
use App\Domain\Erp\Queries\PeoplePresenter;
use App\Domain\Erp\Support\DeviceToken;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Attendance: the clock, a month day by day, and corrections by whoever
 * looks after the person. Times are HH:MM on the company's clock. The
 * phone's token, once registered, goes in the X-Attendance-Device header.
 */
class ErpAttendanceController extends Controller
{
    public function __construct(
        private CurrentCompany $current,
        private People $people,
        private AttendanceSheet $sheet,
        private CompanyCalendar $calendar,
    ) {}

    /**
     * The person's own ERP at a glance.
     */
    public function me(Request $request, MyErp $mine): JsonResponse
    {
        return response()->json(['data' => $mine->for($this->company(), $request->user(), DeviceToken::of($request))]);
    }

    /**
     * A month of the person, or with user, of someone they look after.
     */
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(PeopleRules::attendanceFilters());
        $userId = (int) ($data['user'] ?? $request->user()->id);
        $person = $userId === $request->user()->id ? $this->current->membership() : $this->people->team($request->user())->firstWhere('user_id', $userId);
        abort_if($person === null, 404);
        $month = $data['month'] ?? $this->calendar->today()->format('Y-m');

        return response()->json(['data' => ['month' => $month, ...$this->sheet->month($this->company(), collect([$person]), $month)[$person->user_id]]]);
    }

    public function team(Request $request, PeoplePresenter $present): JsonResponse
    {
        abort_unless($this->people->reviews($request->user()), 403);
        $month = $request->validate(PeopleRules::attendanceFilters())['month'] ?? $this->calendar->today()->format('Y-m');
        $team = $this->people->team($request->user());
        $sheets = $this->sheet->month($this->company(), $team, $month);

        return response()->json(['data' => $team->map(fn (Membership $m) => ['person' => $present->person($m), 'totals' => $sheets[$m->user_id]['totals']])]);
    }

    public function clockIn(Request $request, ManageAttendance $manage): JsonResponse
    {
        return $this->answer($manage->clockIn($this->company(), $request->user(), $request->validate(PeopleRules::clock())['location'] ?? null, DeviceToken::of($request)), 201);
    }

    public function clockOut(Request $request, ManageAttendance $manage): JsonResponse
    {
        return $this->answer($manage->clockOut($this->company(), $request->user(), $request->validate(PeopleRules::clock())['location'] ?? null, DeviceToken::of($request)));
    }

    public function store(Request $request, ManageAttendance $manage): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer'], ...PeopleRules::attendance()]);
        $person = $this->people->employee($request->user(), (int) $data['user_id']);
        abort_unless($this->people->canReview($request->user(), $person->user_id), 403);

        return $this->answer($manage->save(new AttendanceEntry(['company_id' => $this->company()->id, 'user_id' => $person->user_id]), $request->user(), $data), 201);
    }

    public function update(Request $request, AttendanceEntry $attendanceEntry, ManageAttendance $manage): JsonResponse
    {
        abort_unless($this->people->canReview($request->user(), $attendanceEntry->user_id), 403);

        return $this->answer($manage->save($attendanceEntry, $request->user(), $request->validate(PeopleRules::attendance())));
    }

    public function destroy(Request $request, AttendanceEntry $attendanceEntry, ManageAttendance $manage): Response
    {
        abort_unless($this->people->canReview($request->user(), $attendanceEntry->user_id), 403);
        $manage->delete($attendanceEntry, $request->user());

        return response()->noContent();
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }

    private function answer(AttendanceEntry $entry, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->sheet->entry($entry->load(AttendanceSheet::WITH))], $status);
    }
}
