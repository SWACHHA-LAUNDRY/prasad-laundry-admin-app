<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'laundry_collected_at')) {
                $table->timestamp('laundry_collected_at')->nullable()->after('collection_items');
            }
            if (! Schema::hasColumn('orders', 'laundry_collected_pieces')) {
                $table->unsignedSmallInteger('laundry_collected_pieces')->nullable()->after('laundry_collected_at');
            }
            if (! Schema::hasColumn('orders', 'laundry_handed_at')) {
                $table->timestamp('laundry_handed_at')->nullable()->after('laundry_collected_pieces');
            }
            if (! Schema::hasColumn('orders', 'laundry_handed_pieces')) {
                $table->unsignedSmallInteger('laundry_handed_pieces')->nullable()->after('laundry_handed_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            foreach (['laundry_handed_pieces', 'laundry_handed_at', 'laundry_collected_pieces', 'laundry_collected_at'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
