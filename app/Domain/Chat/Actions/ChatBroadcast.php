<?php

namespace App\Domain\Chat\Actions;

use App\Domain\Chat\Events\ChatUpdated;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Support\ChatAccess;

/**
 * Tells open apps that a chat changed (T-404 for chat).
 */
class ChatBroadcast
{
    public function __construct(private ChatAccess $access) {}

    public function changed(Conversation $conversation, string $kind, ?Message $message = null): void
    {
        broadcast(new ChatUpdated(
            $conversation->company_id,
            $conversation->id,
            $kind,
            $message?->id,
            $message?->parent_id,
            $this->access->audience($conversation),
        ));
    }
}
