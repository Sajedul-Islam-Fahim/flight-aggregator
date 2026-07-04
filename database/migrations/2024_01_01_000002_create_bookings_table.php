<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            // e.g. BK-A1B2C3D4 – human-readable, URL-safe reference
            $table->string('reference', 20)->unique();
            // FK to the stable flight identity
            $table->string('flight_id', 64);
            $table->foreign('flight_id')
                  ->references('flight_id')
                  ->on('flight_cache')
                  ->onDelete('restrict');
            $table->unsignedTinyInteger('passengers');
            // Locked-in price at booking time (price_usd * passengers)
            $table->decimal('total_price_usd', 10, 2);
            // JSON array of passenger objects
            $table->json('passenger_details');
            // pending | confirmed | cancelled
            $table->string('status', 20)->default('confirmed');
            $table->timestamps();

            $table->index('flight_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
