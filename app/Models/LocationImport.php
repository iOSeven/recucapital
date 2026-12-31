<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LocationImport extends Model
{
    protected $fillable = [
        'company_id',
        'user_id',
        'filename',
        'storage_path',
        'file_hash',
        'total_records',
        'valid_records',
        'invalid_records',
        'duplicate_records',
        'imported_records',
        'status',
        'error_report',
        'selected_rows',
    ];

    protected function casts(): array
    {
        return [
            'error_report' => 'array',
            'selected_rows' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class, 'import_id');
    }
}
