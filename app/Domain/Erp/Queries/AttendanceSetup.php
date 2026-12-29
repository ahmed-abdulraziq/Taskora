<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Erp\Support\DeviceToken;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\OfficeNetwork;

/**
 * How a company's attendance is set up, with its places and devices.
 */
class AttendanceSetup
{
    public function __construct(private Erp $erp, private PeoplePresenter $present, private OfficeNetwork $network) {}

    /**
     * @param  string|null  $token  of the device they're on
     * @return array<string, mixed>
     */
    public function for(Company $company, ?string $token): array
    {
        $settings = $this->erp->settings($company);

        return [
            'settings' => [
                'enabled' => $settings->attendance_from !== null,
                'late_grace_minutes' => $settings->late_grace_minutes,
                'check' => $settings->attendance_check->value,
                'networks' => $this->network->addresses($settings),
            ],
            // What the server sees this person's address as, to add their office.
            'your_address' => $this->network->current(),
            'places' => WorkPlace::query()->orderBy('id')->get()->map(fn (WorkPlace $place) => $this->present->place($place))->all(),
            // Those that wait first.
            'devices' => AttendanceDevice::query()->with('user:id,name,avatar_url')->orderByRaw('approved_at IS NOT NULL')->orderByDesc('id')->get()
                ->map(fn (AttendanceDevice $device) => [
                    ...$this->present->device($device),
                    'this_one' => $token !== null && hash_equals($device->token_hash, DeviceToken::hash($token)),
                ])->all(),
        ];
    }
}
