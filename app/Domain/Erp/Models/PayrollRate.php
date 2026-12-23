<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\PayrollScheme;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An insurance's or a tax's rates from a day on. The company changes them
 * itself, so a new rate needs no new version of Taskora.
 *
 * Insurance: employee and employer (percent), min and max (the wage it's
 * worked out on), base (basic_housing or gross) and partial (days or
 * months, see PayrollMath::insuredShare()).
 * Tax: exemption, brackets [{to, percent}], floors [{over, percent}] and
 * levy (percent of the gross).
 *
 * @property int $id
 * @property int $company_id
 * @property PayrollScheme $scheme
 * @property CarbonImmutable $effective_from
 * @property array<string, mixed> $data
 */
class PayrollRate extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_payroll_rates';

    protected $fillable = ['company_id', 'scheme', 'effective_from', 'data'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'scheme' => PayrollScheme::class,
            'effective_from' => 'immutable_date:Y-m-d',
            'data' => 'array',
        ];
    }
}
