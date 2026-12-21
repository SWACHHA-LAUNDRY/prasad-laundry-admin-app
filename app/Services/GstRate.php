<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\SystemSetting;

class GstRate
{
    public static function current(): float
    {
        return self::normalize(SystemSetting::getValue('gst_rate', '0'));
    }

    public static function currentInclusive(): bool
    {
        return self::truthy(SystemSetting::getValue('gst_inclusive', '0'));
    }

    public static function truthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true);
    }

    public static function normalize(mixed $value): float
    {
        $rate = round((float) $value, 2);

        return max(0, min(40, $rate));
    }

    public static function forOrder(Order $order): float
    {
        $order->loadMissing('invoice');
        if ($order->invoice) {
            return self::forInvoice($order->invoice);
        }
        if ($order->gst_rate !== null && $order->gst_rate !== '') {
            return self::normalize($order->gst_rate);
        }

        return self::current();
    }

    public static function inclusiveForOrder(Order $order): bool
    {
        $order->loadMissing('invoice');
        if ($order->invoice) {
            return self::inclusiveForInvoice($order->invoice);
        }
        if ($order->gst_inclusive !== null && $order->gst_inclusive !== '') {
            return self::truthy($order->gst_inclusive);
        }

        return self::currentInclusive();
    }

    public static function inclusiveForInvoice(Invoice $invoice): bool
    {
        if ($invoice->gst_inclusive !== null && $invoice->gst_inclusive !== '') {
            return self::truthy($invoice->gst_inclusive);
        }

        return false;
    }

    public static function forInvoice(Invoice $invoice): float
    {
        if ($invoice->gst_rate !== null && $invoice->gst_rate !== '') {
            return self::normalize($invoice->gst_rate);
        }

        $taxable = round((float) $invoice->taxable_amount, 2);
        $tax = round((float) $invoice->cgst_amount + (float) $invoice->sgst_amount + (float) $invoice->igst_amount, 2);
        if ($taxable > 0 && $tax > 0) {
            return self::normalize(($tax / $taxable) * 100);
        }

        return 0.0;
    }

    /** @return array{rate: float, tax: float, cgst: float, sgst: float, igst: float} */
    public static function split(float $taxable, float $rate): array
    {
        return self::compute($taxable, $rate, false);
    }

    /**
     * @return array{rate: float, inclusive: bool, taxable: float, tax: float, cgst: float, sgst: float, igst: float, total: float}
     */
    public static function compute(float $amountAfterDiscount, float $rate, bool $inclusive): array
    {
        $rate = self::normalize($rate);
        $amount = round(max(0, $amountAfterDiscount), 2);
        $inclusiveMath = $inclusive && $rate > 0;

        if ($inclusiveMath) {
            $taxable = round($amount / (1 + ($rate / 100)), 2);
            $tax = round($amount - $taxable, 2);
            $total = $amount;
        } else {
            $taxable = $amount;
            $tax = round($taxable * ($rate / 100), 2);
            $total = round($taxable + $tax, 2);
        }

        $cgst = round($tax / 2, 2);
        $sgst = round($tax - $cgst, 2);

        return [
            'rate' => $rate,
            'inclusive' => $inclusive,
            'taxable' => $taxable,
            'tax' => $tax,
            'cgst' => $cgst,
            'sgst' => $sgst,
            'igst' => 0.0,
            'total' => $total,
        ];
    }
}
