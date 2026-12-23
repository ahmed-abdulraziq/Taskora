<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\LeavePart;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Notifications\PeopleRequestReviewed;
use App\Domain\Erp\Notifications\PeopleRequestSent;
use App\Domain\Erp\Queries\LeaveBalances;
use App\Domain\Erp\Support\LeaveDays;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A leave's life: asked for by its person, approved or sent back by
 * someone else, and cancelled if plans change. The balance is checked
 * when it's asked for and again when it's approved.
 */
class ManageLeave
{
    /** How far back someone may ask for themselves, such as after being ill. */
    public const DAYS_BACK = 60;

    public const MAX_DAYS = 366;

    public function __construct(
        private LeaveDays $days,
        private LeaveBalances $balances,
        private People $people,
        private CompanyCalendar $calendar,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function request(Company $company, User $user, array $data): LeaveRequest
    {
        if ($data['starts_on'] < $this->calendar->today()->subDays(self::DAYS_BACK)->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => __('erp.errors.leave_too_old', ['days' => self::DAYS_BACK])]);
        }

        $request = $this->write($company, $user->id, $user, $data);
        $params = $this->mail($request, $user->name);

        foreach ($this->people->reviewersOf($user->id) as $reviewer) {
            $reviewer->notify((new PeopleRequestSent('leave', $params, $company->slug))->locale($reviewer->locale ?? $company->locale));
        }

