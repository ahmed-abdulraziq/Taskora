<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Notifications\CompanyInvitation;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invites someone to a company by email. Inviting the same email again
 * renews the pending invitation (new link, new 7 days) instead of adding a
 * second one.
 */
class InviteMember
{
    public function __construct(private UsageLimits $limits) {}

    /**
     * @param  array{email: string, role: CompanyRole, department_id?: int|null, job_title?: string|null, name?: string|null}  $data
     */
    public function handle(Company $company, Membership $inviter, array $data): Invitation
    {
        $email = Str::lower(trim($data['email']));
        $role = $data['role'];

        if (! $inviter->role->canAssign($role)) {
            throw ValidationException::withMessages(['role' => __('companies.errors.role_not_allowed')]);
        }

        $alreadyMember = $company->memberships()
            ->where('status', MemberStatus::Active)
            ->whereHas('user', fn ($q) => $q->where('email', $email))
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages(['email' => __('companies.errors.already_member')]);
        }

        return app(CurrentCompany::class)->runAs($company, function () use ($company, $inviter, $data, $email, $role) {
            $existing = Invitation::query()->where('email', $email)->pending()->first();

            $this->limits->ensureCanAddMembers($company, 1, hasReservedSeat: $existing !== null);

            $token = Str::random(48);

            $invitation = $existing ?? new Invitation(['company_id' => $company->id, 'email' => $email]);
            $invitation->fill([
                'name' => $data['name'] ?? $invitation->name,
                'role' => $role,
                'department_id' => $data['department_id'] ?? null,
                'job_title' => $data['job_title'] ?? null,
                'token_hash' => Invitation::hashToken($token),
                'invited_by' => $inviter->user_id,
                'expires_at' => now()->addDays((int) config('taskora.invitations.valid_days', 7)),
            ])->save();

            $recipient = User::query()->where('email', $email)->first();

            Notification::route('mail', $email)->notify(
                (new CompanyInvitation($invitation, $token, $company, $inviter->user))
                    ->locale($recipient->locale ?? $company->locale),
            );

            return $invitation;
        });
    }
}
