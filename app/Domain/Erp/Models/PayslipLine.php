<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\PayslipLineKind;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $company_id
 * @property int $payslip_id
 * @property PayslipLineKind $kind
 * @property string|null $label what someone wrote, on lines added by hand
 * @property numeric-string $amount
 * @property int|null $advance_id
 */
class PayslipLine extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_payslip_lines';

    protected $fillable = ['company_id', 'payslip_id', 'kind', 'label', 'amount', 'advance_id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'payslip_id' => 'integer',
            'kind' => PayslipLineKind::class,
            'amount' => 'decimal:2',
            'advance_id' => 'integer',
        ];
    }
}
