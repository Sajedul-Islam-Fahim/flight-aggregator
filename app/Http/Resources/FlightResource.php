<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shapes a FlightCache model for API consumers.
 *
 * $passengers is injected at construction time and stored in $this->additional
 * so toArray() can always reach it, whether the resource is rendered standalone
 * or collected inside response()->json([]).
 */
class FlightResource extends JsonResource
{
    public function __construct($resource, int $passengers = 1)
    {
        parent::__construct($resource);
        $this->additional['passengers'] = $passengers;
    }

    public function toArray(Request $request): array
    {
        $passengers = $this->additional['passengers'] ?? 1;

        return [
            'flight_id'        => $this->flight_id,
            'flight_no'        => $this->flight_no,
            'carrier'          => $this->carrier,
            'origin'           => $this->origin,
            'destination'      => $this->destination,
            'depart_at'        => $this->depart_at->toIso8601String(),
            'arrive_at'        => $this->arrive_at->toIso8601String(),
            'duration_minutes' => $this->duration_minutes,
            'stops'            => $this->stops,
            'price_per_person' => (float) $this->price_usd,
            'total_price'      => round((float) $this->price_usd * $passengers, 2),
            'currency'         => 'USD',
            'provider_prices'  => $this->provider_prices,
        ];
    }
}
