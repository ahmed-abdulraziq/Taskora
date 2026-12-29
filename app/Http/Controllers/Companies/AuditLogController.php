<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Queries\AuditTrail;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The audit log for Owners and Admins (H10): who changed roles, removed
 * people, handed over the company, deleted projects, shared files or
 * changed chat rooms, with filters and a CSV export.
 */
class AuditLogController extends Controller
{
    public function __construct(private CurrentCompany $current) {}

    public function index(Request $request, Company $company, AuditTrail $trail): Response
    {
        $this->authorizeView();
        $filters = $request->validate($this->filterRules());
        $page = $trail->page($filters);
        $logs = collect($page->items());
        $names = $trail->namesFor($logs);

        return Inertia::render('companies/audit', [
            'filters' => $filters,
            'entries' => [
                'data' => $logs->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'label' => $trail->label($log->action),
                    'details' => $trail->details($log, $names),
                    'person' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name, 'avatar_url' => $log->user->avatar_url] : null,
                    'ip' => $log->ip,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->values()->all(),
                'next_cursor' => $page->nextCursor()?->encode(),
            ],
            'people' => $company->users()->orderBy('name')->get(['users.id', 'users.name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'actions' => $trail->actions(),
        ]);
    }

    public function export(Request $request, Company $company, AuditTrail $trail): StreamedResponse
    {
        $this->authorizeView();
        $filters = $request->validate($this->filterRules());
        $membership = $this->current->membership();

        return response()->streamDownload(function () use ($trail, $filters, $company, $membership) {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            // Written after the request, when the company is no longer set.
            $this->current->set($company, $membership);

            try {
                // A BOM, so Excel opens Arabic text correctly.
                fwrite($out, "\xEF\xBB\xBF");

                foreach ($trail->csvRows($filters) as $row) {
                    fputcsv($out, $row, escape: '');
                }
            } finally {
                fclose($out);
                $this->current->clear();
            }
        }, 'taskora-audit-log-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeView(): void
    {
        abort_unless($this->current->can(CompanyPermission::ViewAuditLog), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function filterRules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ];
    }
}
