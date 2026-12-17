@extends('admin.layout')
@section('title','Rates')
@section('content')
<div class="page-head"><div><h1>Rate Engine</h1><p class="page-sub">Manage Rate Engine for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.rates.store') }}" class="grid">
@csrf
<select name="item_id" required>@foreach($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
<select name="service_id" required>@foreach($services as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
<select name="client_type"><option value="retail">Retail</option><option value="commercial">Commercial</option></select>
<select name="unit_id" required>@foreach($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach</select>
<input name="base_price" type="number" step="0.01" placeholder="Price" required>
<input name="notes" placeholder="Audit notes">
<button class="btn" type="submit">Save Rate</button>
</form>
</div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Item</th><th>Service</th><th>Type</th><th>Price</th></tr>
@foreach($rates as $r)
<tr>
<td>{{ $r->item->name ?? '' }}</td>
<td>{{ $r->service->name ?? '' }}</td>
<td>{{ $r->client_type }}</td>
<td><script>document.write(formatCurrency({{ $r->base_price }}))</script></td>
</tr>
@endforeach
</table></div>
</div>
@endsection
