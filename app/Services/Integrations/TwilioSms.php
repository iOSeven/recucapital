<?php

namespace App\Services\Integrations;

use Twilio\Rest\Client;

class TwilioSms
{
    public function send(string $recipient, string $body, ?string $statusCallback = null): string
    {
        $config = config('services.twilio');
        $client = new Client($config['account_sid'], $config['auth_token']);

        $options = [
            'body' => $body,
        ];

        if (filled($config['messaging_service_sid'])) {
            $options['messagingServiceSid'] = $config['messaging_service_sid'];
        } else {
            $options['from'] = $config['from'];
        }

        if ($statusCallback) {
            $options['statusCallback'] = $statusCallback;
        }

        return $client->messages->create($recipient, $options)->sid;
    }
}
