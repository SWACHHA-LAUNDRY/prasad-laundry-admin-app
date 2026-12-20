<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rider_shifts')) {
            Schema::create('rider_shifts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rider_id')->constrained('users')->cascadeOnDelete();
                $table->dateTime('started_at');
                $table->dateTime('ended_at')->nullable();
                $table->decimal('start_lat', 10, 7)->nullable();
                $table->decimal('start_lng', 10, 7)->nullable();
                $table->decimal('end_lat', 10, 7)->nullable();
                $table->decimal('end_lng', 10, 7)->nullable();
                $table->timestamps();
                $table->index(['rider_id', 'ended_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_shifts');
    }
};
