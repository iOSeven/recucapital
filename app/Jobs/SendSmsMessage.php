<?php

namespace App\Jobs;

use App\Models\OutboundMessage;
use App\Models\WhatsAppContact;
use App\Services\Integrations\TwilioSms;
use App\Services\SmsTemplateMessageBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SendSmsMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $messageId) {}

    public function handle(TwilioSms $sms, SmsTemplateMessageBuilder $messageBuilder): void
    {
        $message = OutboundMessage::with('contact.company')->find($this->messageId);

        if (! $message || $message->channel !== 'sms' || ! in_array($message->status, ['queued', 'sending'], true)) {
            return;
        }

        if (! $message->contact?->sms_is_opted_in || $message->contact->sms_opted_out_at !== null) {
            $message->update([
                'status' => 'cancelled',
                'error' => 'El contacto retiró su consentimiento SMS antes del envío.',
            ]);

            return;
        }

        if ($message->template_definition !== null
            && ($message->recipient !== $message->contact->phone
                || $message->company_id !== $message->contact->company_id)) {
            $message->update([
                'status' => 'cancelled',
                'error' => 'El teléfono o la empresa del contacto cambió después de preparar el envío. Vuelve a generarlo.',
            ]);

            return;
        }

        if ($message->template_definition !== null) {
            try {
                $message->update([
                    'body' => $messageBuilder->resolve($message->template_definition, $message->contact),
                ]);
            } catch (ValidationException $exception) {
                $message->update([
                    'status' => 'failed',
                    'error' => Str::limit(collect($exception->errors())->flatten()->implode(' '), 1000),
                ]);

                return;
            }
        }

        $message->update(['status' => 'sending']);
        $callback = config('services.twilio.status_callback_url');
        $statusCallback = filled($callback)
            ? $callback.(str_contains($callback, '?') ? '&' : '?').'message_id='.$message->id
            : null;
        $sid = $sms->send($message->recipient, $message->body, $statusCallback);

        DB::transaction(function () use ($message, $sid) {
            $message->update([
                'status' => 'sent',
                'provider_message_id' => $sid,
                'error' => null,
            ]);

            WhatsAppContact::query()
                ->whereKey($message->whatsapp_contact_id)
                ->update(['last_sms_sent_at' => now()]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        OutboundMessage::query()
            ->whereKey($this->messageId)
            ->where('channel', 'sms')
            ->whereIn('status', ['queued', 'sending'])
            ->update([
                'status' => 'failed',
                'error' => Str::limit($exception?->getMessage() ?? 'No se pudo completar el envío SMS.', 1000),
            ]);
    }
}
