<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Order;
use App\Models\OrderTag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderTagService
{
    public function confirmPieces(Order $order, int $count, User $user, string $role): Order
    {
        $count = max(1, min(200, $count));

        return DB::transaction(function () use ($order, $count, $user, $role) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $printed = (int) OrderTag::query()->where('order_id', $order->id)->whereNotNull('printed_at')->count();
            abort_if($count < $printed, 422, 'Piece count cannot be lower than stickers already printed.');

            $order->confirmed_piece_count = $count;
            $order->piece_confirmed_by = $user->id;
            $order->piece_confirmed_role = $role;
            $order->piece_confirmed_at = now();
            $order->save();

            $synced = $this->syncTags($order);
            app(OrderPricing::class)->ensurePriced($synced);

            return $synced->fresh(['tags', 'client.user', 'items.item', 'items.service']);
        });
    }

    public function ensureTags(Order $order): Order
    {
        $order = Order::query()->with(['client', 'items.item', 'items.service', 'items.unit', 'tags'])->findOrFail($order->id);
        abort_unless($order->confirmed_piece_count, 422, 'Confirm the piece count before printing stickers.');

        return $this->syncTags($order);
    }

    public function markPrinted(Order $order): void
    {
        OrderTag::query()->where('order_id', $order->id)->whereNull('printed_at')->update([
            'printed_at' => now(),
            'floor_status' => 'checked',
        ]);
    }

    public function markPrintedMany(array $orderIds): void
    {
        if ($orderIds === []) {
            return;
        }

        OrderTag::query()->whereIn('order_id', $orderIds)->whereNull('printed_at')->update([
            'printed_at' => now(),
            'floor_status' => 'checked',
        ]);
    }

    private function syncTags(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->with(['client', 'items.item', 'items.service', 'items.unit', 'tags'])->lockForUpdate()->findOrFail($order->id);
            $client = $order->client;
            abort_unless($client && $client->client_code, 422, 'Client identity code missing');
            abort_unless($order->confirmed_piece_count, 422, 'Confirm the piece count before creating tags.');

            Client::query()->whereKey($client->id)->lockForUpdate()->first();

            $needed = (int) $order->confirmed_piece_count;
            $tags = $order->tags()->orderBy('piece_no')->get();
            $labels = $this->itemLabels($order, $needed);

            if ($tags->count() > $needed) {
                $extra = $tags->slice($needed);
                abort_if($extra->contains(fn (OrderTag $tag) => $tag->printed_at), 422, 'Cannot reduce pieces after stickers are printed.');
                OrderTag::query()->whereIn('id', $extra->pluck('id'))->delete();
                $tags = $tags->take($needed)->values();
            }

            foreach ($tags as $index => $tag) {
                if (! $tag->printed_at && ($labels[$index] ?? null) && $tag->item_label !== $labels[$index]) {
                    $tag->update(['item_label' => $labels[$index]]);
                }
            }

            $maxPiece = (int) OrderTag::query()->where('client_id', $client->id)->max('piece_no');
            for ($i = $tags->count(); $i < $needed; $i++) {
                $piece = $maxPiece + ($i - $tags->count()) + 1;
                OrderTag::query()->create([
                    'order_id' => $order->id,
                    'client_id' => $client->id,
                    'piece_no' => $piece,
                    'tag_code' => $client->client_code.'-'.str_pad((string) $piece, 3, '0', STR_PAD_LEFT),
                    'item_label' => $labels[$i] ?? 'Garment',
                    'floor_status' => 'checked',
                ]);
            }

            return $order->fresh(['tags', 'client.user', 'items.item', 'items.service']);
        });
    }

    /** @return list<string> */
    private function itemLabels(Order $order, int $needed): array
    {
        $labels = [];

        foreach ($order->items as $item) {
            $name = $item->item?->name ?: 'Garment';
            $service = $item->service?->name;
            if ($service) {
                $name .= ' · '.$service;
            }
            $unit = strtoupper((string) ($item->unit?->code ?: 'PCS'));
            $qty = (float) $item->quantity;
            $pieces = $unit === 'KG' ? max(1, (int) ceil($qty)) : max(1, (int) round($qty));
            if ($unit === 'KG') {
                $name .= ' bag';
            }
            for ($i = 0; $i < $pieces; $i++) {
                $labels[] = $name;
            }
        }

        $fallback = trim((string) $order->approx_quantity) ?: 'Garment';
        while (count($labels) < $needed) {
            $labels[] = $fallback;
        }

        return array_slice($labels, 0, $needed);
    }
}
