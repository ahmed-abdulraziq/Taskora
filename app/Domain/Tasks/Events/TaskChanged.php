<?php

namespace App\Domain\Tasks\Events;

use App\Domain\Tasks\Models\Task;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A task was saved or deleted.
 */
class TaskChanged
{
    use Dispatchable;

    public function __construct(public Task $task) {}
}
