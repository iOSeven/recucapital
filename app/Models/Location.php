<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Location extends Model
{
    protected $fillable = [
        'company_id',
        'import_id',
        'user_id',
        'name',
        'latitude',
        'longitude',
        'address',
        'phone',
        'priority',
        'observations',
        'status',
        'deduplication_key',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(LocationImport::class, 'import_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'route_locations')
            ->withPivot(['id', 'visit_order', 'segment_order', 'estimated_arrival', 'status'])
            ->withTimestamps()
            ->orderByPivot('visit_order');
    }
}
