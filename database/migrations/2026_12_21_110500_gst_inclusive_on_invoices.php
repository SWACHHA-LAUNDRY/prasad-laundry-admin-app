<?php

use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'gst_inclusive')) {
                $table->boolean('gst_inclusive')->default(false)->after('gst_rate');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'gst_inclusive')) {
                $table->boolean('gst_inclusive')->default(false)->after('gst_rate');
            }
        });

        DB::table('invoices')->update(['gst_inclusive' => false]);
        DB::table('orders')->update(['gst_inclusive' => false]);

        if (SystemSetting::query()->where('setting_key', 'gst_inclusive')->doesntExist()) {
            SystemSetting::setValue('gst_inclusive', '0');
        }
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'gst_inclusive')) {
                $table->dropColumn('gst_inclusive');
            }
        });
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'gst_inclusive')) {
                $table->dropColumn('gst_inclusive');
            }
        });
    }
};
