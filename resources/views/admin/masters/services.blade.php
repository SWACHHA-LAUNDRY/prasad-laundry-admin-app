@extends('admin.layout')
@section('title','Services')
@section('content')
<div class="page-head"><div><h1>Service Master</h1><p class="page-sub">Manage Service Master for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.services.store') }}" class="grid">
@csrf
<input name="code" placeholder="Code" required>
<input name="name" placeholder="Name" required>
<input name="tat_hours" type="number" value="24" required>
<button class="btn" type="submit">Add Service</button>
</form>
</div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Code</th><th>Name</th><th>TAT (hrs)</th></tr>
@foreach($services as $s)
<tr><td>{{ $s->code }}</td><td>{{ $s->name }}</td><td>{{ $s->tat_hours }}</td></tr>
@endforeach
</table></div>
</div>
@endsection
