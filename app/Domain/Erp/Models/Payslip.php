<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person's pay for a month, line by line. Its amounts are copies, so
 * a later contract or rate never changes it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $payroll_id
 * @property int|null $user_id
 * @property string $person_name
 * @property string|null $job_title
 * @property numeric-string $gross
 * @property numeric-string $deductions
 * @property numeric-string $net
 * @property numeric-string $employer
 * @property numeric-string|null $advance_amount
 * @property array<string, string>|null $overtime hours by OvertimeKind
 * @property array<string, mixed>|null $facts
 * @property-read User|null $user
 * @property-read Payroll $payroll
 * @property-read Collection<int, PayslipLine> $lines
 */
class Payslip extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_payslips';

    protected $attributes = ['gross' => '0.00', 'deductions' => '0.00', 'net' => '0.00', 'employer' => '0.00'];

    protected $fillable = ['company_id', 'payroll_id', 'user_id', 'person_name', 'job_title'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'payroll_id' => 'integer',
            'user_id' => 'integer',
            'gross' => 'decimal:2',
            'deductions' => 'decimal:2',
            'net' => 'decimal:2',
            'employer' => 'decimal:2',
            'advance_amount' => 'decimal:2',
            'overtime' => 'array',
            'facts' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Payroll, $this>
     */
    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    /**
     * @return HasMany<PayslipLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class)->orderBy('id');
    }
}
