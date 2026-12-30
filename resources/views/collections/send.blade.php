@extends('layouts.guest')

@section('content')
@php
    $smsStatusLabels = [
        'queued' => 'En cola',
        'sending' => 'Enviando',
        'sent' => 'Aceptado por Twilio',
        'delivered' => 'Entregado',
        'read' => 'Leído',
        'failed' => 'Fallido',
        'cancelled' => 'Cancelado',
    ];
@endphp
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Cobranza inteligente · SMS</span>
            <h1>Enviar SMS de cobranza</h1>
            <p>Empresa seleccionada: <strong>{{ $activeCompany?->name ?? 'Sin empresa seleccionada' }}</strong>. Elige una plantilla y hasta 100 contactos con consentimiento SMS.</p>
        </div>
        <div class="dashboard-actions">
            @if($canManage)
                <a href="{{ route('collections.messages.index', ['company_id' => $activeCompany?->id]) }}" class="lb-btn lb-btn-outline">Administrar mensajes</a>
            @endif
            <a href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany?->id]) }}" class="lb-btn lb-btn-outline">Enviar WhatsApp informativo</a>
        </div>
    </div>
    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if(session('warning')) <div class="lb-alert warning">{{ session('warning') }}</div> @endif
    @if($errors->any()) <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div> @endif
    @unless($isConfigured)
        <div class="whatsapp-notice whatsapp-notice-warning"><strong>Twilio no está configurado.</strong> Agrega las credenciales y el remitente al archivo .env.</div>
    @endunless
    @unless($activeCompany)
        <div class="whatsapp-notice whatsapp-notice-warning">Selecciona una empresa en la barra superior para consultar y enviar a su cartera.</div>
    @endunless

    <section class="dashboard-card whatsapp-compose-card">
        <p>Solo se seleccionan contactos con consentimiento SMS vigente, sin otro SMS en cola y fuera del periodo de espera de {{ $cooldownDays }} días. En México los mensajes con acentos pueden ocupar más segmentos y generar mayor costo.</p>
        <div class="whatsapp-reset-toolbar">
            <p>¿Necesitas repetir una prueba? Restablece el periodo de espera de los contactos SMS con consentimiento vigente y sin mensajes pendientes. El historial se conserva.</p>
            <form method="POST" action="{{ route('collections.sms.reset-cooldown') }}" onsubmit="return confirm('¿Restablecer el periodo de espera de los contactos SMS? El historial no se eliminará.');">
                @csrf
                <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
                <button type="submit" class="lb-btn lb-btn-outline" @disabled(!$activeCompany)>Restablecer periodo SMS</button>
            </form>
        </div>
        <form method="POST" action="{{ route('collections.sms.store') }}" id="sms-message-form" class="whatsapp-form">
            @csrf
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <div>
                <label class="form-label" for="saved_message_id">Plantilla SMS</label>
                <select class="form-select" name="saved_message_id" id="saved_message_id" required>
                    <option value="">Selecciona un mensaje</option>
                    @foreach($messages as $message)
                        <option value="{{ $message->id }}" @selected(old('saved_message_id') == $message->id)>{{ $message->name }}{{ $message->append_financial_summary ? ' · incluye resumen financiero' : '' }}</option>
                    @endforeach
                </select>
                @if($messages->isEmpty())<small class="form-text">Primero crea una plantilla SMS en Administración de mensajes.</small>@endif
            </div>
            <div class="whatsapp-selection-toolbar">
                <button type="button" class="lb-btn lb-btn-outline" id="select-sms-page">Seleccionar todos de esta página</button>
                <button type="button" class="lb-btn lb-btn-outline" id="clear-sms-selection">Limpiar selección</button>
                <strong id="sms-selected-count">0 / 100 seleccionados</strong>
            </div>
            <div class="table-responsive">
                <table id="sms-contact-table" class="lb-table table table-hover align-middle">
                    <thead><tr><th>Seleccionar</th><th>Nombre</th><th>Teléfono</th><th>Saldo</th><th>Pago único</th><th>Descuento</th><th>Último SMS</th><th>Estado</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div id="sms-selected-list" class="whatsapp-selected-list"></div>
            <label class="whatsapp-check whatsapp-confirmation">
                <input type="checkbox" name="consent_confirmation" value="1" required @checked(old('consent_confirmation'))>
                <span>Confirmo que las personas seleccionadas otorgaron consentimiento explícito para SMS y que el contenido cumple las leyes aplicables.</span>
            </label>
            <button class="lb-btn lb-btn-primary" type="submit" @disabled(!$isConfigured || !$activeCompany || $messages->isEmpty())>Agregar SMS a la cola</button>
        </form>
    </section>
    <section class="dashboard-card table-card">
        <h3>Historial SMS reciente</h3>
        <p>“Aceptado por proveedor” no garantiza entrega; el estado se actualiza mediante callback cuando Twilio puede notificarlo.</p>
        <div class="table-responsive"><table class="lb-table">
            <thead><tr><th>Fecha</th><th>Teléfono</th><th>Mensaje</th><th>Estado</th><th>Detalle</th></tr></thead>
            <tbody>
            @forelse($history as $message)
                <tr><td>{{ $message->created_at->format('d/m/Y H:i') }}</td><td>{{ $message->recipient }}</td><td>{{ $message->body }}</td><td>{{ $smsStatusLabels[$message->status] ?? $message->status }}</td><td>{{ $message->error ?: $message->provider_message_id ?: '—' }}</td></tr>
            @empty
                <tr><td colspan="5">Aún no hay SMS registrados.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('sms-message-form');
    const selectedList = document.getElementById('sms-selected-list');
    const selectedCount = document.getElementById('sms-selected-count');
    const selected = new Map();
    const tableElement = $('#sms-contact-table');
    const safeText = $.fn.dataTable.render.text();
    const companyId = @json($activeCompany?->id);
    const table = tableElement.DataTable({
        processing: true,
        serverSide: true,
        pageLength: 100,
        ajax: {
            url: @json(route('collections.sms.contacts')),
            data: (data) => { data.company_id = companyId; },
        },
        columns: [
            {data: 'id', orderable: false, searchable: false, render: (id, type) => type === 'display' ? `<input type="checkbox" class="sms-contact-checkbox" value="${Number(id)}" ${selected.has(Number(id)) ? 'checked' : ''}>` : id},
            {data: 'name', render: (value, type) => safeText.display(value || '—', type)},
            {data: 'phone', render: safeText},
            {data: 'monto', render: (value, type) => safeText.display(value || '—', type)},
            {data: 'pago_unico', render: (value, type) => safeText.display(value || '—', type)},
            {data: 'descuento', render: (value, type) => safeText.display(value || '—', type)},
            {data: 'last_message_sent_at', render: (value, type) => safeText.display(value || 'Nunca', type)},
            {data: 'status', render: safeText},
        ],
        language: {processing:'Cargando...', search:'Buscar:', lengthMenu:'Mostrar _MENU_ contactos', info:'Mostrando _START_ a _END_ de _TOTAL_ contactos', infoEmpty:'No hay contactos', zeroRecords:'No se encontraron contactos', paginate:{first:'Primero',previous:'Anterior',next:'Siguiente',last:'Último'}},
    });
    const render = () => {
        form.querySelectorAll('input[name="contact_ids[]"]').forEach(input => input.remove());
        selectedList.replaceChildren();
        selectedCount.textContent = `${selected.size} / 100 seleccionados`;
        selected.forEach((contact, id) => {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = 'contact_ids[]'; input.value = id; form.append(input);
            const chip = document.createElement('span');
            chip.className = 'whatsapp-selected-chip'; chip.textContent = `${contact.name || 'Sin nombre'} · ${contact.phone}`; selectedList.append(chip);
        });
    };
    tableElement.on('change', '.sms-contact-checkbox', function() {
        const id = Number(this.value);
        const row = table.row($(this).closest('tr')).data();
        if (this.checked) {
            if (selected.size >= 100) { this.checked = false; window.alert('Puedes seleccionar hasta 100 destinatarios.'); return; }
            selected.set(id, {name: row.name, phone: row.phone});
        } else selected.delete(id);
        render();
    });
    table.on('draw', () => tableElement.find('.sms-contact-checkbox').each(function() { this.checked = selected.has(Number(this.value)); }));
    document.getElementById('select-sms-page').addEventListener('click', () => {
        table.rows({page:'current'}).every(function() {
            const row = this.data();
            if (selected.size < 100 && !selected.has(Number(row.id))) selected.set(Number(row.id), {name: row.name, phone: row.phone});
        });
        render(); table.draw(false);
    });
    document.getElementById('clear-sms-selection').addEventListener('click', () => { selected.clear(); render(); table.draw(false); });
});
</script>
@endsection
