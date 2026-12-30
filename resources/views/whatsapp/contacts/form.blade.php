@extends('layouts.guest')

@section('content')
<div class="dashboard-page whatsapp-page">
    <div class="dashboard-header">
        <div>
            <span class="dashboard-badge">WhatsApp</span>
            <h1>{{ $title }}</h1>
            <p>Registra el consentimiento de forma explícita; el teléfono debe estar en formato internacional.</p>
        </div>
        <a href="{{ route('whatsapp.contacts.index') }}" class="lb-btn lb-btn-outline">
            <i class="bi bi-arrow-left"></i> Volver a contactos
        </a>
    </div>

    <section class="dashboard-card whatsapp-form-card">
        <form method="POST" action="{{ $formAction }}" class="whatsapp-form">
            @csrf
            @if($formMethod !== 'POST')
                @method($formMethod)
            @endif

            <div class="whatsapp-form-grid">
                <div>
                    <label for="company_id" class="form-label">Empresa de la cartera</label>
                    <select id="company_id" name="company_id" class="form-select" required>
                        <option value="">Selecciona una empresa</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" @selected(old('company_id', $contact->company_id ?: $activeCompany?->id) == $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                    @error('company_id') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="name" class="form-label">Nombre (opcional)</label>
                    <input id="name" name="name" value="{{ old('name', $contact->name) }}" class="form-control" maxlength="120">
                    @error('name') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="phone" class="form-label">Teléfono</label>
                    <input id="phone" name="phone" value="{{ old('phone', $contact->phone) }}" class="form-control" placeholder="+5215512345678" required autocomplete="tel">
                    <small class="form-text">Incluye +, código de país y número (E.164).</small>
                    @error('phone') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="monto" class="form-label">Monto (opcional)</label>
                    <input id="monto" name="monto" type="text" value="{{ old('monto', $contact->monto) }}" class="form-control">
                    @error('monto') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="pago_unico" class="form-label">Pago único (opcional)</label>
                    <input id="pago_unico" name="pago_unico" type="text" value="{{ old('pago_unico', $contact->pago_unico) }}" class="form-control" placeholder="120.00">
                    <small class="form-text">Importe decimal exacto, por ejemplo 120.00. Se usa en WhatsApp y SMS; no se calcula.</small>
                    @error('pago_unico') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label for="descuento" class="form-label">Descuento en porcentaje (opcional)</label>
                    <input id="descuento" name="descuento" type="text" value="{{ old('descuento', $contact->descuento) }}" class="form-control" placeholder="60%">
                    @error('descuento') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="whatsapp-consent-box">
                <p class="form-text">Las altas nuevas parten como aceptadas para ambos canales con origen "Sucursal". Confirma que exista autorización para cada canal; desmarca una opción para registrar su baja.</p>
                <input type="hidden" name="is_opted_in" value="0">
                <label class="whatsapp-check">
                    <input type="checkbox" name="is_opted_in" value="1" @checked(old('is_opted_in', $contact->is_opted_in))>
                    <span>Esta persona aceptó recibir comunicaciones por WhatsApp. Desmárcalo para registrar una baja y excluirla de futuros envíos.</span>
                </label>
                <div>
                    <label for="consent_source" class="form-label">Origen del consentimiento</label>
                    <input id="consent_source" name="consent_source" value="{{ old('consent_source', $contact->is_opted_in ? $contact->consent_source : '') }}" class="form-control" maxlength="255" placeholder="Ej. formulario web, consentimiento en sucursal">
                    @error('consent_source') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
                <input type="hidden" name="sms_is_opted_in" value="0">
                <label class="whatsapp-check">
                    <input type="checkbox" name="sms_is_opted_in" value="1" @checked(old('sms_is_opted_in', $contact->sms_is_opted_in))>
                    <span>Esta persona aceptó recibir comunicaciones por SMS.</span>
                </label>
                <div>
                    <label for="sms_consent_source" class="form-label">Origen del consentimiento SMS</label>
                    <input id="sms_consent_source" name="sms_consent_source" value="{{ old('sms_consent_source', $contact->sms_consent_source) }}" class="form-control" maxlength="255" placeholder="Ej. formulario web, consentimiento en sucursal">
                    @error('sms_consent_source') <div class="whatsapp-error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="whatsapp-form-actions">
                <button class="lb-btn lb-btn-primary" type="submit">Guardar contacto</button>
                <a href="{{ route('whatsapp.contacts.index') }}" class="lb-btn lb-btn-outline">Cancelar</a>
            </div>
        </form>
    </section>
</div>
@endsection
