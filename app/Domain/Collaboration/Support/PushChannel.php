<?php

namespace App\Domain\Collaboration\Support;

use App\Domain\Collaboration\Events\PushReady;
use Illuminate\Notifications\Notification;

/**
 * Where notifications go to the mobile app (T-403, T-705). Off until
 * TASKORA_PUSH is set; then each notification becomes a PushReady event,
 * which SendPush delivers to the person's phones from the queue.
 */
class PushChannel
{
    public static function enabled(): bool
    {
        return (bool) config('taskora.push.enabled');
    }

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toPush')) {
            return;
        }

        /** @var array{type: string, data: array<string, mixed>} $payload */
        $payload = $notification->toPush($notifiable);

        PushReady::dispatch($notifiable, $payload['type'], $payload['data']);
    }
}
