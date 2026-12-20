<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderShift extends Model
{
    protected $fillable = [
        'rider_id', 'started_at', 'ended_at',
        'start_lat', 'start_lng', 'end_lat', 'end_lng',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'start_lat' => 'decimal:7',
        'start_lng' => 'decimal:7',
        'end_lat' => 'decimal:7',
        'end_lng' => 'decimal:7',
    ];

    public function rider()
    {
        return $this->belongsTo(User::class, 'rider_id');
    }
}
