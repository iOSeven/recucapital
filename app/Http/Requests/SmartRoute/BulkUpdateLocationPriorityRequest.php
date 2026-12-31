<?php

namespace App\Http\Requests\SmartRoute;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateLocationPriorityRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'location_ids' => ['required', 'array', 'min:1', 'max:100'],
            'location_ids.*' => ['required', 'integer', 'distinct'],
            'priority' => ['required', Rule::in(['alta', 'media', 'baja'])],
        ];
    }
}
