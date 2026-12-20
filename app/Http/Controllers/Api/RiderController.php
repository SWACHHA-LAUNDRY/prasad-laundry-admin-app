<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientAddress;
use App\Models\ClientLedger;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PlantQueueLog;
use App\Models\RiderCashSettlement;
use App\Models\RiderLocation;
use App\Models\RiderShift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RiderController extends Controller
{
    public function runSheet(Request $request)
    {
        $rider = $request->user();
        abort_unless($rider->role === 'rider' || $rider->isAdmin(), 403);

        $riderId = $rider->role === 'rider' ? $rider->id : $request->integer('rider_id', $rider->id);
        $today = now('Asia/Kolkata')->toDateString();
        $date = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
        ])['date'] ?? $today;

        $orders = Order::query()
            ->with(['client.user', 'address', 'items.item', 'items.service', 'tags', 'invoice'])
            ->where('rider_id', $riderId)
            ->where(function ($query) {
                $query->whereIn('status', [
                    'RIDER_ASSIGNED', 'OUT_FOR_PICKUP', 'PICKED_UP',
                    'PACKED_AND_INVOICED', 'OUT_FOR_DELIVERY',
                    'RECEIVED_AT_FACILITY', 'DELIVERED',
                ]);
            })
            ->orderBy('pickup_slot')
            ->get()
            ->filter(fn (Order $order) => $this->includeOnRideDate($order, $date, $today))
            ->values()
            ->map(fn (Order $order) => $this->taskPayload($order));

        $shift = RiderShift::query()
            ->where('rider_id', $riderId)
            ->whereNull('ended_at')
            ->latest('id')
            ->first()
            ?? RiderShift::query()
                ->where('rider_id', $riderId)
                ->latest('id')
                ->first();

        return response()->json([
            'tasks' => $orders,
            'summary' => $this->runSummary($orders),
            'shift' => $this->shiftPayload($shift),
            'date' => $date,
            'today' => $today,
            'is_today' => $date === $today,
            'active_pickup' => $orders->contains(fn (array $task) => $task['type'] === 'PICKUP' && in_array($task['status'], ['RIDER_ASSIGNED', 'OUT_FOR_PICKUP'], true)),
            'pending_handover' => Order::query()->where('rider_id', $riderId)->where('status', 'PICKED_UP')->count(),
            'pending_laundry' => Order::query()->where('rider_id', $riderId)->where('status', 'OUT_FOR_DELIVERY')->whereNull('laundry_collected_at')->count(),
        ]);
    }

    public function startShift(Request $request)
    {
        $rider = $request->user();
        abort_unless($rider->role === 'rider', 403);

        $data = $request->validate([
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'laundry' => 'nullable|array',
            'laundry.*.order_id' => 'required_with:laundry|integer|exists:orders,id',
            'laundry.*.piece_count' => 'required_with:laundry|integer|min:1|max:200',
        ]);

        abort_if($this->openShift($rider->id), 422, 'This run is already started.');

        $shift = DB::transaction(function () use ($rider, $data) {
            $pending = Order::query()
                ->where('rider_id', $rider->id)
                ->where('status', 'OUT_FOR_DELIVERY')
                ->whereNull('laundry_collected_at')
                ->lockForUpdate()
                ->get();

            $counts = collect($data['laundry'] ?? [])->keyBy('order_id');
            foreach ($pending as $order) {
                $row = $counts->get($order->id);
                abort_unless($row, 422, 'Confirm every laundry pickup before starting the run.');
                $this->confirmLaundryPieces($order, (int) $row['piece_count'], $rider->id, 'Confirmed at run start.');
            }

            return RiderShift::create([
                'rider_id' => $rider->id,
                'started_at' => now(),
                'start_lat' => $data['lat'] ?? null,
                'start_lng' => $data['lng'] ?? null,
            ]);
        });

        return response()->json([
            'shift' => $this->shiftPayload($shift),
            'message' => 'Run started.',
        ]);
    }

    public function endShift(Request $request)
    {
        $rider = $request->user();
        abort_unless($rider->role === 'rider', 403);

        $data = $request->validate([
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ]);

        $shift = $this->openShift($rider->id);
        abort_unless($shift, 422, 'Start the run before ending it.');

        $pendingHandover = Order::query()
            ->where('rider_id', $rider->id)
            ->where('status', 'PICKED_UP')
            ->count();
        abort_if($pendingHandover > 0, 422, 'Hand leftover pickups to laundry before ending the run.');

        $shift->ended_at = now();
        $shift->end_lat = $data['lat'] ?? null;
        $shift->end_lng = $data['lng'] ?? null;
        $shift->save();

        return response()->json([
            'shift' => $this->shiftPayload($shift),
            'message' => 'Run ended.',
        ]);
    }

    public function pinOrderLocation(Request $request, Order $order)
    {
        $rider = $request->user();
        abort_unless($rider->role === 'rider', 403);
        abort_unless($order->rider_id === $rider->id, 403);
        $this->requireOpenShift($rider->id);

        $data = $request->validate([
            'keep_original' => 'nullable|boolean',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ]);

        if (! empty($data['keep_original'])) {
            return response()->json([
                'order' => $this->taskPayload($order->fresh(['client.user', 'address', 'items.item', 'items.service', 'tags', 'invoice'])),
                'message' => 'Original location kept.',
            ]);
        }

        abort_unless(isset($data['lat'], $data['lng']), 422, 'Current location is not available. Original address kept.');

        $address = $order->address;
        if (! $address) {
            $address = ClientAddress::create([
                'client_id' => $order->client_id,
                'label' => 'Rider pin',
                'address_line' => 'Pinned by rider',
                'latitude' => $data['lat'],
                'longitude' => $data['lng'],
            ]);
            $order->address_id = $address->id;
            $order->save();
        } else {
            $address->latitude = $data['lat'];
            $address->longitude = $data['lng'];
            $address->save();
        }

        return response()->json([
            'order' => $this->taskPayload($order->fresh(['client.user', 'address', 'items.item', 'items.service', 'tags', 'invoice'])),
            'message' => 'Location updated.',
        ]);
    }

    public function availablePickups(Request $request)
    {
        $rider = $request->user();
        abort_unless($rider->role === 'rider' || $rider->isAdmin(), 403);

        $data = $request->validate([
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'accuracy' => 'nullable|numeric|min:0',
            'radius_km' => 'nullable|numeric|min:1|max:50',
        ]);

        $lat = isset($data['lat']) ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) ? (float) $data['lng'] : null;
        $accuracy = isset($data['accuracy']) ? (float) $data['accuracy'] : null;

        if ($lat === null || $lng === null) {
            $last = RiderLocation::query()->where('rider_id', $rider->id)->latest('recorded_at')->first();
            $lat = $last?->lat;
            $lng = $last?->lng;
            $accuracy = $last?->accuracy !== null ? (float) $last->accuracy : null;
        }

        $radius = (float) ($data['radius_km'] ?? 50);
        $reliable = $accuracy === null || $accuracy <= 1000;
        $hasFix = $lat !== null && $lng !== null && $reliable;
        $activePickup = $this->hasActivePickup($rider->id);

        $orders = Order::query()
            ->with(['client.user', 'address', 'items.item', 'items.service'])
            ->where('status', 'ORDER_PLACED')
            ->whereNull('rider_id')
            ->latest()
            ->get()
            ->map(function (Order $order) use ($lat, $lng, $hasFix, $radius) {
                $payload = $this->taskPayload($order, 'OPEN');
                $orderLat = $order->address?->latitude !== null ? (float) $order->address->latitude : null;
                $orderLng = $order->address?->longitude !== null ? (float) $order->address->longitude : null;
                $distance = ($hasFix && $orderLat !== null && $orderLng !== null)
                    ? $this->distanceKm((float) $lat, (float) $lng, $orderLat, $orderLng)
                    : null;
                $payload['distance_km'] = $distance !== null ? round($distance, 1) : null;
                $payload['within_radius'] = $distance === null ? true : $distance <= $radius;

                return $payload;
            })
            ->filter(fn (array $order) => $order['within_radius'])
            ->sortBy(fn (array $order) => $order['distance_km'] ?? 999)
            ->values();

        return response()->json([
            'orders' => $orders,
            'radius_km' => $radius,
            'radius_applied' => $hasFix,
            'can_claim' => ! $activePickup,
            'active_pickup' => $activePickup,
        ]);
    }

    public function claimPickup(Request $request, Order $order)
    {
        $rider = $request->user();
        abort_unless($rider->role === 'rider', 403);
        $this->requireOpenShift($rider->id);

        $claimed = DB::transaction(function () use ($rider, $order) {
            abort_if($this->hasActivePickup($rider->id), 422, 'Collect the current pickup before adding another.');

            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($locked->status === 'ORDER_PLACED' && ! $locked->rider_id, 422, 'This order is no longer open for pickup.');

            $locked->rider_id = $rider->id;
            $locked->status = 'RIDER_ASSIGNED';
            $locked->save();

            PlantQueueLog::create([
                'order_id' => $locked->id,
                'from_status' => 'ORDER_PLACED',
                'to_status' => 'RIDER_ASSIGNED',
                'changed_by' => $rider->id,
                'notes' => 'Rider claimed nearby pickup',
            ]);

            return $locked->fresh(['client.user', 'address', 'items.item', 'items.service']);
        });

        return response()->json([
            'order' => $this->taskPayload($claimed),
            'message' => 'Pickup added. Collect this order next.',
        ]);
    }

    public function confirmPickup(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'rider', 403);
        abort_unless($order->rider_id === $request->user()->id, 403);
        $this->requireOpenShift($request->user()->id);
        abort_unless(in_array($order->status, ['RIDER_ASSIGNED', 'OUT_FOR_PICKUP'], true), 422, 'This order is not waiting for pickup.');

        $data = $request->validate([
            'piece_count' => 'nullable|integer|min:1|max:200',
            'collection_mode' => 'nullable|in:counted,bunch',
            'identification_tag' => 'nullable|string|max:80',
            'collection_notes' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500',
            'items' => 'nullable|array|max:30',
            'items.*.name' => 'required_with:items|string|max:80',
            'items.*.quantity' => 'required_with:items|integer|min:1|max:200',
            'items.*.note' => 'nullable|string|max:120',
        ]);

        $mode = $data['collection_mode'] ?? (! empty($data['piece_count']) ? 'counted' : 'bunch');
        if ($mode === 'counted') {
            abort_unless(! empty($data['piece_count']), 422, 'Enter the piece count, or collect the bunch and let the laundry measure.');
        }

        $from = $order->status;
        $order->status = 'PICKED_UP';
        $order->collection_mode = $mode;
        if (array_key_exists('identification_tag', $data) && $data['identification_tag'] !== null && $data['identification_tag'] !== '') {
            $order->identification_tag = $data['identification_tag'];
        }
        $order->collection_notes = $data['collection_notes'] ?? $data['notes'] ?? $order->collection_notes;
        $order->collection_items = $data['items'] ?? $order->collection_items;
        $order->save();

        if ($mode === 'counted' && ! empty($data['piece_count'])) {
            app(\App\Services\OrderTagService::class)->confirmPieces(
                $order,
                (int) $data['piece_count'],
                $request->user(),
                'rider',
            );
        }

        PlantQueueLog::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => 'PICKED_UP',
            'changed_by' => $request->user()->id,
            'notes' => $mode === 'counted'
                ? 'Rider confirmed '.((int) $data['piece_count']).' pieces'
                : 'Collected as a bunch. Laundry will measure.',
        ]);

        return response()->json([
            'order' => $order->fresh(['client.user', 'tags', 'items.item']),
            'message' => $mode === 'counted'
                ? 'Pickup saved with '.$data['piece_count'].' pieces'
                : 'Bunch collected. Laundry will measure the pieces.',
        ]);
    }

    public function handoverToLaundry(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'rider', 403);
        abort_unless($order->rider_id === $request->user()->id, 403);
        $this->requireOpenShift($request->user()->id);
        abort_unless($order->status === 'PICKED_UP', 422, 'This order is not waiting to be handed over.');

        $data = $request->validate([
            'piece_count' => 'nullable|integer|min:1|max:200',
            'notes' => 'nullable|string|max:500',
            'collection_notes' => 'nullable|string|max:500',
            'identification_tag' => 'nullable|string|max:80',
            'items' => 'nullable|array|max:30',
            'items.*.name' => 'required_with:items|string|max:80',
            'items.*.quantity' => 'required_with:items|integer|min:1|max:200',
        ]);

        if (! empty($data['items'])) {
            $order->collection_items = $data['items'];
        }
        if (! empty($data['collection_notes'])) {
            $order->collection_notes = $data['collection_notes'];
        }
        if (! empty($data['identification_tag'])) {
            $order->identification_tag = $data['identification_tag'];
        }

        $expected = (int) ($order->confirmed_piece_count ?: 0);
        $count = isset($data['piece_count']) ? (int) $data['piece_count'] : 0;
        if ($expected > 0) {
            $count = $count ?: $expected;
            abort_unless($count === $expected, 422, 'Count '.$count.' pieces, laundry expects '.$expected.'. Check the bag before handing over.');
        } elseif ($count > 0) {
            app(\App\Services\OrderTagService::class)->confirmPieces($order, $count, $request->user(), 'rider');
            $order->refresh();
        }

        $from = $order->status;
        $order->laundry_handed_at = now();
        $order->laundry_handed_pieces = $count ?: null;
        $order->status = 'RECEIVED_AT_FACILITY';
        $order->save();

        PlantQueueLog::create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => 'RECEIVED_AT_FACILITY',
            'changed_by' => $request->user()->id,
            'notes' => trim('Rider handed over '.($count ? $count.' pieces' : 'a bunch').' to laundry. '.($data['notes'] ?? '')),
        ]);

        return response()->json([
            'order' => $order->fresh(['client.user', 'tags', 'items.item']),
            'message' => 'Handed over to laundry.',
        ]);
    }

    public function collectFromLaundry(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'rider', 403);
        abort_unless($order->rider_id === $request->user()->id, 403);

        $data = $request->validate([
            'piece_count' => 'required|integer|min:1|max:200',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->confirmLaundryPieces($order, (int) $data['piece_count'], $request->user()->id, $data['notes'] ?? null);

        return response()->json([
            'order' => $order->fresh(['client.user', 'tags', 'items.item']),
            'message' => 'Pieces confirmed. You can start delivery.',
        ]);
    }

    public function collectPayment(Request $request, Order $order)
    {
        abort_unless($request->user()->role === 'rider', 403);
        abort_unless($order->rider_id === $request->user()->id, 403);
        $this->requireOpenShift($request->user()->id);
        if ($order->invoice && $order->payment_status !== 'paid') {
            app(\App\Services\InvoiceDocument::class)->syncOrder($order);
            $order->refresh();
        }

        $data = $request->validate([
            'payment_method' => 'required|in:CASH,UPI_QR,BANK_TRANSFER',
            'amount' => 'required|numeric|min:0.01',
            'transaction_reference' => 'nullable|string',
        ]);

        $payment = DB::transaction(function () use ($order, $data, $request) {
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
                $this->creditClientLedger($order, (float) $data['amount'], $data['payment_method']);
            }

            return $payment;
        });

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

    private function creditClientLedger(Order $order, float $amount, string $paymentMode): void
    {
        $already = ClientLedger::query()
            ->where('order_id', $order->id)
            ->where('transaction_type', 'credit')
            ->exists();
        if ($already) {
            return;
        }

        $lastBalance = ClientLedger::query()->where('client_id', $order->client_id)->latest('id')->value('balance') ?? 0;
        ClientLedger::create([
            'client_id' => $order->client_id,
            'order_id' => $order->id,
            'transaction_type' => 'credit',
            'amount' => $amount,
            'payment_mode' => $paymentMode,
            'balance' => max(0, $lastBalance - $amount),
            'notes' => 'Payment received',
        ]);
    }

    private function hasActivePickup(int $riderId): bool
    {
        return Order::query()
            ->where('rider_id', $riderId)
            ->whereIn('status', ['RIDER_ASSIGNED', 'OUT_FOR_PICKUP'])
            ->exists();
    }

    /** @return array<string, mixed> */
    private function taskPayload(Order $order, ?string $forcedType = null): array
    {
        if ($order->invoice && $order->payment_status !== 'paid') {
            app(\App\Services\InvoiceDocument::class)->syncOrder($order);
            $order->refresh()->load(['invoice', 'items.item', 'items.service', 'client.user', 'address']);
        }
        $type = $forcedType ?? (in_array($order->status, ['PACKED_AND_INVOICED', 'OUT_FOR_DELIVERY', 'DELIVERED'], true) ? 'DELIVERY' : 'PICKUP');
        $items = $order->items->map(function ($item) {
            $name = $item->item?->name ?: 'Garment';
            $service = $item->service?->name;

            return [
                'name' => $name,
                'quantity' => (float) $item->quantity,
                'service' => $service,
                'label' => trim($name.($service ? ' · '.$service : '').' × '.(0 + $item->quantity)),
            ];
        })->values();

        return [
            'id' => $order->id,
            'type' => $type,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'booking_mode' => $order->booking_mode,
            'client_type' => $order->client?->client_type ?: 'retail',
            'payment_status' => $order->payment_status,
            'has_invoice' => (bool) $order->invoice,
            'invoice_number' => $order->invoice?->invoice_number,
            'total_amount' => $order->total_amount,
            'approx_quantity' => $order->approx_quantity,
            'confirmed_piece_count' => $order->confirmed_piece_count,
            'expected_pieces' => $this->expectedPieces($order),
            'identification_tag' => $order->identification_tag,
            'collection_mode' => $order->collection_mode,
            'collection_notes' => $order->collection_notes,
            'collection_items' => $order->collection_items ?: [],
            'laundry_collected_at' => optional($order->laundry_collected_at)?->toIso8601String(),
            'laundry_collected_pieces' => $order->laundry_collected_pieces,
            'laundry_handed_at' => optional($order->laundry_handed_at)?->toIso8601String(),
            'laundry_handed_pieces' => $order->laundry_handed_pieces,
            'care_instructions' => $order->care_instructions,
            'items' => $items,
            'tags' => $order->relationLoaded('tags')
                ? $order->tags->map(fn ($tag) => [
                    'tag_code' => $tag->tag_code,
                    'item_label' => $tag->item_label,
                ])->values()
                : [],
            'client_code' => $order->client?->client_code,
            'customer' => optional($order->client?->user)->name,
            'phone' => optional($order->client?->user)->phone,
            'address' => $order->address,
            'latitude' => $order->address?->latitude !== null ? (float) $order->address->latitude : null,
            'longitude' => $order->address?->longitude !== null ? (float) $order->address->longitude : null,
            'maps_url' => $this->mapsUrl($order),
        ];
    }

    private function mapsUrl(Order $order): ?string
    {
        if (! $order->address) {
            return null;
        }
        if ($order->address->latitude !== null && $order->address->longitude !== null) {
            return 'https://www.google.com/maps/dir/?api=1&destination='.$order->address->latitude.','.$order->address->longitude;
        }

        return 'https://www.google.com/maps/dir/?api=1&destination='.urlencode(trim($order->address->address_line.' '.$order->address->city));
    }

    private function openShift(int $riderId): ?RiderShift
    {
        return RiderShift::query()->where('rider_id', $riderId)->whereNull('ended_at')->latest('id')->first();
    }

    private function requireOpenShift(int $riderId): void
    {
        abort_unless($this->openShift($riderId), 422, 'Start your run before collecting or delivering.');
    }

    private function shiftPayload(?RiderShift $shift): ?array
    {
        if (! $shift) {
            return null;
        }

        return [
            'id' => $shift->id,
            'started_at' => $shift->started_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'ended_at' => $shift->ended_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'open' => $shift->ended_at === null,
        ];
    }

    private function confirmLaundryPieces(Order $order, int $pieceCount, int $riderId, ?string $notes): void
    {
        abort_unless($order->status === 'OUT_FOR_DELIVERY', 422, 'Laundry has not dispatched this order yet.');
        abort_if($order->laundry_collected_at, 422, 'Pieces already confirmed from the laundry.');

        $expected = (int) ($order->confirmed_piece_count ?: $order->tags()->count());
        abort_unless($expected > 0, 422, 'Laundry has not confirmed the piece count yet.');
        abort_unless($pieceCount === $expected, 422, 'Count '.$pieceCount.' pieces, dispatch expects '.$expected.'. Do not leave until the bag matches.');

        $order->laundry_collected_at = now();
        $order->laundry_collected_pieces = $pieceCount;
        $order->save();

        PlantQueueLog::create([
            'order_id' => $order->id,
            'from_status' => 'OUT_FOR_DELIVERY',
            'to_status' => 'OUT_FOR_DELIVERY',
            'changed_by' => $riderId,
            'notes' => trim('Rider confirmed '.$pieceCount.' pieces from laundry. '.($notes ?? '')),
        ]);
    }

    private function expectedPieces(Order $order): int
    {
        if ($order->confirmed_piece_count) {
            return (int) $order->confirmed_piece_count;
        }
        if ($order->relationLoaded('tags') && $order->tags->isNotEmpty()) {
            return $order->tags->count();
        }

        return (int) $order->items->sum('quantity');
    }

    /** @param \Illuminate\Support\Collection<int, array<string, mixed>> $tasks */
    private function runSummary($tasks): array
    {
        $bucket = function (callable $match) use ($tasks) {
            $rows = $tasks->filter($match);

            return [
                'orders' => $rows->count(),
                'pieces' => (int) $rows->sum(fn (array $task) => (int) ($task['expected_pieces'] ?? 0)),
            ];
        };

        return [
            'pick_from_laundry' => $bucket(fn (array $task) => $task['status'] === 'OUT_FOR_DELIVERY' && empty($task['laundry_collected_at'])),
            'deliver_to_client' => $bucket(fn (array $task) => $task['status'] === 'OUT_FOR_DELIVERY' && ! empty($task['laundry_collected_at'])),
            'pick_from_client' => $bucket(fn (array $task) => in_array($task['status'], ['RIDER_ASSIGNED', 'OUT_FOR_PICKUP'], true)),
            'handover_to_laundry' => $bucket(fn (array $task) => $task['status'] === 'PICKED_UP'),
            'waiting_dispatch' => $bucket(fn (array $task) => $task['status'] === 'PACKED_AND_INVOICED'),
            'collected' => $bucket(fn (array $task) => in_array($task['status'], ['DELIVERED', 'RECEIVED_AT_FACILITY'], true)),
        ];
    }

    private function includeOnRideDate(Order $order, string $date, string $today): bool
    {
        if ($date === $today && $this->isLiveTask($order)) {
            return true;
        }

        $dates = array_filter([
            $this->kolkataDate($order->pickup_slot),
            $this->kolkataDate($order->created_at),
            $this->kolkataDate($order->laundry_handed_at),
            $this->kolkataDate($order->laundry_collected_at),
            in_array($order->status, ['DELIVERED', 'RECEIVED_AT_FACILITY'], true) ? $this->kolkataDate($order->updated_at) : null,
        ]);

        return in_array($date, $dates, true);
    }

    private function isLiveTask(Order $order): bool
    {
        if (in_array($order->status, ['RIDER_ASSIGNED', 'OUT_FOR_PICKUP', 'PICKED_UP', 'PACKED_AND_INVOICED', 'OUT_FOR_DELIVERY'], true)) {
            return true;
        }

        return $order->status === 'DELIVERED'
            && $order->payment_status !== 'paid'
            && (float) $order->total_amount > 0;
    }

    private function kolkataDate(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return $value->copy()->timezone('Asia/Kolkata')->toDateString();
    }

    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1, sqrt($a)));
    }
}
