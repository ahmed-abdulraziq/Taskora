@php
    /** @var array<string, mixed> $account */
    /** @var \App\Domain\Clients\Models\Client $client */
    /** @var \App\Domain\Companies\Models\Company $company */
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $money = fn ($amount) => $amount === null ? '' : number_format((float) $amount, 2);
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
    </style>
</head>
<body>
    <table>
        <tr>
            <td class="txt"><h1>{{ __('erp.account.title') }}</h1></td>
            <td class="num">
                <div class="strong" style="font-size: 13pt;">{{ $legal['legal_name'] ?? $company->name }}</div>
                @foreach (['tax_number', 'registration_number'] as $field)
                    @if (! empty($legal[$field]))
                        <div class="muted">{{ __('erp.print.'.$field) }}: <span dir="ltr">{{ $legal[$field] }}</span></div>
                    @endif
                @endforeach
            </td>
        </tr>
    </table>

    <table class="meta" style="margin-top: 12pt;">
        <tr>
            <td class="txt" style="width: 50%;"><div class="label">{{ __('erp.account.client') }}</div>{{ $client->legal['legal_name'] ?? $client->name }}</td>
            <td class="txt"><div class="label">{{ __('erp.account.period') }}</div><span dir="ltr">{{ $from }}</span> {{ __('erp.account.to') }} <span dir="ltr">{{ $to }}</span></td>
        </tr>
    </table>

    <table class="lines">
        <tr>
            <th class="txt">{{ __('erp.account.day') }}</th>
            <th class="txt">{{ __('erp.account.about') }}</th>
            <th class="num">{{ __('erp.account.billed') }}</th>
            <th class="num">{{ __('erp.account.paid') }}</th>
            <th class="num">{{ __('erp.account.balance') }}</th>
        </tr>
        <tr>
            <td class="txt"></td>
            <td class="txt muted" colspan="3">{{ __('erp.account.opening') }}</td>
            <td class="num" dir="ltr">{{ $money($account['opening']) }}</td>
        </tr>
        @foreach ($account['rows'] as $row)
            <tr>
                <td class="txt"><span dir="ltr">{{ $row['day'] }}</span></td>
                <td class="txt">{{ __('erp.account.'.$row['kind'], ['number' => $row['number']]) }}@if ($row['title'])<div class="muted">{{ $row['title'] }}</div>@endif</td>
                <td class="num">{{ $money($row['billed']) }}</td>
                <td class="num">{{ $money($row['paid']) }}</td>
                <td class="num" dir="ltr">{{ $money($row['balance']) }}</td>
            </tr>
        @endforeach
    </table>

    <table class="net">
        <tr>
            <td class="txt">{{ __('erp.account.closing') }}</td>
            <td class="num"><span dir="ltr">{{ $money($account['closing']) }} {{ $currency }}</span></td>
        </tr>
    </table>
    <div class="notice">{{ __('erp.print.not_tax_invoice') }}</div>
</body>
</html>
