<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderTag extends Model
{
    protected $fillable = [
        'order_id', 'client_id', 'piece_no', 'tag_code', 'item_label', 'printed_at',
        'floor_status', 'plant_batch_id',
    ];

    protected $casts = [
        'printed_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function batch()
    {
        return $this->belongsTo(PlantBatch::class, 'plant_batch_id');
    }
}
