<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Companies\Models\Company;
use App\Domain\Platform\Models\PlatformAuditLog;
use App\Domain\Platform\Queries\PlatformMetrics;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform admin panel's front page and its log (T-605).
 */
class PlatformController extends Controller
{
    public function overview(PlatformMetrics $metrics): Response
    {
        return Inertia::render('platform/overview', [
            'metrics' => $metrics->summary(),
            'recent' => self::rows(PlatformAuditLog::query()->with('admin:id,name,email')->latest('id')->limit(8)->get()->toBase()),
        ]);
    }

    public function log(): Response
    {
        $page = PlatformAuditLog::query()->with('admin:id,name,email')->latest('id')->paginate(30);

        return Inertia::render('platform/log', [
            'entries' => self::rows(collect($page->items())),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * Log entries as the pages show them, each with the name of what it's
     * about.
     *
     * @param  Collection<int, PlatformAuditLog>  $entries
     * @return array<int, array<string, mixed>>
     */
    public static function rows(Collection $entries): array
    {
        $ids = fn (string $type) => $entries->where('subject_type', $type)->pluck('subject_id')->filter()->unique()->all();
        $companies = Company::withTrashed()->whereIn('id', $ids('company'))->pluck('name', 'id');
        $users = User::query()->whereIn('id', $ids('user'))->get(['id', 'name', 'email'])->keyBy('id');

        return $entries->map(fn (PlatformAuditLog $entry) => [
            'id' => $entry->id,
            'action' => $entry->action,
            'admin' => $entry->admin?->only(['name', 'email']),
            'subject_type' => $entry->subject_type,
            'subject_id' => $entry->subject_id,
            'subject' => match ($entry->subject_type) {
                'company' => $companies->get((int) $entry->subject_id),
                'user' => ($person = $users->get((int) $entry->subject_id)) ? $person->name.' <'.$person->email.'>' : null,
                // On the marketplace: as it was called then.
                default => is_string($entry->data['name'] ?? null) ? $entry->data['name'] : null,
            },
            'data' => $entry->data,
            'ip' => $entry->ip,
            'created_at' => $entry->created_at->toIso8601String(),
        ])->values()->all();
    }
}
