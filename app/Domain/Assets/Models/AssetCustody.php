<?php

namespace App\Domain\Assets\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person having one thing, from a day until they give it back.
 *
 * @property int $id
 * @property int $company_id
 * @property int $company_asset_id
 * @property int|null $user_id
 * @property string $person_name
 * @property CarbonImmutable $given_on
 * @property CarbonImmutable|null $due_on
 * @property string|null $given_note
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $returned_on
 * @property string|null $returned_note
 * @property CarbonImmutable|null $reminded_at
 * @property-read CompanyAsset $asset
 * @property-read User|null $user
 */
class AssetCustody extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'company_asset_id', 'user_id', 'person_name', 'given_on', 'due_on', 'given_note', 'confirmed_at', 'returned_on', 'returned_note', 'reminded_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'company_asset_id' => 'integer',
            'user_id' => 'integer',
            'given_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'confirmed_at' => 'immutable_datetime',
            'returned_on' => 'immutable_date',
            'reminded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<CompanyAsset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(CompanyAsset::class, 'company_asset_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
