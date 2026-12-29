<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboundMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'company_id',
        'whatsapp_contact_id',
        'user_id',
        'recipient',
        'body',
        'channel',
        'template_name',
        'template_language',
        'template_components',
        'status',
        'provider_message_id',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'template_components' => 'array',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(WhatsAppContact::class, 'whatsapp_contact_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
