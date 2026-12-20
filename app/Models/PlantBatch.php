<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlantBatch extends Model
{
    public const STATUSES = ['open', 'processing', 'done'];

    protected $fillable = [
        'batch_code', 'operation', 'status', 'notes',
    ];

    public function tags()
    {
        return $this->hasMany(OrderTag::class);
    }
}
