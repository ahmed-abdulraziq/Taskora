@php
    /** @var array<string, mixed> $it */
    /** @var \App\Domain\Companies\Models\Company $company */
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $money = fn ($amount) => number_format((float) $amount, 2);
    $lines = collect($it['lines']);
    $facts = $it['facts'];
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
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
        .sign { margin-top: 34pt; }
        .sign td { padding-top: 26pt; }
        .draft { color: #b42318; font-weight: bold; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td class="txt">
                <h1>{{ $title }}</h1>
                @if ($it['status'] === 'draft')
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
            <td class="txt"><div class="label">{{ __('erp.payslip.person') }}</div>{{ $it['person_name'] }}</td>
            <td class="txt"><div class="label">{{ __('erp.payslip.job_title') }}</div>{{ $it['job_title'] ?? '-' }}</td>
            <td class="txt"><div class="label">{{ __('erp.settlement.reason') }}</div>{{ __('erp.leaving.'.$it['reason']) }}</td>
        </tr>
        <tr>
            <td class="txt"><div class="label">{{ __('erp.settlement.service') }}</div><span dir="ltr">{{ $it['service_from'] }}</span> - <span dir="ltr">{{ $it['left_on'] }}</span></td>
            <td class="txt"><div class="label">{{ __('erp.settlement.length') }}</div>{{ __('erp.settlement.years_days', ['years' => $facts['years'], 'days' => $facts['days']]) }}</td>
            <td class="txt"><div class="label">{{ __('erp.settlement.wage') }}</div><span dir="ltr">{{ $money($it['wage']) }} {{ $it['currency'] }}</span></td>
        </tr>
    </table>

    <table class="lines">
        <tr>
            <th class="txt">{{ __('erp.payslip.earnings') }}</th>
            <th class="num">{{ __('erp.print.amount') }}</th>
        </tr>
        <tr>
            <td class="txt">
                {{ __('erp.settlement.award') }}
                @if ((float) $it['award'] > 0)
                    <span class="muted">({{ __('erp.settlement.award_of', ['months' => $number($facts['months']), 'percent' => $number($facts['percent'])]) }})</span>
                @endif
            </td>
            <td class="num">{{ $money($it['award']) }}</td>
        </tr>
        <tr>
            <td class="txt">{{ __('erp.settlement.leave') }} <span class="muted">({{ __('erp.payslip.days_count', ['n' => $number($it['leave_days'])]) }})</span></td>
            <td class="num">{{ $money($it['leave_pay']) }}</td>
        </tr>
        @foreach ($lines->where('kind', 'addition') as $line)
            <tr><td class="txt">{{ $line['label'] }}</td><td class="num">{{ $money($line['amount']) }}</td></tr>
        @endforeach
    </table>

    @if ((float) $it['advances'] > 0 || $lines->where('kind', 'deduction')->isNotEmpty())
        <table class="lines">
            <tr>
                <th class="txt">{{ __('erp.payslip.deductions') }}</th>
                <th class="num">{{ __('erp.print.amount') }}</th>
            </tr>
            @if ((float) $it['advances'] > 0)
                <tr><td class="txt">{{ __('erp.settlement.advances') }}</td><td class="num">{{ $money($it['advances']) }}</td></tr>
            @endif
            @foreach ($lines->where('kind', 'deduction') as $line)
                <tr><td class="txt">{{ $line['label'] }}</td><td class="num">{{ $money($line['amount']) }}</td></tr>
            @endforeach
        </table>
    @endif

    <table class="net">
        <tr>
            <td class="txt">{{ __('erp.settlement.total') }}</td>
            <td class="num"><span dir="ltr">{{ $money($it['total']) }} {{ $it['currency'] }}</span></td>
        </tr>
    </table>

    <p class="notice">{{ __('erp.settlement.salary_apart') }}</p>

    <table class="sign">
        <tr>
            <td class="txt" style="width: 50%;">{{ __('erp.settlement.sign_company') }}: ....................................</td>
            <td class="txt">{{ __('erp.settlement.sign_person') }}: ....................................</td>
        </tr>
    </table>
</body>
</html>
