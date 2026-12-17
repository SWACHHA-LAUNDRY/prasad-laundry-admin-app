@extends('admin.layout')
@section('title','Items')
@section('content')
<div class="page-head"><div><h1>Item Master</h1><p class="page-sub">Manage Item Master for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.items.store') }}" class="grid">
@csrf
<input name="code" placeholder="Code" required>
<input name="name" placeholder="Name" required>
<input name="category" placeholder="Category">
<select name="unit_id" required>
@foreach($units as $u)<option value="{{ $u->id }}">{{ $u->code }}</option>@endforeach
</select>
<button class="btn" type="submit">Add Item</button>
</form>
</div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Code</th><th>Name</th><th>Category</th><th>Unit</th></tr>
@foreach($items as $i)
<tr><td>{{ $i->code }}</td><td>{{ $i->name }}</td><td>{{ $i->category }}</td><td>{{ $i->unit->code ?? '' }}</td></tr>
@endforeach
</table></div>
</div>
@endsection
