<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    protected $fillable = [
        'user_id', 'client_code', 'client_type', 'discount_percent', 'company_name', 'gstin', 'pan',
        'credit_limit', 'billing_frequency', 'preferred_payment_mode',
    ];

    protected $casts = [
        'credit_limit' => 'decimal:2',
        'discount_percent' => 'decimal:2',
    ];

    public function discountPercent(): float
    {
        return round(min(30, max(0, (float) $this->discount_percent)), 2);
    }

    public function payablePrice(float $listPrice): float
    {
        return round($listPrice * (1 - ($this->discountPercent() / 100)), 2);
    }

    protected static function booted(): void
    {
        static::creating(function (Client $client) {
            if (empty($client->client_code)) {
                $client->client_code = static::nextCode();
            }
        });
    }

    public static function nextCode(): string
    {
        $max = 1000;
        foreach (static::query()->whereNotNull('client_code')->pluck('client_code') as $code) {
            $numeric = (int) $code;
            if ($numeric > $max) {
                $max = $numeric;
            }
        }

        return (string) ($max + 1);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function addresses()
    {
        return $this->hasMany(ClientAddress::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }
}
