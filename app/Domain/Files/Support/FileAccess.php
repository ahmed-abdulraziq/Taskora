<?php

namespace App\Domain\Files\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;

/**
 * Who can reach a folder or file, and how far (T-407). The one place these
 * rules live: the web app, the API and download links all ask here,
 * through FileItemPolicy.
 *
 * A root folder's kind gives the default access:
 * - Company files: every member can view; Owners and Admins manage.
 * - A department: its members edit; its head, Owners and Admins manage.
 * - A project: Leads manage, Members edit, Viewers view (from ProjectAccess).
 * - My files: only their owner.
 *
 * Folders inherit from their parent; access given by name (AccessGrant)
 * adds to that, for the folder and everything inside it. A restricted
 * folder or file inherits nothing: only the people named on it (or inside
 * it) get in. Guests get nothing by default and at most Comment.
 *
 * Bound per request; anything that changes access calls flush().
 */
class FileAccess
{
    /** @var array<string, AccessLevel|null> */
    private array $folderLevels = [];

    /** @var array<int, array<string, array{0: AccessLevel, 1: AccessLevel|null}>> */
    private array $grants = [];

    /** @var array<int, Folder> */
    private array $folders = [];

    /** @var array<string, Membership|null> */
    private array $memberships = [];

    public function __construct(private CurrentCompany $current, private ProjectAccess $projects) {}

    public function flush(): void
    {
        $this->folderLevels = [];
        $this->grants = [];
        $this->folders = [];
        $this->memberships = [];
    }

    /**
     * The user's level on a folder or file, or null for no access. With
     * $forDownload, shares that forbid downloads don't count.
     */
    public function levelFor(User $user, Folder|File $item, bool $forDownload = false): ?AccessLevel
    {
        $membership = $this->membership($user, $item->company_id);

        if (! $membership) {
            return null;
        }

        if ($item instanceof Folder) {
            return $this->folderLevel($user, $membership, $item, $forDownload);
        }

        $folder = $this->folder($item->folder_id);
        $inherited = $item->restricted || ! $folder ? null : $this->folderLevel($user, $membership, $folder, $forDownload);

        return $this->cap($membership, AccessLevel::max($inherited, $this->grantLevel($user, $item, $forDownload)));
    }

    public function can(User $user, Folder|File $item, AccessLevel $needed): bool
    {
        return (bool) $this->levelFor($user, $item)?->includes($needed);
    }

    public function canDownload(User $user, Folder|File $item): bool
    {
        return $this->levelFor($user, $item, forDownload: true) !== null;
    }

    /**
     * Remember folders already loaded (a listing's parent, a tree's roots),
     * so walking up the tree doesn't query again.
     *
     * @param  iterable<Folder>  $folders
     */
    public function remember(iterable $folders): void
    {
        foreach ($folders as $folder) {
            $this->folders[$folder->id] = $folder;
        }
    }

    private function folderLevel(User $user, Membership $membership, Folder $folder, bool $forDownload): ?AccessLevel
    {
        $key = $user->id.':'.$folder->id.':'.(int) $forDownload;

        if (array_key_exists($key, $this->folderLevels)) {
            return $this->folderLevels[$key];
        }

        $this->folders[$folder->id] = $folder;
        $this->loadAncestors($folder);

        if ($folder->restricted) {
            $inherited = null;
        } elseif ($folder->parent_id === null) {
            $inherited = $this->rootDefault($user, $membership, $folder);
        } else {
            $parent = $this->folder($folder->parent_id);
            $inherited = $parent ? $this->folderLevel($user, $membership, $parent, $forDownload) : null;
        }

        return $this->folderLevels[$key] = $this->cap(
            $membership,
            AccessLevel::max($inherited, $this->grantLevel($user, $folder, $forDownload)),
        );
    }

