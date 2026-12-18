<?php

namespace App\Domain\Files\Queries;

use App\Domain\Files\Models\File;
use App\Domain\Tasks\Models\Task;
use App\Models\User;

/**
 * A task's attachments that this user can see, for the task drawer and
 * the API.
 */
class TaskAttachments
{
    public function __construct(private FileBrowser $browser) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function for(Task $task, User $user): array
    {
        $files = File::query()
            ->with(['uploader', 'currentVersion', 'folder'])
            ->where('task_id', $task->id)
            ->whereHas('folder', fn ($q) => $q->whereNull('deleted_at'))
            ->orderByDesc('updated_at')
            ->get();

        return $files
            ->map(fn (File $f) => $this->browser->file($f->setRelation('task', null), $user))
            ->filter(fn (array $f) => $f['level'] !== null)
            ->values()
            ->all();
    }
}
