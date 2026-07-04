<?php

use App\Http\Controllers\BookingController;
use App\Http\Controllers\FlightController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| All routes are prefixed with /api automatically by bootstrap/app.php
| (Laravel 11) or RouteServiceProvider (Laravel 10).
|
*/

// ── Flights ──────────────────────────────────────────────────────────────────
Route::prefix('flights')->group(function () {
    /**
     * GET /api/flights/search
     * Query all providers, deduplicate, sort and return results.
     */
    Route::get('search', [FlightController::class, 'search']);
});

// ── Bookings ─────────────────────────────────────────────────────────────────
Route::prefix('bookings')->group(function () {
    /**
     * POST /api/bookings
     * Create a new booking with a flight_id + passenger details.
     */
    Route::post('/', [BookingController::class, 'store']);

    /**
     * GET /api/bookings/{reference}
     * Retrieve booking by its human-readable reference (e.g. BK-A1B2C3D4).
     */
    Route::get('{reference}', [BookingController::class, 'show']);
});
