# Flight Search Aggregator

A Laravel-based backend service that fans out flight searches across multiple providers, deduplicates results, surfaces the best price, and supports bookings.

---

## Table of Contents

- [Architecture Overview](#architecture-overview)
- [Key Design Decisions](#key-design-decisions)
- [Project Structure](#project-structure)
- [Getting Started](#getting-started)
- [API Reference](#api-reference)
- [Running Tests](#running-tests)
- [Adding a New Provider](#adding-a-new-provider)

---

## Architecture Overview

```
HTTP Request
     │
     ▼
FlightController          BookingController
     │                          │
     ▼                          ▼
FlightAggregatorService    BookingService
     │                          │
     ├── ProviderA              │
     ├── ProviderB         FlightCache (DB)
     └── ProviderC              │
          │                Booking (DB)
          ▼
    FlightData (DTO)
          │
     Dedup + Upsert
          │
    FlightResource
```

### Request Lifecycle (Search)

1. `GET /api/flights/search` hits `FlightController::search`.
2. The controller delegates to `FlightAggregatorService::search`.
3. The aggregator calls every registered provider. Each provider fetches its mock payload and normalises it into a `FlightData` DTO.
4. All DTOs are grouped by `flight_id` (SHA-256 of flight number + departure ISO string). Within each group the cheapest price wins.
5. Results are upserted into `flight_cache` — this persists the stable `flight_id` so the booking endpoint can validate it later without calling providers again.
6. The aggregator applies sorting and filtering, then returns the hydrated `FlightCache` models.
7. `FlightResource` shapes each model into the final JSON, multiplying price by passenger count.

---

## Key Design Decisions

### 1. Stable `flight_id` via SHA-256

```php
$this->flightId = hash('sha256', $flightNo . $departAt->toIso8601String());
```

**Why SHA-256?**  
EK585 departing 2026-07-01T03:45:00Z is the same physical flight regardless of which provider quotes it. Hashing flight number + departure produces a deterministic, provider-agnostic identifier that is safe to store in the booking table. Using an auto-increment ID would mean the ID changes across runs; using a raw flight number is ambiguous (same flight number on different dates).

### 2. Cheapest price wins on deduplication

When two providers quote different prices for the same flight, the user sees the lowest. All prices are recorded in `provider_prices` JSON for transparency and auditability. This is surfaced in the API response.

### 3. `flight_cache` table as the intermediary

Rather than storing a booking directly against a provider-specific record, the booking references `flight_cache.flight_id`. This decouples the booking layer from any specific provider and makes the booking valid even after a provider's data is refreshed.

### 4. Provider interface / adapter pattern

Each provider implements `FlightProviderInterface` with two methods:
- `key()` — a short string used in `provider_prices` JSON and logs
- `fetch()` — returns `Collection<FlightData>`

The aggregator only depends on the interface. Adding Provider D means writing one class; zero changes to the aggregator or any controller.

### 5. `FlightData` is a readonly DTO

It's constructed once and never mutated. Using `readonly` properties makes it trivial to reason about: you know the data in a `FlightData` is exactly what a specific provider returned, before any aggregation logic ran.

### 6. Upsert, not insert

`DB::table('flight_cache')->upsert(...)` means repeated searches for the same route don't accumulate stale rows. The cheapest price and provider_prices JSON are always refreshed; booking references (FKs) remain stable.

### 7. Booking reference format: `BK-XXXXXXXX`

Human-readable, URL-safe, low collision probability (8 chars of base-62 = 218 trillion combinations). Stored with `unique()` constraint. The loop-until-unique approach is safe given expected booking volumes.

---

## Project Structure

```
app/
├── Exceptions/
│   └── FlightNotFoundException.php     # Thrown when booking references unknown flight_id
├── Http/
│   ├── Controllers/
│   │   ├── FlightController.php         # GET /api/flights/search
│   │   └── BookingController.php        # POST /api/bookings, GET /api/bookings/{ref}
│   ├── Requests/
│   │   ├── FlightSearchRequest.php      # Validates search query params
│   │   └── StoreBookingRequest.php      # Validates booking body + passenger count match
│   └── Resources/
│       ├── FlightResource.php           # Shapes FlightCache → JSON
│       └── BookingResource.php          # Shapes Booking → JSON
├── Models/
│   ├── FlightCache.php                  # Deduplicated flight store
│   └── Booking.php                      # Confirmed bookings
├── Providers/
│   └── AppServiceProvider.php           # Wires providers into the aggregator
└── Services/
    ├── FlightData.php                   # Immutable canonical DTO
    ├── FlightAggregatorService.php      # Orchestration, dedup, persist, sort/filter
    ├── BookingService.php               # Booking create + retrieve
    └── Providers/
        ├── FlightProviderInterface.php  # Contract every adapter implements
        ├── ProviderA.php                # Schema: flights[].fare_usd
        ├── ProviderB.php                # Schema: data[].price.amount
        └── ProviderC.php                # Schema: results[].total_price + Unix timestamps
database/
└── migrations/
    ├── ..._create_flight_cache_table.php
    └── ..._create_bookings_table.php
routes/
└── api.php
tests/
├── Feature/
│   ├── FlightSearchTest.php
│   └── BookingTest.php
└── Unit/
    └── FlightAggregatorTest.php
```

---

## Getting Started

### Requirements

- PHP 8.2+
- Composer
- SQLite (for local dev) or MySQL / PostgreSQL

### Install

```bash
git clone <repo-url> flight-aggregator
cd flight-aggregator

composer install

cp .env.example .env
php artisan key:generate
```

### Configure Database

**SQLite (quickest for local dev):**
```bash
touch database/database.sqlite
```
`.env`:
```
DB_CONNECTION=sqlite
DB_DATABASE=/absolute/path/to/database/database.sqlite
```

**MySQL:**
```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=flight_aggregator
DB_USERNAME=root
DB_PASSWORD=secret
```

### Migrate

```bash
php artisan migrate
```

### Serve

```bash
php artisan serve
# API available at http://localhost:8000
```

---

## API Reference

### `GET /api/flights/search`

Search for available flights across all providers.

**Query Parameters**

| Parameter    | Required | Type    | Description                                      |
|--------------|----------|---------|--------------------------------------------------|
| `from`       | ✅       | string  | 3-letter IATA origin code (e.g. `DAC`)          |
| `to`         | ✅       | string  | 3-letter IATA destination code (e.g. `DXB`)     |
| `date`       | ✅       | date    | Travel date (`YYYY-MM-DD`)                       |
| `passengers` | —        | integer | Number of passengers, 1–9 (default `1`)          |
| `sort_by`    | —        | string  | `price` \| `duration` \| `departure` (default `price`) |
| `stops`      | —        | string  | `0` \| `1` \| `2+` — filter by stop count       |
| `max_price`  | —        | number  | Maximum **total** price (price × passengers)     |

**Example Request**
```
GET /api/flights/search?from=DAC&to=DXB&date=2026-07-01&passengers=2&sort_by=price&stops=0
```

**Example Response** `200 OK`
```json
{
  "data": [
    {
      "flight_id": "a3f1...c9d2",
      "flight_no": "AA205",
      "carrier": "AA",
      "origin": "DAC",
      "destination": "DXB",
      "depart_at": "2026-07-01T22:10:00+00:00",
      "arrive_at": "2026-07-02T02:40:00+00:00",
      "duration_minutes": 270,
      "stops": 0,
      "price_per_person": 280.00,
      "total_price": 560.00,
      "currency": "USD",
      "provider_prices": { "A": 280.00 }
    }
  ],
  "meta": {
    "providers": {
      "A": { "status": "ok", "count": 4 },
      "B": { "status": "ok", "count": 3 },
      "C": { "status": "ok", "count": 3 }
    },
    "total_found": 6,
    "duplicates_merged": 4,
    "sort_by": "price",
    "passengers": 2
  }
}
```

**Validation Errors** `422 Unprocessable Entity`
```json
{
  "message": "The from field must be 3 characters.",
  "errors": {
    "from": ["The from field must be 3 characters."]
  }
}
```

---

### `POST /api/bookings`

Create a booking for a flight returned by the search endpoint.

**Request Body** (`application/json`)

```json
{
  "flight_id": "a3f1...c9d2",
  "passengers": 2,
  "passenger_details": [
    {
      "first_name": "Jane",
      "last_name": "Doe",
      "date_of_birth": "1990-05-15",
      "passport_number": "AB1234567",
      "nationality": "BD"
    },
    {
      "first_name": "John",
      "last_name": "Doe",
      "date_of_birth": "1988-11-20",
      "passport_number": "CD9876543",
      "nationality": "BD"
    }
  ]
}
```

**Validation Rules**

| Field | Rules |
|-------|-------|
| `flight_id` | required, 64-char hex string (SHA-256) |
| `passengers` | required, integer 1–9 |
| `passenger_details` | required array; count must equal `passengers` |
| `passenger_details.*.first_name` | required, string, max 80 |
| `passenger_details.*.last_name` | required, string, max 80 |
| `passenger_details.*.date_of_birth` | required, `Y-m-d` |
| `passenger_details.*.passport_number` | required, string, max 20 |
| `passenger_details.*.nationality` | required, 2-letter ISO 3166-1 alpha-2 |

**Example Response** `201 Created`
```json
{
  "data": {
    "reference": "BK-A1B2C3D4",
    "status": "confirmed",
    "flight": { "...flight fields..." },
    "passengers": 2,
    "total_price_usd": 560.00,
    "currency": "USD",
    "passenger_details": [ { "..." } ],
    "booked_at": "2026-07-04T10:30:00+00:00"
  },
  "message": "Booking confirmed."
}
```

**Unknown `flight_id`** `422 Unprocessable Entity`
```json
{
  "message": "Flight 'abc...' not found. Please search again to get a fresh flight list.",
  "errors": {
    "flight_id": ["Flight 'abc...' not found. Please search again..."]
  }
}
```

---

### `GET /api/bookings/{reference}`

Retrieve a confirmed booking by its reference.

**Path Parameter:** `reference` — the booking reference (e.g. `BK-A1B2C3D4`). Case-insensitive.

**Example Response** `200 OK`
```json
{
  "data": {
    "reference": "BK-A1B2C3D4",
    "status": "confirmed",
    "flight": { "...flight fields..." },
    "passengers": 2,
    "total_price_usd": 560.00,
    "currency": "USD",
    "passenger_details": [ { "..." } ],
    "booked_at": "2026-07-04T10:30:00+00:00"
  }
}
```

**Not Found** `404`
```json
{
  "message": "Booking reference 'BK-NOTEXIST' not found."
}
```

---

## Running Tests

```bash
php artisan test

# Or directly with PHPUnit
./vendor/bin/phpunit

# Run a specific suite
./vendor/bin/phpunit tests/Feature/FlightSearchTest.php
./vendor/bin/phpunit tests/Unit/FlightAggregatorTest.php
```

Tests use an in-memory SQLite database (`RefreshDatabase` trait) so no setup is needed beyond running migrations.

---

## Adding a New Provider

1. Create `app/Services/Providers/ProviderD.php`:

```php
class ProviderD implements FlightProviderInterface
{
    public function key(): string { return 'D'; }

    public function fetch(string $origin, string $destination, string $date): Collection
    {
        $payload = Http::get('https://provider-d.example.com/flights', [
            'origin'      => $origin,
            'destination' => $destination,
            'date'        => $date,
        ])->json();

        return collect($payload['items'] ?? [])
            ->map(fn($f) => new FlightData(
                flightNo:    $f['flt'],
                carrier:     $f['airline'],
                origin:      $f['dep'],
                destination: $f['arr'],
                departAt:    Carbon::parse($f['dep_time']),
                arriveAt:    Carbon::parse($f['arr_time']),
                stops:       $f['connections'],
                priceUsd:    $f['cost'],
                providerKey: $this->key(),
            ));
    }
}
```

2. Register it in `AppServiceProvider`:

```php
return new FlightAggregatorService(
    new ProviderA(),
    new ProviderB(),
    new ProviderC(),
    new ProviderD(),   // ← add here
);
```

That's it. The aggregator, deduplication, search, and booking flows all handle it automatically.

---

## Deduplication Example

Providers A, B, and C all return EK585 with different prices:

| Provider | Flight | Price |
|----------|--------|-------|
| A        | EK585  | $410  |
| B        | EK585  | $399  |
| C        | EK585  | $405  |

After aggregation:

```json
{
  "flight_no": "EK585",
  "price_per_person": 399.00,
  "provider_prices": {
    "A": 410.00,
    "B": 399.00,
    "C": 405.00
  }
}
```

The user sees one result at the best price. Provider pricing transparency is preserved in `provider_prices`.
