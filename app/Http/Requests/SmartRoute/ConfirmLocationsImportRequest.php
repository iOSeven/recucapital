<?php

namespace App\Http\Requests\SmartRoute;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmLocationsImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'import_id' => ['required', 'integer', 'min:1'],
            'selected_rows' => ['required', 'array', 'min:1', 'max:5000'],
            'selected_rows.*' => ['required', 'integer', 'min:2', 'distinct'],
        ];
    }
}
