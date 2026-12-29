<?php

namespace App\Jobs;

use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Services\Integrations\WhatsAppCloudApi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $messageId) {}

    public function handle(WhatsAppCloudApi $whatsApp): void
    {
        $message = WhatsAppMessage::with('contact')->find($this->messageId);

        if (! $message || $message->channel !== 'whatsapp' || ! in_array($message->status, ['queued', 'sending'], true)) {
            return;
        }

        if (! $message->contact?->is_opted_in || $message->contact->opted_out_at !== null) {
            $message->update([
                'status' => 'cancelled',
                'error' => 'El contacto retiró su consentimiento antes del envío.',
            ]);

            return;
        }

        if (blank($message->template_name) || blank($message->template_language)) {
            $message->update([
                'status' => 'failed',
                'error' => 'El mensaje no tiene una plantilla Meta asignada. Vuelve a crear el envío.',
            ]);

            return;
        }

        $message->update(['status' => 'sending']);

        $response = $whatsApp->sendTemplate(
            $message->recipient,
            $message->template_name,
            $message->template_language,
            $message->template_components ?? [],
        );

        if ($response->tooManyRequests() || $response->serverError()) {
            $response->throw();
        }

        if (! $response->successful()) {
            $message->update([
                'status' => 'failed',
                'error' => Str::limit(
                    (string) ($response->json('error.message') ?? 'WhatsApp rechazó el mensaje.'),
                    1000
                ),
            ]);

            return;
        }

        DB::transaction(function () use ($message, $response) {
            $message->update([
                'status' => 'sent',
                'provider_message_id' => $response->json('messages.0.id'),
                'error' => null,
            ]);

            WhatsAppContact::query()
                ->whereKey($message->whatsapp_contact_id)
                ->update(['last_message_sent_at' => now()]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        WhatsAppMessage::query()
            ->whereKey($this->messageId)
            ->where('channel', 'whatsapp')
            ->whereIn('status', ['queued', 'sending'])
            ->update([
                'status' => 'failed',
                'error' => Str::limit($exception?->getMessage() ?? 'No se pudo completar el envío.', 1000),
            ]);
    }
}