    /**
     * What a root folder's kind gives this member, before any share.
     */
    public function rootDefault(User $user, Membership $membership, Folder $root): ?AccessLevel
    {
        if ($root->kind === FolderKind::Personal) {
            return $root->owner_id === $user->id ? AccessLevel::Manage : null;
        }

        // Guests get nothing by default, only what is shared with them.
        if ($membership->role === CompanyRole::Guest) {
            return null;
        }

        $admin = $membership->can(CompanyPermission::ManageFiles);

        return match ($root->kind) {
            FolderKind::Company => $admin ? AccessLevel::Manage : AccessLevel::View,
            FolderKind::Department => $admin ? AccessLevel::Manage : $this->departmentDefault($user, $membership, $root),
            FolderKind::Project => $this->projectDefault($user, $root),
            FolderKind::Folder => null,
        };
    }

    private function departmentDefault(User $user, Membership $membership, Folder $root): ?AccessLevel
    {
        // The tree's roots come with their department (FolderRoots::forUser).
        $department = match (true) {
            $root->relationLoaded('department') => $root->department,
            $root->department_id !== null => Department::withoutGlobalScopes()->find($root->department_id),
            default => null,
        };

        if (! $department) {
            return null;
        }

        if ($department->head_user_id === $user->id) {
            return AccessLevel::Manage;
        }

        return $membership->department_id === $department->id ? AccessLevel::Edit : null;
    }

    private function projectDefault(User $user, Folder $root): ?AccessLevel
    {
        // The tree's roots come with their project and the user's role in
        // it (FolderRoots::forUser).
        $project = match (true) {
            $root->relationLoaded('project') => $root->project,
            $root->project_id !== null => Project::withoutGlobalScopes()->find($root->project_id),
            default => null,
        };

        if (! $project) {
            return null;
        }

        $level = match ($this->projects->roleFor($user, $project)) {
            ProjectRole::Lead => AccessLevel::Manage,
            ProjectRole::Member => AccessLevel::Edit,
            ProjectRole::Viewer => AccessLevel::View,
            null => null,
        };

        // Archived projects are read-only.
        return $project->isArchived() ? AccessLevel::min($level, AccessLevel::View) : $level;
    }

    private function grantLevel(User $user, Folder|File $item, bool $forDownload): ?AccessLevel
    {
        $grants = $this->grantsOf($user, $item->company_id);
        $found = $grants[$item->getMorphClass().':'.$item->id] ?? null;

        return $found ? $found[$forDownload ? 1 : 0] : null;
    }

    /**
     * Every share this user holds in the company, loaded once: the highest
     * level per item, and the highest that allows downloads.
     *
     * @return array<string, array{0: AccessLevel, 1: AccessLevel|null}>
     */
    private function grantsOf(User $user, int $companyId): array
    {
        if (isset($this->grants[$user->id])) {
            return $this->grants[$user->id];
        }

        $map = [];
        $rows = AccessGrant::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->active()
            ->get(['subject_type', 'subject_id', 'level', 'allow_download']);

        foreach ($rows as $grant) {
            $key = $grant->subject_type.':'.$grant->subject_id;
            [$level, $download] = $map[$key] ?? [null, null];
            $map[$key] = [
                AccessLevel::max($level, $grant->level) ?? $grant->level,
                $grant->allow_download ? AccessLevel::max($download, $grant->level) : $download,
            ];
        }

        return $this->grants[$user->id] = $map;
    }

    private function cap(Membership $membership, ?AccessLevel $level): ?AccessLevel
    {
        return $membership->role === CompanyRole::Guest ? AccessLevel::min($level, AccessLevel::Comment) : $level;
    }

    private function folder(int $id): ?Folder
    {
        return $this->folders[$id] ??= Folder::withoutGlobalScopes()->withTrashed()->find($id);
    }

    private function loadAncestors(Folder $folder): void
    {
        $missing = array_diff($folder->ancestorIds(), array_keys($this->folders));

        if ($missing) {
            $this->remember(Folder::withoutGlobalScopes()->withTrashed()->whereIn('id', $missing)->get());
        }
    }

    private function membership(User $user, int $companyId): ?Membership
    {
        $key = $user->id.':'.$companyId;

        if (array_key_exists($key, $this->memberships)) {
            return $this->memberships[$key];
        }

        $membership = $this->current->membership();

        if (! ($this->current->id() === $companyId && $membership?->user_id === $user->id)) {
            $membership = Membership::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->first();
        }

        return $this->memberships[$key] = $membership?->isActive() ? $membership : null;
    }
}
