<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\RepaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Part of an advance that came back, off a salary or in cash.
 *
 * @property int $id
 * @property int $company_id
 * @property int $advance_id
 * @property int|null $payslip_id the payslip it came off
 * @property int|null $settlement_id the settlement it came off
 * @property numeric-string $amount
 * @property CarbonImmutable $repaid_on
 * @property RepaymentMethod $method
 * @property string|null $note
 * @property int|null $created_by
 */
class AdvanceRepayment extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_advance_repayments';

    protected $fillable = ['company_id', 'advance_id', 'payslip_id', 'settlement_id', 'amount', 'repaid_on', 'method', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'advance_id' => 'integer',
            'payslip_id' => 'integer',
            'settlement_id' => 'integer',
            'amount' => 'decimal:2',
            'repaid_on' => 'immutable_date:Y-m-d',
            'method' => RepaymentMethod::class,
            'created_by' => 'integer',
        ];
    }
}
