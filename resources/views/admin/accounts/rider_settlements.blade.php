@extends('admin.layout')
@section('title','Rider Settlements')
@section('content')
<div class="page-head"><div><h1>Rider Cash Settlements</h1><p class="page-sub">Manage Rider Cash Settlements for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.rider-settlements.store') }}" class="grid">
@csrf
<select name="rider_id" required>
@foreach($riders as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
</select>
<input name="collected_amount" type="number" step="0.01" placeholder="Collected" required>
<input name="deposited_amount" type="number" step="0.01" placeholder="Deposited" required>
<button class="btn" type="submit">Confirm Deposit</button>
</form>
</div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Rider</th><th>Collected</th><th>Deposited</th><th>Discrepancy</th><th>Status</th></tr>
@foreach($settlements as $s)
<tr>
<td>{{ $riders->firstWhere('id',$s->rider_id)->name ?? $s->rider_id }}</td>
<td><script>document.write(formatCurrency({{ $s->collected_amount }}))</script></td>
<td><script>document.write(formatCurrency({{ $s->deposited_amount }}))</script></td>
<td><script>document.write(formatCurrency({{ $s->discrepancy }}))</script></td>
<td>{{ $s->status }}</td>
</tr>
@endforeach
</table></div>
</div>
@endsection
