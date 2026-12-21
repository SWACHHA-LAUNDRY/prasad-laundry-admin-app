<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\ClientLedgerReport;
use App\Services\InvoiceDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function show(Request $request, Order $order, InvoiceDocument $documents)
    {
        $this->authorizeOrder($request, $order);

        return response()->json($documents->forOrder($order));
    }

    public function pdf(Request $request, Order $order, InvoiceDocument $documents)
    {
        $this->authorizeOrder($request, $order);
        $document = $documents->forOrder($order);

        return $documents->pdf($document)->download($document['filename']);
    }

    public function adminPdf(Invoice $invoice, InvoiceDocument $documents)
    {
        $document = $documents->forInvoice($invoice);

        return $documents->pdf($document)->download($document['filename']);
    }

    public function myLedger(Request $request, ClientLedgerReport $report)
    {
        $client = $this->clientFor($request);
        $data = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        return response()->json($report->build($client, $data['from'] ?? null, $data['to'] ?? null));
    }

    public function myLedgerPdf(Request $request, ClientLedgerReport $report)
    {
        $client = $this->clientFor($request);
        $data = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);
        $payload = $report->build($client, $data['from'] ?? null, $data['to'] ?? null);

        return Pdf::loadView('pdf.ledger', ['report' => $payload])
            ->setPaper('a4')
            ->download('ledger-'.$client->client_code.'.pdf');
    }

    public function myInvoices(Request $request)
    {
        $client = $this->clientFor($request);
        app(InvoiceDocument::class)->syncClient((int) $client->id);
        $invoices = Invoice::query()
            ->with('order:id,order_number,payment_status,client_id,coupon_code,discount_amount,subtotal,tax_amount')
            ->whereHas('order', fn ($query) => $query->where('client_id', $client->id))
            ->latest()
            ->get();

        return response()->json(['data' => $invoices]);
    }

    public function adminReport(Request $request, ClientLedgerReport $report)
    {
        $data = $request->validate([
            'client_id' => 'required|exists:clients,id',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);
        $client = Client::with('user')->findOrFail($data['client_id']);

        return response()->json($report->build($client, $data['from'] ?? null, $data['to'] ?? null));
    }

    public function adminReportPdf(Request $request, ClientLedgerReport $report)
    {
        $data = $request->validate([
            'client_id' => 'required|exists:clients,id',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);
        $client = Client::with('user')->findOrFail($data['client_id']);
        $payload = $report->build($client, $data['from'] ?? null, $data['to'] ?? null);

        return Pdf::loadView('pdf.ledger', ['report' => $payload])
            ->setPaper('a4')
            ->download('ledger-'.$client->client_code.'.pdf');
    }

    private function clientFor(Request $request): Client
    {
        $client = $request->user()?->clientProfile;
        abort_unless($client, 403, 'Client profile required');

        return $client;
    }

    private function authorizeOrder(Request $request, Order $order): void
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return;
        }
        if ($user->role === 'client' && optional($user->clientProfile)->id === $order->client_id) {
            return;
        }
        if ($user->role === 'rider' && (int) $order->rider_id === (int) $user->id) {
            return;
        }
        abort(403);
    }
}
