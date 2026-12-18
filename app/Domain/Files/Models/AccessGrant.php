<?php

namespace App\Domain\Files\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Enums\AccessLevel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Access to one folder or file, given by name: to a member or Guest
 * (user_id), or to an outside email through a share link (email and
 * token_hash). It reaches everything inside a folder, down to the next
 * restricted one.
 *
 * @property int $id
 * @property int $company_id
 * @property string $subject_type folder or file
 * @property int $subject_id
 * @property int|null $user_id
 * @property string|null $email
 * @property string|null $token_hash
 * @property AccessLevel $level
 * @property bool $allow_download
 * @property CarbonImmutable|null $expires_at
 * @property int|null $granted_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read User|null $granter
 * @property-read Folder|File|null $subject
 */
class AccessGrant extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'subject_type', 'subject_id', 'user_id', 'email', 'token_hash',
        'level', 'allow_download', 'expires_at', 'granted_by',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'subject_id' => 'integer',
            'user_id' => 'integer',
            'granted_by' => 'integer',
            'level' => AccessLevel::class,
            'allow_download' => 'boolean',
            'expires_at' => 'datetime',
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
    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    /**
     * @param  Builder<AccessGrant>  $query
     * @return Builder<AccessGrant>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * @param  Builder<AccessGrant>  $query
     * @return Builder<AccessGrant>
     */
    public function scopeOn(Builder $query, Folder|File $item): Builder
    {
        return $query->where('subject_type', $item->getMorphClass())->where('subject_id', $item->id);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isExternal(): bool
    {
        return $this->user_id === null;
    }
}
