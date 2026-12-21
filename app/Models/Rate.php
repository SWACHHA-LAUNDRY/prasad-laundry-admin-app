<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rate extends Model
{
    protected $fillable = [
        'item_id', 'service_id', 'client_type', 'unit_id', 'base_price', 'effective_from', 'is_active',
    ];

    protected $casts = [
        'base_price' => 'decimal:2',
        'effective_from' => 'date',
        'is_active' => 'boolean',
    ];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function audits()
    {
        return $this->hasMany(RateAuditLog::class);
    }
}
