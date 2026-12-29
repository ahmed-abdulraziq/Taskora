<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Actions\CreateFolder;
use App\Domain\Files\Actions\ManageAccessRequest;
use App\Domain\Files\Actions\PurgeItem;
use App\Domain\Files\Actions\RestoreVersion;
use App\Domain\Files\Actions\SetRestricted;
use App\Domain\Files\Actions\ShareItem;
use App\Domain\Files\Actions\TrashItem;
use App\Domain\Files\Actions\UpdateItem;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileActivity;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Queries\AccessReviewers;
use App\Domain\Files\Queries\FileActivityLog;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\Files\Queries\TaskAttachments;
use App\Domain\Files\Support\FileLog;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Files\Support\FolderRoots;
use App\Domain\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use App\Http\Requests\Files\FileRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The file library over the API (T-406 to T-409, T-115), for the mobile
 * app. Same actions and the same access rules as the web app.
 */
class FileController extends Controller
{
    public function __construct(private CurrentCompany $current, private FileBrowser $browser) {}

    /**
     * The folder tree's roots, and what was shared with the user.
     */
    public function tree(Request $request): JsonResponse
    {
        $membership = $this->current->membership();
        abort_unless($membership !== null, 404);

        return response()->json(['data' => $this->browser->tree($this->current->get(), $request->user(), $membership)]);
    }

    /**
     * One folder: itself, the path to it, and its contents (type filter).
     */
    public function folder(Request $request, Folder $folder): JsonResponse
    {
        Gate::authorize('view', $folder);
        $type = $request->validate(['type' => FileRules::browse()['type']])['type'] ?? null;
        $user = $request->user();

        return response()->json(['data' => [
            ...$this->browser->details($folder, $user),
            'breadcrumbs' => $this->browser->breadcrumbs($folder, $user),
            ...$this->browser->contents($folder, $user, $type),
        ]]);
    }

    public function storeFolder(Request $request, CreateFolder $create): JsonResponse
    {
        $data = $request->validate(['parent_id' => ['required', 'integer'], 'name' => ['required', 'string', 'max:200']]);
        $parent = Folder::query()->findOrFail((int) $data['parent_id']);
        Gate::authorize('update', $parent);

        $folder = $create->handle($parent, $request->user(), $data['name']);

        return response()->json(['data' => $this->browser->folder($folder, $request->user())], 201);
    }

    public function updateFolder(Request $request, Folder $folder, UpdateItem $update): JsonResponse
    {
        $this->applyUpdate($request, $folder, $update, 'parent_id');

        return response()->json(['data' => $this->browser->folder($folder->refresh(), $request->user())]);
    }

    public function destroyFolder(Request $request, Folder $folder, TrashItem $trash): Response
    {
        Gate::authorize('manage', $folder);
        $trash->trash($folder, $request->user());

        return response()->noContent();
    }

    /**
     * Search files by name anywhere the user can reach (q, type).
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:100'], 'type' => FileRules::browse()['type']]);

        return response()->json(['data' => $this->browser->search($request->user(), $data['q'], $data['type'] ?? null)]);
    }

    /**
     * Upload one file (multipart: folder_id or task_id, file). The same
     * name in the same folder adds a version.
     */
    public function store(Request $request, UploadFile $upload, FolderRoots $roots): JsonResponse
    {
        $data = $request->validate([
            'folder_id' => ['required_without:task_id', 'nullable', 'integer'],
            'task_id' => ['nullable', 'integer'],
            ...FileRules::upload(many: false),
        ]);

        $task = ! empty($data['task_id']) ? Task::query()->findOrFail((int) $data['task_id']) : null;

        if ($task) {
            Gate::authorize('update', $task);
        }

        $folder = $task ? $roots->task($task) : Folder::query()->findOrFail((int) $data['folder_id']);
        Gate::authorize('update', $folder);

        /** @var UploadedFile $uploaded */
        $uploaded = $request->file('file');
        $file = $upload->handle($folder, $request->user(), $uploaded, $task?->id);

        return response()->json(['data' => $this->browser->file($file, $request->user())], 201);
    }

    /**
     * A file with its versions, and who has access and its activity for
     * those who manage it.
     */
    public function show(Request $request, File $file, FileLog $log): JsonResponse
    {
        Gate::authorize('view', $file);
        $log->record($request->user(), FileAction::Viewed, $file);

        return response()->json(['data' => $this->browser->details($file, $request->user())]);
    }

    public function update(Request $request, File $file, UpdateItem $update): JsonResponse
    {
        $this->applyUpdate($request, $file, $update, 'folder_id');

        return response()->json(['data' => $this->browser->file($file->refresh(), $request->user())]);
    }

    public function destroy(Request $request, File $file, TrashItem $trash): Response
    {
        Gate::authorize('manage', $file);
        $trash->trash($file, $request->user());

        return response()->noContent();
    }

    /**
     * A link to the file's bytes that works for a few minutes.
     */
    public function download(Request $request, File $file, FileStorage $storage, FileLog $log): JsonResponse
    {
        $inline = $request->boolean('inline') && $file->previewable();
        Gate::authorize($inline ? 'view' : 'download', $file);

        $version = $request->filled('version')
            ? FileVersion::query()->where('file_id', $file->id)->findOrFail($request->integer('version'))
            : $file->currentVersion;
        abort_unless($version !== null, 404);

        $log->record($request->user(), $inline ? FileAction::Viewed : FileAction::Downloaded, $file, ['version' => $version->number]);

        return response()->json(['data' => [
            'url' => $storage->temporaryUrl($version, $file->name, $inline),
            'expires_in' => (int) config('taskora.files.link_minutes') * 60,
        ]]);
    }

