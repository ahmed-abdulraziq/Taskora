<?php

namespace App\Domain\Files\Queries;

use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Projects\Models\Project;
use App\Models\User;

/**
 * Every file in a project's folder and below, its tasks' attachments
 * included, that the reader may see: the project's Files tab (T-405).
 */
class ProjectFiles
{
    /** The newest this many are listed; the file library has them all. */
    public const LIMIT = 300;

    public function __construct(private FolderRoots $roots, private FileBrowser $browser) {}

    /**
     * @return array{folder_id: int, files: array<int, array<string, mixed>>}
     */
    public function for(Project $project, User $user): array
    {
        $root = $this->roots->project($project);

        $files = File::query()
            ->with(['uploader', 'currentVersion', 'folder.project', 'task.project'])
            ->whereIn('folder_id', Folder::query()->subtreeOf($root)->select('id'))
            ->orderByDesc('updated_at')
            ->limit(self::LIMIT)
            ->get();

        return [
            'folder_id' => $root->id,
            'files' => $files
                ->map(fn (File $file) => $this->browser->file($file, $user, withLocation: true))
                ->filter(fn (array $file) => $file['level'] !== null)
                ->values()
                ->all(),
        ];
    }
}
