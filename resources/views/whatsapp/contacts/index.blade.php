@extends('layouts.guest')

@section('content')
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">WhatsApp</span>
            <h1>Contactos</h1>
            <p>Administra teléfonos y el consentimiento para recibir mensajes.</p>
        </div>
        <div class="dashboard-actions">
            <a href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany?->id]) }}" class="lb-btn lb-btn-outline">
                <i class="bi bi-send"></i> Enviar mensajes
            </a>
            @if($canManage)
                <a href="{{ route('whatsapp.contacts.create', ['company_id' => $activeCompany?->id]) }}" class="lb-btn lb-btn-primary">
                    <i class="bi bi-person-plus"></i> Agregar contacto
                </a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="lb-alert success">{{ session('success') }}</div>
    @endif
    @if($errors->has('file'))
        <div class="lb-alert warning">
            @foreach($errors->get('file') as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if($canManage)
    <section class="dashboard-card whatsapp-import-card">
        <div class="card-header-row">
            <div>
                <h3>Importar contactos desde Excel</h3>
                <p>Sube hasta 5,000 filas en Excel (.xlsx, .xls) o CSV. Usa texto en todas las columnas y expresa el descuento como porcentaje, por ejemplo 60%. Los contactos nuevos se importan sin consentimiento para WhatsApp ni SMS.</p>
            </div>
            <a href="{{ route('whatsapp.contacts.template') }}" class="lb-btn lb-btn-outline">
                <i class="bi bi-download"></i> Descargar plantilla
            </a>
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
                <label for="contacts-file" class="form-label">Archivo con columnas: nombre, telefono, monto, descuento</label>
                <input id="contacts-file" type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                <small class="form-text">El teléfono debe incluir el código de país, por ejemplo +5215512345678. Si un CSV elimina el + inicial, conserva todos los dígitos internacionales. Si el teléfono ya existe, se actualizan nombre, monto y descuento, sin alterar su consentimiento ni historial.</small>
            </div>
            <button type="submit" class="lb-btn lb-btn-primary">
                <i class="bi bi-upload"></i> Importar archivo
            </button>
        </form>
    </section>
    @endif

    <section class="dashboard-card table-card">
        <div class="card-header-row">
            <div>
                <h3>Directorio</h3>
                <p>Los mensajes solo se pueden dirigir a contactos con consentimiento vigente.</p>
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

        <div class="table-responsive">
            <table class="lb-table">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Teléfono (E.164)</th>
                        <th>Empresa</th>
                        <th>Monto</th>
                        <th>Descuento</th>
                        <th>Consentimiento</th>
                        <th>Consentimiento SMS</th>
                        <th>Origen</th>
                        <th>Origen consentimiento SMS</th>
                        <th>Último mensaje aceptado</th>
                        <th>Actualizado</th>
                        @if($canManage)<th>Acciones</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($contacts as $contact)
                        <tr>
                            <td>{{ $contact->name ?: '—' }}</td>
                            <td>{{ $contact->phone }}</td>
                            <td>{{ $contact->company?->name ?? 'Sin empresa' }}</td>
                            <td>{{ $contact->monto ?: '—' }}</td>
                            <td>{{ $contact->descuento ?: '—' }}</td>
                            <td>
                                @if($contact->is_opted_in && !$contact->opted_out_at)
                                    <span class="whatsapp-status is-active">Aceptado</span>
                                @else
                                    <span class="whatsapp-status is-inactive">Sin consentimiento</span>
                                @endif
                            </td>
                            <td>
                                @if($contact->sms_is_opted_in && !$contact->sms_opted_out_at)
                                    <span class="whatsapp-status is-active">Aceptado</span>
                                @else
                                    <span class="whatsapp-status is-inactive">Sin consentimiento</span>
                                @endif
                            </td>
                            <td>{{ $contact->consent_source ?: '—' }}</td>
                            <td>{{ $contact->sms_consent_source ?: '—' }}</td>
                            <td>{{ $contact->last_message_sent_at?->format('d/m/Y H:i') ?? 'Nunca' }}</td>
                            <td>{{ $contact->updated_at->format('d/m/Y H:i') }}</td>
                            @if($canManage)
                                <td>
                                    <div class="whatsapp-row-actions">
                                        <a class="lb-btn lb-btn-outline" href="{{ route('whatsapp.contacts.edit', ['contact' => $contact, 'company_id' => $activeCompany?->id]) }}">Editar / baja</a>
                                        <form method="POST" action="{{ route('whatsapp.contacts.destroy', ['contact' => $contact, 'company_id' => $activeCompany?->id]) }}" onsubmit="return confirm('¿Eliminar este contacto? Los registros de mensajes se conservarán.');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="lb-btn lb-btn-danger" type="submit">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canManage ? 12 : 11 }}">
                                <div class="lb-empty">
                                    <i class="bi bi-person-lines-fill"></i>
                                    <h4>Aún no hay contactos</h4>
                                    <p>Agrega teléfonos en formato internacional. Registra el consentimiento antes de incluirlos en un envío.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="dashboard-pagination">{{ $contacts->links() }}</div>
    </section>
</div>
@endsection
