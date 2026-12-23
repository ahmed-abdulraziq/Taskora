<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of leave the company gives, and how many days of it a year.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property bool $paid
 * @property list<array{days: int, percent: string}>|null $pay_steps what paid leave pays as it goes on, and nothing after
 * @property numeric-string|null $yearly_days null for no limit
 * @property bool $counts_weekends
 * @property int|null $parent_id the type whose balance it also uses
 * @property CarbonImmutable|null $archived_at
 */
class LeaveType extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_leave_types';

    protected $fillable = ['company_id', 'name', 'paid', 'pay_steps', 'yearly_days', 'counts_weekends', 'parent_id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'paid' => 'boolean',
            'pay_steps' => 'array',
            'yearly_days' => 'decimal:1',
            'counts_weekends' => 'boolean',
            'parent_id' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
