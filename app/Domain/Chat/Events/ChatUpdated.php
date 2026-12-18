<?php

namespace App\Domain\Chat\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something changed in a chat: a message was sent, edited, deleted,
 * reacted to or pinned, or the chat itself changed (T-410). Open chats
 * reload their messages; everyone in it gets their list of chats and
 * unread counts refreshed.
 *
 * Only ids travel over the socket: the app fetches the content through
 * the normal, access-checked pages.
 */
class ChatUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<int, int>  $audience  people to refresh the chat list for
     */
    public function __construct(
        public int $companyId,
        public int $conversationId,
        public string $kind,
        public ?int $messageId = null,
        public ?int $parentId = null,
        public array $audience = [],
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("company.{$this->companyId}.chat.{$this->conversationId}"),
            ...array_map(fn (int $userId) => new PrivateChannel("company.{$this->companyId}.user.{$userId}"), $this->audience),
        ];
    }

    public function broadcastAs(): string
    {
        return 'chat.updated';
    }

    /**
     * @return array{conversation_id: int, kind: string, message_id: int|null, parent_id: int|null}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'kind' => $this->kind,
            'message_id' => $this->messageId,
            'parent_id' => $this->parentId,
        ];
    }
}
