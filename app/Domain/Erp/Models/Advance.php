<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Enums\PaymentMethod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money someone takes before their salary and pays back in monthly
 * installments. Only written down: Taskora moves no money.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property string $currency
 * @property numeric-string $amount
 * @property int $installments
 * @property CarbonImmutable $first_due_on
 * @property string|null $reason
 * @property AdvanceStatus $status
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 * @property CarbonImmutable|null $paid_on
 * @property PaymentMethod|null $method
 * @property string|null $reference
 * @property numeric-string $repaid_total
 * @property-read User|null $user
 * @property-read User|null $reviewer
 * @property-read Collection<int, AdvanceRepayment> $repayments
 */
class Advance extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_advances';

    protected $attributes = ['repaid_total' => '0.00'];

    protected $fillable = ['company_id', 'user_id', 'currency', 'amount', 'installments', 'first_due_on', 'reason', 'status'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'amount' => 'decimal:2',
            'installments' => 'integer',
            'first_due_on' => 'immutable_date:Y-m-d',
            'status' => AdvanceStatus::class,
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'paid_on' => 'immutable_date:Y-m-d',
            'method' => PaymentMethod::class,
            'repaid_total' => 'decimal:2',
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
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<AdvanceRepayment, $this>
     */
    public function repayments(): HasMany
    {
        return $this->hasMany(AdvanceRepayment::class)->orderBy('repaid_on')->orderBy('id');
    }
}
