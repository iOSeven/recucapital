<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppContact extends Model
{
    protected $table = 'whatsapp_contacts';

    protected $fillable = [
        'company_id',
        'name',
        'phone',
        'monto',
        'descuento',
        'pago_unico',
        'is_opted_in',
        'opted_in_at',
        'opted_out_at',
        'consent_source',
        'last_message_sent_at',
        'sms_is_opted_in',
        'sms_opted_in_at',
        'sms_opted_out_at',
        'sms_consent_source',
        'last_sms_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'is_opted_in' => 'boolean',
            'opted_in_at' => 'datetime',
            'opted_out_at' => 'datetime',
            'last_message_sent_at' => 'datetime',
            'sms_is_opted_in' => 'boolean',
            'sms_opted_in_at' => 'datetime',
            'sms_opted_out_at' => 'datetime',
            'last_sms_sent_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OutboundMessage::class, 'whatsapp_contact_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
