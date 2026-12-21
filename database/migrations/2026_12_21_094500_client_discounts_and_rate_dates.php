<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (! Schema::hasColumn('coupons', 'client_id')) {
                $table->foreignId('client_id')->nullable()->after('client_type')->constrained()->nullOnDelete();
            }
            if (! Schema::hasColumn('coupons', 'auto_apply')) {
                $table->boolean('auto_apply')->default(false)->after('client_id');
            }
        });

        Schema::table('rates', function (Blueprint $table) {
            if (! Schema::hasColumn('rates', 'effective_from')) {
                $table->date('effective_from')->default('2020-01-01')->after('base_price');
            }
        });

        if (Schema::hasColumn('rates', 'effective_from')) {
            DB::table('rates')->orderBy('id')->get(['id', 'created_at'])->each(function ($row) {
                $date = $row->created_at ? substr((string) $row->created_at, 0, 10) : '2020-01-01';
                DB::table('rates')->where('id', $row->id)->update(['effective_from' => $date]);
            });
        }
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (Schema::hasColumn('coupons', 'client_id')) {
                $table->dropConstrainedForeignId('client_id');
            }
            if (Schema::hasColumn('coupons', 'auto_apply')) {
                $table->dropColumn('auto_apply');
            }
        });
    }
};
