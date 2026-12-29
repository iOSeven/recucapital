@extends('layouts.guest')

@section('content')
<div class="dashboard-page admin-page crm-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Administración · Cartera</span>
            <h1>Empresas</h1>
            <p>Administra las empresas cliente, sus conexiones y disponibilidad para usuarios asignados.</p>
        </div>
        <div class="dashboard-actions">
            <button type="button" class="lb-btn lb-btn-primary" data-crm-reset-target="#admin-company-form"><i class="bi bi-building-add"></i> Nueva empresa</button>
            <a href="{{ route('admin.users.index') }}" class="lb-btn lb-btn-outline">Usuarios</a>
            <a href="{{ route('admin.modules.index') }}" class="lb-btn lb-btn-outline">Módulos</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="crm-overview-grid" aria-label="Resumen de empresas">
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-buildings"></i></span>
            <div><span>Empresas registradas</span><strong>{{ $companies->count() }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon gold"><i class="bi bi-check-circle"></i></span>
            <div><span>Empresas activas</span><strong>{{ $companies->where('active', true)->count() }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-people"></i></span>
            <div><span>Usuarios asignados</span><strong>{{ $companies->sum(fn ($company) => $company->users->count()) }}</strong></div>
        </article>
    </section>

    <aside class="crm-help-card">
        <i class="bi bi-shield-lock"></i>
        <p>Selecciona una empresa para editarla. La contraseña y el token de API nunca se muestran; deja la contraseña vacía al editar para conservar la actual. Si la empresa ya tiene historial, desactívala en lugar de eliminarla.</p>
    </aside>

    <section class="dashboard-card crm-editor-card" id="admin-company-form-section">
        <div class="crm-section-heading">
            <div>
                <h2 data-crm-form-title>{{ $editingCompany ? 'Editar empresa' : 'Registrar empresa' }}</h2>
                <p>Configura la conexión de cartera y define si la empresa está disponible.</p>
            </div>
            <button type="button" class="lb-btn lb-btn-outline" data-crm-reset-target="#admin-company-form"><i class="bi bi-plus-lg"></i> Nueva empresa</button>
        </div>
        <form
            id="admin-company-form"
            method="POST"
            action="{{ $editingCompany ? route('admin.companies.update', $editingCompany) : route('admin.companies.store') }}"
            class="admin-access-form"
            data-crm-form
            data-create-action="{{ route('admin.companies.store') }}"
            data-create-title="Registrar empresa"
            data-update-title="Editar empresa"
            data-create-label="Crear empresa"
            data-update-label="Guardar empresa"
        >
            @csrf
            <input type="hidden" name="record_id" value="{{ old('record_id', $editingCompany?->id) }}">
            <input type="hidden" name="_method" value="PUT" data-crm-method @disabled(!$editingCompany)>
            <section class="dashboard-card admin-user-card">
                <div class="whatsapp-form-grid">
                    <div>
                        <label for="company-name" class="form-label">Nombre de la empresa</label>
                        <input id="company-name" name="name" class="form-control" value="{{ old('name', $editingCompany?->name) }}" maxlength="255" required>
                    </div>
                    <div>
                        <label for="company-office-id" class="form-label">ID de despacho</label>
                        <input id="company-office-id" name="office_id" class="form-control" value="{{ old('office_id', $editingCompany?->office_id) }}" maxlength="255" required>
                    </div>
                    <div>
                        <label for="company-api-user" class="form-label">Usuario de API</label>
                        <input id="company-api-user" name="api_user" class="form-control" value="{{ old('api_user', $editingCompany?->api_user) }}" maxlength="255" required autocomplete="off">
                    </div>
                    <div>
                        <label for="company-api-password" class="form-label">Contraseña de API</label>
                        <input id="company-api-password" name="api_password" type="password" class="form-control" value="" maxlength="255" @required(!$editingCompany) data-crm-required-on-create autocomplete="new-password">
                        <small class="form-text">Al editar, déjala vacía para conservar la contraseña actual.</small>
                    </div>
                    <div>
                        <label for="company-auth-url" class="form-label">URL de autenticación</label>
                        <input id="company-auth-url" name="auth_url" type="url" class="form-control" value="{{ old('auth_url', $editingCompany?->auth_url) }}" maxlength="255" required>
                    </div>
                    <div>
                        <label for="company-personnel-url" class="form-label">URL de cartera / personal</label>
                        <input id="company-personnel-url" name="personnel_url" type="url" class="form-control" value="{{ old('personnel_url', $editingCompany?->personnel_url) }}" maxlength="255" required>
                    </div>
                </div>
                <input type="hidden" name="active" value="0">
                <label class="admin-toggle-row">
                    <input type="checkbox" name="active" value="1" @checked(old('active', $editingCompany?->active ?? true))>
                    <span>Empresa activa y disponible para usuarios asignados</span>
                </label>
                <p class="admin-user-note">El token se genera y renueva automáticamente. Cambiar el usuario, la contraseña o la URL de autenticación invalida el token actual.</p>
            </section>
            <div class="crm-form-actions">
                <button type="submit" class="lb-btn lb-btn-primary" data-crm-submit>{{ $editingCompany ? 'Guardar empresa' : 'Crear empresa' }}</button>
                <button type="button" class="lb-btn lb-btn-outline" data-crm-reset>Limpiar formulario</button>
            </div>
        </form>
    </section>

    <section class="dashboard-card crm-table-card">
        <div class="crm-section-heading">
            <div>
                <h2>Directorio de empresas</h2>
                <p>Filtra por nombre o ID de despacho y selecciona la fila para editar.</p>
            </div>
        </div>
        <div class="crm-table-wrap">
            <table class="table table-hover crm-table" data-crm-table>
                <thead>
                    <tr><th>Empresa</th><th>ID de despacho</th><th>Estado</th><th>Usuarios</th><th>Módulos habilitados</th><th>Acciones</th></tr>
                </thead>
                <tbody>
                    @foreach($companies as $company)
                        @php
                            $record = [
                                'values' => [
                                    'id' => $company->id,
                                    'record_id' => $company->id,
                                    'name' => $company->name,
                                    'office_id' => $company->office_id,
                                    'api_user' => $company->api_user,
                                    'auth_url' => $company->auth_url,
                                    'personnel_url' => $company->personnel_url,
                                    'active' => $company->active,
                                ],
                                'updateUrl' => route('admin.companies.update', $company),
                            ];
                        @endphp
                        <tr data-crm-record='@json($record)'>
                            <td class="crm-cell-primary">{{ $company->name }}</td>
                            <td>{{ $company->office_id }}</td>
                            <td><span class="whatsapp-status {{ $company->active ? 'is-active' : 'is-inactive' }}">{{ $company->active ? 'Activa' : 'Inactiva' }}</span></td>
                            <td>{{ $company->users->count() }}</td>
                            <td><span class="crm-cell-secondary">{{ $company->modules->filter(fn ($module) => $module->pivot->enabled)->pluck('name')->join(', ') ?: 'Ninguno' }}</span></td>
                            <td>
                                <div class="crm-table-actions">
                                    <button class="lb-btn lb-btn-outline" type="button" data-crm-select><i class="bi bi-pencil-square"></i> Editar</button>
                                    <form method="POST" action="{{ route('admin.companies.destroy', $company) }}" data-crm-no-select onsubmit="return confirm('¿Eliminar esta empresa? Solo se permite si no tiene información asociada.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="lb-btn lb-btn-danger"><i class="bi bi-trash"></i></button>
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
@endsection
