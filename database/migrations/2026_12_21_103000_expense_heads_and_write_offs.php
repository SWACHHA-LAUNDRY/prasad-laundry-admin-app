<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('book_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('book_vouchers', 'expense_head')) {
                $table->string('expense_head', 40)->nullable()->after('category');
            }
            if (! Schema::hasColumn('book_vouchers', 'client_id')) {
                $table->foreignId('client_id')->nullable()->after('employee_id')->constrained()->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('book_vouchers', function (Blueprint $table) {
            if (Schema::hasColumn('book_vouchers', 'client_id')) {
                $table->dropConstrainedForeignId('client_id');
            }
            if (Schema::hasColumn('book_vouchers', 'expense_head')) {
                $table->dropColumn('expense_head');
            }
        });
    }
};
