@extends('layouts.guest')

@section('content')
@php
    $approvedCount = $templates->where('status', 'APPROVED')->where('category', 'UTILITY')->count();
@endphp
<div class="dashboard-page whatsapp-page crm-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">WhatsApp Cloud API · Administración</span>
            <h1>Plantillas Meta</h1>
            <p>Empresa: <strong>{{ $activeCompany?->name ?? 'Plantillas generales' }}</strong>. Registra plantillas Utility y verifica cada dato con WhatsApp Manager.</p>
        </div>
        <div class="dashboard-actions">
            <a href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany?->id]) }}" class="lb-btn lb-btn-outline"><i class="bi bi-send"></i> Ir a envíos</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="crm-overview-grid" aria-label="Resumen de plantillas">
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-card-text"></i></span>
            <div><span>Plantillas registradas</span><strong>{{ $templates->count() }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon gold"><i class="bi bi-patch-check"></i></span>
            <div><span>Aprobadas para envío</span><strong>{{ $approvedCount }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-building"></i></span>
            <div><span>Ámbito</span><strong>{{ $activeCompany?->name ?? 'General' }}</strong></div>
        </article>
    </section>

    <aside class="crm-help-card">
        <i class="bi bi-info-circle"></i>
        <p>Este catálogo local no crea ni aprueba plantillas en Meta. Registra el nombre y código de idioma exactos y asigna cada variable a un campo permitido. El pago único se calcula con el saldo y descuento del contacto; los datos se vuelven a leer al enviar.</p>
    </aside>

    <section class="dashboard-card crm-editor-card" id="whatsapp-template-form-section">
        <div class="crm-section-heading">
            <div>
                <h2 data-crm-form-title>{{ $editingTemplate ? 'Editar plantilla Meta' : 'Registrar plantilla' }}</h2>
                <p>Completa los datos aprobados en WhatsApp Manager y asigna el origen de cada variable al campo correspondiente del contacto.</p>
            </div>
            <button type="button" class="lb-btn lb-btn-outline" data-crm-reset-target="#whatsapp-template-form"><i class="bi bi-plus-lg"></i> Nueva plantilla</button>
        </div>

        <form
            id="whatsapp-template-form"
            method="POST"
            action="{{ $editingTemplate ? route('whatsapp.templates.update', ['whatsAppTemplate' => $editingTemplate, 'company_id' => $activeCompany?->id]) : route('whatsapp.templates.store', ['company_id' => $activeCompany?->id]) }}"
            class="whatsapp-form"
            data-template-form
            data-crm-form
            data-create-action="{{ route('whatsapp.templates.store', ['company_id' => $activeCompany?->id]) }}"
            data-create-title="Registrar plantilla"
            data-update-title="Editar plantilla Meta"
            data-create-label="Guardar plantilla"
            data-update-label="Actualizar plantilla"
        >
            @csrf
            <input type="hidden" name="record_id" value="{{ old('record_id', $editingTemplate?->id) }}">
            <input type="hidden" name="_method" value="PUT" data-crm-method @disabled(!$editingTemplate)>
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <div class="whatsapp-form-grid">
                <div>
                    <label class="form-label" for="template-name">Nombre exacto en Meta</label>
                    <input class="form-control" id="template-name" name="name" maxlength="512" required pattern="[a-z0-9_]+" value="{{ old('name', $editingTemplate?->name) }}">
                </div>
                <div>
                    <label class="form-label" for="template-language">Código de idioma</label>
                    <input class="form-control" id="template-language" name="language" maxlength="16" required placeholder="es_MX" value="{{ old('language', $editingTemplate?->language ?? 'es_MX') }}">
                    <small class="form-text">Debe coincidir exactamente con el idioma de la traducción en Meta, por ejemplo <code>en_US</code>.</small>
                </div>
                <div>
                    <label class="form-label" for="template-status">Estado registrado en Meta</label>
                    <select class="form-select" id="template-status" name="status" required>
                        @foreach(['PENDING', 'APPROVED', 'PAUSED', 'REJECTED'] as $status)
                            <option value="{{ $status }}" @selected(old('status', $editingTemplate?->status ?? 'PENDING') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Categoría</label>
                    <input class="form-control" value="UTILITY (fija)" disabled>
                </div>
            </div>
            <div>
                <label class="form-label" for="template-body">Texto aprobado del cuerpo</label>
                <textarea class="form-control" id="template-body" name="body_preview" rows="4" maxlength="1024" required>{{ old('body_preview', $editingTemplate?->body_preview) }}</textarea>
            </div>
            <div class="whatsapp-form-grid">
                <div>
                    <label class="form-label" for="template-format">Formato de variables</label>
                    <select class="form-select" id="template-format" name="parameter_format" data-parameter-format required>
                        <option value="none" @selected(old('parameter_format', $editingTemplate?->parameter_format ?? 'none') === 'none')>Sin variables</option>
                        <option value="named" @selected(old('parameter_format', $editingTemplate?->parameter_format) === 'named')>Nombradas, por ejemplo &#123;&#123;nombre&#125;&#125;</option>
                        <option value="positional" @selected(old('parameter_format', $editingTemplate?->parameter_format) === 'positional')>Posicionales, por ejemplo &#123;&#123;1&#125;&#125;</option>
                    </select>
                </div>
            </div>
            <div class="whatsapp-template-parameters" data-parameters-section>
                <div class="whatsapp-selection-toolbar">
                    <strong>Valores para el cuerpo</strong>
                    <button type="button" class="lb-btn lb-btn-outline" data-add-parameter>Agregar variable</button>
                </div>
                <div class="whatsapp-template-parameter-list" data-parameter-list>
                    @foreach(old('parameters', $editingTemplate?->parameters ?? []) as $index => $parameter)
                        @include('whatsapp.templates.parameter-row', ['index' => $index, 'parameter' => $parameter, 'format' => old('parameter_format', $editingTemplate?->parameter_format ?? 'none')])
                    @endforeach
                </div>
            </div>
            <div class="whatsapp-template-button-fields">
                <label class="whatsapp-check">
                    <input type="checkbox" name="has_url_button" value="1" data-url-enabled @checked(old('has_url_button', filled($editingTemplate?->url_button_url)))>
                    <span>La plantilla aprobada incluye un botón URL fijo</span>
                </label>
                <div class="whatsapp-form-grid" data-url-fields>
                    <div>
                        <label class="form-label" for="template-button-label">Texto del botón</label>
                        <input class="form-control" id="template-button-label" name="button_label" maxlength="40" value="{{ old('button_label', $editingTemplate?->url_button_label) }}">
                    </div>
                    <div>
                        <label class="form-label" for="template-button-url">URL HTTPS del botón</label>
                        <input class="form-control" id="template-button-url" name="button_url" type="url" maxlength="2048" value="{{ old('button_url', $editingTemplate?->url_button_url) }}" placeholder="https://ejemplo.com/ayuda">
                    </div>
                </div>
                <small class="form-text">El botón fijo se define en Meta; no se manda como parámetro variable durante el envío.</small>
            </div>
            <div class="crm-form-actions">
                <button class="lb-btn lb-btn-primary" type="submit" data-crm-submit>{{ $editingTemplate ? 'Actualizar plantilla' : 'Guardar plantilla' }}</button>
                <button class="lb-btn lb-btn-outline" type="button" data-crm-reset>Limpiar formulario</button>
            </div>
        </form>
    </section>

    <section class="dashboard-card crm-table-card">
        <div class="crm-section-heading">
            <div>
                <h2>Catálogo de plantillas</h2>
                <p>Selecciona una fila para cargar sus datos y editar una sola plantilla en el formulario.</p>
            </div>
        </div>
        <div class="crm-table-wrap">
            <table class="table table-hover crm-table" data-crm-table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Idioma</th>
                        <th>Categoría</th>
                        <th>Estado</th>
                        <th>Texto aprobado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($templates as $template)
                        @php
                            $record = [
                                'values' => [
                                    'id' => $template->id,
                                    'record_id' => $template->id,
                                    'name' => $template->name,
                                    'language' => $template->language,
                                    'status' => $template->status,
                                    'body_preview' => $template->body_preview,
                                    'parameter_format' => $template->parameter_format,
                                    'parameters' => $template->parameters ?? [],
                                    'has_url_button' => filled($template->url_button_url),
                                    'button_label' => $template->url_button_label,
                                    'button_url' => $template->url_button_url,
                                ],
                                'updateUrl' => route('whatsapp.templates.update', [
                                    'whatsAppTemplate' => $template,
                                    'company_id' => $activeCompany?->id,
                                ]),
                            ];
                        @endphp
                        <tr data-crm-record='@json($record)'>
                            <td class="crm-cell-primary">{{ $template->name }}</td>
                            <td>{{ $template->language }}</td>
                            <td>{{ $template->category }}</td>
                            <td>
                                <span class="whatsapp-status {{ $template->status === 'APPROVED' ? 'is-active' : 'is-inactive' }}">
                                    {{ $template->status }}
                                </span>
                            </td>
                            <td><span class="crm-cell-secondary">{{ $template->body_preview }}</span></td>
                            <td>
                                <div class="crm-table-actions">
                                    <button class="lb-btn lb-btn-outline" type="button" data-crm-select><i class="bi bi-pencil-square"></i> Editar</button>
                                    <form
                                        method="POST"
                                        action="{{ route('whatsapp.templates.destroy', ['whatsAppTemplate' => $template, 'company_id' => $activeCompany?->id]) }}"
                                        data-crm-no-select
                                        onsubmit="return confirm('¿Eliminar esta plantilla del registro local? No se elimina en Meta ni del historial de envíos.');"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button class="lb-btn lb-btn-danger" type="submit"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>

<template id="whatsapp-template-parameter-row">
    @include('whatsapp.templates.parameter-row', ['index' => '__INDEX__', 'parameter' => [], 'format' => 'named'])
</template>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('whatsapp-template-form');
    const format = form.querySelector('[data-parameter-format]');
    const section = form.querySelector('[data-parameters-section]');
    const list = form.querySelector('[data-parameter-list]');
    const addButton = form.querySelector('[data-add-parameter]');
    const urlCheckbox = form.querySelector('[data-url-enabled]');
    const urlFields = form.querySelector('[data-url-fields]');
    const rowTemplate = document.getElementById('whatsapp-template-parameter-row');
    const initialParameters = @json(old('parameters', $editingTemplate?->parameters ?? []));
    const nextIndex = () => {
        const indexes = [...list.querySelectorAll('[data-indexed-name]')]
            .map((input) => Number(input.name.match(/^parameters\[(\d+)\]/)?.[1] ?? -1));
        return Math.max(-1, ...indexes) + 1;
    };

    const syncRows = () => {
        const showNames = format.value === 'named';
        list.querySelectorAll('[data-param-name-wrap]').forEach((element) => {
            element.hidden = !showNames;
            element.querySelector('input').disabled = !showNames;
        });
        section.hidden = format.value === 'none' && list.children.length === 0;
        addButton.disabled = format.value === 'none';
        list.querySelectorAll('[data-parameter-row]').forEach((row, index, rows) => {
            const variableName = row.querySelector('[data-param-name]').value.trim();
            row.querySelector('[data-param-reference]').textContent =
                showNames
                    ? '{' + '{' + (variableName || 'variable') + '}' + '}'
                    : '{' + '{' + (index + 1) + '}' + '}';
            row.querySelector('[data-remove-parameter]').disabled =
                format.value === 'positional' && index !== rows.length - 1;
        });
        list.querySelectorAll('[data-param-source]').forEach((select) => {
            const value = select.closest('[data-parameter-row]').querySelector('[data-param-value-wrap]');
            value.hidden = select.value !== 'fixed';
            value.querySelector('input').required = select.value === 'fixed';
        });
    };

    const renderParameters = (parameters) => {
        list.replaceChildren();
        parameters.forEach((parameter, index) => {
            const row = rowTemplate.content.cloneNode(true);
            row.querySelectorAll('[data-indexed-name]').forEach((input) => {
                input.name = input.dataset.indexedName.replace('__INDEX__', String(index));
            });
            row.querySelector('[data-param-name]').value = parameter.name ?? '';
            row.querySelector('[data-param-source]').value = parameter.source ?? 'contact_name';
            row.querySelector('[data-param-value]').value = parameter.value ?? '';
            list.append(row);
        });
        syncRows();
    };

    format.addEventListener('change', syncRows);
    list.addEventListener('change', (event) => {
        if (event.target.matches('[data-param-source]')) syncRows();
    });
    list.addEventListener('input', (event) => {
        if (event.target.matches('[data-param-name]')) syncRows();
    });
    list.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove-parameter]')) {
            event.target.closest('[data-parameter-row]').remove();
            syncRows();
        }
    });
    addButton.addEventListener('click', () => {
        const row = rowTemplate.content.cloneNode(true);
        const index = nextIndex();
        row.querySelectorAll('[data-indexed-name]').forEach((input) => {
            input.name = input.dataset.indexedName.replace('__INDEX__', String(index));
        });
        list.append(row);
        syncRows();
    });
    urlCheckbox.addEventListener('change', () => {
        urlFields.hidden = !urlCheckbox.checked;
        urlFields.querySelectorAll('input').forEach((input) => {
            input.required = urlCheckbox.checked;
        });
    });
    form.addEventListener('crm:record-selected', (event) => {
        renderParameters(event.detail.values.parameters ?? []);
        urlCheckbox.dispatchEvent(new Event('change'));
    });
    form.addEventListener('crm:reset', () => {
        renderParameters(initialParameters);
        urlCheckbox.dispatchEvent(new Event('change'));
    });
    syncRows();
    urlCheckbox.dispatchEvent(new Event('change'));
});
</script>
@endsection
