<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'discount_percent')) {
                $table->decimal('discount_percent', 5, 2)->default(0)->after('client_type');
            }
        });

        Schema::table('book_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('book_vouchers', 'account')) {
                $table->string('account', 20)->default('cash')->after('payment_mode');
            }
            if (! Schema::hasColumn('book_vouchers', 'from_account')) {
                $table->string('from_account', 20)->nullable()->after('account');
            }
            if (! Schema::hasColumn('book_vouchers', 'to_account')) {
                $table->string('to_account', 20)->nullable()->after('from_account');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'discount_percent')) {
                $table->dropColumn('discount_percent');
            }
        });

        Schema::table('book_vouchers', function (Blueprint $table) {
            foreach (['account', 'from_account', 'to_account'] as $column) {
                if (Schema::hasColumn('book_vouchers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
