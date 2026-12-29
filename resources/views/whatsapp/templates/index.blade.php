@extends('layouts.guest')

@section('content')
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">WhatsApp Cloud API</span>
            <h1>Plantillas Meta</h1>
            <p>Empresa: <strong>{{ $activeCompany?->name ?? 'Plantillas generales' }}</strong>. Registra plantillas Utility creadas y aprobadas en WhatsApp Manager.</p>
        </div>
        <a href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany?->id]) }}" class="lb-btn lb-btn-outline">Ir a envío WhatsApp</a>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <div class="whatsapp-notice whatsapp-notice-warning">
        Este registro no crea ni aprueba plantillas en Meta. Verifica allí el nombre, idioma, contenido y estado antes de activarla. Solo se pueden enviar plantillas Utility marcadas como aprobadas. WhatsApp en este portal es para avisos informativos/transaccionales permitidos; no registres aquí plantillas de cobranza, saldo vencido o liquidación.
    </div>

    <section class="dashboard-card whatsapp-form-card">
        <h3>Registrar plantilla</h3>
        <form method="POST" action="{{ route('whatsapp.templates.store', ['company_id' => $activeCompany?->id]) }}" class="whatsapp-form" data-template-form>
            @csrf
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <div class="whatsapp-form-grid">
                <div>
                    <label class="form-label" for="new-template-name">Nombre exacto en Meta</label>
                    <input class="form-control" id="new-template-name" name="name" maxlength="512" required pattern="[a-z0-9_]+" value="{{ old('name') }}">
                </div>
                <div>
                    <label class="form-label" for="new-template-language">Idioma</label>
                    <input class="form-control" id="new-template-language" name="language" maxlength="16" required placeholder="es_MX" value="{{ old('language', 'es_MX') }}">
                </div>
                <div>
                    <label class="form-label" for="new-template-status">Estado registrado en Meta</label>
                    <select class="form-select" id="new-template-status" name="status" required>
                        @foreach(['PENDING', 'APPROVED', 'PAUSED', 'REJECTED'] as $status)
                            <option value="{{ $status }}" @selected(old('status', 'PENDING') === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Categoría</label>
                    <input class="form-control" value="UTILITY (fija)" disabled>
                </div>
            </div>
            <div>
                <label class="form-label" for="new-template-body">Texto aprobado del cuerpo</label>
                <textarea class="form-control" id="new-template-body" name="body_preview" rows="4" maxlength="1024" required>{{ old('body_preview') }}</textarea>
            </div>
            <div class="whatsapp-form-grid">
                <div>
                    <label class="form-label" for="new-template-format">Formato de variables</label>
                    <select class="form-select" id="new-template-format" name="parameter_format" data-parameter-format required>
                        <option value="none" @selected(old('parameter_format', 'none') === 'none')>Sin variables</option>
                        <option value="named" @selected(old('parameter_format') === 'named')>Nombradas, por ejemplo &#123;&#123;nombre&#125;&#125;</option>
                        <option value="positional" @selected(old('parameter_format') === 'positional')>Posicionales, por ejemplo &#123;&#123;1&#125;&#125;</option>
                    </select>
                </div>
            </div>
            <div class="whatsapp-template-parameters" data-parameters-section>
                <div class="whatsapp-selection-toolbar">
                    <strong>Valores para el cuerpo</strong>
                    <button type="button" class="lb-btn lb-btn-outline" data-add-parameter>Agregar variable</button>
                </div>
                <div class="whatsapp-template-parameter-list" data-parameter-list>
                    @foreach(old('parameters', []) as $index => $parameter)
                        @include('whatsapp.templates.parameter-row', ['index' => $index, 'parameter' => $parameter, 'format' => old('parameter_format', 'none')])
                    @endforeach
                </div>
            </div>
            <div class="whatsapp-template-button-fields">
                <label class="whatsapp-check">
                    <input type="checkbox" name="has_url_button" value="1" data-url-enabled @checked(old('has_url_button'))>
                    <span>La plantilla aprobada incluye un botón URL fijo</span>
                </label>
                <div class="whatsapp-form-grid" data-url-fields>
                    <div>
                        <label class="form-label">Texto del botón</label>
                        <input class="form-control" name="button_label" maxlength="40" value="{{ old('button_label') }}">
                    </div>
                    <div>
                        <label class="form-label">URL HTTPS del botón</label>
                        <input class="form-control" name="button_url" type="url" maxlength="2048" value="{{ old('button_url') }}" placeholder="https://ejemplo.com/ayuda">
                    </div>
                </div>
                <small class="form-text">La etiqueta y URL son una referencia para validar el registro. Meta ya incluye el botón fijo aprobado; no se manda como parámetro variable.</small>
            </div>
            <button class="lb-btn lb-btn-primary" type="submit">Guardar plantilla</button>
        </form>
    </section>

    <section class="dashboard-card table-card">
        <h3>Plantillas registradas</h3>
        @forelse($templates as $template)
            <article class="dashboard-card whatsapp-template-card">
                <div class="card-header-row">
                    <div>
                        <strong>{{ $template->name }} · {{ $template->language }}</strong>
                        <p>Categoría {{ $template->category }} · Estado {{ $template->status }}</p>
                    </div>
                    @if($template->status === 'APPROVED' && $template->category === 'UTILITY')
                        <span class="whatsapp-status status-sent">Disponible para envío</span>
                    @else
                        <span class="whatsapp-status status-queued">No disponible para envío</span>
                    @endif
                </div>
                <form method="POST" action="{{ route('whatsapp.templates.update', ['whatsAppTemplate' => $template, 'company_id' => $activeCompany?->id]) }}" class="whatsapp-form" data-template-form>
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
                    <div class="whatsapp-form-grid">
                        <div>
                            <label class="form-label">Nombre exacto en Meta</label>
                            <input class="form-control" name="name" maxlength="512" required pattern="[a-z0-9_]+" value="{{ $template->name }}">
                        </div>
                        <div>
                            <label class="form-label">Idioma</label>
                            <input class="form-control" name="language" maxlength="16" required value="{{ $template->language }}">
                        </div>
                        <div>
                            <label class="form-label">Estado registrado en Meta</label>
                            <select class="form-select" name="status" required>
                                @foreach(['PENDING', 'APPROVED', 'PAUSED', 'REJECTED'] as $status)
                                    <option value="{{ $status }}" @selected($template->status === $status)>{{ $status }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Categoría</label>
                            <input class="form-control" value="UTILITY (fija)" disabled>
                        </div>
                    </div>
                    <div>
                        <label class="form-label">Texto aprobado del cuerpo</label>
                        <textarea class="form-control" name="body_preview" rows="4" maxlength="1024" required>{{ $template->body_preview }}</textarea>
                    </div>
                    <div class="whatsapp-form-grid">
                        <div>
                            <label class="form-label">Formato de variables</label>
                            <select class="form-select" name="parameter_format" data-parameter-format required>
                                <option value="none" @selected($template->parameter_format === 'none')>Sin variables</option>
                                <option value="named" @selected($template->parameter_format === 'named')>Nombradas</option>
                                <option value="positional" @selected($template->parameter_format === 'positional')>Posicionales</option>
                            </select>
                        </div>
                    </div>
                    <div class="whatsapp-template-parameters" data-parameters-section>
                        <div class="whatsapp-selection-toolbar">
                            <strong>Valores para el cuerpo</strong>
                            <button type="button" class="lb-btn lb-btn-outline" data-add-parameter>Agregar variable</button>
                        </div>
                        <div class="whatsapp-template-parameter-list" data-parameter-list>
                            @foreach($template->parameters ?? [] as $index => $parameter)
                                @include('whatsapp.templates.parameter-row', ['index' => $index, 'parameter' => $parameter, 'format' => $template->parameter_format])
                            @endforeach
                        </div>
                    </div>
                    <div class="whatsapp-template-button-fields">
                        <label class="whatsapp-check">
                            <input type="checkbox" name="has_url_button" value="1" data-url-enabled @checked($template->url_button_url)>
                            <span>La plantilla aprobada incluye un botón URL fijo</span>
                        </label>
                        <div class="whatsapp-form-grid" data-url-fields>
                            <div>
                                <label class="form-label">Texto del botón</label>
                                <input class="form-control" name="button_label" maxlength="40" value="{{ $template->url_button_label }}">
                            </div>
                            <div>
                                <label class="form-label">URL HTTPS del botón</label>
                                <input class="form-control" name="button_url" type="url" maxlength="2048" value="{{ $template->url_button_url }}">
                            </div>
                        </div>
                        <small class="form-text">El botón fijo se define en Meta; el envío no envía un parámetro de URL.</small>
                    </div>
                    <div class="whatsapp-form-actions">
                        <button class="lb-btn lb-btn-primary" type="submit">Actualizar plantilla</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('whatsapp.templates.destroy', ['whatsAppTemplate' => $template, 'company_id' => $activeCompany?->id]) }}" onsubmit="return confirm('¿Eliminar esta plantilla del registro local? No se elimina en Meta ni del historial de envíos.');">
                    @csrf
                    @method('DELETE')
                    <button class="lb-btn lb-btn-danger" type="submit">Eliminar registro</button>
                </form>
            </article>
        @empty
            <p>Aún no hay plantillas registradas.</p>
        @endforelse
    </section>
