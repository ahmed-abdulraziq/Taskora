<?php

namespace App\Http\Controllers\Files;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Actions\CreateFolder;
use App\Domain\Files\Actions\PurgeItem;
use App\Domain\Files\Actions\RestoreVersion;
use App\Domain\Files\Actions\TrashItem;
use App\Domain\Files\Actions\UpdateItem;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileSettings;
use App\Domain\Files\Support\FileStorage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Files\FileRules;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Files page (T-406): the folder tree, a folder's contents, search,
 * the trash, and a details panel with versions, access and activity.
 */
class FileController extends Controller
{
    public function __construct(private CurrentCompany $current, private FileBrowser $browser) {}

    public function index(Request $request, Company $company, UsageLimits $limits): Response
    {
        $user = $request->user();
        $filters = $request->validate(FileRules::browse());
        $membership = $this->current->membership();
        abort_unless($membership !== null, 404);

        $tree = $this->browser->tree($company, $user, $membership);
        $folder = $this->openFolder($filters, $tree);
        $file = ! empty($filters['file']) ? File::query()->find((int) $filters['file']) : null;
        $denied = null;

        if ($folder && ! Gate::allows('view', $folder)) {
            $denied = ['type' => 'folder', 'id' => $folder->id];
            $folder = null;
        }

        if ($file && ! Gate::allows('view', $file)) {
            $denied = ['type' => 'file', 'id' => $file->id];
            $file = null;
        }

        if ($file) {
            app(FileLog::class)->record($user, FileAction::Viewed, $file);
        }

        $view = $filters['view'] ?? null;
        $search = trim((string) ($filters['q'] ?? ''));
        $usage = $limits->usageFor($company)['storage_mb'];

        return Inertia::render('files/index', [
            'tree' => $tree,
            'view' => $view,
            'filters' => ['q' => $search, 'type' => $filters['type'] ?? null],
            'folder' => $folder && ! $view && $search === '' ? [
                ...$this->browser->folder($folder, $user),
                'breadcrumbs' => $this->browser->breadcrumbs($folder, $user),
            ] : null,
            'contents' => fn () => match (true) {
                $view === 'trash' => ['folders' => [], 'files' => $this->browser->trash($user)],
                $view === 'shared' => ['folders' => [], 'files' => $tree['shared']],
                $search !== '' => ['folders' => [], 'files' => $this->browser->search($user, $search, $filters['type'] ?? null)],
                $folder !== null => $this->browser->contents($folder, $user, $filters['type'] ?? null),
                default => ['folders' => [], 'files' => []],
            },
            // The details panel: the open file, or the folder when asked.
            'details' => fn () => match (true) {
                $file !== null => $this->browser->details($file, $user),
                $folder !== null && ! empty($filters['info']) => $this->browser->details($folder, $user),
                default => null,
            },
            // Someone opened a link to something they can't see: offer to ask.
            'denied' => $denied,
            'members' => fn () => $this->shareCandidates($company),
            'externalSharing' => FileSettings::externalSharing($company),
            'storage' => $usage,
            // The name of the company's own storage, when new files go there.
            'ownStorage' => StorageConnection::activeFor($company->id)?->provider->label(),
            'maxFileMb' => $limits->limitsFor($company)['max_file_size_mb'],
            'canAdmin' => $this->current->can(CompanyPermission::ManageFiles),
            'isOwner' => $membership->role === CompanyRole::Owner,
        ]);
    }

    public function storeFolder(Request $request, Company $company, CreateFolder $create): RedirectResponse
    {
        $data = $request->validate(['parent_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:200']]);
        $parent = Folder::query()->findOrFail((int) $data['parent_id']);
        Gate::authorize('update', $parent);

        $folder = $create->handle($parent, $request->user(), $data['name']);

