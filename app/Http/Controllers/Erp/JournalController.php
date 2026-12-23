<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Queries\Journal;
use App\Domain\Erp\Support\Accounts;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\JournalExport;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The period's double entries for the company's accountant. Salaries and
 * advances are in them only for someone who sees salaries.
 */
class JournalController extends Controller
{
    /** The page shows the latest ones; the file has them all. */
    private const SHOWN = 100;

    public function __construct(private Erp $erp, private CompanyCalendar $calendar, private Journal $journal) {}

    public function index(Request $request, Company $company): Response
    {
        Gate::authorize('erpFinance', $company);
        [$from, $to] = $this->period($request);
        $settings = $this->erp->settings($company);
        $people = $this->erp->can(CompanyPermission::ErpPayroll);
        $entries = $this->journal->entries($from, $to, $people);

        return Inertia::render('erp/journal', [
            'filters' => ['from' => $from, 'to' => $to],
            'currency' => $settings->currency,
            'withSalaries' => $people,
            'closed' => $settings->locked_until !== null && $settings->locked_until->toDateString() >= $to,
            'totals' => $this->journal->totals($entries),
            'count' => count($entries),
            'entries' => array_map(
                fn (array $entry) => [...$entry, 'kind_name' => __('erp.journal_kinds.'.$entry['kind'])],
                array_slice(array_reverse($entries), 0, self::SHOWN),
            ),
            'accounts' => array_map(fn (string $account) => [
                'key' => $account,
                'name' => Accounts::name($account),
                'code' => Accounts::codes($settings)[$account],
            ], array_keys(Accounts::DEFAULTS)),
        ]);
    }

    public function export(Request $request, Company $company, JournalExport $export): StreamedResponse
    {
        Gate::authorize('erpFinance', $company);
        [$from, $to] = $this->period($request);
        $content = $export->csv($this->journal->entries($from, $to, $this->erp->can(CompanyPermission::ErpPayroll)), $this->erp->settings($company));

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, "journal-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * This month so far, unless asked otherwise.
     *
     * @return array{0: string, 1: string}
     */
    private function period(Request $request): array
    {
        $data = $request->validate(ErpRules::period());
        $today = $this->calendar->today();

        return [$data['from'] ?? $today->startOfMonth()->toDateString(), $data['to'] ?? $today->toDateString()];
    }
}
