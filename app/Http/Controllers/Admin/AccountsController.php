<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClientLedger;
use App\Models\Invoice;
use App\Models\RiderCashSettlement;
use App\Models\User;
use Illuminate\Http\Request;

class AccountsController extends Controller
{
    public function index()
    {
        return view('admin.accounts.index', [
            'ledgers' => ClientLedger::with('client.user')->latest()->limit(100)->get(),
            'invoices' => Invoice::with('order')->latest()->limit(50)->get(),
        ]);
    }

    public function riderSettlements()
    {
        return view('admin.accounts.rider_settlements', [
            'settlements' => RiderCashSettlement::latest()->get(),
            'riders' => User::where('role', 'rider')->get(),
        ]);
    }

    public function storeSettlement(Request $request)
    {
        $data = $request->validate([
            'rider_id' => 'required|exists:users,id',
            'collected_amount' => 'required|numeric',
            'deposited_amount' => 'required|numeric',
        ]);

        RiderCashSettlement::create([
            'rider_id' => $data['rider_id'],
            'collected_amount' => $data['collected_amount'],
            'deposited_amount' => $data['deposited_amount'],
            'discrepancy' => round($data['collected_amount'] - $data['deposited_amount'], 2),
            'verified_by_admin_id' => $request->user()->id,
            'status' => 'confirmed',
            'settled_at' => now(),
        ]);

        return back()->with('success', 'Settlement confirmed');
    }
}
