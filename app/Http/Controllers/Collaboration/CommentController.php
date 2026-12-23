<?php

namespace App\Http\Controllers\Collaboration;

use App\Domain\Collaboration\Actions\PostComment;
use App\Domain\Collaboration\Models\Comment;
use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use App\Http\Requests\Files\FileRules;
use App\Rules\FileSizeLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

/**
 * Comments on tasks and projects (T-401).
 */
class CommentController extends Controller
{
    public function storeForTask(Request $request, Company $company, Task $task, PostComment $post): RedirectResponse
    {
        $project = $task->project;
        Gate::authorize('comment', $project);
        $data = $request->validate($this->rules());

        $post->handle($request->user(), $project, $task, (string) ($data['body'] ?? ''), $data['mention_ids'] ?? [], $this->files($request), (bool) ($data['internal'] ?? false));

        return back();
    }

    public function storeForProject(Request $request, Company $company, Project $project, PostComment $post): RedirectResponse
    {
        Gate::authorize('comment', $project);
        $data = $request->validate($this->rules());

        $post->handle($request->user(), $project, null, (string) ($data['body'] ?? ''), $data['mention_ids'] ?? [], $this->files($request), (bool) ($data['internal'] ?? false));

        return back();
    }

    public function update(Request $request, Company $company, Comment $comment, PostComment $post): RedirectResponse
    {
        Gate::authorize('update', $comment);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:10000'],
            'mention_ids' => ['nullable', 'array', 'max:50'],
            'mention_ids.*' => ['integer'],
        ]);

        $post->edit($comment, $request->user(), (string) ($data['body'] ?? ''), $data['mention_ids'] ?? []);

        return back();
    }

    public function destroy(Company $company, Comment $comment, PostComment $post): RedirectResponse
    {
        Gate::authorize('delete', $comment);
        $post->delete($comment);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:10000'],
            'mention_ids' => ['nullable', 'array', 'max:50'],
            'mention_ids.*' => ['integer'],
            'internal' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:'.FileRules::MAX_FILES, FileSizeLimit::forCurrentCompany()],
            'files.*' => ['file'],
        ];
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function files(Request $request): array
    {
        /** @var array<int, UploadedFile> $files */
        $files = array_values(array_filter((array) $request->file('files', []), fn ($f) => $f instanceof UploadedFile));

        return $files;
    }
}
