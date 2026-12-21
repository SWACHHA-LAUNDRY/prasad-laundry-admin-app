<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Paid history · {{ $khata['employee']['name'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0B1F3A; font-size: 12px; }
        h1 { margin: 0 0 4px; font-size: 20px; }
        .muted { color: #5b6775; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #d5dde6; padding: 6px; }
        th { background: #f4f7fb; text-align: left; font-size: 11px; }
        .num { text-align: right; }
        .summary td { border: 0; padding: 3px 0; }
        .sign { width: 100%; margin-top: 36px; }
        .sign td { border: 0; width: 50%; padding-top: 28px; }
    </style>
</head>
<body>
    <h1>{{ $company }}</h1>
    <div class="muted">Employee paid history</div>
    @if($address)<div>{{ $address }}</div>@endif
    @if($phone)<div>Phone: {{ $phone }}</div>@endif

    <table class="summary">
        <tr><td>Employee</td><td class="num">{{ $khata['employee']['name'] }}</td></tr>
        @if(!empty($khata['employee']['department']))
            <tr><td>Department</td><td class="num">{{ $khata['employee']['department'] }}</td></tr>
        @endif
        @if(!empty($khata['employee']['phone']))
            <tr><td>Employee phone</td><td class="num">{{ $khata['employee']['phone'] }}</td></tr>
        @endif
        <tr><td>Period</td><td class="num">{{ $khata['from'] ?: 'Start' }} to {{ $khata['to'] ?: 'Latest' }}</td></tr>
        <tr><td>Printed on</td><td class="num">{{ $printed_on }}</td></tr>
        <tr><td>Wage paid in this period</td><td class="num">Rs. {{ number_format($khata['paid'], 2) }}</td></tr>
        <tr><td>Unpaid wage</td><td class="num">Rs. {{ number_format($khata['unpaid_wage'], 2) }}</td></tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>S.No.</th>
                <th>Paid date</th>
                <th>Particular</th>
                <th>Mode</th>
                <th>Note</th>
                <th class="num">Paid</th>
            </tr>
        </thead>
        <tbody>
            @forelse($lines as $index => $line)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ !empty($line['paid_on']) ? \Illuminate\Support\Carbon::parse($line['paid_on'])->format('d-m-Y') : '—' }}</td>
                    <td>{{ $line['particular'] ?: 'Wage paid' }}</td>
                    <td>{{ $line['payment_mode'] ?? 'Cash' }}</td>
                    <td>{{ $line['note'] ?: '—' }}</td>
                    <td class="num">{{ number_format($line['paid'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">No wage payment in this period.</td>
                </tr>
            @endforelse
            <tr>
                <td colspan="5"><strong>Total paid</strong></td>
                <td class="num"><strong>{{ number_format($khata['paid'], 2) }}</strong></td>
            </tr>
        </tbody>
    </table>

    <table class="sign">
        <tr>
            <td>Employee signature</td>
            <td style="text-align: right;">Authorised signature</td>
        </tr>
    </table>
</body>
</html>
