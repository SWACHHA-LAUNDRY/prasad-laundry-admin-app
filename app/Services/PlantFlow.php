<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderTag;

class PlantFlow
{
    public const OPERATIONS = ['WASH', 'DRY_CLEAN', 'IRON', 'PACK', 'MIXED'];

    public function readyForLaundry(Order $order): bool
    {
        $order->loadCount('tags');
        $unprinted = OrderTag::query()->where('order_id', $order->id)->whereNull('printed_at')->count();

        return (bool) $order->confirmed_piece_count && $order->tags_count > 0 && $unprinted === 0;
    }

    /** @return array{next_status: ?string, next_label: ?string, blocked_reason: ?string} */
    public function action(Order $order, ?bool $ready = null): array
    {
        $ready ??= $this->readyForLaundry($order);

        return match ($order->status) {
            'ORDER_PLACED' => $order->rider_id
                ? ['next_status' => 'RIDER_ASSIGNED', 'next_label' => 'Send to pickup', 'blocked_reason' => null]
                : ['next_status' => 'RECEIVED_AT_FACILITY', 'next_label' => 'Receive at shop', 'blocked_reason' => 'Nearby riders can claim this, or receive a walk-in here.'],
            'RIDER_ASSIGNED' => ['next_status' => 'OUT_FOR_PICKUP', 'next_label' => 'Start pickup', 'blocked_reason' => null],
            'OUT_FOR_PICKUP' => ['next_status' => 'PICKED_UP', 'next_label' => 'Mark collected', 'blocked_reason' => null],
            'PICKED_UP' => ['next_status' => 'RECEIVED_AT_FACILITY', 'next_label' => 'Mark received', 'blocked_reason' => null],
            'RECEIVED_AT_FACILITY' => $ready
                ? ['next_status' => 'IN_PROCESSING', 'next_label' => 'Send to laundry', 'blocked_reason' => null]
                : ['next_status' => null, 'next_label' => null, 'blocked_reason' => $order->confirmed_piece_count ? 'Print stickers before laundry.' : 'Confirm the piece count before laundry.'],
            'PACKED_AND_INVOICED' => ['next_status' => 'OUT_FOR_DELIVERY', 'next_label' => 'Dispatch', 'blocked_reason' => null],
            'OUT_FOR_DELIVERY' => $order->laundry_collected_at
                ? ['next_status' => 'DELIVERED', 'next_label' => 'Mark delivered', 'blocked_reason' => null]
                : ['next_status' => null, 'next_label' => null, 'blocked_reason' => 'Rider must confirm the pieces collected from laundry.'],
            default => ['next_status' => null, 'next_label' => null, 'blocked_reason' => $order->status === 'IN_PROCESSING' ? 'Finish the laundry batch to complete this work.' : null],
        };
    }

    public function assertMove(Order $order, string $to): void
    {
        $ready = $this->readyForLaundry($order);
        $action = $this->action($order, $ready);

        abort_unless($action['next_status'] === $to, 422, $action['blocked_reason'] ?: 'Move this order to the next production step only.');

        if ($to === 'IN_PROCESSING') {
            abort_unless($ready, 422, 'Confirm pieces and print stickers before laundry.');
        }

        if ($to === 'PACKED_AND_INVOICED') {
            abort(422, 'Finish the laundry batch before marking work complete.');
        }
    }
}
