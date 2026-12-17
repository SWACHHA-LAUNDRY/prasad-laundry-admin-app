<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    protected $fillable = [
        'user_id', 'client_type', 'company_name', 'gstin', 'pan',
        'credit_limit', 'billing_frequency', 'preferred_payment_mode',
    ];

    protected $casts = ['credit_limit' => 'decimal:2'];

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
