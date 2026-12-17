<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') — SWACHHA Laundry</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    @stack('styles')
</head>
<body>
@php
    $currency = \App\Support\Money::settings();
    $routeName = request()->route()?->getName();
@endphp
<script>
    window.SWACHHA = {
        currency: @json($currency),
        csrf: document.querySelector('meta[name="csrf-token"]').content
    };
    function formatCurrency(amount) {
        const c = window.SWACHHA.currency || { symbol: '₹', locale: 'en-IN' };
        const n = Number(amount || 0);
        if (Number.isNaN(n)) return c.symbol + '0.00';
        return c.symbol + n.toLocaleString(c.locale || 'en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }
</script>
<div class="shell">
    <aside class="sidebar">
        <div class="brand">
            <img class="brand-mark" src="{{ asset('logo.jpg') }}" alt="SWACHHA" onerror="this.style.display='none'">
            <div class="brand-text">SWACHHA<span>Laundry Admin</span></div>
        </div>

        <div class="user-chip">
            <strong>{{ auth()->user()->name ?? 'Admin' }}</strong>
            <small>{{ str_replace('_', ' ', auth()->user()->role ?? '') }}</small>
        </div>

        <nav>
            <div class="nav-label">Overview</div>
            <a class="{{ $routeName === 'admin.dashboard' ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">Dashboard</a>

            <div class="nav-label">Masters</div>
            <a class="{{ $routeName === 'admin.units' ? 'active' : '' }}" href="{{ route('admin.units') }}">Units</a>
            <a class="{{ $routeName === 'admin.items' ? 'active' : '' }}" href="{{ route('admin.items') }}">Items</a>
            <a class="{{ $routeName === 'admin.services' ? 'active' : '' }}" href="{{ route('admin.services') }}">Services</a>
            <a class="{{ $routeName === 'admin.rates' ? 'active' : '' }}" href="{{ route('admin.rates') }}">Rates</a>
            <a class="{{ $routeName === 'admin.clients' ? 'active' : '' }}" href="{{ route('admin.clients') }}">Clients</a>

            <div class="nav-label">Operations</div>
            <a class="{{ $routeName === 'admin.orders' ? 'active' : '' }}" href="{{ route('admin.orders') }}">Orders</a>
            <a class="{{ $routeName === 'admin.plant' ? 'active' : '' }}" href="{{ route('admin.plant') }}">Plant Queues</a>
            <a class="{{ $routeName === 'admin.employees' ? 'active' : '' }}" href="{{ route('admin.employees') }}">Employees</a>
            <a class="{{ $routeName === 'admin.labour.sheet' ? 'active' : '' }}" href="{{ route('admin.labour.sheet') }}">Daily Labour Sheet</a>

            <div class="nav-label">Finance</div>
            <a class="{{ $routeName === 'admin.accounts' ? 'active' : '' }}" href="{{ route('admin.accounts') }}">Accounts</a>
            <a class="{{ $routeName === 'admin.rider-settlements' ? 'active' : '' }}" href="{{ route('admin.rider-settlements') }}">Rider Settlements</a>

            <div class="nav-label">System</div>
            <a class="{{ $routeName === 'admin.settings' ? 'active' : '' }}" href="{{ route('admin.settings') }}">Settings</a>
            <a class="{{ $routeName === 'admin.menus' ? 'active' : '' }}" href="{{ route('admin.menus') }}">Menu Manage</a>
        </nav>

        <div class="sidebar-foot">
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button class="btn btn-outline" style="width:100%" type="submit">Sign out</button>
            </form>
        </div>
    </aside>

    <main class="content">
        @if(session('success'))
            <div class="alert">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-error">
                {{ $errors->first() }}
            </div>
        @endif
        @yield('content')
    </main>
</div>
@stack('scripts')
<script>
document.addEventListener('submit', function (e) {
  const form = e.target;
  if (!(form instanceof HTMLFormElement) || form.dataset.noLoading === '1') return;
  const btn = form.querySelector('button[type="submit"], button:not([type]), .btn[type="submit"]');
  if (!btn || btn.classList.contains('is-loading')) return;
  btn.classList.add('is-loading');
  btn.setAttribute('disabled', 'disabled');
});
</script>
</body>
</html>
