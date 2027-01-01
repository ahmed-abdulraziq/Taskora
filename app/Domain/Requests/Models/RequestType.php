<?php

namespace App\Domain\Requests\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Requests\Enums\Approval;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something people can ask the company for, and who approves it.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $description
 * @property Approval $approval
 * @property int|null $approver_id
 * @property list<array{id: string, label: string, type: string, required: bool, options: list<string>}> $questions
 * @property bool $open
 * @property-read User|null $approver
 */
class RequestType extends Model
{
    use BelongsToCompany;

    /** The most kinds a company has. */
    public const MAX = 50;

    protected $fillable = ['company_id', 'name', 'description', 'approval', 'approver_id', 'questions', 'open'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'approval' => Approval::class,
            'approver_id' => 'integer',
            'questions' => 'array',
            'open' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
