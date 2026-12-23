<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes and removes a company's own roles (T-509). Removing one
 * leaves its members as plain Members.
 */
class ManageCustomRoles
{
    public const MAX_ROLES = 30;

    /**
     * @param  array{name: string, description?: string|null, permissions: list<string>}  $data
     */
    public function create(User $actor, array $data): CustomRole
    {
        if (CustomRole::query()->count() >= self::MAX_ROLES) {
            throw ValidationException::withMessages(['name' => __('companies.custom_roles.errors.limit', ['n' => self::MAX_ROLES])]);
        }

        $this->ensureUniqueName($data['name']);

        $role = new CustomRole;
        $role->fill($this->fields($data));
        $role->created_by = $actor->id;
        $role->save();

        AuditLog::record($actor, 'role.created', $role, ['name' => $role->name, 'permissions' => count($role->permissions)]);

        return $role;
    }

    /**
     * @param  array{name: string, description?: string|null, permissions: list<string>}  $data
     */
    public function update(CustomRole $role, User $actor, array $data): CustomRole
    {
        $this->ensureUniqueName($data['name'], $role->id);

        $role->fill($this->fields($data))->save();

        AuditLog::record($actor, 'role.updated', $role, ['name' => $role->name, 'permissions' => count($role->permissions)]);

        return $role;
    }

    public function delete(CustomRole $role, User $actor): int
    {
        return DB::transaction(function () use ($role, $actor) {
            $members = Membership::query()->where('custom_role_id', $role->id)->update(['custom_role_id' => null]);
            $role->delete();

            AuditLog::record($actor, 'role.deleted', null, ['name' => $role->name, 'members' => $members]);

            return $members;
        });
    }

    /**
     * @param  array{name: string, description?: string|null, permissions: list<string>}  $data
     * @return array{name: string, description: string|null, permissions: list<string>}
     */
    private function fields(array $data): array
    {
        $grantable = CustomRole::grantableValues();

        return [
            'name' => trim($data['name']),
            'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            // Kept in the table's order, unknown ones dropped.
            'permissions' => array_values(array_intersect($grantable, $data['permissions'])),
        ];
    }

    private function ensureUniqueName(string $name, ?int $except = null): void
    {
        $taken = CustomRole::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('companies.custom_roles.errors.taken')]);
        }
    }
}
