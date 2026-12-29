<?php

namespace App\Domain\Chat\Notifications;

use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Models\Message;
use App\Domain\Collaboration\Support\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * An in-app notification for a direct message or a mention (T-413).
 * Unread ones are emailed later as a digest by chat:digest.
 */
class ChatMessageNotification extends Notification
{
    use Queueable;

    public function __construct(public Message $message, public string $reason) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return PushChannel::enabled() ? ['database', PushChannel::class] : ['database'];
    }

    /**
     * @return array{type: string, data: array<string, mixed>}
     */
    public function toPush(object $notifiable): array
    {
        return ['type' => 'chat.message', 'data' => $this->toArray($notifiable)];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $message = $this->message;
        $conversation = $message->conversation;

        return [
            'company_id' => $message->company_id,
            'conversation_id' => $message->conversation_id,
            'message_id' => $message->id,
            'parent_id' => $message->parent_id,
            'reason' => $this->reason,
            'from' => $message->user?->name,
            'room' => $conversation->type === ConversationType::Room ? $conversation->name : null,
            'preview' => Str::limit((string) $message->body, 140),
        ];
    }
}
