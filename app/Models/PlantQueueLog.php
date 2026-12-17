<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlantQueueLog extends Model
{
    protected $fillable = [
        'order_id', 'queue', 'from_status', 'to_status', 'changed_by', 'notes',
    ];
}
