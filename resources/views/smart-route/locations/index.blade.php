@extends('layouts.guest')

@section('content')
@php
    $locationColumns = [];
    if ($canManage) {
        $locationColumns[] = ['data' => 'id', 'type' => 'select'];
    }
    $locationColumns = array_merge($locationColumns, [
        ['data' => 'name'],
        ['data' => 'phone'],
        ['data' => 'address'],
        ['data' => 'coordinates'],
        ['data' => 'priority'],
        ['data' => 'status'],
        ['data' => 'import'],
        ['data' => 'updated_at'],
    ]);
    if ($canManage) {
        $locationColumns[] = ['data' => 'id', 'type' => 'action'];
    }
    $locationFilters = [
        ['selector' => '#location-filter-priority', 'name' => 'priority'],
        ['selector' => '#location-filter-status', 'name' => 'status'],
        ['selector' => '#location-filter-import', 'name' => 'import_id'],
    ];
@endphp

<div class="dashboard-page smart-route-page crm-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Smart Route AI · Directorio</span>
            <h1>Ubicaciones</h1>
            <p>Empresa: <strong>{{ $activeCompany->name }}</strong>. Administra puntos de visita y conserva el historial de rutas.</p>
        </div>
        <div class="dashboard-actions">
            @if($canManage)
                <a href="{{ route('smart-route.locations.import') }}" class="lb-btn lb-btn-outline">
                    <i class="bi bi-file-earmark-spreadsheet"></i> Importar ubicaciones
                </a>
                <button type="button" class="lb-btn lb-btn-primary" data-crm-reset-target="#location-form">
                    <i class="bi bi-geo-alt"></i> Nueva ubicación
                </button>
            @endif
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="crm-overview-grid" aria-label="Resumen de ubicaciones">
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-geo-alt"></i></span>
            <div><span>Ubicaciones</span><strong>{{ number_format($locationsCount) }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-check-circle"></i></span>
            <div><span>Activas</span><strong>{{ number_format($activeCount) }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon gold"><i class="bi bi-pause-circle"></i></span>
            <div><span>Inactivas</span><strong>{{ number_format($inactiveCount) }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-upload"></i></span>
            <div><span>Importaciones</span><strong>{{ number_format($importsCount) }}</strong></div>
        </article>
    </section>

    @if($canManage)
        <section class="dashboard-card crm-help-card">
            <i class="bi bi-info-circle"></i>
            <p>Selecciona una fila para editarla. Los registros se identifican por teléfono internacional; si no tienen teléfono, se comparan coordenadas redondeadas a cinco decimales. Desactivar conserva la información y el historial.</p>
        </section>

        <section class="dashboard-card crm-editor-card" id="location-form-section">
            <div class="crm-section-heading">
                <div>
                    <h2 data-crm-form-title>{{ $editingLocation ? 'Editar ubicación' : 'Agregar ubicación' }}</h2>
                    <p>Registra las coordenadas del punto y define su prioridad para la planeación de rutas.</p>
                </div>
                <button type="button" class="lb-btn lb-btn-outline" data-crm-reset-target="#location-form">
                    <i class="bi bi-plus-lg"></i> Nueva ubicación
                </button>
            </div>

            <form
                id="location-form"
                method="POST"
                action="{{ $editingLocation ? route('smart-route.locations.update', $editingLocation) : route('smart-route.locations.store') }}"
                class="whatsapp-form"
                data-crm-form
                data-create-action="{{ route('smart-route.locations.store') }}"
                data-create-title="Agregar ubicación"
                data-update-title="Editar ubicación"
                data-create-label="Guardar ubicación"
                data-update-label="Guardar cambios"
            >
                @csrf
                <input type="hidden" name="record_id" value="{{ old('record_id', $editingLocation?->id) }}">
                <input type="hidden" name="_method" value="PUT" data-crm-method @disabled(!$editingLocation)>

                <div class="whatsapp-form-grid">
                    <div>
                        <label for="location-name" class="form-label">Nombre</label>
                        <input id="location-name" name="name" value="{{ old('name', $editingLocation?->name) }}" class="form-control" maxlength="255" required>
                        @error('name') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="location-phone" class="form-label">Teléfono (opcional)</label>
                        <input id="location-phone" name="phone" value="{{ old('phone', $editingLocation?->phone) }}" class="form-control" placeholder="+5215512345678" autocomplete="tel">
                        <small class="form-text">Formato internacional; debe ser único dentro de la empresa.</small>
                        @error('phone') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="location-latitude" class="form-label">Latitud</label>
                        <input id="location-latitude" name="latitude" type="number" step="any" min="-90" max="90" value="{{ old('latitude', $editingLocation?->latitude) }}" class="form-control" required>
                        @error('latitude') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="location-longitude" class="form-label">Longitud</label>
                        <input id="location-longitude" name="longitude" type="number" step="any" min="-180" max="180" value="{{ old('longitude', $editingLocation?->longitude) }}" class="form-control" required>
                        @error('longitude') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="location-priority" class="form-label">Prioridad</label>
                        <select id="location-priority" name="priority" class="form-select" required>
                            <option value="alta" @selected(old('priority', $editingLocation?->priority ?? 'media') === 'alta')>Alta</option>
                            <option value="media" @selected(old('priority', $editingLocation?->priority ?? 'media') === 'media')>Media</option>
                            <option value="baja" @selected(old('priority', $editingLocation?->priority ?? 'media') === 'baja')>Baja</option>
                        </select>
                        @error('priority') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="location-status" class="form-label">Estado</label>
                        <select id="location-status" name="status" class="form-select">
                            <option value="active" @selected(old('status', $editingLocation?->status ?? 'active') === 'active')>Activa</option>
                            <option value="inactive" @selected(old('status', $editingLocation?->status ?? 'active') === 'inactive')>Inactiva</option>
                        </select>
                        @error('status') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="crm-form-wide">
                        <label for="location-address" class="form-label">Dirección (opcional)</label>
                        <input id="location-address" name="address" value="{{ old('address', $editingLocation?->address) }}" class="form-control" maxlength="5000">
                        @error('address') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="crm-form-wide">
                        <label for="location-observations" class="form-label">Observaciones (opcional)</label>
                        <textarea id="location-observations" name="observations" rows="3" class="form-control" maxlength="10000">{{ old('observations', $editingLocation?->observations) }}</textarea>
                        @error('observations') <div class="whatsapp-error">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="crm-form-actions">
                    <button class="lb-btn lb-btn-primary" type="submit" data-crm-submit>{{ $editingLocation ? 'Guardar cambios' : 'Guardar ubicación' }}</button>
                    <button class="lb-btn lb-btn-outline" type="button" data-crm-reset>Limpiar formulario</button>
                </div>
            </form>
        </section>
    @endif

    <section class="dashboard-card crm-table-card">
        <div class="crm-section-heading">
            <div>
                <h2>Directorio de ubicaciones</h2>
                <p>Filtra por prioridad, estado o importación. La búsqueda también consulta direcciones y teléfonos.</p>
            </div>
            <div class="smart-route-filters">
                <div>
                    <label for="location-filter-priority" class="form-label">Prioridad</label>
                    <select id="location-filter-priority" class="form-select">
                        <option value="">Todas</option>
                        <option value="alta">Alta</option>
                        <option value="media">Media</option>
                        <option value="baja">Baja</option>
                    </select>
                </div>
                <div>
                    <label for="location-filter-status" class="form-label">Estado</label>
                    <select id="location-filter-status" class="form-select">
                        <option value="">Todos</option>
                        <option value="active">Activas</option>
                        <option value="inactive">Inactivas</option>
                    </select>
                </div>
                <div>
                    <label for="location-filter-import" class="form-label">Origen</label>
                    <select id="location-filter-import" class="form-select">
                        <option value="">Todos</option>
                        <option value="0">Registro manual</option>
                        @foreach($imports as $import)
                            <option value="{{ $import->id }}">{{ $import->filename }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        @if($canManage)
            <form id="location-bulk-priority-form" method="POST" action="{{ route('smart-route.locations.bulk-priority') }}" class="smart-route-selection-toolbar">
                @csrf
                <div>
                    <label for="bulk-location-priority" class="form-label">Prioridad seleccionada</label>
                    <select id="bulk-location-priority" name="priority" class="form-select" required>
                        <option value="">Selecciona</option>
                        <option value="alta">Alta</option>
                        <option value="media">Media</option>
                        <option value="baja">Baja</option>
                    </select>
                    <button type="submit" class="lb-btn lb-btn-primary" id="bulk-location-submit" disabled>Actualizar <span id="selected-location-count">0</span></button>
                    <button type="button" class="lb-btn lb-btn-outline" id="clear-location-selection">Limpiar selección</button>
                </div>
                <small>Máximo 100 ubicaciones seleccionadas, incluso entre páginas.</small>
                <div id="bulk-location-ids"></div>
            </form>
        @endif

        <div class="crm-table-wrap">
            <table
                id="location-directory-table"
                class="table table-hover crm-table"
                data-crm-table
                data-server-side="true"
                data-source="{{ route('smart-route.locations.table') }}"
                data-extra-filters='@json($locationFilters)'
                data-columns='@json($locationColumns)'
            >
                <thead>
                    <tr>
                        @if($canManage)<th><span class="visually-hidden">Seleccionar</span></th>@endif
                        <th>Nombre</th>
                        <th>Teléfono</th>
                        <th>Dirección</th>
                        <th>Coordenadas</th>
                        <th>Prioridad</th>
                        <th>Estado</th>
                        <th>Origen</th>
                        <th>Actualizada</th>
                        @if($canManage)<th>Acciones</th>@endif
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </section>

    @if($canManage)
        <form id="location-deactivate-form" method="POST" action="" hidden>
            @csrf
            @method('DELETE')
        </form>
    @endif
</div>

@if($canManage)
<script>
document.addEventListener('DOMContentLoaded', () => {
    const table = $('#location-directory-table');
    const selectedLocations = new Set();
    const bulkForm = document.getElementById('location-bulk-priority-form');
    const idsContainer = document.getElementById('bulk-location-ids');
    const submitButton = document.getElementById('bulk-location-submit');
    const count = document.getElementById('selected-location-count');
    const deactivateForm = document.getElementById('location-deactivate-form');

    const renderSelection = () => {
        table.find('[data-crm-row-select]').each(function () {
            this.checked = selectedLocations.has(this.value);
        });
        idsContainer.replaceChildren();
        selectedLocations.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'location_ids[]';
            input.value = id;
            idsContainer.append(input);
        });
        count.textContent = String(selectedLocations.size);
        submitButton.disabled = selectedLocations.size === 0 || selectedLocations.size > 100;
    };

    table.on('change', '[data-crm-row-select]', function () {
        if (this.checked) selectedLocations.add(this.value);
        else selectedLocations.delete(this.value);
        renderSelection();
    });
    table.on('draw.dt', renderSelection);

    document.getElementById('clear-location-selection').addEventListener('click', () => {
        selectedLocations.clear();
        renderSelection();
    });
    bulkForm.addEventListener('submit', (event) => {
        if (selectedLocations.size === 0 || selectedLocations.size > 100) {
            event.preventDefault();
        }
    });
    table.on('click', '[data-delete-contact]', function (event) {
        event.preventDefault();
        event.stopPropagation();
        const record = table.DataTable().row($(this).closest('tr')).data()?.crm_record;
        if (!record?.deleteUrl) return;
        if (!window.confirm('¿Desactivar esta ubicación? Se conservará su historial de rutas.')) return;
        deactivateForm.action = record.deleteUrl;
        deactivateForm.requestSubmit();
    });
});
</script>
@endif
@endsection
