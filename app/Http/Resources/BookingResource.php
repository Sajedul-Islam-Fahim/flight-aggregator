<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reference'         => $this->reference,
            'status'            => $this->status,
            'flight'            => new FlightResource($this->whenLoaded('flight')),
            'passengers'        => $this->passengers,
            'total_price_usd'   => (float) $this->total_price_usd,
            'currency'          => 'USD',
            'passenger_details' => $this->passenger_details,
            'booked_at'         => $this->created_at->toIso8601String(),
        ];
    }
}
