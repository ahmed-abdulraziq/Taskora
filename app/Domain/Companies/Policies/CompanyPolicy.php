<?php

namespace App\Domain\Companies\Policies;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Models\User;

/**
 * Who may do what inside a company, by the permissions of their role
 * (CompanyRole::permissions). Rules about a specific member, such as "an
 * Admin can't remove the Owner", live in the Actions themselves.
 */
class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $this->membership($user, $company) !== null;
    }

    public function update(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::UpdateCompany);
    }

    public function delete(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::DeleteCompany);
    }

    public function export(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ExportData);
    }

    public function transferOwnership(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::TransferOwnership);
    }

    public function viewMembers(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ViewMembers);
    }

    public function inviteMembers(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::InviteMembers);
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageMembers);
    }

    public function manageDepartments(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageDepartments);
    }

    public function manageTeams(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageTeams);
    }

    /**
     * The Reports page (T-507, T-511): Owners, Admins and Managers.
     */
    public function viewReports(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ViewReports);
    }

    /**
     * The company's clients (T-508): Owners, Admins and Managers.
     */
    public function manageClients(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageClients);
    }

    /**
     * The jobs page and everyone who applied: Owners and Admins, and
     * whoever a custom role gives it to.
     */
    public function manageHiring(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageHiring);
    }

    /**
     * Posting work for freelancers, and everything up to paying them.
     */
    public function manageMarket(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageMarket);
    }

    /**
     * What people can ask the company for, and deciding on all of it.
     */
    public function manageRequests(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageRequests);
    }

    /**
     * Writing the handbook and announcements, and seeing who read them.
     */
    public function manageHandbook(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageHandbook);
    }

    /**
     * What the company lends its people, and who has each.
     */
    public function manageAssets(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ManageAssets);
    }

    /**
     * The ERP's catalogue, rates billed, quotes, statements and payments.
     */
    public function erpSales(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ErpSales);
    }

    /**
     * Everyone's expenses: approving them and paying them back.
     */
    public function erpExpenses(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ErpExpenses);
    }

    /**
     * Profit, and what people's hours cost.
     */
    public function erpFinance(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ErpFinance);
    }

    /**
     * The ERP's settings: whoever runs the company's, or its finances.
     */
    public function erpSettings(User $user, Company $company): bool
    {
        return $this->update($user, $company) || $this->erpFinance($user, $company);
    }

    public function viewUsage(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::ViewUsage);
    }

    /**
     * The company admin panel (T-509): people who run both the company's
     * settings and its members, which today means Owners and Admins.
     */
    public function administer(User $user, Company $company): bool
    {
        return $this->allows($user, $company, CompanyPermission::UpdateCompany)
            && $this->allows($user, $company, CompanyPermission::ManageMembers);
    }

    private function allows(User $user, Company $company, CompanyPermission $permission): bool
    {
        return $this->membership($user, $company)?->can($permission) ?? false;
    }

    private function membership(User $user, Company $company): ?Membership
    {
        $current = app(CurrentCompany::class);

        if ($current->id() === $company->id && $current->membership()?->user_id === $user->id) {
            return $current->membership()->isActive() ? $current->membership() : null;
        }

        return $company->activeMembershipFor($user);
    }
}
