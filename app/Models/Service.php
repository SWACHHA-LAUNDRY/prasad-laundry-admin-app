<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = [
        'code',
        'name',
        'public_blurb',
        'icon_url',
        'tat_hours',
        'is_active',
        'available_retail',
        'available_commercial',
        'show_rate_retail',
        'show_rate_commercial',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'available_retail' => 'boolean',
        'available_commercial' => 'boolean',
        'show_rate_retail' => 'boolean',
        'show_rate_commercial' => 'boolean',
    ];

    public function offeredTo(?string $clientType): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $clientType === 'commercial'
            ? (bool) $this->available_commercial
            : (bool) $this->available_retail;
    }

    public function items()
    {
        return $this->belongsToMany(Item::class, 'item_service_mappings')
            ->withPivot('is_allowed')
            ->withTimestamps();
    }
}
