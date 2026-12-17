<?php

namespace App\Http\Controllers\Files;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Actions\ManageAccessRequest;
use App\Domain\Files\Actions\SetRestricted;
use App\Domain\Files\Actions\ShareItem;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Files\FileRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Sharing, locking and access requests for folders and files (T-407,
 * T-408), from the web app.
 */
class FileAccessController extends Controller
{
    public function share(Request $request, Company $company, string $type, int $id, ShareItem $share): RedirectResponse
    {
        $item = FileRules::find($type, $id);
        Gate::authorize('manage', $item);

        /** @var array{user_id?: int|null, email?: string|null, level: string, expires_at?: string|null, allow_download?: bool|null, notify?: bool|null} $data */
        $data = $request->validate(FileRules::share());
        $result = $share->handle($item, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.shared')]);

        if ($result['link']) {
            // Shown once, so it can be copied; only its hash is stored.
            Inertia::flash('shareLink', $result['link']);
        }

        return back();
    }

    public function revoke(Request $request, Company $company, AccessGrant $grant, ShareItem $share): RedirectResponse
    {
        $item = $grant->subject;
        abort_unless($item instanceof Folder || $item instanceof File, 404);
        Gate::authorize('manage', $item);

        $share->revoke($grant, $request->user());

        return back();
    }

    public function restrict(Request $request, Company $company, string $type, int $id, SetRestricted $restrict): RedirectResponse
    {
        $item = FileRules::find($type, $id);
        Gate::authorize('manage', $item);

        $restrict->handle($item, $request->user(), $request->boolean('restricted'));

        return back();
    }

    /**
     * The Owner takes back access to a locked folder or file. Audit-logged.
     */
    public function reclaim(Request $request, Company $company, string $type, int $id, SetRestricted $restrict, CurrentCompany $current): RedirectResponse
    {
        abort_unless($current->membership()?->role === CompanyRole::Owner, 403);
        $item = FileRules::find($type, $id);

        $restrict->reclaim($item, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.reclaimed')]);

        return back();
    }

    public function requestAccess(Request $request, Company $company, string $type, int $id, ManageAccessRequest $requests): RedirectResponse
    {
        $item = FileRules::find($type, $id);
        $data = $request->validate(FileRules::request());

        $requests->request($item, $request->user(), AccessLevel::from($data['level']), $data['message'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.request_sent')]);

        return back();
    }

    public function approve(Request $request, Company $company, AccessRequest $accessRequest, ManageAccessRequest $requests): RedirectResponse
    {
        $this->authorizeReview($accessRequest);
        $level = $request->validate(['level' => ['nullable', Rule::enum(AccessLevel::class)]])['level'] ?? null;

        $requests->approve($accessRequest, $request->user(), $level ? AccessLevel::from($level) : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.request_approved')]);

        return back();
    }

    public function reject(Request $request, Company $company, AccessRequest $accessRequest, ManageAccessRequest $requests): RedirectResponse
    {
        $this->authorizeReview($accessRequest);

        $requests->reject($accessRequest, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.request_rejected')]);

        return back();
    }

    private function authorizeReview(AccessRequest $accessRequest): void
    {
        $item = $accessRequest->subject;
        abort_unless($item instanceof Folder || $item instanceof File, 404);
        Gate::authorize('manage', $item);
    }
}
