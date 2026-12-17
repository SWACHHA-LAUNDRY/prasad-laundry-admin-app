@extends('admin.layout')
@section('title','Clients')
@section('content')
<div class="page-head"><div><h1>Client Master</h1><p class="page-sub">Manage Client Master for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.clients.store') }}" class="grid">
@csrf
<input name="name" placeholder="Name" required>
<input name="email" type="email" placeholder="Email" required>
<input name="phone" placeholder="Phone">
<select name="client_type"><option value="retail">Retail</option><option value="commercial">Commercial</option></select>
<input name="company_name" placeholder="Company">
<input name="gstin" placeholder="GSTIN">
<button class="btn" type="submit">Add Client</button>
</form>
</div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Name</th><th>Email</th><th>Type</th><th>Company</th></tr>
@foreach($clients as $c)
<tr>
<td>{{ $c->user->name ?? '' }}</td>
<td>{{ $c->user->email ?? '' }}</td>
<td>{{ $c->client_type }}</td>
<td>{{ $c->company_name }}</td>
</tr>
@endforeach
</table></div>
</div>
@endsection
