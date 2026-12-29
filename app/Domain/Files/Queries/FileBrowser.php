<?php

namespace App\Domain\Files\Queries;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileType;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileActivity;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Files\Support\FolderRoots;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Everything the Files page and the files API show, already filtered by
 * what the user may see: a locked file never shows up, not even in search.
 * Items come out as plain arrays, the same for the web and the API.
 */
class FileBrowser
{
    public function __construct(
        private FileAccess $access,
        private FolderRoots $roots,
        private CurrentCompany $current,
    ) {}

    /**
     * The tree's roots the user can open, then what was shared with them
     * from places they can't otherwise reach.
     *
     * @return array{roots: array<int, array<string, mixed>>, shared: array<int, array<string, mixed>>}
     */
    public function tree(Company $company, User $user, Membership $membership): array
    {
        $roots = $this->roots->forUser($company, $user, $membership);
        $this->access->remember($roots);

        return [
            'roots' => $roots
                ->filter(fn (Folder $f) => $this->access->levelFor($user, $f) !== null)
                ->map(fn (Folder $f) => $this->folder($f, $user))
                ->values()
                ->all(),
            'shared' => $this->sharedWithMe($user),
        ];
    }

    /**
     * A folder's subfolders and files that the user can see.
     *
     * @return array{folders: array<int, array<string, mixed>>, files: array<int, array<string, mixed>>}
     */
    public function contents(Folder $folder, User $user, ?string $type = null): array
    {
        $this->access->remember([$folder]);

        $folders = $type ? collect() : Folder::query()
            ->where('parent_id', $folder->id)
            ->with(['project', 'department', 'owner'])
            ->orderBy('name')
            ->get();

        $files = $this->filesQuery($type)->where('folder_id', $folder->id)->orderBy('name')->get();

        // The Owner sees that a locked item is there, by name only, so they
        // can take back access to it (T-407).
        $ownerSees = $this->current->membership()?->role === CompanyRole::Owner;

        return [
            'folders' => $this->visibleFolders($folders, $user, $ownerSees),
            'files' => $this->visibleFiles($files, $user, withLocation: false, ownerSees: $ownerSees),
        ];
    }

