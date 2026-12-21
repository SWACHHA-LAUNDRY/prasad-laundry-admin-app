<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code', 'title', 'discount_type', 'discount_value', 'client_type', 'client_id', 'auto_apply',
        'min_order_amount', 'max_discount', 'starts_on', 'ends_on',
        'usage_limit', 'used_count', 'is_active',
    ];

    protected $casts = [
        'discount_value' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'usage_limit' => 'integer',
        'used_count' => 'integer',
        'is_active' => 'boolean',
        'auto_apply' => 'boolean',
        'client_id' => 'integer',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function redemptions()
    {
        return $this->hasMany(CouponRedemption::class);
    }
}
