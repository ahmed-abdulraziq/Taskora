<?php

namespace App\Http\Presenters;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Pieces of the Time Tracker page that the web and the API share: the
 * tasks a person can pick for time, the task the timer card shows with
 * its estimate against the time logged, and the people and projects the
 * report can filter by.
 */
class TimeTrackerPage
{
    public function __construct(private ProjectAccess $access, private Approvers $approvers, private CurrentCompany $current) {}

    /**
     * Open tasks assigned to the user in active projects, then tasks they
     * logged time on lately.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function taskOptions(User $user): Collection
    {
        $recentIds = TimeEntry::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(100)
            ->pluck('task_id')
            ->unique();

        $tasks = Task::query()
            ->with('project:id,company_id,key,name,color,archived_at,billable')
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->assignedTo($user)->whereNull('completed_at'))
                ->orWhereIn('id', $recentIds))
            ->orderBy('project_id')
            ->orderBy('number')
            ->limit(300)
            ->get();

        $this->access->loadRoles($user, $tasks->map(fn (Task $task) => $task->project));

        return $tasks
            ->filter(fn (Task $task) => $this->access->canEdit($user, $task->project))
            ->map(fn (Task $task) => $this->task($task))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function task(Task $task, bool $withLogged = false): array
    {
        return [
            'id' => $task->id,
            'ref' => $task->ref,
            'title' => $task->title,
            'estimate_minutes' => $task->estimate_minutes,
            'is_done' => $task->completed_at !== null,
            'project' => $task->project->only(['id', 'key', 'name', 'color']),
            // New time on it is billable by default when its project is.
            'billable' => (bool) $task->project->billable,
            ...($withLogged ? ['logged_seconds' => $this->loggedSeconds($task->id)] : []),
        ];
    }

    /**
     * Everyone's time on a task, counting running timers up to now.
     */
    public function loggedSeconds(int $taskId): int
    {
        return (int) TimeEntry::query()
            ->where('task_id', $taskId)
            ->get(['id', 'started_at', 'ended_at', 'duration_seconds', 'running_user_id'])
            ->sum(fn (TimeEntry $e) => $e->elapsedSeconds());
    }

    /**
     * The task for the timer card: the running one, else the last one the
     * user logged time on.
     *
     * @return array<string, mixed>|null
     */
    public function focusTask(User $user): ?array
    {
        $taskId = TimeEntry::query()->where('user_id', $user->id)->orderByRaw('running_user_id IS NULL')->latest('id')->value('task_id');
        $task = $taskId ? Task::query()->with('project:id,company_id,key,name,color,archived_at')->find((int) $taskId) : null;

        return $task ? $this->task($task, withLogged: true) : null;
    }

    /**
     * @return array{projects: Collection<int, array{id: int, key: string, name: string, color: string}>, members: Collection<int, array{id: int, name: string, avatar_url: string|null}>}
     */
    public function reportFilters(User $user): array
    {
        $visible = $this->approvers->visibleUserIds($user);

        $members = User::query()
            ->whereHas('memberships', fn ($q) => $q->where('company_id', $this->current->id()))
            ->when($visible !== null, fn ($q) => $q->whereIn('id', $visible))
            ->orderBy('name')
            ->get(['id', 'name', 'avatar_url'])
            ->map(fn (User $u) => $u->only(['id', 'name', 'avatar_url']));

        $projects = $this->access->visibleProjects($user)
            ->orderBy('name')
            ->get(['id', 'key', 'name', 'color'])
            ->map(fn ($p) => $p->only(['id', 'key', 'name', 'color']));

        return ['projects' => $projects, 'members' => $members];
    }
}
