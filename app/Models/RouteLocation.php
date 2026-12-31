<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouteLocation extends Model
{
    protected $fillable = [
        'route_id',
        'location_id',
        'visit_order',
        'segment_order',
        'estimated_arrival',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'visit_order' => 'integer',
            'segment_order' => 'integer',
            'estimated_arrival' => 'datetime',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
