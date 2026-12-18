<?php

namespace App\Domain\Chat\Models;

use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomSource;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chat: two people, a small group, or a room (T-410, T-411).
 *
 * @property int $id
 * @property int $company_id
 * @property ConversationType $type
 * @property string|null $name
 * @property string|null $description
 * @property RoomVisibility|null $visibility
 * @property RoomSource|null $source_type
 * @property int|null $source_id
 * @property string|null $direct_key
 * @property int|null $created_by
 * @property int|null $folder_id
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, ConversationMember> $members
 * @property-read User|null $creator
 */
class Conversation extends Model
{
    use BelongsToCompany;

    /** Most people in a direct or group chat, counting yourself. */
    public const MAX_GROUP = 8;

    protected $fillable = [
        'company_id', 'type', 'name', 'description', 'visibility', 'source_type', 'source_id',
        'direct_key', 'created_by', 'folder_id', 'archived_at', 'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'type' => ConversationType::class,
            'visibility' => RoomVisibility::class,
            'source_type' => RoomSource::class,
            'source_id' => 'integer',
            'created_by' => 'integer',
            'folder_id' => 'integer',
            'archived_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ConversationMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ConversationMember::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isRoom(): bool
    {
        return $this->type === ConversationType::Room;
    }

    public function isPublicRoom(): bool
    {
        return $this->isRoom() && $this->source_type === null && $this->visibility === RoomVisibility::Public;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function memberFor(User|int $user): ?ConversationMember
    {
        $id = $user instanceof User ? $user->id : $user;

        return $this->relationLoaded('members')
            ? $this->members->firstWhere('user_id', $id)
            : $this->members()->where('user_id', $id)->first();
    }

    public static function directKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }
}
