<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientLedger;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeDailyAttendance;
use App\Models\EmployeeWagePayment;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderTag;
use App\Models\Payment;
use App\Models\PlantBatch;
use App\Models\PlantQueueLog;
use App\Models\RiderCashSettlement;
use App\Models\RiderShift;
use App\Models\User;
class AdminReportService
{
    public function catalog(): array
    {
        return [
            ['group' => 'Ledger and expenses', 'reports' => [
                $this->meta('ledger-book', 'Ledger book', 'Cash, bank, and Razorpay lines'),
                $this->meta('expenses', 'Expense register', 'Wages, advances, and other payments'),
                $this->meta('receipts', 'Receipt register', 'Collections and other receipts'),
            ]],
            ['group' => 'Labour', 'reports' => [
                $this->meta('attendance', 'Attendance', 'Present, half day, absent, and wage'),
                $this->meta('wage-movements', 'Wage payments and advances', 'Money given to employees'),
                $this->meta('employee-balance', 'Employee balance', 'Earned, paid, and unpaid wage'),
            ]],
            ['group' => 'Production', 'reports' => [
                $this->meta('plant-orders', 'Plant orders', 'Orders by stage, pieces, and handover'),
                $this->meta('plant-batches', 'Batches and stickers', 'Batch status and floor status'),
                $this->meta('status-log', 'Status movement', 'Plant status changes'),
            ]],
            ['group' => 'Delivery', 'reports' => [
                $this->meta('deliveries', 'Pickups and deliveries', 'Rider pickup and delivery orders'),
                $this->meta('rider-runs', 'Rider runs', 'Shift start and end'),
                $this->meta('collections', 'Collections and settlements', 'Payments and rider cash'),
            ]],
            ['group' => 'Accounts booking', 'reports' => [
                $this->meta('invoices', 'Invoices issued', 'Bills booked in accounts'),
                $this->meta('gst-register', 'GST register', 'Taxable value, rate, CGST, SGST, and invoice total'),
                $this->meta('uninvoiced', 'Not yet invoiced', 'Orders still unbooked'),
                $this->meta('outstanding', 'Client outstanding', 'Billed, collected, and balance'),
                $this->meta('collections-booked', 'Collections booked', 'Receipts posted to the client ledger'),
                $this->meta('write-offs', 'Write-off ledger', 'Unpaid amounts settled without a receipt'),
                $this->meta('profit-loss', 'Profit and loss', 'Income, wages, and result'),
            ]],
        ];
    }

    public function build(string $key, array $filters): array
    {
        $report = match ($key) {
            'ledger-book' => $this->ledgerBook($filters),
            'expenses' => $this->bookLines($filters, 'payment', 'Expense register'),
            'receipts' => $this->bookLines($filters, 'receipt', 'Receipt register'),
            'attendance' => $this->attendance($filters),
            'wage-movements' => $this->wageMovements($filters),
            'employee-balance' => $this->employeeBalance($filters),
            'plant-orders' => $this->plantOrders($filters),
            'plant-batches' => $this->plantBatches($filters),
            'status-log' => $this->statusLog($filters),
            'deliveries' => $this->deliveries($filters),
            'rider-runs' => $this->riderRuns($filters),
            'collections' => $this->collections($filters),
            'invoices' => $this->invoices($filters),
            'gst-register' => $this->gstRegister($filters),
            'uninvoiced' => $this->uninvoiced($filters),
            'outstanding' => $this->outstanding($filters),
            'collections-booked' => $this->collectionsBooked($filters),
            'write-offs' => $this->writeOffs($filters),
            'profit-loss' => $this->profitLoss($filters),
            default => null,
        };

        abort_unless($report, 404, 'Report not found.');

        $rows = $this->applyFilters($report['rows'], $filters, $report['filter_keys']);
        $rows = $this->search($rows, $filters['q'] ?? null);

        return [
            'key' => $key,
            'title' => $report['title'],
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'columns' => $report['columns'],
            'filters' => $report['filters'],
            'rows' => array_values($rows),
            'totals' => $key === 'profit-loss'
                ? ['amount' => (float) (collect($rows)->firstWhere('particular', 'Profit')['amount'] ?? 0)]
                : $this->totals($rows, $report['columns']),
        ];
    }

    public function csv(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        $headers = array_merge(['S.No.'], array_column($report['columns'], 'label'));
        fputcsv($handle, $headers);
        foreach ($report['rows'] as $index => $row) {
            $line = [$index + 1];
            foreach ($report['columns'] as $column) {
                $line[] = $row[$column['key']] ?? '';
            }
            fputcsv($handle, $line);
        }
        $total = ['Total'];
        foreach ($report['columns'] as $column) {
            $total[] = array_key_exists($column['key'], $report['totals']) ? $report['totals'][$column['key']] : '';
        }
        fputcsv($handle, $total);
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return "\xEF\xBB\xBF".$csv;
    }

    private function meta(string $key, string $title, string $hint): array
    {
        return compact('key', 'title', 'hint');
    }

