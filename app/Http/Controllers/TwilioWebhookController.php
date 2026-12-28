<?php

namespace App\Http\Controllers;

use App\Models\OutboundMessage;
use App\Models\WhatsAppContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Twilio\Security\RequestValidator;

class TwilioWebhookController extends Controller
{
    public function inbound(Request $request)
    {
        if (! $this->hasValidSignature($request)) {
            abort(403);
        }

        $from = $request->string('From')->toString();
        $body = strtoupper(trim($request->string('Body')->toString()));
        $optOutType = strtoupper($request->string('OptOutType')->toString());

        if ($optOutType === 'STOP' || in_array($body, ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'ARRET'], true)) {
            WhatsAppContact::query()->where('phone', $from)->update([
                'sms_is_opted_in' => false,
                'sms_opted_out_at' => now(),
            ]);
        } elseif ($optOutType === 'START' || $body === 'START') {
            WhatsAppContact::query()->where('phone', $from)->update([
                'sms_is_opted_in' => true,
                'sms_opted_in_at' => now(),
                'sms_opted_out_at' => null,
                'sms_consent_source' => 'SMS START verificado por Twilio',
            ]);
        }

        return response('<?xml version="1.0" encoding="UTF-8"?><Response/>', 200)
            ->header('Content-Type', 'text/xml');
    }

    public function status(Request $request)
    {
        if (! $this->hasValidSignature($request)) {
            abort(403);
        }

        $validated = $request->validate([
            'message_id' => ['required', 'integer', 'exists:whatsapp_messages,id'],
            'MessageSid' => ['required', 'string', 'max:64'],
            'MessageStatus' => ['required', 'string', 'max:32'],
            'ErrorCode' => ['nullable', 'string', 'max:32'],
            'ErrorMessage' => ['nullable', 'string', 'max:500'],
        ]);

        $statusMap = [
            'queued' => 'queued',
            'accepted' => 'queued',
            'sending' => 'sending',
            'sent' => 'sent',
            'delivered' => 'delivered',
            'read' => 'read',
            'undelivered' => 'failed',
            'failed' => 'failed',
            'canceled' => 'cancelled',
        ];
        $mappedStatus = $statusMap[$validated['MessageStatus']] ?? null;

        if ($mappedStatus === null) {
            return response()->noContent();
        }

        $message = OutboundMessage::query()
            ->whereKey($validated['message_id'])
            ->where('channel', 'sms')
            ->where('provider_message_id', $validated['MessageSid'])
            ->first();

        if (! $message) {
            return response()->noContent();
        }

        DB::transaction(function () use ($message, $mappedStatus, $validated) {
            $message->refresh();
            if (in_array($message->status, ['delivered', 'read', 'failed', 'cancelled'], true)) {
                return;
            }
            if (in_array($mappedStatus, ['queued', 'sending'], true) && ! in_array($message->status, ['queued', 'sending'], true)) {
                return;
            }

            $message->update([
                'status' => $mappedStatus,
                'error' => $mappedStatus === 'failed'
                    ? trim(($validated['ErrorCode'] ?? '').' '.($validated['ErrorMessage'] ?? '')) ?: 'Twilio no pudo entregar el SMS.'
                    : null,
            ]);
        });

        return response()->noContent();
    }

    private function hasValidSignature(Request $request): bool
    {
        $authToken = config('services.twilio.auth_token');
        $signature = $request->header('X-Twilio-Signature');

        if (blank($authToken) || blank($signature)) {
            return false;
        }

        return (new RequestValidator($authToken))->validate($signature, $request->fullUrl(), $request->post());
    }
}
