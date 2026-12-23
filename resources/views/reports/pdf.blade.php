@php
    /** @var array<string, mixed> $report */
    /** @var \App\Domain\Reports\Support\ReportExport $export */
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $summary = $report['summary'];
    $scopeLine = $report['scope']['company'] && $report['filters']['department_id'] === null
        ? __('reports.whole_company')
        : __('reports.departments_scope', ['names' => collect($report['departments'])->map(fn ($d) => $export->departmentName($d))->implode('، ')]);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: plexarabic; font-size: 9pt; color: #1f2430; }
        .company { color: #6b7280; font-size: 9pt; }
        h1 { font-size: 18pt; margin: 2pt 0 4pt; font-weight: bold; }
        .meta { color: #4b5563; font-size: 9pt; margin: 0 0 2pt; }
        .note { color: #6b7280; font-size: 8pt; margin-top: 4pt; }
        h2 { font-size: 12pt; margin: 16pt 0 6pt; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        .tiles td { border: 0.6pt solid #e5e7eb; padding: 7pt 8pt; width: 20%; vertical-align: top; }
        .tile-label { color: #6b7280; font-size: 8pt; }
        .tile-value { font-size: 15pt; font-weight: bold; }
        .grid th { background: #f3f4f6; color: #4b5563; font-size: 8pt; font-weight: bold; padding: 5pt 6pt; border-bottom: 0.6pt solid #d1d5db; }
        .grid td { padding: 5pt 6pt; border-bottom: 0.4pt solid #e5e7eb; }
        .muted { color: #6b7280; }
        .late { color: #b42318; font-weight: bold; }
        .num { text-align: {{ $end }}; }
        .txt { text-align: {{ $start }}; }
        .empty { color: #6b7280; padding: 8pt 0; }
        .client td { font-weight: bold; background: #fafafa; }
        .sub td.txt { padding-{{ $start }}: 16pt; color: #4b5563; }
    </style>
</head>
<body>
    <div class="company">{{ $company->name }}</div>
    <h1>{{ __('reports.title') }}</h1>
    <p class="meta">{{ $period }} · {{ $scopeLine }}</p>
    <p class="meta">{{ $generated }}</p>
    @unless ($report['scope']['company'])
        <p class="note">{{ __('reports.manager_note') }}</p>
    @endunless

    <table class="tiles" style="margin-top: 10pt;">
        <tr>
            <td><div class="tile-label">{{ __('reports.summary.hours') }}</div><div class="tile-value">{{ $export->hours($summary['seconds']) }}</div></td>
            <td><div class="tile-label">{{ __('reports.summary.billable') }}</div><div class="tile-value">{{ $export->hours($summary['billable_seconds']) }}</div></td>
            <td><div class="tile-label">{{ __('reports.summary.utilization') }}</div><div class="tile-value"><span dir="ltr">{{ $export->percent($summary['utilization']) }}</span></div></td>
            <td><div class="tile-label">{{ __('reports.summary.completed') }}</div><div class="tile-value">{{ $summary['completed'] }}</div></td>
            <td><div class="tile-label">{{ __('reports.summary.overdue') }}</div><div class="tile-value">{{ $summary['overdue'] }}</div></td>
        </tr>
    </table>

    <h2>{{ __('reports.sections.projects') }}</h2>
    @if ($report['projects'] === [])
        <p class="empty">{{ __('reports.none') }}</p>
    @else
        <table class="grid" repeat_header="1">
            <thead>
                <tr>
                    <th class="txt">{{ __('reports.columns.project') }}</th>
                    <th class="txt">{{ __('reports.columns.status') }}</th>
                    <th class="num">{{ __('reports.columns.progress') }}</th>
                    <th class="num">{{ __('reports.columns.open') }}</th>
                    <th class="num">{{ __('reports.columns.overdue') }}</th>
                    <th class="num">{{ __('reports.columns.completed') }}</th>
                    <th class="num">{{ __('reports.columns.hours') }}</th>
                    <th class="num">{{ __('reports.columns.billable') }}</th>
                    <th class="num">{{ __('reports.columns.due') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['projects'] as $row)
                    <tr>
                        <td class="txt"><span class="muted">{{ $row['project']['key'] }}</span> {{ $row['project']['name'] }}</td>
                        <td class="txt">{{ $export->status($row['status']) }}</td>
                        <td class="num"><span dir="ltr">{{ $export->percent($row['progress']) }}</span></td>
                        <td class="num">{{ $row['open'] }}</td>
                        <td class="num {{ $row['overdue'] > 0 ? 'late' : '' }}">{{ $row['overdue'] }}</td>
                        <td class="num">{{ $row['completed'] }}</td>
                        <td class="num">{{ $export->hours($row['seconds']) }}</td>
                        <td class="num">{{ $export->hours($row['billable_seconds']) }}</td>
                        <td class="num">{{ $row['due_on'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('reports.sections.members') }}</h2>
    @if ($report['members'] === [])
        <p class="empty">{{ __('reports.none') }}</p>
    @else
        <table class="grid" repeat_header="1">
            <thead>
                <tr>
                    <th class="txt">{{ __('reports.columns.member') }}</th>
                    <th class="txt">{{ __('reports.columns.department') }}</th>
                    <th class="num">{{ __('reports.columns.hours') }}</th>
                    <th class="num">{{ __('reports.columns.capacity') }}</th>
                    <th class="num">{{ __('reports.columns.utilization') }}</th>
                    <th class="num">{{ __('reports.columns.completed') }}</th>
                    <th class="num">{{ __('reports.columns.open') }}</th>
                    <th class="num">{{ __('reports.columns.overdue') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['members'] as $row)
                    <tr>
                        <td class="txt">{{ $row['user']['name'] }}@if ($row['job_title'])<br><span class="muted">{{ $row['job_title'] }}</span>@endif</td>
                        <td class="txt">{{ $row['department']['name'] ?? '—' }}</td>
                        <td class="num">{{ $export->hours($row['seconds']) }}</td>
                        <td class="num">{{ $export->hours($row['capacity_seconds']) }}</td>
                        <td class="num"><span dir="ltr">{{ $export->percent($row['utilization']) }}</span></td>
                        <td class="num">{{ $row['completed'] }}</td>
                        <td class="num">{{ $row['open'] }}</td>
                        <td class="num {{ $row['overdue'] > 0 ? 'late' : '' }}">{{ $row['overdue'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('reports.sections.departments') }}</h2>
    @if ($report['departments'] === [])
        <p class="empty">{{ __('reports.none') }}</p>
    @else
        <table class="grid" repeat_header="1">
            <thead>
                <tr>
                    <th class="txt">{{ __('reports.columns.department') }}</th>
                    <th class="num">{{ __('reports.columns.people') }}</th>
                    <th class="num">{{ __('reports.columns.hours') }}</th>
                    <th class="num">{{ __('reports.columns.capacity') }}</th>
                    <th class="num">{{ __('reports.columns.utilization') }}</th>
                    <th class="num">{{ __('reports.columns.completed') }}</th>
                    <th class="num">{{ __('reports.columns.open') }}</th>
                    <th class="num">{{ __('reports.columns.overdue') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['departments'] as $row)
                    <tr>
                        <td class="txt">{{ $export->departmentName($row) }}</td>
                        <td class="num">{{ $row['members'] }}</td>
                        <td class="num">{{ $export->hours($row['seconds']) }}</td>
                        <td class="num">{{ $export->hours($row['capacity_seconds']) }}</td>
                        <td class="num"><span dir="ltr">{{ $export->percent($row['utilization']) }}</span></td>
                        <td class="num">{{ $row['completed'] }}</td>
                        <td class="num">{{ $row['open'] }}</td>
                        <td class="num {{ $row['overdue'] > 0 ? 'late' : '' }}">{{ $row['overdue'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('reports.sections.clients') }}</h2>
    @if ($report['clients'] === [])
        <p class="empty">{{ __('reports.none') }}</p>
    @else
        <table class="grid" repeat_header="1">
            <thead>
                <tr>
                    <th class="txt">{{ __('reports.columns.client') }}</th>
                    <th class="num">{{ __('reports.columns.hours') }}</th>
                    <th class="num">{{ __('reports.columns.billable') }}</th>
                    <th class="num">{{ __('reports.columns.non_billable') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['clients'] as $row)
                    <tr class="client">
                        <td class="txt">{{ $export->clientName($row) }}</td>
                        <td class="num">{{ $export->hours($row['seconds']) }}</td>
                        <td class="num">{{ $export->hours($row['billable_seconds']) }}</td>
                        <td class="num">{{ $export->hours($row['non_billable_seconds']) }}</td>
                    </tr>
                    @foreach ($row['projects'] as $project)
                        <tr class="sub">
                            <td class="txt">{{ $project['name'] }} <span class="muted">({{ $project['key'] }})</span></td>
                            <td class="num">{{ $export->hours($project['seconds']) }}</td>
                            <td class="num">{{ $export->hours($project['billable_seconds']) }}</td>
                            <td class="num">{{ $export->hours($project['seconds'] - $project['billable_seconds']) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
