<?php

namespace App\Services\Integrations;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsAppCloudApi
{
    public function sendTemplate(string $recipient, string $templateName, string $languageCode, array $components = []): Response
    {
        $config = config('services.whatsapp');

        if (blank($config['access_token'])
            || blank($config['phone_number_id'])
            || blank($config['graph_api_version'])
            || blank($templateName)
            || blank($languageCode)) {
            throw new RuntimeException('Falta configurar la integración de WhatsApp Cloud API.');
        }

        return Http::withToken($config['access_token'])
            ->acceptJson()
            ->timeout(15)
            ->connectTimeout(5)
            ->post(
                "https://graph.facebook.com/{$config['graph_api_version']}/{$config['phone_number_id']}/messages",
                [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'template',
                    'template' => [
                        'name' => $templateName,
                        'language' => [
                            'code' => $languageCode,
                        ],
                        ...($components === [] ? [] : ['components' => $components]),
                    ],
                ]
            );
    }
}
