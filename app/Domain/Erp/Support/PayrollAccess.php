<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Support\CurrentCompany;
use App\Models\User;

/**
 * Who sees salaries. erp.payroll runs contracts and payroll; only Owners
 * have it until they give it. Everyone else sees their own contract, and
 * their payslips once they're approved.
 *
 * Nobody but an Owner changes their own contract or payslip.
 */
class PayrollAccess
{
    public function __construct(private CurrentCompany $current) {}

    public function runs(): bool
    {
        return $this->current->can(CompanyPermission::ErpPayroll);
    }

    public function authorize(): void
    {
        abort_unless($this->runs(), 403);
    }

    public function canChange(User $user, ?int $personId): bool
    {
        return $this->runs() && ($personId !== $user->id || $this->current->membership()?->role === CompanyRole::Owner);
    }

    public function authorizeChange(User $user, ?int $personId): void
    {
        abort_unless($this->canChange($user, $personId), 403);
    }
}
