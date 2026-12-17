<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key')->unique();
            $table->text('setting_value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });

        Schema::create('menu_rolegroups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('role_key')->unique();
            $table->text('remark')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_main', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('menu_level')->default(0);
            $table->boolean('is_dropdown')->default(false);
            $table->string('menu_name');
            $table->unsignedBigInteger('menu_mapped_under')->default(0);
            $table->string('menu_controller')->nullable();
            $table->string('menu_icon')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('menu_remark')->nullable();
            $table->unsignedInteger('menu_position')->default(0);
            $table->timestamps();
        });

        Schema::create('menu_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_rolegroup_id')->constrained('menu_rolegroups')->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained('menu_main')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['menu_rolegroup_id', 'menu_id']);
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('client_type', ['retail', 'commercial'])->default('retail');
            $table->string('company_name')->nullable();
            $table->string('gstin')->nullable();
            $table->string('pan')->nullable();
            $table->decimal('credit_limit', 12, 2)->default(0);
            $table->enum('billing_frequency', ['per_order', 'weekly', 'monthly'])->default('per_order');
            $table->string('preferred_payment_mode')->nullable();
            $table->timestamps();
        });

        Schema::create('client_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->string('address_line');
            $table->string('city')->nullable();
            $table->string('pin_code', 12)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->boolean('allows_decimal')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->foreignId('unit_id')->constrained('units');
            $table->string('image_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('icon_url')->nullable();
            $table->unsignedInteger('tat_hours')->default(24);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('item_service_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_allowed')->default(true);
            $table->timestamps();
            $table->unique(['item_id', 'service_id']);
        });

        Schema::create('rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->enum('client_type', ['retail', 'commercial'])->default('retail');
            $table->foreignId('unit_id')->constrained('units');
            $table->decimal('base_price', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('rate_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_id')->constrained('rates')->cascadeOnDelete();
            $table->decimal('old_price', 12, 2)->nullable();
            $table->decimal('new_price', 12, 2);
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->unique();
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('rider_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('address_id')->nullable()->constrained('client_addresses')->nullOnDelete();
            $table->string('status')->default('ORDER_PLACED');
            $table->enum('booking_mode', ['direct', 'itemized'])->default('direct');
            $table->timestamp('pickup_slot')->nullable();
            $table->string('approx_quantity')->nullable();
            $table->text('care_instructions')->nullable();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('payment_status')->default('pending');
            $table->string('payment_mode')->nullable();
            $table->string('weight_photo_url')->nullable();
            $table->string('zone')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('total_price', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('invoice_number')->unique();
            $table->decimal('taxable_amount', 12, 2)->default(0);
            $table->decimal('cgst_amount', 12, 2)->default(0);
            $table->decimal('sgst_amount', 12, 2)->default(0);
            $table->decimal('igst_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('pdf_url')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('payment_method');
            $table->string('transaction_reference')->nullable();
            $table->string('gateway_payment_id')->nullable();
            $table->foreignId('collected_by_rider_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('client_ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('transaction_type', ['debit', 'credit']);
            $table->decimal('amount', 12, 2);
            $table->string('payment_mode')->nullable();
            $table->decimal('balance', 12, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('department')->nullable();
            $table->decimal('basic_labour_rate', 12, 2)->default(0);
            $table->date('join_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_daily_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->enum('status', ['present', 'half_day', 'absent'])->default('present');
            $table->decimal('day_factor', 3, 2)->default(1);
            $table->decimal('day_payable', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });

        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->decimal('amount', 12, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('employee_daily_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->decimal('day_payable', 12, 2)->default(0);
            $table->decimal('total_advance', 12, 2)->default(0);
            $table->decimal('net_payable', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('payment_mode')->nullable();
            $table->string('reference')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('nominated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });

        Schema::create('rider_cash_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rider_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('collected_amount', 12, 2)->default(0);
            $table->decimal('deposited_amount', 12, 2)->default(0);
            $table->decimal('discrepancy', 12, 2)->default(0);
            $table->foreignId('verified_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('plant_queue_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('queue')->nullable();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plant_queue_logs');
        Schema::dropIfExists('rider_cash_settlements');
        Schema::dropIfExists('employee_daily_payments');
        Schema::dropIfExists('employee_advances');
        Schema::dropIfExists('employee_daily_attendance');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('client_ledgers');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('rate_audit_logs');
        Schema::dropIfExists('rates');
        Schema::dropIfExists('item_service_mappings');
        Schema::dropIfExists('services');
        Schema::dropIfExists('items');
        Schema::dropIfExists('units');
        Schema::dropIfExists('client_addresses');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('menu_role_permissions');
        Schema::dropIfExists('menu_main');
        Schema::dropIfExists('menu_rolegroups');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('jobs');
    }
};
