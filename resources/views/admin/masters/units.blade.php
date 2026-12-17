@extends('admin.layout')
@section('title','Units')
@section('content')
<div class="page-head"><div><h1>Unit Master</h1><p class="page-sub">Manage Unit Master for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.units.store') }}" class="grid">
@csrf
<input name="code" placeholder="Code (PCS)" required>
<input name="name" placeholder="Name" required>
<label><input type="checkbox" name="allows_decimal" value="1"> Allows decimal</label>
<button class="btn" type="submit">Add Unit</button>
</form>
</div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Code</th><th>Name</th><th>Decimal</th><th>Status</th></tr>
@foreach($units as $u)
<tr><td>{{ $u->code }}</td><td>{{ $u->name }}</td><td>{{ $u->allows_decimal ? 'Yes' : 'No' }}</td><td>{{ $u->is_active ? 'Active' : 'Off' }}</td></tr>
@endforeach
</table></div>
</div>
@endsection
