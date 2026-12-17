<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    protected $fillable = ['code', 'name', 'category', 'unit_id', 'image_url', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function services()
    {
        return $this->belongsToMany(Service::class, 'item_service_mappings')
            ->withPivot('is_allowed')
            ->withTimestamps();
    }
}
