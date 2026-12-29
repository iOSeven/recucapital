<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppTemplate extends Model
{
    protected $table = 'whatsapp_templates';

    protected $fillable = [
        'company_id',
        'name',
        'language',
        'category',
        'status',
        'body_preview',
        'parameter_format',
        'parameters',
        'url_button_label',
        'url_button_url',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
        ];
    }
}
