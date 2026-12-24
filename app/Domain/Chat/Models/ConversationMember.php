<?php

namespace App\Domain\Chat\Models;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person in a chat, with what they have read and whether it's muted.
 *
 * @property int $id
 * @property int $company_id
 * @property int $conversation_id
 * @property int $user_id
 * @property ChatRole $role
 * @property int|null $last_read_message_id
 * @property int|null $last_delivered_message_id
 * @property CarbonImmutable|null $muted_at
 * @property CarbonImmutable|null $created_at
 * @property-read Conversation $conversation
 * @property-read User $user
 */
class ConversationMember extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'conversation_id', 'user_id', 'role', 'last_read_message_id', 'last_delivered_message_id', 'muted_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'conversation_id' => 'integer',
            'user_id' => 'integer',
            'role' => ChatRole::class,
            'last_read_message_id' => 'integer',
            'last_delivered_message_id' => 'integer',
            'muted_at' => 'datetime',
        ];
    }

    /**
     * The last message that reached them: what they read did too.
     */
    public function deliveredId(): int
    {
        return max((int) $this->last_delivered_message_id, (int) $this->last_read_message_id);
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
