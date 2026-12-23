<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone the company buys its products from.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $contact_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $tax_number
 * @property string|null $address
 * @property string|null $note
 * @property CarbonImmutable|null $archived_at
 */
class Supplier extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_suppliers';

    protected $fillable = ['company_id', 'name', 'contact_name', 'email', 'phone', 'tax_number', 'address', 'note'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}