    private function ledgerBook(array $filters): array
    {
        $books = app(EmployeeBooks::class)->books($filters['from'] ?? null, $filters['to'] ?? null);
        $ledger = $filters['ledger'] ?? '';
        $lines = $ledger !== ''
            ? ($books['ledgers'][$ledger]['lines'] ?? [])
            : ($books['lines'] ?? []);

        $rows = array_map(fn (array $line) => [
            'date' => $line['date'] ?? '',
            'voucher_no' => $line['voucher_no'] ?? '',
            'particular' => $line['particular'] ?? '',
            'category' => $line['category'] ?? '',
            'ledger' => $line['ledger'] ?? '',
            'mode' => $line['mode'] ?? '',
            'receipt' => (float) ($line['receipt'] ?? 0),
            'payment' => (float) ($line['payment'] ?? 0),
            'balance' => (float) ($line['balance'] ?? 0),
            'note' => $line['note'] ?? '',
        ], $lines);

        return $this->pack('Ledger book', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'voucher_no', 'label' => 'Voucher'],
            ['key' => 'particular', 'label' => 'Particular'],
            ['key' => 'category', 'label' => 'Type'],
            ['key' => 'ledger', 'label' => 'Ledger'],
            ['key' => 'mode', 'label' => 'Mode'],
            ['key' => 'receipt', 'label' => 'Receipt', 'numeric' => true],
            ['key' => 'payment', 'label' => 'Payment', 'numeric' => true],
            ['key' => 'balance', 'label' => 'Balance', 'numeric' => true, 'total' => false],
            ['key' => 'note', 'label' => 'Note'],
        ], [
            $this->select('ledger', 'Ledger', ['cash' => 'Cash', 'bank' => 'Bank', 'razorpay' => 'Razorpay']),
            $this->select('category', 'Entry type', $this->unique($rows, 'category')),
            $this->select('mode', 'Payment mode', $this->unique($rows, 'mode')),
        ], ['category', 'mode']);
    }

    private function bookLines(array $filters, string $side, string $title): array
    {
        $books = app(EmployeeBooks::class)->books($filters['from'] ?? null, $filters['to'] ?? null);
        $rows = [];
        foreach ($books['lines'] ?? [] as $line) {
            $amount = $side === 'receipt' ? (float) ($line['receipt'] ?? 0) : (float) ($line['payment'] ?? 0);
            if ($amount <= 0 || ($line['category'] ?? '') === 'contra') {
                continue;
            }
            $rows[] = [
                'date' => $line['date'] ?? '',
                'voucher_no' => $line['voucher_no'] ?? '',
                'particular' => $line['particular'] ?? '',
                'category' => $line['category'] ?? '',
                'ledger' => $line['ledger'] ?? '',
                'mode' => $line['mode'] ?? '',
                'amount' => $amount,
                'note' => $line['note'] ?? '',
                'employee' => $this->employeeFromParticular($line['particular'] ?? ''),
            ];
        }

        $filtersDef = [
            $this->select('ledger', 'Ledger', ['cash' => 'Cash', 'bank' => 'Bank', 'razorpay' => 'Razorpay']),
            $this->select('category', 'Category', $this->unique($rows, 'category')),
            $this->select('mode', 'Payment mode', $this->unique($rows, 'mode')),
        ];
        $keys = ['ledger', 'category', 'mode'];
        if ($side === 'payment') {
            $filtersDef[] = $this->select('employee', 'Employee', $this->unique($rows, 'employee'));
            $keys[] = 'employee';
        } else {
            $filtersDef[] = $this->select('client', 'Client', $this->unique($rows, 'particular'));
            $keys[] = 'client';
        }

        return $this->pack($title, $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'voucher_no', 'label' => 'Voucher'],
            ['key' => 'particular', 'label' => 'Particular'],
            ['key' => 'category', 'label' => 'Category'],
            ['key' => 'ledger', 'label' => 'Ledger'],
            ['key' => 'mode', 'label' => 'Mode'],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
            ['key' => 'note', 'label' => 'Note'],
        ], $filtersDef, $keys);
    }

    private function attendance(array $filters): array
    {
        $rows = EmployeeDailyAttendance::query()->with('employee')->orderBy('work_date')->get()
            ->filter(fn ($row) => $this->inRange(optional($row->work_date)->toDateString(), $filters))
            ->map(fn ($row) => [
                'date' => optional($row->work_date)->toDateString(),
                'employee' => $row->employee?->name ?: 'Employee',
                'department' => $row->employee?->department ?: '',
                'status' => $row->status,
                'day_payable' => (float) $row->day_payable,
                'overtime_amount' => (float) ($row->overtime_amount ?? 0),
                'extra_wage' => (float) ($row->extra_wage ?? 0),
                'earned' => round((float) $row->day_payable + (float) ($row->overtime_amount ?? 0) + (float) ($row->extra_wage ?? 0), 2),
            ])->values()->all();

        return $this->pack('Attendance', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'employee', 'label' => 'Employee'],
            ['key' => 'department', 'label' => 'Department'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'day_payable', 'label' => 'Day wage', 'numeric' => true],
            ['key' => 'overtime_amount', 'label' => 'Overtime', 'numeric' => true],
            ['key' => 'extra_wage', 'label' => 'Extra wage', 'numeric' => true],
            ['key' => 'earned', 'label' => 'Earned', 'numeric' => true],
        ], [
            $this->select('employee', 'Employee', $this->unique($rows, 'employee')),
            $this->select('department', 'Department', $this->unique($rows, 'department')),
            $this->select('status', 'Status', ['present' => 'Present', 'half_day' => 'Half day', 'absent' => 'Absent']),
        ], ['employee', 'department', 'status']);
    }

    private function wageMovements(array $filters): array
    {
        $rows = [];
        EmployeeAdvance::query()->with('employee')->orderBy('work_date')->get()
            ->each(function (EmployeeAdvance $row) use (&$rows, $filters) {
                $date = optional($row->work_date)->toDateString();
                if (! $this->inRange($date, $filters)) {
                    return;
                }
                $rows[] = [
                    'date' => $date,
                    'employee' => $row->employee?->name ?: 'Employee',
                    'kind' => 'Advance',
                    'mode' => 'Cash',
                    'amount' => (float) $row->amount,
                    'note' => $row->note ?: '',
                ];
            });
        EmployeeWagePayment::query()->with('employee')->orderBy('paid_on')->get()
            ->each(function (EmployeeWagePayment $row) use (&$rows, $filters) {
                $date = optional($row->paid_on)->toDateString();
                if (! $this->inRange($date, $filters)) {
                    return;
                }
                $rows[] = [
                    'date' => $date,
                    'employee' => $row->employee?->name ?: 'Employee',
                    'kind' => 'Wage paid',
                    'mode' => $row->payment_mode ?: 'Cash',
                    'amount' => (float) $row->amount,
                    'note' => $row->note ?: '',
                ];
            });

        return $this->pack('Wage payments and advances', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'employee', 'label' => 'Employee'],
            ['key' => 'kind', 'label' => 'Type'],
            ['key' => 'mode', 'label' => 'Mode'],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
            ['key' => 'note', 'label' => 'Note'],
        ], [
            $this->select('employee', 'Employee', $this->unique($rows, 'employee')),
            $this->select('kind', 'Type', ['Advance' => 'Advance', 'Wage paid' => 'Wage paid']),
            $this->select('mode', 'Payment mode', $this->unique($rows, 'mode')),
        ], ['employee', 'kind', 'mode']);
    }

    private function employeeBalance(array $filters): array
    {
        $books = app(EmployeeBooks::class);
        $rows = Employee::query()->orderBy('name')->get()->map(function (Employee $employee) use ($books, $filters) {
            $khata = $books->khata($employee, $filters['from'] ?? null, $filters['to'] ?? null);

            return [
                'employee' => $employee->name,
                'department' => $employee->department ?: '',
                'earned' => (float) $khata['earned'],
                'advance' => (float) $khata['advance'],
                'paid' => (float) $khata['paid'],
                'unpaid_wage' => (float) $khata['unpaid_wage'],
                'advance_outstanding' => (float) $khata['advance_outstanding'],
                'closing_balance' => (float) $khata['closing_balance'],
            ];
        })->all();

        return $this->pack('Employee balance', $rows, [
            ['key' => 'employee', 'label' => 'Employee'],
            ['key' => 'department', 'label' => 'Department'],
            ['key' => 'earned', 'label' => 'Earned', 'numeric' => true],
            ['key' => 'advance', 'label' => 'Advance', 'numeric' => true],
            ['key' => 'paid', 'label' => 'Paid', 'numeric' => true],
            ['key' => 'unpaid_wage', 'label' => 'Unpaid wage', 'numeric' => true],
            ['key' => 'advance_outstanding', 'label' => 'Advance outstanding', 'numeric' => true],
            ['key' => 'closing_balance', 'label' => 'Closing', 'numeric' => true],
        ], [
            $this->select('employee', 'Employee', $this->unique($rows, 'employee')),
            $this->select('department', 'Department', $this->unique($rows, 'department')),
        ], ['employee', 'department']);
    }

    private function plantOrders(array $filters): array
    {
        $rows = Order::query()->with(['client.user', 'rider'])->orderBy('id')->get()
            ->filter(fn (Order $order) => $this->inRange($this->orderDate($order), $filters))
            ->map(fn (Order $order) => [
                'date' => $this->orderDate($order),
                'order_number' => $order->order_number,
                'client' => $this->clientName($order),
                'client_type' => $order->client?->client_type ?: '',
                'rider' => $order->rider?->name ?: '',
                'status' => $order->status,
                'pieces' => (int) ($order->confirmed_piece_count ?: 0),
                'handed_pieces' => (int) ($order->laundry_handed_pieces ?: 0),
                'amount' => (float) $order->total_amount,
            ])->values()->all();

        return $this->pack('Plant orders', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'client_type', 'label' => 'Client type'],
            ['key' => 'rider', 'label' => 'Rider'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'pieces', 'label' => 'Pieces', 'numeric' => true],
            ['key' => 'handed_pieces', 'label' => 'Handed', 'numeric' => true],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
        ], [
            $this->select('status', 'Status', array_combine(Order::STATUSES, Order::STATUSES)),
            $this->select('client', 'Client', $this->unique($rows, 'client')),
            $this->select('client_type', 'Client type', ['retail' => 'Retail', 'commercial' => 'Commercial']),
            $this->select('rider', 'Rider', $this->unique($rows, 'rider')),
        ], ['status', 'client', 'client_type', 'rider']);
    }

    private function plantBatches(array $filters): array
    {
        $rows = OrderTag::query()->with(['order', 'client.user', 'batch'])->orderBy('id')->get()
            ->filter(function (OrderTag $tag) use ($filters) {
                $date = optional($tag->printed_at ?: $tag->created_at)?->timezone('Asia/Kolkata')->toDateString();

                return $this->inRange($date, $filters);
            })
            ->map(fn (OrderTag $tag) => [
                'date' => optional($tag->printed_at ?: $tag->created_at)?->timezone('Asia/Kolkata')->toDateString(),
                'tag_code' => $tag->tag_code,
                'order_number' => $tag->order?->order_number ?: '',
                'client' => $tag->client?->company_name ?: $tag->client?->user?->name ?: '',
                'batch_code' => $tag->batch?->batch_code ?: '',
                'operation' => $tag->batch?->operation ?: '',
                'batch_status' => $tag->batch?->status ?: '',
                'floor_status' => $tag->floor_status ?: '',
                'pieces' => 1,
            ])->values()->all();

        if ($rows === []) {
            $rows = PlantBatch::query()->orderBy('id')->get()
                ->filter(fn (PlantBatch $batch) => $this->inRange(optional($batch->created_at)?->timezone('Asia/Kolkata')->toDateString(), $filters))
                ->map(fn (PlantBatch $batch) => [
                    'date' => optional($batch->created_at)?->timezone('Asia/Kolkata')->toDateString(),
                    'tag_code' => '',
                    'order_number' => '',
                    'client' => '',
                    'batch_code' => $batch->batch_code,
                    'operation' => $batch->operation,
                    'batch_status' => $batch->status,
                    'floor_status' => '',
                    'pieces' => $batch->tags()->count(),
                ])->values()->all();
        }

        return $this->pack('Batches and stickers', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'tag_code', 'label' => 'Sticker'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'batch_code', 'label' => 'Batch'],
            ['key' => 'operation', 'label' => 'Operation'],
            ['key' => 'batch_status', 'label' => 'Batch status'],
            ['key' => 'floor_status', 'label' => 'Floor status'],
            ['key' => 'pieces', 'label' => 'Pieces', 'numeric' => true],
        ], [
            $this->select('operation', 'Operation', $this->unique($rows, 'operation')),
            $this->select('batch_status', 'Batch status', $this->unique($rows, 'batch_status')),
            $this->select('floor_status', 'Floor status', $this->unique($rows, 'floor_status')),
        ], ['operation', 'batch_status', 'floor_status']);
    }

    private function statusLog(array $filters): array
    {
        $orders = Order::query()->get(['id', 'order_number'])->keyBy('id');
        $rows = PlantQueueLog::query()->orderBy('id')->get()
            ->filter(fn (PlantQueueLog $log) => $this->inRange(optional($log->created_at)?->timezone('Asia/Kolkata')->toDateString(), $filters))
            ->map(fn (PlantQueueLog $log) => [
                'date' => optional($log->created_at)?->timezone('Asia/Kolkata')->toDateString(),
                'time' => optional($log->created_at)?->timezone('Asia/Kolkata')->format('H:i'),
                'order_number' => $orders[$log->order_id]->order_number ?? '',
                'from_status' => $log->from_status ?: '',
                'to_status' => $log->to_status ?: '',
                'queue' => $log->queue ?: '',
                'notes' => $log->notes ?: '',
            ])->values()->all();

        return $this->pack('Status movement', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'time', 'label' => 'Time'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'from_status', 'label' => 'From'],
            ['key' => 'to_status', 'label' => 'To'],
            ['key' => 'queue', 'label' => 'Queue'],
            ['key' => 'notes', 'label' => 'Note'],
        ], [
            $this->select('from_status', 'From status', $this->unique($rows, 'from_status')),
            $this->select('to_status', 'To status', $this->unique($rows, 'to_status')),
        ], ['from_status', 'to_status']);
    }

    private function deliveries(array $filters): array
    {
        $pickup = ['RIDER_ASSIGNED', 'OUT_FOR_PICKUP', 'PICKED_UP', 'RECEIVED_AT_FACILITY'];
        $delivery = ['OUT_FOR_DELIVERY', 'DELIVERED'];
        $rows = Order::query()->with(['client.user', 'rider'])->orderBy('id')->get()
            ->filter(fn (Order $order) => $this->inRange($this->orderDate($order), $filters))
            ->map(function (Order $order) use ($pickup, $delivery) {
                $leg = in_array($order->status, $delivery, true) ? 'Delivery' : (in_array($order->status, $pickup, true) || $order->laundry_handed_at ? 'Pickup' : 'Open');

                return [
                    'date' => $this->orderDate($order),
                    'order_number' => $order->order_number,
                    'client' => $this->clientName($order),
                    'client_type' => $order->client?->client_type ?: '',
                    'rider' => $order->rider?->name ?: '',
                    'leg' => $leg,
                    'status' => $order->status,
                    'pieces' => (int) ($order->laundry_collected_pieces ?: $order->confirmed_piece_count ?: 0),
                    'amount' => (float) $order->total_amount,
                ];
            })->values()->all();

        return $this->pack('Pickups and deliveries', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'client_type', 'label' => 'Client type'],
            ['key' => 'rider', 'label' => 'Rider'],
            ['key' => 'leg', 'label' => 'Leg'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'pieces', 'label' => 'Pieces', 'numeric' => true],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
        ], [
            $this->select('rider', 'Rider', $this->unique($rows, 'rider')),
            $this->select('client', 'Client', $this->unique($rows, 'client')),
            $this->select('status', 'Status', array_combine(Order::STATUSES, Order::STATUSES)),
            $this->select('client_type', 'Client type', ['retail' => 'Retail', 'commercial' => 'Commercial']),
            $this->select('leg', 'Leg', ['Pickup' => 'Pickup', 'Delivery' => 'Delivery', 'Open' => 'Open']),
        ], ['rider', 'client', 'status', 'client_type', 'leg']);
    }

    private function riderRuns(array $filters): array
    {
        $rows = RiderShift::query()->with('rider')->orderBy('started_at')->get()
            ->filter(fn (RiderShift $shift) => $this->inRange(optional($shift->started_at)?->timezone('Asia/Kolkata')->toDateString(), $filters))
            ->map(fn (RiderShift $shift) => [
                'date' => optional($shift->started_at)?->timezone('Asia/Kolkata')->toDateString(),
                'rider' => $shift->rider?->name ?: 'Rider',
                'started_at' => optional($shift->started_at)?->timezone('Asia/Kolkata')->format('d-m-Y H:i'),
                'ended_at' => $shift->ended_at ? $shift->ended_at->timezone('Asia/Kolkata')->format('d-m-Y H:i') : '',
                'state' => $shift->ended_at ? 'Closed' : 'Open',
                'runs' => 1,
            ])->values()->all();

        return $this->pack('Rider runs', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'rider', 'label' => 'Rider'],
            ['key' => 'started_at', 'label' => 'Started'],
            ['key' => 'ended_at', 'label' => 'Ended'],
            ['key' => 'state', 'label' => 'State'],
            ['key' => 'runs', 'label' => 'Runs', 'numeric' => true],
        ], [
            $this->select('rider', 'Rider', $this->unique($rows, 'rider')),
            $this->select('state', 'State', ['Open' => 'Open', 'Closed' => 'Closed']),
        ], ['rider', 'state']);
    }

    private function collections(array $filters): array
    {
        $rows = [];
        $clients = Client::query()->with('user')->get()->keyBy('id');
        $orders = Order::query()->get(['id', 'order_number'])->keyBy('id');
        $riders = User::query()->where('role', 'rider')->get(['id', 'name'])->keyBy('id');

        Payment::query()->orderBy('id')->get()->each(function (Payment $payment) use (&$rows, $filters, $clients, $orders, $riders) {
            $date = optional($payment->created_at)?->timezone('Asia/Kolkata')->toDateString();
            if (! $this->inRange($date, $filters)) {
                return;
            }
            $client = $clients[$payment->client_id] ?? null;
            $rows[] = [
                'date' => $date,
                'kind' => 'Collection',
                'reference' => $orders[$payment->order_id]->order_number ?? ('PAY-'.$payment->id),
                'client' => $client?->company_name ?: $client?->user?->name ?: '',
                'rider' => $riders[$payment->collected_by_rider_id]->name ?? '',
                'mode' => $payment->payment_method ?: '',
                'status' => $payment->status ?: '',
                'amount' => (float) $payment->amount,
                'deposited' => 0.0,
                'discrepancy' => 0.0,
            ];
        });

        RiderCashSettlement::query()->with('rider')->orderBy('id')->get()->each(function (RiderCashSettlement $row) use (&$rows, $filters) {
            $date = optional($row->settled_at ?: $row->created_at)?->timezone('Asia/Kolkata')->toDateString();
            if (! $this->inRange($date, $filters)) {
                return;
            }
            $rows[] = [
                'date' => $date,
                'kind' => 'Settlement',
                'reference' => 'SET-'.$row->id,
                'client' => '',
                'rider' => $row->rider?->name ?: '',
                'mode' => 'Cash',
                'status' => $row->status ?: '',
                'amount' => (float) $row->collected_amount,
                'deposited' => (float) $row->deposited_amount,
                'discrepancy' => (float) $row->discrepancy,
            ];
        });

        return $this->pack('Collections and settlements', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'kind', 'label' => 'Type'],
            ['key' => 'reference', 'label' => 'Reference'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'rider', 'label' => 'Rider'],
            ['key' => 'mode', 'label' => 'Method'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
            ['key' => 'deposited', 'label' => 'Deposited', 'numeric' => true],
            ['key' => 'discrepancy', 'label' => 'Difference', 'numeric' => true],
        ], [
            $this->select('rider', 'Rider', $this->unique($rows, 'rider')),
            $this->select('mode', 'Payment method', $this->unique($rows, 'mode')),
            $this->select('status', 'Status', $this->unique($rows, 'status')),
            $this->select('kind', 'Type', ['Collection' => 'Collection', 'Settlement' => 'Settlement']),
        ], ['rider', 'mode', 'status', 'kind']);
    }

    private function invoices(array $filters): array
    {
        $rows = Invoice::query()->with(['order.client.user'])->orderBy('id')->get()
            ->filter(fn (Invoice $invoice) => $this->inRange(optional($invoice->created_at)?->timezone('Asia/Kolkata')->toDateString(), $filters))
            ->map(fn (Invoice $invoice) => [
                'date' => optional($invoice->created_at)?->timezone('Asia/Kolkata')->toDateString(),
                'invoice_number' => $invoice->invoice_number,
                'order_number' => $invoice->order?->order_number ?: '',
                'client' => $this->clientName($invoice->order),
                'client_type' => $invoice->order?->client?->client_type ?: '',
                'payment_status' => $invoice->order?->payment_status ?: 'pending',
                'gst_rate' => number_format(GstRate::forInvoice($invoice), 2, '.', ''),
                'gst_inclusive' => GstRate::inclusiveForInvoice($invoice) ? 'Included' : 'Extra',
                'taxable_amount' => (float) $invoice->taxable_amount,
                'tax_amount' => round((float) $invoice->cgst_amount + (float) $invoice->sgst_amount + (float) $invoice->igst_amount, 2),
                'total_amount' => (float) $invoice->total_amount,
            ])->values()->all();

        return $this->pack('Invoices issued', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'invoice_number', 'label' => 'Invoice'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'client_type', 'label' => 'Client type'],
            ['key' => 'payment_status', 'label' => 'Payment'],
            ['key' => 'gst_rate', 'label' => 'GST %'],
            ['key' => 'gst_inclusive', 'label' => 'GST basis'],
            ['key' => 'taxable_amount', 'label' => 'Taxable', 'numeric' => true],
            ['key' => 'tax_amount', 'label' => 'Tax', 'numeric' => true],
            ['key' => 'total_amount', 'label' => 'Total', 'numeric' => true],
        ], [
            $this->select('client', 'Client', $this->unique($rows, 'client')),
            $this->select('payment_status', 'Payment status', $this->unique($rows, 'payment_status')),
            $this->select('client_type', 'Client type', ['retail' => 'Retail', 'commercial' => 'Commercial']),
            $this->select('gst_rate', 'GST rate', $this->gstRateOptions($rows)),
            $this->select('gst_inclusive', 'GST basis', $this->unique($rows, 'gst_inclusive')),
        ], ['client', 'payment_status', 'client_type', 'gst_rate', 'gst_inclusive']);
    }

    private function gstRegister(array $filters): array
    {
        $rows = Invoice::query()->with(['order.client.user'])->orderBy('id')->get()
            ->filter(fn (Invoice $invoice) => $this->inRange(optional($invoice->created_at)?->timezone('Asia/Kolkata')->toDateString(), $filters))
            ->map(function (Invoice $invoice) {
                $cgst = round((float) $invoice->cgst_amount, 2);
                $sgst = round((float) $invoice->sgst_amount, 2);
                $igst = round((float) $invoice->igst_amount, 2);

                return [
                    'date' => optional($invoice->created_at)?->timezone('Asia/Kolkata')->toDateString(),
                    'invoice_number' => $invoice->invoice_number,
                    'order_number' => $invoice->order?->order_number ?: '',
                    'client' => $this->clientName($invoice->order),
                    'gstin' => $invoice->order?->client?->gstin ?: '',
                    'payment_status' => $invoice->order?->payment_status ?: 'pending',
                    'gst_rate' => number_format(GstRate::forInvoice($invoice), 2, '.', ''),
                    'gst_inclusive' => GstRate::inclusiveForInvoice($invoice) ? 'Included' : 'Extra',
                    'taxable_amount' => (float) $invoice->taxable_amount,
                    'cgst_amount' => $cgst,
                    'sgst_amount' => $sgst,
                    'igst_amount' => $igst,
                    'tax_amount' => round($cgst + $sgst + $igst, 2),
                    'total_amount' => (float) $invoice->total_amount,
                ];
            })->values()->all();

        return $this->pack('GST register', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'invoice_number', 'label' => 'Invoice'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'gstin', 'label' => 'GSTIN'],
            ['key' => 'payment_status', 'label' => 'Payment'],
            ['key' => 'gst_rate', 'label' => 'GST %'],
            ['key' => 'gst_inclusive', 'label' => 'GST basis'],
            ['key' => 'taxable_amount', 'label' => 'Taxable', 'numeric' => true],
            ['key' => 'cgst_amount', 'label' => 'CGST', 'numeric' => true],
            ['key' => 'sgst_amount', 'label' => 'SGST', 'numeric' => true],
            ['key' => 'igst_amount', 'label' => 'IGST', 'numeric' => true],
            ['key' => 'tax_amount', 'label' => 'Tax', 'numeric' => true],
            ['key' => 'total_amount', 'label' => 'Total', 'numeric' => true],
        ], [
            $this->select('client', 'Client', $this->unique($rows, 'client')),
            $this->select('payment_status', 'Payment status', $this->unique($rows, 'payment_status')),
            $this->select('gst_rate', 'GST rate', $this->gstRateOptions($rows)),
            $this->select('gst_inclusive', 'GST basis', $this->unique($rows, 'gst_inclusive')),
        ], ['client', 'payment_status', 'gst_rate', 'gst_inclusive']);
    }

    private function gstRateOptions(array $rows): array
    {
        $options = [];
        foreach ($this->unique($rows, 'gst_rate') as $rate) {
            $options[$rate] = $rate.'%';
        }

        return $options;
    }

    private function uninvoiced(array $filters): array
    {
        $invoiced = Invoice::query()->pluck('order_id')->all();
        $rows = Order::query()->with(['client.user', 'rider'])->whereNotIn('id', $invoiced ?: [0])->orderBy('id')->get()
            ->filter(fn (Order $order) => $this->inRange($this->orderDate($order), $filters))
            ->map(fn (Order $order) => [
                'date' => $this->orderDate($order),
                'order_number' => $order->order_number,
                'client' => $this->clientName($order),
                'client_type' => $order->client?->client_type ?: '',
                'status' => $order->status,
                'amount' => (float) $order->total_amount,
            ])->values()->all();

        return $this->pack('Not yet invoiced', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'client_type', 'label' => 'Client type'],
            ['key' => 'status', 'label' => 'Status'],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
        ], [
            $this->select('client', 'Client', $this->unique($rows, 'client')),
            $this->select('status', 'Status', $this->unique($rows, 'status')),
        ], ['client', 'status']);
    }

    private function outstanding(array $filters): array
    {
        $rows = Client::query()->with('user')->orderBy('client_code')->get()->map(function (Client $client) use ($filters) {
            $lines = ClientLedger::query()->where('client_id', $client->id)->orderBy('id')->get();
            $billed = 0.0;
            $collected = 0.0;
            $writtenOff = 0.0;
            $balance = 0.0;
            foreach ($lines as $line) {
                $date = optional($line->created_at)?->timezone('Asia/Kolkata')->toDateString();
                $amount = (float) $line->amount;
                if ($line->transaction_type === 'debit') {
                    if ($this->inRange($date, $filters)) {
                        $billed += $amount;
                    }
                } elseif ($this->inRange($date, $filters)) {
                    if (strcasecmp((string) $line->payment_mode, 'Write-off') === 0 || str_starts_with((string) $line->notes, 'Write-off')) {
                        $writtenOff = ($writtenOff ?? 0) + $amount;
                    } else {
                        $collected += $amount;
                    }
                }
                if (! ($filters['to'] ?? null) || ($date && $date <= $filters['to'])) {
                    $balance = (float) $line->balance;
                }
            }

            return [
                'client' => ($client->client_code ? $client->client_code.' · ' : '').($client->company_name ?: $client->user?->name),
                'client_type' => $client->client_type ?: '',
                'billed' => round($billed, 2),
                'collected' => round($collected, 2),
                'written_off' => round($writtenOff, 2),
                'balance' => round($balance, 2),
                'state' => $balance > 0.009 ? 'Pending' : 'Clear',
            ];
        })->all();

        return $this->pack('Client outstanding', $rows, [
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'client_type', 'label' => 'Client type'],
            ['key' => 'billed', 'label' => 'Billed', 'numeric' => true],
            ['key' => 'collected', 'label' => 'Collected', 'numeric' => true],
            ['key' => 'written_off', 'label' => 'Write-off', 'numeric' => true],
            ['key' => 'balance', 'label' => 'Balance', 'numeric' => true],
            ['key' => 'state', 'label' => 'State'],
        ], [
            $this->select('client', 'Client', $this->unique($rows, 'client')),
            $this->select('client_type', 'Client type', ['retail' => 'Retail', 'commercial' => 'Commercial']),
            $this->select('state', 'State', ['Pending' => 'Pending', 'Clear' => 'Clear']),
        ], ['client', 'client_type', 'state']);
    }

    private function collectionsBooked(array $filters): array
    {
        $rows = ClientLedger::query()->with(['client.user', 'order'])->where('transaction_type', 'credit')->orderBy('id')->get()
            ->reject(fn (ClientLedger $row) => strcasecmp((string) $row->payment_mode, 'Write-off') === 0 || str_starts_with((string) $row->notes, 'Write-off'))
            ->filter(fn (ClientLedger $row) => $this->inRange(optional($row->created_at)?->timezone('Asia/Kolkata')->toDateString(), $filters))
            ->map(fn (ClientLedger $row) => [
                'date' => optional($row->created_at)?->timezone('Asia/Kolkata')->toDateString(),
                'client' => $row->client?->company_name ?: $row->client?->user?->name ?: '',
                'order_number' => $row->order?->order_number ?: '',
                'mode' => $row->payment_mode ?: '',
                'payment_status' => $row->order?->payment_status ?: '',
                'amount' => (float) $row->amount,
                'note' => $row->notes ?: '',
            ])->values()->all();

        return $this->pack('Collections booked', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'order_number', 'label' => 'Order'],
            ['key' => 'mode', 'label' => 'Mode'],
            ['key' => 'payment_status', 'label' => 'Payment'],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
            ['key' => 'note', 'label' => 'Note'],
        ], [
            $this->select('client', 'Client', $this->unique($rows, 'client')),
            $this->select('mode', 'Payment mode', $this->unique($rows, 'mode')),
            $this->select('payment_status', 'Payment status', $this->unique($rows, 'payment_status')),
        ], ['client', 'mode', 'payment_status']);
    }

    private function writeOffs(array $filters): array
    {
        $rows = \App\Models\BookVoucher::query()->with('client.user')->where('kind', 'write_off')->orderBy('id')->get()
            ->filter(fn ($row) => $this->inRange(optional($row->voucher_date)?->toDateString(), $filters))
            ->map(fn ($row) => [
                'date' => optional($row->voucher_date)?->toDateString(),
                'voucher_no' => $row->voucher_no,
                'client' => $row->client?->company_name ?: $row->client?->user?->name ?: '',
                'amount' => (float) $row->amount,
                'note' => $row->note ?: '',
            ])->values()->all();

        return $this->pack('Write-off ledger', $rows, [
            ['key' => 'date', 'label' => 'Date'],
            ['key' => 'voucher_no', 'label' => 'Voucher'],
            ['key' => 'client', 'label' => 'Client'],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
            ['key' => 'note', 'label' => 'Note'],
        ], [
            $this->select('client', 'Client', $this->unique($rows, 'client')),
        ], ['client']);
    }

    private function profitLoss(array $filters): array
    {
        $pnl = app(EmployeeBooks::class)->profitLoss($filters['from'] ?? null, $filters['to'] ?? null);
        $rows = [
            ['particular' => 'Client collections', 'amount' => (float) $pnl['client_collections']],
            ['particular' => 'Other receipts', 'amount' => (float) $pnl['other_receipts']],
            ['particular' => 'Income', 'amount' => (float) $pnl['income']],
            ['particular' => 'Wages earned', 'amount' => (float) $pnl['wages_earned']],
            ['particular' => 'Other payments', 'amount' => (float) $pnl['other_payments']],
            ['particular' => 'Write-off', 'amount' => (float) ($pnl['write_offs'] ?? 0)],
            ['particular' => 'Expense', 'amount' => (float) $pnl['expense']],
            ['particular' => 'Profit', 'amount' => (float) $pnl['profit']],
        ];

        return $this->pack('Profit and loss', $rows, [
            ['key' => 'particular', 'label' => 'Particular'],
            ['key' => 'amount', 'label' => 'Amount', 'numeric' => true],
        ], [], []);
    }

    private function pack(string $title, array $rows, array $columns, array $filters, array $filterKeys): array
    {
        return [
            'title' => $title,
            'rows' => $rows,
            'columns' => $columns,
            'filters' => $filters,
            'filter_keys' => $filterKeys,
        ];
    }

    private function select(string $key, string $label, array $options): array
    {
        $list = [];
        foreach ($options as $value => $text) {
            if ($value === '' || $value === null) {
                continue;
            }
            $list[] = ['value' => (string) $value, 'label' => (string) $text];
        }

        return ['key' => $key, 'label' => $label, 'options' => $list];
    }

    private function unique(array $rows, string $key): array
    {
        $values = [];
        foreach ($rows as $row) {
            $value = trim((string) ($row[$key] ?? ''));
            if ($value !== '') {
                $values[$value] = $value;
            }
        }
        ksort($values);

        return $values;
    }

    private function applyFilters(array $rows, array $filters, array $keys): array
    {
        return array_values(array_filter($rows, function (array $row) use ($filters, $keys) {
            foreach ($keys as $key) {
                $wanted = trim((string) ($filters[$key] ?? ''));
                if ($wanted === '') {
                    continue;
                }
                $actual = (string) ($row[$key] ?? '');
                if ($key === 'client' && isset($row['particular'])) {
                    $actual = (string) $row['particular'];
                }
                if ($actual !== $wanted) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function search(array $rows, ?string $query): array
    {
        $query = strtolower(trim((string) $query));
        if ($query === '') {
            return $rows;
        }

        return array_values(array_filter($rows, function (array $row) use ($query) {
            foreach ($row as $value) {
                if (str_contains(strtolower((string) $value), $query)) {
                    return true;
                }
            }

            return false;
        }));
    }

    private function totals(array $rows, array $columns): array
    {
        $totals = [];
        foreach ($columns as $column) {
            if (empty($column['numeric']) || (($column['total'] ?? true) === false)) {
                continue;
            }
            $totals[$column['key']] = round(array_sum(array_map(fn ($row) => (float) ($row[$column['key']] ?? 0), $rows)), 2);
        }

        return $totals;
    }

    private function inRange(?string $date, array $filters): bool
    {
        if (! $date) {
            return false;
        }
        if (! empty($filters['from']) && $date < $filters['from']) {
            return false;
        }
        if (! empty($filters['to']) && $date > $filters['to']) {
            return false;
        }

        return true;
    }

    private function orderDate(Order $order): ?string
    {
        return optional($order->created_at)?->timezone('Asia/Kolkata')->toDateString();
    }

    private function clientName(?Order $order): string
    {
        return $order?->client?->company_name ?: $order?->client?->user?->name ?: '';
    }

    private function employeeFromParticular(string $particular): string
    {
        if (str_contains($particular, '·')) {
            return trim(explode('·', $particular, 2)[1]);
        }

        return '';
    }
}
