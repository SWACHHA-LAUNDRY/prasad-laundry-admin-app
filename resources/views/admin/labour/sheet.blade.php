@extends('admin.layout')
@section('title','Daily Labour Sheet')
@section('content')
<div class="page-head"><div><h1>Daily Labour Sheet</h1><p class="page-sub">Manage Daily Labour Sheet for Swachha Laundry</p></div></div>
<form method="GET" class="card" style="display:flex;gap:.5rem;align-items:end">
<label>Date<input type="date" name="date" value="{{ $date }}"></label>
<button class="btn" type="submit">Load</button>
</form>

<div class="card">
<h3>Attendance</h3>
<form method="POST" action="{{ route('admin.labour.attendance') }}">
@csrf
<input type="hidden" name="work_date" value="{{ $date }}">
<div class="table-wrap"><table>
<tr><th>Employee</th><th>Rate</th><th>Status</th><th>Payable</th></tr>
@foreach($employees as $i => $e)
@php $att = $attendance[$e->id] ?? null; @endphp
<tr>
<td>{{ $e->name }}<input type="hidden" name="rows[{{ $i }}][employee_id]" value="{{ $e->id }}"></td>
<td><script>document.write(formatCurrency({{ $e->basic_labour_rate }}))</script></td>
<td>
<select name="rows[{{ $i }}][status]">
<option value="present" @selected(($att->status ?? 'present')==='present')>Present</option>
<option value="half_day" @selected(($att->status ?? '')==='half_day')>Half day</option>
<option value="absent" @selected(($att->status ?? '')==='absent')>Absent</option>
</select>
</td>
<td>{{ $att ? \App\Support\Money::format($att->day_payable) : '—' }}</td>
</tr>
@endforeach
</table></div>
<button class="btn" type="submit">Save Attendance</button>
</form>
</div>

<div class="card">
<h3>Manual Advance (for this day)</h3>
<form method="POST" action="{{ route('admin.labour.advance') }}" class="grid">
@csrf
<input type="hidden" name="work_date" value="{{ $date }}">
<select name="employee_id" required>
@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach
</select>
<input name="amount" type="number" step="0.01" placeholder="Advance amount" required>
<input name="note" placeholder="Note">
<button class="btn" type="submit">Add Advance</button>
</form>
</div>

<div class="card">
<h3>Day Pay Nomination / Paid Details</h3>
<form method="POST" action="{{ route('admin.labour.nominate') }}">
@csrf
<input type="hidden" name="work_date" value="{{ $date }}">
<div class="table-wrap"><table>
<tr><th>Employee</th><th>Day Payable</th><th>Advances</th><th>Net</th><th>Paid Amount</th><th>Mode</th><th>Ref</th></tr>
@foreach($employees as $i => $e)
@php
$att = $attendance[$e->id] ?? null;
$adv = ($advances[$e->id] ?? collect())->sum('amount');
$pay = $payments[$e->id] ?? null;
$dayPayable = $att->day_payable ?? 0;
$net = max(0, $dayPayable - $adv);
@endphp
<tr>
<td>{{ $e->name }}<input type="hidden" name="rows[{{ $i }}][employee_id]" value="{{ $e->id }}"></td>
<td><script>document.write(formatCurrency({{ $dayPayable }}))</script></td>
<td><script>document.write(formatCurrency({{ $adv }}))</script></td>
<td><script>document.write(formatCurrency({{ $net }}))</script></td>
<td><input name="rows[{{ $i }}][paid_amount]" type="number" step="0.01" value="{{ $pay->paid_amount ?? $net }}"></td>
<td>
<select name="rows[{{ $i }}][payment_mode]">
<option>Cash</option><option>UPI</option><option>Bank</option>
</select>
</td>
<td><input name="rows[{{ $i }}][reference]" value="{{ $pay->reference ?? '' }}" placeholder="UTR / slip"></td>
</tr>
@endforeach
</table></div>
<button class="btn" type="submit">Save Paid Nomination</button>
</form>
</div>
@endsection
