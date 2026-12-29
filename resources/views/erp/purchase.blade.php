@php
    /** @var array<string, mixed> $it */
    /** @var \App\Domain\Companies\Models\Company $company */
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $money = fn ($amount) => number_format((float) $amount, 2);
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 4), '0'), '.');
    $supplier = $it['supplier'];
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
                <h1>{{ __('erp.purchase.title') }}</h1>
                @if ($it['number'])
                    <div class="muted" dir="ltr">{{ $it['number'] }}</div>
                @endif
                @if ($it['status'] === 'draft')
                    <div class="draft">{{ __('erp.print.draft') }}</div>
                @elseif ($it['status'] === 'cancelled')
                    <div class="draft">{{ __('erp.purchase.cancelled_mark') }}</div>
                @endif
            </td>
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
            <td class="txt" style="width: 50%;">
                <div class="label">{{ __('erp.purchase.supplier') }}</div>{{ $supplier['name'] }}
                @foreach (['contact_name', 'phone', 'address'] as $field)
                    @if ($supplier[$field])
                        <div class="muted">{{ $supplier[$field] }}</div>
                    @endif
                @endforeach
            </td>
            <td class="txt"><div class="label">{{ __('erp.purchase.ordered_on') }}</div><span dir="ltr">{{ $it['ordered_on'] ?? '-' }}</span></td>
            <td class="txt"><div class="label">{{ __('erp.purchase.expected_on') }}</div><span dir="ltr">{{ $it['expected_on'] ?? '-' }}</span></td>
        </tr>
    </table>

    <table class="lines">
        <tr>
            <th class="txt">{{ __('erp.print.description') }}</th>
            <th class="num">{{ __('erp.print.quantity') }}</th>
            <th class="num">{{ __('erp.print.unit_price') }}</th>
            <th class="num">{{ __('erp.print.amount') }}</th>
        </tr>
        @foreach ($it['lines'] as $line)
            <tr>
                <td class="txt">{{ $line['description'] }}</td>
                <td class="num"><span dir="ltr">{{ $number($line['quantity']) }}</span> {{ $line['unit'] }}</td>
                <td class="num">{{ $money($line['unit_price']) }}</td>
                <td class="num">{{ $money($line['net']) }}</td>
            </tr>
        @endforeach
        @if ((float) $it['tax_total'] > 0)
            <tr><td class="txt" colspan="3">{{ __('erp.print.tax') }}</td><td class="num">{{ $money($it['tax_total']) }}</td></tr>
        @endif
        @if ((float) $it['extra_costs'] > 0)
            <tr><td class="txt" colspan="3">{{ __('erp.purchase.extra') }}</td><td class="num">{{ $money($it['extra_costs']) }}</td></tr>
        @endif
    </table>

    <table class="net">
        <tr>
            <td class="txt">{{ __('erp.print.total') }}</td>
            <td class="num"><span dir="ltr">{{ $money($it['total']) }} {{ $it['currency'] }}</span></td>
        </tr>
    </table>
</body>
</html>
