<?php

namespace App\Domain\Chat\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One person's emoji on a message. Reached only through its message, which
 * belongs to a company.
 *
 * @property int $id
 * @property int $message_id
 * @property int $user_id
 * @property string $emoji
 * @property CarbonImmutable|null $created_at
 */
class MessageReaction extends Model
{
    public const UPDATED_AT = null;

    /** The reactions offered in the app. */
    public const EMOJIS = ['👍', '❤️', '😂', '🎉', '👀', '✅', '🙏', '🔥'];

    protected $fillable = ['message_id', 'user_id', 'emoji'];

    protected function casts(): array
    {
        return [
            'message_id' => 'integer',
            'user_id' => 'integer',
        ];
    }
}
