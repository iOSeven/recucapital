<?php

namespace App\Http\Controllers;

use App\Jobs\SendWhatsAppMessage;
use App\Models\Company;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WhatsAppMessageController extends Controller
{
    private const MAX_RECIPIENTS = 100;

    public function create()
    {
        $request = request();
        $company = $request->attributes->get('activeCompany');
        $templates = WhatsAppTemplate::query()
            ->where('category', 'UTILITY')
            ->where('status', 'APPROVED')
            ->where(function ($query) use ($company, $request) {
                $query->where('company_id', $company?->id);
                if ($company && $request->user()->isAdmin()) {
                    $query->orWhereNull('company_id');
                }
            });
        $messages = WhatsAppMessage::query()
            ->where('channel', 'whatsapp')
            ->where(function ($query) use ($company) {
                $query->where('company_id', $company?->id)
                    ->orWhere(fn ($legacy) => $legacy
                        ->whereNull('company_id')
                        ->whereHas('contact', fn ($contacts) => $contacts->where('company_id', $company?->id)));
            })
            ->latest()
            ->limit(20)
            ->get();

        return view('whatsapp.messages.create', [
            'messages' => $messages,
            'approvedTemplates' => $templates->orderBy('name')->orderBy('language')->get(),
            'isConfigured' => $this->isConfigured(),
            'cooldownDays' => $this->repeatCooldownDays(),
            'activeCompany' => $company,
            'canManage' => $request->user()->isAdmin() || $company?->usersCanManageModule('whatsapp'),
            'companies' => $request->user()->isAdmin()
                ? Company::query()->orderBy('name')->get()
                : $request->user()->companies()->where('companies.active', true)->orderBy('name')->get(),
        ]);
    }

    public function tableContacts(Request $request)
    {
        $validated = $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:1', 'max:100'],
            'status' => ['nullable', Rule::in([
                'all',
                'eligible',
                'never_sent',
                'recently_sent',
                'sent_cooldown_complete',
                'queued',
                'no_consent',
            ])],
            'search' => ['nullable', 'array'],
            'search.value' => ['nullable', 'string', 'max:100'],
            'order' => ['nullable', 'array', 'max:1'],
            'order.0.column' => ['nullable', 'integer', 'min:0', 'max:4'],
            'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $cutoff = now()->subDays($this->repeatCooldownDays());
        $query = WhatsAppContact::query()
            ->where('company_id', $request->attributes->get('activeCompany')?->id)
            ->select([
                'id',
                'name',
                'phone',
                'is_opted_in',
                'opted_out_at',
                'last_message_sent_at',
            ])
            ->withExists([
                'messages as has_pending_message' => fn ($messages) => $messages->where('channel', 'whatsapp')->whereIn('status', ['queued', 'sending']),
            ]);
        $recordsTotal = (clone $query)->count();

        match ($validated['status'] ?? 'all') {
            'eligible' => $this->applyEligibleFilter($query, $cutoff),
            'never_sent' => $query->whereNull('last_message_sent_at'),
            'recently_sent' => $query->where('last_message_sent_at', '>', $cutoff),
            'sent_cooldown_complete' => $query->whereNotNull('last_message_sent_at')
                ->where('last_message_sent_at', '<=', $cutoff),
            'queued' => $query->whereHas('messages', fn ($messages) => $messages->where('channel', 'whatsapp')->whereIn('status', ['queued', 'sending'])),
            'no_consent' => $query->where(fn ($contacts) => $contacts
                ->where('is_opted_in', false)
                ->orWhereNotNull('opted_out_at')),
            default => null,
        };

        $term = trim($validated['search']['value'] ?? '');
        if ($term !== '') {
            $query->where(fn ($contacts) => $contacts
                ->where('name', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%"));
        }

        $recordsFiltered = (clone $query)->count();
        $orderColumns = [
            1 => 'name',
            2 => 'phone',
            3 => 'last_message_sent_at',
        ];
        $orderColumn = $validated['order'][0]['column'] ?? 3;
        $query->orderBy(
            $orderColumns[$orderColumn] ?? 'last_message_sent_at',
            $validated['order'][0]['dir'] ?? 'desc'
        )->orderBy('id');

        $contacts = $query
            ->skip($validated['start'] ?? 0)
            ->take($validated['length'] ?? 25)
            ->get();

        $data = $contacts->map(function (WhatsAppContact $contact) use ($cutoff) {
            $eligible = $contact->is_opted_in
                && $contact->opted_out_at === null
                && ($contact->last_message_sent_at === null || ! $contact->last_message_sent_at->isAfter($cutoff))
                && ! $contact->has_pending_message;
            $status = ! $contact->is_opted_in || $contact->opted_out_at !== null
                ? 'Sin consentimiento'
                : ($contact->has_pending_message
                    ? 'En cola'
                    : ($contact->last_message_sent_at === null
                        ? 'Nunca enviado'
                        : ($contact->last_message_sent_at->isAfter($cutoff)
                            ? 'Enviado recientemente'
                            : 'Periodo cumplido')));

            return [
                'id' => $contact->id,
                'name' => $contact->name,
                'phone' => $contact->phone,
                'last_message_sent_at' => $contact->last_message_sent_at?->format('d/m/Y H:i'),
                'status' => $status,
                'is_eligible' => $eligible,
            ];
        });

        return response()->json([
            'draw' => (int) ($validated['draw'] ?? 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    public function store(Request $request)
    {
        if (! $this->isConfigured()) {
            return back()->withInput()->with(
                'warning',
                'Configura WhatsApp Cloud API en el archivo .env antes de iniciar envíos.'
            );
        }

        $validated = $request->validate([
            'contact_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECIPIENTS],
            'contact_ids.*' => ['required', 'integer', 'distinct', 'exists:whatsapp_contacts,id'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'template_id' => ['required', 'integer', 'exists:whatsapp_templates,id'],
            'body' => ['prohibited'],
            'saved_message_id' => ['prohibited'],
            'consent_confirmation' => ['accepted'],
        ], [
            'contact_ids.max' => 'Puedes seleccionar hasta '.self::MAX_RECIPIENTS.' contactos por envío.',
            'consent_confirmation.accepted' => 'Confirma que los destinatarios aceptaron recibir mensajes.',
        ]);

        $company = $request->attributes->get('activeCompany');
        $submittedCompanyId = $validated['company_id'] ?? $company?->id;
        if (! $company || $company->id !== (int) $submittedCompanyId) {
            throw ValidationException::withMessages([
                'company_id' => 'Selecciona una empresa antes de preparar el envío.',
            ]);
        }

        $messages = DB::transaction(function () use ($validated, $request, $company) {
            $template = WhatsAppTemplate::query()
                ->whereKey($validated['template_id'])
                ->where('category', 'UTILITY')
                ->where('status', 'APPROVED')
                ->where(function ($query) use ($company, $request) {
                    $query->where('company_id', $company->id);
                    if ($request->user()->isAdmin()) {
                        $query->orWhereNull('company_id');
                    }
                })
                ->lockForUpdate()
                ->first();

            if (! $template) {
                throw ValidationException::withMessages([
                    'template_id' => 'Selecciona una plantilla Utility aprobada en Meta.',
                ]);
            }

            $contacts = WhatsAppContact::query()
                ->where('company_id', $company->id)
                ->whereIn('id', $validated['contact_ids'])
                ->lockForUpdate()
                ->get();
            $cutoff = now()->subDays($this->repeatCooldownDays());
            $pendingContactIds = WhatsAppMessage::query()
                ->whereIn('whatsapp_contact_id', $contacts->pluck('id'))
                ->where('channel', 'whatsapp')
                ->whereIn('status', ['queued', 'sending'])
                ->pluck('whatsapp_contact_id')
                ->all();

            $ineligible = $contacts->contains(fn (WhatsAppContact $contact) => ! $contact->is_opted_in
                || $contact->opted_out_at !== null
                || ($contact->last_message_sent_at !== null && $contact->last_message_sent_at->isAfter($cutoff))
                || in_array($contact->id, $pendingContactIds));

            if ($contacts->count() !== count($validated['contact_ids']) || $ineligible) {
                throw ValidationException::withMessages([
                    'contact_ids' => 'La selección contiene contactos sin consentimiento vigente, con un envío reciente o que ya están en cola. Actualiza la lista e intenta de nuevo.',
                ]);
            }

            return $contacts->map(function (WhatsAppContact $contact) use ($template, $request, $company) {
                [$components, $body] = $this->resolveTemplateData($template, $contact);

                return WhatsAppMessage::create([
                    'company_id' => $company->id,
                    'whatsapp_contact_id' => $contact->id,
                    'user_id' => $request->user()->id,
                    'recipient' => $contact->phone,
                    'body' => $body,
                    'channel' => 'whatsapp',
                    'template_name' => $template->name,
                    'template_language' => $template->language,
                    'template_components' => $components,
                    'status' => 'queued',
                ]);
            });
        });

        foreach ($messages as $message) {
            SendWhatsAppMessage::dispatch($message->id)->afterCommit();
        }

        return redirect()->route('whatsapp.messages.create', ['company_id' => $company->id])
            ->with('success', "Se agregaron {$messages->count()} mensajes a la cola.");
    }

    public function resetCooldown(Request $request)
    {
        $company = $request->attributes->get('activeCompany');
        if (! $company) {
            return redirect()->route('whatsapp.messages.create')
                ->with('warning', 'Selecciona una empresa antes de restablecer el periodo.');
        }

        $resetCount = DB::transaction(function () use ($company) {
            $contacts = WhatsAppContact::query()
                ->where('company_id', $company->id)
                ->whereNotNull('last_message_sent_at')
                ->where('is_opted_in', true)
                ->whereNull('opted_out_at')
                ->whereDoesntHave('messages', fn ($messages) => $messages
                    ->where('channel', 'whatsapp')
                    ->whereIn('status', ['queued', 'sending']))
                ->lockForUpdate()
                ->get();

            if ($contacts->isEmpty()) {
                return 0;
            }

            WhatsAppContact::query()
                ->whereKey($contacts->modelKeys())
                ->update(['last_message_sent_at' => null]);

            return $contacts->count();
        });

        return redirect()->route('whatsapp.messages.create', ['company_id' => $company->id])
            ->with('success', "Se restableció el periodo de espera de {$resetCount} contactos WhatsApp. El historial de mensajes se conservó.");
    }

    private function isConfigured(): bool
    {
        $config = config('services.whatsapp');

        return filled($config['access_token'])
            && filled($config['phone_number_id'])
            && filled($config['graph_api_version']);
    }

    private function resolveTemplateData(WhatsAppTemplate $template, WhatsAppContact $contact): array
    {
        $parameters = $template->parameters ?? [];
        if ($parameters === []) {
            return [[], $template->body_preview];
        }

        $values = [];
        $apiParameters = [];
        foreach ($parameters as $parameter) {
            $value = match ($parameter['source']) {
                'contact_name' => $contact->name,
                'contact_phone' => $contact->phone,
                'fixed' => $parameter['value'],
            };

            if (blank($value)) {
                throw ValidationException::withMessages([
                    'contact_ids' => "El contacto {$contact->phone} no tiene un valor para la variable de la plantilla.",
                ]);
            }

            $value = (string) $value;
            $apiParameter = [
                'type' => 'text',
                'text' => $value,
            ];

            if ($template->parameter_format === 'named') {
                $name = $parameter['name'];
                $values[$name] = $value;
                $apiParameter['parameter_name'] = $name;
            } else {
                $values[] = $value;
            }

            $apiParameters[] = $apiParameter;
        }

        $body = $template->parameter_format === 'named'
            ? preg_replace_callback(
                '/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/',
                fn (array $match) => $values[$match[1]],
                $template->body_preview
            )
            : $this->renderPositionalBody($template->body_preview, $values);

        return [[[
            'type' => 'body',
            'parameters' => $apiParameters,
        ]], $body];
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
        );
    }

    private function repeatCooldownDays(): int
    {
        $days = config('services.whatsapp.repeat_cooldown_days');

        if (! is_int($days) || $days < 1) {
            throw new InvalidArgumentException('WHATSAPP_REPEAT_COOLDOWN_DAYS debe ser un entero mayor que cero.');
        }

        return $days;
    }

    private function applyEligibleFilter($query, $cutoff): void
    {
        $query->where('is_opted_in', true)
            ->whereNull('opted_out_at')
            ->where(fn ($contacts) => $contacts
                ->whereNull('last_message_sent_at')
                ->orWhere('last_message_sent_at', '<=', $cutoff))
            ->whereDoesntHave('messages', fn ($messages) => $messages->where('channel', 'whatsapp')->whereIn('status', ['queued', 'sending']));
    }
}
