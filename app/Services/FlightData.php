<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Canonical, provider-agnostic flight record.
 *
 * Every provider adapter converts its raw payload into this DTO before handing
 * results back to the aggregator. Keeping the DTO immutable (readonly) makes
 * it easy to reason about – once constructed it never changes.
 */
final readonly class FlightData
{
    public string $flightId;   // SHA-256 stable identifier

    public function __construct(
        public string $flightNo,
        public string $carrier,
        public string $origin,
        public string $destination,
        public Carbon $departAt,
        public Carbon $arriveAt,
        public int    $stops,
        public float  $priceUsd,
        public string $providerKey,   // "A" | "B" | "C" …
    ) {
        // Stable ID: hash of flight number + departure ISO string.
        // Two providers quoting EK585 at 03:45 on the same day resolve to the
        // same ID, allowing deduplication and price comparison.
        $this->flightId = hash(
            'sha256',
            $flightNo . $departAt->toIso8601String()
        );
    }

    public function durationMinutes(): int
    {
        return (int) $this->departAt->diffInMinutes($this->arriveAt);
    }
}
