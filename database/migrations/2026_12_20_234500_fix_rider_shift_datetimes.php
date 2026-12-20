<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rider_shifts')) {
            return;
        }

        DB::statement('ALTER TABLE rider_shifts MODIFY started_at DATETIME NOT NULL');
        DB::statement('ALTER TABLE rider_shifts MODIFY ended_at DATETIME NULL');

        DB::table('rider_shifts')
            ->whereNotNull('ended_at')
            ->whereColumn('started_at', '>', 'ended_at')
            ->update(['started_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('rider_shifts')) {
            return;
        }

        DB::statement('ALTER TABLE rider_shifts MODIFY started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        DB::statement('ALTER TABLE rider_shifts MODIFY ended_at TIMESTAMP NULL DEFAULT NULL');
    }
};
