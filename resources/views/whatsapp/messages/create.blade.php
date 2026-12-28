@extends('layouts.guest')

@section('content')
@php
    $statusLabels = [
        'queued' => 'En cola',
        'sending' => 'Enviando',
        'sent' => 'Aceptado por API',
        'failed' => 'Fallido',
        'cancelled' => 'Cancelado',
    ];
@endphp
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">WhatsApp Cloud API</span>
            <h1>Envío de mensajes</h1>
            <p>Selecciona contactos con consentimiento vigente y programa el mismo mensaje para todos.</p>
        </div>
        <a href="{{ route('whatsapp.contacts.index') }}" class="lb-btn lb-btn-outline">
            <i class="bi bi-people"></i> Gestionar contactos
        </a>
    </div>

    @if(session('success'))
        <div class="lb-alert success">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="lb-alert warning">{{ session('warning') }}</div>
    @endif
    @if(!$isConfigured)
        <div class="whatsapp-notice whatsapp-notice-warning">
            <strong>Integración pendiente:</strong> agrega las credenciales de WhatsApp Cloud API al archivo <code>.env</code> y reinicia/recarga la configuración.
        </div>
    @endif

    <section class="dashboard-card whatsapp-compose-card">
        <div class="card-header-row">
            <div>
                <h3>Nuevo envío</h3>
                <p>Máximo 100 destinatarios por lote. Se excluyen los enviados durante los últimos {{ $cooldownDays }} días y los que ya están en cola.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('whatsapp.messages.store') }}" class="whatsapp-form" id="whatsapp-message-form">
            @csrf
            <div class="whatsapp-contact-filter">
                <label for="contact-status-filter" class="form-label">Filtrar contactos</label>
                <select id="contact-status-filter" class="form-select">
                    <option value="eligible">Elegibles para enviar</option>
                    <option value="all">Todos los contactos</option>
                    <option value="never_sent">Nunca enviados</option>
                    <option value="recently_sent">Enviados dentro del periodo de espera</option>
                    <option value="sent_cooldown_complete">Enviados, periodo cumplido</option>
                    <option value="queued">Con mensajes en cola</option>
                    <option value="no_consent">Sin consentimiento o dados de baja</option>
                </select>
                <small class="form-text">Puedes ordenar y buscar en todos los registros. La tabla muestra hasta 100 filas por página y las filas no elegibles no se pueden seleccionar.</small>
            </div>

            <div class="whatsapp-selection-toolbar">
                <button type="button" class="lb-btn lb-btn-outline" id="select-eligible-page">Seleccionar elegibles de esta página</button>
                <button type="button" class="lb-btn lb-btn-outline" id="clear-selected-contacts">Limpiar selección</button>
                <strong id="selected-count">0 / 100 seleccionados</strong>
            </div>

            <div class="table-responsive whatsapp-contact-table-wrap">
                <table id="whatsapp-contact-table" class="lb-table table table-hover align-middle">
                    <thead>
                        <tr>
                            <th><span class="visually-hidden">Seleccionar</span></th>
                            <th>Nombre</th>
                            <th>Teléfono</th>
                            <th>Monto</th>
                            <th>Descuento</th>
                            <th>Último mensaje aceptado</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div id="selected-contacts" class="whatsapp-selected-list" aria-live="polite"></div>
            @error('contact_ids') <div class="whatsapp-error">{{ $message }}</div> @enderror
            @error('contact_ids.*') <div class="whatsapp-error">{{ $message }}</div> @enderror

            <div>
                <label for="saved_message_id" class="form-label">Mensaje informativo guardado (opcional)</label>
                <select id="saved_message_id" name="saved_message_id" class="form-select">
                    <option value="">Escribir un mensaje nuevo</option>
                    @foreach($savedMessages as $savedMessage)
                        <option value="{{ $savedMessage->id }}" data-body="{{ $savedMessage->body }}" @selected(old('saved_message_id') == $savedMessage->id)>{{ $savedMessage->name }}</option>
                    @endforeach
                </select>
                @error('saved_message_id') <div class="whatsapp-error">{{ $message }}</div> @enderror
            </div>

            <div>
                <label for="body" class="form-label">Mensaje genérico</label>
                <textarea id="body" name="body" class="form-control" rows="5" maxlength="4096" required>{{ old('body') }}</textarea>
                <div class="whatsapp-field-meta">
                    <small>Hasta 4,096 caracteres. No incluyas información financiera o sensible.</small>
                    <span id="message-length">0 / 4096</span>
                </div>
                @error('body') <div class="whatsapp-error">{{ $message }}</div> @enderror
            </div>

            <label class="whatsapp-check whatsapp-confirmation">
                <input type="checkbox" name="consent_confirmation" value="1" @checked(old('consent_confirmation')) required>
                <span>Confirmo que todas las personas seleccionadas aceptaron recibir este mensaje y que el texto no contiene información sensible.</span>
            </label>
            @error('consent_confirmation') <div class="whatsapp-error">{{ $message }}</div> @enderror

            <div class="whatsapp-notice">
                Este canal es para avisos informativos permitidos, no para saldos vencidos, descuentos de liquidación ni cobranza. El texto libre solo se puede enviar dentro de las 24 horas desde el último mensaje del usuario; fuera de esa ventana se requiere una plantilla aprobada.
            </div>

            <button type="submit" class="lb-btn lb-btn-primary" @disabled(!$isConfigured)>
                <i class="bi bi-send"></i> Agregar a la cola
            </button>
        </form>
    </section>

    <section class="dashboard-card table-card whatsapp-history">
        <div class="card-header-row">
            <div>
                <h3>Envíos recientes</h3>
                <p>“Aceptado por API” indica que Meta aceptó la solicitud; no confirma entrega al teléfono.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="lb-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Teléfono</th>
                        <th>Mensaje</th>
                        <th>Estado</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($messages as $message)
                        <tr>
                            <td>{{ $message->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $message->recipient }}</td>
                            <td class="whatsapp-message-preview">{{ $message->body }}</td>
                            <td><span class="whatsapp-status status-{{ $message->status }}">{{ $statusLabels[$message->status] ?? $message->status }}</span></td>
                            <td>{{ $message->error ?: $message->provider_message_id ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="whatsapp-muted">Aún no hay mensajes registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('whatsapp-message-form');
    const selectedList = document.getElementById('selected-contacts');
    const selectedCount = document.getElementById('selected-count');
    const message = document.getElementById('body');
    const messageLength = document.getElementById('message-length');
    const savedMessage = document.getElementById('saved_message_id');
    const selected = new Map();
    const tableElement = $('#whatsapp-contact-table');
    const statusFilter = document.getElementById('contact-status-filter');
    const safeText = $.fn.dataTable.render.text();
    const table = tableElement.DataTable({
        processing: true,
        serverSide: true,
        pageLength: 100,
        lengthMenu: [[25, 50, 100], [25, 50, 100]],
        order: [[5, 'desc']],
        ajax: {
            url: @json(route('whatsapp.contacts.table')),
            data: (data) => {
                data.status = statusFilter.value;
            },
        },
        columns: [
            {
                data: 'id',
                orderable: false,
                searchable: false,
                render: (id, type, row) => {
                    if (type !== 'display') return id;
                    const checked = selected.has(Number(id)) ? ' checked' : '';
                    const disabled = row.is_eligible ? '' : ' disabled';
                    return `<input class="whatsapp-contact-checkbox" type="checkbox" value="${Number(id)}" aria-label="Seleccionar ${Number(id)}"${checked}${disabled}>`;
                },
            },
            { data: 'name', render: (value, type) => safeText.display(value || '—', type) },
            { data: 'phone', render: safeText },
            { data: 'monto', render: (value, type) => safeText.display(value ?? '—', type) },
            { data: 'descuento', render: (value, type) => safeText.display(value ?? '—', type) },
            { data: 'last_message_sent_at', render: (value, type) => safeText.display(value || 'Nunca', type) },
            { data: 'status', render: safeText },
        ],
        language: {
            processing: 'Cargando...',
            search: 'Buscar:',
            lengthMenu: 'Mostrar _MENU_ contactos',
            info: 'Mostrando _START_ a _END_ de _TOTAL_ contactos',
            infoEmpty: 'No hay contactos',
            infoFiltered: '(filtrado de _MAX_ contactos)',
            zeroRecords: 'No se encontraron contactos',
            emptyTable: 'No hay contactos registrados',
            paginate: { first: 'Primero', previous: 'Anterior', next: 'Siguiente', last: 'Último' },
        },
    });

    const renderSelected = () => {
        form.querySelectorAll('input[name="contact_ids[]"]').forEach((input) => input.remove());
        selectedList.replaceChildren();
        selectedCount.textContent = `${selected.size} / 100 seleccionados`;

        selected.forEach((contact, id) => {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'contact_ids[]';
            hidden.value = id;
            form.append(hidden);

            const item = document.createElement('span');
            item.className = 'whatsapp-selected-chip';
            item.textContent = `${contact.name || 'Sin nombre'} · ${contact.phone}`;
            selectedList.append(item);
        });
    };

    tableElement.on('change', '.whatsapp-contact-checkbox', function () {
        const id = Number(this.value);
        const row = table.row($(this).closest('tr')).data();

        if (this.checked) {
            if (selected.size >= 100) {
                this.checked = false;
                window.alert('Puedes seleccionar hasta 100 destinatarios por envío.');
                return;
            }
            selected.set(id, { name: row.name, phone: row.phone });
        } else {
            selected.delete(id);
        }
        renderSelected();
    });

    table.on('draw', () => {
        tableElement.find('.whatsapp-contact-checkbox').each(function () {
            this.checked = selected.has(Number(this.value));
        });
    });

    statusFilter.addEventListener('change', () => table.ajax.reload());

    document.getElementById('select-eligible-page').addEventListener('click', () => {
        table.rows({ page: 'current' }).every(function () {
            const contact = this.data();
            if (!contact.is_eligible || selected.has(Number(contact.id)) || selected.size >= 100) return;
            selected.set(Number(contact.id), { name: contact.name, phone: contact.phone });
        });
        renderSelected();
        table.draw(false);
    });

    document.getElementById('clear-selected-contacts').addEventListener('click', () => {
        selected.clear();
        renderSelected();
        table.draw(false);
    });

    const updateLength = () => {
        messageLength.textContent = `${message.value.length} / 4096`;
    };
    message.addEventListener('input', updateLength);
    const syncSavedMessage = () => {
        const option = savedMessage.selectedOptions[0];
        if (option?.dataset.body) {
            message.value = option.dataset.body;
            message.readOnly = true;
            updateLength();
        } else {
            message.readOnly = false;
        }
    };
    savedMessage.addEventListener('change', syncSavedMessage);
    syncSavedMessage();
    updateLength();
});
</script>
@endsection
