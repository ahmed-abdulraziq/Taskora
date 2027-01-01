<?php

namespace App\Domain\Companies\Support;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Models\PlanLimit;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\Expense;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Hiring\Models\JobApplication;
use App\Domain\Market\Models\MarketDelivery;
use App\Domain\Market\Models\MarketMessage;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Usage limits, so a free service stays affordable to run.
 *
 * A company's limits come from its plan (plan_limits; "free" by default),
 * raised per company through companies.limit_overrides. The number of
 * companies one person can own is in config/taskora.php.
 */
class UsageLimits
{
    /**
     * @return array<string, int>
     */
    public function limitsFor(Company $company): array
    {
        $plan = $company->plan ?? PlanLimit::default();
        $limits = [];

        foreach (PlanLimit::LIMITS as $key) {
            $limits[$key] = (int) ($company->limit_overrides[$key] ?? $plan->getAttribute($key));
        }

        return $limits;
    }

    /**
     * Current use against each limit. Storage counts every stored version
     * of every file, the trash included, in megabytes.
     *
     * @return array<string, array{used: int, limit: int}>
     */
    public function usageFor(Company $company): array
    {
        $limits = $this->limitsFor($company);

        return [
            'members' => ['used' => $this->seatsUsed($company), 'limit' => $limits['max_members']],
            'departments' => ['used' => $company->departments()->count(), 'limit' => $limits['max_departments']],
            'projects' => ['used' => $this->projectsUsed($company), 'limit' => $limits['max_projects']],
            'storage_mb' => ['used' => (int) ceil($this->storageBytesUsed($company) / 1048576), 'limit' => $limits['max_storage_mb']],
        ];
    }

    /**
     * Active members plus pending invitations: an invitation holds a seat.
     * A freelancer here for an agreement takes none.
     */
    public function seatsUsed(Company $company): int
    {
        $members = $company->memberships()->where('status', MemberStatus::Active)->where('via_market', false)->count();
        $invites = Invitation::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->pending()
            ->count();

        return $members + $invites;
    }

    public function ensureCanAddMembers(Company $company, int $count = 1, bool $hasReservedSeat = false, string $field = 'email'): void
    {
        $limit = $this->limitsFor($company)['max_members'];
        $used = $this->seatsUsed($company) - ($hasReservedSeat ? 1 : 0);

        if ($used + $count > $limit) {
            throw ValidationException::withMessages([
                $field => __('companies.limits.members', ['limit' => $limit]),
            ]);
        }
    }

    public function ensureCanAddDepartment(Company $company): void
    {
        $limit = $this->limitsFor($company)['max_departments'];

        if ($company->departments()->count() >= $limit) {
            throw ValidationException::withMessages([
                'name' => __('companies.limits.departments', ['limit' => $limit]),
            ]);
        }
    }

    /**
     * Projects that aren't archived. Archiving one frees its place.
     */
    public function projectsUsed(Company $company): int
    {
        return Project::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereNull('archived_at')
            ->count();
    }

    public function ensureCanAddProject(Company $company): void
    {
        $limit = $this->limitsFor($company)['max_projects'];

        if ($this->projectsUsed($company) >= $limit) {
            throw ValidationException::withMessages([
                'name' => __('companies.limits.projects', ['limit' => $limit]),
            ]);
        }
    }

    /**
     * What the company keeps on the platform. Files in its own storage
     * take none of the plan's space.
     */
    public function storageBytesUsed(Company $company): int
    {
        $own = StorageConnection::DISK_PREFIX.'%';

        return (int) FileVersion::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereNull('copy_of_id')
            ->where('disk', 'not like', $own)
            ->sum('size')
            + (int) Expense::withoutGlobalScopes()->where('company_id', $company->id)->where('receipt_disk', 'not like', $own)->sum('receipt_size')
            + (int) Contract::withoutGlobalScopes()->where('company_id', $company->id)->where('file_disk', 'not like', $own)->sum('file_size')
            + (int) JobApplication::withoutGlobalScopes()->where('company_id', $company->id)->where('cv_disk', 'not like', $own)->sum('cv_size')
            + (int) MarketMessage::withoutGlobalScopes()->where('company_id', $company->id)->where('file_disk', 'not like', $own)->sum('file_size')
            + (int) MarketDelivery::withoutGlobalScopes()->where('company_id', $company->id)->where('file_disk', 'not like', $own)->sum('file_size');
    }

    /**
     * Checks one upload against the file size limit and what's left of the
     * company's storage, unless it goes to storage of its own.
     */
    public function ensureCanStore(Company $company, int $bytes, string $field = 'file'): void
    {
        $limits = $this->limitsFor($company);

        if ($bytes > $limits['max_file_size_mb'] * 1048576) {
            throw ValidationException::withMessages([
                $field => __('files.errors.too_big', ['limit' => $limits['max_file_size_mb']]),
            ]);
        }

        if (StorageConnection::activeFor($company->id)) {
            return;
        }

        if ($this->storageBytesUsed($company) + $bytes > $limits['max_storage_mb'] * 1048576) {
            throw ValidationException::withMessages([
                $field => __('files.errors.storage_full', ['limit' => $limits['max_storage_mb']]),
            ]);
        }
    }

    public function ensureCanCreateCompany(User $user): void
    {
        $limit = (int) config('taskora.limits.companies_per_user');
        $owned = Company::query()
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id)->where('role', 'owner'))
            ->count();

        if ($owned >= $limit) {
            throw ValidationException::withMessages([
                'name' => __('companies.limits.companies', ['limit' => $limit]),
            ]);
        }
    }
}
