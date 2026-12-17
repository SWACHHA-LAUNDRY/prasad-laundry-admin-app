<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hot-path indexes for faster list/filter/save lookups.
 * FKs already index most *_id columns; this covers status/role/composite filters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index(['role', 'is_active'], 'users_role_active_idx');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->index('client_type', 'clients_client_type_idx');
        });

        Schema::table('client_addresses', function (Blueprint $table) {
            $table->index(['client_id', 'is_default'], 'client_addresses_client_default_idx');
        });

        Schema::table('items', function (Blueprint $table) {
            $table->index(['is_active', 'category'], 'items_active_category_idx');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->index('is_active', 'services_is_active_idx');
        });

        Schema::table('rates', function (Blueprint $table) {
            $table->unique(
                ['item_id', 'service_id', 'client_type', 'unit_id'],
                'rates_item_service_type_unit_uq'
            );
            $table->index(['client_type', 'is_active'], 'rates_client_type_active_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index('status', 'orders_status_idx');
            $table->index('payment_status', 'orders_payment_status_idx');
            $table->index(['client_id', 'status'], 'orders_client_status_idx');
            $table->index(['rider_id', 'status'], 'orders_rider_status_idx');
            $table->index('pickup_slot', 'orders_pickup_slot_idx');
            $table->index('created_at', 'orders_created_at_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index(['order_id', 'item_id'], 'order_items_order_item_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index('status', 'payments_status_idx');
            $table->index(['client_id', 'created_at'], 'payments_client_created_idx');
            $table->index('gateway_payment_id', 'payments_gateway_payment_id_idx');
        });

        Schema::table('client_ledgers', function (Blueprint $table) {
            $table->index(['client_id', 'id'], 'client_ledgers_client_id_idx');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->index('is_active', 'employees_is_active_idx');
        });

        Schema::table('employee_advances', function (Blueprint $table) {
            $table->index(['employee_id', 'work_date'], 'employee_advances_emp_date_idx');
        });

        Schema::table('rider_cash_settlements', function (Blueprint $table) {
            $table->index(['rider_id', 'status'], 'rider_settlements_rider_status_idx');
            $table->index('settled_at', 'rider_settlements_settled_at_idx');
        });

        Schema::table('plant_queue_logs', function (Blueprint $table) {
            $table->index(['order_id', 'created_at'], 'plant_queue_logs_order_created_idx');
            $table->index('to_status', 'plant_queue_logs_to_status_idx');
        });

        Schema::table('menu_main', function (Blueprint $table) {
            $table->index(['menu_mapped_under', 'menu_level'], 'menu_main_parent_level_idx');
            $table->index(['is_active', 'menu_position'], 'menu_main_active_pos_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_active_idx');
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->dropIndex('clients_client_type_idx');
        });
        Schema::table('client_addresses', function (Blueprint $table) {
            $table->dropIndex('client_addresses_client_default_idx');
        });
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex('items_active_category_idx');
        });
        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex('services_is_active_idx');
        });
        Schema::table('rates', function (Blueprint $table) {
            $table->dropUnique('rates_item_service_type_unit_uq');
            $table->dropIndex('rates_client_type_active_idx');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_status_idx');
            $table->dropIndex('orders_payment_status_idx');
            $table->dropIndex('orders_client_status_idx');
            $table->dropIndex('orders_rider_status_idx');
            $table->dropIndex('orders_pickup_slot_idx');
            $table->dropIndex('orders_created_at_idx');
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_order_item_idx');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_status_idx');
            $table->dropIndex('payments_client_created_idx');
            $table->dropIndex('payments_gateway_payment_id_idx');
        });
        Schema::table('client_ledgers', function (Blueprint $table) {
            $table->dropIndex('client_ledgers_client_id_idx');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex('employees_is_active_idx');
        });
        Schema::table('employee_advances', function (Blueprint $table) {
            $table->dropIndex('employee_advances_emp_date_idx');
        });
        Schema::table('rider_cash_settlements', function (Blueprint $table) {
            $table->dropIndex('rider_settlements_rider_status_idx');
            $table->dropIndex('rider_settlements_settled_at_idx');
        });
        Schema::table('plant_queue_logs', function (Blueprint $table) {
            $table->dropIndex('plant_queue_logs_order_created_idx');
            $table->dropIndex('plant_queue_logs_to_status_idx');
        });
        Schema::table('menu_main', function (Blueprint $table) {
            $table->dropIndex('menu_main_parent_level_idx');
            $table->dropIndex('menu_main_active_pos_idx');
        });
    }
};
