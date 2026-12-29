@extends('layouts.guest')

@section('content')
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Cobranza inteligente</span>
            <h1>Administración de mensajes</h1>
            <p>Empresa: <strong>{{ $activeCompany?->name ?? 'Plantillas generales' }}</strong>. Administra mensajes SMS de cobranza.</p>
        </div>
        <div class="dashboard-actions">
            <a class="lb-btn lb-btn-outline" href="{{ route('collections.sms.create', ['company_id' => $activeCompany?->id]) }}">Enviar SMS</a>
            <a class="lb-btn lb-btn-outline" href="{{ route('whatsapp.messages.create', ['company_id' => $activeCompany?->id]) }}">WhatsApp informativo</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="dashboard-card whatsapp-form-card">
        <h3>Nuevo mensaje guardado</h3>
        <form method="POST" action="{{ route('collections.messages.store', ['company_id' => $activeCompany?->id]) }}" class="whatsapp-form">
            @csrf
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <input type="hidden" name="channel" value="sms">
            <div class="whatsapp-form-grid">
                <div>
                    <label class="form-label" for="name">Nombre interno</label>
                    <input class="form-control" id="name" name="name" maxlength="120" required value="{{ old('name') }}">
                </div>
            </div>
            <div>
                <label class="form-label" for="body">Texto del mensaje</label>
                <textarea class="form-control" id="body" name="body" rows="4" maxlength="4096" required>{{ old('body') }}</textarea>
            </div>
            <p>Todos los mensajes guardados aquí son para SMS e incluyen al final el saldo, descuento y liquidación. El contenido de WhatsApp se administra en Meta.</p>
            <button class="lb-btn lb-btn-primary" type="submit">Guardar mensaje</button>
        </form>
    </section>

    <section class="dashboard-card whatsapp-form-card">
        <h3>Etiquetas del resumen SMS</h3>
        <form method="POST" action="{{ route('collections.messages.settings') }}" class="whatsapp-form">
            @csrf
            @method('PUT')
            <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
            <div class="whatsapp-form-grid">
                <div><label for="balance_label" class="form-label">Saldo pendiente</label><input class="form-control" id="balance_label" name="balance_label" value="{{ old('balance_label', $settings->balance_label) }}" maxlength="100" required></div>
                <div><label for="discount_label" class="form-label">Descuento</label><input class="form-control" id="discount_label" name="discount_label" value="{{ old('discount_label', $settings->discount_label) }}" maxlength="100" required></div>
                <div><label for="settlement_label" class="form-label">Saldo a liquidar</label><input class="form-control" id="settlement_label" name="settlement_label" value="{{ old('settlement_label', $settings->settlement_label) }}" maxlength="100" required></div>
            </div>
            <button class="lb-btn lb-btn-primary" type="submit">Guardar etiquetas</button>
        </form>
    </section>

    <section class="dashboard-card table-card">
        <h3>Mensajes guardados</h3>
        @forelse($messages as $message)
            <div class="dashboard-card whatsapp-form-card">
                <div class="card-header-row">
                    <strong>{{ $message->name }} — {{ $message->channel === 'sms' ? 'SMS / Cobranza' : 'WhatsApp / Meta' }}</strong>
                    @if($message->append_financial_summary)<span>Incluye resumen financiero</span>@endif
                </div>
                @if($message->channel === 'sms')
                <form method="POST" action="{{ route('collections.messages.update', ['savedMessage' => $message, 'company_id' => $activeCompany?->id]) }}" class="whatsapp-form">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="company_id" value="{{ $activeCompany?->id }}">
                    <input class="form-control" name="name" maxlength="120" required value="{{ $message->name }}" aria-label="Nombre del mensaje">
                    <textarea class="form-control" name="body" rows="3" maxlength="4096" required aria-label="Texto del mensaje">{{ $message->body }}</textarea>
                    @if($message->channel === 'sms')<p>El resumen financiero se adjunta automáticamente al SMS.</p>@endif
                    <div class="dashboard-actions">
                        <button class="lb-btn lb-btn-primary" type="submit">Actualizar</button>
                    </div>
                </form>
                @else
                    <p>Este texto guardado no se envía. Registra las plantillas aprobadas en <a href="{{ route('whatsapp.templates.index') }}">Plantillas Meta</a>.</p>
                @endif
                <div class="dashboard-actions">
                        <form method="POST" action="{{ route('collections.messages.destroy', ['savedMessage' => $message, 'company_id' => $activeCompany?->id]) }}" onsubmit="return confirm('¿Eliminar este mensaje guardado?')">
                            @csrf
                            @method('DELETE')
                            <button class="lb-btn lb-btn-danger" type="submit">Eliminar</button>
                        </form>
                </div>
            </div>
        @empty
            <p>Aún no hay mensajes guardados.</p>
        @endforelse
    </section>
</div>
@endsection
