<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menu_main')) {
            return;
        }

        $exists = DB::table('menu_main')->where('menu_controller', 'admin.users')->exists();
        if ($exists) {
            return;
        }

        $parentId = DB::table('menu_main')->where('menu_name', 'Masters')->where('menu_level', 0)->value('id') ?: 0;
        $id = DB::table('menu_main')->insertGetId([
            'menu_name' => 'Users',
            'is_dropdown' => false,
            'menu_mapped_under' => $parentId,
            'menu_controller' => 'admin.users',
            'menu_icon' => 'users',
            'menu_level' => 1,
            'is_active' => true,
            'menu_remark' => 'Users',
            'menu_position' => 6,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (Schema::hasTable('menu_rolegroups') && Schema::hasTable('menu_role_permissions')) {
            $superId = DB::table('menu_rolegroups')->where('role_key', 'super_admin')->value('id');
            if ($superId) {
                DB::table('menu_role_permissions')->insert([
                    'menu_rolegroup_id' => $superId,
                    'menu_id' => $id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('menu_main')) {
            return;
        }

        $id = DB::table('menu_main')->where('menu_controller', 'admin.users')->value('id');
        if (! $id) {
            return;
        }

        if (Schema::hasTable('menu_role_permissions')) {
            DB::table('menu_role_permissions')->where('menu_id', $id)->delete();
        }
        DB::table('menu_main')->where('id', $id)->delete();
    }
};
