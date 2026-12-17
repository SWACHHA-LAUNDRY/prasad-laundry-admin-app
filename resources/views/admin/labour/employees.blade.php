@extends('admin.layout')
@section('title','Employees')
@section('content')
<div class="page-head"><div><h1>Employee Master</h1><p class="page-sub">Manage Employee Master for Swachha Laundry</p></div></div>
<div class="card">
<form method="POST" action="{{ route('admin.employees.store') }}" class="grid">
@csrf
<input name="name" placeholder="Name" required>
<input name="phone" placeholder="Phone">
<input name="department" placeholder="Department (washer/ironer/helper)">
<input name="basic_labour_rate" type="number" step="0.01" placeholder="Basic labour rate / day" required>
<input name="join_date" type="date">
<button class="btn" type="submit">Add Employee</button>
</form>
</div>
<div class="card">
<div class="table-wrap"><table>
<tr><th>Name</th><th>Dept</th><th>Phone</th><th>Basic Rate</th></tr>
@foreach($employees as $e)
<tr>
<td>{{ $e->name }}</td>
<td>{{ $e->department }}</td>
<td>{{ $e->phone }}</td>
<td><script>document.write(formatCurrency({{ $e->basic_labour_rate }}))</script></td>
</tr>
@endforeach
</table></div>
</div>
@endsection
