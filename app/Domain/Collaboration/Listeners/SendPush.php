<?php

namespace App\Domain\Collaboration\Listeners;

use App\Domain\Collaboration\Events\PushReady;
use App\Domain\Collaboration\Jobs\CheckPushReceipts;
use App\Domain\Collaboration\Support\ExpoPush;
use App\Domain\Collaboration\Support\PushMessage;
use App\Domain\Identity\Models\PushDevice;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Delivers a notification to the person's phones (T-705), in their
 * language, from the queue. A phone that no longer has the app is
 * forgotten: at once when the push service says so, otherwise when its
 * receipt is read a while later.
 */
class SendPush implements ShouldQueueAfterCommit
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(private ExpoPush $expo) {}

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
        $tickets = $this->expo->send(array_values($devices->map(fn (PushDevice $d) => ['to' => $d->token, ...$message])->all()));
        $receipts = [];

        foreach ($devices->values() as $i => $device) {
            $ticket = $tickets[$i] ?? [];

            if (ExpoPush::isGone($ticket)) {
                $device->delete();
            } elseif (is_string($ticket['id'] ?? null)) {
                $receipts[$ticket['id']] = $device->token;
            }
        }

        if ($receipts !== []) {
            CheckPushReceipts::dispatch($receipts)->delay(now()->addMinutes(CheckPushReceipts::AFTER_MINUTES));
        }
    }
}
