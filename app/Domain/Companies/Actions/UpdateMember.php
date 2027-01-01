<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\UsageLimits;
use Illuminate\Validation\ValidationException;

/**
 * Changes a member's role, job title, department or direct manager.
 *
 * - Only someone who outranks the member may change them (an Admin can't
 *   edit another Admin or the Owner), and only to a role they may give.
 * - Ownership moves only through TransferOwnership.
 * - Nobody can be their own manager, directly or through a chain.
 * - A custom role (T-509) makes the member a Member with that role's
 *   extra permissions; any other role clears it.
 */
class UpdateMember
{
    public function __construct(private UsageLimits $limits) {}

    /**
     * @param  array{role?: CompanyRole|null, custom_role_id?: int|null, job_title?: string|null, department_id?: int|null, manager_id?: int|null}  $data
     */
    public function handle(Membership $member, Membership $actor, array $data): Membership
    {
        $editingSelf = $member->is($actor);
        $previousRole = null;
        $previousName = $this->roleName($member);
        $customRole = null;

        if (array_key_exists('custom_role_id', $data) && $data['custom_role_id'] !== null) {
            $customRole = CustomRole::query()->where('company_id', $member->company_id)->whereKey($data['custom_role_id'])->first();

            if (! $customRole || (isset($data['role']) && $data['role'] !== CompanyRole::Member)) {
                throw ValidationException::withMessages(['role' => __('companies.errors.role_not_allowed')]);
            }

            // Nor may someone hand out a permission they don't have.
            foreach ($customRole->id === $member->custom_role_id ? [] : $customRole->permissionList() as $permission) {
                if (! $actor->can($permission)) {
                    throw ValidationException::withMessages(['role' => __('companies.errors.role_beyond_yours')]);
                }
            }

            $data['role'] = CompanyRole::Member;
        }

        if (! $editingSelf && ! $actor->role->outranks($member->role)) {
            throw ValidationException::withMessages(['role' => __('companies.errors.cannot_edit_member')]);
        }

        if (array_key_exists('role', $data) && $data['role'] !== null && $data['role'] !== $member->role) {
            if ($editingSelf || $member->role === CompanyRole::Owner || ! $actor->role->canAssign($data['role'])) {
                throw ValidationException::withMessages(['role' => __('companies.errors.role_not_allowed')]);
            }

            $previousRole = $member->role;

            // A freelancer the company keeps takes a seat like anyone.
            if ($member->via_market) {
                $this->limits->ensureCanAddMembers($member->company, field: 'role');
                $member->via_market = false;
            }

            $member->role = $data['role'];
        }

        if (array_key_exists('custom_role_id', $data) || $member->role !== CompanyRole::Member) {
            if ($editingSelf && $customRole?->id !== $member->custom_role_id) {
                throw ValidationException::withMessages(['role' => __('companies.errors.role_not_allowed')]);
            }

            $member->custom_role_id = $member->role === CompanyRole::Member ? $customRole?->id : null;
            $member->unsetRelation('customRole');
        }

        if (array_key_exists('job_title', $data)) {
            $member->job_title = $data['job_title'];
        }

        if (array_key_exists('department_id', $data)) {
            $departmentId = $data['department_id'];

            if ($departmentId !== null && ! Department::query()->where('company_id', $member->company_id)->whereKey($departmentId)->exists()) {
                throw ValidationException::withMessages(['department_id' => __('companies.errors.unknown_department')]);
            }

            $member->department_id = $departmentId;
        }

        if (array_key_exists('manager_id', $data)) {
            $member->manager_id = $this->validManager($member, $data['manager_id']);
        }

        $member->save();

        $name = $this->roleName($member);

        if ($previousRole !== null || $name !== $previousName) {
            AuditLog::record($actor->user_id, 'member.role_changed', $member, [
                'member' => $member->user->name,
                'user_id' => $member->user_id,
                'from' => $previousName,
                'to' => $name,
            ]);
        }

        return $member;
    }

    /**
     * The role as the audit log names it: the custom role's own name, or
     * the built-in role's key (translated when shown).
     */
    private function roleName(Membership $member): string
    {
        if ($member->custom_role_id !== null) {
            $name = CustomRole::query()->where('company_id', $member->company_id)->whereKey($member->custom_role_id)->value('name');

            if (is_string($name)) {
                return $name;
            }
        }

        return $member->role->value;
    }

    private function validManager(Membership $member, ?int $managerId): ?int
    {
        if ($managerId === null) {
            return null;
        }

        if ($managerId === $member->user_id) {
            throw ValidationException::withMessages(['manager_id' => __('companies.errors.manager_self')]);
        }

        $managers = Membership::query()
            ->where('company_id', $member->company_id)
            ->pluck('manager_id', 'user_id')
            ->map(fn ($id) => $id === null ? null : (int) $id);

        if (! $managers->has($managerId)) {
            throw ValidationException::withMessages(['manager_id' => __('companies.errors.unknown_member')]);
        }

        // Walk up from the new manager: reaching this member means a loop.
        $seen = [];
        for ($id = $managerId; $id !== null && ! isset($seen[$id]); $id = $managers->get($id)) {
            if ($id === $member->user_id) {
                throw ValidationException::withMessages(['manager_id' => __('companies.errors.manager_cycle')]);
            }
            $seen[$id] = true;
        }

        return $managerId;
    }
}
