<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            if (! Schema::hasColumn('services', 'public_blurb')) {
                $table->string('public_blurb', 280)->nullable()->after('name');
            }
            if (! Schema::hasColumn('services', 'show_rate_retail')) {
                $table->boolean('show_rate_retail')->default(false)->after('available_commercial');
            }
            if (! Schema::hasColumn('services', 'show_rate_commercial')) {
                $table->boolean('show_rate_commercial')->default(false)->after('show_rate_retail');
            }
        });

        $blurbs = [
            'WASH_FOLD' => 'Everyday clothes washed, dried, and folded, ready for the cupboard.',
            'WASH_IRON' => 'Washed and pressed so shirts and formals are ready to wear.',
            'DRY_CLEAN' => 'Gentle care for suits, sarees, and delicate fabrics.',
            'STEAM_PRESS' => 'Steam finish for clothes that only need pressing.',
            'SHOE_CARE' => 'Sports shoes cleaned and refreshed.',
        ];

        foreach ($blurbs as $code => $blurb) {
            DB::table('services')
                ->where('code', $code)
                ->where(function ($query) {
                    $query->whereNull('public_blurb')->orWhere('public_blurb', '');
                })
                ->update(['public_blurb' => $blurb]);
        }

        $oldAbout = 'We handle wash, iron, dry cleaning, and more with care. Retail and commercial clients get clear pricing and reliable turnaround.';
        $newAbout = 'SWACHHA Laundry picks up, cleans, and returns clothes for homes and businesses. Regular clients book a doorstep pickup. Hotels, clinics, and offices can arrange commercial collection. Each order is tagged and tracked through to a finished delivery.';

        $about = DB::table('system_settings')->where('setting_key', 'site_about')->value('setting_value');
        if ($about === null || $about === '' || $about === $oldAbout) {
            DB::table('system_settings')->updateOrInsert(
                ['setting_key' => 'site_about'],
                ['setting_value' => $newAbout, 'is_encrypted' => false, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            foreach (['public_blurb', 'show_rate_retail', 'show_rate_commercial'] as $column) {
                if (Schema::hasColumn('services', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
