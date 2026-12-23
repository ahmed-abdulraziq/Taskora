<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What paying someone takes besides their contract: their ID or residence
 * permit, and their bank account. The two numbers are kept encrypted.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string|null $id_number
 * @property CarbonImmutable|null $id_expires_on
 * @property string|null $bank_name
 * @property string|null $iban
 * @property CarbonImmutable|null $id_reminded_at
 * @property-read User $user
 */
class EmployeeFile extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_employee_files';

    protected $fillable = ['company_id', 'user_id', 'id_number', 'id_expires_on', 'bank_name', 'iban'];

    protected $hidden = ['id_number', 'iban'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'id_number' => 'encrypted',
            'id_expires_on' => 'immutable_date:Y-m-d',
            'iban' => 'encrypted',
            'id_reminded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
