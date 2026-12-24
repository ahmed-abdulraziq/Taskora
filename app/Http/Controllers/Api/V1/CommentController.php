<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Collaboration\Actions\PostComment;
use App\Domain\Collaboration\Models\Comment;
use App\Domain\Collaboration\Queries\CommentThread;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collaboration\CommentRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Comments on tasks and projects for the mobile app (T-401). Same Actions
 * as the web app; a change answers with the comment as it is now.
 */
class CommentController extends Controller
{
    public function __construct(private CommentThread $thread) {}

    /**
     * A task's comments, oldest first.
     */
    public function forTask(Request $request, Task $task): JsonResponse
    {
        Gate::authorize('view', $task);

        return response()->json(['data' => $this->thread->forTask($task, $request->user())]);
    }

    /**
     * The project's own discussion, oldest first.
     */
    public function forProject(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        return response()->json(['data' => $this->thread->forProject($project, $request->user())]);
    }

    public function storeForTask(Request $request, Task $task, PostComment $post): JsonResponse
    {
        return $this->store($request, $task->project, $task, $post);
    }

    public function storeForProject(Request $request, Project $project, PostComment $post): JsonResponse
    {
        return $this->store($request, $project, null, $post);
    }

    public function update(Request $request, Comment $comment, PostComment $post): JsonResponse
    {
        Gate::authorize('update', $comment);
        $data = $request->validate(CommentRules::update());
        $post->edit($comment, $request->user(), (string) ($data['body'] ?? ''), $data['mention_ids'] ?? []);

        return $this->answer($request, $comment);
    }

    public function destroy(Comment $comment, PostComment $post): Response
    {
        Gate::authorize('delete', $comment);
        $post->delete($comment);

        return response()->noContent();
    }

    private function store(Request $request, Project $project, ?Task $task, PostComment $post): JsonResponse
    {
        Gate::authorize('comment', $project);
        $data = $request->validate(CommentRules::store());

        return $this->answer($request, $post->handle(
            $request->user(),
            $project,
            $task,
            (string) ($data['body'] ?? ''),
            $data['mention_ids'] ?? [],
            CommentRules::files($request),
            (bool) ($data['internal'] ?? false),
        ), 201);
    }

    private function answer(Request $request, Comment $comment, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->thread->one($comment, $request->user())], $status);
    }
}
