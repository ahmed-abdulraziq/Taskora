<?php

namespace App\Domain\Requests\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Requests\Enums\Approval;
use App\Domain\Requests\Enums\RequestStage;
use App\Domain\Requests\Enums\RequestStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something one person asked for.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $request_type_id
 * @property int $user_id
 * @property string $name
 * @property list<array{label: string, answer: string}> $answers
 * @property string|null $note
 * @property RequestStatus $status
 * @property RequestStage $stage
 * @property Approval $approval
 * @property int|null $approver_id
 * @property list<array{user_id: int, name: string, approved: bool, note: string|null, at: string}> $decisions
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property-read User $user
 * @property-read User|null $approver
 */
class StaffRequest extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'request_type_id', 'user_id', 'name', 'answers', 'note', 'status', 'stage', 'approval', 'approver_id', 'decisions', 'closed_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'request_type_id' => 'integer',
            'user_id' => 'integer',
            'answers' => 'array',
            'status' => RequestStatus::class,
            'stage' => RequestStage::class,
            'approval' => Approval::class,
            'approver_id' => 'integer',
            'decisions' => 'array',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
