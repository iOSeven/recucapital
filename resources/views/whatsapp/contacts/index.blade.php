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
            <a href="{{ route('whatsapp.messages.create') }}" class="lb-btn lb-btn-outline">
                <i class="bi bi-send"></i> Enviar mensajes
            </a>
            <a href="{{ route('whatsapp.contacts.create') }}" class="lb-btn lb-btn-primary">
                <i class="bi bi-person-plus"></i> Agregar contacto
            </a>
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
                <label for="contacts-file" class="form-label">Archivo con columnas: nombre, telefono, monto, descuento</label>
                <input id="contacts-file" type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                <small class="form-text">El teléfono debe incluir el código de país, por ejemplo +5215512345678. Si un CSV elimina el + inicial, conserva todos los dígitos internacionales. Si el teléfono ya existe, se actualizan nombre, monto y descuento, sin alterar su consentimiento ni historial.</small>
            </div>
            <button type="submit" class="lb-btn lb-btn-primary">
                <i class="bi bi-upload"></i> Importar archivo
            </button>
        </form>
    </section>

    <section class="dashboard-card table-card">
        <div class="card-header-row">
            <div>
                <h3>Directorio</h3>
                <p>Los mensajes solo se pueden dirigir a contactos con consentimiento vigente.</p>
            </div>
        </div>

        <div class="table-responsive">
            <table class="lb-table">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Teléfono (E.164)</th>
                        <th>Monto</th>
                        <th>Descuento</th>
                        <th>Consentimiento</th>
                        <th>Consentimiento SMS</th>
                        <th>Origen</th>
                        <th>Origen consentimiento SMS</th>
                        <th>Último mensaje aceptado</th>
                        <th>Actualizado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($contacts as $contact)
                        <tr>
                            <td>{{ $contact->name ?: '—' }}</td>
                            <td>{{ $contact->phone }}</td>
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
                            <td>
                                <div class="whatsapp-row-actions">
                                    <a class="lb-btn lb-btn-outline" href="{{ route('whatsapp.contacts.edit', $contact) }}">Editar / baja</a>
                                    <form method="POST" action="{{ route('whatsapp.contacts.destroy', $contact) }}" onsubmit="return confirm('¿Eliminar este contacto? Los registros de mensajes se conservarán.');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="lb-btn lb-btn-danger" type="submit">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11">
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
