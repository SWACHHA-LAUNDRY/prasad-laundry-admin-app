<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = ['code', 'name', 'icon_url', 'tat_hours', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function items()
    {
        return $this->belongsToMany(Item::class, 'item_service_mappings')
            ->withPivot('is_allowed')
            ->withTimestamps();
    }
}
