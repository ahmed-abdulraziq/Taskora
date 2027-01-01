<?php

namespace App\Domain\Hiring\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who runs the company's hiring, and which jobs take applications. Runs
 * inside the company.
 */
class Hiring
{
    /** The CV, in MB. */
    public const MAX_CV_MB = 10;

    public function __construct(private CurrentCompany $current, private CompanyCalendar $calendar) {}

    /**
     * Whoever has hiring.manage.
     *
     * @return Collection<int, User>
     */
    public function people(): Collection
    {
        return Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->with(['user', 'customRole'])
            ->get()
            ->filter(fn (Membership $member) => $member->can(CompanyPermission::ManageHiring))
            ->map(fn (Membership $member) => $member->user)
            ->sortBy(fn (User $user) => mb_strtolower($user->name))
            ->values()
            ->toBase();
    }

    /**
     * Who hears about an application: the job's own person, or the
     * company's Owner once they don't hire any more.
     */
    public function responsible(JobOpening $job): ?User
    {
        return $this->people()->firstWhere('id', $job->owner_id)
            ?? Membership::query()->where('company_id', $job->company_id)->where('status', MemberStatus::Active)
                ->where('role', CompanyRole::Owner)->with('user')->first()?->user;
    }

    public function takesApplications(JobOpening $job): bool
    {
        return $job->open && ($job->closes_on === null || $job->closes_on->toDateString() >= $this->calendar->today()->toDateString());
    }

    /**
     * Whether the signed-in person may add the one they hire.
     */
    public function canHire(): bool
    {
        $member = $this->current->membership();

        return $member !== null && $member->role->canAssign(CompanyRole::Member);
    }
}
