<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Support\UsageLimits;
use Illuminate\Validation\ValidationException;

/**
 * Creates or renames a department, and sets its parent and head. A
 * department can't sit under itself or one of its own sub-departments, and
 * its head must be a member of the company.
 */
class SaveDepartment
{
    public function __construct(private UsageLimits $limits) {}

    /**
     * @param  array{name: string, parent_id?: int|null, head_user_id?: int|null}  $data
     */
    public function handle(Company $company, array $data, ?Department $department = null): Department
    {
        if (! $department) {
            $this->limits->ensureCanAddDepartment($company);
            $department = new Department(['company_id' => $company->id]);
        }

        $parentId = $data['parent_id'] ?? null;

        if ($parentId !== null) {
            $parent = Department::query()->where('company_id', $company->id)->find($parentId);

            if (! $parent || ($department->exists && $department->isSelfOrDescendant($parent))) {
                throw ValidationException::withMessages(['parent_id' => __('companies.errors.department_cycle')]);
            }
        }

        $headId = $data['head_user_id'] ?? null;

        if ($headId !== null && ! $company->memberships()->where('user_id', $headId)->exists()) {
            throw ValidationException::withMessages(['head_user_id' => __('companies.errors.unknown_member')]);
        }

        $department->fill([
            'name' => $data['name'],
            'parent_id' => $parentId,
            'head_user_id' => $headId,
        ])->save();

        return $department;
    }
}
