<?php

namespace App\Services;

use App\Exceptions\FlightNotFoundException;
use App\Models\Booking;
use App\Models\FlightCache;
use Illuminate\Support\Str;

class BookingService
{
    /**
     * Create and persist a booking.
     *
     * @param  string $flightId      Stable flight identifier from the search response
     * @param  int    $passengers    Number of passengers
     * @param  array  $passengerDetails  Array of passenger objects
     * @return Booking
     *
     * @throws FlightNotFoundException  When flight_id does not exist in cache
     */
    public function create(string $flightId, int $passengers, array $passengerDetails): Booking
    {
        $flight = FlightCache::where('flight_id', $flightId)->first();

        if (!$flight) {
            throw new FlightNotFoundException(
                "Flight '{$flightId}' not found. Please search again to get a fresh flight list."
            );
        }

        $booking = Booking::create([
            'reference'         => $this->generateReference(),
            'flight_id'         => $flightId,
            'passengers'        => $passengers,
            'total_price_usd'   => round($flight->price_usd * $passengers, 2),
            'passenger_details' => $passengerDetails,
            'status'            => 'confirmed',
        ]);

        // Eager-load the flight for the response resource
        $booking->load('flight');

        return $booking;
    }

    /**
     * Retrieve a booking by its human-readable reference.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findByReference(string $reference): Booking
    {
        return Booking::with('flight')
                      ->where('reference', strtoupper($reference))
                      ->firstOrFail();
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Generate a unique, URL-safe booking reference.
     * Format: BK-XXXXXXXX  (BK prefix + 8 uppercase hex chars)
     * Collision probability is negligible for typical booking volumes.
     */
    private function generateReference(): string
    {
        do {
            $ref = 'BK-' . strtoupper(Str::random(8));
        } while (Booking::where('reference', $ref)->exists());

        return $ref;
    }
}
