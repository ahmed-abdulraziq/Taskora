<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Companies\Actions\DeleteCompany;
use App\Domain\Companies\Actions\RemoveMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Identity\Enums\SecurityEventType;
use App\Domain\Identity\Models\SecurityEvent;
use App\Domain\Identity\Notifications\AccountDeletionScheduled;
use App\Domain\Market\Actions\LeaveMarket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Deletes someone's account (H16, T-603).
 *
 * schedule() is what the person asks for. They're signed out everywhere,
 * a company they alone own (and nobody else is in) closes with it, and
 * for 14 days signing in again lets them keep the account. While others
 * work in a company they alone own, they hand it over or delete it first.
 *
 * Then handle() erases it:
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
        private FileStorage $storage,
        private LeaveMarket $market,
    ) {}

    /**
     * Closes the account now and erases it after the grace period.
     *
     * @throws ValidationException when they alone own a company others are in
     */
    public function schedule(User $user): CarbonInterface
    {
        ['alone' => $alone, 'blocking' => $blocking] = $this->ownedCompanies($user);

        if ($blocking !== []) {
            throw ValidationException::withMessages([
                'password' => __('identity.delete_owned_companies', ['companies' => implode(__('identity.list_separator'), $blocking)]),
            ]);
        }

        $deletesAt = now()->addDays(DeleteCompany::graceDays());

        foreach ($alone as $company) {
            $this->deleteCompany->handle($company, $user, withAccount: true);
        }

        DB::transaction(function () use ($user, $deletesAt) {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill(['deletes_at' => $deletesAt, 'remember_token' => null])->save();
        });

        SecurityEvent::record(SecurityEventType::DeletionRequested, $user, ['deletes_at' => $deletesAt->toIso8601String()]);
        Notification::route('mail', $user->email)
            ->notify((new AccountDeletionScheduled($deletesAt))->locale($user->locale ?? app()->getLocale()));

        return $deletesAt;
    }

    /**
     * Keeps an account its person asked to delete, with the companies that
     * closed with it.
     */
    public function cancel(User $user): void
    {
        $companies = Company::onlyTrashed()
            ->where('deleted_by', $user->id)
            ->where('deleted_with_account', true)
            ->where('purge_at', '>', now())
            ->get();

        foreach ($companies as $company) {
            $this->deleteCompany->restore($company, $user);
        }

        $user->forceFill(['deletes_at' => null])->save();
        SecurityEvent::record(SecurityEventType::DeletionCanceled, $user);
    }

    /**
     * Erases the accounts whose grace period is over.
     */
    public function purge(): int
    {
        $count = 0;

        User::query()->whereNull('anonymized_at')->where('deletes_at', '<=', now())->orderBy('id')
            ->each(function (User $user) use (&$count) {
                try {
                    $this->handle($user);
                    $count++;
                } catch (ValidationException) {
                    // A co-owner left meanwhile: wait for them to sort it out.
                    Log::warning('Account not erased: its person is now the only Owner of a company others work in.', ['user_id' => $user->id]);
                }
            });

        return $count;
    }

    /**
     * Erases the account now.
     *
     * @throws ValidationException when they alone own a company others are in
     */
    public function handle(User $user): void
    {
        ['alone' => $alone, 'blocking' => $blocking, 'memberships' => $memberships] = $this->ownedCompanies($user);

        if ($blocking !== []) {
            throw ValidationException::withMessages([
                'password' => __('identity.delete_owned_companies', ['companies' => implode(__('identity.list_separator'), $blocking)]),
            ]);
        }

        // Ends their marketplace work first, which takes them out of the
        // companies they were in only for it.
        $this->market->handle($user);

        foreach ($memberships->filter(fn (Membership $membership) => $membership->fresh() !== null) as $membership) {
            $company = $membership->company;

            if (isset($alone[$company->id])) {
                $this->deleteCompany->handle($company, $user, withAccount: true);
            } else {
                $this->current->runAs($company, fn () => $this->removeMember->handle($membership, $membership));
            }
        }

        $this->erase($user);
    }

    /**
     * Their memberships, the companies they're the only person in, and the
     * names of those they alone own while others work there.
     *
     * @return array{memberships: Collection<int, Membership>, alone: array<int, Company>, blocking: list<string>}
     */
    private function ownedCompanies(User $user): array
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
                $alone[$company->id] = $company;
            }
        }

        return ['memberships' => $memberships->toBase(), 'alone' => $alone, 'blocking' => $blocking];
    }

    private function erase(User $user): void
    {
        $this->storage->disk()->deleteDirectory('exports/users/'.$user->id);

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->passkeys()->delete();
            $user->socialAccounts()->delete();
            $user->notifications()->delete();
            SecurityEvent::query()->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            $user->forceFill([
                'deletes_at' => null,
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
