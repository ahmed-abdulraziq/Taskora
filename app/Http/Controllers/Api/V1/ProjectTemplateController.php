<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Projects\Actions\ManageProjectTemplate;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProjectTemplateController extends Controller
{
    /**
     * The company's templates: pass one's id as template_id when creating
     * a project.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('create', Project::class);

        return response()->json(['data' => ProjectTemplate::query()->orderBy('name')->get()->map(fn (ProjectTemplate $t) => $t->present())]);
    }

    /**
     * Saves the project as a template, in place of one with the same name.
     */
    public function store(Request $request, Project $project, ManageProjectTemplate $templates): JsonResponse
    {
        Gate::authorize('update', $project);
        Gate::authorize('create', Project::class);

        $template = $templates->save($project, $request->user(), $request->validate(ProjectRules::template())['name']);

        return response()->json(['data' => $template->present()], 201);
    }

    public function destroy(ProjectTemplate $projectTemplate, ManageProjectTemplate $templates): Response
    {
        Gate::authorize('delete', $projectTemplate);
        $templates->delete($projectTemplate);

        return response()->noContent();
    }
}
