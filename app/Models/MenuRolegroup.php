<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MenuRolegroup extends Model
{
    protected $fillable = ['name', 'role_key', 'remark', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function menus()
    {
        return $this->belongsToMany(MenuMain::class, 'menu_role_permissions', 'menu_rolegroup_id', 'menu_id');
    }
}
