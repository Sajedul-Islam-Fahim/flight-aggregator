<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flight_cache', function (Blueprint $table) {
            $table->id();
            // Stable identifier: SHA-256 of (flight_no + departure_datetime)
            $table->string('flight_id', 64)->unique()->comment('SHA-256(flight_no + depart_at) – stable across providers');
            $table->string('flight_no', 10);
            $table->string('carrier', 5);
            $table->string('origin', 3);
            $table->string('destination', 3);
            $table->dateTime('depart_at');
            $table->dateTime('arrive_at');
            $table->unsignedTinyInteger('stops');
            // Best price seen across all providers
            $table->decimal('price_usd', 10, 2);
            // All prices seen: {"A": 310.00, "B": 295.00}
            $table->json('provider_prices');
            $table->timestamps();

            $table->index(['origin', 'destination', 'depart_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flight_cache');
    }
};
