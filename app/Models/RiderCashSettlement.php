<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderCashSettlement extends Model
{
    protected $fillable = [
        'rider_id', 'collected_amount', 'deposited_amount', 'discrepancy',
        'verified_by_admin_id', 'status', 'settled_at',
    ];

    protected $casts = [
        'collected_amount' => 'decimal:2',
        'deposited_amount' => 'decimal:2',
        'discrepancy' => 'decimal:2',
        'settled_at' => 'datetime',
    ];

    public function rider()
    {
        return $this->belongsTo(User::class, 'rider_id');
    }
}
