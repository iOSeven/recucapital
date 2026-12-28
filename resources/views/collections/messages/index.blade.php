@extends('layouts.guest')

@section('content')
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">Cobranza inteligente</span>
            <h1>Administración de mensajes</h1>
            <p>Guarda plantillas por canal. Los mensajes de cobranza y los datos financieros se limitan a SMS.</p>
        </div>
        <div class="dashboard-actions">
            <a class="lb-btn lb-btn-outline" href="{{ route('collections.sms.create') }}">Enviar SMS</a>
            <a class="lb-btn lb-btn-outline" href="{{ route('whatsapp.messages.create') }}">WhatsApp informativo</a>
        </div>
    </div>

    @if(session('success')) <div class="lb-alert success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="lb-alert warning">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    <section class="dashboard-card whatsapp-form-card">
        <h3>Nuevo mensaje guardado</h3>
        <form method="POST" action="{{ route('collections.messages.store') }}" class="whatsapp-form">
            @csrf
            <div class="whatsapp-form-grid">
                <div>
                    <label class="form-label" for="name">Nombre interno</label>
                    <input class="form-control" id="name" name="name" maxlength="120" required value="{{ old('name') }}">
                </div>
                <div>
                    <label class="form-label" for="channel">Canal</label>
                    <select class="form-select" id="channel" name="channel" required>
                        <option value="sms" @selected(old('channel') === 'sms')>SMS - Cobranza</option>
                        <option value="whatsapp" @selected(old('channel') === 'whatsapp')>WhatsApp - Informativo</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="form-label" for="body">Texto del mensaje</label>
                <textarea class="form-control" id="body" name="body" rows="4" maxlength="4096" required>{{ old('body') }}</textarea>
            </div>
            <p id="financial-summary-note">Todos los mensajes guardados para SMS incluyen al final el saldo, descuento y liquidación. WhatsApp no admite ese resumen de cobranza.</p>
            <button class="lb-btn lb-btn-primary" type="submit">Guardar mensaje</button>
        </form>
    </section>

    <section class="dashboard-card whatsapp-form-card">
        <h3>Etiquetas del resumen SMS</h3>
        <form method="POST" action="{{ route('collections.messages.settings') }}" class="whatsapp-form">
            @csrf
            @method('PUT')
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
                    <strong>{{ $message->name }} — {{ $message->channel === 'sms' ? 'SMS / Cobranza' : 'WhatsApp / Informativo' }}</strong>
                    @if($message->append_financial_summary)<span>Incluye resumen financiero</span>@endif
                </div>
                <form method="POST" action="{{ route('collections.messages.update', $message) }}" class="whatsapp-form">
                    @csrf
                    @method('PUT')
                    <input class="form-control" name="name" maxlength="120" required value="{{ $message->name }}" aria-label="Nombre del mensaje">
                    <textarea class="form-control" name="body" rows="3" maxlength="4096" required aria-label="Texto del mensaje">{{ $message->body }}</textarea>
                    @if($message->channel === 'sms')<p>El resumen financiero se adjunta automáticamente al SMS.</p>@endif
                    <div class="dashboard-actions">
                        <button class="lb-btn lb-btn-primary" type="submit">Actualizar</button>
                    </div>
                </form>
                <div class="dashboard-actions">
                        <form method="POST" action="{{ route('collections.messages.destroy', $message) }}" onsubmit="return confirm('¿Eliminar este mensaje guardado?')">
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
<script>
document.addEventListener('DOMContentLoaded', () => {
    const channel = document.getElementById('channel');
    const note = document.getElementById('financial-summary-note');
    const syncChannel = () => {
        note.textContent = channel.value === 'sms'
            ? 'Todos los mensajes guardados para SMS incluyen al final el saldo, descuento y liquidación.'
            : 'WhatsApp no admite el resumen de cobranza; guarda solo mensajes informativos para este canal.';
    };
    channel.addEventListener('change', syncChannel);
    syncChannel();
});
</script>
@endsection
