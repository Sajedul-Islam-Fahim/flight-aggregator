<?php

namespace App\Services\Providers;

use App\Services\FlightData;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Provider C mock.
 *
 * Schema:
 *   { "results": [ { iata, route:{src,dst}, times:{dep,arr}, layovers, total_price,
 *                    currency, code } ] }
 *
 * Notable differences:
 *   - Root key is "results"
 *   - "iata" instead of carrier / airline_code
 *   - route is a nested object with src/dst
 *   - times are UNIX timestamps (seconds), not datetime strings
 *   - "layovers" instead of stops / segments
 *   - "code" instead of flight_no / number
 */
class ProviderC implements FlightProviderInterface
{
    public function key(): string
    {
        return 'C';
    }

    public function fetch(string $origin, string $destination, string $date): Collection
    {
        $payload = $this->getPayload($origin, $destination, $date);

        return collect($payload['results'] ?? [])
            ->map(fn(array $f) => $this->normalise($f))
            ->filter()
            ->values();
    }

    private function normalise(array $f): ?FlightData
    {
        return new FlightData(
            flightNo:    $f['code'],
            carrier:     $f['iata'],
            origin:      $f['route']['src'],
            destination: $f['route']['dst'],
            departAt:    Carbon::createFromTimestamp($f['times']['dep']),
            arriveAt:    Carbon::createFromTimestamp($f['times']['arr']),
            stops:       (int) $f['layovers'],
            priceUsd:    (float) $f['total_price'],
            providerKey: $this->key(),
        );
    }

    // ── Mock data ────────────────────────────────────────────────────────────

    private function getPayload(string $origin, string $destination, string $date): array
    {
        return [
            'results' => [
                ['iata'=>'AA','route'=>['src'=>'DAC','dst'=>'DXB'],'times'=>['dep'=>1782892800,'arr'=>1782909000],'layovers'=>0,'total_price'=>335,'currency'=>'USD','code'=>'AA101'],
                ['iata'=>'CJ','route'=>['src'=>'DAC','dst'=>'DXB'],'times'=>['dep'=>1782885600,'arr'=>1782903600],'layovers'=>2,'total_price'=>270,'currency'=>'USD','code'=>'CJ300'],
                ['iata'=>'EK','route'=>['src'=>'DAC','dst'=>'DXB'],'times'=>['dep'=>1782877500,'arr'=>1782888600],'layovers'=>0,'total_price'=>405,'currency'=>'USD','code'=>'EK585'],
            ],
        ];
    }
}