    /**
     * Files whose name matches, anywhere the user can reach.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(User $user, string $text, ?string $type = null): array
    {
        $files = $this->filesQuery($type)
            ->where('name', 'like', '%'.addcslashes($text, '%_\\').'%')
            ->whereHas('folder', fn ($q) => $q->whereNull('deleted_at'))
            ->latest('updated_at')
            ->limit(300)
            ->get();

        return array_slice($this->visibleFiles($files, $user, withLocation: true), 0, 100);
    }

    /**
     * The folders from the top of what the user can see down to this one.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function breadcrumbs(Folder $folder, User $user): array
    {
        $ancestors = Folder::withTrashed()
            ->with(['project', 'department', 'owner'])
            ->whereIn('id', $folder->ancestorIds())
            ->get()
            ->sortBy(fn (Folder $f) => strlen($f->path));

        $crumbs = [];

        foreach ($ancestors->reverse() as $ancestor) {
            if ($this->access->levelFor($user, $ancestor) === null) {
                break;
            }

            array_unshift($crumbs, ['id' => $ancestor->id, 'name' => $this->displayName($ancestor, $user)]);
        }

        return $crumbs;
    }

    /**
     * Deleted files and folders the user manages, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function trash(User $user): array
    {
        $folders = Folder::onlyTrashed()
            ->whereHas('parent', fn ($q) => $q->whereNull('deleted_at'))
            ->latest('deleted_at')
            ->limit(200)
            ->get()
            ->filter(fn (Folder $f) => $this->access->can($user, $f, AccessLevel::Manage))
            ->map(fn (Folder $f) => [...$this->folder($f, $user), 'deleted_at' => $f->deleted_at?->toIso8601String()]);

        $files = File::onlyTrashed()
            ->with(['uploader', 'currentVersion', 'task.project'])
            ->whereHas('folder', fn ($q) => $q->whereNull('deleted_at'))
            ->latest('deleted_at')
            ->limit(300)
            ->get()
            ->filter(fn (File $f) => $this->access->can($user, $f, AccessLevel::Manage))
            ->map(fn (File $f) => [...$this->file($f, $user), 'deleted_at' => $f->deleted_at?->toIso8601String()]);

        return $folders->concat($files)->sortByDesc('deleted_at')->values()->all();
    }

    /**
     * The details panel: versions for anyone who can see the file; who has
     * access and the activity for those who manage it.
     *
     * @return array<string, mixed>
     */
    public function details(Folder|File $item, User $user): array
    {
        $level = $this->access->levelFor($user, $item);
        $manage = $level?->includes(AccessLevel::Manage) ?? false;

        return [
            'item' => $item instanceof Folder ? $this->folder($item, $user) : $this->file($item, $user),
            'versions' => $item instanceof File ? $item->versions()->with('uploader')->get()->map(fn ($v) => [
                'id' => $v->id,
                'number' => $v->number,
                'size' => $v->size,
                'current' => $v->id === $item->current_version_id,
                'uploaded_by' => $this->person($v->uploader),
                'created_at' => $v->created_at?->toIso8601String(),
            ])->values()->all() : [],
            'access' => $manage ? $this->accessList($item, $user) : null,
            'activity' => $manage ? $this->activity($item) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function folder(Folder $folder, User $user): array
    {
        $level = $this->access->levelFor($user, $folder);

        return [
            'id' => $folder->id,
            'type' => 'folder',
            'name' => $this->displayName($folder, $user),
            'kind' => $folder->kind->value,
            'parent_id' => $folder->parent_id,
            'restricted' => $folder->restricted,
            'is_root' => $folder->isRoot(),
            'color' => $folder->kind === FolderKind::Project ? $folder->project?->color : null,
            'level' => $level?->value,
            'can' => $this->abilities($user, $folder, $level),
            'updated_at' => $folder->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function file(File $file, User $user, bool $withLocation = false): array
    {
        $level = $this->access->levelFor($user, $file);

        return [
            'id' => $file->id,
            'type' => 'file',
            'name' => $file->name,
            'extension' => $file->extension,
            'file_type' => $file->type()->value,
            'mime_type' => $file->mime_type,
            'size' => $file->size,
            'folder_id' => $file->folder_id,
            'restricted' => $file->restricted,
            'previewable' => $file->previewable(),
            'version' => $file->currentVersion?->number,
            'task' => $file->task ? ['id' => $file->task->id, 'ref' => $file->task->ref, 'title' => $file->task->title] : null,
            'uploaded_by' => $this->person($file->uploader),
            'location' => $withLocation ? $this->displayName($file->folder, $user) : null,
            'level' => $level?->value,
            'can' => $this->abilities($user, $file, $level),
            'updated_at' => $file->updated_at?->toIso8601String(),
        ];
    }

    public function displayName(Folder $folder, User $user): string
    {
        return match ($folder->kind) {
            FolderKind::Company => __('files.roots.company'),
            FolderKind::Department => $folder->department->name ?? __('files.roots.department'),
            FolderKind::Project => $folder->project->name ?? __('files.roots.project'),
            FolderKind::Personal => $folder->owner_id === $user->id
                ? __('files.roots.mine')
                : __('files.roots.personal_of', ['name' => $folder->owner->name ?? '']),
            FolderKind::Folder => $folder->name,
        };
    }

    /**
     * @return array{view: bool, download: bool, comment: bool, edit: bool, manage: bool}
     */
    private function abilities(User $user, Folder|File $item, ?AccessLevel $level): array
    {
        return [
            'view' => $level !== null,
            'download' => $level !== null && $this->access->canDownload($user, $item),
            'comment' => (bool) $level?->includes(AccessLevel::Comment),
            'edit' => (bool) $level?->includes(AccessLevel::Edit) && ! $item->trashed(),
            'manage' => (bool) $level?->includes(AccessLevel::Manage),
        ];
    }

    /**
     * Shares on this item and on the folders above it, down from the
     * nearest lock, plus the rule that gives access by default.
     *
     * @return array<string, mixed>
     */
    private function accessList(Folder|File $item, User $user): array
    {
        $chain = $item instanceof File ? [$item] : [];
        $folder = $item instanceof File ? $item->folder : $item;
        $blocked = $item instanceof File && $item->restricted;

        if (! $blocked) {
            $ancestors = Folder::withTrashed()->with(['project', 'department', 'owner'])->whereIn('id', $folder->ancestorIds())->get()->keyBy('id');

            foreach (array_reverse($folder->ancestorIds()) as $id) {
                $node = $ancestors[$id] ?? null;

                if (! $node) {
                    break;
                }

                $chain[] = $node;

                if ($node->restricted) {
                    $blocked = true;
                    break;
                }
            }
        }

        $root = $blocked ? null : Folder::withTrashed()->with(['project', 'department', 'owner'])->find($folder->rootId());
        $grants = collect();

        foreach ($chain as $node) {
            $grants = $grants->concat(
                AccessGrant::query()->on($node)->active()->with('user')->get()->map(fn (AccessGrant $g) => [
                    'id' => $g->id,
                    'person' => $g->user ? $this->person($g->user) : null,
                    'email' => $g->email,
                    'level' => $g->level->value,
                    'allow_download' => $g->allow_download,
                    'expires_at' => $g->expires_at?->toIso8601String(),
                    // Shares on a folder above are changed there.
                    'inherited_from' => $node->is($item) && $node::class === $item::class
                        ? null
                        : ['id' => $node->id, 'name' => $node instanceof Folder ? $this->displayName($node, $user) : $node->name],
                ]),
            );
        }

        return [
            'restricted' => $item->restricted,
            // Locked here or above: only the people listed get in.
            'locked' => $blocked,
            'default' => $root ? ['kind' => $root->kind->value, 'name' => $this->displayName($root, $user)] : null,
            'grants' => $grants->values()->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activity(Folder|File $item): array
    {
        return FileActivity::query()
            ->where('subject_type', $item->getMorphClass())
            ->where('subject_id', $item->id)
            ->with('user')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (FileActivity $a) => [
                'id' => $a->id,
                'action' => $a->action->value,
                'person' => $this->person($a->user),
                'email' => $a->email,
                'data' => $a->data,
                'created_at' => $a->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * What was shared with this user by name, where they can't otherwise
     * reach: the top of each share.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sharedWithMe(User $user): array
    {
        $grants = AccessGrant::query()->where('user_id', $user->id)->active()->get();
        $items = collect();

        $folders = Folder::query()->with(['project', 'department', 'owner'])->whereIn('id', $grants->where('subject_type', Folder::MORPH)->pluck('subject_id'))->get();
        $files = File::query()->with(['uploader', 'currentVersion', 'task.project'])->whereIn('id', $grants->where('subject_type', File::MORPH)->pluck('subject_id'))->get();

        foreach ($folders as $folder) {
            $parent = $folder->parent;

            if (! $parent->trashed() && $this->access->levelFor($user, $parent) === null && $this->access->levelFor($user, $folder) !== null) {
                $items->push($this->folder($folder, $user));
            }
        }

        foreach ($files as $file) {
            $parent = $file->folder;

            if (! $parent->trashed() && $this->access->levelFor($user, $parent) === null && $this->access->levelFor($user, $file) !== null) {
                $items->push($this->file($file, $user));
            }
        }

        return $items->sortBy('name')->values()->all();
    }

    /**
     * @param  Collection<int, Folder>  $folders
     * @return array<int, array<string, mixed>>
     */
    private function visibleFolders(Collection $folders, User $user, bool $ownerSees = false): array
    {
        return $folders
            ->map(fn (Folder $f) => match (true) {
                $this->access->levelFor($user, $f) !== null => $this->folder($f, $user),
                $ownerSees && $f->restricted => [...$this->folder($f, $user), 'locked_out' => true],
                default => null,
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, File>  $files
     * @return array<int, array<string, mixed>>
     */
    private function visibleFiles(Collection $files, User $user, bool $withLocation = false, bool $ownerSees = false): array
    {
        return $files
            ->map(fn (File $f) => match (true) {
                $this->access->levelFor($user, $f) !== null => $this->file($f, $user, $withLocation),
                $ownerSees && $f->restricted => [...$this->file($f, $user, $withLocation), 'locked_out' => true],
                default => null,
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return Builder<File>
     */
    private function filesQuery(?string $type): Builder
    {
        $query = File::query()->with(['uploader', 'currentVersion', 'task.project', 'folder.project', 'folder.department', 'folder.owner']);

        if ($type && ($fileType = FileType::tryFrom($type))) {
            $known = collect(FileType::cases())->flatMap(fn (FileType $t) => $t->extensions())->all();

            $fileType === FileType::Other
                ? $query->where(fn ($q) => $q->whereNull('extension')->orWhereNotIn('extension', $known))
                : $query->whereIn('extension', $fileType->extensions());
        }

        return $query;
    }

    /**
     * @return array{id: int, name: string, avatar_url: string|null}|null
     */
    private function person(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $user->avatar_url] : null;
    }
}
