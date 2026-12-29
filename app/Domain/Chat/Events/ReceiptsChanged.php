<?php

namespace App\Domain\Chat\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A chat reached someone, or they read it: open chats move the marks on
 * their messages. It carries how far, so nobody has to load the chat
 * again for it, and goes only to people who have the chat open.
 */
class ReceiptsChanged implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(
        public int $companyId,
        public int $conversationId,
        public int $userId,
        public int $deliveredId,
        public int $readId,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("company.{$this->companyId}.chat.{$this->conversationId}");
    }

    public function broadcastAs(): string
    {
        return 'chat.receipts';
    }

    /**
     * @return array{conversation_id: int, user_id: int, delivered_id: int, read_id: int}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'user_id' => $this->userId,
            'delivered_id' => $this->deliveredId,
            'read_id' => $this->readId,
        ];
    }
}
