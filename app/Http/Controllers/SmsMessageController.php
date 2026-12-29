<?php

namespace App\Http\Controllers;

use App\Jobs\SendSmsMessage;
use App\Models\CollectionMessageSetting;
use App\Models\OutboundMessage;
use App\Models\SavedMessage;
use App\Models\WhatsAppContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SmsMessageController extends Controller
{
    private const MAX_RECIPIENTS = 100;

    public function create()
    {
        $request = request();
        $company = $request->attributes->get('activeCompany');
        $messages = SavedMessage::query()
            ->where('channel', 'sms')
            ->where(function ($query) use ($company, $request) {
                $query->where('company_id', $company?->id);
                if ($company && $request->user()->isAdmin()) {
                    $query->orWhereNull('company_id');
                }
            })
            ->orderBy('name')
            ->get();

        return view('collections.send', [
            'channel' => 'sms',
            'messages' => $messages,
            'history' => OutboundMessage::query()
                ->where('channel', 'sms')
                ->where(function ($query) use ($company) {
                    $query->where('company_id', $company?->id)
                        ->orWhere(fn ($legacy) => $legacy
                            ->whereNull('company_id')
                            ->whereHas('contact', fn ($contacts) => $contacts->where('company_id', $company?->id)));
                })
                ->latest()
                ->limit(30)
                ->get(),
            'isConfigured' => $this->isConfigured(),
            'cooldownDays' => (int) config('services.twilio.repeat_cooldown_days'),
            'settings' => $this->settingsFor($company?->id),
            'activeCompany' => $company,
            'canManage' => $request->user()->isAdmin() || $company?->usersCanManageModule('sms'),
        ]);
    }

    public function tableContacts(Request $request)
    {
        $validated = $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'array'],
            'search.value' => ['nullable', 'string', 'max:100'],
        ]);

        $cutoff = now()->subDays((int) config('services.twilio.repeat_cooldown_days'));
        $query = WhatsAppContact::query()
            ->where('company_id', $request->attributes->get('activeCompany')?->id)
            ->select(['id', 'name', 'phone', 'monto', 'descuento', 'sms_is_opted_in', 'sms_opted_out_at', 'last_sms_sent_at'])
            ->withExists(['messages as has_pending_message' => fn ($messages) => $messages
                ->where('channel', 'sms')
                ->whereIn('status', ['queued', 'sending'])]);
        $recordsTotal = (clone $query)->count();

        $query->where('sms_is_opted_in', true)
            ->whereNull('sms_opted_out_at')
            ->where(fn ($contacts) => $contacts->whereNull('last_sms_sent_at')->orWhere('last_sms_sent_at', '<=', $cutoff))
            ->whereDoesntHave('messages', fn ($messages) => $messages
                ->where('channel', 'sms')
                ->whereIn('status', ['queued', 'sending']));

        $term = trim($validated['search']['value'] ?? '');
        if ($term !== '') {
            $query->where(fn ($contacts) => $contacts->where('name', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%"));
        }

        $recordsFiltered = (clone $query)->count();
        $contacts = $query->orderBy('name')
            ->skip($validated['start'] ?? 0)
            ->take($validated['length'] ?? 100)
            ->get();

        return response()->json([
            'draw' => (int) ($validated['draw'] ?? 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $contacts->map(fn (WhatsAppContact $contact) => [
                'id' => $contact->id,
                'name' => $contact->name,
                'phone' => $contact->phone,
                'monto' => $contact->monto,
                'descuento' => $contact->descuento,
                'last_message_sent_at' => $contact->last_sms_sent_at?->format('d/m/Y H:i'),
                'status' => 'Elegible SMS',
                'is_eligible' => true,
            ]),
        ]);
    }

    public function store(Request $request)
    {
        if (! $this->isConfigured()) {
            return back()->withInput()->with('warning', 'Configura las credenciales de Twilio en .env.');
        }

        $validated = $request->validate([
            'contact_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECIPIENTS],
            'contact_ids.*' => ['required', 'integer', 'distinct', 'exists:whatsapp_contacts,id'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'saved_message_id' => ['required', 'integer', 'exists:saved_messages,id'],
            'consent_confirmation' => ['accepted'],
        ]);

        $template = SavedMessage::query()
            ->whereKey($validated['saved_message_id'])
            ->where('channel', 'sms')
            ->where(function ($query) use ($request) {
                $company = $request->attributes->get('activeCompany');
                $query->where('company_id', $company?->id);
                if ($company && $request->user()->isAdmin()) {
                    $query->orWhereNull('company_id');
                }
            })
            ->first();

        if (! $template) {
            throw ValidationException::withMessages(['saved_message_id' => 'Selecciona una plantilla SMS de cobranza.']);
        }

        $company = $request->attributes->get('activeCompany');
        $submittedCompanyId = $validated['company_id'] ?? $company?->id;
        if (! $company || $company->id !== (int) $submittedCompanyId) {
            throw ValidationException::withMessages([
                'company_id' => 'Selecciona una empresa antes de preparar el envío.',
            ]);
        }

        $queued = DB::transaction(function () use ($validated, $request, $template, $company) {
            $contacts = WhatsAppContact::query()
                ->where('company_id', $company->id)
                ->whereIn('id', $validated['contact_ids'])
                ->lockForUpdate()
                ->get();
            $cutoff = now()->subDays((int) config('services.twilio.repeat_cooldown_days'));
            $settings = $this->settingsFor($company->id);
            $messages = collect();

            foreach ($contacts as $contact) {
                $pending = $contact->messages()->where('channel', 'sms')->whereIn('status', ['queued', 'sending'])->exists();
                if ($contacts->count() !== count($validated['contact_ids'])
                    || ! $contact->sms_is_opted_in
                    || $contact->sms_opted_out_at !== null
                    || ($contact->last_sms_sent_at && $contact->last_sms_sent_at->isAfter($cutoff))
                    || $pending) {
                    throw ValidationException::withMessages(['contact_ids' => 'La selección contiene contactos SMS sin consentimiento, con envío reciente o pendiente.']);
                }

                $body = $template->body;
                if ($template->append_financial_summary) {
                    $balanceCents = $this->parseMoneyCents($contact->monto);
                    $discountBasisPoints = $this->parsePercentageBasisPoints($contact->descuento);
                    $discountCents = intdiv(($balanceCents * $discountBasisPoints) + 5000, 10000);
                    $settlementCents = $balanceCents - $discountCents;
                    $discountWhole = intdiv($discountBasisPoints, 100);
                    $discountFraction = $discountBasisPoints % 100;
                    $discountText = $discountFraction === 0
                        ? (string) $discountWhole
                        : rtrim($discountWhole.'.'.str_pad((string) $discountFraction, 2, '0', STR_PAD_LEFT), '0');
                    $body .= "\n\n{$settings->balance_label} $ ".$this->formatMoneyCents($balanceCents)
                        ."\n{$settings->discount_label} {$discountText}%"
                        ."\n{$settings->settlement_label} $ ".$this->formatMoneyCents($settlementCents);
                }

                $messages->push(OutboundMessage::create([
                    'company_id' => $company->id,
                    'whatsapp_contact_id' => $contact->id,
                    'user_id' => $request->user()->id,
                    'recipient' => $contact->phone,
                    'body' => $body,
                    'channel' => 'sms',
                    'status' => 'queued',
                ]));
            }

            return $messages;
        });

        foreach ($queued as $message) {
            SendSmsMessage::dispatch($message->id)->afterCommit();
        }

        return redirect()->route('collections.sms.create', ['company_id' => $company->id])
            ->with('success', "Se agregaron {$queued->count()} SMS a la cola.");
    }

    public function resetCooldown(Request $request)
    {
        $company = $request->attributes->get('activeCompany');
        if (! $company) {
            return redirect()->route('collections.sms.create')
                ->with('warning', 'Selecciona una empresa antes de restablecer el periodo.');
        }

        $resetCount = DB::transaction(function () use ($company) {
            $contacts = WhatsAppContact::query()
                ->where('company_id', $company->id)
                ->whereNotNull('last_sms_sent_at')
                ->where('sms_is_opted_in', true)
                ->whereNull('sms_opted_out_at')
                ->whereDoesntHave('messages', fn ($messages) => $messages
                    ->where('channel', 'sms')
                    ->whereIn('status', ['queued', 'sending']))
                ->lockForUpdate()
                ->get();

            if ($contacts->isEmpty()) {
                return 0;
            }

            WhatsAppContact::query()
                ->whereKey($contacts->modelKeys())
                ->update(['last_sms_sent_at' => null]);

            return $contacts->count();
        });

        return redirect()->route('collections.sms.create', ['company_id' => $company->id])
            ->with('success', "Se restableció el periodo de espera de {$resetCount} contactos SMS. El historial de mensajes se conservó.");
    }

    private function parseMoneyCents(?string $value): int
    {
        if ($value === null || ! preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', trim($value), $parts)) {
            throw ValidationException::withMessages(['contact_ids' => 'Cada contacto SMS debe tener un saldo decimal válido, por ejemplo 3379.37.']);
        }

        return ((int) $parts[1] * 100) + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    private function parsePercentageBasisPoints(?string $value): int
    {
        if ($value === null || ! preg_match('/^(100(?:\.0{1,2})?|(?:\d{1,2})(?:\.\d{1,2})?)%$/', trim($value), $parts)) {
            throw ValidationException::withMessages(['contact_ids' => 'Cada contacto SMS debe tener un descuento porcentual válido, por ejemplo 15%.']);
        }

        [$whole, $fraction] = array_pad(explode('.', $parts[1]), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function formatMoneyCents(int $cents): string
    {
        return number_format(intdiv($cents, 100), 0, '.', ',').'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function isConfigured(): bool
    {
        $config = config('services.twilio');

        return filled($config['account_sid'])
            && filled($config['auth_token'])
            && (filled($config['from']) || filled($config['messaging_service_sid']));
    }

    private function settingsFor(?int $companyId): CollectionMessageSetting
    {
        return ($companyId
            ? CollectionMessageSetting::query()->where('company_id', $companyId)->first()
            : null)
            ?? CollectionMessageSetting::query()->whereNull('company_id')->firstOrFail();
    }
}
