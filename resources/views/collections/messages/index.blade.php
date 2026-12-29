@extends('layouts.guest')

@section('content')
@php
    $smsMessages = $messages->where('channel', 'sms');
@endphp
<div class="dashboard-page whatsapp-page crm-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Cobranza inteligente · Administración</span>
            <h1>Mensajes SMS</h1>
            <p>Empresa: <strong>{{ $activeCompany?->name ?? 'Plantillas generales' }}</strong>. Crea y administra los textos disponibles para tus envíos.</p>
        </div>
        <div class="dashboard-actions">
            <a class="lb-btn lb-btn-outline" href="{{ route('collections.sms.create', ['company_id' => $activeCompany?->id]) }}"><i class="bi bi-send"></i> Enviar SMS</a>
            <a class="lb-btn lb-btn-outline" href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany?->id]) }}"><i class="bi bi-whatsapp"></i> WhatsApp informativo</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="crm-overview-grid" aria-label="Resumen de mensajes">
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-chat-left-text"></i></span>
            <div><span>Mensajes SMS</span><strong>{{ $smsMessages->count() }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon gold"><i class="bi bi-building"></i></span>
            <div><span>Empresa activa</span><strong>{{ $activeCompany?->name ?? 'General' }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-shield-check"></i></span>
            <div><span>Canal</span><strong>SMS</strong></div>
        </article>
    </section>

    <aside class="crm-help-card">
        <i class="bi bi-info-circle"></i>
        <p>Selecciona una fila para cargar ese mensaje en el formulario. Los SMS agregan automáticamente el resumen financiero; las plantillas de WhatsApp se administran aparte y se aprueban en Meta.</p>
    </aside>

    <section class="dashboard-card crm-editor-card" id="saved-message-form-section">
        <div class="crm-section-heading">
            <div>
                <h2 data-crm-form-title>{{ $editingMessage ? 'Editar mensaje SMS' : 'Nuevo mensaje SMS' }}</h2>
                <p>Guarda un texto reutilizable. Después podrás seleccionarlo al preparar un envío.</p>
            </div>
            <button type="button" class="lb-btn lb-btn-outline" data-crm-reset-target="#saved-message-form"><i class="bi bi-plus-lg"></i> Nuevo mensaje</button>
        </div>
        <form
            id="saved-message-form"
            method="POST"
            action="{{ $editingMessage ? route('collections.messages.update', ['savedMessage' => $editingMessage, 'company_id' => $activeCompany?->id]) : route('collections.messages.store', ['company_id' => $activeCompany?->id]) }}"
            class="whatsapp-form"
            data-crm-form
            data-create-action="{{ route('collections.messages.store', ['company_id' => $activeCompany?->id]) }}"
            data-create-title="Nuevo mensaje SMS"
            data-update-title="Editar mensaje SMS"
            data-create-label="Guardar mensaje"
            data-update-label="Guardar cambios"
        >
            @csrf
            <input type="hidden" name="record_id" value="{{ old('record_id', $editingMessage?->id) }}">
            <input type="hidden" name="_method" value="PUT" data-crm-method @disabled(!$editingMessage)>
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <input type="hidden" name="channel" value="sms">
            <div class="whatsapp-form-grid">
                <div>
                    <label class="form-label" for="saved-message-name">Nombre interno</label>
                    <input class="form-control" id="saved-message-name" name="name" maxlength="120" required value="{{ old('name', $editingMessage?->name) }}">
                </div>
                <div>
                    <label class="form-label">Canal</label>
                    <input class="form-control" value="SMS · Cobranza inteligente" disabled>
                </div>
            </div>
            <div>
                <label class="form-label" for="saved-message-body">Texto del mensaje</label>
                <textarea class="form-control" id="saved-message-body" name="body" rows="5" maxlength="4096" required>{{ old('body', $editingMessage?->body) }}</textarea>
                <small class="form-text">El resumen de saldo, descuento y liquidación se añade al final durante el envío.</small>
            </div>
            <div class="crm-form-actions">
                <button class="lb-btn lb-btn-primary" type="submit" data-crm-submit>{{ $editingMessage ? 'Guardar cambios' : 'Guardar mensaje' }}</button>
                <button class="lb-btn lb-btn-outline" type="button" data-crm-reset>Limpiar formulario</button>
            </div>
        </form>
    </section>

    <section class="dashboard-card crm-table-card">
        <div class="crm-section-heading">
            <div>
                <h2>Biblioteca de mensajes</h2>
                <p>Busca, ordena y selecciona un mensaje para editarlo. El botón de eliminar conserva una confirmación.</p>
            </div>
        </div>
        <div class="crm-table-wrap">
            <table class="table table-hover crm-table" data-crm-table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Canal</th>
                        <th>Texto del mensaje</th>
                        <th>Resumen financiero</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($messages as $message)
                        @php
                            $record = $message->channel === 'sms' ? [
                                'values' => [
                                    'id' => $message->id,
                                    'record_id' => $message->id,
                                    'name' => $message->name,
                                    'body' => $message->body,
                                ],
                                'updateUrl' => route('collections.messages.update', [
                                    'savedMessage' => $message,
                                    'company_id' => $activeCompany?->id,
                                ]),
                            ] : null;
                        @endphp
                        <tr
                            @if($record)
                                data-crm-record='@json($record)'
                            @endif
                        >
                            <td class="crm-cell-primary">{{ $message->name }}</td>
                            <td><span class="whatsapp-status {{ $message->channel === 'sms' ? 'is-active' : '' }}">{{ $message->channel === 'sms' ? 'SMS' : 'WhatsApp / Meta' }}</span></td>
                            <td><span class="crm-cell-secondary">{{ $message->body }}</span></td>
                            <td>{{ $message->append_financial_summary ? 'Automático' : 'No' }}</td>
                            <td>
                                <div class="crm-table-actions">
                                    @if($record)
                                        <button class="lb-btn lb-btn-outline" type="button" data-crm-select><i class="bi bi-pencil-square"></i> Editar</button>
                                    @else
                                        <a class="lb-btn lb-btn-outline" href="{{ route('whatsapp.templates.index', ['company_id' => $activeCompany?->id]) }}">Ver plantilla Meta</a>
                                    @endif
                                    <form
                                        method="POST"
                                        action="{{ route('collections.messages.destroy', ['savedMessage' => $message, 'company_id' => $activeCompany?->id]) }}"
                                        data-crm-no-select
                                        onsubmit="return confirm('¿Eliminar este mensaje guardado?')"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button class="lb-btn lb-btn-danger" type="submit"><i class="bi bi-trash"></i> Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="dashboard-card crm-editor-card">
        <div class="crm-section-heading">
            <div>
                <h2>Etiquetas del resumen SMS</h2>
                <p>Personaliza cómo se identifican los importes que se agregan a cada SMS.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('collections.messages.settings') }}" class="whatsapp-form">
            @csrf
            @method('PUT')
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <div class="whatsapp-form-grid">
                <div><label for="balance_label" class="form-label">Saldo pendiente</label><input class="form-control" id="balance_label" name="balance_label" value="{{ old('balance_label', $settings->balance_label) }}" maxlength="100" required></div>
                <div><label for="discount_label" class="form-label">Descuento</label><input class="form-control" id="discount_label" name="discount_label" value="{{ old('discount_label', $settings->discount_label) }}" maxlength="100" required></div>
                <div><label for="settlement_label" class="form-label">Saldo a liquidar</label><input class="form-control" id="settlement_label" name="settlement_label" value="{{ old('settlement_label', $settings->settlement_label) }}" maxlength="100" required></div>
            </div>
            <div class="crm-form-actions">
                <button class="lb-btn lb-btn-primary" type="submit">Guardar etiquetas</button>
            </div>
        </form>
    </section>
</div>
@endsection
