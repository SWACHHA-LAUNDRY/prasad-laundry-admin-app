<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Item;
use App\Models\Rate;
use App\Models\RateAuditLog;
use App\Models\Service;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MasterController extends Controller
{
    public function units()
    {
        return view('admin.masters.units', ['units' => Unit::orderBy('code')->get()]);
    }

    public function storeUnit(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|max:20|unique:units,code',
            'name' => 'required|string|max:80',
            'allows_decimal' => 'nullable|boolean',
        ]);
        Unit::create($data + ['allows_decimal' => $request->boolean('allows_decimal'), 'is_active' => true]);

        return back()->with('success', 'Unit saved');
    }

    public function items()
    {
        return view('admin.masters.items', [
            'items' => Item::with('unit')->orderBy('name')->get(),
            'units' => Unit::where('is_active', true)->get(),
        ]);
    }

    public function storeItem(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|unique:items,code',
            'name' => 'required|string',
            'category' => 'nullable|string',
            'unit_id' => 'required|exists:units,id',
        ]);
        Item::create($data + ['is_active' => true]);

        return back()->with('success', 'Item saved');
    }

    public function services()
    {
        return view('admin.masters.services', ['services' => Service::orderBy('name')->get()]);
    }

    public function storeService(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|unique:services,code',
            'name' => 'required|string',
            'tat_hours' => 'required|integer|min:1',
        ]);
        Service::create($data + ['is_active' => true]);

        return back()->with('success', 'Service saved');
    }

    public function rates()
    {
        return view('admin.masters.rates', [
            'rates' => Rate::with(['item', 'service', 'unit'])->latest()->get(),
            'items' => Item::where('is_active', true)->get(),
            'services' => Service::where('is_active', true)->get(),
            'units' => Unit::where('is_active', true)->get(),
        ]);
    }

    public function storeRate(Request $request)
    {
        $data = $request->validate([
            'item_id' => 'required|exists:items,id',
            'service_id' => 'required|exists:services,id',
            'client_type' => 'required|in:retail,commercial',
            'unit_id' => 'required|exists:units,id',
            'base_price' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $effectiveFrom = app(\App\Services\RateBook::class)->today();
        $rate = Rate::query()->updateOrCreate(
            [
                'item_id' => $data['item_id'],
                'service_id' => $data['service_id'],
                'client_type' => $data['client_type'],
                'unit_id' => $data['unit_id'],
                'effective_from' => $effectiveFrom,
            ],
            ['base_price' => $data['base_price'], 'is_active' => true]
        );

        RateAuditLog::create([
            'rate_id' => $rate->id,
            'old_price' => $rate->wasRecentlyCreated ? null : $rate->getOriginal('base_price'),
            'new_price' => $data['base_price'],
            'changed_by_user_id' => $request->user()->id,
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('success', 'Rate saved with audit');
    }

    public function clients()
    {
        return view('admin.masters.clients', [
            'clients' => Client::with('user')->latest()->get(),
        ]);
    }

    public function storeClient(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string',
            'client_type' => 'required|in:retail,commercial',
            'company_name' => 'nullable|string',
            'gstin' => 'nullable|string',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make('password'),
            'role' => 'client',
        ]);

        Client::create([
            'user_id' => $user->id,
            'client_type' => $data['client_type'],
            'company_name' => $data['company_name'] ?? null,
            'gstin' => $data['gstin'] ?? null,
        ]);

        return back()->with('success', 'Client created (default password: password)');
    }
}
