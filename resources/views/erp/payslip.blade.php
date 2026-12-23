@php
    /** @var array<string, mixed> $slip */
    /** @var \App\Domain\Companies\Models\Company $company */
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $money = fn ($amount) => number_format((float) $amount, 2);
    $days = fn ($value) => rtrim(rtrim(number_format((float) $value, 1), '0'), '.');
    $lines = collect($slip['lines']);
    $facts = $slip['facts'];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: plexarabic; font-size: 9.5pt; color: #1f2430; }
        h1 { font-size: 19pt; margin: 0; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .txt { text-align: {{ $start }}; }
        .num { text-align: {{ $end }}; }
        .muted { color: #6b7280; }
        .label { color: #6b7280; font-size: 8pt; }
        .strong { font-weight: bold; }
        .meta td { padding: 6pt 10pt; border: 0.6pt solid #e5e7eb; }
        .lines { margin-top: 14pt; }
        .lines th { background: #f3f4f6; color: #4b5563; font-size: 8.5pt; padding: 6pt; }
        .lines td { padding: 5pt 6pt; border-bottom: 0.4pt solid #e5e7eb; }
        .net { margin-top: 14pt; }
        .net td { padding: 9pt 10pt; background: #f3f4f6; font-weight: bold; font-size: 13pt; }
        .notice { margin-top: 12pt; color: #6b7280; font-size: 8.5pt; }
        .draft { color: #b42318; font-weight: bold; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td class="txt">
                <h1>{{ __('erp.payslip.title') }}</h1>
                <div class="muted">{{ $month }}</div>
                @if ($slip['status'] === 'draft')
                    <div class="draft">{{ __('erp.print.draft') }}</div>
                @endif
            </td>
            <td class="num">
                <div class="strong" style="font-size: 13pt;">{{ $legal['legal_name'] ?? $company->name }}</div>
                @if (! empty($legal['registration_number']))
                    <div class="muted">{{ __('erp.print.registration_number') }}: <span dir="ltr">{{ $legal['registration_number'] }}</span></div>
                @endif
            </td>
        </tr>
    </table>

    <table class="meta" style="margin-top: 12pt;">
        <tr>
            <td class="txt"><div class="label">{{ __('erp.payslip.person') }}</div>{{ $slip['person_name'] }}</td>
            @if ($slip['job_title'])
                <td class="txt"><div class="label">{{ __('erp.payslip.job_title') }}</div>{{ $slip['job_title'] }}</td>
            @endif
            <td class="txt"><div class="label">{{ __('erp.payslip.days') }}</div><span dir="ltr">{{ $facts['days'] }} / {{ $facts['basis'] }}</span></td>
            @if ($slip['paid_on'])
                <td class="txt"><div class="label">{{ __('erp.payslip.paid_on') }}</div><span dir="ltr">{{ $slip['paid_on'] }}</span></td>
            @endif
        </tr>
    </table>

    @foreach (['earning' => 'gross', 'deduction' => 'deductions'] as $side => $total)
        @if ($lines->where('side', $side)->isNotEmpty())
            <table class="lines">
                <tr>
                    <th class="txt">{{ __('erp.payslip.'.$side.'s') }}</th>
                    <th class="num">{{ __('erp.print.amount') }}</th>
                </tr>
                @foreach ($lines->where('side', $side) as $line)
                    <tr>
                        <td class="txt">
                            {{ $line['label'] ?? __('erp.lines.'.$line['kind']) }}
                            @if ($line['kind'] === 'absence')
                                <span class="muted">({{ __('erp.payslip.days_count', ['n' => $days($facts['absent_days'])]) }})</span>
                            @elseif ($line['kind'] === 'unpaid_leave')
                                <span class="muted">({{ __('erp.payslip.days_count', ['n' => $days($facts['unpaid_days'])]) }})</span>
                            @elseif ($line['kind'] === 'sick_leave')
                                @foreach ($facts['reduced_days'] as $part)
                                    <span class="muted">({{ __('erp.payslip.days_at', ['n' => $days($part['days']), 'percent' => $part['percent']]) }})</span>
                                @endforeach
                            @elseif ($line['kind'] === 'overtime')
                                <span class="muted">({{ __('erp.payslip.hours_count', ['n' => $days(array_sum((array) $slip['overtime']))]) }})</span>
                            @elseif ($line['kind'] === 'insurance' && $facts['insurance'])
                                <span class="muted">({{ __('erp.payslip.rate_of', ['rate' => $facts['insurance']['employee'], 'wage' => $money($facts['insurance_wage'])]) }})</span>
                            @endif
                        </td>
                        <td class="num">{{ $money($line['amount']) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td class="txt strong">{{ __('erp.payslip.'.$total) }}</td>
                    <td class="num strong">{{ $money($slip[$total]) }}</td>
                </tr>
            </table>
        @endif
    @endforeach

    <table class="net">
        <tr>
            <td class="txt">{{ __('erp.payslip.net') }}</td>
            <td class="num"><span dir="ltr">{{ $money($slip['net']) }} {{ $slip['currency'] }}</span></td>
        </tr>
    </table>

    @if ((float) $slip['employer'] > 0)
        <p class="notice">{{ __('erp.payslip.employer_note', ['amount' => $money($slip['employer']), 'currency' => $slip['currency']]) }}</p>
    @endif
</body>
</html>
