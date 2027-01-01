<?php

namespace App\Domain\Clients\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A client's own page, opened from its link without an account.
 *
 * @property int $id
 * @property int $company_id
 * @property int $client_id
 * @property string $token
 * @property string $token_hash
 * @property bool $show_documents
 * @property list<int> $hidden_projects
 * @property CarbonImmutable|null $viewed_at the last time the client opened it
 * @property int|null $created_by
 * @property-read Client $client
 */
class ClientPage extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'client_id', 'token', 'token_hash', 'show_documents', 'hidden_projects', 'created_by'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'client_id' => 'integer',
            'token' => 'encrypted',
            'show_documents' => 'boolean',
            'hidden_projects' => 'array',
            'viewed_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
