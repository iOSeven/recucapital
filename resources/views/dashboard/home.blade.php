@extends('layouts.guest')

@section('content')
<div class="dashboard-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Panel principal</span>
            <h1>Dashboard</h1>
            <p>Bienvenido, {{ auth()->user()->name }}. Desde aquí puedes acceder a las funcionalidades disponibles.</p>
            @if($company)
                <p>Empresa: <strong>{{ $company->name }}</strong></p>
            @endif
            <p>Solo se muestran los módulos asignados a tu usuario y activos y vigentes para la empresa seleccionada.</p>
        </div>
    </div>

    @include('dashboard.overview')

    @if($modules->isNotEmpty())
        <div class="dashboard-grid">
            @foreach($modules as $module)
                @php
                    $moduleUrl = match ($module->slug) {
                        'portfolio' => route('personnel.index', ['company' => $company, 'company_id' => $company->id]),
                        'whatsapp' => route('whatsapp.messages.create', ['company_id' => $company->id]),
                        'sms' => route('collections.sms.create', ['company_id' => $company->id]),
                        default => null,
                    };
                @endphp
                <article class="dashboard-card">
                    <span class="dashboard-badge">Módulo disponible</span>
                    <h2>{{ $module->name }}</h2>
                    <p>{{ $module->description }}</p>
                    @if($moduleUrl)
                        <a href="{{ $moduleUrl }}" class="lb-btn lb-btn-primary">Abrir módulo</a>
                    @endif
                </article>
            @endforeach
        </div>
    @else
        <section class="dashboard-card">
            <h2>{{ $company ? 'Sin módulos disponibles' : 'Sin empresa asignada' }}</h2>
            @if($company)
                <p>No hay módulos vigentes habilitados para esta empresa. Contacta al administrador para revisar tus accesos.</p>
            @elseif(auth()->user()->isAdmin())
                <p>Registra una empresa para configurar sus módulos y comenzar a operar.</p>
                <a href="{{ route('admin.companies.index') }}" class="lb-btn lb-btn-primary">Administrar empresas</a>
            @else
                <p>Tu usuario aún no tiene una empresa asignada. Contacta al administrador para solicitar acceso a los módulos.</p>
            @endif
        </section>
    @endif
</div>
@endsection
