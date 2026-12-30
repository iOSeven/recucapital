@extends('layouts.guest')

@section('content')
@php
    $statusLabels = [
        'queued' => 'En cola',
        'sending' => 'Enviando',
        'sent' => 'Aceptado por API',
        'delivered' => 'Entregado',
        'read' => 'Leído',
        'failed' => 'Fallido',
        'cancelled' => 'Cancelado',
    ];
@endphp
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">WhatsApp Cloud API</span>
            <h1>Envío de mensajes</h1>
            <p>Selecciona una plantilla Utility aprobada en Meta y contactos con consentimiento vigente.</p>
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
                <p>Empresa seleccionada: <strong>{{ $activeCompany?->name ?? 'Sin empresa seleccionada' }}</strong>. Máximo 100 destinatarios; se excluyen los enviados durante los últimos {{ $cooldownDays }} días y los que ya están en cola.</p>
            </div>
        </div>
        @unless($activeCompany)
            <div class="whatsapp-notice whatsapp-notice-warning">Selecciona una empresa en la barra superior para consultar y enviar a sus contactos.</div>
        @endunless
        <div class="whatsapp-reset-toolbar">
            <p>¿Necesitas repetir una prueba? Restablece el periodo de espera de los contactos WhatsApp con consentimiento vigente y sin mensajes pendientes. El historial se conserva.</p>
            <form method="POST" action="{{ route('whatsapp.messages.reset-cooldown') }}" onsubmit="return confirm('¿Restablecer el periodo de espera de los contactos WhatsApp? El historial no se eliminará.');">
                @csrf
                <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
                <button type="submit" class="lb-btn lb-btn-outline" @disabled(!$activeCompany)>Restablecer periodo WhatsApp</button>
            </form>
        </div>

        @if($approvedTemplates->isEmpty())
            <div class="whatsapp-notice whatsapp-notice-warning">
                No hay plantillas Utility aprobadas registradas. <a href="{{ route('whatsapp.templates.index') }}">Administra las plantillas Meta</a> para habilitar el envío.
            </div>
        @endif

        <form method="POST" action="{{ route('whatsapp.messages.store') }}" class="whatsapp-form" id="whatsapp-message-form">
            @csrf
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <div>
                <label for="template_id" class="form-label">Plantilla aprobada en Meta</label>
                <select id="template_id" name="template_id" class="form-select" required @disabled($approvedTemplates->isEmpty())>
                    <option value="">Selecciona una plantilla</option>
                    @foreach($approvedTemplates as $template)
                        <option
                            value="{{ $template->id }}"
                            data-preview="{{ $template->body_preview }}"
                            data-button-label="{{ $template->url_button_label }}"
                            data-button-url="{{ $template->url_button_url }}"
                            @selected(old('template_id') == $template->id)
                        >{{ $template->name }} · {{ $template->language }}</option>
                    @endforeach
                </select>
                <div id="whatsapp-template-preview" class="whatsapp-notice" aria-live="polite">Elige una plantilla para revisar su texto y variables.</div>
                <small class="form-text">En Plantillas Meta puedes asignar cada variable al nombre, teléfono, empresa, saldo, descuento o pago_unico del contacto. Los valores se vuelven a leer al ejecutar el envío; si falta un dato, el mensaje no se envía.</small>
                @error('template_id') <div class="whatsapp-error">{{ $message }}</div> @enderror
            </div>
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

            <label class="whatsapp-check whatsapp-confirmation">
                <input type="checkbox" name="consent_confirmation" value="1" @checked(old('consent_confirmation')) required>
                <span>Confirmo que todas las personas seleccionadas aceptaron recibir mensajes y que la plantilla aprobada está destinada a avisos informativos.</span>
            </label>
            @error('consent_confirmation') <div class="whatsapp-error">{{ $message }}</div> @enderror

            <div class="whatsapp-notice">
                Solo se envían plantillas Utility aprobadas en Meta, sin texto libre. Verifica que los datos de empresa, saldo y pago sean correctos y que cada contacto tenga consentimiento vigente.
            </div>

            <button type="submit" class="lb-btn lb-btn-primary" @disabled(!$isConfigured || !$activeCompany || $approvedTemplates->isEmpty())>
                <i class="bi bi-send"></i> Agregar a la cola
            </button>
        </form>
    </section>

    <section class="dashboard-card table-card whatsapp-history">
        <div class="card-header-row">
            <div>
                <h3>Envíos recientes</h3>
                <p>“Aceptado por API” solo confirma que Meta recibió la solicitud. La entrega y lectura se actualizan cuando configuras el webhook de Meta.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="lb-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Teléfono</th>
                        <th>Plantilla / mensaje</th>
                        <th>Estado</th>
                        <th>Entregado</th>
                        <th>Leído</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($messages as $message)
                        <tr>
                            <td>{{ $message->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $message->recipient }}</td>
                            <td class="whatsapp-message-preview">{{ $message->template_name ? $message->template_name.' · '.$message->template_language : ($message->body ?: '—') }}</td>
                            <td><span class="whatsapp-status status-{{ $message->status }} {{ in_array($message->status, ['sent', 'delivered', 'read'], true) ? 'is-active' : '' }}">{{ $statusLabels[$message->status] ?? $message->status }}</span></td>
                            <td>{{ $message->delivered_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td>{{ $message->read_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td>{{ $message->error ?: $message->provider_message_id ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="whatsapp-muted">Aún no hay mensajes registrados.</td></tr>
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
    const templateSelect = document.getElementById('template_id');
    const templatePreview = document.getElementById('whatsapp-template-preview');
    const selected = new Map();
    const tableElement = $('#whatsapp-contact-table');
    const statusFilter = document.getElementById('contact-status-filter');
    const companyId = @json($activeCompany?->id);
    const safeText = $.fn.dataTable.render.text();
    const table = tableElement.DataTable({
        processing: true,
        serverSide: true,
        pageLength: 100,
        lengthMenu: [[25, 50, 100], [25, 50, 100]],
        order: [[3, 'desc']],
        ajax: {
            url: @json(route('whatsapp.contacts.table')),
            data: (data) => {
                data.status = statusFilter.value;
                data.company_id = companyId;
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

    const updateTemplatePreview = () => {
        const option = templateSelect.selectedOptions[0];
        if (!option?.value) {
            templatePreview.textContent = 'Elige una plantilla para revisar su texto y variables.';
            return;
        }

        const buttonDetails = option.dataset.buttonLabel
            ? `\n\nBotón fijo: ${option.dataset.buttonLabel} · ${option.dataset.buttonUrl}`
            : '';
        templatePreview.textContent = `${option.dataset.preview || ''}${buttonDetails}`;
    };
    templateSelect.addEventListener('change', updateTemplatePreview);
    updateTemplatePreview();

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

});
</script>
@endsection
