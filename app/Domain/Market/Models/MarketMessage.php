<?php

namespace App\Domain\Market\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Market\Enums\MarketSide;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message between a company and a freelancer about an offer, with a
 * file when it has one.
 *
 * @property int $id
 * @property int $company_id
 * @property int $market_offer_id
 * @property int|null $user_id
 * @property MarketSide $side
 * @property string|null $body
 * @property string|null $file_disk
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $file_mime
 * @property int|null $file_size
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class MarketMessage extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'market_offer_id', 'user_id', 'side', 'body', 'file_disk', 'file_path', 'file_name', 'file_mime', 'file_size'];

    protected $hidden = ['file_disk', 'file_path'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'market_offer_id' => 'integer',
            'user_id' => 'integer',
            'side' => MarketSide::class,
            'file_size' => 'integer',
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
