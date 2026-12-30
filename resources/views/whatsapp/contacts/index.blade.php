@extends('layouts.guest')

@section('content')
@php
    $contactColumns = [
        ['data' => 'name'],
        ['data' => 'phone'],
        ['data' => 'company'],
        ['data' => 'monto'],
        ['data' => 'pago_unico'],
        ['data' => 'descuento'],
        ['data' => 'whatsapp_consent'],
        ['data' => 'sms_consent'],
        ['data' => 'last_message_sent_at'],
        ['data' => 'updated_at'],
    ];
    if ($canManage) {
        $contactColumns[] = ['data' => 'id', 'type' => 'action'];
    }
@endphp
<div class="dashboard-page whatsapp-page crm-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">WhatsApp · Directorio</span>
            <h1>Contactos</h1>
            <p>Empresa: <strong>{{ $activeCompany?->name ?? ($companyFilter === 'all' ? 'Todas las empresas' : 'Sin empresa seleccionada') }}</strong>. Consulta teléfonos, datos de cartera y consentimiento por canal.</p>
        </div>
        <div class="dashboard-actions">
            <a href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany?->id]) }}" class="lb-btn lb-btn-outline"><i class="bi bi-send"></i> Enviar mensajes</a>
            @if($canManage)
                <button type="button" class="lb-btn lb-btn-primary" data-crm-reset-target="#contact-form"><i class="bi bi-person-plus"></i> Nuevo contacto</button>
            @endif
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->has('file'))
        <div class="lb-alert warning">@foreach($errors->get('file') as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    @if($errors->any() && !$errors->has('file'))
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="crm-overview-grid" aria-label="Resumen de contactos">
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-person-lines-fill"></i></span>
            <div><span>Contactos en vista</span><strong>{{ $contactsCount }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon gold"><i class="bi bi-building"></i></span>
            <div><span>Empresa</span><strong>{{ $activeCompany?->name ?? ($companyFilter === 'all' ? 'Todas' : 'Sin asignar') }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-shield-check"></i></span>
            <div><span>Consentimiento requerido</span><strong>Por canal</strong></div>
        </article>
    </section>

    @if($canManage)
        <section class="dashboard-card crm-help-card">
            <i class="bi bi-info-circle"></i>
            <p>Selecciona una fila para editar sus datos o el consentimiento. Los contactos nuevos y los importados no reciben mensajes hasta que se registre su autorización explícita.</p>
        </section>

        <section class="dashboard-card crm-editor-card" id="contact-form-section">
            <div class="crm-section-heading">
                <div>
                    <h2 data-crm-form-title>{{ $editingContact ? 'Editar contacto' : 'Agregar contacto' }}</h2>
                    <p>Registra una persona y administra su consentimiento de forma independiente para WhatsApp y SMS.</p>
                </div>
                <button type="button" class="lb-btn lb-btn-outline" data-crm-reset-target="#contact-form"><i class="bi bi-plus-lg"></i> Nuevo contacto</button>
            </div>
            <form
                id="contact-form"
                method="POST"
                action="{{ $editingContact ? route('whatsapp.contacts.update', ['contact' => $editingContact, 'company_id' => $activeCompany?->id]) : route('whatsapp.contacts.store', ['company_id' => $activeCompany?->id]) }}"
                class="whatsapp-form"
                data-crm-form
                data-create-action="{{ route('whatsapp.contacts.store', ['company_id' => $activeCompany?->id]) }}"
                data-create-title="Agregar contacto"
                data-update-title="Editar contacto"
                data-create-label="Guardar contacto"
                data-update-label="Guardar cambios"
            >
                @csrf
                    <input type="hidden" name="record_id" value="{{ old('record_id', $editingContact?->id) }}">
                    <input type="hidden" name="_method" value="PUT" data-crm-method @disabled(!$editingContact)>
                <div class="whatsapp-form-grid">
                    <div>
                        <label for="contact-company" class="form-label">Empresa de la cartera</label>
                        <select id="contact-company" name="company_id" class="form-select" required>
                            <option value="">Selecciona una empresa</option>
                            @foreach($companies as $company)
                                <option value="{{ $company->id }}" @selected(old('company_id', $editingContact?->company_id ?? $activeCompany?->id) == $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                        @error('company_id') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="contact-name" class="form-label">Nombre (opcional)</label>
                        <input id="contact-name" name="name" value="{{ old('name', $editingContact?->name) }}" class="form-control" maxlength="120">
                        @error('name') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="contact-phone" class="form-label">Teléfono internacional</label>
                        <input id="contact-phone" name="phone" value="{{ old('phone', $editingContact?->phone) }}" class="form-control" placeholder="+5215512345678" required autocomplete="tel">
                        <small class="form-text">Incluye +, código de país y número (formato E.164).</small>
                        @error('phone') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="contact-amount" class="form-label">Monto (opcional)</label>
                        <input id="contact-amount" name="monto" type="text" value="{{ old('monto', $editingContact?->monto) }}" class="form-control">
                        <small class="form-text">Saldo actual del contacto.</small>
                        @error('monto') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="contact-payment" class="form-label">Pago único (opcional)</label>
                        <input id="contact-payment" name="pago_unico" type="text" value="{{ old('pago_unico', $editingContact?->pago_unico) }}" class="form-control" placeholder="120.00">
                        <small class="form-text">Importe decimal exacto, por ejemplo 120.00. Se usa en WhatsApp y SMS; no se calcula.</small>
                        @error('pago_unico') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="contact-discount" class="form-label">Descuento (opcional)</label>
                        <input id="contact-discount" name="descuento" type="text" value="{{ old('descuento', $editingContact?->descuento) }}" class="form-control" placeholder="60%">
                        @error('descuento') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                </div>

                <section class="whatsapp-consent-box">
                    <h3>Preferencias de comunicación</h3>
                    <p class="form-text">Las altas nuevas parten como aceptadas para ambos canales con origen "Sucursal". Confirma que exista autorización para cada canal; desmarca una opción para registrar su baja.</p>
                    <input type="hidden" name="is_opted_in" value="0">
                    <label class="whatsapp-check">
                        <input type="checkbox" name="is_opted_in" value="1" @checked(old('is_opted_in', $editingContact ? ($editingContact->is_opted_in && ! $editingContact->opted_out_at) : true))>
                        <span>La persona aceptó recibir comunicaciones por WhatsApp. Desmárcalo para registrar una baja.</span>
                    </label>
                    <div>
                        <label for="contact-consent-source" class="form-label">Origen del consentimiento WhatsApp</label>
                        <input id="contact-consent-source" name="consent_source" value="{{ old('consent_source', $editingContact?->consent_source ?? 'Sucursal') }}" class="form-control" maxlength="255" placeholder="Ej. formulario web, consentimiento en sucursal">
                        @error('consent_source') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <input type="hidden" name="sms_is_opted_in" value="0">
                    <label class="whatsapp-check">
                        <input type="checkbox" name="sms_is_opted_in" value="1" @checked(old('sms_is_opted_in', $editingContact ? ($editingContact->sms_is_opted_in && ! $editingContact->sms_opted_out_at) : true))>
                        <span>La persona aceptó recibir comunicaciones por SMS.</span>
                    </label>
                    <div>
                        <label for="contact-sms-consent-source" class="form-label">Origen del consentimiento SMS</label>
                        <input id="contact-sms-consent-source" name="sms_consent_source" value="{{ old('sms_consent_source', $editingContact?->sms_consent_source ?? 'Sucursal') }}" class="form-control" maxlength="255" placeholder="Ej. formulario web, consentimiento en sucursal">
                        @error('sms_consent_source') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                </section>

                <div class="crm-form-actions">
                    <button class="lb-btn lb-btn-primary" type="submit" data-crm-submit>{{ $editingContact ? 'Guardar cambios' : 'Guardar contacto' }}</button>
                    <button class="lb-btn lb-btn-outline" type="button" data-crm-reset>Limpiar formulario</button>
                </div>
            </form>
        </section>

        <section class="dashboard-card crm-editor-card">
            <div class="crm-section-heading">
                <div>
                    <h2>Importar contactos</h2>
                    <p>Sube hasta 5,000 filas desde Excel o CSV. La plantilla incluye el campo opcional pago_unico; los nuevos contactos se marcarán como aceptados para WhatsApp y SMS con origen "Sucursal". Las bajas existentes se conservan.</p>
                </div>
                <a href="{{ route('whatsapp.contacts.template') }}" class="lb-btn lb-btn-outline"><i class="bi bi-download"></i> Descargar plantilla</a>
            </div>
            <form method="POST" action="{{ route('whatsapp.contacts.import') }}" enctype="multipart/form-data" class="whatsapp-import-form">
                @csrf
                <div>
                    <label for="import-company" class="form-label">Empresa de la cartera</label>
                    <select id="import-company" name="company_id" class="form-select" required>
                        <option value="">Selecciona una empresa</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" @selected(old('company_id', $activeCompany?->id) == $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="contacts-file" class="form-label">Archivo: nombre, telefono, monto, pago_unico, descuento</label>
                    <input id="contacts-file" type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                    <small class="form-text">El teléfono debe incluir el código internacional. Si ya existe, se actualizan nombre e importes sin alterar su consentimiento ni historial.</small>
                </div>
                <button type="submit" class="lb-btn lb-btn-primary"><i class="bi bi-upload"></i> Importar archivo</button>
            </form>
        </section>
    @endif

    <section class="dashboard-card crm-table-card">
        <div class="crm-section-heading">
            <div>
                <h2>Directorio de contactos</h2>
                <p>Busca en la cartera, ordena los resultados y revisa el consentimiento y el último envío.</p>
            </div>
            <form method="GET" action="{{ route('whatsapp.contacts.index') }}" class="whatsapp-company-filter">
                <label for="contacts-company-filter" class="form-label">Filtrar por empresa</label>
                <select id="contacts-company-filter" name="company_id" class="form-select" onchange="this.form.submit()">
                    @if(auth()->user()->isAdmin())
                        <option value="all" @selected($companyFilter === 'all')>Todas las empresas</option>
                        <option value="unassigned" @selected($companyFilter === 'unassigned')>Sin empresa asignada</option>
                    @endif
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}" @selected((string) $companyFilter === (string) $company->id)>{{ $company->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="crm-table-wrap">
            <table
                id="contact-directory-table"
                class="table table-hover crm-table"
                data-crm-table
                data-server-side="true"
                data-source="{{ route('whatsapp.contacts.manage-table') }}"
                data-filter="#contacts-company-filter"
                data-columns='@json($contactColumns)'
            >
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Teléfono</th>
                        <th>Empresa</th>
                        <th>Monto</th>
                        <th>Pago único</th>
                        <th>Descuento</th>
                        <th>WhatsApp</th>
                        <th>SMS</th>
                        <th>Último mensaje aceptado</th>
                        <th>Actualizado</th>
                        @if($canManage)<th>Acciones</th>@endif
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>

    @if($canManage)
        <form id="contact-delete-form" method="POST" action="" hidden>
            @csrf
            @method('DELETE')
        </form>
    @endif
</div>

@if($canManage)
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tableElement = $('#contact-directory-table');
    const deleteForm = document.getElementById('contact-delete-form');

    tableElement.on('click', '[data-delete-contact]', function (event) {
        event.preventDefault();
        event.stopPropagation();
        const record = tableElement.DataTable().row($(this).closest('tr')).data()?.crm_record;
        if (!record?.deleteUrl) return;
        if (!window.confirm('¿Eliminar este contacto? Los registros de mensajes se conservarán.')) return;
        deleteForm.action = record.deleteUrl;
        deleteForm.requestSubmit();
    });
});
</script>
@endif
@endsection
