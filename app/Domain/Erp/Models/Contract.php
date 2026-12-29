<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\ContractKind;
use App\Domain\Erp\Enums\PayrollScheme;
use App\Domain\Erp\Support\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What someone is paid, from a day until another. A raise or a renewal is
 * a new contract after this one, so the past keeps its amounts.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property string $person_name
 * @property ContractKind $kind
 * @property string|null $job_title
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property CarbonImmutable|null $probation_ends_on
 * @property string $currency
 * @property numeric-string $basic
 * @property numeric-string $housing
 * @property numeric-string $transport
 * @property numeric-string $other
 * @property PayrollScheme|null $insurance
 * @property numeric-string|null $insurance_wage
 * @property bool $taxed
 * @property string|null $note
 * @property CarbonImmutable|null $ended_at
 * @property string|null $end_reason
 * @property CarbonImmutable|null $end_reminded_at
 * @property CarbonImmutable|null $probation_reminded_at
 * @property string|null $file_disk
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $file_mime
 * @property int|null $file_size
 * @property int|null $created_by
 * @property-read User|null $user
 */
class Contract extends Model
{
    use BelongsToCompany;

    /** The parts of a month's pay, each a line on the payslip. */
    public const PARTS = ['basic', 'housing', 'transport', 'other'];

    protected $table = 'erp_contracts';

    protected $attributes = ['housing' => '0.00', 'transport' => '0.00', 'other' => '0.00', 'taxed' => false];

    protected $fillable = [
        'company_id', 'user_id', 'person_name', 'kind', 'job_title', 'starts_on', 'ends_on', 'probation_ends_on', 'currency',
        'basic', 'housing', 'transport', 'other', 'insurance', 'insurance_wage', 'taxed', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'kind' => ContractKind::class,
            'starts_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'probation_ends_on' => 'immutable_date:Y-m-d',
            'basic' => 'decimal:2',
            'housing' => 'decimal:2',
            'transport' => 'decimal:2',
            'other' => 'decimal:2',
            'insurance' => PayrollScheme::class,
            'insurance_wage' => 'decimal:2',
            'taxed' => 'boolean',
            'ended_at' => 'immutable_datetime',
            'end_reminded_at' => 'immutable_datetime',
            'probation_reminded_at' => 'immutable_datetime',
            'file_size' => 'integer',
            'created_by' => 'integer',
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
     * @return numeric-string
     */
    public function gross(): string
    {
        return Money::sum([$this->basic, $this->housing, $this->transport, $this->other]);
    }

    public function covers(string $day): bool
    {
        return $this->starts_on->toDateString() <= $day && ($this->ends_on === null || $this->ends_on->toDateString() >= $day);
    }
}
