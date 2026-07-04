<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FlightSearchTest extends TestCase
{
    use RefreshDatabase;

    private string $date = '2027-07-01';

    // ── Happy path ───────────────────────────────────────────────────────────

    /** @test */
    public function it_returns_deduplicated_flights_sorted_by_price(): void
    {
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&passengers=1");

        $response->assertOk()
                 ->assertJsonStructure([
                     'data' => [['flight_id','flight_no','carrier','origin','destination',
                                 'depart_at','arrive_at','duration_minutes','stops',
                                 'price_per_person','total_price','currency','provider_prices']],
                     'meta' => ['providers','total_found','duplicates_merged','sort_by','passengers'],
                 ]);

        $data = $response->json('data');

        // 7 raw records across 3 providers; EK585 in all 3, BS220 in 2, AA101 in 2 → 6 unique
        $this->assertCount(6, $data);

        // Default sort is price ascending — compare the array to its own sorted version
        $prices = array_column($data, 'price_per_person');
        $sorted = $prices;
        sort($sorted);
        $this->assertEquals($sorted, $prices);
    }

    /** @test */
    public function it_merges_duplicate_flights_with_cheapest_price(): void
    {
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&passengers=1");
        $data = $response->json('data');

        // EK585 in A ($410), B ($399), C ($405) → best price $399
        $ek585 = collect($data)->firstWhere('flight_no', 'EK585');
        $this->assertNotNull($ek585);
        $this->assertEquals(399.00, $ek585['price_per_person']);
        $this->assertArrayHasKey('A', $ek585['provider_prices']);
        $this->assertArrayHasKey('B', $ek585['provider_prices']);
        $this->assertArrayHasKey('C', $ek585['provider_prices']);

        // BS220 in A ($310), B ($295) → best price $295
        $bs220 = collect($data)->firstWhere('flight_no', 'BS220');
        $this->assertNotNull($bs220);
        $this->assertEquals(295.00, $bs220['price_per_person']);
    }

    /** @test */
    public function it_multiplies_price_by_passenger_count(): void
    {
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&passengers=2");
        $data = $response->json('data');

        foreach ($data as $flight) {
            $expected = round($flight['price_per_person'] * 2, 2);
            $this->assertEquals($expected, $flight['total_price']);
        }
    }

    /** @test */
    public function it_filters_by_stops(): void
    {
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&stops=0");
        $data = $response->json('data');

        $this->assertNotEmpty($data);
        foreach ($data as $flight) {
            $this->assertEquals(0, $flight['stops']);
        }
    }

    /** @test */
    public function it_sorts_by_departure(): void
    {
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&sort_by=departure");
        $departures = array_column($response->json('data'), 'depart_at');
        $sorted = $departures;
        sort($sorted);
        $this->assertEquals($sorted, $departures);
    }

    /** @test */
    public function it_sorts_by_duration(): void
    {
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&sort_by=duration");
        $durations = array_column($response->json('data'), 'duration_minutes');
        $sorted = $durations;
        sort($sorted);
        $this->assertEquals($sorted, $durations);
    }

    /** @test */
    public function it_filters_by_max_price(): void
    {
        $maxPrice = 300;
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&passengers=1&max_price={$maxPrice}");
        $data = $response->json('data');

        $this->assertNotEmpty($data);
        foreach ($data as $flight) {
            $this->assertLessThanOrEqual($maxPrice, $flight['total_price']);
        }
    }

    /** @test */
    public function it_includes_provider_status_in_meta(): void
    {
        $response = $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}");
        $providers = $response->json('meta.providers');

        $this->assertArrayHasKey('A', $providers);
        $this->assertArrayHasKey('B', $providers);
        $this->assertArrayHasKey('C', $providers);
        foreach ($providers as $status) {
            $this->assertEquals('ok', $status['status']);
        }
    }

    // ── Validation ───────────────────────────────────────────────────────────

    /** @test */
    public function it_rejects_missing_required_params(): void
    {
        $this->getJson('/api/flights/search')->assertUnprocessable();
    }

    /** @test */
    public function it_rejects_invalid_iata_codes(): void
    {
        $this->getJson("/api/flights/search?from=INVALID&to=DXB&date={$this->date}")
             ->assertUnprocessable()
             ->assertJsonValidationErrors(['from']);
    }

    /** @test */
    public function it_rejects_invalid_sort_values(): void
    {
        $this->getJson("/api/flights/search?from=DAC&to=DXB&date={$this->date}&sort_by=invalid")
             ->assertUnprocessable()
             ->assertJsonValidationErrors(['sort_by']);
    }
}
