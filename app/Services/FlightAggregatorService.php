<?php

namespace App\Services;

use App\Models\FlightCache;
use App\Services\Providers\FlightProviderInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Core aggregation service.
 *
 * Responsibilities:
 *   1. Fan out search requests to all registered providers (in parallel when
 *      a real HTTP client supports it; sequentially here for simplicity).
 *   2. Normalise every response into FlightData DTOs.
 *   3. Deduplicate: same flight number + departure time → one record.
 *      When duplicates exist, keep the lowest price seen.
 *   4. Persist results into flight_cache so the booking endpoint can validate
 *      a flight_id without calling providers again.
 *   5. Apply sorting / filtering requested by the caller.
 *   6. Return both the flights and a meta block (provider statuses).
 */
class FlightAggregatorService
{
    /** @var FlightProviderInterface[] */
    private array $providers;

    public function __construct(FlightProviderInterface ...$providers)
    {
        $this->providers = $providers;
    }

    /**
     * Search across all providers and return deduplicated, sorted results.
     *
     * @return array{ flights: Collection<int, FlightCache>, meta: array }
     */
    public function search(
        string  $origin,
        string  $destination,
        string  $date,
        int     $passengers  = 1,
        string  $sortBy      = 'price',   // price | duration | departure
        ?string $filterStops = null,      // "0" | "1" | "2+" | null = all
        ?float  $maxPrice    = null,
    ): array {
        [$allFlights, $providerMeta] = $this->fetchFromAllProviders($origin, $destination, $date);

        // Deduplicate & persist
        $cached = $this->deduplicateAndPersist($allFlights);

        // Apply filters
        $results = $this->applyFilters($cached, $passengers, $filterStops, $maxPrice);

        // Apply sort
        $results = $this->applySort($results, $sortBy, $passengers);

        return [
            'flights'  => $results,
            'meta'     => [
                'providers'         => $providerMeta,
                'total_found'       => $results->count(),
                'duplicates_merged' => $allFlights->count() - $cached->count(),
                'sort_by'           => $sortBy,
                'passengers'        => $passengers,
            ],
        ];
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    /**
     * Call every provider; collect results and per-provider status.
     *
     * @return array{ 0: Collection<int, FlightData>, 1: array }
     */
    private function fetchFromAllProviders(string $origin, string $destination, string $date): array
    {
        $all  = collect();
        $meta = [];

        foreach ($this->providers as $provider) {
            try {
                $flights = $provider->fetch($origin, $destination, $date);
                $all     = $all->merge($flights);

                $meta[$provider->key()] = [
                    'status' => 'ok',
                    'count'  => $flights->count(),
                ];
            } catch (Throwable $e) {
                // Provider failure is non-fatal – log and continue.
                Log::warning("Provider {$provider->key()} failed: {$e->getMessage()}");

                $meta[$provider->key()] = [
                    'status' => 'error',
                    'error'  => $e->getMessage(),
                    'count'  => 0,
                ];
            }
        }

        return [$all, $meta];
    }

    /**
     * Deduplicate by flight_id.
     *
     * When the same flight appears in multiple providers:
     *   - Keep the lowest price (best deal for the user).
     *   - Record all provider prices in provider_prices JSON.
     *
     * Uses an upsert so repeated searches don't create duplicate DB rows.
     *
     * @param  Collection<int, FlightData> $flights
     * @return Collection<int, FlightCache>
     */
    private function deduplicateAndPersist(Collection $flights): Collection
    {
        // Group by stable flight_id
        $grouped = $flights->groupBy(fn(FlightData $f) => $f->flightId);

        $rows = $grouped->map(function (Collection $group) {
            /** @var FlightData $cheapest */
            $cheapest = $group->sortBy('priceUsd')->first();

            $providerPrices = $group->mapWithKeys(
                fn(FlightData $f) => [$f->providerKey => $f->priceUsd]
            )->all();

            return [
                'flight_id'       => $cheapest->flightId,
                'flight_no'       => $cheapest->flightNo,
                'carrier'         => $cheapest->carrier,
                'origin'          => $cheapest->origin,
                'destination'     => $cheapest->destination,
                'depart_at'       => $cheapest->departAt->toDateTimeString(),
                'arrive_at'       => $cheapest->arriveAt->toDateTimeString(),
                'stops'           => $cheapest->stops,
                'price_usd'       => $cheapest->priceUsd,
                'provider_prices' => json_encode($providerPrices),
                'created_at'      => now()->toDateTimeString(),
                'updated_at'      => now()->toDateTimeString(),
            ];
        })->values()->all();

        // Upsert: insert new, update price + provider_prices on duplicate flight_id
        DB::table('flight_cache')->upsert(
            $rows,
            uniqueBy: ['flight_id'],
            update:   ['price_usd', 'provider_prices', 'updated_at'],
        );

        // Return hydrated Eloquent models (so callers get typed objects)
        $ids = collect($rows)->pluck('flight_id');

        return FlightCache::whereIn('flight_id', $ids)->get();
    }

    /**
     * Apply optional stop / price / passenger filters.
     */
    private function applyFilters(
        Collection $flights,
        int        $passengers,
        ?string    $filterStops,
        ?float     $maxPrice,
    ): Collection {
        return $flights->filter(function (FlightCache $f) use ($filterStops, $maxPrice, $passengers) {

            // Stop filter
            if ($filterStops !== null) {
                $match = match ($filterStops) {
                    '0'  => $f->stops === 0,
                    '1'  => $f->stops === 1,
                    '2+' => $f->stops >= 2,
                    default => true,
                };
                if (!$match) return false;
            }

            // Price filter (total price for all passengers)
            if ($maxPrice !== null && ($f->price_usd * $passengers) > $maxPrice) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * Sort the result set.
     */
    private function applySort(Collection $flights, string $sortBy, int $passengers): Collection
    {
        return match ($sortBy) {
            'price'     => $flights->sortBy(fn(FlightCache $f) => $f->price_usd * $passengers)->values(),
            'duration'  => $flights->sortBy(fn(FlightCache $f) => $f->duration_minutes)->values(),
            'departure' => $flights->sortBy(fn(FlightCache $f) => $f->depart_at->timestamp)->values(),
            default     => $flights,
        };
    }
}
