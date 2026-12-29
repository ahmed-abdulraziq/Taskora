<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\AttendanceCheck;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Erp\Notifications\PeopleRequestReviewed;
use App\Domain\Erp\Notifications\PeopleRequestSent;
use App\Domain\Erp\Support\DeviceToken;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\People;
use App\Domain\Erp\Support\Whereabouts;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The places and devices people clock in from. Whoever runs the people
 * part registers a device for everyone on the spot; anyone else asks for
 * the one they are on, for themselves.
 */
class ManageWorkPlaces
{
    public const MAX_PLACES = 50;

    private const MAX_DEVICES = 1000;

    /** For one person, waiting or approved. */
    private const MAX_OWN = 5;

    public function __construct(private Erp $erp, private People $people, private Whereabouts $whereabouts) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function savePlace(Company $company, User $actor, array $data, ?WorkPlace $place = null): WorkPlace
    {
        if ($place === null && WorkPlace::query()->count() >= self::MAX_PLACES) {
            throw ValidationException::withMessages(['name' => __('erp.errors.places_limit', ['n' => self::MAX_PLACES])]);
        }

        $place ??= new WorkPlace(['company_id' => $company->id]);
        $place->fill($data)->save();
        AuditLog::record($actor, 'erp.work_place_saved', $place, ['name' => $place->name, 'radius' => $place->radius]);

        return $place;
    }

    public function deletePlace(WorkPlace $place, User $actor): void
    {
        $this->assertStillPossible(places: WorkPlace::query()->count() - 1);
        $place->delete();
        AuditLog::record($actor, 'erp.work_place_removed', null, ['name' => $place->name]);
    }

    /**
     * Registers the device the request came from. It keeps the token it
     * already has, so one computer can be several people's or companies'.
     *
     * @return array{0: AttendanceDevice, 1: string} the device and its token
     */
    public function register(Company $company, User $user, string $name, bool $forEveryone, ?string $token): array
    {
        $token ??= DeviceToken::make();
        $hash = DeviceToken::hash($token);
        $known = $this->whereabouts->device($user, $token);

        // Already there; making someone's own everyone's is a new one.
        if ($known && ($known->user_id === null || ! $forEveryone)) {
            return [$known, $token];
        }

        if (AttendanceDevice::query()->count() >= self::MAX_DEVICES
            || (! $forEveryone && AttendanceDevice::query()->where('user_id', $user->id)->count() >= self::MAX_OWN)) {
            throw ValidationException::withMessages(['name' => __('erp.errors.devices_limit')]);
        }

        $device = AttendanceDevice::query()->create([
            'company_id' => $company->id,
            'user_id' => $forEveryone ? null : $user->id,
            'name' => $name,
            'token_hash' => $hash,
            'approved_at' => $forEveryone ? now() : null,
            'approved_by' => $forEveryone ? $user->id : null,
        ]);

        if ($forEveryone) {
            AuditLog::record($user, 'erp.device_approved', $device, ['name' => $name]);
        } else {
            foreach ($this->people->reviewersOf($user->id, true) as $reviewer) {
                $reviewer->notify((new PeopleRequestSent('device', ['name' => $user->name, 'device' => $name], $company->slug))->locale($reviewer->locale ?? $company->locale));
            }
        }

        return [$device, $token];
    }

    public function approveDevice(Company $company, AttendanceDevice $device, User $actor): AttendanceDevice
    {
        if ($device->approved_at === null) {
            $device->forceFill(['approved_at' => now(), 'approved_by' => $actor->id])->save();
            AuditLog::record($actor, 'erp.device_approved', $device, ['name' => $device->name]);
            $this->tell($company, $device, $actor, 'approved');
        }

        return $device;
    }

    /**
     * Turns down one that waits, or stops one that was approved.
     */
    public function removeDevice(Company $company, AttendanceDevice $device, User $actor): void
    {
        $waited = $device->approved_at === null;

        if (! $waited) {
            $this->assertStillPossible(devices: AttendanceDevice::query()->whereNotNull('approved_at')->count() - 1);
        }

        $device->delete();
        AuditLog::record($actor, 'erp.device_removed', null, ['name' => $device->name]);

        if ($waited) {
            $this->tell($company, $device, $actor, 'rejected');
        }
    }

    /**
     * A way of checking that nobody could pass would lock everyone out.
     *
     * @throws ValidationException
     */
    public function assertPossible(AttendanceCheck $check, ?int $places = null, ?int $devices = null, string $field = 'check'): void
    {
        $place = ($places ?? WorkPlace::query()->count()) > 0;
        $device = ($devices ?? AttendanceDevice::query()->whereNotNull('approved_at')->count()) > 0;
        $missing = match ($check) {
            AttendanceCheck::None => null,
            AttendanceCheck::Location => $place ? null : 'check_needs_place',
            AttendanceCheck::Device => $device ? null : 'check_needs_device',
            AttendanceCheck::Either => $place || $device ? null : 'check_needs_place',
            AttendanceCheck::Both => match (true) {
                ! $place => 'check_needs_place',
                ! $device => 'check_needs_device',
                default => null,
            },
        };

        if ($missing) {
            throw ValidationException::withMessages([$field => __('erp.errors.'.$missing)]);
        }
    }

    private function assertStillPossible(?int $places = null, ?int $devices = null): void
    {
        $settings = $this->erp->settings();

        // While attendance is off nobody clocks in anyway.
        if ($settings->attendance_from !== null) {
            $this->assertPossible($settings->attendance_check, $places, $devices, 'attendance');
        }
    }

    private function tell(Company $company, AttendanceDevice $device, User $actor, string $outcome): void
    {
        $person = $device->user()->first();

        if ($person && $person->id !== $actor->id) {
            $person->notify((new PeopleRequestReviewed('device', $outcome, ['name' => $actor->name, 'device' => $device->name], null, $company->slug))
                ->locale($person->locale ?? $company->locale));
        }
    }
}
