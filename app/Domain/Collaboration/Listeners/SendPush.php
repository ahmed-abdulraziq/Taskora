<?php

namespace App\Domain\Collaboration\Listeners;

use App\Domain\Collaboration\Events\PushReady;
use App\Domain\Collaboration\Support\FirebasePush;
use App\Domain\Collaboration\Support\PushMessage;
use App\Domain\Identity\Models\PushDevice;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Delivers a notification to the person's phones (T-705), in their
 * language, from the queue. A phone that no longer has the app is
 * forgotten.
 */
class SendPush implements ShouldQueueAfterCommit
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(private FirebasePush $firebase) {}

    public function handle(PushReady $event): void
    {
        if (! $event->notifiable instanceof User) {
            return;
        }

        $devices = PushDevice::query()->where('user_id', $event->notifiable->id)->orderBy('id')->get();

        if ($devices->isEmpty()) {
            return;
        }

        $message = PushMessage::for($event->notifiable, $event->type, $event->data);

        foreach ($devices as $device) {
            if (! $this->firebase->send($device->token, $message)) {
                $device->delete();
            }
        }
    }
}
