<?php

namespace App\Http\Controllers\Reports;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Reports\Jobs\ExportReport;
use App\Domain\Reports\Queries\CompanyReport;
use App\Domain\Reports\Support\ReportExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Reports page (T-507, T-511): projects, people and departments for a
 * period, with a CSV of one table or a PDF of the whole report. Exports
 * with many rows are built in the background and emailed as a link.
 */
class ReportController extends Controller
{
    public function index(Request $request, Company $company, CompanyReport $reports): Response
    {
        Gate::authorize('viewReports', $company);
        $input = $request->validate($this->rules());

        return Inertia::render('reports/index', [
            'tab' => $input['tab'] ?? 'projects',
            'report' => fn () => $reports->run($request->user(), $input),
        ]);
    }

    public function export(Request $request, Company $company, CompanyReport $reports, ReportExport $export): RedirectResponse|StreamedResponse
    {
        Gate::authorize('viewReports', $company);
        $input = $request->validate([
            ...$this->rules(),
            'format' => ['required', Rule::in(ReportExport::FORMATS)],
        ]);
        $tab = $input['tab'] ?? 'projects';
        $format = $input['format'];
        $user = $request->user();
        $report = $reports->run($user, $input);

        if (CompanyReport::rowCount($report) > (int) config('taskora.reports.queue_after_rows')) {
            ExportReport::dispatch($company->id, $user->id, $report['filters'], $tab, $format, app()->getLocale());
            Inertia::flash('toast', ['type' => 'success', 'message' => __('reports.queued')]);

            return to_route('reports.index', ['company' => $company->slug, ...array_filter([...$report['filters'], 'tab' => $tab])]);
        }

        $content = $export->build($report, $tab, $format, $company, $user);

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $export->fileName($company, $report, $tab, $format), ['Content-Type' => $export->contentType($format)]);
    }

    /**
     * A background export, from the signed link in the email, for the
     * person who asked for it.
     */
    public function download(Request $request, Company $company, string $report, FileStorage $storage): StreamedResponse
    {
        Gate::authorize('viewReports', $company);
        if (preg_match('/^[0-9a-f-]{36}\.(pdf|csv)$/', $report, $match) !== 1) {
            abort(404);
        }

        $path = ExportReport::path($company->id, $request->user()->id, $report);
        $disk = $storage->disk();
        abort_unless($disk->exists($path), 404);

        $name = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $request->query('name', '')) ?: 'taskora-report.'.$match[1];

        if (! str_ends_with($name, '.'.$match[1])) {
            $name .= '.'.$match[1];
        }

        return response()->streamDownload(function () use ($disk, $path) {
            $stream = $disk->readStream($path);

            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $name, ['Content-Type' => app(ReportExport::class)->contentType($match[1])]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'department_id' => ['nullable', 'integer'],
            'tab' => ['nullable', Rule::in(CompanyReport::TABS)],
        ];
    }
}
