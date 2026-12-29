@extends('layouts.guest')

@section('content')
<div class="dashboard-page admin-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Administración</span>
            <h1>Empresas</h1>
            <p>Administra las empresas cliente y su disponibilidad para usuarios normales.</p>
        </div>
        <div class="dashboard-actions">
            <a href="{{ route('admin.companies.create') }}" class="lb-btn lb-btn-primary">Crear empresa</a>
            <a href="{{ route('admin.users.index') }}" class="lb-btn lb-btn-outline">Usuarios</a>
            <a href="{{ route('admin.modules.index') }}" class="lb-btn lb-btn-outline">Módulos</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @forelse($companies as $company)
        <section class="dashboard-card admin-user-card">
            <div class="admin-user-heading">
                <div>
                    <h2>{{ $company->name }}</h2>
                    <p>ID de despacho: {{ $company->office_id }}</p>
                </div>
                <span class="whatsapp-status {{ $company->active ? 'is-active' : 'is-inactive' }}">
                    {{ $company->active ? 'Activa' : 'Inactiva' }}
                </span>
            </div>
            <p><strong>Usuarios asignados:</strong> {{ $company->users->pluck('name')->join(', ') ?: 'Ninguno' }}</p>
            <p><strong>Módulos habilitados:</strong> {{ $company->modules->filter(fn ($module) => $module->pivot->enabled)->pluck('name')->join(', ') ?: 'Ninguno' }}</p>
            <div class="dashboard-actions">
                <a href="{{ route('admin.companies.edit', $company) }}" class="lb-btn lb-btn-outline">Editar</a>
                <form method="POST" action="{{ route('admin.companies.destroy', $company) }}" onsubmit="return confirm('¿Eliminar esta empresa? Solo se permite si no tiene información asociada.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="lb-btn lb-btn-danger">Eliminar</button>
                </form>
            </div>
        </section>
    @empty
        <section class="dashboard-card admin-empty-state">
            <h2>No hay empresas registradas</h2>
            <p>Crea una empresa para asignar usuarios y configurar sus módulos.</p>
        </section>
    @endforelse
</div>
@endsection
