<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\PaymentMethod;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A month's salaries for the whole company. Only written down: Taskora
 * moves no money.
 *
 * @property int $id
 * @property int $company_id
 * @property CarbonImmutable $month its first day
 * @property PayrollStatus $status
 * @property string $currency
 * @property numeric-string $gross
 * @property numeric-string $deductions
 * @property numeric-string $net
 * @property numeric-string $employer
 * @property CarbonImmutable|null $counted_to
 * @property CarbonImmutable|null $approved_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $paid_on
 * @property PaymentMethod|null $method
 * @property string|null $reference
 * @property int|null $created_by
 * @property-read User|null $approver
 * @property-read Collection<int, Payslip> $payslips
 */
class Payroll extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_payrolls';

    protected $attributes = ['gross' => '0.00', 'deductions' => '0.00', 'net' => '0.00', 'employer' => '0.00'];

    protected $fillable = ['company_id', 'month', 'status', 'currency', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'month' => 'immutable_date:Y-m-d',
            'status' => PayrollStatus::class,
            'gross' => 'decimal:2',
            'deductions' => 'decimal:2',
            'net' => 'decimal:2',
            'employer' => 'decimal:2',
            'counted_to' => 'immutable_date:Y-m-d',
            'approved_at' => 'immutable_datetime',
            'approved_by' => 'integer',
            'paid_on' => 'immutable_date:Y-m-d',
            'method' => PaymentMethod::class,
            'created_by' => 'integer',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === PayrollStatus::Draft;
    }

    public function lastDay(): CarbonImmutable
    {
        return $this->month->endOfMonth()->startOfDay();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class)->orderBy('person_name')->orderBy('id');
    }
}
