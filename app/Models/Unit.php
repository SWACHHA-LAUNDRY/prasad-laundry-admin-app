<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    protected $fillable = ['code', 'name', 'allows_decimal', 'is_active'];

    protected $casts = [
        'allows_decimal' => 'boolean',
        'is_active' => 'boolean',
    ];
}
