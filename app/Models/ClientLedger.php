<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientLedger extends Model
{
    protected $fillable = [
        'client_id', 'order_id', 'transaction_type', 'amount', 'payment_mode', 'balance', 'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance' => 'decimal:2',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
