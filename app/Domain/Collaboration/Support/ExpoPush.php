<?php

namespace App\Domain\Collaboration\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Expo's push service (T-705), which passes notifications on to Google
 * and Apple. https://docs.expo.dev/push-notifications/sending-notifications/
 */
class ExpoPush
{
    /** The most messages it takes in one call. */
    private const BATCH = 100;

    /** What the app's own tokens look like. */
    public const TOKEN = '/^Expo(nent)?PushToken\[[A-Za-z0-9_\-]{1,150}\]$/';

    /**
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>> a ticket for each message, in order
     */
    public function send(array $messages): array
    {
        $tickets = [];

        foreach (array_chunk($messages, self::BATCH) as $batch) {
            $answer = $this->http()->post('/send', $batch)->throw()->json('data');
            $tickets = [...$tickets, ...(is_array($answer) ? array_values($answer) : [])];
        }

        return $tickets;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>> by receipt id; the ones not ready yet are left out
     */
    public function receipts(array $ids): array
    {
        $receipts = $this->http()->post('/getReceipts', ['ids' => $ids])->throw()->json('data');

        return is_array($receipts) ? $receipts : [];
    }

    /**
     * Whether a ticket or receipt says the app is no longer on the phone.
     *
     * @param  array<string, mixed>  $answer
     */
    public static function isGone(array $answer): bool
    {
        return ($answer['status'] ?? null) === 'error' && ($answer['details']['error'] ?? null) === 'DeviceNotRegistered';
    }

    private function http(): PendingRequest
    {
        $token = config('taskora.push.access_token');

        return Http::baseUrl((string) config('taskora.push.url'))
            ->timeout((int) config('taskora.push.timeout'))
            ->acceptJson()
            ->when(is_string($token) && $token !== '', fn (PendingRequest $http) => $http->withToken((string) $token));
    }
}
