<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RiderCashSettlement;
use Illuminate\Http\Request;

class RiderController extends Controller
{
    public function runSheet(Request $request)
    {
        $rider = $request->user();
        abort_unless($rider->role === 'rider' || $rider->isAdmin(), 403);

        $riderId = $rider->role === 'rider' ? $rider->id : $request->integer('rider_id', $rider->id);

        $orders = Order::query()
            ->with(['client.user', 'address', 'items'])
            ->where('rider_id', $riderId)
            ->whereIn('status', [
                'RIDER_ASSIGNED', 'OUT_FOR_PICKUP', 'PICKED_UP',
                'PACKED_AND_INVOICED', 'OUT_FOR_DELIVERY',
            ])
            ->orderBy('pickup_slot')
            ->get()
            ->map(function (Order $order) {
                $type = in_array($order->status, ['PACKED_AND_INVOICED', 'OUT_FOR_DELIVERY'], true)
                    ? 'DELIVERY'
                    : 'PICKUP';

                return [
                    'id' => $order->id,
                    'type' => $type,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'total_amount' => $order->total_amount,
                    'approx_quantity' => $order->approx_quantity,
                    'confirmed_piece_count' => $order->confirmed_piece_count,
                    'client_code' => $order->client?->client_code,
                    'customer' => optional($order->client?->user)->name,
                    'phone' => optional($order->client?->user)->phone,
                    'address' => $order->address,
                    'maps_url' => $order->address
                        ? 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($order->address->address_line)
                        : null,
                ];
            });

        return response()->json(['tasks' => $orders]);
    }

    public function confirmPickup(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'rider', 403);
        abort_unless($order->rider_id === $request->user()->id, 403);

        $data = $request->validate([
            'piece_count' => 'nullable|integer|min:1|max:200',
            'notes' => 'nullable|string|max:500',
        ]);

        $from = $order->status;
        $order->status = 'PICKED_UP';
        $order->save();

        if (! empty($data['piece_count'])) {
            app(\App\Services\OrderTagService::class)->confirmPieces(
                $order,
                (int) $data['piece_count'],
                $request->user(),
                'rider',
            );
        }

        \App\Models\PlantQueueLog::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => 'PICKED_UP',
            'changed_by' => $request->user()->id,
            'notes' => $data['notes'] ?? (! empty($data['piece_count']) ? 'Rider confirmed '.$data['piece_count'].' pieces' : 'Picked up without piece count'),
        ]);

        return response()->json([
            'order' => $order->fresh(['client.user', 'tags']),
            'message' => ! empty($data['piece_count'])
                ? 'Pickup saved with '.$data['piece_count'].' pieces'
                : 'Pickup saved. Admin can confirm pieces at the shop.',
        ]);
    }

    public function collectPayment(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'rider', 403);
        abort_unless($order->rider_id === $request->user()->id, 403);

        $data = $request->validate([
            'payment_method' => 'required|in:CASH,UPI_QR,BANK_TRANSFER',
            'amount' => 'required|numeric|min:0.01',
            'transaction_reference' => 'nullable|string',
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'client_id' => $order->client_id,
            'amount' => $data['amount'],
            'payment_method' => $data['payment_method'],
            'transaction_reference' => $data['transaction_reference'] ?? null,
            'collected_by_rider_id' => $request->user()->id,
            'status' => $data['payment_method'] === 'BANK_TRANSFER' ? 'pending_clearance' : 'captured',
        ]);

        if ($payment->status === 'captured') {
            $order->update([
                'payment_status' => 'paid',
                'payment_mode' => $data['payment_method'],
            ]);
        }

        return response()->json(['payment' => $payment, 'order' => $order->fresh()]);
    }

    public function settleCash(Request $request)
    {
        $data = $request->validate([
            'rider_id' => 'required|exists:users,id',
            'collected_amount' => 'required|numeric',
            'deposited_amount' => 'required|numeric',
        ]);

        $settlement = RiderCashSettlement::create([
            'rider_id' => $data['rider_id'],
            'collected_amount' => $data['collected_amount'],
            'deposited_amount' => $data['deposited_amount'],
            'discrepancy' => round($data['collected_amount'] - $data['deposited_amount'], 2),
            'verified_by_admin_id' => $request->user()->id,
            'status' => 'confirmed',
            'settled_at' => now(),
        ]);

        return response()->json($settlement, 201);
    }
}
