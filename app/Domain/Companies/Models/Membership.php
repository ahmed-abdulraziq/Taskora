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
            'role' => CompanyRole::class,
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

    public function can(CompanyPermission $permission): bool
    {
        return $this->isActive() && $this->role->can($permission);
    }
}
