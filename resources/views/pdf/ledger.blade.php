<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Ledger {{ $report['client']['client_code'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0B1F3A; font-size: 12px; }
        h1 { margin: 0 0 4px; font-size: 20px; }
        .muted { color: #5b6775; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #d5dde6; padding: 6px; }
        th { background: #f4f7fb; text-align: left; font-size: 11px; }
        .num { text-align: right; }
        .summary td { border: 0; padding: 3px 0; }
        .ok { color: #0f7a45; font-weight: bold; }
        .bad { color: #b42318; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Party ledger</h1>
    <div>{{ $report['client']['name'] }} · Client {{ $report['client']['client_code'] }}</div>
    <div class="muted">
        Period:
        {{ $report['from'] ?: 'Start' }} to {{ $report['to'] ?: 'Latest' }}
    </div>

    <table class="summary">
        <tr><td>Opening balance</td><td class="num">Rs. {{ number_format($report['opening_balance'], 2) }}</td></tr>
        <tr><td>Bill amount</td><td class="num">Rs. {{ number_format($report['bill_amount'], 2) }}</td></tr>
        <tr><td>Collected amount</td><td class="num">Rs. {{ number_format($report['collected_amount'], 2) }}</td></tr>
        <tr><td>Write-off</td><td class="num">Rs. {{ number_format($report['write_off_amount'] ?? 0, 2) }}</td></tr>
        <tr><td>Closing balance</td><td class="num">Rs. {{ number_format($report['closing_balance'], 2) }}</td></tr>
        <tr>
            <td>Tally</td>
            <td class="num {{ $report['tallied'] ? 'ok' : 'bad' }}">
                {{ $report['tallied'] ? 'Tallied' : 'Difference Rs. '.number_format($report['difference'], 2) }}
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Order</th>
                <th>Particular</th>
                <th class="num">Bill</th>
                <th class="num">Collected</th>
                <th class="num">Write-off</th>
                <th class="num">Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="6">Opening balance</td>
                <td class="num">{{ number_format($report['opening_balance'], 2) }}</td>
            </tr>
            @forelse($report['lines'] as $line)
                <tr>
                    <td>{{ $line['date'] }}</td>
                    <td>{{ $line['order_number'] ?: '—' }}</td>
                    <td>{{ $line['particular'] }}{{ $line['mode'] ? ' · '.$line['mode'] : '' }}</td>
                    <td class="num">{{ $line['bill_amount'] ? number_format($line['bill_amount'], 2) : '—' }}</td>
                    <td class="num">{{ $line['collected_amount'] ? number_format($line['collected_amount'], 2) : '—' }}</td>
                    <td class="num">{{ ! empty($line['write_off_amount']) ? number_format($line['write_off_amount'], 2) : '—' }}</td>
                    <td class="num">{{ number_format($line['balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7">No bills or collections in this period.</td></tr>
            @endforelse
            <tr>
                <td colspan="3"><strong>Total</strong></td>
                <td class="num"><strong>{{ number_format($report['bill_amount'], 2) }}</strong></td>
                <td class="num"><strong>{{ number_format($report['collected_amount'], 2) }}</strong></td>
                <td class="num"><strong>{{ number_format($report['write_off_amount'] ?? 0, 2) }}</strong></td>
                <td class="num"><strong>{{ number_format($report['closing_balance'], 2) }}</strong></td>
            </tr>
        </tbody>
    </table>
    <p class="muted">Closing balance = opening balance + bill amount − collected amount − write-off.</p>
</body>
</html>
