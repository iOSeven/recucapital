@extends('layouts.guest')

@section('content')
<div class="dashboard-page admin-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Administración</span>
            <h1>Módulos y permisos</h1>
            <p>Activa las funcionalidades contratadas para cada empresa y define su vigencia. Después, autoriza cada módulo en la ficha del usuario desde “Usuarios y empresas”.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="lb-btn lb-btn-outline">Usuarios y empresas</a>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if(session('warning')) <div class="lb-alert warning">{{ session('warning') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @if($companies->isEmpty())
        <section class="dashboard-card admin-empty-state">
            <h2>No hay empresas registradas</h2>
            <p>Registra primero una empresa para configurar sus módulos.</p>
        </section>
    @else
        <section class="dashboard-card admin-company-filter">
            <label class="form-label" for="module-company-select">Empresa cliente</label>
            <select id="module-company-select" class="form-select" onchange="window.location.href = this.value">
                @foreach($companies as $option)
                    <option value="{{ route('admin.modules.index', ['company_id' => $option->id]) }}" @selected($company?->id === $option->id)>
                        {{ $option->name }}
                    </option>
                @endforeach
            </select>
        </section>

        <form method="POST" action="{{ route('admin.modules.update', $company) }}" class="admin-access-form">
            @csrf
            @method('PUT')
            <section class="admin-module-grid">
                @foreach($modules as $module)
                    @php($access = $accesses->get($module->id))
                    <article class="dashboard-card admin-module-card">
                        <div class="admin-module-heading">
                            <div>
                                <span class="admin-module-label">Módulo</span>
                                <h2>{{ $module->name }}</h2>
                                <p>{{ $module->description }}</p>
                            </div>
                            <span class="whatsapp-status {{ $access?->pivot?->enabled ? 'is-active' : 'is-inactive' }}">
                                {{ $access?->pivot?->enabled ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>
                        <label class="admin-toggle-row">
                            <input type="checkbox" name="modules[{{ $module->slug }}][enabled]" value="1" @checked($access?->pivot?->enabled)>
                            <span>Disponible para usuarios de esta empresa</span>
                        </label>
                        <label class="admin-toggle-row">
                            <input type="checkbox" name="modules[{{ $module->slug }}][normal_users_can_manage]" value="1" @checked($access?->pivot?->normal_users_can_manage) @disabled(!$access?->pivot?->enabled)>
                            <span>Permitir a usuarios normales usar el CRUD del módulo</span>
                        </label>
                        <div>
                            <label for="module-valid-until-{{ $module->id }}" class="form-label">Vigente hasta</label>
                            <input
                                id="module-valid-until-{{ $module->id }}"
                                type="date"
                                name="modules[{{ $module->slug }}][valid_until]"
                                value="{{ $access?->pivot?->valid_until }}"
                                class="form-control"
                            >
                            <small>La fecha es inclusiva. Vacío significa sin vencimiento; los administradores conservan acceso aunque venza.</small>
                        </div>
                    </article>
                @endforeach
            </section>
            <div class="admin-form-actions">
                <button type="submit" class="lb-btn lb-btn-primary">Guardar permisos</button>
            </div>
        </form>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.admin-module-card').forEach((card) => {
        const enabled = card.querySelector('input[name$="[enabled]"]');
        const manage = card.querySelector('input[name$="[normal_users_can_manage]"]');
        enabled.addEventListener('change', () => {
            manage.disabled = !enabled.checked;
            if (!enabled.checked) manage.checked = false;
        });
    });
});
</script>
@endsection