        return to_route('files.index', ['company' => $company, 'folder' => $folder->id]);
    }

    public function upload(Request $request, Company $company, UploadFile $upload): RedirectResponse
    {
        $data = $request->validate(['folder_id' => ['required', 'integer'], ...FileRules::upload()]);
        $folder = Folder::query()->findOrFail((int) $data['folder_id']);
        Gate::authorize('update', $folder);

        $count = 0;

        foreach ($request->file('files', []) as $uploaded) {
            $upload->handle($folder, $request->user(), $uploaded);
            $count++;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('files.uploaded', $count, ['count' => $count])]);

        return back();
    }

    public function updateFolder(Request $request, Company $company, Folder $folder, UpdateItem $update): RedirectResponse
    {
        return $this->updateItem($request, $folder, $update, 'parent_id');
    }

    public function updateFile(Request $request, Company $company, File $file, UpdateItem $update): RedirectResponse
    {
        return $this->updateItem($request, $file, $update, 'folder_id');
    }

    public function destroyFolder(Request $request, Company $company, Folder $folder, TrashItem $trash): RedirectResponse
    {
        Gate::authorize('manage', $folder);
        $trash->trash($folder, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.trashed')]);

        return to_route('files.index', ['company' => $company, 'folder' => $folder->parent_id]);
    }

    public function destroyFile(Request $request, Company $company, File $file, TrashItem $trash): RedirectResponse
    {
        Gate::authorize('manage', $file);
        $trash->trash($file, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.trashed')]);

        return back();
    }

    public function restore(Request $request, Company $company, string $type, int $id, TrashItem $trash): RedirectResponse
    {
        $item = FileRules::find($type, $id, withTrashed: true);
        Gate::authorize('manage', $item);
        $trash->restore($item, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.restored')]);

        return back();
    }

    public function purge(Request $request, Company $company, string $type, int $id, PurgeItem $purge): RedirectResponse
    {
        $item = FileRules::find($type, $id, withTrashed: true);
        Gate::authorize('manage', $item);
        abort_unless($item->trashed(), 422);
        $purge->handle($item, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.purged')]);

        return back();
    }

    /**
     * Opens or downloads the current (or a given) version through a link
     * that works for a few minutes, after checking access (T-407).
     */
    public function download(Request $request, Company $company, File $file, FileStorage $storage, FileLog $log): RedirectResponse
    {
        $inline = $request->boolean('inline');
        Gate::authorize($inline ? 'view' : 'download', $file);

        $version = $request->filled('version')
            ? FileVersion::query()->where('file_id', $file->id)->findOrFail($request->integer('version'))
            : $file->currentVersion;
        abort_unless($version !== null, 404);

        // Previewing a file that may not be downloaded only works for the
        // types a browser shows by itself.
        $inline = $inline && $file->previewable();
        abort_if(! $inline && ! Gate::allows('download', $file), 403);

        // Chats show their pictures each time they open: one line an hour in
        // the file's log is enough for the same person and version.
        if (! $inline || Cache::add("file-viewed:{$request->user()->id}:{$version->id}", true, now()->addHour())) {
            $log->record($request->user(), $inline ? FileAction::Viewed : FileAction::Downloaded, $file, ['version' => $version->number]);
        }

        $response = redirect()->away($storage->temporaryUrl($version, $file->name, $inline));

        if ($inline) {
            // So the browser can reuse the picture, for less than its link lasts.
            $response->setPrivate()->setMaxAge(max(0, (int) config('taskora.files.link_minutes') * 60 - 60));
        }

        return $response;
    }

    public function restoreVersion(Request $request, Company $company, File $file, FileVersion $version, RestoreVersion $restore): RedirectResponse
    {
        Gate::authorize('update', $file);
        $restore->handle($file, $version, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.version_restored', ['number' => $version->number])]);

        return back();
    }

    private function updateItem(Request $request, Folder|File $item, UpdateItem $update, string $targetField): RedirectResponse
    {
        Gate::authorize('update', $item);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:200'],
            $targetField => ['nullable', 'integer'],
        ]);

        if (! empty($data['name'])) {
            $update->rename($item, $request->user(), $data['name']);
        }

        if (! empty($data[$targetField])) {
            $update->move($item, $request->user(), Folder::query()->findOrFail((int) $data[$targetField]));
        }

        return back();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{roots: array<int, array<string, mixed>>, shared: array<int, array<string, mixed>>}  $tree
     */
    private function openFolder(array $filters, array $tree): ?Folder
    {
        if (! empty($filters['folder'])) {
            return Folder::query()->find((int) $filters['folder']);
        }

        if (! empty($filters['file'])) {
            $file = File::query()->find((int) $filters['file']);

            return $file?->folder;
        }

        $first = $tree['roots'][0]['id'] ?? null;

        return $first ? Folder::query()->find((int) $first) : null;
    }

    /**
     * Members and Guests to share with.
     *
     * @return array<int, array{id: int, name: string, email: string, avatar_url: string|null, role: string}>
     */
    private function shareCandidates(Company $company): array
    {
        return $company->users()
            ->wherePivot('status', 'active')
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.email', 'users.avatar_url'])
            ->map(function (User $u) {
                /** @var Membership $membership */
                $membership = $u->getRelation('membership');

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'avatar_url' => $u->avatar_url,
                    'role' => $membership->role->value,
                ];
            })
            ->values()
            ->all();
    }
}
