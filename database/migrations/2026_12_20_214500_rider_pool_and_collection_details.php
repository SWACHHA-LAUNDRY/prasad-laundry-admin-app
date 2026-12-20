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
            if (! Schema::hasColumn('orders', 'identification_tag')) {
                $table->string('identification_tag', 80)->nullable()->after('care_instructions');
            }
            if (! Schema::hasColumn('orders', 'collection_mode')) {
                $table->string('collection_mode', 20)->nullable()->after('identification_tag');
            }
            if (! Schema::hasColumn('orders', 'collection_notes')) {
                $table->text('collection_notes')->nullable()->after('collection_mode');
            }
            if (! Schema::hasColumn('orders', 'collection_items')) {
                $table->json('collection_items')->nullable()->after('collection_notes');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            foreach (['collection_items', 'collection_notes', 'collection_mode', 'identification_tag'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
