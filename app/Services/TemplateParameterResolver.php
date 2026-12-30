<?php

namespace App\Services;

use App\Models\WhatsAppContact;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TemplateParameterResolver
{
    public function __construct(private ContactAmountFormatter $amountFormatter) {}

    /**
     * @return array{body: string, parameters: array}
     */
    public function render(string $body, string $format, array $parameters, WhatsAppContact $contact): array
    {
        if ($parameters === []) {
            return ['body' => $body, 'parameters' => []];
        }

        $values = [];
        $apiParameters = [];
        foreach ($parameters as $parameter) {
            $value = $this->resolveValue($parameter, $contact);
            $apiParameter = [
                'type' => 'text',
                'text' => $value,
            ];

            if ($format === 'named') {
                $name = $parameter['name'];
                $values[$name] = $value;
                $apiParameter['parameter_name'] = $name;
            } else {
                $values[] = $value;
            }

            $apiParameters[] = $apiParameter;
        }

        $renderedBody = $format === 'named'
            ? preg_replace_callback(
                '/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/',
                fn (array $match) => $values[$match[1]],
                $body
            )
            : $this->renderPositionalBody($body, $values);

        if ($renderedBody === null) {
            throw new RuntimeException('No se pudo generar el cuerpo del mensaje.');
        }

        return ['body' => $renderedBody, 'parameters' => $apiParameters];
    }

    private function resolveValue(array $parameter, WhatsAppContact $contact): string
    {
        $value = match ($parameter['source']) {
            'contact_name' => $contact->name,
            'contact_phone' => $contact->phone,
            'contact_company' => $contact->company?->name,
            'contact_amount' => $this->amountFormatter->format($contact->monto, true, 'saldo'),
            'contact_discount' => $this->amountFormatter->formatDiscount($contact->descuento),
            'contact_payment', 'contact_settlement' => $this->amountFormatter->format($contact->pago_unico, true, 'pago único'),
            'fixed' => $parameter['value'],
            default => null,
        };

        if (blank($value)) {
            throw ValidationException::withMessages([
                'contact_ids' => "El contacto {$contact->phone} no tiene un valor para la variable de la plantilla.",
            ]);
        }

        return (string) $value;
    }

    private function renderPositionalBody(string $body, array $values): string
    {
        $position = 0;

        return preg_replace_callback(
            '/\{\{\s*\d+\s*\}\}/',
            function () use (&$position, $values) {
                return $values[$position++] ?? '';
            },
            $body
        ) ?? throw new RuntimeException('No se pudo generar el cuerpo del mensaje.');
    }
}
