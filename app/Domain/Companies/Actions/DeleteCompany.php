<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Jobs\PurgeCompany;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Notifications\CompanyDeletionScheduled;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\FinancialRecords;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes a company (H16, T-603). It closes for everyone at once, and its
 * Owners can restore it for 14 days. Then purge() hands it to a queued job
 * that removes its files from disk and every row it owns.
 */
class DeleteCompany
{
    public function __construct(private CurrentCompany $current, private FinancialRecords $records) {}

    public static function graceDays(): int
    {
        return max(1, (int) config('taskora.deletion.grace_days', 14));
    }

    /**
     * @param  bool  $withAccount  its only person is deleting their account, so it comes back with it
     */
    public function handle(Company $company, User $by, bool $withAccount = false): CarbonInterface
    {
        // An account being deleted takes its own company with it, documents
        // and all; a company deleted on its own is exported first.
        if (! $withAccount) {
            $this->records->assertCompanyDeletable($company);
        }

        $purgeAt = now()->addDays(self::graceDays());

        $this->current->runAs($company, fn () => AuditLog::record($by, 'company.deleted', null, ['purge_at' => $purgeAt->toIso8601String()]));

        DB::transaction(function () use ($company, $by, $withAccount, $purgeAt) {
            User::query()->where('current_company_id', $company->id)->update(['current_company_id' => null]);
            $company->forceFill(['purge_at' => $purgeAt, 'deleted_by' => $by->id, 'deleted_with_account' => $withAccount])->save();
            $company->delete();
        });

        Log::notice('Company deleted; erased after the grace period.', ['company_id' => $company->id, 'by' => $by->id, 'purge_at' => $purgeAt->toIso8601String()]);

        if (! $withAccount) {
            $this->tellOwners($company, $by, $purgeAt);
        }

        return $purgeAt;
    }

    /**
     * Brings a deleted company back, for one of its Owners, before it's
     * erased.
     */
    public function restore(Company $company, User $by): void
    {
        DB::transaction(function () use ($company) {
            $company->restore();
            $company->forceFill(['purge_at' => null, 'deleted_by' => null, 'deleted_with_account' => false])->save();
        });

        $this->current->runAs($company, fn () => AuditLog::record($by, 'company.restored'));
        Log::notice('Company restored.', ['company_id' => $company->id, 'by' => $by->id]);
    }

    /**
     * Deleted companies the user owns and can still restore.
     *
     * @return Collection<int, Company>
     */
    public function restorable(User $user): Collection
    {
        return Company::onlyTrashed()
            ->where('purge_at', '>', now())
            ->whereIn('id', Membership::query()->where('user_id', $user->id)->where('role', CompanyRole::Owner->value)->select('company_id'))
            ->orderBy('purge_at')
            ->get();
    }

    /**
     * Queues the erasing of every company whose grace period is over.
     */
    public function purge(): int
    {
        $count = 0;

        Company::onlyTrashed()
            ->where(fn ($q) => $q->whereNull('purge_at')->orWhere('purge_at', '<=', now()))
            ->orderBy('id')
            ->each(function (Company $company) use (&$count) {
                PurgeCompany::dispatch($company->id);
                $count++;
            });

        return $count;
    }

    private function tellOwners(Company $company, User $by, CarbonInterface $purgeAt): void
    {
        $owners = Membership::query()
            ->where('company_id', $company->id)
            ->where('role', CompanyRole::Owner->value)
            ->where('status', MemberStatus::Active->value)
            ->with('user')
            ->get();

        foreach ($owners as $owner) {
            $owner->user->notify((new CompanyDeletionScheduled($company->name, $by->name, $purgeAt))->locale($owner->user->locale ?? $company->locale));
        }
    }
}
