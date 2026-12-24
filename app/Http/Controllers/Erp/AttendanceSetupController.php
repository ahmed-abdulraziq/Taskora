<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageWorkPlaces;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Erp\Queries\AttendanceSetup;
use App\Domain\Erp\Support\DeviceToken;
use App\Domain\Erp\Support\People;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How attendance works, for whoever runs it: when it counts, how it makes
 * sure people are at work, and the places and devices for that. Anyone
 * can ask for the device they're on.
 */
class AttendanceSetupController extends Controller
{
    public function __construct(private People $people, private ManageWorkPlaces $manage) {}

    public function show(Request $request, Company $company, AttendanceSetup $setup, WorkHours $hours): Response
    {
        abort_unless($this->people->runs(), 403);

        return Inertia::render('erp/attendance-setup', [
            ...$setup->for($company, DeviceToken::of($request)),
            'workHours' => $hours->for($company),
        ]);
    }

    public function storePlace(Request $request, Company $company): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $this->manage->savePlace($company, $request->user(), $request->validate(PeopleRules::workPlace()));

        return $this->done('saved');
    }

    public function updatePlace(Request $request, Company $company, WorkPlace $workPlace): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $this->manage->savePlace($company, $request->user(), $request->validate(PeopleRules::workPlace()), $workPlace);

        return $this->done('saved');
    }

    public function destroyPlace(Request $request, Company $company, WorkPlace $workPlace): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $this->manage->deletePlace($workPlace, $request->user());

        return $this->done('saved');
    }

    public function storeDevice(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate(PeopleRules::device());
        $everyone = (bool) ($data['for_everyone'] ?? false);
        abort_unless(! $everyone || $this->people->runs(), 403);
        [$device, $token] = $this->manage->register($company, $request->user(), $data['name'], $everyone, DeviceToken::of($request));
        DeviceToken::keep($token);

        return $this->done($device->approved_at ? 'device_registered' : 'device_sent');
    }

    public function approveDevice(Request $request, Company $company, AttendanceDevice $attendanceDevice): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $this->manage->approveDevice($company, $attendanceDevice, $request->user());

        return $this->done('device_registered');
    }

    public function destroyDevice(Request $request, Company $company, AttendanceDevice $attendanceDevice): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $this->manage->removeDevice($company, $attendanceDevice, $request->user());

        return $this->done('device_removed');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.people.'.$message)]);

        return back();
    }
}
