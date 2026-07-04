<?php

namespace App\Http\Controllers;

use App\Http\Requests\FlightSearchRequest;
use App\Http\Resources\FlightResource;
use App\Services\FlightAggregatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FlightController extends Controller
{
    public function __construct(private readonly FlightAggregatorService $aggregator) {}

    /**
     * GET /api/flights/search
     *
     * Query Parameters:
     *   from        required  3-letter IATA origin code
     *   to          required  3-letter IATA destination code
     *   date        required  YYYY-MM-DD travel date
     *   passengers  optional  integer 1-9 (default 1)
     *   sort_by     optional  price | duration | departure (default price)
     *   stops       optional  0 | 1 | 2+
     *   max_price   optional  maximum total price (for all passengers)
     */
    public function search(FlightSearchRequest $request): JsonResponse
    {
        $passengers = $request->integer('passengers', 1);

        $result = $this->aggregator->search(
            origin:      strtoupper($request->string('from')),
            destination: strtoupper($request->string('to')),
            date:        $request->string('date'),
            passengers:  $passengers,
            sortBy:      $request->input('sort_by', 'price'),
            filterStops: $request->input('stops'),
            maxPrice:    $request->filled('max_price') ? (float) $request->input('max_price') : null,
        );

        // Call ->resolve() so toArray() runs immediately and $passengers is
        // captured correctly. Wrapping in response()->json() with a plain
        // JsonResource object calls jsonSerialize() instead, which skips toArray().
        $flights = $result['flights']->map(
            fn($flight) => (new FlightResource($flight, $passengers))->resolve($request)
        )->values();

        return response()->json([
            'data' => $flights,
            'meta' => $result['meta'],
        ]);
    }
}
