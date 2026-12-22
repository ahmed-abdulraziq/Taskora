<?php

namespace App\Http\Controllers\Files;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\FileActivity;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Queries\FileActivityLog;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\Files\Support\FileSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * File administration for Owners and Admins: the file access log with its
 * filters and CSV export (T-409), and whether files can be shared outside
 * the company (T-408).
 */
class FileAdminController extends Controller
{
    public function __construct(private CurrentCompany $current) {}

    public function index(Request $request, Company $company, FileActivityLog $log, FileBrowser $browser): Response
    {
        $this->authorizeAdmin();
        $filters = $request->validate($this->filterRules());
        $user = $request->user();

        $page = $log->page($filters);

        return Inertia::render('files/admin', [
            'filters' => $filters,
            'activity' => [
                'data' => collect($page->items())->map(fn (FileActivity $a) => [
                    'id' => $a->id,
                    'action' => $a->action->value,
                    'person' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name, 'avatar_url' => $a->user->avatar_url] : null,
                    'email' => $a->email,
                    'subject_type' => $a->subject_type,
                    'subject_id' => $a->subject_id,
                    'subject_name' => $a->subject_name,
                    'folder_id' => $a->folder_id,
                    'data' => $a->data,
                    'ip' => $a->ip,
                    'created_at' => $a->created_at?->toIso8601String(),
                ])->all(),
                'next_cursor' => $page->nextCursor()?->encode(),
            ],
            'people' => $company->users()->orderBy('name')->get(['users.id', 'users.name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            // Root folders to filter by (company, departments, projects).
            'folders' => Folder::query()
                ->whereNull('parent_id')
                ->where('kind', '!=', FolderKind::Personal)
                ->with(['project', 'department', 'owner'])
                ->get()
                ->map(fn (Folder $f) => ['id' => $f->id, 'name' => $browser->displayName($f, $user)])
                ->sortBy('name')
                ->values()
                ->all(),
            'actions' => FileAction::values(),
            'externalSharing' => FileSettings::externalSharing($company),
        ]);
    }

    public function export(Request $request, Company $company, FileActivityLog $log): StreamedResponse
    {
        $this->authorizeAdmin();
        $filters = $request->validate($this->filterRules());
        $membership = $this->current->membership();

        return response()->streamDownload(function () use ($log, $filters, $company, $membership) {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            // Written after the request, when the company is no longer set.
            $this->current->set($company, $membership);

            try {
                // A BOM, so Excel opens Arabic text correctly.
                fwrite($out, "\xEF\xBB\xBF");

                foreach ($log->csvRows($filters) as $row) {
                    fputcsv($out, $row, escape: '');
                }
            } finally {
                fclose($out);
                $this->current->clear();
            }
        }, 'taskora-file-log-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function settings(Request $request, Company $company): RedirectResponse
    {
        $this->authorizeAdmin();
        $data = $request->validate(['external_sharing' => ['required', 'boolean']]);

        $on = (bool) $data['external_sharing'];

        if ($on !== FileSettings::externalSharing($company)) {
            FileSettings::setExternalSharing($company, $on);
            AuditLog::record($request->user(), 'files.external_sharing', null, ['on' => $on]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('files.settings_saved')]);

        return back();
    }

    private function authorizeAdmin(): void
    {
        abort_unless($this->current->can(CompanyPermission::ManageFiles), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function filterRules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'folder_id' => ['nullable', 'integer'],
            'action' => ['nullable', Rule::in(FileAction::values())],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ];
    }
}
