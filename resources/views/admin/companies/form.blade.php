@extends('layouts.guest')

@section('content')
<div class="dashboard-page admin-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Administración</span>
            <h1>{{ $title }}</h1>
            <p>Los datos de autenticación se utilizan para consultar la cartera de esta empresa.</p>
        </div>
        <a href="{{ route('admin.companies.index') }}" class="lb-btn lb-btn-outline">Volver a empresas</a>
    </div>

    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ $formAction }}" class="admin-access-form">
        @csrf
        @if($formMethod !== 'POST')
            @method($formMethod)
        @endif

        <section class="dashboard-card admin-user-card">
            <div class="whatsapp-form-grid">
                <div>
                    <label for="name" class="form-label">Nombre de la empresa</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name', $company->name) }}" maxlength="255" required>
                </div>
                <div>
                    <label for="office_id" class="form-label">ID de despacho</label>
                    <input id="office_id" name="office_id" class="form-control" value="{{ old('office_id', $company->office_id) }}" maxlength="255" required>
                </div>
                <div>
                    <label for="api_user" class="form-label">Usuario de API</label>
                    <input id="api_user" name="api_user" class="form-control" value="{{ old('api_user', $company->api_user) }}" maxlength="255" required autocomplete="off">
                </div>
                <div>
                    <label for="api_password" class="form-label">{{ $company->exists ? 'Nueva contraseña de API (opcional)' : 'Contraseña de API' }}</label>
                    <input id="api_password" name="api_password" type="password" class="form-control" value="" maxlength="255" @required(!$company->exists) autocomplete="new-password">
                    @if($company->exists)<small class="form-text">Por seguridad no se muestra la contraseña guardada. Déjala vacía para conservarla.</small>@endif
                </div>
                <div>
                    <label for="auth_url" class="form-label">URL de autenticación</label>
                    <input id="auth_url" name="auth_url" type="url" class="form-control" value="{{ old('auth_url', $company->auth_url) }}" maxlength="255" required>
                </div>
                <div>
                    <label for="personnel_url" class="form-label">URL de cartera / personal</label>
                    <input id="personnel_url" name="personnel_url" type="url" class="form-control" value="{{ old('personnel_url', $company->personnel_url) }}" maxlength="255" required>
                </div>
            </div>
            <input type="hidden" name="active" value="0">
            <label class="admin-toggle-row">
                <input type="checkbox" name="active" value="1" @checked(old('active', $company->active))>
                <span>Empresa activa y disponible para usuarios asignados</span>
            </label>
            <p class="admin-user-note">El token de API se genera y renueva automáticamente; no se muestra ni se edita desde este formulario. Al cambiar usuario, contraseña o URL de autenticación se invalidará el token actual.</p>
        </section>

        <div class="admin-form-actions">
            <button type="submit" class="lb-btn lb-btn-primary">Guardar empresa</button>
            <a href="{{ route('admin.companies.index') }}" class="lb-btn lb-btn-outline">Cancelar</a>
        </div>
    </form>
</div>
@endsection
