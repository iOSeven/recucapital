<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class ContactAmountFormatter
{
    public const INPUT_PATTERN = '/^(?:\d{1,12}|\d{1,3}(?:,\d{3}){1,3})(?:\.\d{1,2})?$/';

    public function format(?string $value, bool $allowThousandsSeparators = false, string $label = 'monto'): string
    {
        $value = trim((string) $value);
        if ($allowThousandsSeparators) {
            if (! preg_match(self::INPUT_PATTERN, $value)) {
                throw ValidationException::withMessages([
                    'contact_ids' => "Cada contacto debe tener un {$label} decimal válido, por ejemplo 120.00.",
                ]);
            }

            $value = str_replace(',', '', $value);
        }

        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $value, $parts)) {
            throw ValidationException::withMessages([
                'contact_ids' => "Cada contacto debe tener un {$label} decimal válido, por ejemplo 120.00.",
            ]);
        }

        $cents = ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');

        return number_format(intdiv($cents, 100), 0, '.', ',').'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public function formatDiscount(?string $value): string
    {
        if ($value === null || ! preg_match('/^(100(?:\.0{1,2})?|(?:\d{1,2})(?:\.\d{1,2})?)%$/', trim($value), $parts)) {
            throw ValidationException::withMessages([
                'contact_ids' => 'Cada contacto debe tener un descuento porcentual válido, por ejemplo 15%.',
            ]);
        }

        [$whole, $fraction] = array_pad(explode('.', $parts[1]), 2, '');
        $basisPoints = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
        $whole = intdiv($basisPoints, 100);
        $fraction = $basisPoints % 100;
        $percentage = $fraction === 0
            ? (string) $whole
            : rtrim($whole.'.'.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT), '0');

        return $percentage.'%';
    }
}
