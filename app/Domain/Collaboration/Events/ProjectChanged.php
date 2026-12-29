<?php

namespace App\Domain\Collaboration\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something in a project changed: its tasks, comments or activity. Open
 * Boards, lists and task drawers reload what they show (T-404). Carries
 * only ids; the pages load the content with the reader's permissions.
 */
class ProjectChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<int, string>  $kinds  task, comment, activity or project
     * @param  array<int, int>  $taskIds
     */
    public function __construct(
        public int $companyId,
        public int $projectId,
        public array $kinds,
        public array $taskIds = [],
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("company.{$this->companyId}.project.{$this->projectId}")];
    }

    public function broadcastAs(): string
    {
        return 'project.changed';
    }

    /**
     * @return array{kinds: array<int, string>, task_ids: array<int, int>}
     */
    public function broadcastWith(): array
    {
        return ['kinds' => $this->kinds, 'task_ids' => $this->taskIds];
    }
}
