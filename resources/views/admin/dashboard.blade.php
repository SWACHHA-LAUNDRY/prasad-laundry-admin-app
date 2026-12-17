@extends('admin.layout')
@section('title','Dashboard')
@section('content')
<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p class="page-sub">Today’s laundry operations at a glance</p>
    </div>
</div>
<div class="kpi-grid">
    <div class="card kpi"><div class="muted">Orders today</div><h3>{{ $ordersToday }}</h3></div>
    <div class="card kpi"><div class="muted">Open orders</div><h3>{{ $ordersOpen }}</h3></div>
    <div class="card kpi"><div class="muted">Clients</div><h3>{{ $clients }}</h3></div>
    <div class="card kpi"><div class="muted">Active staff</div><h3>{{ $employees }}</h3></div>
    <div class="card kpi"><div class="muted">Revenue today</div><h3>{{ $revenueToday }}</h3></div>
</div>
<div class="card">
    <h3>Quick links</h3>
    <div class="grid">
        <a class="btn" href="{{ route('admin.orders') }}">Manage orders</a>
        <a class="btn btn-secondary" href="{{ route('admin.plant') }}">Plant queues</a>
        <a class="btn btn-secondary" href="{{ route('admin.labour.sheet') }}">Labour sheet</a>
        <a class="btn btn-secondary" href="{{ route('admin.settings') }}">Settings & currency</a>
    </div>
</div>
@endsection
