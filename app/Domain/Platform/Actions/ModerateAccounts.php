<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\PlanLimit;
use App\Domain\Platform\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What a platform admin can change (T-605): suspend and restore people and
 * companies, and raise one company's limits (T-604). Each change is
 * logged with who made it.
 */
class ModerateAccounts
{
    /**
     * Signs the person out everywhere and keeps them out.
     */
    public function suspendUser(User $user, User $admin, string $reason): void
    {
        if ($user->is($admin) || $user->isSuperAdmin()) {
            throw ValidationException::withMessages(['reason' => __('platform.errors.suspend_admin')]);
        }

        DB::transaction(function () use ($user, $reason) {
            $user->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason, 'remember_token' => null])->save();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });

        PlatformAuditLog::record($admin, 'user.suspended', $user, ['reason' => $reason]);
    }

    public function restoreUser(User $user, User $admin): void
    {
        $user->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        PlatformAuditLog::record($admin, 'user.restored', $user);
    }

    /**
     * Closes the company to everyone in it, with nothing deleted.
     */
    public function suspendCompany(Company $company, User $admin, string $reason): void
    {
        $company->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason])->save();
        PlatformAuditLog::record($admin, 'company.suspended', $company, ['reason' => $reason]);
    }

    public function restoreCompany(Company $company, User $admin): void
    {
        $company->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        PlatformAuditLog::record($admin, 'company.restored', $company);
    }

    /**
     * Sets the company's own limits; null keeps its plan's.
     *
     * @param  array<string, int|null>  $limits  keyed by PlanLimit::LIMITS
     */
    public function setLimits(Company $company, User $admin, array $limits): void
    {
        $before = $company->limit_overrides ?? [];
        $after = [];

        foreach (PlanLimit::LIMITS as $key) {
            if (isset($limits[$key])) {
                $after[$key] = (int) $limits[$key];
            }
        }

        if ($after == $before) {
            return;
        }

        $company->forceFill(['limit_overrides' => $after === [] ? null : $after])->save();
        PlatformAuditLog::record($admin, 'company.limits', $company, ['from' => $before, 'to' => $after]);
    }
}