    public function restoreVersion(Request $request, File $file, FileVersion $version, RestoreVersion $restore): JsonResponse
    {
        Gate::authorize('update', $file);
        abort_unless($version->file_id === $file->id, 404);
        $restore->handle($file, $version, $request->user());

        return response()->json(['data' => $this->browser->file($file->refresh(), $request->user())]);
    }

    public function trash(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->browser->trash($request->user())]);
    }

    public function restore(Request $request, string $type, int $id, TrashItem $trash): Response
    {
        $item = FileRules::find($type, $id, withTrashed: true);
        Gate::authorize('manage', $item);
        $trash->restore($item, $request->user());

        return response()->noContent();
    }

    public function purge(Request $request, string $type, int $id, PurgeItem $purge): Response
    {
        $item = FileRules::find($type, $id, withTrashed: true);
        Gate::authorize('manage', $item);
        abort_unless($item->trashed(), 422);
        $purge->handle($item, $request->user());

        return response()->noContent();
    }

    /**
     * Share with a member, a Guest or an outside email. For an outside
     * email the answer holds the link once; only its hash is kept.
     */
    public function share(Request $request, string $type, int $id, ShareItem $share): JsonResponse
    {
        $item = FileRules::find($type, $id);
        Gate::authorize('manage', $item);

        /** @var array{user_id?: int|null, email?: string|null, level: string, expires_at?: string|null, allow_download?: bool|null, notify?: bool|null} $data */
        $data = $request->validate(FileRules::share());
        $result = $share->handle($item, $request->user(), $data);
        $grant = $result['grant'];

        return response()->json(['data' => [
            'id' => $grant->id,
            'user_id' => $grant->user_id,
            'email' => $grant->email,
            'level' => $grant->level->value,
            'allow_download' => $grant->allow_download,
            'expires_at' => $grant->expires_at?->toIso8601String(),
            'link' => $result['link'],
        ]], 201);
    }

    public function revoke(Request $request, AccessGrant $grant, ShareItem $share): Response
    {
        $item = $grant->subject;
        abort_unless($item instanceof Folder || $item instanceof File, 404);
        Gate::authorize('manage', $item);
        $share->revoke($grant, $request->user());

        return response()->noContent();
    }

    public function restrict(Request $request, string $type, int $id, SetRestricted $restrict): Response
    {
        $item = FileRules::find($type, $id);
        Gate::authorize('manage', $item);
        $restrict->handle($item, $request->user(), (bool) $request->validate(['restricted' => ['required', 'boolean']])['restricted']);

        return response()->noContent();
    }

    public function reclaim(Request $request, string $type, int $id, SetRestricted $restrict): Response
    {
        abort_unless($this->current->membership()?->role === CompanyRole::Owner, 403);
        $restrict->reclaim(FileRules::find($type, $id), $request->user());

        return response()->noContent();
    }

    /**
     * Access requests waiting for this user's decision.
     */
    public function requests(Request $request, AccessReviewers $reviewers): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => $reviewers->pendingFor($user)->map(fn (AccessRequest $r) => [
            'id' => $r->id,
            'level' => $r->level->value,
            'message' => $r->message,
            'created_at' => $r->created_at?->toIso8601String(),
            'person' => $r->user->only(['id', 'name', 'avatar_url']),
            'item' => $r->subject instanceof Folder ? $this->browser->folder($r->subject, $user) : ($r->subject instanceof File ? $this->browser->file($r->subject, $user) : null),
        ])->values()]);
    }

    public function requestAccess(Request $request, string $type, int $id, ManageAccessRequest $requests): JsonResponse
    {
        $item = FileRules::find($type, $id);
        $data = $request->validate(FileRules::request());
        $access = $requests->request($item, $request->user(), AccessLevel::from($data['level']), $data['message'] ?? null);

        return response()->json(['data' => ['id' => $access->id, 'status' => $access->status->value]], 201);
    }

    public function approve(Request $request, AccessRequest $accessRequest, ManageAccessRequest $requests): Response
    {
        $this->authorizeReview($accessRequest);
        $level = $request->validate(['level' => ['nullable', Rule::enum(AccessLevel::class)]])['level'] ?? null;
        $requests->approve($accessRequest, $request->user(), $level ? AccessLevel::from($level) : null);

        return response()->noContent();
    }

    public function reject(Request $request, AccessRequest $accessRequest, ManageAccessRequest $requests): Response
    {
        $this->authorizeReview($accessRequest);
        $requests->reject($accessRequest, $request->user());

        return response()->noContent();
    }

    /**
     * The company's file access log, for Owners and Admins.
     */
    public function activity(Request $request, FileActivityLog $log): JsonResponse
    {
        abort_unless($this->current->can(CompanyPermission::ManageFiles), 403);

        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'folder_id' => ['nullable', 'integer'],
            'action' => ['nullable', Rule::in(FileAction::values())],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $page = $log->page($filters);

        return response()->json([
            'data' => collect($page->items())->map(fn (FileActivity $a) => [
                'id' => $a->id,
                'action' => $a->action->value,
                'user' => $a->user?->only(['id', 'name']),
                'email' => $a->email,
                'subject_type' => $a->subject_type,
                'subject_id' => $a->subject_id,
                'subject_name' => $a->subject_name,
                'data' => $a->data,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function attachments(Request $request, Task $task, TaskAttachments $attachments): JsonResponse
    {
        Gate::authorize('view', $task);

        return response()->json(['data' => $attachments->for($task, $request->user())]);
    }

    private function applyUpdate(Request $request, Folder|File $item, UpdateItem $update, string $targetField): void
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
    }

    private function authorizeReview(AccessRequest $accessRequest): void
    {
        $item = $accessRequest->subject;
        abort_unless($item instanceof Folder || $item instanceof File, 404);
        Gate::authorize('manage', $item);
    }
}
