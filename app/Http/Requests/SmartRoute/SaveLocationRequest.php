<?php

namespace App\Http\Requests\SmartRoute;

use App\Services\SmartRoute\LocationDeduplicationKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveLocationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');
        if (is_string($phone)) {
            $this->merge([
                'phone' => app(LocationDeduplicationKey::class)->normalizePhone($phone),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[1-9]\d{7,14}$/'],
            'priority' => ['required', Rule::in(['alta', 'media', 'baja'])],
            'observations' => ['nullable', 'string', 'max:10000'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
