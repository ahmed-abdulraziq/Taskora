<?php

namespace App\Domain\Projects\Jobs;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\ScopedToCompany;
use App\Domain\Projects\Actions\PostToChannel;
use App\Domain\Projects\Models\ProjectChannel;
use App\Domain\Projects\Support\TeamsCard;
use App\Domain\Tasks\Models\Task;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Posts one task's news to its project's Teams channel (T-506), inside
 * the project's company. A failure is counted, not retried.
 */
class SendChannelMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /**
     * $event is "created", "completed" or "due_soon".
     */
    public function __construct(public int $companyId, public int $channelId, public int $taskId, public string $event) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new ScopedToCompany($this->companyId)];
    }

    public function handle(PostToChannel $channels, TeamsCard $cards): void
    {
        $channel = ProjectChannel::query()->with('project')->find($this->channelId);
        $task = Task::query()->with(['status', 'assignees'])->find($this->taskId);

        if (! $channel || ! $task || ! $channel->sends($this->event) || $task->project_id !== $channel->project_id) {
            return;
        }

        $task->setRelation('project', $channel->project);
        $company = Company::query()->findOrFail($this->companyId);
        $event = in_array($this->event, ['created', 'completed', 'due_soon'], true) ? $this->event : 'created';

        $channels->record($channel, $channels->post($channel, $cards->forTask($company, $channel->project, $task, $event)));
    }
}
