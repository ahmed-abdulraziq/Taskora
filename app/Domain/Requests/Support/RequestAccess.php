<?php

namespace App\Domain\Requests\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\Staff;
use App\Domain\Requests\Enums\RequestStage;
use App\Domain\Requests\Enums\RequestStatus;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who sees and decides what people ask for.
 *
 * - Everyone but Guests asks, and sees what they asked for.
 * - A request waits for the person's manager (or the head of their
 *   department), or for the person its kind names, or for both in turn.
 * - requests.manage sees and decides them all, and those with nobody else
 *   to decide them wait for it.
 * - Nobody decides on their own, except an Owner.
 */
class RequestAccess
{
    public function __construct(private CurrentCompany $current, private Approvers $approvers, private Staff $staff) {}

    public function runs(): bool
    {
        return $this->current->can(CompanyPermission::ManageRequests);
    }

    public function canDecide(User $user, StaffRequest $request): bool
    {
        if ($request->status !== RequestStatus::Pending) {
            return false;
        }

        if ($request->user_id === $user->id) {
            return $this->staff->iOwn();
        }

        return $this->runs() || ($request->stage === RequestStage::Manager
            ? in_array($request->user_id, $this->approvers->reportsOf($user), true)
            : $request->approver_id === $user->id);
    }

    /**
     * Also whoever already decided its first step.
     */
    public function canSee(User $user, StaffRequest $request): bool
    {
        return $request->user_id === $user->id || $this->runs() || $this->canDecide($user, $request)
            || in_array($user->id, array_column($request->decisions, 'user_id'), true);
    }

    /**
     * What waits for this person in particular.
     *
     * @return Builder<StaffRequest>
     */
    public function waitingFor(User $user): Builder
    {
        $reports = $this->approvers->reportsOf($user);

        return StaffRequest::query()->where('status', RequestStatus::Pending)->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('stage', RequestStage::Manager)->whereIn('user_id', $reports))
            ->orWhere(fn ($q) => $q->where('stage', RequestStage::Person)->where('approver_id', $user->id))
            ->when($this->runs(), fn ($q) => $q->orWhere(fn ($q) => $q->where('stage', RequestStage::Person)->whereNull('approver_id')
                ->unless($this->staff->iOwn(), fn ($q) => $q->where('user_id', '!=', $user->id)))));
    }

    /**
     * Who hears that it's waiting.
     *
     * @return Collection<int, User>
     */
    public function deciders(StaffRequest $request): Collection
    {
        $found = $request->stage === RequestStage::Manager
            ? $this->staff->managersOf($request->user_id)
            : ($request->approver_id ? $this->staff->members()->where('user_id', $request->approver_id)->map->user->values() : collect());

        return $found->isNotEmpty() ? $found
            : $this->staff->whoCan(CompanyPermission::ManageRequests)->reject(fn (User $u) => $u->id === $request->user_id)->values();
    }
}
