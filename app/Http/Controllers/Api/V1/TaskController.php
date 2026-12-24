<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Actions\CompleteTask;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Actions\DeleteTask;
use App\Domain\Tasks\Actions\ManageDependency;
use App\Domain\Tasks\Actions\MoveTask;
use App\Domain\Tasks\Actions\RepeatTask;
use App\Domain\Tasks\Actions\UpdateTask;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Queries\MyTasks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use App\Http\Resources\V1\TaskResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TaskController extends Controller
{
    /**
     * A project's tasks. Filters: status_id, assignee_id, label_id, type,
     * parent_id (subtasks of one task; top-level tasks by default), q.
     */
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        $filters = $request->validate([
            'status_id' => ['nullable', 'integer'],
            'assignee_id' => ['nullable', 'integer'],
            'label_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string'],
            'parent_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $tasks = $project->tasks()
            ->withListData()
            ->when($filters['parent_id'] ?? null, fn ($q, $id) => $q->where('parent_id', $id), fn ($q) => $q->topLevel())
            ->when($filters['status_id'] ?? null, fn ($q, $id) => $q->where('status_id', $id))
            ->when($filters['assignee_id'] ?? null, fn ($q, $id) => $q->whereHas('assignees', fn ($a) => $a->where('users.id', $id)))
            ->when($filters['label_id'] ?? null, fn ($q, $id) => $q->whereHas('labels', fn ($l) => $l->where('labels.id', $id)))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['q'] ?? null, fn ($q, $text) => $q->where('title', 'like', '%'.addcslashes((string) $text, '%_\\').'%'))
            ->orderBy('position')
            ->orderBy('id')
            ->cursorPaginate(100);

        return TaskResource::collection($tasks);
    }

    public function mine(Request $request, MyTasks $myTasks): JsonResponse
    {
        return response()->json([
            'data' => collect($myTasks->for($request->user()))
                ->map(fn ($tasks) => TaskResource::collection($tasks)->resolve()),
        ]);
    }

    public function store(Request $request, Project $project, CreateTask $create): JsonResponse
    {
        Gate::authorize('editTasks', $project);

        $task = $create->handle($project, $request->user(), $request->validate(ProjectRules::task()));

        return $this->resource($task)->response()->setStatusCode(201);
    }

    /**
     * By id, or by reference: /api/v1/tasks/VTX-123. `can` says what the
     * person may do with it.
     */
    public function show(string $task): TaskResource
    {
        $model = ctype_digit($task)
            ? Task::query()->findOrFail((int) $task)
            : Task::query()->whereRef($task)->firstOrFail();

        Gate::authorize('view', $model);

        return $this->resource($model)->additional(['can' => [
            'edit' => Gate::allows('update', $model),
            'comment' => Gate::allows('comment', $model->project),
            'log_time' => Gate::allows('logTime', $model),
        ]]);
    }

    public function update(Request $request, Task $task, UpdateTask $update): TaskResource
    {
        Gate::authorize('update', $task);

        return $this->resource($update->handle($task, $request->validate(ProjectRules::task(partial: true))));
    }

    public function move(Request $request, Task $task, MoveTask $move): TaskResource
    {
        Gate::authorize('update', $task);

        $data = $request->validate(['status_id' => ['required', 'integer'], 'index' => ['nullable', 'integer', 'min:0']]);

        return $this->resource($move->handle($task, (int) $data['status_id'], isset($data['index']) ? (int) $data['index'] : null));
    }

    public function complete(Request $request, Task $task, CompleteTask $complete): TaskResource
    {
        Gate::authorize('update', $task);

        return $this->resource($complete->handle($task, $request->boolean('done', true)));
    }

    public function destroy(Task $task, DeleteTask $delete): Response
    {
        Gate::authorize('delete', $task);

        $delete->handle($task);

        return response()->noContent();
    }

    public function addDependency(Request $request, Task $task, ManageDependency $dependencies): TaskResource
    {
        Gate::authorize('update', $task);

        $data = $request->validate(['depends_on_id' => ['required', 'integer']]);
        $blocker = Task::query()->findOrFail((int) $data['depends_on_id']);
        Gate::authorize('view', $blocker);
        $dependencies->add($task, $blocker);

        return $this->resource($task);
    }

    public function removeDependency(Task $task, Task $blocker, ManageDependency $dependencies): Response
    {
        Gate::authorize('update', $task);

        $dependencies->remove($task, $blocker);

        return response()->noContent();
    }

    private function resource(Task $task): TaskResource
    {
        return new TaskResource(Task::query()->withListData()->findOrFail($task->id));
    }

    /**
     * Makes a task come back: `frequency` is daily (work days), weekly,
     * biweekly, monthly, quarterly or yearly. The next one is made on its
     * start day, or its due day when it has no start.
     */
    public function repeat(Request $request, Task $task, RepeatTask $repeat): JsonResponse
    {
        Gate::authorize('update', $task);

        /** @var array{frequency: string, ends_on?: string|null} $data */
        $data = $request->validate(ProjectRules::repeat());

        return response()->json(['data' => $repeat->set($task, $request->user(), $data)->present()]);
    }

    public function stopRepeating(Task $task, RepeatTask $repeat): Response
    {
        Gate::authorize('update', $task);
        $repeat->stop($task);

        return response()->noContent();
    }
}
