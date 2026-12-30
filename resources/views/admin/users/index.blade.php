@extends('layouts.guest')

@section('content')
<div class="dashboard-page admin-page crm-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Administración · Accesos</span>
            <h1>Usuarios</h1>
            <p>Administra cuentas, empresas asignadas y módulos autorizados para cada usuario.</p>
        </div>
        <div class="dashboard-actions">
            <button type="button" class="lb-btn lb-btn-primary" data-crm-reset-target="#admin-user-form"><i class="bi bi-person-plus"></i> Nuevo usuario</button>
            <a href="{{ route('admin.companies.index') }}" class="lb-btn lb-btn-outline">Empresas</a>
            <a href="{{ route('admin.modules.index') }}" class="lb-btn lb-btn-outline">Módulos por empresa</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="crm-overview-grid" aria-label="Resumen de usuarios">
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-people"></i></span>
            <div><span>Cuentas registradas</span><strong>{{ $users->count() }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon gold"><i class="bi bi-shield-lock"></i></span>
            <div><span>Administradores</span><strong>{{ $adminCount }}</strong></div>
        </article>
        <article class="dashboard-card crm-metric-card">
            <span class="crm-metric-icon"><i class="bi bi-person-check"></i></span>
            <div><span>Usuarios normales</span><strong>{{ $users->where('role', 'user')->count() }}</strong></div>
        </article>
    </section>

    <aside class="crm-help-card">
        <i class="bi bi-info-circle"></i>
        <p>Selecciona una fila para cargar la cuenta en el formulario. Los administradores tienen acceso global; para usuarios normales, cada módulo debe estar autorizado aquí y activo y vigente para la empresa asignada.</p>
    </aside>

    <section class="dashboard-card crm-editor-card" id="admin-user-form-section">
        <div class="crm-section-heading">
            <div>
                <h2 data-crm-form-title>{{ $editingUser ? 'Editar usuario' : 'Crear usuario' }}</h2>
                <p>Define el rol y las asignaciones de acceso. La contraseña nunca se muestra al editar.</p>
            </div>
            <button type="button" class="lb-btn lb-btn-outline" data-crm-reset-target="#admin-user-form"><i class="bi bi-plus-lg"></i> Limpiar formulario</button>
        </div>
        <form
            id="admin-user-form"
            method="POST"
            action="{{ $editingUser ? route('admin.users.update', $editingUser) : route('admin.users.store') }}"
            class="admin-access-form"
            data-crm-form
            data-create-action="{{ route('admin.users.store') }}"
            data-create-title="Crear usuario"
            data-update-title="Editar usuario"
            data-create-label="Crear usuario y accesos"
            data-update-label="Guardar usuario y accesos"
        >
            @csrf
            <input type="hidden" name="record_id" value="{{ old('record_id', $editingUser?->id) }}">
            <input type="hidden" name="_method" value="PUT" data-crm-method @disabled(!$editingUser)>
            <section class="dashboard-card admin-user-card">
                <div class="crm-section-heading">
                    <div><h3>Datos de la cuenta</h3><p>Información de identificación y rol.</p></div>
                </div>
                <div class="whatsapp-form-grid">
                    <div>
                        <label for="user-name" class="form-label">Nombre</label>
                        <input id="user-name" name="name" class="form-control" value="{{ old('name', $editingUser?->name) }}" maxlength="255" required>
                    </div>
                    <div>
                        <label for="user-email" class="form-label">Correo electrónico</label>
                        <input id="user-email" name="email" type="email" class="form-control" value="{{ old('email', $editingUser?->email) }}" maxlength="255" required autocomplete="email">
                    </div>
                    <div>
                        <label for="user-role" class="form-label">Rol</label>
                        <select id="user-role" name="role" class="form-select" required>
                            <option value="user" @selected(old('role', $editingUser?->role ?? 'user') === 'user')>Usuario normal</option>
                            <option value="admin" @selected(old('role', $editingUser?->role) === 'admin')>Administrador</option>
                        </select>
                        <small class="form-text">El administrador tiene acceso a todas las empresas y módulos.</small>
                    </div>
                    <div>
                        <label for="user-password" class="form-label">Contraseña</label>
                        <input id="user-password" name="password" type="password" class="form-control" @required(!$editingUser) data-crm-required-on-create autocomplete="new-password">
                        <small class="form-text" data-user-password-help>Se solicita al crear la cuenta. Al editar, déjala vacía para conservarla.</small>
                    </div>
                    <div>
                        <label for="user-password-confirmation" class="form-label">Confirmar contraseña</label>
                        <input id="user-password-confirmation" name="password_confirmation" type="password" class="form-control" @required(!$editingUser) data-crm-required-on-create autocomplete="new-password">
                    </div>
                </div>
            </section>

            <section class="dashboard-card admin-user-card">
                <div class="crm-section-heading">
                    <div><h3>Empresas asignadas</h3><p>Los usuarios normales acceden solo a empresas asignadas y activas.</p></div>
                </div>
                <fieldset class="admin-user-assignment">
                    @forelse($companies as $company)
                        <label class="admin-toggle-row">
                            <input type="checkbox" name="company_ids[]" value="{{ $company->id }}" @checked(in_array((string) $company->id, array_map('strval', old('company_ids', $editingUser?->companies->modelKeys() ?? []))))>
                            <span>{{ $company->name }} @unless($company->active)<strong>(Inactiva)</strong>@endunless</span>
                        </label>
                    @empty
                        <p>No hay empresas. Registra una antes de asignar usuarios.</p>
                    @endforelse
                </fieldset>
            </section>

            <section class="dashboard-card admin-user-card">
                <div class="crm-section-heading">
                    <div><h3>Módulos autorizados</h3><p>Marca aquí los módulos que podrá usar este usuario. Cada empresa asignada también debe tenerlos activos y vigentes.</p></div>
                </div>
                <fieldset class="admin-user-assignment">
                    @foreach($modules as $module)
                        <label class="admin-toggle-row">
                            <input type="checkbox" name="module_ids[]" value="{{ $module->id }}" @checked(in_array((string) $module->id, array_map('strval', old('module_ids', $editingUser?->modules->modelKeys() ?? []))))>
                            <span>{{ $module->name }} — {{ $module->description }}</span>
                        </label>
                    @endforeach
                </fieldset>
            </section>

            <div class="crm-form-actions">
                <button type="submit" class="lb-btn lb-btn-primary" data-crm-submit>{{ $editingUser ? 'Guardar usuario y accesos' : 'Crear usuario y accesos' }}</button>
                <button type="button" class="lb-btn lb-btn-outline" data-crm-reset>Cancelar edición</button>
            </div>
        </form>
    </section>

    <section class="dashboard-card crm-table-card">
        <div class="crm-section-heading">
            <div>
                <h2>Directorio de usuarios</h2>
                <p>Busca una cuenta y selecciónala para editar sus permisos.</p>
            </div>
        </div>
        <div class="crm-table-wrap">
            <table class="table table-hover crm-table" data-crm-table>
                <thead>
                    <tr><th>Usuario</th><th>Rol</th><th>Empresas</th><th>Módulos autorizados</th><th>Acciones</th></tr>
                </thead>
                <tbody>
                    @foreach($users as $user)
                        @php
                            $record = [
                                'values' => [
                                    'id' => $user->id,
                                    'record_id' => $user->id,
                                    'name' => $user->name,
                                    'email' => $user->email,
                                    'role' => $user->role,
                                    'company_ids' => $user->companies->modelKeys(),
                                    'module_ids' => $user->modules->modelKeys(),
                                ],
                                'updateUrl' => route('admin.users.update', $user),
                            ];
                        @endphp
                        <tr data-crm-record='@json($record)'>
                            <td>
                                <span class="crm-cell-primary">{{ $user->name }}</span>
                                <span class="crm-cell-secondary">{{ $user->email }}</span>
                            </td>
                            <td><span class="whatsapp-status {{ $user->isAdmin() ? 'is-active' : '' }}">{{ $user->isAdmin() ? 'Administrador' : 'Usuario normal' }}</span></td>
                            <td><span class="crm-cell-secondary">{{ $user->isAdmin() ? 'Acceso global' : ($user->companies->pluck('name')->join(', ') ?: 'Ninguna asignada') }}</span></td>
                            <td><span class="crm-cell-secondary">{{ $user->isAdmin() ? 'Acceso global' : ($user->modules->pluck('name')->join(', ') ?: 'Ninguno asignado') }}</span></td>
                            <td>
                                <div class="crm-table-actions">
                                    <button class="lb-btn lb-btn-outline" type="button" data-crm-select><i class="bi bi-pencil-square"></i> Editar</button>
                                    @if($user->id !== auth()->id() && (!$user->isAdmin() || $adminCount > 1))
                                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" data-crm-no-select onsubmit="return confirm('¿Eliminar esta cuenta? Esta acción no se puede deshacer.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="lb-btn lb-btn-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @else
                                        <span class="crm-row-hint">Cuenta protegida</span>
                                    @endif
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
