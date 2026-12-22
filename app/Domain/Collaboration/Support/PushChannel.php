<?php

namespace App\Domain\Collaboration\Support;

use App\Domain\Collaboration\Events\PushReady;
use Illuminate\Notifications\Notification;

/**
 * Where notifications will go to the mobile app (T-403). Off until
 * TASKORA_PUSH is set; then each notification becomes a PushReady event,
 * for the sender to the phone (FCM or APNs) to pick up when it is built.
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
