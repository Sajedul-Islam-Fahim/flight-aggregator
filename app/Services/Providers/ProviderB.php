<?php

namespace App\Services\Providers;

use App\Services\FlightData;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Provider B mock.
 *
 * Schema:
 *   { "data": [ { airline_code, origin, destination, departure_time, arrival_time,
 *                 segments, price:{amount, currency}, number } ] }
 *
 * Notable differences from Provider A:
 *   - Root key is "data", not "flights"
 *   - "segments" instead of "stops" (same semantics)
 *   - Price is a nested object {amount, currency}
 *   - datetime format: "2026-07-01 09:15" (no T, no seconds)
 */
class ProviderB implements FlightProviderInterface
{
    public function key(): string
    {
        return 'B';
    }

    public function fetch(string $origin, string $destination, string $date): Collection
    {
        $payload = $this->getPayload($origin, $destination, $date);

        return collect($payload['data'] ?? [])
            ->map(fn(array $f) => $this->normalise($f))
            ->filter()
            ->values();
    }

    private function normalise(array $f): ?FlightData
    {
        return new FlightData(
            flightNo:    $f['number'],
            carrier:     $f['airline_code'],
            origin:      $f['origin'],
            destination: $f['destination'],
            departAt:    Carbon::parse($f['departure_time']),
            arriveAt:    Carbon::parse($f['arrival_time']),
            stops:       (int) $f['segments'],
            priceUsd:    (float) $f['price']['amount'],   // currency assumed USD per spec
            providerKey: $this->key(),
        );
    }

    // ── Mock data ────────────────────────────────────────────────────────────

    private function getPayload(string $origin, string $destination, string $date): array
    {
        return [
            'data' => [
                ['airline_code'=>'BS','origin'=>'DAC','destination'=>'DXB','departure_time'=>'2026-07-01 09:15','arrival_time'=>'2026-07-01 15:00','segments'=>1,'price'=>['amount'=>295,'currency'=>'USD'],'number'=>'BS220'],
                ['airline_code'=>'BS','origin'=>'DAC','destination'=>'DXB','departure_time'=>'2026-07-01 14:30','arrival_time'=>'2026-07-01 19:20','segments'=>1,'price'=>['amount'=>265,'currency'=>'USD'],'number'=>'BS118'],
                ['airline_code'=>'EK','origin'=>'DAC','destination'=>'DXB','departure_time'=>'2026-07-01 03:45','arrival_time'=>'2026-07-01 06:50','segments'=>0,'price'=>['amount'=>399,'currency'=>'USD'],'number'=>'EK585'],
            ],
        ];
    }
}
