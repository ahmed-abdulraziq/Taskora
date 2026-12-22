<?php

namespace App\Domain\Collaboration\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A notification ready to go to someone's phone, once a push sender
 * listens for it (T-403).
 */
class PushReady
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public object $notifiable, public string $type, public array $data) {}
}
