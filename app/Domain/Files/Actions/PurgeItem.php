<?php

namespace App\Domain\Files\Actions;

use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileStorage;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a file or folder for good: its stored bytes, every version, and
 * the shares and requests on it. The access log keeps its lines.
 */
class PurgeItem
{
    public function __construct(private FileStorage $storage, private FileLog $log) {}

    public function handle(Folder|File $item, ?User $user = null): void
    {
        $this->log->record($user, FileAction::Purged, $item);

        if ($item instanceof File) {
            $this->purgeFiles(collect([$item]));

            return;
        }

        $folderIds = Folder::withoutGlobalScopes()->withTrashed()
            ->where('company_id', $item->company_id)
            ->where('path', 'like', $item->path.'%')
            ->pluck('id');

        File::withoutGlobalScopes()->withTrashed()
            ->whereIn('folder_id', $folderIds)
            ->chunkById(200, fn (Collection $files) => $this->purgeFiles($files));

        DB::transaction(function () use ($item, $folderIds) {
            $this->forgetAccess(Folder::MORPH, $folderIds->all());
            // Children go with their parent (foreign key cascade).
            Folder::withoutGlobalScopes()->withTrashed()->whereKey($item->id)->forceDelete();
        });
    }

    /**
     * Everything stored for a project, a department or a person, when that
     * goes away.
     */
    public function root(?Folder $root): void
    {
        if ($root) {
            $this->handle($root);
        }
    }

    /**
     * @param  Collection<int, File>  $files
     */
    private function purgeFiles(Collection $files): void
    {
        $ids = $files->pluck('id')->all();

        FileVersion::withoutGlobalScopes()
            ->whereIn('file_id', $ids)
            ->whereNull('copy_of_id')
            ->get()
            ->each(fn (FileVersion $v) => $this->storage->delete($v));

        DB::transaction(function () use ($ids) {
            $this->forgetAccess(File::MORPH, $ids);
            File::withoutGlobalScopes()->withTrashed()->whereIn('id', $ids)->forceDelete();
        });
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function forgetAccess(string $type, array $ids): void
    {
        AccessGrant::withoutGlobalScopes()->where('subject_type', $type)->whereIn('subject_id', $ids)->delete();
        AccessRequest::withoutGlobalScopes()->where('subject_type', $type)->whereIn('subject_id', $ids)->delete();
    }
}
