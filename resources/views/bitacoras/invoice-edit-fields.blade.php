@php
    $invoiceTextFields = [
        'factura_nit_emisor' => ['NIT del emisor', 50],
        'factura_cuf' => ['CUF', 255],
        'factura_razon_social' => ['Razón social del emisor', 255],
        'factura_cliente' => ['Cliente', 255],
        'factura_direccion' => ['Dirección de la factura', 255],
    ];
    $qrData = $bitacora->qr_datos === null ? '' : json_encode(
        json_decode($bitacora->getRawOriginal('qr_datos')),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
@endphp

<section class="bitacora-form-section" aria-labelledby="bitacora-datos-factura-heading">
    <div class="bitacora-section-heading">
        <span class="bitacora-section-step">04</span>
        <h4 id="bitacora-datos-factura-heading">Datos de la factura y del QR</h4>
    </div>
    <div class="row">
        <div class="col-lg-4 col-md-6 form-group">
            <label for="factura_fecha_emision">Fecha de emisión</label>
            <input type="datetime-local" step="1" id="factura_fecha_emision" name="factura_fecha_emision"
                value="{{ old('factura_fecha_emision', $bitacora->factura_fecha_emision?->format('Y-m-d\TH:i:s')) }}"
                class="form-control @error('factura_fecha_emision') is-invalid @enderror">
            @error('factura_fecha_emision')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        @foreach ($invoiceTextFields as $field => [$label, $maxLength])
            <div class="col-lg-4 col-md-6 form-group">
                <label for="{{ $field }}">{{ $label }}</label>
                <input type="text" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $maxLength }}"
                    value="{{ old($field, $bitacora->{$field}) }}"
                    class="form-control @error($field) is-invalid @enderror">
                @error($field)
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        @endforeach
        <div class="col-12 form-group">
            <label for="qr_url">Enlace del QR</label>
            <input type="url" id="qr_url" name="qr_url" maxlength="255"
                value="{{ old('qr_url', $bitacora->qr_url) }}" class="form-control @error('qr_url') is-invalid @enderror">
            @error('qr_url')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-6 form-group">
            <label for="qr_texto">Texto del QR</label>
            <textarea id="qr_texto" name="qr_texto" rows="4"
                class="form-control @error('qr_texto') is-invalid @enderror">{{ old('qr_texto', $bitacora->qr_texto) }}</textarea>
            @error('qr_texto')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-md-6 form-group">
            <label for="qr_datos">Datos del QR (JSON)</label>
            <textarea id="qr_datos" name="qr_datos" rows="4" spellcheck="false"
                class="form-control @error('qr_datos') is-invalid @enderror">{{ old('qr_datos', $qrData) }}</textarea>
            @error('qr_datos')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </div>
</section>
