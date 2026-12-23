<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\LeavingReason;
use App\Domain\Erp\Enums\PaymentMethod;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the company owes someone who leaves, besides their last salary: the
 * end-of-service award, leave they didn't take, and less any advance they
 * still owe. Like a payslip its amounts are copies.
 *
 * @property int $id
 * @property int $company_id
 * @property int $contract_id
 * @property int|null $user_id
 * @property string $person_name
 * @property string|null $job_title
 * @property PayrollStatus $status
 * @property string $currency
 * @property LeavingReason $reason
 * @property CarbonImmutable $service_from
 * @property CarbonImmutable $left_on
 * @property int $excluded_days
 * @property numeric-string $wage
 * @property numeric-string $award
 * @property numeric-string $leave_days
 * @property numeric-string $leave_pay
 * @property list<array{kind: string, label: string, amount: numeric-string}>|null $lines
 * @property numeric-string $advances
 * @property numeric-string $total
 * @property array<string, mixed>|null $facts
 * @property string|null $note
 * @property CarbonImmutable|null $approved_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $paid_on
 * @property PaymentMethod|null $method
 * @property string|null $reference
 * @property int|null $created_by
 * @property-read Contract $contract
 * @property-read User|null $user
 * @property-read User|null $approver
 */
class Settlement extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_settlements';

    protected $fillable = [
        'company_id', 'contract_id', 'user_id', 'person_name', 'job_title', 'status', 'currency', 'reason', 'service_from', 'left_on',
        'excluded_days', 'leave_days', 'lines', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'contract_id' => 'integer',
            'user_id' => 'integer',
            'status' => PayrollStatus::class,
            'reason' => LeavingReason::class,
            'service_from' => 'immutable_date:Y-m-d',
            'left_on' => 'immutable_date:Y-m-d',
            'excluded_days' => 'integer',
            'wage' => 'decimal:2',
            'award' => 'decimal:2',
            'leave_days' => 'decimal:2',
            'leave_pay' => 'decimal:2',
            'lines' => 'array',
            'advances' => 'decimal:2',
            'total' => 'decimal:2',
            'facts' => 'array',
            'approved_at' => 'immutable_datetime',
            'approved_by' => 'integer',
            'paid_on' => 'immutable_date:Y-m-d',
            'method' => PaymentMethod::class,
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
