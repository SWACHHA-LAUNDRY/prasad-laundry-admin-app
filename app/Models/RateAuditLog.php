<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RateAuditLog extends Model
{
    protected $fillable = [
        'rate_id', 'old_price', 'new_price', 'changed_by_user_id', 'notes',
    ];

    protected $casts = [
        'old_price' => 'decimal:2',
        'new_price' => 'decimal:2',
    ];
}
