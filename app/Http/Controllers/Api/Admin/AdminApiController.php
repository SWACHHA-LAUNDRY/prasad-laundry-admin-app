<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientLedger;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeDailyAttendance;
use App\Models\EmployeeDailyPayment;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\MenuMain;
use App\Models\MenuRolegroup;
use App\Models\Order;
use App\Models\OrderTag;
use App\Models\PlantBatch;
use App\Models\PlantQueueLog;
use App\Models\Rate;
use App\Models\RateAuditLog;
use App\Models\RiderCashSettlement;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminApiController extends Controller
{
    public function dashboard()
    {
        return response()->json([
            'orders_today' => Order::query()->whereDate('created_at', today())->count(),
            'orders_open' => Order::query()->whereNotIn('status', ['DELIVERED'])->count(),
            'clients' => Client::query()->count(),
            'employees' => Employee::query()->where('is_active', true)->count(),
            'revenue_today' => (float) Order::query()->whereDate('created_at', today())->sum('total_amount'),
            'revenue_today_label' => Money::format(Order::query()->whereDate('created_at', today())->sum('total_amount')),
        ]);
    }

    public function units()
    {
        return response()->json(['data' => Unit::orderBy('code')->get()]);
    }

    public function storeUnit(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|max:20|unique:units,code',
            'name' => 'required|string|max:80',
            'allows_decimal' => 'nullable|boolean',
        ]);
        $unit = Unit::create($data + [
            'allows_decimal' => $request->boolean('allows_decimal'),
            'is_active' => true,
        ]);

        return response()->json(['data' => $unit, 'message' => 'Unit saved'], 201);
    }

    public function items()
    {
        return response()->json([
            'data' => Item::with('unit')->orderBy('name')->get(),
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
        $item = Item::create($data + ['is_active' => true]);

        return response()->json(['data' => $item->load('unit'), 'message' => 'Item saved'], 201);
    }

    public function services()
    {
        return response()->json(['data' => Service::orderBy('name')->get()]);
    }

    public function storeService(Request $request)
    {
        $data = $request->validate([
            'code' => 'required|string|unique:services,code',
            'name' => 'required|string',
            'tat_hours' => 'required|integer|min:1',
        ]);
        $service = Service::create($data + ['is_active' => true]);

        return response()->json(['data' => $service, 'message' => 'Service saved'], 201);
    }

    public function rates()
    {
        return response()->json([
            'data' => Rate::with(['item', 'service', 'unit'])->latest()->get(),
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

        $existing = Rate::query()->where([
            'item_id' => $data['item_id'],
            'service_id' => $data['service_id'],
            'client_type' => $data['client_type'],
            'unit_id' => $data['unit_id'],
        ])->first();

        $oldPrice = $existing?->base_price;

        $rate = Rate::query()->updateOrCreate(
            [
                'item_id' => $data['item_id'],
                'service_id' => $data['service_id'],
                'client_type' => $data['client_type'],
                'unit_id' => $data['unit_id'],
            ],
            ['base_price' => $data['base_price'], 'is_active' => true]
        );

        RateAuditLog::create([
            'rate_id' => $rate->id,
            'old_price' => $oldPrice,
            'new_price' => $data['base_price'],
            'changed_by_user_id' => $request->user()->id,
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json(['data' => $rate->load(['item', 'service', 'unit']), 'message' => 'Rate saved']);
    }

    public function clients()
    {
        return response()->json(['data' => Client::with('user')->latest()->get()]);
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
            'password' => 'password',
            'role' => 'client',
            'is_active' => true,
        ]);

        $client = Client::create([
            'user_id' => $user->id,
            'client_type' => $data['client_type'],
            'company_name' => $data['company_name'] ?? null,
            'gstin' => $data['gstin'] ?? null,
        ]);

        return response()->json([
            'data' => $client->load('user'),
            'message' => 'Client created (default password: password)',
        ], 201);
    }

    public function orders()
    {
        return response()->json([
            'data' => Order::with(['client.user', 'rider', 'tags', 'items.service'])->withCount('tags')->latest()->get(),
            'riders' => User::where('role', 'rider')->where('is_active', true)->get(['id', 'name', 'email', 'phone']),
            'statuses' => Order::STATUSES,
        ]);
    }

    public function confirmPieces(Request $request, Order $order)
    {
        $data = $request->validate([
            'piece_count' => 'required|integer|min:1|max:200',
        ]);

        $order = app(\App\Services\OrderTagService::class)->confirmPieces(
            $order,
            (int) $data['piece_count'],
            $request->user(),
            'admin',
        );

        return response()->json([
            'data' => $order->fresh(['client.user', 'tags', 'items.service']),
            'message' => 'Piece count confirmed. Stickers are ready.',
        ]);
    }

    public function updateOrder(Request $request, Order $order)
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
            $order->rider_id = $data['rider_id'] ?: null;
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

        // Push to assigned rider (FCM when configured; logged in local otherwise)
        if ($order->rider_id) {
            $rider = User::query()->find($order->rider_id);
            if ($rider) {
                $title = $order->status === 'RIDER_ASSIGNED'
                    ? 'New run assigned'
                    : 'Order updated';
                $body = "Order {$order->order_number} is now {$order->status}";
                app(\App\Services\FcmNotifier::class)->notifyUser($rider, $title, $body, [
                    'order_id' => (string) $order->id,
                    'order_number' => (string) $order->order_number,
                    'status' => (string) $order->status,
                    'path' => '/rider/',
                ]);
            }
        }

        return response()->json([
            'data' => $order->fresh(['client.user', 'rider', 'tags']),
            'message' => 'Order updated',
        ]);
    }

    public function plant()
    {
        $columns = [
            [
                'key' => 'arriving',
                'label' => 'Arriving',
                'hint' => 'New pieces waiting for pickup',
                'statuses' => ['ORDER_PLACED', 'RIDER_ASSIGNED', 'OUT_FOR_PICKUP'],
                'next_status' => 'PICKED_UP',
                'next_label' => 'Mark picked',
            ],
            [
                'key' => 'picked',
                'label' => 'Picked up',
                'hint' => 'Rider collected · confirm pieces if needed',
                'statuses' => ['PICKED_UP'],
                'next_status' => 'RECEIVED_AT_FACILITY',
                'next_label' => 'Received at shop',
            ],
            [
                'key' => 'confirm',
                'label' => 'Confirm pieces',
                'hint' => 'Admin checks count, then print stickers',
                'statuses' => ['RECEIVED_AT_FACILITY'],
                'next_status' => 'IN_PROCESSING',
                'next_label' => 'Send to laundry',
            ],
            [
                'key' => 'pending',
                'label' => 'Pending laundry',
                'hint' => 'Checked pieces waiting for a batch',
                'statuses' => ['IN_PROCESSING'],
                'next_status' => null,
                'next_label' => null,
            ],
            [
                'key' => 'processed',
                'label' => 'Processed',
                'hint' => 'Packed after operations',
                'statuses' => ['PACKED_AND_INVOICED'],
                'next_status' => 'OUT_FOR_DELIVERY',
                'next_label' => 'Out for delivery',
            ],
            [
                'key' => 'delivery',
                'label' => 'Delivery',
                'hint' => 'On the way back to client',
                'statuses' => ['OUT_FOR_DELIVERY'],
                'next_status' => 'DELIVERED',
                'next_label' => 'Mark delivered',
            ],
        ];

        $orders = Order::with(['client.user', 'tags.batch', 'items.item', 'items.service'])
            ->withCount('tags')
            ->whereNotIn('status', ['DELIVERED'])
            ->latest()
            ->get()
            ->map(function (Order $order) {
                $ops = $order->items->map(fn ($item) => $item->service?->name)->filter()->unique()->values();
                $order->setAttribute('operations', $ops);
                $order->setAttribute('pieces_label', $order->confirmed_piece_count
                    ? $order->confirmed_piece_count.' confirmed'
                    : ($order->approx_quantity ?: 'Pieces pending'));
                $order->setAttribute('unprinted_tags', $order->tags->whereNull('printed_at')->count());
                $order->setAttribute('batched_tags', $order->tags->whereNotNull('plant_batch_id')->count());

                return $order;
            });

        $queues = [];
        foreach ($columns as $column) {
            $list = $orders->whereIn('status', $column['statuses'])->values();
            if ($column['key'] === 'confirm') {
                $list = $list->filter(fn (Order $order) => ! $order->confirmed_piece_count || $order->unprinted_tags > 0 || $order->tags_count === 0)->values();
            }
            if ($column['key'] === 'pending') {
                $list = $orders->where('status', 'IN_PROCESSING')
                    ->filter(fn (Order $order) => $order->batched_tags < max(1, (int) $order->tags_count))
                    ->values();
                $ready = $orders->where('status', 'RECEIVED_AT_FACILITY')
                    ->filter(fn (Order $order) => $order->confirmed_piece_count && $order->unprinted_tags === 0 && $order->tags_count > 0)
                    ->values();
                $list = $ready->concat($list)->values();
            }
            $queues[$column['key']] = $list;
        }

        $batches = PlantBatch::query()->with(['tags.order.client.user'])->latest()->get()->map(function (PlantBatch $batch) {
            return [
                'id' => $batch->id,
                'batch_code' => $batch->batch_code,
                'operation' => $batch->operation,
                'status' => $batch->status,
                'piece_count' => $batch->tags->count(),
                'orders' => $batch->tags->pluck('order.order_number')->unique()->values(),
                'clients' => $batch->tags->map(fn ($tag) => $tag->order?->client?->client_code)->unique()->values(),
            ];
        });

        $arrivingPieces = $orders->whereIn('status', ['ORDER_PLACED', 'RIDER_ASSIGNED', 'OUT_FOR_PICKUP', 'PICKED_UP'])
            ->sum(fn (Order $order) => (int) ($order->confirmed_piece_count ?: 0));
        $checkedPieces = OrderTag::query()->where('floor_status', 'checked')->whereNull('plant_batch_id')->count();
        $inBatchPieces = OrderTag::query()->whereNotNull('plant_batch_id')->whereHas('batch', fn ($q) => $q->where('status', '!=', 'done'))->count();
        $pendingLaundry = OrderTag::query()->whereIn('floor_status', ['checked', 'batched', 'processing'])->count();

        return response()->json([
            'columns' => $columns,
            'queues' => $queues,
            'batches' => $batches,
            'counts' => [
                'arriving_orders' => $orders->whereIn('status', ['ORDER_PLACED', 'RIDER_ASSIGNED', 'OUT_FOR_PICKUP'])->count(),
                'arriving_pieces' => $arrivingPieces,
                'pending_laundry' => $pendingLaundry,
                'checked_pieces' => $checkedPieces,
                'in_batch_pieces' => $inBatchPieces,
                'open_batches' => $batches->where('status', '!=', 'done')->count(),
            ],
            'operations' => ['WASH', 'DRY_CLEAN', 'IRON', 'PACK', 'MIXED'],
            'statuses' => Order::STATUSES,
        ]);
    }

    public function sticker(Order $order)
    {
        abort_unless($order->confirmed_piece_count, 422, 'Confirm the piece count before printing stickers.');
        $order = app(\App\Services\OrderTagService::class)->ensureTags($order);

        return response()->json([
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'booking_mode' => $order->booking_mode,
                'approx_quantity' => $order->approx_quantity,
                'care_instructions' => $order->care_instructions,
            ],
            'client' => [
                'id' => $order->client?->id,
                'client_code' => $order->client?->client_code,
                'client_type' => $order->client?->client_type,
                'company_name' => $order->client?->company_name,
                'name' => $order->client?->user?->name,
                'phone' => $order->client?->user?->phone,
            ],
            'tags' => $order->tags,
            'tag_count' => $order->tags->count(),
        ]);
    }

    public function markStickerPrinted(Order $order)
    {
        app(\App\Services\OrderTagService::class)->markPrinted($order);

        return response()->json(['message' => 'Stickers marked printed']);
    }

    public function bulkStickers()
    {
        $orders = Order::with(['client.user', 'tags'])
            ->whereNotNull('confirmed_piece_count')
            ->whereHas('tags')
            ->whereNotIn('status', ['DELIVERED'])
            ->latest()
            ->get()
            ->map(function (Order $order) {
                return [
                    'order' => [
                        'id' => $order->id,
                        'order_number' => $order->order_number,
                        'status' => $order->status,
                    ],
                    'client' => [
                        'client_code' => $order->client?->client_code,
                        'client_type' => $order->client?->client_type,
                        'company_name' => $order->client?->company_name,
                        'name' => $order->client?->user?->name,
                        'phone' => $order->client?->user?->phone,
                    ],
                    'tags' => $order->tags,
                    'tag_count' => $order->tags->count(),
                    'unprinted' => $order->tags->whereNull('printed_at')->count(),
                ];
            })
            ->filter(fn ($row) => $row['unprinted'] > 0)
            ->values();

        return response()->json([
            'orders' => $orders,
            'tag_count' => $orders->sum('tag_count'),
        ]);
    }

    public function markBulkStickersPrinted()
    {
        $ids = Order::query()
            ->whereNotNull('confirmed_piece_count')
            ->whereHas('tags', fn ($q) => $q->whereNull('printed_at'))
            ->pluck('id')
            ->all();

        app(\App\Services\OrderTagService::class)->markPrintedMany($ids);

        return response()->json(['message' => 'Bulk stickers marked printed', 'orders' => count($ids)]);
    }

    public function storeBatch(Request $request)
    {
        $data = $request->validate([
            'operation' => 'required|string|max:40',
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:orders,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $batch = DB::transaction(function () use ($data) {
            $batch = PlantBatch::query()->create([
                'batch_code' => 'BAT-'.now()->format('ymd').'-'.strtoupper(substr(uniqid(), -4)),
                'operation' => strtoupper($data['operation']),
                'status' => 'open',
                'notes' => $data['notes'] ?? null,
            ]);

            $tags = OrderTag::query()
                ->whereIn('order_id', $data['order_ids'])
                ->whereNull('plant_batch_id')
                ->get();

            abort_if($tags->isEmpty(), 422, 'No free pieces available for this batch.');

            OrderTag::query()->whereIn('id', $tags->pluck('id'))->update([
                'plant_batch_id' => $batch->id,
                'floor_status' => 'batched',
            ]);

            Order::query()->whereIn('id', $data['order_ids'])->whereIn('status', ['RECEIVED_AT_FACILITY', 'IN_PROCESSING'])->update([
                'status' => 'IN_PROCESSING',
            ]);

            return $batch->load('tags');
        });

        return response()->json(['data' => $batch, 'message' => 'Batch created'], 201);
    }

    public function moveBatch(Request $request, PlantBatch $batch)
    {
        $data = $request->validate([
            'status' => 'required|in:open,processing,done',
        ]);

        $batch->status = $data['status'];
        $batch->save();

        $floor = $data['status'] === 'done' ? 'packed' : ($data['status'] === 'processing' ? 'processing' : 'batched');
        OrderTag::query()->where('plant_batch_id', $batch->id)->update(['floor_status' => $floor]);

        if ($data['status'] === 'done') {
            $orderIds = OrderTag::query()->where('plant_batch_id', $batch->id)->pluck('order_id')->unique();
            foreach ($orderIds as $orderId) {
                $open = OrderTag::query()
                    ->where('order_id', $orderId)
                    ->where(function ($q) {
                        $q->whereNull('plant_batch_id')
                            ->orWhereHas('batch', fn ($b) => $b->where('status', '!=', 'done'));
                    })
                    ->exists();
                if (! $open) {
                    $order = Order::query()->find($orderId);
                    if ($order && $order->status === 'IN_PROCESSING') {
                        $order->status = 'PACKED_AND_INVOICED';
                        $order->save();
                        if (! $order->invoice) {
                            Invoice::create([
                                'order_id' => $order->id,
                                'invoice_number' => 'INV-'.$order->order_number,
                                'taxable_amount' => $order->subtotal,
                                'cgst_amount' => round($order->subtotal * 0.09, 2),
                                'sgst_amount' => round($order->subtotal * 0.09, 2),
                                'igst_amount' => 0,
                                'total_amount' => $order->total_amount,
                            ]);
                        }
                    }
                }
            }
        }

        return response()->json(['data' => $batch->fresh('tags'), 'message' => 'Batch updated']);
    }

    public function movePlant(Request $request, Order $order)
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
                'invoice_number' => 'INV-'.$order->order_number,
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

        $fresh = $order->fresh(['client.user', 'tags']);
        if ($fresh->confirmed_piece_count) {
            app(\App\Services\OrderTagService::class)->ensureTags($fresh);
        }

        return response()->json(['data' => $fresh->fresh(['client.user', 'tags']), 'message' => 'Queue updated']);
    }

    public function employees()
    {
        return response()->json(['data' => Employee::orderBy('name')->get()]);
    }

    public function storeEmployee(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'phone' => 'nullable|string',
            'department' => 'nullable|string',
            'basic_labour_rate' => 'required|numeric|min:0',
            'join_date' => 'nullable|date',
        ]);
        $employee = Employee::create($data + ['is_active' => true]);

        return response()->json(['data' => $employee, 'message' => 'Employee saved'], 201);
    }

    public function labourSheet(Request $request)
    {
        $date = $request->get('date', now()->toDateString());
        $employees = Employee::where('is_active', true)->orderBy('name')->get();
        $attendance = EmployeeDailyAttendance::whereDate('work_date', $date)->get()->keyBy('employee_id');
        $advances = EmployeeAdvance::whereDate('work_date', $date)->get()->groupBy('employee_id');
        $payments = EmployeeDailyPayment::whereDate('work_date', $date)->get()->keyBy('employee_id');

        return response()->json(compact('date', 'employees', 'attendance', 'advances', 'payments'));
    }

    public function saveAttendance(Request $request)
    {
        $data = $request->validate([
            'work_date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.employee_id' => 'required|exists:employees,id',
            'rows.*.status' => 'required|in:present,half_day,absent',
        ]);

        foreach ($data['rows'] as $row) {
            $employee = Employee::find($row['employee_id']);
            $factor = match ($row['status']) {
                'present' => 1.0,
                'half_day' => 0.5,
                default => 0.0,
            };
            EmployeeDailyAttendance::updateOrCreate(
                ['employee_id' => $employee->id, 'work_date' => $data['work_date']],
                [
                    'status' => $row['status'],
                    'day_factor' => $factor,
                    'day_payable' => round($employee->basic_labour_rate * $factor, 2),
                ]
            );
        }

        return response()->json(['message' => 'Attendance saved']);
    }

    public function saveAdvance(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'work_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'note' => 'nullable|string',
        ]);

        $row = EmployeeAdvance::create($data + ['created_by' => $request->user()->id]);

        return response()->json(['data' => $row, 'message' => 'Advance recorded'], 201);
    }

    public function nominatePay(Request $request)
    {
        $data = $request->validate([
            'work_date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.employee_id' => 'required|exists:employees,id',
            'rows.*.paid_amount' => 'required|numeric|min:0',
            'rows.*.payment_mode' => 'nullable|string',
            'rows.*.reference' => 'nullable|string',
            'rows.*.remarks' => 'nullable|string',
        ]);

        DB::transaction(function () use ($data, $request) {
            foreach ($data['rows'] as $row) {
                $att = EmployeeDailyAttendance::where('employee_id', $row['employee_id'])
                    ->whereDate('work_date', $data['work_date'])->first();
                $dayPayable = $att?->day_payable ?? 0;
                $totalAdvance = EmployeeAdvance::where('employee_id', $row['employee_id'])
                    ->whereDate('work_date', $data['work_date'])->sum('amount');
                $net = max(0, $dayPayable - $totalAdvance);

                EmployeeDailyPayment::updateOrCreate(
                    ['employee_id' => $row['employee_id'], 'work_date' => $data['work_date']],
                    [
                        'day_payable' => $dayPayable,
                        'total_advance' => $totalAdvance,
                        'net_payable' => $net,
                        'paid_amount' => $row['paid_amount'],
                        'payment_mode' => $row['payment_mode'] ?? 'Cash',
                        'reference' => $row['reference'] ?? null,
                        'paid_at' => now(),
                        'nominated_by' => $request->user()->id,
                        'remarks' => $row['remarks'] ?? null,
                    ]
                );
            }
        });

        return response()->json(['message' => 'Day pay nomination saved']);
    }

    public function accounts()
    {
        return response()->json([
            'ledgers' => ClientLedger::with('client.user')->latest()->get(),
            'invoices' => Invoice::with('order')->latest()->get(),
        ]);
    }

    public function settlements()
    {
        return response()->json([
            'data' => RiderCashSettlement::with('rider')->latest()->get(),
            'riders' => User::where('role', 'rider')->get(['id', 'name', 'email']),
        ]);
    }

    public function storeSettlement(Request $request)
    {
        $data = $request->validate([
            'rider_id' => 'required|exists:users,id',
            'collected_amount' => 'required|numeric',
            'deposited_amount' => 'required|numeric',
        ]);

        $row = RiderCashSettlement::create([
            'rider_id' => $data['rider_id'],
            'collected_amount' => $data['collected_amount'],
            'deposited_amount' => $data['deposited_amount'],
            'discrepancy' => round($data['collected_amount'] - $data['deposited_amount'], 2),
            'verified_by_admin_id' => $request->user()->id,
            'status' => 'confirmed',
            'settled_at' => now(),
        ]);

        return response()->json(['data' => $row, 'message' => 'Settlement confirmed'], 201);
    }

    public function settings()
    {
        return response()->json([
            'settings' => array_merge([
                'currency_code' => SystemSetting::getValue('currency_code', 'INR'),
                'currency_symbol' => SystemSetting::getValue('currency_symbol', '₹'),
                'currency_locale' => SystemSetting::getValue('currency_locale', 'en-IN'),
                'currency_display_mode' => SystemSetting::getValue('currency_display_mode', 'totals'),
                'razorpay_enabled' => SystemSetting::getValue('razorpay_enabled', '0'),
                'razorpay_key_id' => SystemSetting::getValue('razorpay_key_id', ''),
                'company_bank_name' => SystemSetting::getValue('company_bank_name', ''),
                'company_account_number' => SystemSetting::getValue('company_account_number', ''),
                'company_ifsc' => SystemSetting::getValue('company_ifsc', ''),
                'company_bank_branch' => SystemSetting::getValue('company_bank_branch', ''),
                'company_upi_vpa' => SystemSetting::getValue('company_upi_vpa', ''),
            ], \App\Support\WebsiteContent::all()),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'currency_code' => 'required|string|max:10',
            'currency_symbol' => 'required|string|max:8',
            'currency_locale' => 'required|string|max:20',
            'currency_display_mode' => 'required|in:note,lines,totals',
            'razorpay_enabled' => 'nullable|boolean',
            'razorpay_key_id' => 'nullable|string',
            'razorpay_key_secret' => 'nullable|string',
            'razorpay_webhook_secret' => 'nullable|string',
            'company_bank_name' => 'nullable|string',
            'company_account_number' => 'nullable|string',
            'company_ifsc' => 'nullable|string',
            'company_bank_branch' => 'nullable|string',
            'company_upi_vpa' => 'nullable|string',
            'site_hero_title' => 'nullable|string|max:160',
            'site_hero_subtitle' => 'nullable|string|max:400',
            'site_about' => 'nullable|string|max:2000',
            'site_step_1' => 'nullable|string|max:200',
            'site_step_2' => 'nullable|string|max:200',
            'site_step_3' => 'nullable|string|max:200',
            'site_phone' => 'nullable|string|max:40',
            'site_email' => 'nullable|email|max:120',
            'site_address' => 'nullable|string|max:400',
            'site_hours' => 'nullable|string|max:120',
            'site_cta_label' => 'nullable|string|max:60',
            'site_cta_secondary' => 'nullable|string|max:60',
            'site_footer_text' => 'nullable|string|max:120',
            'brand_logo_light' => 'nullable|string|max:500',
            'brand_logo_dark' => 'nullable|string|max:500',
            'brand_favicon' => 'nullable|string|max:500',
            'app_min_version' => 'nullable|string|max:20',
            'app_force_update' => 'nullable|boolean',
            'app_update_message' => 'nullable|string|max:240',
            'app_store_url' => 'nullable|string|max:500',
        ]);

        foreach ([
            'currency_code', 'currency_symbol', 'currency_locale', 'currency_display_mode',
            'razorpay_key_id', 'company_bank_name', 'company_account_number', 'company_ifsc',
            'company_bank_branch', 'company_upi_vpa',
            ...\App\Support\WebsiteContent::KEYS,
        ] as $key) {
            if (array_key_exists($key, $data)) {
                SystemSetting::setValue($key, $data[$key] ?? '');
            }
        }

        SystemSetting::setValue('razorpay_enabled', $request->boolean('razorpay_enabled') ? '1' : '0');
        SystemSetting::setValue('app_force_update', $request->boolean('app_force_update') ? '1' : '0');

        if (!empty($data['razorpay_key_secret'])) {
            SystemSetting::setValue('razorpay_key_secret', $data['razorpay_key_secret'], true);
        }
        if (!empty($data['razorpay_webhook_secret'])) {
            SystemSetting::setValue('razorpay_webhook_secret', $data['razorpay_webhook_secret'], true);
        }

        return response()->json(['message' => 'Settings saved']);
    }

    public function menus()
    {
        return response()->json([
            'menuList' => MenuMain::query()->orderBy('menu_level')->orderBy('menu_position')->get(),
            'rolegroups' => MenuRolegroup::query()->where('is_active', true)->with('menus:id')->get(),
        ]);
    }

    public function storeMenu(Request $request)
    {
        $data = $this->validatedMenu($request);
        $parentId = (int) ($data['menu_mapped_under'] ?? 0);
        $data['menu_position'] = MenuMain::query()
            ->where('menu_mapped_under', $parentId)
            ->where('menu_level', $data['menu_level'])
            ->max('menu_position') + 1;

        if ($parentId > 0) {
            MenuMain::query()->where('id', $parentId)->update(['is_dropdown' => true]);
        }

        MenuMain::create($data);

        return response()->json([
            'success' => true,
            'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get(),
        ], 201);
    }

    public function updateMenu(Request $request, MenuMain $menu)
    {
        $data = $this->validatedMenu($request);
        $newParent = (int) ($data['menu_mapped_under'] ?? 0);

        if ($newParent === $menu->id) {
            return response()->json(['success' => false, 'message' => 'Cannot nest under itself'], 422);
        }

        $hasChildren = MenuMain::query()->where('menu_mapped_under', $menu->id)->exists();
        if ($hasChildren && empty($data['is_dropdown'])) {
            return response()->json(['success' => false, 'message' => 'Keep dropdown while children exist'], 422);
        }

        $menu->update($data);
        if ($newParent > 0) {
            MenuMain::query()->where('id', $newParent)->update(['is_dropdown' => true]);
        }

        return response()->json([
            'success' => true,
            'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get(),
        ]);
    }

    public function destroyMenu(MenuMain $menu)
    {
        if (MenuMain::query()->where('menu_mapped_under', $menu->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Remove children first'], 422);
        }
        $menu->delete();

        return response()->json([
            'success' => true,
            'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get(),
        ]);
    }

    public function syncMenuRole(Request $request)
    {
        $data = $request->validate([
            'rolegroup_id' => 'required|exists:menu_rolegroups,id',
            'menu_ids' => 'array',
            'menu_ids.*' => 'integer|exists:menu_main,id',
        ]);

        $group = MenuRolegroup::findOrFail($data['rolegroup_id']);
        $group->menus()->sync($data['menu_ids'] ?? []);

        return response()->json(['success' => true]);
    }

    protected function validatedMenu(Request $request): array
    {
        return $request->validate([
            'menu_level' => 'required|integer|min:0|max:3',
            'is_dropdown' => 'nullable|boolean',
            'menu_name' => 'required|string|max:80',
            'menu_mapped_under' => 'nullable|integer',
            'menu_controller' => 'nullable|string|max:120',
            'menu_icon' => 'nullable|string|max:60',
            'is_active' => 'nullable|boolean',
            'menu_remark' => 'nullable|string|max:200',
            'menu_position' => 'nullable|integer',
        ]) + [
            'is_dropdown' => $request->boolean('is_dropdown'),
            'is_active' => $request->boolean('is_active', true),
            'menu_mapped_under' => (int) $request->input('menu_mapped_under', 0),
        ];
    }
}
