<?php

namespace App\Services;

use App\Models\WhatsAppContact;

class WhatsAppTemplatePayloadBuilder
{
    public function __construct(private TemplateParameterResolver $parameterResolver) {}

    /**
     * @return array{components: array, body: string}
     */
    public function resolve(array $definition, WhatsAppContact $contact): array
    {
        $resolved = $this->parameterResolver->render(
            $definition['body_preview'],
            $definition['parameter_format'],
            $definition['parameters'] ?? [],
            $contact
        );

        return [
            'components' => $resolved['parameters'] === [] ? [] : [[
                'type' => 'body',
                'parameters' => $resolved['parameters'],
            ]],
            'body' => $resolved['body'],
        ];
    }
}
