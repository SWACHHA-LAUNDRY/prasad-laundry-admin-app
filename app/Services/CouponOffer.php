<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Order;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CouponOffer
{
    public function assertAvailable(string $code, Client $client): Coupon
    {
        return $this->findUsable($code, $client, 0, null, false);
    }

    public function quote(string $code, Client $client, float $subtotal, ?int $orderId = null): array
    {
        $coupon = $this->findUsable($code, $client, $subtotal, $orderId);

        return $this->quotePayload($coupon, $subtotal);
    }

    public function autoQuote(Client $client, float $subtotal, ?int $orderId = null): ?array
    {
        $coupon = $this->autoCoupon($client, $subtotal, $orderId);

        return $coupon ? $this->quotePayload($coupon, $subtotal) : null;
    }

    public function autoCoupon(Client $client, float $subtotal, ?int $orderId = null, bool $checkMinimum = true): ?Coupon
    {
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $clientType = $client->client_type ?: 'retail';

        $matches = Coupon::query()
            ->where('is_active', true)
            ->where('auto_apply', true)
            ->where(function ($query) use ($client) {
                $query->whereNull('client_id')->orWhere('client_id', $client->id);
            })
            ->where(function ($query) use ($clientType) {
                $query->where('client_type', 'all')->orWhere('client_type', $clientType);
            })
            ->get()
            ->filter(function (Coupon $coupon) use ($client, $subtotal, $orderId, $checkMinimum, $today) {
                if ($coupon->starts_on && $coupon->starts_on->toDateString() > $today) {
                    return false;
                }
                if ($coupon->ends_on && $coupon->ends_on->toDateString() < $today) {
                    return false;
                }
                if ($coupon->client_id && (int) $coupon->client_id !== (int) $client->id) {
                    return false;
                }
                if ($checkMinimum && $subtotal + 0.001 < (float) $coupon->min_order_amount) {
                    return false;
                }
                $already = $orderId
                    ? CouponRedemption::query()->where('order_id', $orderId)->where('coupon_id', $coupon->id)->exists()
                    : false;
                if (! $already && $coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
                    return false;
                }

                return true;
            });

        return $matches
            ->sort(function (Coupon $left, Coupon $right) use ($subtotal) {
                $clientRank = ((int) (bool) $right->client_id) <=> ((int) (bool) $left->client_id);
                if ($clientRank !== 0) {
                    return $clientRank;
                }

                return $this->discountFor($right, max($subtotal, 0.01)) <=> $this->discountFor($left, max($subtotal, 0.01));
            })
            ->first();
    }

    public function applyToOrder(Order $order, bool $strict = false): Order
    {
        $order->loadMissing(['client', 'invoice']);
        $code = strtoupper(trim((string) $order->coupon_code));
        $subtotal = round((float) $order->subtotal, 2);

        $clientDiscount = ($order->client && $subtotal > 0)
            ? round($subtotal * ($order->client->discountPercent() / 100), 2)
            : 0.0;

        if ($code === '' && $order->client && $subtotal > 0 && ! $order->invoice && $clientDiscount > 0) {
            $order->coupon_code = null;
            $order->discount_amount = $clientDiscount;
            $order->save();

            return $order;
        }

        if ($code === '' || $subtotal <= 0 || ! $order->client) {
            if ($strict && $code !== '' && $subtotal <= 0) {
                $order->coupon_code = $code;
                $order->save();
            } elseif ((float) $order->discount_amount !== 0.0) {
                $order->discount_amount = 0;
                $order->save();
            }

            return $order;
        }

        return DB::transaction(function () use ($order, $strict, $code, $subtotal) {
            Order::query()->whereKey($order->id)->lockForUpdate()->first();

            $existing = $this->lockedRedemption($order->id);
            if ($existing) {
                return $this->keepRedemption($order, $existing, $subtotal);
            }

            try {
                $coupon = $this->findUsable($code, $order->client, $subtotal, $order->id, true, true);
                $quote = $this->quotePayload($coupon, $subtotal);
            } catch (ValidationException $exception) {
                if ($strict) {
                    throw $exception;
                }
                $order->discount_amount = 0;
                $order->save();

                return $order;
            }

            $existing = $this->lockedRedemption($order->id);
            if ($existing) {
                return $this->keepRedemption($order, $existing, $subtotal);
            }

            try {
                CouponRedemption::query()->create([
                    'coupon_id' => $coupon->id,
                    'order_id' => $order->id,
                    'client_id' => $order->client_id,
                    'discount_amount' => $quote['discount_amount'],
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                $existing = $this->lockedRedemption($order->id);
                if ($existing) {
                    return $this->keepRedemption($order, $existing, $subtotal);
                }

                throw $exception;
            }
            $coupon->increment('used_count');

            $order->coupon_code = $coupon->code;
            $order->discount_amount = $quote['discount_amount'];
            $order->save();

            return $order;
        });
    }

    private function lockedRedemption(int $orderId): ?CouponRedemption
    {
        return CouponRedemption::query()->where('order_id', $orderId)->lockForUpdate()->first();
    }

    private function keepRedemption(Order $order, CouponRedemption $existing, float $subtotal): Order
    {
        $order->discount_amount = min($subtotal, (float) $existing->discount_amount);
        $order->save();

        return $order;
    }

    private function findUsable(string $code, Client $client, float $subtotal, ?int $orderId, bool $checkMinimum = true, bool $lock = false): Coupon
    {
        $query = Coupon::query()->where('code', strtoupper(trim($code)));
        if ($lock) {
            $query->lockForUpdate();
        }
        $coupon = $query->first();
        if (! $coupon || ! $coupon->is_active) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon is not available.']);
        }

        $today = Carbon::now(config('app.timezone'))->toDateString();
        if ($coupon->starts_on && $coupon->starts_on->toDateString() > $today) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon is not active yet.']);
        }
        if ($coupon->ends_on && $coupon->ends_on->toDateString() < $today) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon has expired.']);
        }
        if ($coupon->client_id && (int) $coupon->client_id !== (int) $client->id) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon is not for this client.']);
        }
        if ($coupon->client_type !== 'all' && $coupon->client_type !== ($client->client_type ?: 'retail')) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon is not for this client type.']);
        }
        if ($checkMinimum && $subtotal + 0.001 < (float) $coupon->min_order_amount) {
            throw ValidationException::withMessages(['coupon_code' => 'Order amount is below the coupon minimum.']);
        }

        $already = $orderId
            ? CouponRedemption::query()->where('order_id', $orderId)->where('coupon_id', $coupon->id)->exists()
            : false;
        if (! $already && $coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            throw ValidationException::withMessages(['coupon_code' => 'This coupon has reached its usage limit.']);
        }

        return $coupon;
    }

    private function quotePayload(Coupon $coupon, float $subtotal): array
    {
        $discount = $this->discountFor($coupon, $subtotal);

        return [
            'code' => $coupon->code,
            'title' => $coupon->title,
            'discount_type' => $coupon->discount_type,
            'discount_value' => (float) $coupon->discount_value,
            'discount_amount' => $discount,
            'auto_apply' => (bool) $coupon->auto_apply,
            'client_id' => $coupon->client_id,
            'subtotal' => round($subtotal, 2),
            'taxable_amount' => round(max(0, $subtotal - $discount), 2),
        ];
    }

    private function discountFor(Coupon $coupon, float $subtotal): float
    {
        $raw = $coupon->discount_type === 'percent'
            ? round($subtotal * ((float) $coupon->discount_value / 100), 2)
            : round((float) $coupon->discount_value, 2);

        if ($coupon->max_discount !== null) {
            $raw = min($raw, (float) $coupon->max_discount);
        }

        return round(min($subtotal, max(0, $raw)), 2);
    }
}
