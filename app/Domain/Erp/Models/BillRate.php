<?php

namespace App\Domain\Erp\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an hour is billed at: for one project, one client or one person,
 * or for everything when none is set.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $project_id
 * @property int|null $client_id
 * @property int|null $user_id
 * @property numeric-string $hourly_rate
 * @property-read Project|null $project
 * @property-read Client|null $client
 * @property-read User|null $user
 */
class BillRate extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_bill_rates';

    protected $fillable = ['company_id', 'project_id', 'client_id', 'user_id', 'hourly_rate'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'client_id' => 'integer',
            'user_id' => 'integer',
            'hourly_rate' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
