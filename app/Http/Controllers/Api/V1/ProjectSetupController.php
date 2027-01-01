<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Projects\Actions\DeleteTaskStatus;
use App\Domain\Projects\Actions\ManageProjectBudget;
use App\Domain\Projects\Actions\ManageTaskField;
use App\Domain\Projects\Actions\SaveLabel;
use App\Domain\Projects\Actions\SaveTaskStatus;
use App\Domain\Projects\Enums\BudgetKind;
use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Projects\Queries\BudgetUse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use App\Http\Resources\V1\LabelResource;
use App\Http\Resources\V1\TaskStatusResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * A project's budget, statuses, labels and its own task fields.
 */
class ProjectSetupController extends Controller
{
    /**
     * What the project may take and how much of it is spent, or null.
     */
    public function budget(Request $request, Project $project, BudgetUse $budgets): JsonResponse
    {
        Gate::authorize('update', $project);

        return response()->json(['data' => $budgets->for($request->user(), $project)]);
    }

    public function setBudget(Request $request, Project $project, ManageProjectBudget $manage, BudgetUse $budgets): JsonResponse
    {
        Gate::authorize('update', $project);
        $data = $request->validate(ProjectRules::budget());
        $manage->set($project, $request->user(), BudgetKind::from((string) $data['kind']), (float) $data['total']);

        return response()->json(['data' => $budgets->for($request->user(), $project)]);
    }

    public function removeBudget(Request $request, Project $project, ManageProjectBudget $manage): Response
    {
        Gate::authorize('update', $project);
        $manage->remove($project, $request->user());

        return response()->noContent();
    }

    public function statuses(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return TaskStatusResource::collection($project->statuses()->withCount('tasks')->get());
    }

    public function storeStatus(Request $request, Project $project, SaveTaskStatus $save): JsonResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string, category: string} $data */
        $data = $request->validate(ProjectRules::status());

        return (new TaskStatusResource($save->handle($project, $data)))->response()->setStatusCode(201);
    }

    public function updateStatus(Request $request, Project $project, TaskStatus $status, SaveTaskStatus $save): TaskStatusResource
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string, category: string} $data */
        $data = $request->validate(ProjectRules::status());

        return new TaskStatusResource($save->handle($project, $data, $status));
    }

    public function destroyStatus(Request $request, Project $project, TaskStatus $status, DeleteTaskStatus $delete): Response
    {
        Gate::authorize('update', $project);

        $data = $request->validate(['move_to' => ['nullable', 'integer']]);
        $delete->handle($status, isset($data['move_to']) ? (int) $data['move_to'] : null);

        return response()->noContent();
    }

    public function labels(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return LabelResource::collection($project->labels()->get());
    }

    public function storeLabel(Request $request, Project $project, SaveLabel $save): JsonResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string} $data */
        $data = $request->validate(ProjectRules::label($project->id));

        return (new LabelResource($save->handle($project, $data)))->response()->setStatusCode(201);
    }

    public function updateLabel(Request $request, Project $project, Label $label, SaveLabel $save): LabelResource
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string} $data */
        $data = $request->validate(ProjectRules::label($project->id, $label->id));

        return new LabelResource($save->handle($project, $data, $label));
    }

    public function destroyLabel(Project $project, Label $label): Response
    {
        Gate::authorize('update', $project);

        $label->delete();

        return response()->noContent();
    }

    /**
     * The project's own task fields. A task's `fields` holds their values
     * by id.
     */
    public function taskFields(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['data' => $project->taskFields()->get()->map(fn (TaskField $field) => $field->present())]);
    }

    public function storeTaskField(Request $request, Project $project, ManageTaskField $manage): JsonResponse
    {
        Gate::authorize('update', $project);

        return response()->json(['data' => $manage->create($project, $request->validate(ProjectRules::taskField($project->id)))->present()], 201);
    }

    public function updateTaskField(Request $request, Project $project, TaskField $taskField, ManageTaskField $manage): JsonResponse
    {
        Gate::authorize('update', $project);

        return response()->json(['data' => $manage->update($taskField, $request->validate(ProjectRules::taskField($project->id, $taskField->id)))->present()]);
    }

    public function destroyTaskField(Project $project, TaskField $taskField, ManageTaskField $manage): Response
    {
        Gate::authorize('update', $project);
        $manage->delete($taskField);

        return response()->noContent();
    }
}
