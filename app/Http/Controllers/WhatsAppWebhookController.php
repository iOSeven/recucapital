<?php

namespace App\Http\Controllers;

use App\Models\OutboundMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WhatsAppWebhookController extends Controller
{
    private const STATUS_RANKS = [
        'queued' => 0,
        'sending' => 0,
        'sent' => 1,
        'delivered' => 2,
        'read' => 3,
    ];

    public function verify(Request $request)
    {
        $verifyToken = config('services.whatsapp.webhook_verify_token');
        if (blank($verifyToken)) {
            abort(503, 'El token de verificación del webhook de WhatsApp no está configurado.');
        }

        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        if ($mode !== 'subscribe'
            || ! is_string($token)
            || ! hash_equals($verifyToken, $token)
            || ! is_string($challenge)
            || $challenge === '') {
            abort(403);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function statuses(Request $request)
    {
        $appSecret = config('services.whatsapp.app_secret');
        if (blank($appSecret)) {
            abort(503, 'El secreto de la aplicación de WhatsApp no está configurado.');
        }

        $signature = $request->header('X-Hub-Signature-256');
        $expectedSignature = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);
        if (! is_string($signature) || ! hash_equals($expectedSignature, $signature)) {
            abort(403);
        }

        $payload = $request->validate([
            'object' => ['required', 'in:whatsapp_business_account'],
            'entry' => ['required', 'array'],
            'entry.*.changes' => ['required', 'array'],
            'entry.*.changes.*.field' => ['required', 'string'],
            'entry.*.changes.*.value' => ['required', 'array'],
            'entry.*.changes.*.value.metadata.phone_number_id' => ['nullable', 'string', 'max:32'],
            'entry.*.changes.*.value.statuses' => ['sometimes', 'array'],
            'entry.*.changes.*.value.statuses.*.id' => ['required', 'string', 'max:255'],
            'entry.*.changes.*.value.statuses.*.status' => ['required', 'string', 'max:32'],
            'entry.*.changes.*.value.statuses.*.timestamp' => ['nullable', 'integer', 'min:0'],
            'entry.*.changes.*.value.statuses.*.errors' => ['nullable', 'array'],
            'entry.*.changes.*.value.statuses.*.errors.*.code' => ['nullable', 'integer'],
            'entry.*.changes.*.value.statuses.*.errors.*.title' => ['nullable', 'string', 'max:255'],
            'entry.*.changes.*.value.statuses.*.errors.*.message' => ['nullable', 'string', 'max:1000'],
            'entry.*.changes.*.value.statuses.*.errors.*.error_data.details' => ['nullable', 'string', 'max:1000'],
        ]);

        $configuredPhoneNumberId = config('services.whatsapp.phone_number_id');
        if (blank($configuredPhoneNumberId)) {
            abort(503, 'El identificador del número de WhatsApp no está configurado.');
        }

        foreach ($payload['entry'] as $entry) {
            foreach ($entry['changes'] as $change) {
                if ($change['field'] !== 'messages') {
                    continue;
                }

                $phoneNumberId = data_get($change, 'value.metadata.phone_number_id');
                if ($phoneNumberId !== $configuredPhoneNumberId) {
                    continue;
                }

                foreach ($change['value']['statuses'] ?? [] as $status) {
                    $this->updateMessageStatus($status);
                }
            }
        }

        return response()->json(['received' => true]);
    }

    private function updateMessageStatus(array $status): void
    {
        if (! in_array($status['status'], ['sent', 'delivered', 'read', 'failed'], true)) {
            return;
        }

        $eventTime = isset($status['timestamp'])
            ? now()->setTimestamp((int) $status['timestamp'])
            : now();

        DB::transaction(function () use ($status, $eventTime): void {
            $message = OutboundMessage::query()
                ->where('channel', 'whatsapp')
                ->where('provider_message_id', $status['id'])
                ->lockForUpdate()
                ->first();

            if (! $message) {
                return;
            }

            $updates = [];
            $canUpdateDeliveryStatus = ! in_array($message->status, ['failed', 'cancelled'], true);
            if ($canUpdateDeliveryStatus && $status['status'] === 'delivered' && $message->delivered_at === null) {
                $updates['delivered_at'] = $eventTime;
            }
            if ($canUpdateDeliveryStatus && $status['status'] === 'read' && $message->read_at === null) {
                $updates['read_at'] = $eventTime;
            }

            if ($status['status'] === 'failed') {
                if (! in_array($message->status, ['delivered', 'read', 'failed', 'cancelled'], true)) {
                    $updates['status'] = 'failed';
                    $updates['error'] = $this->failureReason($status);
                }
            } elseif (! in_array($message->status, ['failed', 'cancelled'], true)
                && self::STATUS_RANKS[$status['status']] > (self::STATUS_RANKS[$message->status] ?? -1)) {
                $updates['status'] = $status['status'];
                $updates['error'] = null;
            }

            if ($updates !== []) {
                $message->update($updates);
            }
        });
    }

    private function failureReason(array $status): string
    {
        $error = $status['errors'][0] ?? [];
        $code = $error['code'] ?? null;
        $details = $error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? null;
        $reason = trim(($code === null ? '' : "Meta {$code}: ").($details ?? ''));

        return Str::limit($reason !== '' ? $reason : 'Meta no pudo entregar el mensaje de WhatsApp.', 1000);
    }
}
