<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\WorkPlace;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Whether someone clocking in is at the company, the way it chose to make
 * sure: at one of its places, on a registered device, either or both,
 * and, when it lists its own internet addresses, from one of them.
 *
 * The position is compared and forgotten: only the place it matched is
 * kept. On a day approved for home nothing has to match, and someone who
 * comes in anyway is still seen at the company when it does.
 *
 * @phpstan-type Position array{latitude: float|int|string, longitude: float|int|string, accuracy: float|int|string, mocked?: bool|int|string|null}
 */
class Whereabouts
{
    public const OFFICE = 'office';

    public const HOME = 'home';

    /** A position vaguer than this says nothing, unless the place is larger. */
    private const VAGUE = 200;

    /** The most that a position's own error adds to a place. */
    private const LEEWAY = 50;

    public function __construct(private Erp $erp, private HomeDays $home, private OfficeNetwork $network) {}

    /**
     * Where they are, to keep with their time in.
     *
     * @param  Position|null  $position
     * @return array{came_from: string|null, work_place_id: int|null, device_id: int|null}
     *
     * @throws ValidationException when they have to be at the company and it can't be told
     */
    public function arriving(User $user, ?array $position, ?string $token): array
    {
        $seen = $this->look($this->erp->settings(), $user, $position, $token);

        if ($seen['problem'] === null) {
            return ['came_from' => self::OFFICE, 'work_place_id' => $seen['place']?->id, 'device_id' => $seen['device']?->id];
        }

        $home = $this->home->today($user->id);
        $settings = $this->erp->settings();

        if (! $home && ($settings->attendance_check->value !== 'none' || $this->network->required($settings))) {
            throw ValidationException::withMessages(['attendance' => $seen['problem']]);
        }

        return ['came_from' => $home ? self::HOME : null, 'work_place_id' => null, 'device_id' => null];
    }

    /**
     * @param  Position|null  $position
     */
    public function atCompany(User $user, ?array $position, ?string $token): bool
    {
        return $this->look($this->erp->settings(), $user, $position, $token)['problem'] === null;
    }

    /**
     * What the clock needs from this person on this device, for its button.
     *
     * @return array{mode: string, asks_location: bool, uses_location: bool, uses_device: bool, device: 'approved'|'waiting'|null, home: bool, uses_network: bool, on_network: bool}
     */
    public function needs(User $user, ?string $token): array
    {
        $settings = $this->erp->settings();
        $check = $settings->attendance_check;
        $device = $check->usesDevice() ? $this->device($user, $token) : null;
        $approved = $device?->approved_at !== null;

        return [
            'mode' => $check->value,
            'uses_location' => $check->usesLocation(),
            'uses_device' => $check->usesDevice(),
            // Where either will do, a registered device already has.
            'asks_location' => $check->usesLocation() && ! ($check->value === 'either' && $approved),
            'device' => $device ? ($approved ? 'approved' : 'waiting') : null,
            'home' => $this->home->today($user->id),
            'uses_network' => $this->network->required($settings),
            'on_network' => $this->network->inside($settings),
        ];
    }

    /**
     * This device as the person knows it: theirs or everyone's, and an
     * approved one before one that waits.
     */
    public function device(User $user, ?string $token): ?AttendanceDevice
    {
        if ($token === null) {
            return null;
        }

        return AttendanceDevice::query()->where('token_hash', DeviceToken::hash($token))
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))
            ->orderByRaw('approved_at IS NULL')->orderBy('id')->first();
    }

    /**
     * @param  Position|null  $position
     * @return array{place: WorkPlace|null, device: AttendanceDevice|null, problem: string|null}
     */
    private function look(ErpSettings $settings, User $user, ?array $position, ?string $token): array
    {
        $check = $settings->attendance_check;
        [$place, $lost] = $check->usesLocation() ? $this->place($position) : [null, null];
        $device = $check->usesDevice() ? $this->device($user, $token) : null;
        $unknown = match (true) {
            ! $check->usesDevice() => null,
            $device === null => (string) __('erp.errors.device_unknown'),
            $device->approved_at === null => (string) __('erp.errors.device_waiting'),
            default => null,
        };

        $problem = match ($check->value) {
            // Nothing to go by.
            'none' => '',
            'either' => $lost !== null && $unknown !== null ? (string) __('erp.errors.neither_seen', ['reason' => $lost]) : null,
            default => $lost ?? $unknown,
        };

        // The company's own line comes on top of whatever else it checks.
        if ($this->network->required($settings)) {
            $problem = $this->network->inside($settings)
                ? ($problem === '' ? null : $problem)
                : (string) __('erp.errors.network_outside');
        }

        return [
            'place' => $place,
            'device' => $unknown === null ? $device : null,
            'problem' => $problem,
        ];
    }

    /**
     * @param  Position|null  $position
     * @return array{0: WorkPlace|null, 1: string|null} the place they're at, or why not
     */
    private function place(?array $position): array
    {
        if ($position === null) {
            return [null, __('erp.errors.location_missing')];
        }

        if ($position['mocked'] ?? false) {
            return [null, __('erp.errors.location_mocked')];
        }

        $accuracy = (float) $position['accuracy'];
        $places = WorkPlace::query()->get()->map(fn (WorkPlace $place) => [
            'place' => $place,
            'metres' => $place->distanceTo((float) $position['latitude'], (float) $position['longitude']),
        ])->sortBy(fn (array $one) => $one['metres'] - $one['place']->radius)->values();
        $nearest = $places->first();

        if ($nearest === null) {
            return [null, __('erp.errors.location_missing')];
        }

        if ($accuracy > max(self::VAGUE, $nearest['place']->radius)) {
            return [null, __('erp.errors.location_vague')];
        }

        if ($nearest['metres'] > $nearest['place']->radius + min($accuracy, self::LEEWAY)) {
            return [null, __('erp.errors.location_far', ['place' => $nearest['place']->name, 'distance' => $this->distance($nearest['metres'])])];
        }

        return [$nearest['place'], null];
    }

    private function distance(float $metres): string
    {
        return $metres < 1000
            ? __('erp.distance.m', ['n' => (int) round($metres, -1)])
            : __('erp.distance.km', ['n' => number_format($metres / 1000, 1)]);
    }
}
