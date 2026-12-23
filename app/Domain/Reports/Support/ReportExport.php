<?php

namespace App\Domain\Reports\Support;

use App\Domain\Companies\Models\Company;
use App\Models\User;
use App\Support\Pdf\PdfRenderer;
use Carbon\CarbonImmutable;

/**
 * The Reports page as a file (T-507): one table as CSV, or the whole
 * report as a PDF, in the language of the person who asked for it.
 */
class ReportExport
{
    public const FORMATS = ['csv', 'pdf'];

    public function __construct(private PdfRenderer $renderer) {}

    /**
     * @param  array<string, mixed>  $report
     */
    public function build(array $report, string $tab, string $format, Company $company, User $viewer): string
    {
        return $format === 'pdf' ? $this->pdf($report, $company, $viewer) : $this->csv($report, $tab);
    }

    /**
     * One table as CSV, with a BOM so Excel opens Arabic text correctly.
     *
     * @param  array<string, mixed>  $report
     */
    public function csv(array $report, string $tab): string
    {
        $out = fopen('php://temp', 'r+');

        if ($out === false) {
            return '';
        }

        fwrite($out, "\xEF\xBB\xBF");

        foreach ($this->csvRows($report, $tab) as $row) {
            fputcsv($out, $row, escape: '');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<list<string|int|float|null>>
     */
    public function csvRows(array $report, string $tab): array
    {
        $c = fn (string $key): string => (string) __('reports.columns.'.$key);

        /** @var list<array<string, mixed>> $rows */
        $rows = $report[$tab] ?? [];

        return match ($tab) {
            'members' => [
                [$c('member'), $c('job_title'), $c('department'), $c('hours'), $c('billable'), $c('capacity'), $c('utilization'), $c('completed'), $c('open'), $c('overdue')],
                ...array_map(fn (array $r) => [
                    $r['user']['name'], $r['job_title'], $r['department']['name'] ?? null,
                    $this->hours($r['seconds']), $this->hours($r['billable_seconds']), $this->hours($r['capacity_seconds']),
                    $r['utilization'], $r['completed'], $r['open'], $r['overdue'],
                ], $rows),
            ],
            'departments' => [
                [$c('department'), $c('people'), $c('hours'), $c('billable'), $c('capacity'), $c('utilization'), $c('completed'), $c('open'), $c('overdue')],
                ...array_map(fn (array $r) => [
                    $this->departmentName($r), $r['members'],
                    $this->hours($r['seconds']), $this->hours($r['billable_seconds']), $this->hours($r['capacity_seconds']),
                    $r['utilization'], $r['completed'], $r['open'], $r['overdue'],
                ], $rows),
            ],
            'clients' => $this->clientRows($rows, $c),
            default => [
                [$c('key'), $c('project'), $c('status'), $c('progress'), $c('tasks'), $c('open'), $c('overdue'), $c('completed'), $c('hours'), $c('billable'), $c('due')],
                ...array_map(fn (array $r) => [
                    $r['project']['key'], $r['project']['name'], $this->status($r['status']), $r['progress'],
                    $r['total'], $r['open'], $r['overdue'], $r['completed'],
                    $this->hours($r['seconds']), $this->hours($r['billable_seconds']), $r['due_on'],
                ], $rows),
            ],
        };
    }

    /**
     * One line per project, under its client, ready to invoice.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(string): string  $c
     * @return list<list<string|int|float|null>>
     */
    private function clientRows(array $rows, callable $c): array
    {
        $lines = [[$c('client'), $c('key'), $c('project'), $c('hours'), $c('billable'), $c('non_billable')]];

        foreach ($rows as $row) {
            /** @var list<array{key: string, name: string, seconds: int, billable_seconds: int}> $projects */
            $projects = $row['projects'];

            foreach ($projects as $p) {
                $lines[] = [
                    $this->clientName($row), $p['key'], $p['name'],
                    $this->hours($p['seconds']), $this->hours($p['billable_seconds']), $this->hours($p['seconds'] - $p['billable_seconds']),
                ];
            }
        }

        return $lines;
    }

    /**
     * The whole report as a PDF: the totals, then projects, people,
     * departments and clients.
     *
     * @param  array<string, mixed>  $report
     */
    public function pdf(array $report, Company $company, User $viewer): string
    {
        $rtl = app()->getLocale() === 'ar';
        $title = __('reports.title').' · '.$company->name;

        $html = view('reports.pdf', [
            'report' => $report,
            'company' => $company,
            'rtl' => $rtl,
            'title' => $title,
            'period' => __('reports.period', [
                'from' => $this->date($report['filters']['from']),
                'to' => $this->date($report['filters']['to']),
            ]),
            'generated' => __('reports.generated', [
                'date' => $this->date(CarbonImmutable::now($company->timezone)->toDateString()),
                'name' => $viewer->name,
            ]),
            'export' => $this,
        ])->render();

        return $this->renderer->render($html, $title, $rtl);
    }

    /**
     * @param  array{filters: array{from: string, to: string}}  $report
     */
    public function fileName(Company $company, array $report, string $tab, string $format): string
    {
        $part = $format === 'pdf' ? 'report' : $tab;

        return "taskora-{$company->slug}-{$part}-{$report['filters']['from']}-{$report['filters']['to']}.{$format}";
    }

    public function contentType(string $format): string
    {
        return $format === 'pdf' ? 'application/pdf' : 'text/csv; charset=UTF-8';
    }

    public function hours(int $seconds): float
    {
        return round($seconds / 3600, 1);
    }

    public function status(string $status): string
    {
        return (string) __('reports.statuses.'.$status);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function departmentName(array $row): string
    {
        return $row['department']['name'] ?? (string) __('reports.no_department');
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function clientName(array $row): string
    {
        return $row['client']['name'] ?? (string) __('reports.no_client');
    }

    /**
     * A percentage; the PDF keeps it left-to-right (12%) in Arabic.
     */
    public function percent(?int $value): string
    {
        return $value === null ? '—' : $value.'%';
    }

    /**
     * A day written out in the current language, such as 22 December 2026.
     */
    public function date(string $day): string
    {
        return CarbonImmutable::parse($day)->settings(['locale' => app()->getLocale()])->translatedFormat('j F Y');
    }
}
