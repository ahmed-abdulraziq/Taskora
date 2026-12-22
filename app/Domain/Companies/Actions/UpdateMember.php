<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use Illuminate\Validation\ValidationException;

/**
 * Changes a member's role, job title, department or direct manager.
 *
 * - Only someone who outranks the member may change them (an Admin can't
 *   edit another Admin or the Owner), and only to a role they may give.
 * - Ownership moves only through TransferOwnership.
 * - Nobody can be their own manager, directly or through a chain.
 */
class UpdateMember
{
    /**
     * @param  array{role?: CompanyRole|null, job_title?: string|null, department_id?: int|null, manager_id?: int|null}  $data
     */
    public function handle(Membership $member, Membership $actor, array $data): Membership
    {
        $editingSelf = $member->is($actor);
        $previousRole = null;

        if (! $editingSelf && ! $actor->role->outranks($member->role)) {
            throw ValidationException::withMessages(['role' => __('companies.errors.cannot_edit_member')]);
        }

        if (array_key_exists('role', $data) && $data['role'] !== null && $data['role'] !== $member->role) {
            if ($editingSelf || $member->role === CompanyRole::Owner || ! $actor->role->canAssign($data['role'])) {
                throw ValidationException::withMessages(['role' => __('companies.errors.role_not_allowed')]);
            }

            $previousRole = $member->role;
            $member->role = $data['role'];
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

        if ($previousRole !== null) {
            AuditLog::record($actor->user_id, 'member.role_changed', $member, [
                'member' => $member->user->name,
                'user_id' => $member->user_id,
                'from' => $previousRole->value,
                'to' => $member->role->value,
            ]);
        }

        return $member;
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
