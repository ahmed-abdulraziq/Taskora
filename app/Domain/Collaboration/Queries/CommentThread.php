<?php

namespace App\Domain\Collaboration\Queries;

use App\Domain\Collaboration\Models\Comment;
use App\Domain\Files\Models\File;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The comments on a task, or on a project itself, as the reader sees them
 * (T-401): oldest first, with who was mentioned, the files the reader may
 * open, and what the reader may do with each.
 */
class CommentThread
{
    /** The newest this many are shown. */
    public const LIMIT = 200;

    public function __construct(private FileBrowser $files, private ProjectAccess $access) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forTask(Task $task, User $reader): array
    {
        return $this->present(
            Comment::query()->where('task_id', $task->id),
            $task->project,
            $reader,
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forProject(Project $project, User $reader): array
    {
        return $this->present(
            Comment::query()->where('project_id', $project->id)->whereNull('task_id'),
            $project,
            $reader,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function one(Comment $comment, User $reader): array
    {
        return $this->present(Comment::query()->whereKey($comment->id), $comment->project, $reader)[0];
    }

    /**
     * @param  Builder<Comment>  $query
     * @return array<int, array<string, mixed>>
     */
    private function present($query, Project $project, User $reader): array
    {
        $comments = $query
            ->when($this->access->isGuest($reader, $project->company_id), fn ($q) => $q->where('internal', false))
            ->with(['author', 'mentions', 'files.uploader', 'files.currentVersion', 'files.folder'])
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->reverse()
            ->values();

        $canManage = $this->access->canManage($reader, $project);
        $open = ! $project->isArchived();

        return $comments->map(function (Comment $comment) use ($reader, $canManage, $open) {
            $mine = $comment->user_id === $reader->id;

            return [
                'id' => $comment->id,
                'body' => $comment->body,
                'internal' => $comment->internal,
                'author' => $comment->author
                    ? ['id' => $comment->author->id, 'name' => $comment->author->name, 'avatar_url' => $comment->author->avatar_url]
                    : null,
                'mentions' => $comment->mentions->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all(),
                'files' => $comment->files
                    ->map(fn (File $file) => $this->files->file($file->setRelation('task', null), $reader))
                    ->filter(fn (array $file) => $file['level'] !== null)
                    ->values()
                    ->all(),
                'created_at' => $comment->created_at?->toIso8601String(),
                'edited' => $comment->edited_at !== null,
                'can' => ['edit' => $mine && $open, 'delete' => ($mine && $open) || $canManage],
            ];
        })->all();
    }
}
