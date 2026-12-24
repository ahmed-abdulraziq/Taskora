<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Actions\ManageAdvance;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AdvanceRepayment;
use App\Domain\Erp\Models\AttendanceDevice;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * Leave, days from home, places, devices and advances the way the web pages and the API both send them.
 */
class PeoplePresenter
{
    public function __construct(private People $people, private CompanyCalendar $calendar) {}

    /**
     * @return array<string, mixed>
     */
    public function leaveType(LeaveType $type): array
    {
        return [
            'id' => $type->id,
            'name' => $type->name,
            'paid' => $type->paid,
            'pay_steps' => $type->pay_steps ?? [],
            'yearly_days' => $type->yearly_days === null ? null : (float) $type->yearly_days,
            'counts_weekends' => $type->counts_weekends,
            'parent_id' => $type->parent_id,
            'archived' => $type->archived_at !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function leave(LeaveRequest $request, User $viewer): array
    {
        $reviews = $this->people->canReview($viewer, $request->user_id);
        $waiting = $request->status === LeaveStatus::Submitted;
        $approved = $request->status === LeaveStatus::Approved;
        $ahead = $request->starts_on->toDateString() > $this->calendar->today()->toDateString();

        return [
            'id' => $request->id,
            'user' => $request->user?->only(['id', 'name', 'avatar_url']),
            'type' => ['id' => $request->leave_type_id, 'name' => $request->type->name],
            'starts_on' => $request->starts_on->toDateString(),
            'ends_on' => $request->ends_on->toDateString(),
            'part' => $request->part->value,
            'days' => $request->halves / 2,
            'reason' => $request->reason,
            'status' => $request->status->value,
            'reviewer' => $request->reviewer?->only(['id', 'name']),
            'review_note' => $request->review_note,
            'can' => [
                'review' => $reviews && $waiting,
                'cancel' => ($request->user_id === $viewer->id && ($waiting || ($approved && $ahead))) || ($reviews && $approved),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function home(HomeRequest $request, User $viewer): array
    {
        $reviews = $this->people->canReview($viewer, $request->user_id);
        $waiting = $request->status === LeaveStatus::Submitted;
        $going = $request->status === LeaveStatus::Approved
            && ($request->ends_on === null || $request->ends_on->toDateString() >= $this->calendar->today()->toDateString());

        return [
            'id' => $request->id,
            'user' => $request->user?->only(['id', 'name', 'avatar_url']),
            'starts_on' => $request->starts_on->toDateString(),
            'ends_on' => $request->ends_on?->toDateString(),
            'weekdays' => $request->weekdays,
            'reason' => $request->reason,
            'status' => $request->status->value,
            'reviewer' => $request->reviewer?->only(['id', 'name']),
            'review_note' => $request->review_note,
            'can' => [
                'review' => $reviews && $waiting,
                'cancel' => ($request->user_id === $viewer->id && ($waiting || $going)) || ($reviews && $going),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function place(WorkPlace $place): array
    {
        return $place->only(['id', 'name', 'latitude', 'longitude', 'radius']);
    }

    /**
     * @return array<string, mixed>
     */
    public function device(AttendanceDevice $device): array
    {
        return [
            'id' => $device->id,
            'name' => $device->name,
            'user' => $device->user?->only(['id', 'name', 'avatar_url']),
            'approved' => $device->approved_at !== null,
            'last_used_at' => $device->last_used_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function advance(Advance $advance, User $viewer): array
    {
        $runs = $this->people->canRunAdvance($viewer, $advance->user_id);
        $status = $advance->status;
        $out = in_array($status, [AdvanceStatus::Paid, AdvanceStatus::Settled], true);

        return [
            'id' => $advance->id,
            'user' => $advance->user?->only(['id', 'name', 'avatar_url']),
            'currency' => $advance->currency,
            'amount' => $advance->amount,
            'installments' => $advance->installments,
            'first_month' => $advance->first_due_on->format('Y-m'),
            'reason' => $advance->reason,
            'status' => $status->value,
            'reviewer' => $advance->reviewer?->only(['id', 'name']),
            'review_note' => $advance->review_note,
            'paid_on' => $advance->paid_on?->toDateString(),
            'method' => $advance->method?->value,
            'reference' => $advance->reference,
            'repaid_total' => $advance->repaid_total,
            'balance' => $out ? Money::minus($advance->amount, $advance->repaid_total) : '0.00',
            'schedule' => ManageAdvance::schedule($advance),
            'repayments' => $advance->repayments->map(fn (AdvanceRepayment $r) => [
                'id' => $r->id,
                'amount' => $r->amount,
                'repaid_on' => $r->repaid_on->toDateString(),
                'method' => $r->method->value,
                'note' => $r->note,
                // Taken by a payroll, which gives it back when it's reopened.
                'by_payroll' => ($r->payslip_id ?? $r->settlement_id) !== null,
            ])->all(),
            'can' => [
                'review' => $runs && $status === AdvanceStatus::Submitted,
                'cancel' => ($status === AdvanceStatus::Submitted && $advance->user_id === $viewer->id)
                    || ($status === AdvanceStatus::Approved && ($runs || $advance->user_id === $viewer->id)),
                'pay' => $runs && $status === AdvanceStatus::Approved,
                'repay' => $runs && $status === AdvanceStatus::Paid,
                'remove_repayment' => $runs && $out,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function person(Membership $member): array
    {
        return [
            'id' => $member->user_id,
            'name' => $member->user->name,
            'avatar_url' => $member->user->avatar_url,
            'department' => $member->department?->name,
        ];
    }
}
