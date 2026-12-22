<?php

namespace App\Domain\Chat\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Models\File;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A chat message. Replies in a thread point at their first message.
 * Deleted messages keep their place ("message deleted") without the text.
 *
 * @property int $id
 * @property int $company_id
 * @property int $conversation_id
 * @property int|null $user_id
 * @property int|null $parent_id
 * @property string|null $body
 * @property array<int, int>|null $mentions
 * @property bool $mentions_room
 * @property int|null $task_id
 * @property CarbonImmutable|null $edited_at
 * @property CarbonImmutable|null $pinned_at
 * @property int|null $pinned_by
 * @property int $reply_count
 * @property CarbonImmutable|null $last_reply_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Conversation $conversation
 * @property-read User|null $user
 * @property-read Message|null $parent
 * @property-read Task|null $task
 * @property-read Collection<int, MessageReaction> $reactions
 * @property-read Collection<int, File> $files
 */
class Message extends Model
{
    use BelongsToCompany, SoftDeletes;

    protected $fillable = [
        'company_id', 'conversation_id', 'user_id', 'parent_id', 'body', 'mentions', 'mentions_room',
        'task_id', 'edited_at', 'pinned_at', 'pinned_by', 'reply_count', 'last_reply_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'conversation_id' => 'integer',
            'user_id' => 'integer',
            'parent_id' => 'integer',
            'mentions' => 'array',
            'mentions_room' => 'boolean',
            'task_id' => 'integer',
            'edited_at' => 'datetime',
            'pinned_at' => 'datetime',
            'pinned_by' => 'integer',
            'reply_count' => 'integer',
            'last_reply_at' => 'datetime',
        ];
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

    /**
     * @return BelongsTo<Message, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(Message::class, 'parent_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return HasMany<MessageReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }

    /**
     * @return BelongsToMany<File, $this>
     */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'message_files');
    }

    /**
     * @return array<int, int>
     */
    public function mentionIds(): array
    {
        return array_values(array_map('intval', $this->mentions ?? []));
    }
}
