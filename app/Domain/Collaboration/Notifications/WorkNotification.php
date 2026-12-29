<?php

namespace App\Domain\Collaboration\Notifications;

use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\Collaboration\Support\PushChannel;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * A notification in the bell (T-403): stored for the app, emailed later in
 * a digest if still unread (see NotificationDigest), and handed to the
 * push channel for the mobile app once it exists. The stored data holds
 * ids and the words as they were; the app builds the sentence in the
 * reader's language.
 */
abstract class WorkNotification extends Notification
{
    use Queueable;

    /** The stored type of each kind, as the bell lists them. */
    public const TYPES = [
        NotificationPreferences::ASSIGNED => 'task.assigned',
        NotificationPreferences::MENTIONED => 'comment.mentioned',
        NotificationPreferences::DUE_SOON => 'task.due_soon',
        NotificationPreferences::MEETING => 'meeting.invited',
        NotificationPreferences::REPOSITORY => 'github.activity',
    ];

    /** Which preference this notification follows. */
    abstract public function kind(): string;

    /**
     * What the app shows: ids, names and the company it belongs to.
     *
     * @return array<string, mixed>
     */
    abstract public function data(): array;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User || ! app(NotificationPreferences::class)->inApp($notifiable, $this->kind())) {
            return [];
        }

        return PushChannel::enabled() ? ['database', PushChannel::class] : ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return self::TYPES[$this->kind()];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->data();
    }

    /**
     * @return array{type: string, data: array<string, mixed>}
     */
    public function toPush(object $notifiable): array
    {
        return ['type' => self::TYPES[$this->kind()], 'data' => $this->data()];
    }
}
