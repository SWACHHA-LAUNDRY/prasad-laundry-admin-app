<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuMain extends Model
{
    protected $table = 'menu_main';

    protected $fillable = [
        'menu_level',
        'is_dropdown',
        'menu_name',
        'menu_mapped_under',
        'menu_controller',
        'menu_icon',
        'is_active',
        'menu_remark',
        'menu_position',
    ];

    protected $casts = [
        'is_dropdown' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function children()
    {
        return $this->hasMany(self::class, 'menu_mapped_under')->orderBy('menu_position');
    }
}
