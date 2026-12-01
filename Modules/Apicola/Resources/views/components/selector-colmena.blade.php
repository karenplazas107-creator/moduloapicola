{{-- Apiario y colmena: primero se elige el apiario y luego una de sus colmenas (igual que en
     Alimentación, pero aquí cada registro es de una sola colmena). El código elegido queda en el
     campo oculto con el id recibido; el comportamiento está en layout.js.
     Parámetros: $id, $colmenas --}}
<div class="ap-form-field" style="margin-bottom: 0.9rem;">
    <label class="ap-field-label" for="{{ $id }}Apiario">APIARIO</label>
    <select id="{{ $id }}Apiario" class="ap-field-input" required onchange="alCambiarApiarioColmena('{{ $id }}')" style="width: 100%; padding: 10px 14px; border-radius: 10px; border: 1px solid #cbd5e1; font-size: 0.90rem; color: #0f172a; background: #ffffff;">
        <option value="" disabled selected>Selecciona el apiario...</option>
        @foreach($colmenas->map(fn ($c) => $c->apiario_name ?: 'Sin apiario')->unique()->sort() as $apiario)
            <option value="{{ $apiario }}">{{ $apiario }}</option>
        @endforeach
    </select>
</div>

<div class="ap-form-field" style="margin-bottom: 0.9rem;">
    <span class="ap-field-label">COLMENA</span>
    <input type="hidden" id="{{ $id }}" value="">
    <div class="ap-colmenas-box" id="{{ $id }}Caja">
        <p class="ap-colmenas-nota" id="{{ $id }}Nota">Elige primero el apiario para ver sus colmenas.</p>
        @foreach($colmenas as $colm)
            @php $bloqueo = $colm->motivoNoRegistrable(); @endphp
            <label class="ap-checkbox-card {{ $bloqueo ? 'is-disabled' : '' }}" data-apiario="{{ $colm->apiario_name ?: 'Sin apiario' }}" data-bloqueada="{{ $bloqueo ? 1 : 0 }}" title="{{ $bloqueo ?: $colm->apiario_name }}" style="display: none;">
                <input type="radio" name="{{ $id }}Opcion" value="{{ $colm->code }}" {{ $bloqueo ? 'disabled' : '' }} onchange="alElegirColmena('{{ $id }}', this.value)">
                <span>{{ $colm->code }}{{ $colm->status === 'Inactiva' ? ' (Inactiva)' : ($bloqueo ? ' (apiario desactivado)' : '') }}</span>
            </label>
        @endforeach
    </div>
</div>
