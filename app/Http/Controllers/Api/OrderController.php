<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PlantQueueLog;
use App\Models\Service;
use App\Services\CouponOffer;
use App\Services\RateBook;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Order::query()->with(['items.item', 'items.service', 'address', 'client.user']);

        if ($user->role === 'client') {
            $clientId = optional($user->clientProfile)->id;
            $query->where('client_id', $clientId);
        } elseif ($user->role === 'rider') {
            $query->where('rider_id', $user->id);
        }

        return response()->json($query->latest()->paginate(20));
    }

    public function show(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);
        if ($order->invoice && $order->payment_status !== 'paid') {
            app(\App\Services\InvoiceDocument::class)->syncOrder($order);
            $order->refresh();
        }

        return response()->json($order->load(['items.item', 'items.service', 'address', 'invoice', 'payments', 'client.user', 'rider', 'tags']));
    }

    public function quoteCoupon(Request $request)
    {
        $client = $request->user()?->clientProfile;
        abort_unless($client, 403, 'Client profile required');
        $data = $request->validate([
            'coupon_code' => 'required|string|max:40',
            'subtotal' => 'required|numeric|min:0',
        ]);

        return response()->json(app(CouponOffer::class)->quote($data['coupon_code'], $client, (float) $data['subtotal']));
    }

    public function autoCoupon(Request $request)
    {
        $client = $request->user()?->clientProfile;
        abort_unless($client, 403, 'Client profile required');
        $data = $request->validate([
            'subtotal' => 'required|numeric|min:0',
        ]);

        return response()->json([
            'data' => app(CouponOffer::class)->autoQuote($client, (float) $data['subtotal']),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $client = $user->clientProfile;
        abort_unless($client, 403, 'Client profile required');

        $data = $request->validate([
            'booking_mode' => 'required|in:direct,itemized',
            'address_id' => 'nullable|exists:client_addresses,id',
            'pickup_slot' => 'nullable|date',
            'approx_quantity' => 'nullable|string|max:120',
            'care_instructions' => 'nullable|string',
            'identification_tag' => 'nullable|string|max:80',
            'payment_mode' => 'nullable|string',
            'items' => 'nullable|array',
            'items.*.item_id' => 'required_with:items|exists:items,id',
            'items.*.service_id' => 'required_with:items|exists:services,id',
            'items.*.quantity' => 'required_with:items|numeric|min:0.01',
            'coupon_code' => 'nullable|string|max:40',
        ]);

        $couponCode = strtoupper(trim((string) ($data['coupon_code'] ?? '')));
        if ($couponCode !== '') {
            app(CouponOffer::class)->assertAvailable($couponCode, $client);
        }

        $order = DB::transaction(function () use ($data, $client, $couponCode) {
            $subtotal = 0;
            $lines = [];
            $rates = app(RateBook::class);
            $clientType = $client->client_type ?: 'retail';

            if (($data['booking_mode'] ?? 'direct') === 'itemized' && !empty($data['items'])) {
                foreach ($data['items'] as $line) {
                    $service = Service::query()->find($line['service_id']);
                    abort_unless($rates->offered($service, $clientType), 422, 'This service is not available for this client.');
                    $rate = $rates->rateFor((int) $line['item_id'], (int) $line['service_id'], $clientType, $rates->today());
                    abort_unless($rate, 422, 'No price is set for this item and service.');

                    $unitPrice = $rate->base_price;
                    $total = round($unitPrice * $line['quantity'], 2);
                    $subtotal += $total;
                    $lines[] = [
                        'item_id' => $line['item_id'],
                        'service_id' => $line['service_id'],
                        'unit_id' => $rate?->unit_id,
                        'quantity' => $line['quantity'],
                        'unit_price' => $unitPrice,
                        'total_price' => $total,
                    ];
                }
            }

            $order = Order::create([
                'order_number' => 'ORD-' . now()->format('ymd') . '-' . Str::upper(Str::random(4)),
                'client_id' => $client->id,
                'rider_id' => null,
                'address_id' => $data['address_id'] ?? null,
                'status' => 'ORDER_PLACED',
                'booking_mode' => $data['booking_mode'],
                'pickup_slot' => $data['pickup_slot'] ?? null,
                'approx_quantity' => $data['approx_quantity'] ?? null,
                'care_instructions' => $data['care_instructions'] ?? null,
                'identification_tag' => $data['identification_tag'] ?? null,
                'subtotal' => $subtotal,
                'tax_amount' => 0,
                'gst_rate' => \App\Services\GstRate::current(),
                'gst_inclusive' => \App\Services\GstRate::currentInclusive(),
                'total_amount' => 0,
                'payment_status' => 'pending',
                'payment_mode' => $data['payment_mode'] ?? 'COD',
                'coupon_code' => $couponCode !== '' ? $couponCode : null,
                'discount_amount' => 0,
            ]);

            foreach ($lines as $line) {
                $order->items()->create($line);
            }

            if ($subtotal > 0) {
                $discount = 0.0;
                $clientDiscount = $client->discountPercent() > 0
                    ? round($subtotal * ($client->discountPercent() / 100), 2)
                    : 0.0;
                $couponDiscount = 0.0;
                if ($couponCode !== '') {
                    $quote = app(CouponOffer::class)->quote($couponCode, $client, $subtotal, $order->id);
                    $couponDiscount = (float) $quote['discount_amount'];
                }
                if ($clientDiscount > $couponDiscount) {
                    $couponCode = '';
                    $discount = $clientDiscount;
                    $order->coupon_code = null;
                    $order->discount_amount = $discount;
                    $order->save();
                } elseif ($couponCode !== '') {
                    $order = app(CouponOffer::class)->applyToOrder($order->fresh(['client']), true);
                    $discount = round((float) $order->discount_amount, 2);
                }
                $amount = round(max(0, $subtotal - $discount), 2);
                $split = \App\Services\GstRate::compute($amount, \App\Services\GstRate::current(), \App\Services\GstRate::currentInclusive());
                $order->discount_amount = $discount;
                $order->gst_rate = $split['rate'];
                $order->gst_inclusive = $split['inclusive'];
                $order->tax_amount = $split['tax'];
                $order->total_amount = $split['total'];
                $order->save();
            }

            return $order->fresh(['items.item', 'items.service', 'address', 'client']);
        });

        return response()->json([
            'order' => $order,
            'totals_label' => Money::format($order->total_amount),
        ], 201);
    }

    public function updateStatus(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => 'required|string',
            'queue' => 'nullable|string',
            'notes' => 'nullable|string',
            'weight_photo_url' => 'nullable|url|max:2048',
            'piece_count' => 'nullable|integer|min:1|max:200',
        ]);

        abort_unless(in_array($data['status'], Order::STATUSES, true), 422, 'Invalid status');
        $this->authorizeOrder($request, $order);
        if ($request->user()->role === 'rider') {
            abort_unless(
                \App\Models\RiderShift::query()->where('rider_id', $request->user()->id)->whereNull('ended_at')->exists(),
                422,
                'Start your run before collecting or delivering.',
            );
        }
        $this->assertRiderStatusMove($request, $order, $data['status']);

        $from = $order->status;
        if ($data['status'] !== $from) {
            app(\App\Services\PlantFlow::class)->assertMove($order, $data['status']);
        }
        $order->status = $data['status'];

        if (! empty($data['piece_count'])) {
            app(\App\Services\OrderTagService::class)->confirmPieces(
                $order,
                (int) $data['piece_count'],
                $request->user(),
                $request->user()->role === 'rider' ? 'rider' : 'admin',
            );
            $order->refresh();
        }
        if (!empty($data['weight_photo_url'])) {
            $order->weight_photo_url = $data['weight_photo_url'];
        }

        if ($data['status'] === 'PACKED_AND_INVOICED') {
            app(\App\Services\InvoiceDocument::class)->issue($order, 'Invoice generated');
            $order->refresh();
        }

        $order->save();

        PlantQueueLog::create([
            'order_id' => $order->id,
            'queue' => $data['queue'] ?? null,
            'from_status' => $from,
            'to_status' => $order->status,
            'changed_by' => $request->user()->id,
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json($order->fresh()->load(['invoice', 'items']));
    }

    protected function assertRiderStatusMove(Request $request, Order $order, string $to): void
    {
        if ($request->user()->role !== 'rider' || $to === $order->status) {
            return;
        }

        if ($to === 'OUT_FOR_DELIVERY') {
            abort(422, 'Laundry dispatches the order. Confirm the pieces at the laundry before delivery.');
        }
        if ($to === 'DELIVERED') {
            abort_unless($order->laundry_collected_at, 422, 'Confirm the pieces collected from the laundry before marking delivered.');
        }
        if ($to === 'RECEIVED_AT_FACILITY') {
            abort(422, 'Hand the collected order over at the laundry and confirm the pieces.');
        }
    }

    protected function authorizeOrder(Request $request, Order $order): void
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return;
        }
        if ($user->role === 'client' && optional($user->clientProfile)->id === $order->client_id) {
            return;
        }
        if ($user->role === 'rider' && $order->rider_id === $user->id) {
            return;
        }
        abort(403);
    }
}
