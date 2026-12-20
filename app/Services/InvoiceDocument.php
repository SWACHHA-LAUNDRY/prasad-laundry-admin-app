<?php

namespace App\Services;

use App\Models\ClientLedger;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\SystemSetting;
use App\Support\WebsiteContent;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

class InvoiceDocument
{
    public function issue(Order $order, string $notes = 'Packed & invoiced'): Invoice
    {
        return DB::transaction(function () use ($order, $notes) {
            $order = app(OrderPricing::class)->ensurePriced($order->fresh(['invoice', 'items', 'client']));
            $amounts = $this->gstAmounts($order);

            $invoice = $order->invoice;
            if (! $invoice) {
                $invoice = Invoice::create([
                    'order_id' => $order->id,
                    'invoice_number' => 'INV-'.$order->order_number,
                    'taxable_amount' => $amounts['taxable'],
                    'cgst_amount' => $amounts['cgst'],
                    'sgst_amount' => $amounts['sgst'],
                    'igst_amount' => 0,
                    'total_amount' => $amounts['total'],
                ]);
            }

            $this->syncUnpaidInvoice($order->fresh(['invoice', 'items']));

            $invoice = $order->fresh('invoice')->invoice;
            $already = ClientLedger::query()
                ->where('order_id', $order->id)
                ->where('transaction_type', 'debit')
                ->exists();
            if (! $already) {
                $balance = (float) (ClientLedger::query()->where('client_id', $order->client_id)->latest('id')->value('balance') ?? 0);
                ClientLedger::create([
                    'client_id' => $order->client_id,
                    'order_id' => $order->id,
                    'transaction_type' => 'debit',
                    'amount' => $invoice->total_amount,
                    'payment_mode' => $order->payment_mode,
                    'balance' => round($balance + (float) $invoice->total_amount, 2),
                    'notes' => $notes,
                ]);
            }

            return $invoice->fresh();
        });
    }

    public function syncOrder(Order $order): void
    {
        $this->syncUnpaidInvoice($order);
    }

    public function syncClient(int $clientId): void
    {
        $orders = Order::query()
            ->with(['invoice', 'items'])
            ->where('client_id', $clientId)
            ->whereHas('invoice')
            ->where(function ($query) {
                $query->whereNull('payment_status')->orWhere('payment_status', '!=', 'paid');
            })
            ->get();

        foreach ($orders as $order) {
            $this->syncUnpaidInvoice($order);
        }
    }

    public function forOrder(Order $order): array
    {
        $order->loadMissing(['invoice', 'items.item', 'items.service', 'items.unit', 'client.user', 'address']);
        abort_unless($order->invoice, 422, 'Invoice is not ready for this order.');
        $this->syncUnpaidInvoice($order);
        $order = $order->fresh(['invoice', 'items.item', 'items.service', 'items.unit', 'client.user', 'address']);

        return $this->payload($order->invoice, $order);
    }

    public function forInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing(['order.items.item', 'order.items.service', 'order.items.unit', 'order.client.user', 'order.address']);
        abort_unless($invoice->order, 404, 'Invoice order not found.');
        $this->syncUnpaidInvoice($invoice->order);
        $invoice = $invoice->fresh(['order.items.item', 'order.items.service', 'order.items.unit', 'order.client.user', 'order.address']);

