<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = [
        'name',
        'api_user',
        'api_password',
        'office_id',
        'auth_url',
        'personnel_url',
        'token',
        'token_expires_at',
        'active',
    ];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'active' => 'boolean',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function locationImports(): HasMany
    {
        return $this->hasMany(LocationImport::class);
    }

    public function routes(): HasMany
    {
        return $this->hasMany(Route::class);
    }

    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class)
            ->withPivot(['enabled', 'normal_users_can_manage', 'valid_until'])
            ->withTimestamps();
    }

    public function moduleEnabled(string $slug): bool
    {
        return $this->modules()
            ->where('slug', $slug)
            ->wherePivot('enabled', true)
            ->where(function ($query) {
                $query->whereNull('company_module.valid_until')
                    ->orWhere('company_module.valid_until', '>=', today()->toDateString());
            })
            ->exists();
    }

    public function usersCanManageModule(string $slug): bool
    {
        return $this->modules()
            ->where('slug', $slug)
            ->wherePivot('enabled', true)
            ->wherePivot('normal_users_can_manage', true)
            ->where(function ($query) {
                $query->whereNull('company_module.valid_until')
                    ->orWhere('company_module.valid_until', '>=', today()->toDateString());
            })
            ->exists();
    }
}
