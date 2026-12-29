<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectionMessageSetting extends Model
{
    protected $fillable = [
        'company_id',
        'balance_label',
        'discount_label',
        'settlement_label',
    ];
}
