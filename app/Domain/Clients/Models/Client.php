<?php

namespace App\Domain\Clients\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A company the company works for (T-508). Projects are done for a
 * client, and the hours logged on them make the client's hours report.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $contact_name
 * @property string|null $contact_email
 * @property string|null $notes
 * @property array<string, string>|null $legal Registered name, tax number and address (ERP)
 * @property int|null $payment_days Days to pay a statement; null follows the company's (ERP)
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Client extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'contact_name', 'contact_email', 'notes'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'legal' => 'array',
            'payment_days' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Its own page, once turned on.
     *
     * @return HasOne<ClientPage, $this>
     */
    public function page(): HasOne
    {
        return $this->hasOne(ClientPage::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
