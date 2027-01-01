<?php

namespace App\Http\Presenters;

use App\Domain\Collaboration\Queries\ActivityFeed;
use App\Domain\Collaboration\Queries\CommentThread;
use App\Domain\Files\Queries\TaskAttachments;
use App\Domain\GitHub\Models\GitHubLink;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Tasks\Models\Task;
use App\Http\Resources\V1\LabelResource;
use App\Http\Resources\V1\TaskResource;
use App\Http\Resources\V1\TaskStatusResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The task drawer opens on any task page when the URL has ?task=VTX-123,
 * so a link to a task can be shared. This builds what it shows: the task
 * with its subtasks and dependencies, plus the project's statuses, labels
 * and members for the pickers.
 */
class TaskDrawer
{
    public function __construct(
        private ProjectAccess $access,
        private TimeTrackerPage $timePage,
        private TaskAttachments $attachments,
        private CommentThread $comments,
        private ActivityFeed $activity,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function forRequest(Request $request): ?array
    {
        $ref = $request->query('task');

        if (! is_string($ref) || $ref === '') {
            return null;
        }

        $task = Task::query()->whereRef($ref)->withListData()->first();
        $user = $request->user();

        if (! $task || ! $user || ! $this->access->canView($user, $task->project)) {
            return ['missing' => true, 'ref' => $ref];
        }

        $project = $task->project;
        $project->load(['statuses', 'labels', 'members', 'milestones', 'taskFields']);
        $guest = $this->access->isGuest($user, $project->company_id);

        $subtasks = $task->subtasks()->withListData()->get();
        $blockers = $task->blockers()->with('project', 'status')->get();
        $blocking = $task->blocking()->with('project', 'status')->get();

        return [
            'task' => (new TaskResource($task))->resolve(),
            'parent' => ($parent = $task->parent)
                ? ['id' => $parent->id, 'title' => $parent->title, 'ref' => $project->key.'-'.$parent->number]
                : null,
            'subtasks' => TaskResource::collection($subtasks)->resolve(),
            'blockers' => TaskResource::collection($blockers)->resolve(),
            'blocking' => TaskResource::collection($blocking)->resolve(),
            'project' => [
                'id' => $project->id,
                'key' => $project->key,
                'name' => $project->name,
                'color' => $project->color,
                'statuses' => TaskStatusResource::collection($project->statuses)->resolve(),
                'labels' => LabelResource::collection($project->labels)->resolve(),
                'members' => $project->members->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'avatar_url' => $u->avatar_url])->values(),
                'task_fields' => $project->taskFields->map(fn (TaskField $f) => $f->present())->values(),
                // For the milestone picker (T-304).
                'milestones' => $project->milestones->map(fn (Milestone $m) => ['id' => $m->id, 'name' => $m->name, 'due_on' => $m->due_on->toDateString()])->values(),
                // For the sprint picker (T-501): the open sprints, and the
                // task's own even when it's completed.
                'sprints' => $project->sprints()
                    ->where(fn ($q) => $q->where('status', '!=', SprintStatus::Completed->value)->orWhere('id', (int) $task->sprint_id))
                    ->get()
                    ->map(fn (Sprint $s) => ['id' => $s->id, 'name' => $s->name, 'status' => $s->status->value])
                    ->values(),
            ],
            // Other tasks of the project, for the "blocked by" picker.
            'candidates' => Task::query()
                ->where('project_id', $project->id)
                ->whereKeyNot($task->id)
                ->orderByDesc('number')
                ->limit(300)
                ->get(['id', 'number', 'title'])
                ->map(fn (Task $t) => ['id' => $t->id, 'ref' => $project->key.'-'.$t->number, 'title' => $t->title]),
            'canEdit' => $this->access->canEdit($user, $project),
            'canPlan' => $this->access->canPlan($user, $project),
            // Files on the task, kept in the project's folder (T-115).
            'attachments' => $this->attachments->for($task, $user),
            // The conversation and the history of the task (T-401, T-402).
            'comments' => $this->comments->forTask($task, $user),
            'activity' => $this->activity->forTask($task, $project->key, withInternal: ! $guest),
            'canComment' => Gate::forUser($user)->allows('comment', $project),
            // Estimate against time logged, and whether this user can track
            // time on the task (T-202).
            // Guests don't see anyone's hours (T-508).
            'time' => $guest ? null : [
                'logged_seconds' => $this->timePage->loggedSeconds($task->id),
                'can_log' => Gate::forUser($user)->allows('logTime', $task),
                'billable' => $project->billable,
            ],
            'canPostInternal' => ! $guest,
            // Pull requests and commits that name the task (T-505), not for Guests.
            'github' => $guest ? [] : array_values(GitHubLink::query()
                ->where('task_id', $task->id)
                ->orderByRaw("CASE WHEN kind = 'pull_request' THEN 0 ELSE 1 END")
                ->orderByDesc('happened_at')
                ->limit(20)
                ->get()
                ->map(fn (GitHubLink $link) => $link->present())
                ->all()),
        ];
    }
}
