<?php

namespace App\Domain\Companies\Enums;

use App\Domain\Companies\Enums\CompanyPermission as P;

/**
 * A member's role inside one company. The same user can be Owner of one
 * company and Guest in another.
 */
enum CompanyRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Member = 'member';
    case Guest = 'guest';

    /**
     * @return list<P>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => P::cases(),
            self::Admin => [
                P::UpdateCompany, P::ViewMembers, P::InviteMembers, P::ManageMembers,
                P::ManageDepartments, P::CreateProjects, P::ViewAllProjects, P::ManageAllProjects,
                P::DeleteProjects, P::ManageTeams, P::ViewReports, P::ViewUsage, P::ManageTimesheets, P::ManageFiles, P::ManageMeetings, P::ManageChat,
                P::ViewAuditLog, P::ManageClients, P::ManageHiring, P::ManageMarket, P::ManageRequests, P::ManageHandbook, P::ManageAssets, P::ErpSales, P::ErpExpenses, P::ErpPeople, P::ErpStock,
                // Not P::ErpFinance or P::ErpPayroll: what people cost and are
                // paid stays with the Owner, who can give it through a custom role.
            ],
            self::Manager => [P::ViewMembers, P::InviteMembers, P::CreateProjects, P::ManageTeams, P::ViewReports, P::ManageClients],
            self::Member => [P::ViewMembers],
            // Guests (clients, contractors) see only the projects they are added to.
            self::Guest => [],
        };
    }

    public function can(P $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Higher numbers outrank lower ones.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Owner => 50,
            self::Admin => 40,
            self::Manager => 30,
            self::Member => 20,
            self::Guest => 10,
        };
    }

    public function outranks(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    /**
     * The roles this role may give to others, when inviting or changing a
     * member's role. Nobody hands out Owner: ownership is transferred.
     *
     * @return list<self>
     */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::Owner, self::Admin => [self::Admin, self::Manager, self::Member, self::Guest],
            self::Manager => [self::Member, self::Guest],
            default => [],
        };
    }

    public function canAssign(self $role): bool
    {
        return in_array($role, $this->assignableRoles(), true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
