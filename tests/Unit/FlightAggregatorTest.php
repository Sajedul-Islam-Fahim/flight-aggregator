<?php

namespace Tests\Unit;

use App\Services\FlightData;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests – no database, no HTTP, no Laravel bootstrapping.
 * Tests the FlightData DTO and its stable ID generation logic.
 */
class FlightAggregatorTest extends TestCase
{
    /** @test */
    public function same_flight_number_and_departure_produces_same_flight_id(): void
    {
        $depart = Carbon::parse('2026-07-01T03:45:00+00:00');

        $fromA = new FlightData('EK585', 'EK', 'DAC', 'DXB', $depart, $depart->copy()->addHours(3), 0, 410.00, 'A');
        $fromB = new FlightData('EK585', 'EK', 'DAC', 'DXB', $depart, $depart->copy()->addHours(3), 0, 399.00, 'B');
        $fromC = new FlightData('EK585', 'EK', 'DAC', 'DXB', $depart, $depart->copy()->addHours(3), 0, 405.00, 'C');

        $this->assertEquals($fromA->flightId, $fromB->flightId);
        $this->assertEquals($fromB->flightId, $fromC->flightId);
    }

    /** @test */
    public function different_departure_times_produce_different_flight_ids(): void
    {
        $d1 = Carbon::parse('2026-07-01T08:00:00+00:00');
        $d2 = Carbon::parse('2026-07-01T22:10:00+00:00');

        $f1 = new FlightData('AA101', 'AA', 'DAC', 'DXB', $d1, $d1->copy()->addHours(4), 0, 320.00, 'A');
        $f2 = new FlightData('AA101', 'AA', 'DAC', 'DXB', $d2, $d2->copy()->addHours(4), 0, 320.00, 'A');

        $this->assertNotEquals($f1->flightId, $f2->flightId);
    }

    /** @test */
    public function duration_minutes_is_calculated_correctly(): void
    {
        $depart = Carbon::parse('2026-07-01T03:45:00+00:00');
        $arrive = Carbon::parse('2026-07-01T06:50:00+00:00');   // 3h 5m = 185 min

        $flight = new FlightData('EK585', 'EK', 'DAC', 'DXB', $depart, $arrive, 0, 399.00, 'B');

        $this->assertEquals(185, $flight->durationMinutes());
    }

    /** @test */
    public function flight_id_is_a_64_char_hex_string(): void
    {
        $depart = Carbon::now();
        $flight = new FlightData('XX999', 'XX', 'AAA', 'BBB', $depart, $depart->copy()->addHour(), 0, 100.00, 'X');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $flight->flightId);
    }
}
