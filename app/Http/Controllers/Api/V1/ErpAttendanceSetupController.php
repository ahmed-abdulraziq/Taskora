<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageAttendance;
use App\Domain\Erp\Actions\ManageWorkPlaces;
use App\Domain\Erp\Enums\AttendanceCheck;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Erp\Queries\AttendanceSetup;
use App\Domain\Erp\Queries\PeoplePresenter;
use App\Domain\Erp\Support\DeviceToken;
use App\Domain\Erp\Support\People;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * How attendance works, with its places and devices, for whoever runs it.
 * Anyone can ask for the device they're on: the answer carries its token,
 * once, to send in the X-Attendance-Device header from then on.
 */
class ErpAttendanceSetupController extends Controller
{
    public function __construct(
        private CurrentCompany $current,
        private People $people,
        private PeoplePresenter $present,
        private ManageWorkPlaces $manage,
        private AttendanceSetup $setup,
    ) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($this->people->runs(), 403);

        return $this->all($request);
    }

    public function update(Request $request, ManageAttendance $attendance): JsonResponse
    {
        abort_unless($this->people->runs(), 403);
        $data = $request->validate(PeopleRules::attendanceSettings());
        $attendance->settings($this->company(), $request->user(), (bool) $data['enabled'], (int) $data['late_grace_minutes'], AttendanceCheck::tryFrom($data['check'] ?? ''), PeopleRules::networks($data));

        return $this->all($request);
    }

    public function storePlace(Request $request): JsonResponse
    {
        abort_unless($this->people->runs(), 403);
        $place = $this->manage->savePlace($this->company(), $request->user(), $request->validate(PeopleRules::workPlace()));

        return response()->json(['data' => $this->present->place($place)], 201);
    }

    public function updatePlace(Request $request, WorkPlace $workPlace): JsonResponse
    {
        abort_unless($this->people->runs(), 403);
        $place = $this->manage->savePlace($this->company(), $request->user(), $request->validate(PeopleRules::workPlace()), $workPlace);

        return response()->json(['data' => $this->present->place($place)]);
    }

    public function destroyPlace(Request $request, WorkPlace $workPlace): Response
    {
        abort_unless($this->people->runs(), 403);
        $this->manage->deletePlace($workPlace, $request->user());

        return response()->noContent();
    }

    public function storeDevice(Request $request): JsonResponse
    {
        $data = $request->validate(PeopleRules::device());
        $everyone = (bool) ($data['for_everyone'] ?? false);
        abort_unless(! $everyone || $this->people->runs(), 403);
        [$device, $token] = $this->manage->register($this->company(), $request->user(), $data['name'], $everyone, DeviceToken::of($request));

        return response()->json(['data' => [...$this->present->device($device->load('user')), 'token' => $token]], 201);
    }

    public function approveDevice(Request $request, AttendanceDevice $attendanceDevice): JsonResponse
    {
        abort_unless($this->people->runs(), 403);
        $device = $this->manage->approveDevice($this->company(), $attendanceDevice, $request->user());

        return response()->json(['data' => $this->present->device($device->load('user'))]);
    }

    public function destroyDevice(Request $request, AttendanceDevice $attendanceDevice): Response
    {
        abort_unless($this->people->runs(), 403);
        $this->manage->removeDevice($this->company(), $attendanceDevice, $request->user());

        return response()->noContent();
    }

    private function all(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->setup->for($this->company(), DeviceToken::of($request))]);
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }
}
