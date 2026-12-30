<?php

namespace App\Http\Controllers;

use App\Exports\WhatsAppContactsTemplateExport;
use App\Imports\WhatsAppContactsImport;
use App\Models\Company;
use App\Models\WhatsAppContact;
use App\Services\ContactAmountFormatter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

class WhatsAppContactController extends Controller
{
    public function index(Request $request)
    {
        $activeCompany = $request->attributes->get('activeCompany');
        $editingContactId = $request->session()->getOldInput('record_id');
        $editingContact = $editingContactId
            ? WhatsAppContact::query()->find($editingContactId)
            : null;
        if ($editingContact && ! $request->user()->isAdmin()
            && $editingContact->company_id !== $activeCompany?->id) {
            $editingContact = null;
        }

        $query = WhatsAppContact::query()->with('company')->latest();
        $companyFilter = $request->attributes->get('companyFilter');

        if ($companyFilter === 'unassigned') {
            $query->whereNull('company_id');
        } elseif ($companyFilter !== 'all') {
            $query->where('company_id', $request->attributes->get('activeCompany')?->id);
        }

        return view('whatsapp.contacts.index', [
            'contactsCount' => $query->count(),
            'editingContact' => $editingContact,
            'companies' => $request->user()->isAdmin()
                ? Company::query()->orderBy('name')->get()
                : $request->user()->companies()->where('companies.active', true)->orderBy('name')->get(),
            'activeCompany' => $request->attributes->get('activeCompany'),
            'companyFilter' => $companyFilter,
            'canManage' => $request->user()->isAdmin()
                || $request->attributes->get('activeCompany')?->usersCanManageModule('whatsapp'),
        ]);
    }

    public function tableForManagement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'company_id' => ['nullable', 'string', 'max:20'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'array'],
            'search.value' => ['nullable', 'string', 'max:100'],
            'order' => ['nullable', 'array', 'max:1'],
            'order.0.column' => ['nullable', 'integer', 'min:0', 'max:9'],
            'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $companyFilter = $request->attributes->get('companyFilter');
        $company = $request->attributes->get('activeCompany');
        $canManage = $request->user()->isAdmin() || $company?->usersCanManageModule('whatsapp');
        $query = WhatsAppContact::query()->with('company');
        if ($companyFilter === 'unassigned') {
            $query->whereNull('company_id');
        } elseif ($companyFilter !== 'all') {
            $query->where('company_id', $request->attributes->get('activeCompany')?->id);
        }

        $recordsTotal = (clone $query)->count();
        $term = trim($validated['search']['value'] ?? '');
        if ($term !== '') {
            $query->where(function ($contacts) use ($term): void {
                $contacts->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('monto', 'like', "%{$term}%")
                    ->orWhere('pago_unico', 'like', "%{$term}%")
                    ->orWhere('descuento', 'like', "%{$term}%")
                    ->orWhereHas('company', fn ($companies) => $companies->where('name', 'like', "%{$term}%"));
            });
        }

        $recordsFiltered = (clone $query)->count();
        $orderColumns = [
            0 => 'name',
            1 => 'phone',
            2 => 'company_id',
            3 => 'monto',
            4 => 'pago_unico',
            5 => 'descuento',
            6 => 'is_opted_in',
            7 => 'sms_is_opted_in',
            8 => 'last_message_sent_at',
            9 => 'updated_at',
        ];
        $orderColumn = $validated['order'][0]['column'] ?? 9;
        $query->orderBy(
            $orderColumns[$orderColumn] ?? 'updated_at',
            $validated['order'][0]['dir'] ?? 'desc'
        )->orderBy('id');

        $contacts = $query
            ->skip($validated['start'] ?? 0)
            ->take($validated['length'] ?? 10)
            ->get();

