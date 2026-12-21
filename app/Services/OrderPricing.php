<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Order;
use App\Models\Rate;
use App\Models\Service;

class OrderPricing
{
    public function ensurePriced(Order $order): Order
    {
        $order->loadMissing(['client', 'items.item', 'items.service', 'invoice']);

        if ($this->taxIsCurrent($order)) {
            $needsDiscount = (float) $order->subtotal > 0 && (float) $order->discount_amount <= 0 && (
                $order->coupon_code
                || (! $order->invoice && $order->client && $order->client->discountPercent() > 0)
            );
            if ($needsDiscount) {
                return $this->applyGst($order, (float) $order->subtotal);
            }

            return $order;
        }

        if ($order->items->isNotEmpty() && (float) $order->items->sum('total_price') > 0) {
            return $this->applyGst($order, (float) $order->items->sum('total_price'));
        }

        if ($order->items->isEmpty() && (float) $order->subtotal > 0) {
            return $this->applyGst($order, (float) $order->subtotal);
        }

        $lines = $this->linesFor($order);
        if ($lines === []) {
            return $order;
        }

        if ($order->items->isEmpty()) {
            foreach ($lines as $line) {
                $order->items()->create($line);
            }
        } else {
            foreach ($order->items as $item) {
                if ((float) $item->unit_price > 0) {
                    continue;
                }
                $rate = $this->rateFor($order, (int) $item->item_id, (int) $item->service_id);
                $unitPrice = (float) ($rate?->base_price ?? 0);
                $item->unit_price = $unitPrice;
                $item->total_price = round($unitPrice * (float) $item->quantity, 2);
                $item->unit_id = $item->unit_id ?: $rate?->unit_id;
                $item->save();
            }
        }

        $order->load('items');
        $subtotal = round((float) $order->items->sum('total_price'), 2);
        if ($subtotal <= 0) {
            return $order->fresh(['client', 'items.item', 'items.service']);
        }

        return $this->applyGst($order, $subtotal);
    }

    private function taxIsCurrent(Order $order): bool
    {
        $subtotal = round((float) $order->subtotal, 2);
        $discount = round((float) $order->discount_amount, 2);
        $amount = round(max(0, $subtotal - $discount), 2);
        $tax = round((float) $order->tax_amount, 2);
        $total = round((float) $order->total_amount, 2);
        $expected = GstRate::compute($amount, GstRate::forOrder($order), GstRate::inclusiveForOrder($order));

        return $subtotal > 0
            && abs($tax - $expected['tax']) < 0.02
            && abs($total - $expected['total']) < 0.02;
    }

    private function applyGst(Order $order, float $subtotal): Order
    {
        $subtotal = round($subtotal, 2);
        $order->subtotal = $subtotal;
        $order->save();
        $order = app(CouponOffer::class)->applyToOrder($order->fresh(['client']));
        $discount = round((float) $order->discount_amount, 2);
        $amount = round(max(0, $subtotal - $discount), 2);
        $split = GstRate::compute($amount, GstRate::forOrder($order), GstRate::inclusiveForOrder($order));
        $order->subtotal = $subtotal;
        $order->gst_rate = $split['rate'];
        $order->gst_inclusive = $split['inclusive'];
        $order->tax_amount = $split['tax'];
        $order->total_amount = $split['total'];
        $order->save();

        return $order->fresh(['client', 'items.item', 'items.service']);
    }

