<?php

namespace App\Http\Requests\SmartRoute;

use Illuminate\Foundation\Http\FormRequest;

class PreviewLocationsImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'extensions:xlsx,xls,csv', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Selecciona un archivo Excel (.xlsx o .xls) o CSV.',
            'file.extensions' => 'La extensión permitida es .xlsx, .xls o .csv.',
            'file.max' => 'El archivo no puede superar 10 MB.',
        ];
    }
}
