@extends('admin.layout')
@section('title','Orders')
@section('content')
<div class="page-head"><div><h1>Orders</h1><p class="page-sub">Manage Orders for Swachha Laundry</p></div></div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Order</th><th>Client</th><th>Status</th><th>Total</th><th>Rider</th><th>Update</th></tr>
@foreach($orders as $order)
<tr>
<td>{{ $order->order_number }}</td>
<td>{{ $order->client->user->name ?? '' }}</td>
<td><span class="badge">{{ $order->status }}</span></td>
<td><script>document.write(formatCurrency({{ $order->total_amount }}))</script></td>
<td>{{ $order->rider->name ?? '—' }}</td>
<td>
<form method="POST" action="{{ route('admin.orders.update', $order) }}" style="display:flex;gap:.35rem;align-items:center">
@csrf
<select name="status">
@foreach($statuses as $st)
<option value="{{ $st }}" @selected($order->status===$st)>{{ $st }}</option>
@endforeach
</select>
<select name="rider_id">
<option value="">Rider</option>
@foreach($riders as $r)
<option value="{{ $r->id }}" @selected($order->rider_id==$r->id)>{{ $r->name }}</option>
@endforeach
</select>
<button class="btn" type="submit">Save</button>
</form>
</td>
</tr>
@endforeach
</table></div>
{{ $orders->links() }}
</div>
@endsection
