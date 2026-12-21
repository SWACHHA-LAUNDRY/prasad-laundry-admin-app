<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('rates', 'effective_from')) {
            DB::table('rates')
                ->whereNull('effective_from')
                ->update(['effective_from' => '2020-01-01']);
        }

        Schema::table('rates', function (Blueprint $table) {
            $table->index('item_id', 'rates_item_id_idx');
        });

        Schema::table('rates', function (Blueprint $table) {
            $table->dropUnique('rates_item_service_type_unit_uq');
            $table->unique(
                ['item_id', 'service_id', 'client_type', 'unit_id', 'effective_from'],
                'rates_item_service_type_unit_from_uq'
            );
        });
    }

    public function down(): void
    {
        Schema::table('rates', function (Blueprint $table) {
            $table->dropUnique('rates_item_service_type_unit_from_uq');
            $table->dropIndex('rates_item_id_idx');
            $table->unique(
                ['item_id', 'service_id', 'client_type', 'unit_id'],
                'rates_item_service_type_unit_uq'
            );
        });
    }
};