    /** @return list<array{item_id:int,service_id:int,unit_id:?int,quantity:float,unit_price:float,total_price:float}> */
    private function linesFor(Order $order): array
    {
        $type = $order->client?->client_type ?: 'retail';
        $service = Service::query()->where('code', 'WASH_FOLD')->first()
            ?: Service::query()->where('is_active', true)->first();
        if (! $service || ! app(RateBook::class)->offered($service, $type)) {
            $service = Service::query()->where('is_active', true)->orderBy('name')->get()
                ->first(fn (Service $row) => app(RateBook::class)->offered($row, $type));
        }
        if (! $service) {
            return [];
        }

        $wanted = [];
        foreach ($order->collection_items ?: [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $item = $this->matchItem((string) ($row['name'] ?? ''));
            $qty = (float) ($row['quantity'] ?? 0);
            if ($item && $qty > 0) {
                $wanted[$item->id] = ($wanted[$item->id] ?? 0) + $qty;
            }
        }

        if ($wanted === []) {
            $text = trim(($order->collection_notes ?: '').' '.($order->approx_quantity ?: ''));
            foreach (Item::query()->where('is_active', true)->get() as $item) {
                $qty = $this->quantityFromText($text, $item);
                if ($qty > 0) {
                    $wanted[$item->id] = $qty;
                }
            }
        }

        if ($wanted === [] && $order->items->isNotEmpty()) {
            foreach ($order->items as $item) {
                $wanted[(int) $item->item_id] = (float) $item->quantity;
            }
        }

        if ($wanted === []) {
            $bag = Item::query()->where('code', 'BAG-KG')->orWhere('name', 'Mixed Laundry Bag')->first();
            if ($bag) {
                $wanted[$bag->id] = 1;
            }
        }

        $lines = [];
        foreach ($wanted as $itemId => $qty) {
            $rate = $this->rateFor($order, (int) $itemId, (int) $service->id);
            $unitPrice = (float) ($rate?->base_price ?? 0);
            if ($unitPrice <= 0) {
                continue;
            }
            $lines[] = [
                'item_id' => (int) $itemId,
                'service_id' => (int) $service->id,
                'unit_id' => $rate?->unit_id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'total_price' => round($unitPrice * $qty, 2),
            ];
        }

        return $lines;
    }

    private function rateFor(Order $order, int $itemId, int $serviceId): ?Rate
    {
        $type = $order->client?->client_type ?: 'retail';

        return app(RateBook::class)->rateFor($itemId, $serviceId, $type, $this->billingDate($order));
    }

    private function billingDate(Order $order): string
    {
        if ($order->invoice?->created_at) {
            return $order->invoice->created_at->timezone(config('app.timezone'))->toDateString();
        }

        return app(RateBook::class)->today();
    }

    private function matchItem(string $name): ?Item
    {
        $needle = strtolower(trim($name));
        if ($needle === '') {
            return null;
        }

        return Item::query()->where('is_active', true)->get()->first(function (Item $item) use ($needle) {
            foreach ($this->aliases($item) as $alias) {
                if ($needle === $alias || str_contains($needle, $alias)) {
                    return true;
                }
            }

            return false;
        });
    }

    private function quantityFromText(string $text, Item $item): float
    {
        $haystack = strtolower($text);
        if ($haystack === '') {
            return 0;
        }

        foreach ($this->aliases($item) as $alias) {
            if (preg_match('/(\d+(?:\.\d+)?)\s*'.$alias.'/', $haystack, $match)) {
                return (float) $match[1];
            }
        }

        return 0;
    }

    /** @return list<string> */
    private function aliases(Item $item): array
    {
        $name = strtolower($item->name);
        $aliases = [$name, rtrim($name, 's').'s'];

        return match ($item->code) {
            'APP-PANT' => array_values(array_unique([...$aliases, 'pant', 'pants', 'trouser', 'trousers'])),
            'APP-SHIRT' => array_values(array_unique([...$aliases, 'shirt', 'shirts'])),
            'BED-DBL' => array_values(array_unique([...$aliases, 'bedsheet', 'bed sheet', 'bed sheets', 'bedsheets', 'sheet', 'sheets'])),
            'FTW-SNK' => array_values(array_unique([...$aliases, 'shoe', 'shoes'])),
            'BAG-KG' => array_values(array_unique([...$aliases, 'bag', 'bags', 'laundry bag'])),
            default => array_values(array_unique($aliases)),
        };
    }
}
