<div class="whatsapp-template-parameter" data-parameter-row>
    <div data-param-name-wrap @if($format !== 'named') hidden @endif>
        <label class="form-label">Variable Meta (sin llaves)</label>
        <input class="form-control" data-param-name data-indexed-name="parameters[__INDEX__][name]" name="parameters[{{ $index }}][name]" value="{{ $parameter['name'] ?? '' }}" placeholder="nombre">
    </div>
    <div>
        <label class="form-label">Origen del valor</label>
        <select class="form-select" data-param-source data-indexed-name="parameters[__INDEX__][source]" name="parameters[{{ $index }}][source]" required>
            <option value="contact_name" @selected(($parameter['source'] ?? 'contact_name') === 'contact_name')>Nombre del contacto</option>
            <option value="contact_phone" @selected(($parameter['source'] ?? '') === 'contact_phone')>Teléfono del contacto</option>
            <option value="fixed" @selected(($parameter['source'] ?? '') === 'fixed')>Texto constante</option>
        </select>
    </div>
    <div data-param-value-wrap @if(($parameter['source'] ?? '') !== 'fixed') hidden @endif>
        <label class="form-label">Texto constante</label>
        <input class="form-control" data-param-value data-indexed-name="parameters[__INDEX__][value]" name="parameters[{{ $index }}][value]" value="{{ $parameter['value'] ?? '' }}" maxlength="1024">
    </div>
    <button type="button" class="lb-btn lb-btn-outline" data-remove-parameter>Quitar</button>
</div>
