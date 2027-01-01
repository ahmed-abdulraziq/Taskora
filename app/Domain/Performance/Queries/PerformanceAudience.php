<?php

namespace App\Domain\Performance\Queries;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who sees someone's performance page: themselves, their manager (or the
 * head of their department) and the company's Owner. Not the Admins, and
 * nobody sees a Guest's.
 */
class PerformanceAudience
{
    public function __construct(private CurrentCompany $current, private Approvers $approvers) {}

    /**
     * The people whose page the viewer opens, themselves first.
     *
     * @return Collection<int, Membership>
     */
    public function people(User $viewer): Collection
    {
        $mine = $this->current->membership();

        if (! $mine || $mine->role === CompanyRole::Guest) {
            return collect();
        }

        return Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->where('role', '!=', CompanyRole::Guest)
            ->when($mine->role !== CompanyRole::Owner, fn ($q) => $q->whereIn('user_id', [$viewer->id, ...$this->approvers->reportsOf($viewer)]))
            ->with('user')->get()
            ->sortBy(fn (Membership $member) => [$member->user_id === $viewer->id ? 0 : 1, mb_strtolower($member->user->name)])
            ->values()->toBase();
    }

    /**
     * Their membership, or null when the viewer doesn't see it.
     */
    public function memberFor(User $viewer, int $userId): ?Membership
    {
        return $this->people($viewer)->firstWhere('user_id', $userId);
    }
}
