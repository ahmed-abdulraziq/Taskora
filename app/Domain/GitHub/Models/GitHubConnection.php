<?php

namespace App\Domain\GitHub\Models;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's GitHub webhook (T-505). The company makes its own GitHub
 * App, or an organization or repository webhook, that sends to this
 * address, signed with this secret. The secret is encrypted and shown
 * once, when it is made.
 *
 * @property int $id
 * @property int $company_id
 * @property string $hook_id
 * @property string $secret
 * @property bool $enabled
 * @property CarbonImmutable|null $last_delivery_at
 * @property string|null $last_event
 * @property string|null $last_repository
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Company $company
 */
class GitHubConnection extends Model
{
    use BelongsToCompany;

    protected $table = 'github_connections';

    protected $fillable = ['company_id', 'hook_id', 'secret', 'enabled', 'updated_by'];

    protected $hidden = ['secret'];

    protected $attributes = ['enabled' => true];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'updated_by' => 'integer',
            'secret' => 'encrypted',
            'enabled' => 'boolean',
            'last_delivery_at' => 'immutable_datetime',
        ];
    }
}
