<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'confirmed_piece_count')) {
                    $table->unsignedInteger('confirmed_piece_count')->nullable()->after('approx_quantity');
                }
                if (! Schema::hasColumn('orders', 'piece_confirmed_by')) {
                    $table->foreignId('piece_confirmed_by')->nullable()->after('confirmed_piece_count')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('orders', 'piece_confirmed_role')) {
                    $table->string('piece_confirmed_role', 20)->nullable()->after('piece_confirmed_by');
                }
                if (! Schema::hasColumn('orders', 'piece_confirmed_at')) {
                    $table->timestamp('piece_confirmed_at')->nullable()->after('piece_confirmed_role');
                }
            });
        }

        if (! Schema::hasTable('plant_batches')) {
            Schema::create('plant_batches', function (Blueprint $table) {
                $table->id();
                $table->string('batch_code')->unique();
                $table->string('operation', 40)->default('MIXED');
                $table->string('status', 20)->default('open');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('order_tags')) {
            Schema::table('order_tags', function (Blueprint $table) {
                if (! Schema::hasColumn('order_tags', 'floor_status')) {
                    $table->string('floor_status', 20)->default('checked')->after('item_label');
                }
                if (! Schema::hasColumn('order_tags', 'plant_batch_id')) {
                    $table->foreignId('plant_batch_id')->nullable()->after('floor_status')->constrained('plant_batches')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('order_tags') && Schema::hasColumn('orders', 'confirmed_piece_count')) {
            $counts = DB::table('order_tags')
                ->select('order_id', DB::raw('COUNT(*) as piece_count'))
                ->groupBy('order_id')
                ->get();

            foreach ($counts as $row) {
                DB::table('orders')
                    ->where('id', $row->order_id)
                    ->whereNull('confirmed_piece_count')
                    ->update([
                        'confirmed_piece_count' => $row->piece_count,
                        'piece_confirmed_role' => 'admin',
                        'piece_confirmed_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_tags')) {
            Schema::table('order_tags', function (Blueprint $table) {
                if (Schema::hasColumn('order_tags', 'plant_batch_id')) {
                    $table->dropConstrainedForeignId('plant_batch_id');
                }
                if (Schema::hasColumn('order_tags', 'floor_status')) {
                    $table->dropColumn('floor_status');
                }
            });
        }

        Schema::dropIfExists('plant_batches');

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'piece_confirmed_by')) {
                    $table->dropConstrainedForeignId('piece_confirmed_by');
                }
                foreach (['confirmed_piece_count', 'piece_confirmed_role', 'piece_confirmed_at'] as $column) {
                    if (Schema::hasColumn('orders', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
