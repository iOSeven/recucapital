<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class TemplateParameterMappingValidator
{
    public const SOURCES = [
        'contact_name',
        'contact_phone',
        'contact_company',
        'contact_amount',
        'contact_discount',
        'contact_payment',
        'contact_settlement',
        'fixed',
    ];

    public function validate(string $body, string $format, array $parameters): void
    {
        preg_match_all('/\{\{\s*([^{}]+?)\s*\}\}/', $body, $matches);
        $placeholders = array_map('trim', $matches[1]);

        if ($format === 'none') {
            if ($placeholders !== [] || $parameters !== []) {
                throw ValidationException::withMessages([
                    'parameters' => 'El cuerpo contiene variables. Define su formato y mapeo antes de guardar.',
                ]);
            }

            return;
        }

        if ($parameters === []) {
            throw ValidationException::withMessages([
                'parameters' => 'Agrega el mapeo de cada variable que utiliza la plantilla.',
            ]);
        }

        foreach ($parameters as $parameter) {
            if ($parameter['source'] === 'fixed' && blank($parameter['value'] ?? null)) {
                throw ValidationException::withMessages([
                    'parameters' => 'Cada valor constante debe incluir el texto que se enviará.',
                ]);
            }
        }

        if ($format === 'named') {
            $names = array_column($parameters, 'name');
            $uniquePlaceholders = array_values(array_unique($placeholders));
            $uniqueNames = array_values(array_unique(array_filter($names)));
            sort($uniquePlaceholders);
            sort($uniqueNames);

            if ($uniquePlaceholders !== $uniqueNames || count($names) !== count($uniqueNames)) {
                throw ValidationException::withMessages([
                    'parameters' => 'Los nombres y cantidades de variables deben coincidir con los del cuerpo aprobado.',
                ]);
            }

            return;
        }

        $expectedPositions = $placeholders === [] ? [] : array_map('strval', range(1, count($placeholders)));
        if ($placeholders !== $expectedPositions || count($parameters) !== count($placeholders)) {
            throw ValidationException::withMessages([
                'parameters' => 'Las variables posicionales deben aparecer en orden desde {{1}} y tener un mapeo cada una.',
            ]);
        }
    }
}
