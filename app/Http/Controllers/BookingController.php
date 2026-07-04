<?php

namespace App\Http\Controllers;

use App\Exceptions\FlightNotFoundException;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Services\BookingService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookingService) {}

    /**
     * POST /api/bookings
     *
     * Body (JSON):
     *   flight_id         string   64-char stable flight identifier
     *   passengers        integer  1-9
     *   passenger_details array    one object per passenger:
     *     first_name, last_name, date_of_birth (Y-m-d),
     *     passport_number, nationality (ISO 3166-1 alpha-2)
     */
    public function store(StoreBookingRequest $request): JsonResponse
    {
        try {
            $booking = $this->bookingService->create(
                flightId:         $request->string('flight_id'),
                passengers:       $request->integer('passengers'),
                passengerDetails: $request->input('passenger_details'),
            );

            return response()->json([
                'data'    => new BookingResource($booking),
                'message' => 'Booking confirmed.',
            ], 201);

        } catch (FlightNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors'  => ['flight_id' => [$e->getMessage()]],
            ], 422);
        }
    }

    /**
     * GET /api/bookings/{reference}
     *
     * Returns a booking by its human-readable reference (e.g. BK-A1B2C3D4).
     * Case-insensitive.
     */
    public function show(string $reference): JsonResponse
    {
        try {
            $booking = $this->bookingService->findByReference($reference);

            return response()->json([
                'data' => new BookingResource($booking),
            ]);

        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => "Booking reference '{$reference}' not found.",
            ], 404);
        }
    }
}