        return $this->payload($invoice, $invoice->order);
    }

    public function pdf(array $document)
    {
        return Pdf::loadView('pdf.invoice', ['doc' => $document])->setPaper('a4');
    }

    private function syncUnpaidInvoice(Order $order): void
    {
        $order->loadMissing(['invoice', 'items']);
        if (! $order->invoice || strtolower((string) $order->payment_status) === 'paid') {
            return;
        }

        $taxable = $order->items->isNotEmpty()
            ? round((float) $order->items->sum('total_price'), 2)
            : round((float) $order->subtotal, 2);
        if ($taxable <= 0) {
            return;
        }

        $order = app(OrderPricing::class)->ensurePriced($order);
        $amounts = $this->gstAmounts($order);
        $invoice = $order->invoice;
        $invoiceCurrent = abs((float) $invoice->taxable_amount - $amounts['taxable']) < 0.01
            && abs((float) $invoice->cgst_amount - $amounts['cgst']) < 0.01
            && abs((float) $invoice->sgst_amount - $amounts['sgst']) < 0.01
            && abs((float) $invoice->total_amount - $amounts['total']) < 0.01;

        if (! $invoiceCurrent) {
            $invoice->fill([
                'taxable_amount' => $amounts['taxable'],
                'cgst_amount' => $amounts['cgst'],
                'sgst_amount' => $amounts['sgst'],
                'igst_amount' => 0,
                'total_amount' => $amounts['total'],
            ])->save();
        }

        $debit = ClientLedger::query()
            ->where('order_id', $order->id)
            ->where('transaction_type', 'debit')
            ->orderBy('id')
            ->first();
        if ($debit && abs((float) $debit->amount - $amounts['total']) >= 0.01) {
            $debit->amount = $amounts['total'];
            $debit->save();
            $this->rebuildBalances((int) $order->client_id);
        }
    }

    /** @return array{taxable: float, cgst: float, sgst: float, total: float} */
    private function gstAmounts(Order $order): array
    {
        $taxable = round((float) $order->subtotal, 2);
        $cgst = round($taxable * 0.09, 2);
        $sgst = round($taxable * 0.09, 2);

        return [
            'taxable' => $taxable,
            'cgst' => $cgst,
            'sgst' => $sgst,
            'total' => round($taxable + $cgst + $sgst, 2),
        ];
    }

    private function rebuildBalances(int $clientId): void
    {
        $balance = 0.0;
        foreach (ClientLedger::query()->where('client_id', $clientId)->orderBy('id')->get() as $row) {
            $amount = round((float) $row->amount, 2);
            $balance = $row->transaction_type === 'debit'
                ? round($balance + $amount, 2)
                : round($balance - $amount, 2);
            if (abs((float) $row->balance - $balance) >= 0.01) {
                $row->balance = $balance;
                $row->save();
            }
        }
    }

    private function payload(Invoice $invoice, Order $order): array
    {
        $site = WebsiteContent::all();
        $client = $order->client;
        $lines = $order->items->map(function ($item) {
            $name = $item->item?->name ?: 'Laundry item';
            $service = $item->service?->name;
            $unit = $item->unit?->code ?: $item->unit?->name;

            return [
                'description' => trim($name.($service ? ' · '.$service : '')),
                'quantity' => (float) $item->quantity,
                'unit' => $unit,
                'rate' => round((float) $item->unit_price, 2),
                'amount' => round((float) $item->total_price, 2),
            ];
        })->values();

        if ($lines->isEmpty()) {
            $lines = collect([[
                'description' => 'Laundry services',
                'quantity' => (float) ($order->confirmed_piece_count ?: 1),
                'unit' => 'job',
                'rate' => round((float) $invoice->taxable_amount, 2),
                'amount' => round((float) $invoice->taxable_amount, 2),
            ]]);
        }

        $cgst = round((float) $invoice->cgst_amount, 2);
        $sgst = round((float) $invoice->sgst_amount, 2);
        $igst = round((float) $invoice->igst_amount, 2);

        return [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => optional($invoice->created_at)?->timezone('Asia/Kolkata')->format('d M Y'),
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'payment_status' => $order->payment_status ?: 'pending',
            'payment_mode' => $order->payment_mode,
            'seller' => [
                'name' => SystemSetting::getValue('company_legal_name', '') ?: 'SWACHHA Laundry',
                'gstin' => SystemSetting::getValue('company_gstin', ''),
                'address' => $site['site_address'] ?? '',
                'phone' => $site['site_phone'] ?? '',
                'email' => $site['site_email'] ?? '',
            ],
            'buyer' => [
                'name' => $client?->company_name ?: $client?->user?->name,
                'client_code' => $client?->client_code,
                'client_type' => $client?->client_type,
                'gstin' => $client?->gstin,
                'phone' => $client?->user?->phone,
                'address' => trim(($order->address?->address_line ?: '').' '.($order->address?->city ?: '')),
            ],
            'lines' => $lines,
            'taxable_amount' => round((float) $invoice->taxable_amount, 2),
            'cgst_amount' => $cgst,
            'sgst_amount' => $sgst,
            'igst_amount' => $igst,
            'tax_amount' => round($cgst + $sgst + $igst, 2),
            'total_amount' => round((float) $invoice->total_amount, 2),
            'filename' => $invoice->invoice_number.'.pdf',
        ];
    }
}
