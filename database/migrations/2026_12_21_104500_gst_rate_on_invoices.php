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
            if (! Schema::hasColumn('invoices', 'gst_rate')) {
                $table->decimal('gst_rate', 5, 2)->nullable()->after('taxable_amount');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'gst_rate')) {
                $table->decimal('gst_rate', 5, 2)->nullable()->after('tax_amount');
            }
        });

        foreach (DB::table('invoices')->get() as $invoice) {
            $taxable = (float) $invoice->taxable_amount;
            $tax = (float) $invoice->cgst_amount + (float) $invoice->sgst_amount + (float) $invoice->igst_amount;
            $rate = ($taxable > 0 && $tax > 0) ? round(($tax / $taxable) * 100, 2) : 0;
            DB::table('invoices')->where('id', $invoice->id)->update(['gst_rate' => $rate]);
            DB::table('orders')->where('id', $invoice->order_id)->update(['gst_rate' => $rate]);
        }

        foreach (DB::table('orders')->whereNull('gst_rate')->get() as $order) {
            $discount = (float) ($order->discount_amount ?? 0);
            $taxable = max(0, (float) $order->subtotal - $discount);
            $tax = (float) $order->tax_amount;
            if ($taxable > 0 && $tax > 0) {
                DB::table('orders')->where('id', $order->id)->update([
                    'gst_rate' => round(($tax / $taxable) * 100, 2),
                ]);
            }
        }

        if (SystemSetting::query()->where('setting_key', 'gst_rate')->doesntExist()) {
            SystemSetting::setValue('gst_rate', '0');
        }
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'gst_rate')) {
                $table->dropColumn('gst_rate');
            }
        });
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'gst_rate')) {
                $table->dropColumn('gst_rate');
            }
        });
    }
};
