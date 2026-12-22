<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Companies\Actions\DeleteCompany;
use App\Domain\Companies\Actions\RemoveMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Identity\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes someone's account (H16).
 *
 * - A company they alone own goes with it when nobody else is in it. When
 *   others are, they hand it over or delete it first.
 * - They leave every other company the way leaving works, so their My
 *   files go to their manager.
 * - What they did in companies (time, tasks, meetings, messages) stays,
 *   under "Deleted user". Their name, email, sign-in methods, devices and
 *   account history are erased, and nobody can sign in to it again.
 */
class DeleteAccount
{
    public function __construct(
        private DeleteCompany $deleteCompany,
        private RemoveMember $removeMember,
        private CurrentCompany $current,
    ) {}

    /**
     * @throws ValidationException when they alone own a company others are in
     */
    public function handle(User $user): void
    {
        // A company being deleted is left to its purge.
        $memberships = Membership::query()->where('user_id', $user->id)->whereHas('company')->with(['company', 'user'])->get();
        $alone = [];
        $blocking = [];

        foreach ($memberships as $membership) {
            $company = $membership->company;

            if ($membership->role !== CompanyRole::Owner || $company->ownerCount() > 1) {
                continue;
            }

            if (Membership::query()->where('company_id', $company->id)->where('user_id', '!=', $user->id)->exists()) {
                $blocking[] = $company->name;
            } else {
                $alone[$company->id] = true;
            }
        }

        if ($blocking !== []) {
            throw ValidationException::withMessages([
                'password' => __('identity.delete_owned_companies', ['companies' => implode(__('identity.list_separator'), $blocking)]),
            ]);
        }

        foreach ($memberships as $membership) {
            $company = $membership->company;

            if (isset($alone[$company->id])) {
                $this->deleteCompany->handle($company, $user);
            } else {
                $this->current->runAs($company, fn () => $this->removeMember->handle($membership, $membership));
            }
        }

        $this->erase($user);
    }

    private function erase(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->passkeys()->delete();
            $user->socialAccounts()->delete();
            $user->notifications()->delete();
            SecurityEvent::query()->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            $user->forceFill([
                'name' => __('identity.deleted_user', [], (string) config('app.locale')),
                'email' => 'deleted-'.$user->id.'@deleted.invalid',
                'password' => null,
                'avatar_url' => null,
                'locale' => null,
                'current_company_id' => null,
                'email_verified_at' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => null,
                'anonymized_at' => now(),
            ])->save();
        });
    }
}
