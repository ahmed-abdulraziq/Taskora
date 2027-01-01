<?php

namespace App\Domain\Assets\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A laptop, a car, a phone: something the company lends its people.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $category
 * @property string|null $serial
 * @property string|null $note
 * @property CarbonImmutable|null $retired_at
 * @property-read AssetCustody|null $current
 */
class CompanyAsset extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'category', 'serial', 'note', 'retired_at'];

    protected function casts(): array
    {
        return ['company_id' => 'integer', 'retired_at' => 'immutable_datetime'];
    }

    /**
     * @return HasMany<AssetCustody, $this>
     */
    public function custodies(): HasMany
    {
        return $this->hasMany(AssetCustody::class);
    }

    /**
     * Who has it now.
     *
     * @return HasOne<AssetCustody, $this>
     */
    public function current(): HasOne
    {
        return $this->hasOne(AssetCustody::class)->whereNull('returned_on');
    }
}
