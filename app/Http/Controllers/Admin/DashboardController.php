<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Order;
use App\Support\Money;

class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', [
            'ordersToday' => Order::query()->whereDate('created_at', today())->count(),
            'ordersOpen' => Order::query()->whereNotIn('status', ['DELIVERED'])->count(),
            'clients' => Client::query()->count(),
            'employees' => Employee::query()->where('is_active', true)->count(),
            'revenueToday' => Money::format(Order::query()->whereDate('created_at', today())->sum('total_amount')),
        ]);
    }
}
