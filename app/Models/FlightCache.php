<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FlightCache extends Model
{
    protected $table = 'flight_cache';

    // The PK the rest of the app cares about is flight_id (SHA hash), not the
    // auto-increment id. Keep id as surrogate PK for FK integrity; expose
    // flight_id as the stable public identifier.
    protected $fillable = [
        'flight_id',
        'flight_no',
        'carrier',
        'origin',
        'destination',
        'depart_at',
        'arrive_at',
        'stops',
        'price_usd',
        'provider_prices',
    ];

    protected $casts = [
        'depart_at'       => 'datetime',
        'arrive_at'       => 'datetime',
        'stops'           => 'integer',
        'price_usd'       => 'decimal:2',
        'provider_prices' => 'array',
    ];

    // ── Relationships ────────────────────────────────────────────────────────

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'flight_id', 'flight_id');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Duration in minutes between departure and arrival.
     */
    public function getDurationMinutesAttribute(): int
    {
        return (int) $this->depart_at->diffInMinutes($this->arrive_at);
    }
}
