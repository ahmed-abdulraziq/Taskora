<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Joins a company from an invitation. The invitation must still be pending
 * and must have been sent to the signed-in user's own (verified) email.
 */
class AcceptInvitation
{
    public function handle(Invitation $invitation, User $user): Membership
    {
        if (! $invitation->isPending()) {
            throw ValidationException::withMessages([
                'invitation' => __($invitation->isExpired() ? 'companies.errors.invitation_expired' : 'companies.errors.invitation_used'),
            ]);
        }

        if (Str::lower($invitation->email) !== Str::lower($user->email)) {
            throw ValidationException::withMessages(['invitation' => __('companies.errors.invitation_other_email')]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['invitation' => __('companies.verify_email_first')]);
        }

        $company = $invitation->company;

        return app(CurrentCompany::class)->runAs($company, fn () => DB::transaction(function () use ($invitation, $user, $company) {
            $membership = $company->memberships()->firstOrNew(['user_id' => $user->id]);
            $membership->fill([
                'role' => $invitation->role,
                'status' => MemberStatus::Active,
                // Invited by name: no longer here only for an agreement.
                'via_market' => false,
                'job_title' => $invitation->job_title ?? $membership->job_title,
                'department_id' => $invitation->department_id ?? $membership->department_id,
                'joined_at' => $membership->joined_at ?? now(),
            ])->save();

            $invitation->forceFill(['accepted_at' => now()])->save();
            $user->forceFill(['current_company_id' => $company->id])->save();

            return $membership;
        }));
    }
}
