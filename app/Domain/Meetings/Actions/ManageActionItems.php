<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingActionItem;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Action items from a meeting (T-311), and turning one into a task in the
 * meeting's project with one click: same title, assignee and due date,
 * so it shows in the assignee's My Tasks.
 */
class ManageActionItems
{
    public function __construct(private CreateTask $tasks, private ProjectAccess $projects) {}

    /**
     * @param  array{title: string, assignee_id?: int|null, due_on?: string|null}  $data
     */
    public function add(Meeting $meeting, User $actor, array $data): MeetingActionItem
    {
        $this->assertAssignee($meeting, $data['assignee_id'] ?? null);

        return $meeting->actionItems()->create([
            'company_id' => $meeting->company_id,
            'title' => trim($data['title']),
            'assignee_id' => $data['assignee_id'] ?? null,
            'due_on' => $data['due_on'] ?? null,
            'created_by' => $actor->id,
        ]);
    }

    /**
     * @param  array{title?: string, assignee_id?: int|null, due_on?: string|null}  $data
     */
    public function update(MeetingActionItem $item, array $data): MeetingActionItem
    {
        if (array_key_exists('assignee_id', $data)) {
            $this->assertAssignee($item->meeting, $data['assignee_id']);
        }

        $item->fill(array_intersect_key($data, array_flip(['title', 'assignee_id', 'due_on'])))->save();

        return $item;
    }

    public function delete(MeetingActionItem $item): void
    {
        $item->delete();
    }

    public function convert(MeetingActionItem $item, User $actor): Task
    {
        $meeting = $item->meeting;
        $project = $meeting->project;

        if ($item->task_id) {
            throw ValidationException::withMessages(['action_item' => __('meetings.errors.already_a_task')]);
        }

        if (! $project) {
            throw ValidationException::withMessages(['action_item' => __('meetings.errors.task_needs_project')]);
        }

        if (! $this->projects->canEdit($actor, $project)) {
            throw ValidationException::withMessages(['action_item' => __('meetings.errors.project_not_yours')]);
        }

        if ($item->assignee_id && ! $project->members()->where('users.id', $item->assignee_id)->exists()) {
            throw ValidationException::withMessages(['action_item' => __('meetings.errors.assignee_not_in_project')]);
        }

        $task = $this->tasks->handle($project, $actor, [
            'title' => $item->title,
            'description' => __('meetings.task_from_meeting', ['title' => $meeting->title]),
            'due_on' => $item->due_on?->toDateString(),
            'assignee_ids' => $item->assignee_id ? [$item->assignee_id] : [],
        ]);

        $item->forceFill(['task_id' => $task->id])->save();

        return $task;
    }

    /**
     * The person must be in the company, and in the project when there is
     * one, so the task can be given to them.
     */
    private function assertAssignee(Meeting $meeting, ?int $userId): void
    {
        if (! $userId) {
            return;
        }

        $ok = $meeting->project
            ? $meeting->project->members()->where('users.id', $userId)->exists()
            : $meeting->company->memberships()->where('user_id', $userId)->where('status', 'active')->exists();

        if (! $ok) {
            throw ValidationException::withMessages(['assignee_id' => __('meetings.errors.assignee_not_in_project')]);
        }
    }
}
