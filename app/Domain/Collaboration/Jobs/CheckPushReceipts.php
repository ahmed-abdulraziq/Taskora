<?php

namespace App\Domain\Collaboration\Jobs;

use App\Domain\Collaboration\Support\ExpoPush;
use App\Domain\Identity\Models\PushDevice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Reads what became of sent pushes (T-705): Google and Apple only answer
 * after a while that a phone has removed the app. Those are forgotten;
 * other failures, such as missing credentials, are logged.
 */
class CheckPushReceipts implements ShouldQueue
{
    use Queueable;

    public const AFTER_MINUTES = 15;

    public int $tries = 3;

    public int $backoff = 300;

    /**
     * @param  array<string, string>  $receipts  receipt id => the phone's push token
     */
    public function __construct(public array $receipts) {}

    public function handle(ExpoPush $expo): void
    {
        foreach ($expo->receipts(array_keys($this->receipts)) as $id => $receipt) {
            if (ExpoPush::isGone($receipt)) {
                PushDevice::query()->where('token', $this->receipts[$id] ?? '')->delete();
            } elseif (($receipt['status'] ?? null) === 'error') {
                Log::warning('A push notification was not delivered.', ['error' => $receipt['details']['error'] ?? $receipt['message'] ?? null]);
            }
        }
    }
}
