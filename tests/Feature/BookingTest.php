<?php

namespace Tests\Feature;

use App\Models\FlightCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    // Seed a flight in the cache so booking tests don't depend on the search endpoint
    private function seedFlight(array $overrides = []): FlightCache
    {
        $flightId = hash('sha256', 'AA101' . '2026-07-01T08:00:00+00:00');

        return FlightCache::create(array_merge([
            'flight_id'       => $flightId,
            'flight_no'       => 'AA101',
            'carrier'         => 'AA',
            'origin'          => 'DAC',
            'destination'     => 'DXB',
            'depart_at'       => '2026-07-01 08:00:00',
            'arrive_at'       => '2026-07-01 12:30:00',
            'stops'           => 0,
            'price_usd'       => 320.00,
            'provider_prices' => ['A' => 320.00],
        ], $overrides));
    }

    private function validPassenger(array $overrides = []): array
    {
        return array_merge([
            'first_name'      => 'Jane',
            'last_name'       => 'Doe',
            'date_of_birth'   => '1990-05-15',
            'passport_number' => 'AB1234567',
            'nationality'     => 'BD',
        ], $overrides);
    }

    // ── POST /api/bookings ────────────────────────────────────────────────────

    /** @test */
    public function it_creates_a_booking_and_returns_a_reference(): void
    {
        $flight = $this->seedFlight();

        $response = $this->postJson('/api/bookings', [
            'flight_id'         => $flight->flight_id,
            'passengers'        => 1,
            'passenger_details' => [$this->validPassenger()],
        ]);

        $response->assertCreated()
                 ->assertJsonStructure([
                     'data' => ['reference','status','flight','passengers',
                                'total_price_usd','currency','passenger_details','booked_at'],
                     'message',
                 ]);

        $this->assertStringStartsWith('BK-', $response->json('data.reference'));
        $this->assertEquals('confirmed', $response->json('data.status'));
        $this->assertEquals(320.00, $response->json('data.total_price_usd'));
    }

    /** @test */
    public function it_calculates_total_price_for_multiple_passengers(): void
    {
        $flight = $this->seedFlight(['price_usd' => 100.00]);

        $response = $this->postJson('/api/bookings', [
            'flight_id'         => $flight->flight_id,
            'passengers'        => 3,
            'passenger_details' => array_fill(0, 3, $this->validPassenger()),
        ]);

        $response->assertCreated();
        $this->assertEquals(300.00, $response->json('data.total_price_usd'));
    }

    /** @test */
    public function it_returns_422_for_unknown_flight_id(): void
    {
        $this->postJson('/api/bookings', [
            'flight_id'         => str_repeat('a', 64),
            'passengers'        => 1,
            'passenger_details' => [$this->validPassenger()],
        ])->assertUnprocessable()
          ->assertJsonValidationErrors(['flight_id']);
    }

    /** @test */
    public function it_rejects_mismatched_passenger_count(): void
    {
        $flight = $this->seedFlight();

        $this->postJson('/api/bookings', [
            'flight_id'         => $flight->flight_id,
            'passengers'        => 2,
            'passenger_details' => [$this->validPassenger()],   // only 1, expect 2
        ])->assertUnprocessable()
          ->assertJsonValidationErrors(['passenger_details']);
    }

    /** @test */
    public function it_rejects_missing_passenger_fields(): void
    {
        $flight = $this->seedFlight();

        $this->postJson('/api/bookings', [
            'flight_id'         => $flight->flight_id,
            'passengers'        => 1,
            'passenger_details' => [['first_name' => 'Only']],  // incomplete
        ])->assertUnprocessable();
    }

    // ── GET /api/bookings/{reference} ─────────────────────────────────────────

    /** @test */
    public function it_retrieves_a_booking_by_reference(): void
    {
        $flight = $this->seedFlight();

        $create = $this->postJson('/api/bookings', [
            'flight_id'         => $flight->flight_id,
            'passengers'        => 1,
            'passenger_details' => [$this->validPassenger()],
        ]);

        $reference = $create->json('data.reference');

        $this->getJson("/api/bookings/{$reference}")
             ->assertOk()
             ->assertJsonPath('data.reference', $reference);
    }

    /** @test */
    public function it_is_case_insensitive_for_reference_lookup(): void
    {
        $flight = $this->seedFlight();

        $reference = $this->postJson('/api/bookings', [
            'flight_id'         => $flight->flight_id,
            'passengers'        => 1,
            'passenger_details' => [$this->validPassenger()],
        ])->json('data.reference');

        // lowercase should still resolve
        $this->getJson('/api/bookings/' . strtolower($reference))
             ->assertOk();
    }

    /** @test */
    public function it_returns_404_for_unknown_reference(): void
    {
        $this->getJson('/api/bookings/BK-NOTEXIST')
             ->assertNotFound();
    }
}
