<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Tasks\Queries\MyTasks;
use App\Http\Controllers\Controller;
use App\Http\Presenters\TaskDrawer;
use App\Http\Resources\V1\TaskResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MyTasksController extends Controller
{
    public function __invoke(Request $request, MyTasks $myTasks, TaskDrawer $drawer): Response
    {
        $groups = collect($myTasks->for($request->user()))
            ->map(fn ($tasks) => TaskResource::collection($tasks)->resolve());

        return Inertia::render('my-tasks', [
            'groups' => $groups,
            'drawer' => fn () => $drawer->forRequest($request),
        ]);
    }
}
