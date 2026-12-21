<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'overtime_rate')) {
                $table->decimal('overtime_rate', 12, 2)->default(0)->after('basic_labour_rate');
            }
        });

        Schema::table('employee_daily_attendance', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_daily_attendance', 'overtime_hours')) {
                $table->decimal('overtime_hours', 8, 2)->default(0)->after('day_payable');
            }
            if (! Schema::hasColumn('employee_daily_attendance', 'overtime_amount')) {
                $table->decimal('overtime_amount', 12, 2)->default(0)->after('overtime_hours');
            }
            if (! Schema::hasColumn('employee_daily_attendance', 'extra_wage')) {
                $table->decimal('extra_wage', 12, 2)->default(0)->after('overtime_amount');
            }
            if (! Schema::hasColumn('employee_daily_attendance', 'extra_note')) {
                $table->string('extra_note')->nullable()->after('extra_wage');
            }
        });

        if (! Schema::hasTable('employee_wage_payments')) {
            Schema::create('employee_wage_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
                $table->date('paid_on');
                $table->decimal('amount', 12, 2);
                $table->string('payment_mode')->nullable();
                $table->string('note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['employee_id', 'paid_on']);
            });
        }

        if (! Schema::hasTable('book_vouchers')) {
            Schema::create('book_vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('voucher_no')->unique();
                $table->date('voucher_date');
                $table->string('kind', 20);
                $table->string('category', 40);
                $table->decimal('amount', 12, 2);
                $table->string('payment_mode')->nullable();
                $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
                $table->string('note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['voucher_date', 'kind']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('book_vouchers');
        Schema::dropIfExists('employee_wage_payments');
    }
};
