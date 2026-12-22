<?php

namespace App\Domain\Collaboration\Support;

use App\Domain\Collaboration\Events\ProjectChanged;

use function Illuminate\Support\defer;

/**
 * Collects what changed in each project during a request, command or job,
 * and tells the people looking at the project once, when it is done
 * (T-404). A drag on the Board saves the task, logs the move and refreshes
 * progress: the browsers hear about it once, not three times.
 */
class LiveUpdates
{
    /** @var array<string, array{company_id: int, project_id: int, kinds: array<string, true>, task_ids: array<int, true>}> */
    private array $pending = [];

    public function project(int $companyId, int $projectId, string $kind, ?int $taskId = null): void
    {
        $key = $companyId.':'.$projectId;
        $this->pending[$key] ??= ['company_id' => $companyId, 'project_id' => $projectId, 'kinds' => [], 'task_ids' => []];
        $this->pending[$key]['kinds'][$kind] = true;

        if ($taskId !== null) {
            $this->pending[$key]['task_ids'][$taskId] = true;
        }

        defer(fn () => $this->flush(), 'taskora-live-updates');
    }

    public function flush(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $change) {
            ProjectChanged::dispatch(
                $change['company_id'],
                $change['project_id'],
                array_keys($change['kinds']),
                array_keys($change['task_ids']),
            );
        }
    }
}
