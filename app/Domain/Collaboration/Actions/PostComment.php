<?php

namespace App\Domain\Collaboration\Actions;

use App\Domain\Collaboration\Models\Comment;
use App\Domain\Collaboration\Notifications\Mentioned;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Posts, edits and deletes comments on a task or a project (T-401). The
 * people mentioned must see the project; each one hears about it once.
 * Files go into the task's (or the project's) folder like any attachment.
 *
 * An internal comment (T-508) is kept from Guests: they don't see it, its
 * line in the activity, or a mention in it. Guests can't post one.
 */
class PostComment
{
    public function __construct(
        private ProjectAccess $access,
        private FolderRoots $roots,
        private UploadFile $upload,
        private ActivityLog $log,
        private LiveUpdates $live,
    ) {}

    /**
     * @param  array<int>  $mentionIds
     * @param  array<int, UploadedFile>  $files
     */
    public function handle(User $author, Project $project, ?Task $task, string $body, array $mentionIds = [], array $files = [], bool $internal = false): Comment
    {
        $body = trim($body);
        $internal = $internal && ! $this->access->isGuest($author, $project->company_id);

        if ($body === '' && $files === []) {
            throw ValidationException::withMessages(['body' => __('collaboration.errors.empty')]);
        }

        // Stored first: a file that's too big or has a virus stops here,
        // before there's a comment pointing at it.
        $stored = [];

        if ($files !== []) {
            $folder = $task ? $this->roots->task($task) : $this->roots->project($project);

            foreach ($files as $file) {
                $stored[] = $this->upload->handle($folder, $author, $file, $task?->id)->id;
            }
        }

        $mentioned = $this->mentionable($project, $mentionIds, $author, $internal);

        $comment = DB::transaction(function () use ($author, $project, $task, $body, $stored, $mentioned, $internal) {
            $comment = Comment::query()->create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'task_id' => $task?->id,
                'user_id' => $author->id,
                'body' => $body,
                'internal' => $internal,
            ]);

            $comment->files()->attach($stored);
            $comment->mentions()->attach($mentioned->modelKeys());

            return $comment;
        });

        $properties = ['comment_id' => $comment->id, 'excerpt' => Str::limit($body, 140)];
        $task
            ? $this->log->task($task, ActivityLog::COMMENTED, $properties, $author->id, $internal)
            : $this->log->project($project, ActivityLog::COMMENTED, $properties, $internal);

        $this->notify($comment, $project, $task, $mentioned, $author);
        $this->live->project($project->company_id, $project->id, 'comment', $task?->id);

        return $comment;
    }

    /**
     * @param  array<int>  $mentionIds
     */
    public function edit(Comment $comment, User $author, string $body, array $mentionIds = []): Comment
    {
        $body = trim($body);

        if ($body === '' && ! $comment->files()->exists()) {
            throw ValidationException::withMessages(['body' => __('collaboration.errors.empty')]);
        }

        $project = $comment->project;
        $mentioned = $this->mentionable($project, $mentionIds, $author, $comment->internal);
        $before = $comment->mentions()->pluck('users.id')->all();

        $comment->forceFill(['body' => $body, 'edited_at' => $body !== $comment->body ? now() : $comment->edited_at])->save();
        $comment->mentions()->sync($mentioned->modelKeys());

        // Only people mentioned for the first time hear about it.
        $this->notify($comment, $project, $comment->task, $mentioned->except($before), $author);
        $this->live->project($comment->company_id, $comment->project_id, 'comment', $comment->task_id);

        return $comment;
    }

    public function delete(Comment $comment): void
    {
        $comment->delete();
        $this->live->project($comment->company_id, $comment->project_id, 'comment', $comment->task_id);
    }

    /**
     * Active company members who can see the project, other than the
     * author; not Guests, in an internal comment.
     *
     * @param  array<int>  $ids
     * @return Collection<int, User>
     */
    private function mentionable(Project $project, array $ids, User $author, bool $internal = false): Collection
    {
        $ids = array_values(array_diff(array_unique(array_map('intval', $ids)), [$author->id]));

        if ($ids === []) {
            return new Collection;
        }

        return User::query()
            ->whereKey($ids)
            ->whereHas('memberships', fn ($q) => $q->where('company_id', $project->company_id)->where('status', MemberStatus::Active))
            ->get()
            ->filter(fn (User $user) => $this->access->canView($user, $project)
                && ! ($internal && $this->access->isGuest($user, $project->company_id)))
            ->values();
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private function notify(Comment $comment, Project $project, ?Task $task, Collection $people, User $author): void
    {
        $where = ['project_key' => $project->key, 'number' => $task?->number, 'title' => $task->title ?? $project->name];

        foreach ($people as $person) {
            $person->notify(new Mentioned($comment, $where, $author->name));
        }
    }
}
