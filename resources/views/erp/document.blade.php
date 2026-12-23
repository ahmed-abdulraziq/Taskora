@php
    /** @var array<string, mixed> $document */
    /** @var \App\Domain\Companies\Models\Company $company */
    use App\Domain\Erp\Support\LegalDetails;
    use App\Domain\Erp\Support\Money;

    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $statement = $document['type'] === 'statement';
    $taxed = Money::compare($document['tax_total'], 0) > 0;
    $money = fn ($amount) => number_format((float) $amount, 2);
    $rate = fn ($value) => rtrim(rtrim((string) $value, '0'), '.') ?: '0';
    // Escaped text with its lines, where a date or a phone number inside
    // Arabic keeps its own order.
    $text = fn ($value) => preg_replace('/\d+(?:[-\/]\d+)+/', '<span dir="ltr">$0</span>', nl2br(e((string) $value)));
    $separator = __('erp.print.separator');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: plexarabic; font-size: 9.5pt; color: #1f2430; }
        h1 { font-size: 20pt; margin: 0; font-weight: bold; color: #1f2430; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }
        .txt { text-align: {{ $start }}; }
        .num { text-align: {{ $end }}; }
        .muted { color: #6b7280; }
        .small { font-size: 8.5pt; }
        .label { color: #6b7280; font-size: 8pt; }
        .strong { font-weight: bold; }
        .side { width: 50%; padding: 8pt 10pt; border: 0.6pt solid #e5e7eb; }
        .meta td { padding: 6pt 10pt; border: 0.6pt solid #e5e7eb; }
        .lines { margin-top: 14pt; }
        .lines th { background: #f3f4f6; color: #4b5563; font-size: 8pt; padding: 6pt; border-bottom: 0.6pt solid #d1d5db; }
        .lines td { padding: 6pt; border-bottom: 0.4pt solid #e5e7eb; }
        .totals { margin-top: 8pt; }
        .totals td { padding: 4pt 6pt; }
        .grand td { font-weight: bold; font-size: 12pt; border-top: 0.8pt solid #1f2430; padding-top: 7pt; }
        .block { margin-top: 14pt; }
        .pre { white-space: pre-line; }
        .draft { color: #b42318; font-weight: bold; }
        .notice { margin-top: 16pt; padding: 7pt 10pt; background: #f9fafb; border: 0.6pt solid #e5e7eb; color: #4b5563; font-size: 8.5pt; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td class="txt">
                <h1>{{ __('erp.documents.'.$document['type']) }}</h1>
                @if ($document['number'])
                    <div class="muted"><span dir="ltr">{{ $document['number'] }}</span></div>
                @else
                    <div class="draft">{{ __('erp.print.draft') }}</div>
                @endif
                @if ($document['title'])
                    <div class="strong" style="margin-top: 4pt;">{{ $document['title'] }}</div>
                @endif
            </td>
            <td class="num">
                @if ($company->logo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($company->logo_path))
                    @php($logo = \Illuminate\Support\Facades\Storage::disk('public'))
                    <img src="data:{{ $logo->mimeType($company->logo_path) }};base64,{{ base64_encode((string) $logo->get($company->logo_path)) }}" style="height: 42pt;" alt="">
                @else
                    <div class="strong" style="font-size: 13pt;">{{ $document['seller']['name'] }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table style="margin-top: 12pt;">
        <tr>
            @foreach (['from' => $document['seller'], 'to' => $document['buyer']] as $side => $party)
                <td class="side txt">
                    <div class="label">{{ __('erp.print.'.$side) }}</div>
                    @if ($party)
                        <div class="strong">{{ $party['legal']['legal_name'] ?? $party['name'] }}</div>
                        @if ($address = LegalDetails::address($party['legal'] ?? null, $separator))
                            <div class="small">{{ $address }}</div>
                        @endif
                        @foreach (['tax_number', 'registration_number'] as $field)
                            @if (! empty($party['legal'][$field]))
                                <div class="small muted">{{ __('erp.print.'.$field) }}: <span dir="ltr">{{ $party['legal'][$field] }}</span></div>
                            @endif
                        @endforeach
                        @if (! empty($party['contact_name']))
                            <div class="small muted">{{ $party['contact_name'] }}</div>
                        @endif
                    @else
                        <div class="muted">—</div>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>

    <table class="meta" style="margin-top: 8pt;">
        <tr>
            <td class="txt"><div class="label">{{ __('erp.print.issued_on') }}</div><span dir="ltr">{{ $document['issued_on'] ?? '—' }}</span></td>
            <td class="txt"><div class="label">{{ __($statement ? 'erp.print.due_on' : 'erp.print.valid_until') }}</div><span dir="ltr">{{ $document['due_on'] ?? '—' }}</span></td>
            @if ($document['period_to'])
                <td class="txt"><div class="label">{{ __('erp.print.period') }}</div>@if ($document['period_from'])<span dir="ltr">{{ $document['period_from'].' / '.$document['period_to'] }}</span>@else{!! $text(__('erp.print.up_to', ['date' => $document['period_to']])) !!}@endif</td>
            @endif
            @if ($document['project'])
                <td class="txt"><div class="label">{{ __('erp.print.project') }}</div>{{ $document['project']['name'] }}</td>
            @endif
        </tr>
    </table>

    <table class="lines" repeat_header="1">
        <thead>
            <tr>
                <th class="txt" style="width: 48%;">{{ __('erp.print.description') }}</th>
                <th class="num">{{ __('erp.print.quantity') }}</th>
                <th class="num">{{ __('erp.print.unit_price') }}</th>
                @if ($taxed)
                    <th class="num">{{ __('erp.print.tax') }}</th>
                @endif
                <th class="num">{{ __('erp.print.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($document['lines'] as $line)
                <tr>
                    <td class="txt">{!! $text($line['description']) !!}</td>
                    <td class="num">{{ $line['quantity'] }} {{ $line['unit'] }}</td>
                    <td class="num">{{ $money($line['unit_price']) }}</td>
                    @if ($taxed)
                        <td class="num"><span dir="ltr">{{ $rate($line['tax_rate']) }}%</span></td>
                    @endif
                    <td class="num">{{ $money($line['net']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @if (Money::compare($document['discount_total'], 0) > 0)
            <tr>
                <td style="width: 45%;"></td>
                <td class="txt muted">{{ __('erp.print.subtotal') }}</td>
                <td class="num">{{ $money($document['subtotal']) }}</td>
            </tr>
            <tr>
                <td></td>
                <td class="txt muted">{{ __('erp.print.discount', ['percent' => $rate($document['discount_percent'])]) }}</td>
                <td class="num"><span dir="ltr">-{{ $money($document['discount_total']) }}</span></td>
            </tr>
        @endif
        @if ($taxed)
            <tr>
                <td style="width: 45%;"></td>
                <td class="txt muted">{{ __('erp.print.net') }}</td>
                <td class="num">{{ $money($document['net_total']) }}</td>
            </tr>
            @foreach ($document['tax_breakdown'] as $tax)
                <tr>
                    <td></td>
                    <td class="txt muted">{{ __($statement ? 'erp.print.tax_of_statement' : 'erp.print.tax_of', ['rate' => $rate($tax['rate']), 'taxable' => $money($tax['taxable'])]) }}</td>
                    <td class="num">{{ $money($tax['tax']) }}</td>
                </tr>
            @endforeach
        @endif
        <tr class="grand">
            <td style="width: 45%; border: 0;"></td>
            <td class="txt">{{ __('erp.print.total') }}</td>
            <td class="num">{{ $money($document['total']) }} {{ $document['currency'] }}</td>
        </tr>
        @if ($statement && Money::compare($document['paid_total'], 0) > 0)
            <tr>
                <td></td>
                <td class="txt muted">{{ __('erp.print.paid') }}</td>
                <td class="num">{{ $money($document['paid_total']) }}</td>
            </tr>
            <tr>
                <td></td>
                <td class="txt strong">{{ __('erp.print.balance') }}</td>
                <td class="num strong">{{ $money($document['balance']) }} {{ $document['currency'] }}</td>
            </tr>
        @endif
    </table>

    @if ($document['status'] === 'accepted')
        <p class="block strong">{!! $text(__('erp.print.accepted', ['name' => $document['response_name'], 'date' => substr((string) $document['responded_at'], 0, 10)])) !!}</p>
    @endif

    @foreach (['notes', 'terms'] as $field)
        @if ($document[$field])
            <div class="block">
                <div class="label">{{ __('erp.print.'.$field) }}</div>
                <div>{!! $text($document[$field]) !!}</div>
            </div>
        @endif
    @endforeach

    @if ($statement)
        <div class="notice">{{ __('erp.print.not_tax_invoice') }}</div>
    @endif
</body>
</html>
