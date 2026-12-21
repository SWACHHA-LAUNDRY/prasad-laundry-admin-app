<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $doc['invoice_number'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0B1F3A; font-size: 12px; }
        h1 { margin: 0; font-size: 22px; }
        .muted { color: #5b6775; }
        .header { width: 100%; border-bottom: 2px solid #0B1F3A; padding-bottom: 10px; margin-bottom: 14px; }
        .header td { vertical-align: top; }
        .right { text-align: right; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.lines th, table.lines td { border: 1px solid #d5dde6; padding: 6px 7px; }
        table.lines th { background: #f4f7fb; text-align: left; font-size: 11px; }
        .num { text-align: right; }
        .totals { width: 46%; margin-left: 54%; margin-top: 12px; border-collapse: collapse; }
        .totals td { padding: 4px 0; }
        .grand td { border-top: 1px solid #0B1F3A; font-weight: bold; padding-top: 6px; }
        .box { margin-top: 14px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <h1>{{ $doc['seller']['name'] }}</h1>
                <div class="muted">Tax invoice</div>
                @if($doc['seller']['address'])<div>{{ $doc['seller']['address'] }}</div>@endif
                @if($doc['seller']['phone'])<div>Phone: {{ $doc['seller']['phone'] }}</div>@endif
                @if($doc['seller']['email'])<div>{{ $doc['seller']['email'] }}</div>@endif
                <div>GSTIN: {{ $doc['seller']['gstin'] ?: 'Not registered' }}</div>
            </td>
            <td class="right">
                <div><strong>{{ $doc['invoice_number'] }}</strong></div>
                <div>Date: {{ $doc['invoice_date'] }}</div>
                <div>Order: {{ $doc['order_number'] }}</div>
                <div>Payment: {{ ucfirst($doc['payment_status']) }}{{ $doc['payment_mode'] ? ' · '.$doc['payment_mode'] : '' }}</div>
            </td>
        </tr>
    </table>

    <div class="box">
        <strong>Bill to</strong>
        <div>{{ $doc['buyer']['name'] }} · Client {{ $doc['buyer']['client_code'] }}</div>
        @if($doc['buyer']['address'])<div>{{ $doc['buyer']['address'] }}</div>@endif
        @if($doc['buyer']['phone'])<div>Phone: {{ $doc['buyer']['phone'] }}</div>@endif
        <div>GSTIN: {{ $doc['buyer']['gstin'] ?: 'Unregistered' }}</div>
    </div>

    <table class="lines">
        <thead>
            <tr>
                <th>Description</th>
                <th class="num">Qty</th>
                <th>Unit</th>
                <th class="num">Rate</th>
                <th class="num">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($doc['lines'] as $line)
                <tr>
                    <td>{{ $line['description'] }}</td>
                    <td class="num">{{ number_format($line['quantity'], 2) }}</td>
                    <td>{{ $line['unit'] ?: '—' }}</td>
                    <td class="num">{{ number_format($line['rate'], 2) }}</td>
                    <td class="num">{{ number_format($line['amount'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @if(($doc['discount_amount'] ?? 0) > 0)
            <tr><td>Amount before discount</td><td class="num">Rs. {{ number_format($doc['gross_amount'] ?? $doc['taxable_amount'], 2) }}</td></tr>
            <tr><td>Discount{{ !empty($doc['coupon_code']) ? ' · '.$doc['coupon_code'] : '' }}</td><td class="num">Rs. {{ number_format($doc['discount_amount'], 2) }}</td></tr>
        @endif
        <tr><td>Taxable value</td><td class="num">Rs. {{ number_format($doc['taxable_amount'], 2) }}</td></tr>
        <tr><td>CGST {{ number_format($doc['cgst_rate'] ?? 0, 2) }}%</td><td class="num">Rs. {{ number_format($doc['cgst_amount'], 2) }}</td></tr>
        <tr><td>SGST {{ number_format($doc['sgst_rate'] ?? 0, 2) }}%</td><td class="num">Rs. {{ number_format($doc['sgst_amount'], 2) }}</td></tr>
        @if($doc['igst_amount'] > 0)
            <tr><td>IGST</td><td class="num">Rs. {{ number_format($doc['igst_amount'], 2) }}</td></tr>
        @endif
        <tr class="grand"><td>Total</td><td class="num">Rs. {{ number_format($doc['total_amount'], 2) }}</td></tr>
    </table>

    <p class="muted" style="margin-top: 28px;">This is a computer-generated tax invoice. GST on this invoice is {{ number_format($doc['gst_rate'] ?? 0, 2) }}%, split equally as CGST and SGST. {{ !empty($doc['gst_inclusive']) ? 'GST is included in the item rates, and the taxable value is the amount before that GST.' : 'GST is charged on the item amount.' }} The rate and the GST basis are the ones saved on this invoice.</p>
</body>
</html>
