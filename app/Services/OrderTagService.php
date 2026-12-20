<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Order;
use App\Models\OrderTag;
use Illuminate\Support\Facades\DB;

class OrderTagService
{
    public function ensureTags(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->with(['client', 'items.item', 'items.unit', 'tags'])->lockForUpdate()->findOrFail($order->id);

            if ($order->tags->isNotEmpty()) {
                return $order->load(['tags', 'client.user', 'items.item']);
            }

            $client = $order->client;
            abort_unless($client && $client->client_code, 422, 'Client identity code missing');

            Client::query()->whereKey($client->id)->lockForUpdate()->first();

            $labels = $this->itemLabels($order);
            $count = count($labels);
            $maxPiece = (int) OrderTag::query()->where('client_id', $client->id)->max('piece_no');

            for ($i = 0; $i < $count; $i++) {
                $piece = $maxPiece + $i + 1;
                OrderTag::query()->create([
                    'order_id' => $order->id,
                    'client_id' => $client->id,
                    'piece_no' => $piece,
                    'tag_code' => $client->client_code.'-'.str_pad((string) $piece, 3, '0', STR_PAD_LEFT),
                    'item_label' => $labels[$i],
                ]);
            }

            return $order->fresh(['tags', 'client.user', 'items.item']);
        });
    }

    public function markPrinted(Order $order): void
    {
        OrderTag::query()->where('order_id', $order->id)->whereNull('printed_at')->update([
            'printed_at' => now(),
        ]);
    }

    /** @return list<string> */
    private function itemLabels(Order $order): array
    {
        $labels = [];

        foreach ($order->items as $item) {
            $name = $item->item?->name ?: 'Garment';
            $unit = strtoupper((string) ($item->unit?->code ?: 'PCS'));
            $qty = (float) $item->quantity;
            if ($unit === 'KG') {
                $bags = max(1, (int) ceil($qty));
                for ($i = 0; $i < $bags; $i++) {
                    $labels[] = $name.' bag';
                }
            } else {
                $pieces = max(1, (int) round($qty));
                for ($i = 0; $i < $pieces; $i++) {
                    $labels[] = $name;
                }
            }
        }

        if ($labels === []) {
            $count = 1;
            if ($order->approx_quantity && preg_match('/(\d+)/', (string) $order->approx_quantity, $match)) {
                $count = max(1, (int) $match[1]);
            }
            $label = trim((string) $order->approx_quantity) ?: 'Garment';
            $labels = array_fill(0, min(200, $count), $label);
        }

        return array_slice($labels, 0, 200);
    }
}
