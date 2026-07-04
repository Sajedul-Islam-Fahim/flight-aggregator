<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $fillable = [
        'reference',
        'flight_id',
        'passengers',
        'total_price_usd',
        'passenger_details',
        'status',
    ];

    protected $casts = [
        'passengers'        => 'integer',
        'total_price_usd'   => 'decimal:2',
        'passenger_details' => 'array',
    ];

    // ── Relationships ────────────────────────────────────────────────────────

    public function flight(): BelongsTo
    {
        return $this->belongsTo(FlightCache::class, 'flight_id', 'flight_id');
    }
}
