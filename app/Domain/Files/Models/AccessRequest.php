<?php

namespace App\Domain\Files\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\RequestStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Someone asking for access to a folder or file. Whoever manages it
 * (the file's owner, the project lead, an admin...) approves or rejects.
 *
 * @property int $id
 * @property int $company_id
 * @property string $subject_type
 * @property int $subject_id
 * @property int $user_id
 * @property AccessLevel $level
 * @property string|null $message
 * @property RequestStatus $status
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read User|null $reviewer
 * @property-read Folder|File|null $subject
 */
class AccessRequest extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'subject_type', 'subject_id', 'user_id', 'level', 'message', 'status', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'subject_id' => 'integer',
            'user_id' => 'integer',
            'reviewed_by' => 'integer',
            'level' => AccessLevel::class,
            'status' => RequestStatus::class,
            'reviewed_at' => 'datetime',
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
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }
}
