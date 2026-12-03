@php
    $editing = $alerta !== null;
    $formErrors = $errors->getBag($editing ? 'editAlert' : 'createAlert');
    $hasErrors = $formErrors->any();
    $selectedCompanies = array_map('strval', array_filter(
        $hasErrors ? (array) old('empresa_ids', []) : ($alerta?->empresas->modelKeys() ?? []), 'is_scalar'
    ));
    $selectedUsers = array_map('strval', array_filter(
        $hasErrors ? (array) old('user_ids', []) : ($alerta?->usuariosDestinatarios->modelKeys() ?? []), 'is_scalar'
    ));
@endphp

@if($hasErrors)
    <div class="alert alert-danger" role="alert">
        <strong>Revisa los datos</strong>
        <ul class="mb-0 mt-1">
            @foreach($formErrors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row">
    <div class="col-lg-7">
        <div class="form-group">
            <label for="alertTitle">Título <span class="text-danger">*</span></label>
            <input class="form-control" id="alertTitle" name="titulo" maxlength="150" required value="{{ $hasErrors ? old('titulo') : $alerta?->titulo }}">
        </div>
        <div class="form-group">
            <label for="alertMessage">Texto del comunicado <span class="text-muted font-weight-normal">(opcional)</span></label>
            <textarea class="form-control" id="alertMessage" name="mensaje" rows="6" maxlength="10000">{{ $hasErrors ? old('mensaje') : $alerta?->mensaje }}</textarea>
        </div>
        <div class="row">
            <div class="col-md-6 form-group">
                <label for="alertCover">Imagen de portada @if(!$editing)<span class="text-danger">*</span>@endif</label>
                @if($editing)
                    <img class="d-block img-fluid rounded border mb-2" style="max-height:140px" src="{{ route('alertas-empresa.portada', $alerta, false) }}" alt="Portada actual">
                    <small class="d-block text-muted mb-1">Selecciona una imagen para reemplazar la portada actual.</small>
                @endif
                <input class="form-control-file" id="alertCover" name="portada" type="file" accept="image/jpeg,image/png,image/webp" @required(!$editing)>
                <small class="text-muted">JPG, PNG o WEBP. Máximo 10 MB.</small>
            </div>
            <div class="col-md-6 form-group">
                <label for="alertPdf">Documento PDF <span class="text-muted font-weight-normal">(opcional)</span></label>
                @if($alerta?->pdf_path)
                    <a class="d-block mb-2" href="{{ route('alertas-empresa.pdf', $alerta, false) }}" target="_blank" rel="noopener">Ver PDF actual</a>
                @endif
                <input class="form-control-file" id="alertPdf" name="pdf" type="file" accept="application/pdf">
                <small class="text-muted">Máximo 50 MB.</small>
                @if($alerta?->pdf_path)
                    <div class="form-check mt-2">
                        <input class="form-check-input" id="removeAlertPdf" name="quitar_pdf" type="checkbox" value="1" @checked($hasErrors && old('quitar_pdf'))>
                        <label class="form-check-label" for="removeAlertPdf">Quitar el PDF actual</label>
                    </div>
                @endif
            </div>
        </div>
        <div class="form-group">
            <label for="alertExpires">Mostrar hasta <span class="text-muted font-weight-normal">(opcional)</span></label>
            <input class="form-control" id="alertExpires" name="vence_at" type="datetime-local" @if($editing) step="1" @endif value="{{ $hasErrors ? old('vence_at') : $alerta?->vence_at?->format('Y-m-d\TH:i:s') }}">
        </div>
    </div>
    <div class="col-lg-5">
        @include('alertas_empresa.partials.recipient-selector', [
            'field' => 'empresa_ids',
            'label' => 'Perfiles de empresa',
            'searchPlaceholder' => 'Buscar empresa…',
            'recipients' => $empresas,
            'selectedIds' => $selectedCompanies,
            'isCompany' => true,
        ])
        @include('alertas_empresa.partials.recipient-selector', [
            'field' => 'user_ids',
            'label' => 'Usuarios sin empresa (correo)',
            'searchPlaceholder' => 'Buscar nombre o correo…',
            'recipients' => $usuariosSinEmpresa,
            'selectedIds' => $selectedUsers,
            'isCompany' => false,
        ])
        <small class="text-muted d-block">Selecciona al menos una empresa o un usuario.</small>
    </div>
</div>

@pushOnce('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[data-alert-recipient-selector]').forEach(selector => {
                const search = selector.querySelector('input[type="search"]');
                const options = Array.from(selector.querySelectorAll('[data-search]'));
                const checks = options.map(option => option.querySelector('input[type="checkbox"]'));
                const toggle = selector.querySelector('button');
                const counter = selector.querySelector('[data-selection-count]');
                const visibleChecks = () => checks.filter((check, index) => !options[index].hidden);
                const updateCount = () => {
                    counter.textContent = checks.filter(check => check.checked).length;
                    const visible = visibleChecks();
                    toggle.disabled = visible.length === 0;
                    toggle.textContent = visible.length && visible.every(check => check.checked)
                        ? 'Quitar selección'
                        : 'Seleccionar todos';
                };

                checks.forEach(check => check.addEventListener('change', updateCount));
                search.addEventListener('input', function () {
                    const term = search.value.trim().toLocaleLowerCase('es');
                    options.forEach(option => { option.hidden = !option.dataset.search.includes(term); });
                    updateCount();
                });
                toggle.addEventListener('click', function () {
                    const visible = visibleChecks();
                    const select = visible.some(check => !check.checked);
                    visible.forEach(check => { check.checked = select; });
                    updateCount();
                });
                updateCount();
            });
        });
    </script>
@endPushOnce
