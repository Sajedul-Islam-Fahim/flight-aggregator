<?php

namespace App\Services\Providers;

use App\Services\FlightData;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Provider A mock.
 *
 * Real implementation: swap getPayload() for an HTTP call to the provider URL.
 * The normalise() method and everything above it stay identical.
 *
 * Schema:
 *   { "flights": [ { carrier, from, to, depart, arrive, stops, fare_usd, flight_no } ] }
 */
class ProviderA implements FlightProviderInterface
{
    public function key(): string
    {
        return 'A';
    }

    public function fetch(string $origin, string $destination, string $date): Collection
    {
        $payload = $this->getPayload($origin, $destination, $date);

        return collect($payload['flights'] ?? [])
            ->map(fn(array $f) => $this->normalise($f))
            ->filter()            // drop any null (mismatched route)
            ->values();
    }

    private function normalise(array $f): ?FlightData
    {
        return new FlightData(
            flightNo:    $f['flight_no'],
            carrier:     $f['carrier'],
            origin:      $f['from'],
            destination: $f['to'],
            departAt:    Carbon::parse($f['depart']),
            arriveAt:    Carbon::parse($f['arrive']),
            stops:       (int) $f['stops'],
            priceUsd:    (float) $f['fare_usd'],
            providerKey: $this->key(),
        );
    }

    // ── Mock data ────────────────────────────────────────────────────────────

    private function getPayload(string $origin, string $destination, string $date): array
    {
        // In production: return Http::get($this->baseUrl, compact('origin','destination','date'))->json();
        return [
            'flights' => [
                ['carrier'=>'AA','from'=>'DAC','to'=>'DXB','depart'=>'2026-07-01T08:00:00','arrive'=>'2026-07-01T12:30:00','stops'=>0,'fare_usd'=>320.00,'flight_no'=>'AA101'],
                ['carrier'=>'AA','from'=>'DAC','to'=>'DXB','depart'=>'2026-07-01T22:10:00','arrive'=>'2026-07-02T02:40:00','stops'=>0,'fare_usd'=>280.00,'flight_no'=>'AA205'],
                ['carrier'=>'BS','from'=>'DAC','to'=>'DXB','depart'=>'2026-07-01T09:15:00','arrive'=>'2026-07-01T15:00:00','stops'=>1,'fare_usd'=>310.00,'flight_no'=>'BS220'],
                ['carrier'=>'EK','from'=>'DAC','to'=>'DXB','depart'=>'2026-07-01T03:45:00','arrive'=>'2026-07-01T06:50:00','stops'=>0,'fare_usd'=>410.00,'flight_no'=>'EK585'],
            ],
        ];
    }
}
