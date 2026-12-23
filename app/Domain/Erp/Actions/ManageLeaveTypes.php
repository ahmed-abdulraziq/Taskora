<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\LeaveAllowance;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The kinds of leave a company gives, and how much of them each person
 * gets when that isn't what the type says.
 */
class ManageLeaveTypes
{
    public const MAX_TYPES = 30;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, User $actor, array $data): LeaveType
    {
        if (LeaveType::query()->count() >= self::MAX_TYPES) {
            throw ValidationException::withMessages(['name' => __('erp.errors.leave_types_limit', ['n' => self::MAX_TYPES])]);
        }

        return $this->write(new LeaveType(['company_id' => $company->id]), $actor, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(LeaveType $type, User $actor, array $data): LeaveType
    {
        return $this->write($type, $actor, $data);
    }

    public function delete(LeaveType $type, User $actor): void
    {
        if (LeaveRequest::query()->where('leave_type_id', $type->id)->exists()) {
            throw ValidationException::withMessages(['type' => __('erp.errors.leave_type_used')]);
        }

        $type->delete();
        AuditLog::record($actor, 'erp.leave_type_removed', null, ['name' => $type->name]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function setAllowance(Company $company, User $actor, int $personId, array $data): LeaveAllowance
    {
        $type = LeaveType::query()->find((int) $data['leave_type_id'])
            ?? throw ValidationException::withMessages(['leave_type_id' => __('erp.errors.unknown_target')]);

        if ($type->yearly_days === null && ($data['days'] ?? null) === null && (float) ($data['adjustment'] ?? 0) !== 0.0) {
            throw ValidationException::withMessages(['adjustment' => __('erp.errors.leave_unlimited')]);
        }

        $allowance = LeaveAllowance::query()->updateOrCreate(
            ['company_id' => $company->id, 'user_id' => $personId, 'leave_type_id' => $type->id, 'year' => $data['year']],
            ['days' => $data['days'] ?? null, 'adjustment' => $data['adjustment'] ?? 0],
        );
        AuditLog::record($actor, 'erp.leave_allowance_set', $type, [
            'user_id' => $personId, 'name' => $type->name, 'year' => $data['year'], 'days' => $allowance->days ?? $type->yearly_days ?? '-', 'adjustment' => $allowance->adjustment,
        ]);

        return $allowance;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(LeaveType $type, User $actor, array $data): LeaveType
    {
        $parentId = $data['parent_id'] ?? null;

        if ($parentId !== null) {
            $parent = LeaveType::query()->whereNull('parent_id')->find((int) $parentId);
            $hasChildren = $type->exists && LeaveType::query()->where('parent_id', $type->id)->exists();

            // One level: a balance others use doesn't use another itself.
            if (! $parent || $parent->id === $type->id || $hasChildren) {
                throw ValidationException::withMessages(['parent_id' => __('erp.errors.leave_parent')]);
            }
        }

        $type->fill([
            'name' => trim((string) $data['name']),
            'paid' => $data['paid'] ?? true,
            'pay_steps' => ($data['paid'] ?? true) && ! empty($data['pay_steps'])
                ? array_map(fn (array $step) => ['days' => (int) $step['days'], 'percent' => (string) $step['percent']], array_values($data['pay_steps']))
                : null,
            'yearly_days' => $data['yearly_days'] ?? null,
            'counts_weekends' => $data['counts_weekends'] ?? false,
            'parent_id' => $parentId,
        ]);

        if (array_key_exists('archived', $data)) {
            $type->archived_at = $data['archived'] ? ($type->archived_at ?? now()->toImmutable()) : null;
        }

        $type->save();
        AuditLog::record($actor, 'erp.leave_type_saved', $type, ['name' => $type->name]);

        return $type;
    }
}
