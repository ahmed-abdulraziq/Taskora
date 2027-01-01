<?php

namespace App\Domain\Companies\Models;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * One user's place in one company: role, status, job title, department and
 * direct manager. Stored in company_user.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property CompanyRole $role
 * @property int|null $custom_role_id A company role (T-509) adding permissions to a Member
 * @property bool $via_market A Guest here for a marketplace agreement: takes no seat, leaves with it
 * @property MemberStatus $status
 * @property Carbon|null $deactivated_at
 * @property int|null $deactivated_by
 * @property string|null $job_title
 * @property int|null $department_id
 * @property int|null $manager_id
 * @property Carbon|null $joined_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Company $company
 * @property-read User $user
 * @property-read Department|null $department
 * @property-read User|null $manager
 */
class Membership extends Pivot
{
    protected $table = 'company_user';

    public $incrementing = true;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'department_id' => 'integer',
            'manager_id' => 'integer',
            'custom_role_id' => 'integer',
            'role' => CompanyRole::class,
            'via_market' => 'boolean',
            'status' => MemberStatus::class,
            'joined_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'deactivated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function isActive(): bool
    {
        return $this->status === MemberStatus::Active;
    }

    /**
     * @return BelongsTo<CustomRole, $this>
     */
    public function customRole(): BelongsTo
    {
        return $this->belongsTo(CustomRole::class, 'custom_role_id');
    }

    /**
     * What the member may do: their role's permissions, plus their custom
     * role's when they are a Member (T-509).
     *
     * @return list<CompanyPermission>
     */
    public function permissions(): array
    {
        if (! $this->isActive()) {
            return [];
        }

        $permissions = $this->role->permissions();
        $custom = $this->role === CompanyRole::Member ? $this->loadedCustomRole() : null;

        foreach ($custom?->permissionList() ?? [] as $permission) {
            if (! in_array($permission, $permissions, true)) {
                $permissions[] = $permission;
            }
        }

        return $permissions;
    }

    public function can(CompanyPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Looked up once per membership, without the lazy-loading guard: a
     * membership is often checked on its own, outside any list.
     */
    private function loadedCustomRole(): ?CustomRole
    {
        if ($this->custom_role_id === null) {
            return null;
        }

        if (! $this->relationLoaded('customRole')) {
            $this->setRelation('customRole', CustomRole::withoutGlobalScopes()
                ->where('company_id', $this->company_id)
                ->whereKey($this->custom_role_id)
                ->first());
        }

        $role = $this->getRelation('customRole');

        return $role instanceof CustomRole ? $role : null;
    }
}
