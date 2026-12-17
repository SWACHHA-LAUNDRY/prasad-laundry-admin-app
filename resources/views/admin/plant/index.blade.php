@extends('admin.layout')
@section('title','Plant Queues')
@section('content')
<div class="page-head"><div><h1>Plant Operations</h1><p class="page-sub">Manage Plant Operations for Swachha Laundry</p></div></div>
@foreach($queues as $name => $list)
<div class="card">
<h3 style="text-transform:capitalize">{{ str_replace('_',' ', $name) }}</h3>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Client</th><th>Status</th><th>Action</th></tr>
@forelse($list as $order)
<tr>
<td>{{ $order->order_number }}</td>
<td>{{ $order->client->user->name ?? '' }}</td>
<td>{{ $order->status }}</td>
<td>
<form method="POST" action="{{ route('admin.plant.move', $order) }}" style="display:flex;gap:.4rem">
@csrf
<input type="hidden" name="queue" value="{{ $name }}">
@if($name === 'packing')
<input type="hidden" name="to_status" value="PACKED_AND_INVOICED">
<input name="weight_photo_url" placeholder="Scale photo URL (optional)">
<button class="btn" type="submit">Confirm Packing + Invoice</button>
@else
<input type="hidden" name="to_status" value="IN_PROCESSING">
<button class="btn" type="submit">Mark Processing</button>
@endif
</form>
</td>
</tr>
@empty
<tr><td colspan="4" class="muted">No orders in this queue</td></tr>
@endforelse
</table></div>
</div>
@endforeach
@endsection
