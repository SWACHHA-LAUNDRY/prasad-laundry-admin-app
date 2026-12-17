<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PlantQueueLog;
use App\Models\User;
use Illuminate\Http\Request;

class OrderAdminController extends Controller
{
    public function index()
    {
        return view('admin.orders.index', [
            'orders' => Order::with(['client.user', 'rider'])->latest()->paginate(30),
            'riders' => User::where('role', 'rider')->where('is_active', true)->get(),
            'statuses' => Order::STATUSES,
        ]);
    }

    public function update(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => 'nullable|string',
            'rider_id' => 'nullable|exists:users,id',
        ]);

        $from = $order->status;
        if (!empty($data['status'])) {
            $order->status = $data['status'];
        }
        if (array_key_exists('rider_id', $data)) {
            $order->rider_id = $data['rider_id'];
            if ($data['rider_id'] && $order->status === 'ORDER_PLACED') {
                $order->status = 'RIDER_ASSIGNED';
            }
        }
        $order->save();

        if ($from !== $order->status) {
            PlantQueueLog::create([
                'order_id' => $order->id,
                'from_status' => $from,
                'to_status' => $order->status,
                'changed_by' => $request->user()->id,
            ]);
        }

        return back()->with('success', 'Order updated');
    }
}
