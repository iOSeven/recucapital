@extends('layouts.guest')

@section('content')
@php
    $importStatusLabels = [
        'previewed' => 'Pendiente de confirmación',
        'queued' => 'En cola',
        'processing' => 'Procesando',
        'completed' => 'Completada',
        'cancelled' => 'Cancelada',
        'failed' => 'Fallida',
    ];
@endphp
<div class="dashboard-page smart-route-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Smart Route AI · Ubicaciones</span>
            <h1>Importar ubicaciones</h1>
            <p>Empresa: <strong>{{ $activeCompany->name }}</strong>. Revisa la vista previa y confirma solo los puntos válidos que quieras agregar.</p>
        </div>
        <div class="dashboard-actions">
            <a href="{{ route('smart-route.locations.index', ['company_id' => $activeCompany->id]) }}" class="lb-btn lb-btn-outline">
                <i class="bi bi-list-ul"></i> Directorio de ubicaciones
            </a>
            <a href="{{ route('smart-route.locations.template', ['company_id' => $activeCompany->id]) }}" class="lb-btn lb-btn-outline">
                <i class="bi bi-download"></i> Descargar plantilla Excel
            </a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <section class="crm-overview-grid" aria-label="Resumen de importación">
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-geo-alt"></i></span>
            <div><span>Empresa activa</span><strong>{{ $activeCompany->name }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon gold"><i class="bi bi-shield-check"></i></span>
            <div><span>Duplicados</span><strong>Se excluyen, no se fusionan</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-file-earmark-spreadsheet"></i></span>
            <div><span>Formatos</span><strong>Excel y CSV · hasta 10 MB</strong></div>
        </article>
    </section>

    <section class="dashboard-card crm-help-card">
        <i class="bi bi-info-circle"></i>
        <p>Columnas requeridas: <code>nombre</code>, <code>latitud</code> y <code>longitud</code>. Teléfonos repetidos y, cuando no hay teléfono, coordenadas repetidas (redondeadas a 5 decimales) se marcan como duplicados dentro de esta empresa. Ninguna fila se guarda antes de confirmar.</p>
    </section>

    <section class="dashboard-card crm-editor-card">
        <div class="crm-section-heading">
            <div>
                <h2>Subir archivo</h2>
                <p>Arrastra el archivo al recuadro o selecciónalo desde tu equipo. La vista previa indica errores por fila y columna.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('smart-route.locations.import.preview', ['company_id' => $activeCompany->id]) }}" enctype="multipart/form-data">
            @csrf
            <label class="smart-route-dropzone" for="location-import-file" id="location-import-dropzone">
                <i class="bi bi-cloud-arrow-up"></i>
                <strong id="location-import-filename">Arrastra tu archivo o haz clic para buscarlo</strong>
                <span>Excel (.xlsx, .xls) o CSV · máximo 10 MB y 5,000 filas</span>
                <input id="location-import-file" type="file" name="file" accept=".xlsx,.xls,.csv" required>
            </label>
            <div class="crm-form-actions">
                <button type="submit" class="lb-btn lb-btn-primary"><i class="bi bi-search"></i> Validar y previsualizar</button>
            </div>
        </form>
    </section>

    @if($locationImport)
        <section class="dashboard-card crm-editor-card">
            <div class="crm-section-heading">
                <div>
                    <h2>{{ $locationImport->filename }}</h2>
                    <p>
                        Estado:
                        <span class="whatsapp-status {{ $locationImport->status === 'completed' ? 'is-active' : ($locationImport->status === 'failed' ? 'status-failed' : '') }}">
                            {{ $importStatusLabels[$locationImport->status] ?? $locationImport->status }}
                        </span>
                    </p>
                </div>
                @if($locationImport->status === 'previewed')
                    <form method="POST" action="{{ route('smart-route.locations.import.cancel', ['importId' => $locationImport->id, 'company_id' => $activeCompany->id]) }}" onsubmit="return confirm('¿Cancelar esta vista previa? El archivo temporal se eliminará.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="lb-btn lb-btn-outline"><i class="bi bi-x-circle"></i> Cancelar vista previa</button>
                    </form>
                @endif
            </div>

            @if($preview)
                <div class="smart-route-summary-grid">
                    <article><span>Encontrados</span><strong>{{ $preview['total_records'] }}</strong></article>
                    <article><span>Válidos para importar</span><strong>{{ $preview['valid_records'] }}</strong></article>
                    <article><span>Inválidos</span><strong>{{ $preview['invalid_records'] }}</strong></article>
                    <article><span>Duplicados</span><strong>{{ $preview['duplicate_records'] }}</strong></article>
                </div>

                @if($preview['errors'] !== [])
                    <div class="smart-route-import-errors">
                        <h3>Errores por fila y columna</h3>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead><tr><th>Fila</th><th>Columna</th><th>Detalle</th></tr></thead>
                                <tbody>
                                    @foreach(array_slice($preview['errors'], 0, 100) as $error)
                                        <tr>
                                            <td>{{ $error['row'] ?? '—' }}</td>
                                            <td>{{ $error['column'] ?? '—' }}</td>
                                            <td>{{ $error['message'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if(count($preview['errors']) > 100)
                            <small>Se muestran los primeros 100 errores; el historial conserva el reporte completo.</small>
                        @endif
                    </div>
                @endif

                <form id="location-import-confirm-form" method="POST" action="{{ route('smart-route.locations.import.confirm', ['company_id' => $activeCompany->id]) }}">
                    @csrf
                    <input type="hidden" name="import_id" value="{{ $locationImport->id }}">
                    <div class="smart-route-selection-toolbar">
                        <strong id="location-import-selected-count">0 seleccionadas</strong>
                        <div>
                            <button type="button" class="lb-btn lb-btn-outline" id="location-import-select-all">Seleccionar válidas</button>
                            <button type="button" class="lb-btn lb-btn-outline" id="location-import-clear">Limpiar selección</button>
                        </div>
                    </div>
                    <div class="table-responsive crm-table-wrap">
                        <table class="table crm-table smart-route-preview-table">
                            <thead>
                                <tr>
                                    <th>Importar</th>
                                    <th>Fila</th>
                                    <th>Nombre</th>
                                    <th>Latitud</th>
                                    <th>Longitud</th>
                                    <th>Dirección</th>
                                    <th>Teléfono</th>
                                    <th>Prioridad</th>
                                    <th>Validación</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($preview['rows'] as $rowNumber => $row)
                                    @php($selectable = array_key_exists($rowNumber, $preview['records']))
                                    <tr class="{{ $selectable ? '' : 'smart-route-row-invalid' }}">
                                        <td>
                                            <input
                                                type="checkbox"
                                                name="selected_rows[]"
                                                value="{{ $rowNumber }}"
                                                data-location-import-row
                                                @checked($selectable)
                                                @disabled(!$selectable)
                                                aria-label="Importar fila {{ $rowNumber }}"
                                            >
                                        </td>
                                        <td>{{ $rowNumber }}</td>
                                        <td>{{ $row['name'] ?? '—' }}</td>
                                        <td>{{ $row['latitude'] ?? '—' }}</td>
                                        <td>{{ $row['longitude'] ?? '—' }}</td>
                                        <td>{{ $row['address'] ?? '—' }}</td>
                                        <td>{{ $row['phone'] ?? '—' }}</td>
                                        <td>{{ $row['priority'] ?? '—' }}</td>
                                        <td>
                                            @if($selectable)
                                                <span class="whatsapp-status is-active">Lista</span>
                                            @elseif($row['duplicate'])
                                                <span class="whatsapp-status status-queued">{{ $row['duplicate_reason'] }}</span>
                                            @else
                                                <span class="whatsapp-status status-failed">Inválida</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="crm-form-actions">
                        <button id="location-import-confirm-button" type="submit" class="lb-btn lb-btn-primary" @disabled($preview['valid_records'] === 0)>
                            <i class="bi bi-check2-circle"></i> Confirmar ubicaciones seleccionadas
                        </button>
                    </div>
                </form>
            @else
                <div class="smart-route-summary-grid">
                    <article><span>Encontrados</span><strong>{{ $locationImport->total_records }}</strong></article>
                    <article><span>Importados</span><strong>{{ $locationImport->imported_records }}</strong></article>
                    <article><span>Inválidos</span><strong>{{ $locationImport->invalid_records }}</strong></article>
                    <article><span>Duplicados</span><strong>{{ $locationImport->duplicate_records }}</strong></article>
                </div>
                @if($locationImport->error_report)
                    <div class="smart-route-import-errors">
                        <h3>Detalle del proceso</h3>
                        @foreach(array_slice($locationImport->error_report, 0, 100) as $error)
                            <p>Fila {{ $error['row'] ?? '—' }} · {{ $error['column'] ?? '—' }}: {{ $error['message'] }}</p>
                        @endforeach
                    </div>
                @endif
            @endif
        </section>
    @endif

    <section class="dashboard-card crm-table-card">
        <div class="crm-section-heading">
            <div>
                <h2>Historial de importaciones</h2>
                <p>Los archivos temporales se guardan en almacenamiento privado y se eliminan al confirmar o cancelar.</p>
            </div>
        </div>
        <div class="table-responsive crm-table-wrap">
            <table class="table crm-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Archivo</th>
                        <th>Total</th>
                        <th>Válidos</th>
                        <th>Inválidos</th>
                        <th>Duplicados</th>
                        <th>Importados</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($imports as $history)
                        <tr>
                            <td>{{ $history->created_at->format('d/m/Y H:i') }}</td>
                            <td>
                                @if($history->status === 'previewed')
                                    <a href="{{ route('smart-route.locations.import', ['company_id' => $activeCompany->id, 'import_id' => $history->id]) }}">{{ $history->filename }}</a>
                                @else
                                    {{ $history->filename }}
                                @endif
                            </td>
                            <td>{{ $history->total_records }}</td>
                            <td>{{ $history->valid_records }}</td>
                            <td>{{ $history->invalid_records }}</td>
                            <td>{{ $history->duplicate_records }}</td>
                            <td>{{ $history->imported_records }}</td>
                            <td>{{ $importStatusLabels[$history->status] ?? $history->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center">Aún no hay importaciones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $imports->links() }}
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const fileInput = document.getElementById('location-import-file');
    const dropzone = document.getElementById('location-import-dropzone');
    const filename = document.getElementById('location-import-filename');
    if (fileInput && dropzone) {
        const updateFilename = () => {
            filename.textContent = fileInput.files?.[0]?.name || 'Arrastra tu archivo o haz clic para buscarlo';
        };
        fileInput.addEventListener('change', updateFilename);
        ['dragenter', 'dragover'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.add('is-dragging');
        }));
        ['dragleave', 'drop'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.remove('is-dragging');
        }));
        dropzone.addEventListener('drop', (event) => {
            if (event.dataTransfer.files.length) {
                fileInput.files = event.dataTransfer.files;
                updateFilename();
            }
        });
    }

    const checkboxes = [...document.querySelectorAll('[data-location-import-row]')];
    const count = document.getElementById('location-import-selected-count');
    const confirmButton = document.getElementById('location-import-confirm-button');
    const updateSelection = () => {
        const selectedCount = checkboxes.filter((checkbox) => checkbox.checked).length;
        if (count) count.textContent = `${selectedCount} seleccionadas`;
        if (confirmButton) confirmButton.disabled = selectedCount === 0;
    };
    checkboxes.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));
    document.getElementById('location-import-select-all')?.addEventListener('click', () => {
        checkboxes.forEach((checkbox) => { checkbox.checked = !checkbox.disabled; });
        updateSelection();
    });
    document.getElementById('location-import-clear')?.addEventListener('click', () => {
        checkboxes.forEach((checkbox) => { checkbox.checked = false; });
        updateSelection();
    });
    updateSelection();
});
</script>
@endsection
