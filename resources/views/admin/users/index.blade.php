@extends('layouts.guest')

@section('content')
<div class="dashboard-page admin-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Administración</span>
            <h1>Usuarios y empresas</h1>
            <p>Administra cuentas, empresas asignadas y módulos autorizados para cada usuario.</p>
        </div>
        <div class="dashboard-actions">
            <a href="{{ route('admin.users.create') }}" class="lb-btn lb-btn-primary">Crear usuario</a>
            <a href="{{ route('admin.companies.index') }}" class="lb-btn lb-btn-outline">Empresas</a>
            <a href="{{ route('admin.modules.index') }}" class="lb-btn lb-btn-outline">Módulos por empresa</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @forelse($users as $user)
        <section class="dashboard-card admin-user-card">
            <div class="admin-user-heading">
                <div>
                    <h2>{{ $user->name }}</h2>
                    <p>{{ $user->email }}</p>
                </div>
                <span class="whatsapp-status {{ $user->isAdmin() ? 'is-active' : '' }}">
                    {{ $user->isAdmin() ? 'Administrador' : 'Usuario normal' }}
                </span>
            </div>
            <div class="dashboard-actions">
                <a href="{{ route('admin.users.edit', $user) }}" class="lb-btn lb-btn-outline">Editar usuario</a>
                @if($user->id !== auth()->id() && (!$user->isAdmin() || $adminCount > 1))
                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('¿Eliminar esta cuenta? Esta acción no se puede deshacer.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="lb-btn lb-btn-danger">Eliminar</button>
                    </form>
                @else
                    <span class="admin-user-note">No se puede eliminar esta cuenta porque es la sesión actual o el último administrador.</span>
                @endif
            </div>
            @if($user->isAdmin())
                <p class="admin-user-note">El administrador conserva acceso a todas las empresas y módulos. Las asignaciones configuradas se aplicarán si su rol cambia a usuario normal.</p>
            @else
                <p><strong>Empresas:</strong> {{ $user->companies->pluck('name')->join(', ') ?: 'Ninguna asignada' }}</p>
                <p><strong>Módulos autorizados:</strong> {{ $user->modules->pluck('name')->join(', ') ?: 'Ninguno asignado' }}</p>
            @endif
        </section>
    @empty
        <section class="dashboard-card admin-empty-state">
            <h2>No hay usuarios registrados</h2>
        </section>
    @endforelse
</div>
@endsection
