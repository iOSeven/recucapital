@extends('layouts.guest')

@section('content')
<div class="dashboard-page admin-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Administración</span>
            <h1>{{ $title }}</h1>
            <p>Configura la cuenta, las empresas asignadas y los módulos autorizados al usuario.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="lb-btn lb-btn-outline">Volver a usuarios</a>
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
            <h2>Datos de la cuenta</h2>
            <div class="whatsapp-form-grid">
                <div>
                    <label for="name" class="form-label">Nombre</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name', $user->name) }}" maxlength="255" required>
                </div>
                <div>
                    <label for="email" class="form-label">Correo electrónico</label>
                    <input id="email" name="email" type="email" class="form-control" value="{{ old('email', $user->email) }}" maxlength="255" required autocomplete="email">
                </div>
                <div>
                    <label for="role" class="form-label">Rol</label>
                    <select id="role" name="role" class="form-select" required>
                        <option value="user" @selected(old('role', $user->role ?? 'user') === 'user')>Usuario normal</option>
                        <option value="admin" @selected(old('role', $user->role) === 'admin')>Administrador</option>
                    </select>
                    <small class="form-text">El administrador tiene acceso a todas las empresas y módulos, sin depender de las asignaciones.</small>
                </div>
                <div>
                    <label for="password" class="form-label">{{ $user->exists ? 'Nueva contraseña (opcional)' : 'Contraseña' }}</label>
                    <input id="password" name="password" type="password" class="form-control" @required(!$user->exists) autocomplete="new-password">
                    @if($user->exists)<small class="form-text">Déjala vacía para conservar la contraseña actual.</small>@endif
                </div>
                <div>
                    <label for="password_confirmation" class="form-label">Confirmar contraseña</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" @required(!$user->exists) autocomplete="new-password">
                </div>
            </div>
        </section>

        <section class="dashboard-card admin-user-card">
            <h2>Empresas asignadas</h2>
            <p>Un usuario normal puede acceder únicamente a las empresas marcadas y activas. Los administradores tienen acceso global.</p>
            <fieldset class="admin-user-assignment">
                @forelse($companies as $company)
                    <label class="admin-toggle-row">
                        <input type="checkbox" name="company_ids[]" value="{{ $company->id }}" @checked(in_array((string) $company->id, array_map('strval', old('company_ids', $user->companies->modelKeys()))))>
                        <span>{{ $company->name }} @unless($company->active)<strong>(Inactiva)</strong>@endunless</span>
                    </label>
                @empty
                    <p>No hay empresas. Registra una antes de asignar usuarios.</p>
                @endforelse
            </fieldset>
        </section>

        <section class="dashboard-card admin-user-card">
            <h2>Módulos autorizados para este usuario</h2>
            <p>Además de esta autorización, la empresa seleccionada debe tener el módulo habilitado. El administrador siempre conserva acceso global.</p>
            <fieldset class="admin-user-assignment">
                @foreach($modules as $module)
                    <label class="admin-toggle-row">
                        <input type="checkbox" name="module_ids[]" value="{{ $module->id }}" @checked(in_array((string) $module->id, array_map('strval', old('module_ids', $user->modules->modelKeys()))))>
                        <span>{{ $module->name }} — {{ $module->description }}</span>
                    </label>
                @endforeach
            </fieldset>
        </section>

        <div class="admin-form-actions">
            <button type="submit" class="lb-btn lb-btn-primary">Guardar usuario y accesos</button>
            <a href="{{ route('admin.users.index') }}" class="lb-btn lb-btn-outline">Cancelar</a>
        </div>
    </form>
</div>
@endsection
