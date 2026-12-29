<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * One person's year of one leave type, where it differs from the type's.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int $leave_type_id
 * @property int $year
 * @property numeric-string|null $days null for the type's own
 * @property numeric-string $adjustment
 */
class LeaveAllowance extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_leave_allowances';

    protected $fillable = ['company_id', 'user_id', 'leave_type_id', 'year', 'days', 'adjustment'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'leave_type_id' => 'integer',
            'year' => 'integer',
            'days' => 'decimal:1',
            'adjustment' => 'decimal:1',
        ];
    }
}
