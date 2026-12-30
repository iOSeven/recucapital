<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavedMessage extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'channel',
        'body',
        'parameter_format',
        'parameters',
        'append_financial_summary',
    ];

    protected function casts(): array
    {
        return [
            'append_financial_summary' => 'boolean',
            'parameters' => 'array',
        ];
    }
}
