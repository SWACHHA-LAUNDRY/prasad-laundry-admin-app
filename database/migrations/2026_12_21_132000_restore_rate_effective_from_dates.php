<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('rates', 'effective_from')) {
            return;
        }

        DB::table('rates')
            ->whereDate('effective_from', '2020-01-01')
            ->orderBy('id')
            ->get(['id', 'item_id', 'service_id', 'client_type', 'unit_id', 'created_at'])
            ->each(function ($row) {
                if (! $row->created_at) {
                    return;
                }

                $date = substr((string) $row->created_at, 0, 10);
                if ($date === '' || $date === '2020-01-01') {
                    return;
                }

                $taken = DB::table('rates')
                    ->where('item_id', $row->item_id)
                    ->where('service_id', $row->service_id)
                    ->where('client_type', $row->client_type)
                    ->where('unit_id', $row->unit_id)
                    ->whereDate('effective_from', $date)
                    ->where('id', '!=', $row->id)
                    ->exists();

                if ($taken) {
                    return;
                }

                DB::table('rates')->where('id', $row->id)->update(['effective_from' => $date]);
            });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('rates', 'effective_from')) {
            return;
        }

        DB::table('rates')
            ->orderBy('id')
            ->get(['id', 'effective_from', 'created_at'])
            ->each(function ($row) {
                if (! $row->created_at || ! $row->effective_from) {
                    return;
                }

                $created = substr((string) $row->created_at, 0, 10);
                $effective = substr((string) $row->effective_from, 0, 10);
                if ($created !== '' && $created === $effective) {
                    DB::table('rates')->where('id', $row->id)->update(['effective_from' => '2020-01-01']);
                }
            });
    }
};
