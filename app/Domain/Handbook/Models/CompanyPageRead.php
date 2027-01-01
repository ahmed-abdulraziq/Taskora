<?php

namespace App\Domain\Handbook\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone opened a page, and maybe said they read it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $company_page_id
 * @property int $user_id
 * @property CarbonImmutable $read_at
 * @property CarbonImmutable|null $confirmed_at
 */
class CompanyPageRead extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['company_id', 'company_page_id', 'user_id', 'read_at', 'confirmed_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'company_page_id' => 'integer',
            'user_id' => 'integer',
            'read_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }
}
