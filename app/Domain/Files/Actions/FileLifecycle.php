<?php

namespace App\Domain\Files\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What happens to files when people and projects come and go (T-408,
 * T-409):
 *
 * - A Guest taken off a project loses the shares inside that project.
 * - Someone leaving the company loses every share, and their My files
 *   move to their manager (or department head, or an Owner).
 * - Expired shares and old trash are cleared every day.
 */
class FileLifecycle
{
    public function __construct(
        private FolderRoots $roots,
        private FileAccess $access,
        private FileLog $log,
        private PurgeItem $purge,
    ) {}

    public function guestLeftProject(Project $project, int $userId): void
    {
        $root = Folder::withoutGlobalScopes()->withTrashed()
            ->where('company_id', $project->company_id)
            ->where('kind', FolderKind::Project)
            ->where('project_id', $project->id)
            ->whereNull('parent_id')
            ->first();

        if (! $root) {
            return;
        }

        $folderIds = Folder::withoutGlobalScopes()->withTrashed()->where('path', 'like', $root->path.'%')->pluck('id');
        $fileIds = File::withoutGlobalScopes()->withTrashed()->whereIn('folder_id', $folderIds)->pluck('id');

        AccessGrant::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('subject_type', Folder::MORPH)->whereIn('subject_id', $folderIds))
                ->orWhere(fn ($q) => $q->where('subject_type', File::MORPH)->whereIn('subject_id', $fileIds)))
            ->delete();

        $this->access->flush();
    }

    /**
     * Before a membership is removed. Returns who received the files, if
     * anyone did.
     */
    public function memberLeaving(Membership $leaving): ?User
    {
        AccessGrant::withoutGlobalScopes()
            ->where('company_id', $leaving->company_id)
            ->where('user_id', $leaving->user_id)
            ->delete();

        $company = Company::query()->findOrFail($leaving->company_id);
        $root = Folder::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('kind', FolderKind::Personal)
            ->where('owner_id', $leaving->user_id)
            ->whereNull('parent_id')
            ->first();

        $heir = $this->heir($leaving);
        $hasFiles = $root && (
            Folder::withoutGlobalScopes()->where('parent_id', $root->id)->exists()
            || File::withoutGlobalScopes()->where('folder_id', $root->id)->exists()
        );

        if (! $root || ! $heir || ! $hasFiles) {
            $this->access->flush();

            return null;
        }

        $target = app(CurrentCompany::class)->runAs($company, function () use ($company, $heir, $leaving, $root) {
            $heirRoot = $this->roots->personal($company, $heir);
            $name = __('files.handed_over_folder', ['name' => $leaving->user->name], $company->locale);
            $suffix = '';
            $i = 1;

            while (Folder::query()->where('parent_id', $heirRoot->id)->where('name', $name.$suffix)->exists()) {
                $suffix = ' ('.(++$i).')';
            }

            $target = Folder::create([
                'company_id' => $company->id,
                'parent_id' => $heirRoot->id,
                'kind' => FolderKind::Folder,
                'name' => $name.$suffix,
                'created_by' => $heir->id,
            ])->refresh();

            DB::transaction(function () use ($root, $target) {
                File::withoutGlobalScopes()->withTrashed()->where('folder_id', $root->id)->update(['folder_id' => $target->id]);

                $children = Folder::withoutGlobalScopes()->withTrashed()->where('parent_id', $root->id)->get();

                foreach ($children as $child) {
                    $oldPath = $child->path;
                    $newPath = $target->path.$child->id.'/';
                    $child->forceFill(['parent_id' => $target->id])->saveQuietly();

                    Folder::withoutGlobalScopes()->withTrashed()
                        ->where('path', 'like', $oldPath.'%')
                        ->get(['id', 'path'])
                        ->each(fn (Folder $f) => $f->forceFill(['path' => $newPath.substr($f->path, strlen($oldPath))])->saveQuietly());
                }
            });

            return $target;
        });

        $this->access->flush();
        $this->log->record(null, FileAction::HandedOver, $target, ['from' => $leaving->user->name, 'to' => $heir->name]);

        return $heir;
    }

    /**
     * A deleted department's folder becomes a plain folder in Company
     * files, with its name, so nothing is lost; admins manage it.
     */
    public function departmentDeleted(Department $department): void
    {
        $root = Folder::withoutGlobalScopes()->withTrashed()
            ->where('company_id', $department->company_id)
            ->where('kind', FolderKind::Department)
            ->where('department_id', $department->id)
            ->whereNull('parent_id')
            ->first();

        if (! $root) {
            return;
        }

        $company = Company::query()->findOrFail($department->company_id);

        app(CurrentCompany::class)->runAs($company, function () use ($root, $company, $department) {
            $parent = $this->roots->company($company);
            $name = $department->name;
            $i = 1;

            while (Folder::query()->where('parent_id', $parent->id)->where('name', $name)->exists()) {
                $name = $department->name.' ('.(++$i).')';
            }

            DB::transaction(function () use ($root, $parent, $name) {
                $oldPath = $root->path;
                $newPath = $parent->path.$root->id.'/';

                $root->forceFill([
                    'parent_id' => $parent->id,
                    'kind' => FolderKind::Folder,
                    'department_id' => null,
                    'name' => $name,
                ])->saveQuietly();

                Folder::withoutGlobalScopes()->withTrashed()
                    ->where('path', 'like', $oldPath.'%')
                    ->get(['id', 'path'])
                    ->each(fn (Folder $f) => $f->forceFill(['path' => $newPath.substr($f->path, strlen($oldPath))])->saveQuietly());
            });
        });

        $this->access->flush();
    }

    /**
     * Deletes the files of a project that is being deleted,
     * bytes included.
     */
    public function purgeRootOf(Project $owner): void
    {
        Folder::withoutGlobalScopes()->withTrashed()
            ->where('company_id', $owner->company_id)
            ->where('project_id', $owner->id)
            ->whereNull('parent_id')
            ->get()
            ->each(fn (Folder $root) => $this->purge->handle($root));

        $this->access->flush();
    }

    /**
     * Deletes expired shares and empties trash older than the limit.
     *
     * @return array{shares: int, purged: int}
     */
    public function prune(): array
    {
        $shares = AccessGrant::withoutGlobalScopes()->where('expires_at', '<=', now())->delete();
        $before = now()->subDays((int) config('taskora.files.trash_days'));
        $purged = 0;

        // Whole trashed folders first (their files go with them), then files
        // trashed on their own.
        Folder::withoutGlobalScopes()->onlyTrashed()
            ->where('deleted_at', '<=', $before)
            ->orderBy('path')
            ->get()
            ->each(function (Folder $folder) use (&$purged) {
                if (Folder::withoutGlobalScopes()->onlyTrashed()->whereKey($folder->id)->exists()) {
                    $this->purge->handle($folder);
                    $purged++;
                }
            });

        File::withoutGlobalScopes()->onlyTrashed()
            ->where('deleted_at', '<=', $before)
            ->get()
            ->each(function (File $file) use (&$purged) {
                $this->purge->handle($file);
                $purged++;
            });

        return ['shares' => $shares, 'purged' => $purged];
    }

    /**
     * Who gets a leaving member's files: their manager, else the head of
     * their department, else an Owner.
     */
    private function heir(Membership $leaving): ?User
    {
        $candidates = array_filter([
            $leaving->manager_id,
            $leaving->department_id ? Department::withoutGlobalScopes()->whereKey($leaving->department_id)->value('head_user_id') : null,
        ]);

        foreach ($candidates as $userId) {
            if ($userId !== $leaving->user_id && $this->isActiveMember($leaving->company_id, (int) $userId)) {
                return User::query()->find((int) $userId);
            }
        }

        $owner = Membership::query()
            ->where('company_id', $leaving->company_id)
            ->where('role', CompanyRole::Owner)
            ->where('status', 'active')
            ->where('user_id', '!=', $leaving->user_id)
            ->orderBy('id')
            ->first();

        return $owner?->user;
    }

    private function isActiveMember(int $companyId, int $userId): bool
    {
        return Membership::query()->where('company_id', $companyId)->where('user_id', $userId)->where('status', 'active')->exists();
    }
}