        return response()->json([
            'draw' => (int) ($validated['draw'] ?? 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $contacts->map(fn (WhatsAppContact $contact) => [
                'id' => $contact->id,
                'name' => $contact->name ?: '—',
                'phone' => $contact->phone,
                'company' => $contact->company?->name ?? 'Sin empresa',
                'monto' => $contact->monto ?: '—',
                'pago_unico' => $contact->pago_unico ?: '—',
                'descuento' => $contact->descuento ?: '—',
                'whatsapp_consent' => $contact->is_opted_in && ! $contact->opted_out_at
                    ? 'Aceptado'
                    : 'Sin consentimiento',
                'sms_consent' => $contact->sms_is_opted_in && ! $contact->sms_opted_out_at
                    ? 'Aceptado'
                    : 'Sin consentimiento',
                'last_message_sent_at' => $contact->last_message_sent_at?->format('d/m/Y H:i') ?? 'Nunca',
                'updated_at' => $contact->updated_at->format('d/m/Y H:i'),
                'crm_record' => $canManage ? [
                    'values' => [
                        'id' => $contact->id,
                        'record_id' => $contact->id,
                        'company_id' => $contact->company_id,
                        'name' => $contact->name,
                        'phone' => $contact->phone,
                        'monto' => $contact->monto,
                        'pago_unico' => $contact->pago_unico,
                        'descuento' => $contact->descuento,
                        'is_opted_in' => $contact->is_opted_in && ! $contact->opted_out_at,
                        'consent_source' => $contact->consent_source,
                        'sms_is_opted_in' => $contact->sms_is_opted_in && ! $contact->sms_opted_out_at,
                        'sms_consent_source' => $contact->sms_consent_source,
                    ],
                    'updateUrl' => route('whatsapp.contacts.update', [
                        'contact' => $contact,
                        'company_id' => $contact->company_id,
                    ]),
                    'deleteUrl' => route('whatsapp.contacts.destroy', [
                        'contact' => $contact,
                        'company_id' => $contact->company_id,
                    ]),
                ] : null,
            ]),
        ]);
    }