</div>

<template id="whatsapp-template-parameter-row">
    @include('whatsapp.templates.parameter-row', ['index' => '__INDEX__', 'parameter' => [], 'format' => 'named'])
</template>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-template-form]').forEach((form) => {
        const format = form.querySelector('[data-parameter-format]');
        const section = form.querySelector('[data-parameters-section]');
        const list = form.querySelector('[data-parameter-list]');
        const addButton = form.querySelector('[data-add-parameter]');
        const urlCheckbox = form.querySelector('[data-url-enabled]');
        const urlFields = form.querySelector('[data-url-fields]');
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
                row.querySelector('[data-remove-parameter]').disabled =
                    format.value === 'positional' && index !== rows.length - 1;
            });
            list.querySelectorAll('[data-param-source]').forEach((select) => {
                const value = select.closest('[data-parameter-row]').querySelector('[data-param-value-wrap]');
                value.hidden = select.value !== 'fixed';
                value.querySelector('input').required = select.value === 'fixed';
            });
        };

        format.addEventListener('change', syncRows);
        list.addEventListener('change', (event) => {
            if (event.target.matches('[data-param-source]')) syncRows();
        });
        list.addEventListener('click', (event) => {
            if (event.target.closest('[data-remove-parameter]')) {
                event.target.closest('[data-parameter-row]').remove();
                syncRows();
            }
        });
        addButton.addEventListener('click', () => {
            const template = document.getElementById('whatsapp-template-parameter-row');
            const row = template.content.cloneNode(true);
            const index = nextIndex();
            row.querySelectorAll('[data-indexed-name]').forEach((input) => {
                input.name = input.dataset.indexedName.replace('__INDEX__', String(index));
            });
            list.append(row);
            syncRows();
        });
        urlCheckbox.addEventListener('change', () => {
            urlFields.hidden = !urlCheckbox.checked;
            urlFields.querySelectorAll('input').forEach((input) => input.required = urlCheckbox.checked);
        });
        syncRows();
        urlCheckbox.dispatchEvent(new Event('change'));
    });
});
</script>
@endsection
