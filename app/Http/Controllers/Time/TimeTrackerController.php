<?php

namespace App\Http\Controllers\Time;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Queries\TimeReport;
use App\Domain\TimeTracking\Queries\WeeklyTimesheet;
use App\Domain\TimeTracking\Support\Approvers;
use App\Http\Controllers\Controller;
use App\Http\Presenters\TimeTrackerPage;
use App\Http\Requests\Time\TimeRules;
use App\Http\Resources\V1\TimeEntryResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Time Tracker page (T-204): the timer card, the weekly timesheet,
 * the week's entries and, on the Report tab, hours per project, per
 * member and per task.
 */
class TimeTrackerController extends Controller
{
    public function show(Request $request, Company $company, WeeklyTimesheet $sheet, TimeTrackerPage $page, TimeReport $report, Approvers $approvers): Response
    {
        $user = $request->user();
        $week = $request->validate(['week' => ['nullable', 'date_format:Y-m-d']])['week'] ?? null;
        $tab = $request->query('tab') === 'report' ? 'report' : 'week';
        $grid = $sheet->for($user, $week);

        return Inertia::render('time/index', [
            'tab' => $tab,
            'timesheet' => $grid,
            'entries' => fn () => TimeEntryResource::collection(
                TimeEntry::query()
                    ->with(['task:id,project_id,number,title,estimate_minutes', 'task.project:id,key,name,color'])
                    ->where('user_id', $user->id)
                    ->where('spent_on', '>=', $grid['week_start'])
                    ->where('spent_on', '<', $grid['next_week'])
                    ->orderByDesc('spent_on')
                    ->orderByDesc('id')
                    ->get()
            )->resolve(),
            'taskOptions' => fn () => $page->taskOptions($user),
            'focus' => fn () => $page->focusTask($user),
            'canSeeOthers' => $approvers->visibleUserIds($user) !== [$user->id],
            'report' => $tab === 'report' ? fn () => $this->report($request, $report, $page) : null,
        ]);
    }

    public function export(Request $request, Company $company, TimeReport $report): StreamedResponse
    {
        $filters = $request->validate(TimeRules::report());
        $user = $request->user();
        $normalized = $report->normalize($filters);
        $name = "taskora-time-{$normalized['from']}-{$normalized['to']}.csv";

        // The file is written after the request is over, when the company
        // is no longer set; set it again for the queries.
        $current = app(CurrentCompany::class);
        $membership = $current->membership();

        return response()->streamDownload(function () use ($report, $user, $filters, $current, $company, $membership) {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            $current->set($company, $membership);

            try {
                // A BOM, so Excel opens Arabic text correctly.
                fwrite($out, "\xEF\xBB\xBF");

                foreach ($report->csvRows($user, $filters) as $row) {
                    fputcsv($out, $row, escape: '');
                }
            } finally {
                $current->clear();
                fclose($out);
            }
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function report(Request $request, TimeReport $report, TimeTrackerPage $page): array
    {
        $data = $report->run($request->user(), $request->validate(TimeRules::report()));

        return [
            ...$data,
            'entries' => TimeEntryResource::collection($data['entries']->load('task.project'))->resolve(),
            'options' => $page->reportFilters($request->user()),
        ];
    }
}
