<?php

namespace App\Services\Providers;

use App\Services\FlightData;
use Illuminate\Support\Collection;

/**
 * Every provider adapter must implement this contract.
 *
 * The aggregator only knows about this interface – it never reaches into a
 * concrete adapter. Adding a fourth provider means adding one new class that
 * implements this interface and registering it; nothing else changes.
 */
interface FlightProviderInterface
{
    /**
     * A short, unique key used in provider_prices JSON ("A", "B", "C", …).
     */
    public function key(): string;

    /**
     * Fetch and normalise flights for the given route + date.
     *
     * @return Collection<int, FlightData>
     */
    public function fetch(string $origin, string $destination, string $date): Collection;
}
