<?php

namespace App\Domain\Collaboration\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A notification ready to go to someone's phones (T-403); SendPush
 * listens for it.
 */
class PushReady
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public object $notifiable, public string $type, public array $data) {}
}