    public function import(Request $request)
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
        ], [
            'file.mimes' => 'Sube un archivo Excel (.xlsx o .xls) o CSV.',
            'file.max' => 'El archivo no puede superar 10 MB.',
        ]);

        $import = new WhatsAppContactsImport;
        Excel::import($import, $validated['file']);
        $rows = $import->rows;
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages([
                'file' => 'El archivo no contiene filas para importar.',
            ]);
        }

        $requiredHeaders = ['nombre', 'telefono', 'monto', 'descuento'];
        $firstRow = $rows->first();
        $headers = $firstRow instanceof Collection
            ? array_keys($firstRow->all())
            : array_keys($firstRow);
        $missingHeaders = array_diff($requiredHeaders, $headers);
        $hasPaymentHeader = in_array('pago_unico', $headers, true);

        if ($missingHeaders !== []) {
            throw ValidationException::withMessages([
                'file' => 'El archivo debe incluir los encabezados nombre, telefono, monto y descuento. pago_unico es una columna opcional.',
            ]);
        }

        if ($rows->count() > 5000) {
            throw ValidationException::withMessages([
                'file' => 'El archivo no puede contener más de 5,000 filas.',
            ]);
        }

        $records = [];
        $seenPhones = [];
        $errors = [];

        foreach ($rows->values() as $index => $row) {
            $rowNumber = $index + 2;
            $phone = is_scalar($row['telefono'] ?? null) ? trim((string) $row['telefono']) : '';
            $phone = preg_replace('/[\s().-]/', '', ltrim($phone, "'"));
            if (preg_match('/^\d{8,15}$/', $phone)) {
                $phone = '+'.$phone;
            }

            $attributes = [
                'nombre' => is_scalar($row['nombre'] ?? null) ? trim((string) $row['nombre']) : null,
                'telefono' => $phone,
                'monto' => is_scalar($row['monto'] ?? null) && trim((string) $row['monto']) !== ''
                    ? trim((string) $row['monto'])
                    : null,
                'pago_unico' => is_scalar($row['pago_unico'] ?? null) && trim((string) $row['pago_unico']) !== ''
                    ? trim((string) $row['pago_unico'])
                    : null,
                'descuento' => is_scalar($row['descuento'] ?? null) && trim((string) $row['descuento']) !== ''
                    ? trim((string) $row['descuento'])
                    : null,
            ];
            $validator = Validator::make($attributes, [
                'nombre' => ['required', 'string', 'max:120'],
                'telefono' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
                'monto' => ['nullable', 'string', 'max:255'],
                'pago_unico' => ['nullable', 'string', 'max:255', 'regex:'.ContactAmountFormatter::INPUT_PATTERN],
                'descuento' => ['nullable', 'string', 'regex:/^(?:100(?:\.0{1,2})?|(?:\d{1,2})(?:\.\d{1,2})?)%$/'],
            ], [
                'nombre.required' => 'El nombre es obligatorio.',
                'telefono.regex' => 'El teléfono debe incluir el código de país, por ejemplo +5215512345678.',
                'pago_unico.regex' => 'El pago único debe ser un importe decimal sin moneda, por ejemplo 120.00.',
                'descuento.regex' => 'El descuento debe ser un porcentaje de 0% a 100%, por ejemplo 60%.',
            ]);

            if ($validator->fails()) {
                $errors[] = 'Fila '.$rowNumber.': '.implode(' ', $validator->errors()->all());

                continue;
            }

            $phone = $attributes['telefono'];
            if (isset($seenPhones[$phone])) {
                $errors[] = "Fila {$rowNumber}: el teléfono {$phone} está duplicado en el archivo.";

                continue;
            }
            $seenPhones[$phone] = true;

            $records[] = [
                'name' => $attributes['nombre'],
                'phone' => $phone,
                'monto' => $attributes['monto'],
                'pago_unico' => $attributes['pago_unico'],
                'descuento' => $attributes['descuento'],
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'file' => array_slice($errors, 0, 20),
            ]);
        }

        $company = $request->attributes->get('activeCompany');
        $companyId = (int) ($validated['company_id'] ?? $company?->id);
        if (! $company || $company->id !== $companyId) {
            throw ValidationException::withMessages([
                'company_id' => 'Selecciona una empresa antes de importar la cartera.',
            ]);
        }
        $records = array_map(fn (array $record) => ['company_id' => $companyId, ...$record], $records);
        $existingCount = WhatsAppContact::query()
            ->where('company_id', $companyId)
            ->whereIn('phone', array_column($records, 'phone'))
            ->count();
        $now = now();
        $records = array_map(fn (array $record) => [
            ...$record,
            'is_opted_in' => true,
            'opted_in_at' => $now,
            'consent_source' => 'Sucursal',
            'sms_is_opted_in' => true,
            'sms_opted_in_at' => $now,
            'sms_consent_source' => 'Sucursal',
        ], $records);

        try {
            $updateColumns = ['name', 'monto', 'descuento', 'updated_at'];
            if ($hasPaymentHeader) {
                $updateColumns[] = 'pago_unico';
            }

            DB::transaction(function () use ($records, $now, $updateColumns) {
                foreach (array_chunk($records, 500) as $chunk) {
                    $rows = array_map(fn (array $record) => [
                        ...$record,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $chunk);

                    WhatsAppContact::upsert(
                        $rows,
                        ['company_id', 'phone'],
                        $updateColumns
                    );
                }
            });
        } catch (QueryException $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'file' => 'No se pudo importar el archivo por un conflicto con la base de datos. No se aplicaron cambios.',
            ]);
        }

        return redirect()->route('whatsapp.contacts.index')
            ->with('success', count($records).' contactos procesados para la empresa seleccionada; '.$existingCount.' existentes actualizados. Los nuevos contactos se marcaron como aceptados para WhatsApp y SMS con origen "Sucursal". Los registros existentes conservaron sus consentimientos y bajas.');
    }

    public function template()
    {
        return Excel::download(new WhatsAppContactsTemplateExport, 'plantilla-contactos-whatsapp.xlsx', ExcelWriter::XLSX);
    }

    public function create()
    {
        $request = request();

        return view('whatsapp.contacts.form', [
            'contact' => new WhatsAppContact([
                'is_opted_in' => true,
                'consent_source' => 'Sucursal',
                'sms_is_opted_in' => true,
                'sms_consent_source' => 'Sucursal',
            ]),
            'formAction' => route('whatsapp.contacts.store'),
            'formMethod' => 'POST',
            'title' => 'Agregar contacto',
            'companies' => $request->user()->isAdmin()
                ? Company::query()->orderBy('name')->get()
                : $request->user()->companies()->where('companies.active', true)->orderBy('name')->get(),
            'activeCompany' => $request->attributes->get('activeCompany'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateContact($request);
        $isOptedIn = $request->boolean('is_opted_in');

        WhatsAppContact::create([
            'company_id' => $validated['company_id'],
            'name' => $validated['name'] ?? null,
            'phone' => $validated['phone'],
            'monto' => $validated['monto'] ?? null,
            'pago_unico' => $validated['pago_unico'] ?? null,
            'descuento' => $validated['descuento'] ?? null,
            'is_opted_in' => $isOptedIn,
            'opted_in_at' => $isOptedIn ? now() : null,
            'consent_source' => $isOptedIn ? $validated['consent_source'] : null,
            'sms_is_opted_in' => $request->boolean('sms_is_opted_in'),
            'sms_opted_in_at' => $request->boolean('sms_is_opted_in') ? now() : null,
            'sms_consent_source' => $request->boolean('sms_is_opted_in') ? $validated['sms_consent_source'] : null,
        ]);

        return redirect()->route('whatsapp.contacts.index')
            ->with('success', 'Contacto agregado correctamente.');
    }

    public function edit(WhatsAppContact $contact)
    {
        $this->ensureContactCompany(request(), $contact);
        $request = request();

        return view('whatsapp.contacts.form', [
            'contact' => $contact,
            'formAction' => route('whatsapp.contacts.update', $contact),
            'formMethod' => 'PUT',
            'title' => 'Editar contacto',
            'companies' => $request->user()->isAdmin()
                ? Company::query()->orderBy('name')->get()
                : $request->user()->companies()
                    ->where('companies.active', true)
                    ->whereKey($contact->company_id)
                    ->get(),
            'activeCompany' => $request->attributes->get('activeCompany'),
        ]);
    }

    public function update(Request $request, WhatsAppContact $contact)
    {
        $this->ensureContactCompany($request, $contact);
        $validated = $this->validateContact($request, $contact);
        $isOptedIn = $request->boolean('is_opted_in');
        $wasOptedIn = $contact->is_opted_in;
        $isSmsOptedIn = $request->boolean('sms_is_opted_in');
        $wasSmsOptedIn = $contact->sms_is_opted_in;

        $contact->update([
            'company_id' => $validated['company_id'],
            'name' => $validated['name'] ?? null,
            'phone' => $validated['phone'],
            'monto' => $validated['monto'] ?? null,
            'pago_unico' => $validated['pago_unico'] ?? null,
            'descuento' => $validated['descuento'] ?? null,
            'is_opted_in' => $isOptedIn,
            'opted_in_at' => $isOptedIn ? ($wasOptedIn ? $contact->opted_in_at : now()) : $contact->opted_in_at,
            'opted_out_at' => $isOptedIn ? null : ($wasOptedIn ? now() : $contact->opted_out_at),
            'consent_source' => $isOptedIn ? $validated['consent_source'] : $contact->consent_source,
            'sms_is_opted_in' => $isSmsOptedIn,
            'sms_opted_in_at' => $isSmsOptedIn ? ($wasSmsOptedIn ? $contact->sms_opted_in_at : now()) : $contact->sms_opted_in_at,
            'sms_opted_out_at' => $isSmsOptedIn ? null : ($wasSmsOptedIn ? now() : $contact->sms_opted_out_at),
            'sms_consent_source' => $isSmsOptedIn ? $validated['sms_consent_source'] : $contact->sms_consent_source,
        ]);

        return redirect()->route('whatsapp.contacts.index')
            ->with('success', 'Contacto actualizado correctamente.');
    }

    public function destroy(Request $request, WhatsAppContact $contact)
    {
        $this->ensureContactCompany($request, $contact);
        $contact->delete();

        return redirect()->route('whatsapp.contacts.index')
            ->with('success', 'Contacto eliminado. Los registros de mensajes se conservaron.');
    }

    private function validateContact(Request $request, ?WhatsAppContact $contact = null): array
    {
        $companyId = $request->input('company_id', $request->attributes->get('activeCompany')?->id);
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'name' => ['nullable', 'string', 'max:120'],
            'monto' => ['nullable', 'string', 'max:255'],
            'pago_unico' => ['nullable', 'string', 'max:255', 'regex:'.ContactAmountFormatter::INPUT_PATTERN],
            'descuento' => ['nullable', 'string', 'regex:/^(?:100(?:\.0{1,2})?|(?:\d{1,2})(?:\.\d{1,2})?)%$/'],
            'phone' => [
                'required',
                'string',
                'regex:/^\+[1-9]\d{7,14}$/',
                Rule::unique('whatsapp_contacts', 'phone')
                    ->where(fn ($query) => $query->where('company_id', $companyId))
                    ->ignore($contact),
            ],
            'is_opted_in' => ['sometimes', 'boolean'],
            'sms_is_opted_in' => ['sometimes', 'boolean'],
            'consent_source' => [
                Rule::requiredIf($request->boolean('is_opted_in')),
                'nullable',
                'string',
                'max:255',
            ],
            'sms_consent_source' => [
                Rule::requiredIf($request->boolean('sms_is_opted_in')),
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'phone.regex' => 'Usa el formato internacional E.164, por ejemplo +5215512345678.',
            'pago_unico.regex' => 'El pago único debe ser un importe decimal sin moneda, por ejemplo 120.00.',
            'descuento.regex' => 'El descuento debe ser un porcentaje de 0% a 100%, por ejemplo 60%.',
            'consent_source.required' => 'Indica cómo se registró el consentimiento.',
            'sms_consent_source.required' => 'Indica cómo se registró el consentimiento para SMS.',
        ]);

        $company = $request->attributes->get('activeCompany');
        $companyId = (int) ($validated['company_id'] ?? $company?->id);
        if (! $company || $company->id !== $companyId) {
            throw ValidationException::withMessages([
                'company_id' => 'Selecciona una empresa antes de guardar el contacto.',
            ]);
        }

        $validated['company_id'] = $companyId;

        return $validated;
    }

    private function ensureContactCompany(Request $request, WhatsAppContact $contact): void
    {
        if (! $request->user()->isAdmin()
            && $contact->company_id !== $request->attributes->get('activeCompany')?->id) {
            abort(404);
        }
    }
}