        return $request;
    }

    /**
     * Written down for someone by whoever runs leave, approved at once.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(Company $company, int $personId, User $actor, array $data): LeaveRequest
    {
        return DB::transaction(fn () => $this->approve($this->write($company, $personId, $actor, $data), $actor));
    }

    public function approve(LeaveRequest $request, User $reviewer): LeaveRequest
    {
        $request = DB::transaction(function () use ($request, $reviewer) {
            $this->people->lock($request->company_id, $request->user_id);
            $request = $this->waiting($request);
            // Holidays may have been added since it was asked for.
            $days = $this->check($request->type()->firstOrFail(), $request->user_id, $request->starts_on->toDateString(), $request->ends_on->toDateString(), $request->part, $request->id);
            $this->days->save($request, $days);
            $request->forceFill([
                'status' => LeaveStatus::Approved, 'halves' => array_sum($days), 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => null,
            ])->save();
            AuditLog::record($reviewer, 'erp.leave_approved', $request, $this->details($request));

            return $request;
        });
        $this->tell($request, $reviewer, 'approved');

        return $request;
    }

    public function reject(LeaveRequest $request, User $reviewer, string $note): LeaveRequest
    {
        return $this->close($request, $reviewer, LeaveStatus::Rejected, $note);
    }

    /**
     * By its person before it starts, or by a reviewer at any time.
     */
    public function cancel(LeaveRequest $request, User $actor, bool $reviews, ?string $note = null): LeaveRequest
    {
        if (! $reviews && $request->status === LeaveStatus::Approved && $request->starts_on->toDateString() <= $this->calendar->today()->toDateString()) {
            throw ValidationException::withMessages(['leave' => __('erp.errors.leave_started')]);
        }

        return $this->close($request, $actor, LeaveStatus::Cancelled, $note);
    }

    private function close(LeaveRequest $request, User $actor, LeaveStatus $to, ?string $note): LeaveRequest
    {
        $request = DB::transaction(function () use ($request, $actor, $to, $note) {
            $this->people->lock($request->company_id, $request->user_id);
            $wasApproved = $request->refresh()->status === LeaveStatus::Approved;
            $request = $to === LeaveStatus::Cancelled && $wasApproved ? $request : $this->waiting($request);
            $request->forceFill(['status' => $to, 'review_note' => $note]);

            // Someone taking back their own request isn't a review.
            if ($to === LeaveStatus::Rejected || $actor->id !== $request->user_id) {
                $request->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            }

            $request->save();
            $this->days->clear($request);

            if ($wasApproved) {
                AuditLog::record($actor, 'erp.leave_cancelled', $request, $this->details($request));
            }

            return $request;
        });
        $this->tell($request, $actor, $to->value);

        return $request;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(Company $company, int $personId, User $by, array $data): LeaveRequest
    {
        $type = LeaveType::query()->whereNull('archived_at')->find((int) $data['leave_type_id'])
            ?? throw ValidationException::withMessages(['leave_type_id' => __('erp.errors.unknown_target')]);
        $part = LeavePart::from($data['part'] ?? LeavePart::Full->value);
        // Half a day is one day's.
        $endsOn = $part === LeavePart::Full ? $data['ends_on'] : $data['starts_on'];

        if ($this->calendar->date($data['starts_on'])->diffInDays($this->calendar->date($endsOn)) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_on' => __('erp.errors.leave_too_long')]);
        }

        return DB::transaction(function () use ($company, $personId, $by, $data, $type, $part, $endsOn) {
            $this->people->lock($company->id, $personId);
            $days = $this->check($type, $personId, $data['starts_on'], $endsOn, $part);
            $request = LeaveRequest::query()->create([
                'company_id' => $company->id,
                'user_id' => $personId,
                'leave_type_id' => $type->id,
                'starts_on' => $data['starts_on'],
                'ends_on' => $endsOn,
                'part' => $part,
                'halves' => array_sum($days),
                'reason' => $data['reason'] ?? null,
                'status' => LeaveStatus::Submitted,
                'created_by' => $by->id,
            ]);
            $this->days->save($request, $days);

            return $request;
        });
    }

    /**
     * The days it takes, once it's sure they're free and in the balance
     * of each year they fall in.
     *
     * @return array<string, int>
     */
    private function check(LeaveType $type, int $personId, string $from, string $to, LeavePart $part, ?int $except = null): array
    {
        $days = $this->days->of($type, $from, $to, $part);

        if ($days === []) {
            throw ValidationException::withMessages(['starts_on' => __('erp.errors.leave_no_days')]);
        }

        if ($this->days->clash($personId, $days, $part, $except)) {
            throw ValidationException::withMessages(['starts_on' => __('erp.errors.leave_clash')]);
        }

        $years = [];

        foreach ($days as $day => $halves) {
            $years[(int) substr($day, 0, 4)] = ($years[(int) substr($day, 0, 4)] ?? 0) + $halves;
        }

        foreach ($years as $year => $halves) {
            $left = $this->balances->for([$personId], $year, $except)[$personId][$type->id]['left'];

            if ($left !== null && $halves / 2 > $left) {
                throw ValidationException::withMessages(['leave_type_id' => __('erp.errors.leave_balance', ['year' => $year, 'left' => max(0, $left), 'days' => $halves / 2])]);
            }
        }

        return $days;
    }

    private function waiting(LeaveRequest $request): LeaveRequest
    {
        $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);

        if ($request->status !== LeaveStatus::Submitted) {
            throw ValidationException::withMessages(['leave' => __('erp.errors.request_decided')]);
        }

        return $request;
    }

    private function tell(LeaveRequest $request, User $actor, string $outcome): void
    {
        $person = $request->user()->first();

        if ($person && $person->id !== $actor->id) {
            $company = $request->company()->firstOrFail();
            $person->notify((new PeopleRequestReviewed('leave', $outcome, $this->mail($request, $actor->name), $request->review_note, $company->slug))
                ->locale($person->locale ?? $company->locale));
        }
    }

    /**
     * @return array<string, string>
     */
    private function mail(LeaveRequest $request, string $by): array
    {
        return [
            'name' => $by,
            'type' => $request->type()->firstOrFail()->name,
            'from' => $request->starts_on->toDateString(),
            'to' => $request->ends_on->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function details(LeaveRequest $request): array
    {
        return ['user_id' => $request->user_id, 'from' => $request->starts_on->toDateString(), 'to' => $request->ends_on->toDateString(), 'days' => $request->halves / 2];
    }
}
