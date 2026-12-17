<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClientLedger;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PlantQueueLog;
use Illuminate\Http\Request;

class PlantController extends Controller
{
    public function index()
    {
        $queues = [
            'washing' => Order::with('client.user')->whereIn('status', ['RECEIVED_AT_FACILITY', 'IN_PROCESSING'])->get(),
            'dry_cleaning' => Order::with('client.user')->where('status', 'IN_PROCESSING')->get(),
            'ironing' => Order::with('client.user')->where('status', 'IN_PROCESSING')->get(),
            'packing' => Order::with('client.user')->whereIn('status', ['IN_PROCESSING', 'RECEIVED_AT_FACILITY'])->get(),
        ];

        return view('admin.plant.index', compact('queues'));
    }

    public function move(Request $request, Order $order)
    {
        $data = $request->validate([
            'to_status' => 'required|string',
            'queue' => 'nullable|string',
            'weight_photo_url' => 'nullable|url|max:2048',
        ]);

        $from = $order->status;
        $order->status = $data['to_status'];
        if (!empty($data['weight_photo_url'])) {
            $order->weight_photo_url = $data['weight_photo_url'];
        }
        $order->save();

        if ($order->status === 'PACKED_AND_INVOICED' && !$order->invoice) {
            Invoice::create([
                'order_id' => $order->id,
                'invoice_number' => 'INV-' . $order->order_number,
                'taxable_amount' => $order->subtotal,
                'cgst_amount' => round($order->subtotal * 0.09, 2),
                'sgst_amount' => round($order->subtotal * 0.09, 2),
                'igst_amount' => 0,
                'total_amount' => $order->total_amount,
            ]);
            $bal = ClientLedger::where('client_id', $order->client_id)->latest('id')->value('balance') ?? 0;
            ClientLedger::create([
                'client_id' => $order->client_id,
                'order_id' => $order->id,
                'transaction_type' => 'debit',
                'amount' => $order->total_amount,
                'balance' => $bal + $order->total_amount,
                'notes' => 'Packed & invoiced',
            ]);
        }

        PlantQueueLog::create([
            'order_id' => $order->id,
            'queue' => $data['queue'] ?? null,
            'from_status' => $from,
            'to_status' => $order->status,
            'changed_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Queue updated');
    }
}
