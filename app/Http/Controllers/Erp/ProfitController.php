<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Queries\ProfitReport;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\ProfitExport;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Profit per project and client, in full for erp.finance, and as one
 * total per project for its lead when the company allows it.
 */
class ProfitController extends Controller
{
    public function __construct(private Erp $erp, private CompanyCalendar $calendar, private ProfitReport $profit) {}

    public function index(Request $request, Company $company): Response
    {
        [$from, $to] = $this->period($request);

        return Inertia::render('erp/profit', [
            'filters' => ['from' => $from, 'to' => $to],
            'currency' => $this->erp->settings()->currency,
            'detailed' => $this->erp->finance(),
            'report' => $this->report($request, $from, $to),
        ]);
    }

    public function export(Request $request, Company $company, ProfitExport $export): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $content = $export->csv($this->report($request, $from, $to), $this->erp->settings()->currency);

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, "profit-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function report(Request $request, string $from, string $to): array
    {
        $projects = $this->erp->profitProjectIds($request->user());
        abort_if($projects === [], 403);

        return $this->profit->run($from, $to, $projects, $this->erp->finance());
    }

    /**
     * This year so far, unless asked otherwise.
     *
     * @return array{0: string, 1: string}
     */
    private function period(Request $request): array
    {
        $data = $request->validate(ErpRules::period());
        $today = $this->calendar->today();

        return [$data['from'] ?? $today->startOfYear()->toDateString(), $data['to'] ?? $today->toDateString()];
    }
}
