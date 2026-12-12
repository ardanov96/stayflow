<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('invoice.title') }} {{ $invoiceNumber }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #18181b;
            margin: 0;
            padding: 24px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table {
            margin-bottom: 20px;
            border-bottom: 2px solid #18181b;
            padding-bottom: 12px;
        }
        .header-title {
            font-size: 20px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }
        .meta-cell {
            vertical-align: top;
        }
        .text-right {
            text-align: right;
        }
        .muted {
            color: #52525b;
            font-size: 10px;
        }
        .info-table {
            margin-bottom: 20px;
        }
        .info-table td {
            padding: 4px 0;
            vertical-align: top;
        }
        .section-heading {
            font-size: 12px;
            font-weight: bold;
            margin: 16px 0 6px 0;
            text-transform: uppercase;
            color: #27272a;
        }
        .items-table th {
            background-color: #f4f4f5;
            border-top: 1px solid #d4d4d8;
            border-bottom: 1px solid #d4d4d8;
            padding: 7px 8px;
            text-align: left;
            font-size: 10px;
            text-transform: uppercase;
        }
        .items-table td {
            border-bottom: 1px solid #e4e4e7;
            padding: 7px 8px;
        }
        .totals-wrapper {
            margin-top: 16px;
        }
        .totals-table {
            width: 48%;
            margin-left: 52%;
        }
        .totals-table td {
            padding: 5px 8px;
            border-bottom: 1px solid #e4e4e7;
        }
        .totals-table .grand-row td {
            font-weight: bold;
            border-top: 2px solid #18181b;
            border-bottom: 2px solid #18181b;
            background-color: #f4f4f5;
        }
        .footer {
            margin-top: 28px;
            padding-top: 10px;
            border-top: 1px solid #e4e4e7;
            font-size: 9px;
            color: #71717a;
            text-align: center;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td class="meta-cell">
                <div class="header-title">{{ __('invoice.title') }}</div>
                <div class="muted">{{ $propertyName }}</div>
            </td>
            <td class="meta-cell text-right">
                <div><strong>{{ __('invoice.number_label') }}:</strong> {{ $invoiceNumber }}</div>
                <div class="muted">{{ __('invoice.issued_date_label') }}: {{ $issuedDateDisplay }}</div>
            </td>
        </tr>
    </table>

    <table class="info-table">
        <tr>
            <td style="width: 50%;">
                <div class="muted">{{ __('invoice.billed_to') }}</div>
                <div><strong>{{ $guestName }}</strong></div>
            </td>
            <td style="width: 50%;" class="text-right">
                <div class="muted">{{ __('invoice.reservation_label') }}</div>
                <div><strong>{{ $reservationCode }}</strong></div>
                @if ($stayPeriod !== '')
                    <div class="muted">{{ $stayPeriod }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="section-heading">{{ __('invoice.items_heading') }}</div>
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 18%;">{{ __('invoice.col_date') }}</th>
                <th style="width: 22%;">{{ __('invoice.col_type') }}</th>
                <th style="width: 38%;">{{ __('invoice.col_description') }}</th>
                <th style="width: 22%;" class="text-right">{{ __('invoice.col_amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lineItems as $item)
                <tr>
                    <td>{{ $item['date'] }}</td>
                    <td>{{ __('invoice.entry_type_'.$item['type']) }}</td>
                    <td>{{ $item['source'] }}</td>
                    <td class="text-right">{{ $item['amount_display'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (! empty($taxBreakdown))
        <div class="section-heading">{{ __('invoice.tax_breakdown_heading') }}</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 50%;">{{ __('invoice.col_tax_label') }}</th>
                    <th style="width: 28%;">{{ __('invoice.col_tax_kind') }}</th>
                    <th style="width: 22%;" class="text-right">{{ __('invoice.col_amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($taxBreakdown as $taxLine)
                    <tr>
                        <td>{{ $taxLine['label'] }}</td>
                        <td>{{ __('invoice.tax_kind_'.$taxLine['kind']) }}</td>
                        <td class="text-right">{{ $taxLine['amount_display'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="totals-wrapper">
        <table class="totals-table">
            <tr>
                <td>{{ __('invoice.subtotal') }}</td>
                <td class="text-right">{{ $subtotalDisplay }}</td>
            </tr>
            <tr>
                <td>{{ __('invoice.service_charge') }}</td>
                <td class="text-right">{{ $serviceChargeDisplay }}</td>
            </tr>
            <tr>
                <td>{{ __('invoice.tax_total') }}</td>
                <td class="text-right">{{ $taxTotalDisplay }}</td>
            </tr>
            <tr>
                <td><strong>{{ __('invoice.grand_total') }}</strong></td>
                <td class="text-right"><strong>{{ $grandTotalDisplay }}</strong></td>
            </tr>
            <tr>
                <td>{{ __('invoice.payments_received') }}</td>
                <td class="text-right">{{ $paymentsDisplay }}</td>
            </tr>
            <tr class="grand-row">
                <td>{{ __('invoice.balance_due') }}</td>
                <td class="text-right">{{ $balanceDueDisplay }}</td>
            </tr>
        </table>
    </div>

    <div class="footer">
        {{ __('invoice.footer_note', ['property' => $propertyName]) }}
    </div>
</body>
</html>
