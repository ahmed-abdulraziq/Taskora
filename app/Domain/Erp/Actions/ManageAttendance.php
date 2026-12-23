<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coming in and leaving, on the server's clock, and corrections by
 * whoever looks after the person. Nobody changes their own times.
 */
class ManageAttendance
{
    public function __construct(private People $people, private CompanyCalendar $calendar, private Erp $erp) {}

    public function clockIn(Company $company, User $user): AttendanceEntry
    {
        if ($this->erp->settings()->attendance_from === null) {
            throw ValidationException::withMessages(['attendance' => __('erp.errors.attendance_off')]);
        }

        return DB::transaction(function () use ($company, $user) {
            $this->people->lock($company->id, $user->id);
            $open = $this->open($user);

            if ($open?->isOpen()) {
                throw ValidationException::withMessages(['attendance' => __('erp.errors.already_in')]);
            }

            // Forgotten: it stays without a time out until someone writes it.
            $open?->forceFill(['open_user_id' => null])->save();

            return AttendanceEntry::query()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'day' => $this->calendar->today()->toDateString(),
                'in_at' => now(),
                'open_user_id' => $user->id,
            ]);
        });
    }

    public function clockOut(Company $company, User $user): AttendanceEntry
    {
        return DB::transaction(function () use ($company, $user) {
            $this->people->lock($company->id, $user->id);
            $open = $this->open($user);

            if (! $open?->isOpen()) {
                throw ValidationException::withMessages(['attendance' => __('erp.errors.not_in')]);
            }

            $open->forceFill(['out_at' => now(), 'open_user_id' => null])->save();

            return $open;
        });
    }

    /**
     * Writes or corrects someone's times, as HH:MM on the company's clock.
     * A time out before the time in is the next day's.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(AttendanceEntry $entry, User $actor, array $data): AttendanceEntry
    {
        $in = $this->at($data['day'], $data['in']);
        $out = isset($data['out']) ? $this->at($data['day'], $data['out']) : null;
        $out = $out?->lessThanOrEqualTo($in) ? $this->at($this->calendar->date($data['day'])->addDay()->toDateString(), (string) $data['out']) : $out;

        if (($out ?? $in)->isFuture()) {
            throw ValidationException::withMessages([$out ? 'out' : 'in' => __('erp.errors.future_date')]);
        }

        return DB::transaction(function () use ($entry, $actor, $data, $in, $out) {
            $this->people->lock($entry->company_id, $entry->user_id);
            $this->assertFree($entry, $in, $out);
            $entry->forceFill([
                'day' => $data['day'],
                'in_at' => $in,
                'out_at' => $out,
                // Correcting today's time in leaves them at work.
                'open_user_id' => $out === null && $entry->open_user_id !== null ? $entry->user_id : null,
                'note' => $data['note'] ?? null,
                'edited_by' => $actor->id,
            ])->save();
            AuditLog::record($actor, 'erp.attendance_saved', $entry, ['user_id' => $entry->user_id, 'day' => $data['day'], 'in' => $data['in'], 'out' => $data['out'] ?? '-']);

            return $entry;
        });
    }

    public function delete(AttendanceEntry $entry, User $actor): void
    {
        $entry->delete();
        AuditLog::record($actor, 'erp.attendance_removed', null, ['user_id' => $entry->user_id, 'day' => $entry->day->toDateString()]);
    }

    /**
     * Turns attendance on from today or off, and says how late is late.
     */
    public function settings(Company $company, User $actor, bool $on, int $grace): ErpSettings
    {
        $settings = $this->erp->settings($company);
        $settings->fill([
            'attendance_from' => $on ? ($settings->attendance_from?->toDateString() ?? $this->calendar->today()->toDateString()) : null,
            'late_grace_minutes' => $grace,
        ]);
        $changed = array_keys($settings->getDirty());

        if ($changed !== []) {
            $settings->save();
            AuditLog::record($actor, 'erp.settings_updated', $settings, ['fields' => $changed]);
        }

        return $settings;
    }

    public function open(User $user): ?AttendanceEntry
    {
        return AttendanceEntry::query()->where('open_user_id', $user->id)->first();
    }

    private function at(string $day, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($day.' '.$time, $this->calendar->timezone())->utc();
    }

    private function assertFree(AttendanceEntry $entry, CarbonImmutable $in, ?CarbonImmutable $out): void
    {
        $day = $this->calendar->date($in->setTimezone($this->calendar->timezone()));
        $near = AttendanceEntry::query()->where('user_id', $entry->user_id)
            ->where('day', '>=', $day->subDay()->toDateString())->where('day', '<', $day->addDays(2)->toDateString())
            ->when($entry->exists, fn ($q) => $q->whereKeyNot($entry->id))
            ->get();

        foreach ($near as $other) {
            // Without a time out it's taken as a moment, or as until now.
            $otherOut = $other->out_at ?? ($other->isOpen() ? CarbonImmutable::now() : $other->in_at);

            if ($in->lessThanOrEqualTo($otherOut) && ($out ?? $in)->greaterThanOrEqualTo($other->in_at)) {
                throw ValidationException::withMessages(['in' => __('erp.errors.attendance_clash')]);
            }
        }
    }
}
