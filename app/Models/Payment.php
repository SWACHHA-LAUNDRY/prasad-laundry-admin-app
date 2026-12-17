<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'client_id', 'amount', 'payment_method', 'transaction_reference',
        'gateway_payment_id', 'collected_by_rider_id', 'status',
    ];

    protected $casts = ['amount' => 'decimal:2'];
}
