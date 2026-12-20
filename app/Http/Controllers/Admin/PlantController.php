<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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

        if ($order->status === 'PACKED_AND_INVOICED') {
            app(\App\Services\InvoiceDocument::class)->issue($order);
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
