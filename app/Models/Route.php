<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Route extends Model
{
    protected $fillable = [
        'company_id',
        'user_id',
        'name',
        'description',
        'origin_latitude',
        'origin_longitude',
        'destination_latitude',
        'destination_longitude',
        'return_to_origin',
        'travel_mode',
        'optimization_type',
        'total_distance',
        'estimated_duration',
        'route_geometry',
        'planning_instructions',
        'planning_preferences',
        'status',
        'optimized_at',
    ];

    protected function casts(): array
    {
        return [
            'origin_latitude' => 'decimal:7',
            'origin_longitude' => 'decimal:7',
            'destination_latitude' => 'decimal:7',
            'destination_longitude' => 'decimal:7',
            'return_to_origin' => 'boolean',
            'total_distance' => 'integer',
            'estimated_duration' => 'integer',
            'route_geometry' => 'array',
            'planning_preferences' => 'array',
            'optimized_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'route_locations')
            ->withPivot(['id', 'visit_order', 'segment_order', 'estimated_arrival', 'status'])
            ->withTimestamps()
            ->orderByPivot('visit_order');
    }

    public function routeLocations(): HasMany
    {
        return $this->hasMany(RouteLocation::class);
    }
}
