<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientLedger;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function createRazorpayOrder(Request $request)
    {
        abort_unless(SystemSetting::getValue('razorpay_enabled', '0') === '1', 422, 'Gateway disabled');

        $data = $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);

        $order = Order::findOrFail($data['order_id']);
        $mode = SystemSetting::getValue('razorpay_mode', 'sandbox') === 'production' ? 'production' : 'sandbox';
        $key = SystemSetting::getValue('razorpay_'.$mode.'_key_id', '') ?: SystemSetting::getValue('razorpay_key_id', '');

        // Shared-hosting friendly stub order id until live Razorpay keys are set
        $gatewayOrderId = 'order_' . Str::lower(Str::random(14));

        return response()->json([
            'key' => $key,
            'amount' => (int) round($order->total_amount * 100),
            'currency' => SystemSetting::getValue('currency_code', 'INR'),
            'razorpay_order_id' => $gatewayOrderId,
            'order_number' => $order->order_number,
        ]);
    }

    public function confirm(Request $request)
    {
        $data = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'payment_method' => 'required|string',
            'transaction_reference' => 'nullable|string',
            'gateway_payment_id' => 'nullable|string',
            'amount' => 'nullable|numeric',
        ]);

        $order = Order::findOrFail($data['order_id']);
        $amount = $data['amount'] ?? $order->total_amount;

        $payment = Payment::create([
            'order_id' => $order->id,
            'client_id' => $order->client_id,
            'amount' => $amount,
            'payment_method' => $data['payment_method'],
            'transaction_reference' => $data['transaction_reference'] ?? null,
            'gateway_payment_id' => $data['gateway_payment_id'] ?? null,
            'collected_by_rider_id' => $request->user()->role === 'rider' ? $request->user()->id : null,
            'status' => 'captured',
        ]);

        $order->update([
            'payment_status' => 'paid',
            'payment_mode' => $data['payment_method'],
        ]);

        $lastBalance = ClientLedger::query()->where('client_id', $order->client_id)->latest('id')->value('balance') ?? 0;
        ClientLedger::create([
            'client_id' => $order->client_id,
            'order_id' => $order->id,
            'transaction_type' => 'credit',
            'amount' => $amount,
            'payment_mode' => $data['payment_method'],
            'balance' => max(0, $lastBalance - $amount),
            'notes' => 'Payment received',
        ]);

        return response()->json(['payment' => $payment, 'order' => $order->fresh()]);
    }

    public function webhook(Request $request)
    {
        $payload = $request->all();
        $event = $payload['event'] ?? null;

        if ($event === 'payment.captured') {
            $paymentId = data_get($payload, 'payload.payment.entity.id');
            $notesOrder = data_get($payload, 'payload.payment.entity.notes.order_id');
            if ($notesOrder) {
                $order = Order::find($notesOrder);
                if ($order && $order->payment_status !== 'paid') {
                    Payment::create([
                        'order_id' => $order->id,
                        'client_id' => $order->client_id,
                        'amount' => $order->total_amount,
                        'payment_method' => 'RAZORPAY',
                        'gateway_payment_id' => $paymentId,
                        'status' => 'captured',
                    ]);
                    $order->update(['payment_status' => 'paid', 'payment_mode' => 'RAZORPAY']);
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    public function upiQr(Request $request)
    {
        $data = $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);
        $order = Order::findOrFail($data['order_id']);
        $vpa = SystemSetting::getValue('company_upi_vpa', 'swachha@upi');

        return response()->json([
            'upi_intent' => sprintf(
                'upi://pay?pa=%s&pn=%s&am=%s&cu=%s&tn=%s',
                urlencode($vpa),
                urlencode('Swachha Laundry'),
                number_format((float) $order->total_amount, 2, '.', ''),
                SystemSetting::getValue('currency_code', 'INR'),
                urlencode($order->order_number)
            ),
            'amount' => $order->total_amount,
            'order_number' => $order->order_number,
        ]);
    }
}
