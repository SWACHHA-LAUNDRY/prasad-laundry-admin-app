<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('clients') && ! Schema::hasColumn('clients', 'client_code')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->string('client_code', 16)->nullable()->unique()->after('id');
            });
        }

        if (! Schema::hasTable('order_tags')) {
            Schema::create('order_tags', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
                $table->unsignedInteger('piece_no');
                $table->string('tag_code', 32)->unique();
                $table->string('item_label')->nullable();
                $table->timestamp('printed_at')->nullable();
                $table->timestamps();
                $table->unique(['client_id', 'piece_no']);
            });
        }

        $next = 1001;
        foreach (DB::table('clients')->orderBy('id')->get() as $client) {
            if (! empty($client->client_code)) {
                $numeric = (int) $client->client_code;
                if ($numeric >= $next) {
                    $next = $numeric + 1;
                }
                continue;
            }
            DB::table('clients')->where('id', $client->id)->update([
                'client_code' => (string) $next,
            ]);
            $next++;
        }

        $orders = DB::table('orders')->orderBy('id')->get();
        foreach ($orders as $order) {
            $existing = DB::table('order_tags')->where('order_id', $order->id)->count();
            if ($existing > 0) {
                continue;
            }

            $client = DB::table('clients')->where('id', $order->client_id)->first();
            if (! $client || empty($client->client_code)) {
                continue;
            }

            $count = $this->pieceCount((int) $order->id, $order->approx_quantity ?? null);
            $maxPiece = (int) DB::table('order_tags')->where('client_id', $order->client_id)->max('piece_no');
            $labels = $this->itemLabels((int) $order->id, $count);

            for ($i = 0; $i < $count; $i++) {
                $piece = $maxPiece + $i + 1;
                DB::table('order_tags')->insert([
                    'order_id' => $order->id,
                    'client_id' => $order->client_id,
                    'piece_no' => $piece,
                    'tag_code' => $client->client_code.'-'.str_pad((string) $piece, 3, '0', STR_PAD_LEFT),
                    'item_label' => $labels[$i] ?? 'Garment',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $emails = [
            'admin@swachha.local' => 'admin@swachhalaundry.com',
            'operator@swachha.local' => 'operator@swachhalaundry.com',
            'rider@swachha.local' => 'rider@swachhalaundry.com',
            'client@swachha.local' => 'client@swachhalaundry.com',
        ];
        foreach ($emails as $from => $to) {
            $taken = DB::table('users')->where('email', $to)->exists();
            if (! $taken) {
                DB::table('users')->where('email', $from)->update(['email' => $to]);
            }
        }

        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')
                ->where('setting_key', 'site_email')
                ->where('setting_value', 'hello@swachha.local')
                ->update(['setting_value' => 'hello@swachhalaundry.com']);
        }

        if (Schema::hasTable('menu_main')) {
            DB::table('menu_main')
                ->where('menu_controller', 'admin.plant')
                ->update(['menu_name' => 'Floor board', 'menu_remark' => 'Floor board']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tags');
        if (Schema::hasTable('clients') && Schema::hasColumn('clients', 'client_code')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->dropUnique(['client_code']);
                $table->dropColumn('client_code');
            });
        }
    }

    private function pieceCount(int $orderId, ?string $approx): int
    {
        $items = DB::table('order_items')->where('order_id', $orderId)->get();
        if ($items->isNotEmpty()) {
            $count = 0;
            foreach ($items as $item) {
                $qty = (float) $item->quantity;
                $unitCode = '';
                if ($item->unit_id) {
                    $unitCode = strtoupper((string) DB::table('units')->where('id', $item->unit_id)->value('code'));
                }
                if ($unitCode === 'KG') {
                    $count += max(1, (int) ceil($qty));
                } else {
                    $count += max(1, (int) round($qty));
                }
            }

            return min(200, max(1, $count));
        }

        if ($approx && preg_match('/(\d+)/', $approx, $match)) {
            return min(200, max(1, (int) $match[1]));
        }

        return 1;
    }

    /** @return list<string> */
    private function itemLabels(int $orderId, int $count): array
    {
        $labels = [];
        $items = DB::table('order_items')->where('order_id', $orderId)->get();
        foreach ($items as $item) {
            $name = 'Garment';
            if ($item->item_id) {
                $name = (string) (DB::table('items')->where('id', $item->item_id)->value('name') ?: 'Garment');
            }
            $qty = max(1, (int) round((float) $item->quantity));
            $unitCode = '';
            if ($item->unit_id) {
                $unitCode = strtoupper((string) DB::table('units')->where('id', $item->unit_id)->value('code'));
            }
            if ($unitCode === 'KG') {
                $qty = max(1, (int) ceil((float) $item->quantity));
                $name .= ' bag';
            }
            for ($i = 0; $i < $qty; $i++) {
                $labels[] = $name;
            }
        }

        while (count($labels) < $count) {
            $labels[] = 'Garment';
        }

        return array_slice($labels, 0, $count);
    }
};
