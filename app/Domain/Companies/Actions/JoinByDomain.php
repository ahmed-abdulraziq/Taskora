<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\JoinPolicy;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\JoinRequest;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Notifications\JoinApproved;
use App\Domain\Companies\Notifications\JoinRequested;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Joining a company by its verified email domain (T-119). Depending on the
 * company's setting, someone with a verified email on the domain joins as
 * a Member by themselves, or asks and waits for an Owner or Admin. People
 * who were deactivated, and companies with no seat left, always wait.
 */
class JoinByDomain
{
    public const JOINED = 'joined';

    public const REQUESTED = 'requested';

    public const MEMBER = 'member';

    // A rejected request can't be sent again for this long, so admins aren't flooded.
    private const RETRY_DAYS = 30;

    public function __construct(private UsageLimits $limits, private CurrentCompany $current) {}

    /**
     * Companies the user may join, or ask to join, by their email domain.
     *
     * @return Collection<int, Company>
     */
    public function companiesFor(User $user): Collection
    {
        $domain = VerifyCompanyDomain::domainOf($user->email);

        if (! $user->hasVerifiedEmail() || VerifyCompanyDomain::isPublic($domain)) {
            return new Collection;
        }

        return Company::query()
            ->where('verified_domain', $domain)
            ->where('join_policy', '!=', JoinPolicy::Off->value)
            ->get();
    }

    /**
     * Once an email is verified: joins (or asks to join) every company that
     * lets its domain in. A company that can't take them is skipped.
     */
    public function handle(User $user): void
    {
        foreach ($this->companiesFor($user) as $company) {
            if (! $company->activeMembershipFor($user)) {
                $this->join($user, $company);
            }
        }
    }

    /**
     * @return self::JOINED|self::REQUESTED|self::MEMBER
     */
    public function join(User $user, Company $company): string
    {
        $policy = JoinPolicy::tryFrom($company->join_policy) ?? JoinPolicy::Off;

        if (
            $policy === JoinPolicy::Off
            || ! $user->hasVerifiedEmail()
            || $company->verified_domain === null
            || VerifyCompanyDomain::domainOf($user->email) !== $company->verified_domain
        ) {
            throw ValidationException::withMessages(['company' => __('companies.join.errors.not_allowed')]);
        }

        return $this->current->runAs($company, function () use ($user, $company, $policy) {
            $membership = $company->membershipFor($user);

            if ($membership?->status === MemberStatus::Active) {
                return self::MEMBER;
            }

            if ($policy === JoinPolicy::Auto && $membership === null && $this->hasSeat($company)) {
                DB::transaction(function () use ($user, $company) {
                    $membership = $company->memberships()->create([
                        'user_id' => $user->id,
                        'role' => CompanyRole::Member,
                        'status' => MemberStatus::Active,
                        'joined_at' => now(),
                    ]);

                    if (! $user->current_company_id) {
                        $user->forceFill(['current_company_id' => $company->id])->save();
                    }

                    AuditLog::record($user, 'member.joined', $membership, ['member' => $user->name, 'user_id' => $user->id]);
                });

                return self::JOINED;
            }

            $this->ask($user, $company);

            return self::REQUESTED;
        });
    }

    public function approve(JoinRequest $request, Membership $actor): Membership
    {
        $this->ensurePending($request);

        $company = $request->company()->firstOrFail();
        $user = $request->user;

        try {
            $this->limits->ensureCanAddMembers($company);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['join_request' => $e->getMessage()]);
        }

        $membership = DB::transaction(function () use ($request, $actor, $company, $user) {
            $membership = $company->memberships()->firstOrNew(['user_id' => $user->id]);
            // Someone deactivated who comes back this way returns as a Member.
            $membership->fill([
                'role' => CompanyRole::Member,
                'status' => MemberStatus::Active,
                'joined_at' => $membership->joined_at ?? now(),
            ]);
            $membership->deactivated_at = null;
            $membership->deactivated_by = null;
            $membership->save();

            $request->forceFill(['status' => 'approved', 'decided_by' => $actor->user_id, 'decided_at' => now()])->save();

            if (! $user->current_company_id) {
                $user->forceFill(['current_company_id' => $company->id])->save();
            }

            AuditLog::record($actor->user_id, 'member.join_approved', $membership, ['member' => $user->name, 'user_id' => $user->id]);

            return $membership;
        });

        $user->notify(new JoinApproved($company->name, $company->slug));

        return $membership;
    }

    public function reject(JoinRequest $request, Membership $actor): void
    {
        $this->ensurePending($request);

        $request->forceFill(['status' => 'rejected', 'decided_by' => $actor->user_id, 'decided_at' => now()])->save();

        AuditLog::record($actor->user_id, 'member.join_rejected', $request, ['member' => $request->user->name, 'user_id' => $request->user_id]);
    }

    /**
     * A request still waiting, or rejected lately (both look the same to
     * the person asking).
     */
    public function hasAsked(User $user, Company $company): bool
    {
        return JoinRequest::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhere(fn ($q) => $q->where('status', 'rejected')->where('decided_at', '>', now()->subDays(self::RETRY_DAYS))))
            ->exists();
    }

    private function ask(User $user, Company $company): void
    {
        if ($this->hasAsked($user, $company)) {
            return;
        }

        JoinRequest::query()->create(['user_id' => $user->id]);

        $admins = $company->memberships()
            ->with('user')
            ->where('status', MemberStatus::Active)
            ->whereIn('role', array_map(
                fn (CompanyRole $role) => $role->value,
                array_values(array_filter(CompanyRole::cases(), fn (CompanyRole $role) => $role->can(CompanyPermission::ManageMembers))),
            ))
            ->get()
            ->map(fn (Membership $m) => $m->user);

        Notification::send($admins, new JoinRequested($user->name, $user->email, $company->name, $company->slug));
    }

    private function hasSeat(Company $company): bool
    {
        try {
            $this->limits->ensureCanAddMembers($company);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    private function ensurePending(JoinRequest $request): void
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['join_request' => __('companies.join.errors.decided')]);
        }
    }
}
