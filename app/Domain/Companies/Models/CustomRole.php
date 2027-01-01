<?php

namespace App\Domain\Companies\Models;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A company's own role (T-509): a name and the permissions a Member gets
 * on top of the Member role. Only permissions about the work can be
 * given; the company itself, its people and its roles stay with Owners
 * and Admins.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $description
 * @property list<string> $permissions
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CustomRole extends Model
{
    use BelongsToCompany;

    protected $table = 'company_roles';

    protected $fillable = ['name', 'description', 'permissions'];

    /** What a custom role may give, in the order the table shows them. */
    public const GRANTABLE = [
        CompanyPermission::CreateProjects,
        CompanyPermission::ViewAllProjects,
        CompanyPermission::ManageAllProjects,
        CompanyPermission::DeleteProjects,
        CompanyPermission::ManageTeams,
        CompanyPermission::ManageDepartments,
        CompanyPermission::ViewReports,
        CompanyPermission::ManageTimesheets,
        CompanyPermission::ManageClients,
        CompanyPermission::ManageHiring,
        CompanyPermission::ManageMarket,
        CompanyPermission::ManageRequests,
        CompanyPermission::ManageHandbook,
        CompanyPermission::ManageAssets,
        CompanyPermission::ManageMeetings,
        CompanyPermission::ManageFiles,
        CompanyPermission::ManageChat,
        CompanyPermission::ViewUsage,
        CompanyPermission::ViewAuditLog,
        CompanyPermission::ErpSales,
        CompanyPermission::ErpExpenses,
        CompanyPermission::ErpFinance,
        CompanyPermission::ErpPeople,
        CompanyPermission::ErpPayroll,
        CompanyPermission::ErpStock,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'created_by' => 'integer',
            'permissions' => 'array',
        ];
    }

    /**
     * @return list<string>
     */
    public static function grantableValues(): array
    {
        return array_map(fn (CompanyPermission $p) => $p->value, self::GRANTABLE);
    }

    /**
     * The permissions it gives, leaving out anything no longer grantable.
     *
     * @return list<CompanyPermission>
     */
    public function permissionList(): array
    {
        return array_values(array_filter(self::GRANTABLE, fn (CompanyPermission $p) => in_array($p->value, $this->permissions, true)));
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'custom_role_id');
    }
}
