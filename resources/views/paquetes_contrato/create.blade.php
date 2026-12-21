@extends('adminlte::page')
@section('title', 'Nuevo Contrato')
@section('template_title')
    Nuevo Contrato
@endsection

@section('content')
<section class="content container-fluid pt-3">
    <style>
        .contrato-wrap {
            background: #f5f7fb;
            border-radius: 16px;
            padding: 12px;
        }
        .contrato-card {
            border: 0;
            border-radius: 16px;
            box-shadow: 0 10px 24px rgba(0, 0, 0, .08);
            overflow: hidden;
        }
        .contrato-header {
            background: linear-gradient(90deg, #20539A, #20539A);
            color: #fff;
            padding: 16px 18px;
        }
        .section-block {
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 14px;
            margin-bottom: 14px;
            background: #fff;
        }
        .section-block:hover {
            box-shadow: 0 6px 14px rgba(0,0,0,.05);
        }
        .section-title {
            color: #20539A;
            font-weight: 800;
            font-size: 13px;
            letter-spacing: .03em;
            margin-bottom: 10px;
            text-transform: uppercase;
        }
        .hint-text {
            color: #6b7280;
            font-size: 12px;
            margin-bottom: 0;
        }
        .required-star {
            color: #dc3545;
            margin-left: 3px;
        }
        .top-actions {
            gap: 8px;
            display: flex;
            flex-wrap: wrap;
        }
        .btn-guardar-frecuente {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
            font-weight: 700;
        }
        .btn-guardar-frecuente:hover {
            background: #115e59;
            border-color: #115e59;
            color: #fff;
        }
        .origin-input {
            background: #eef2ff;
            border-color: #c7d2fe;
            color: #1e3a8a;
            font-weight: 700;
        }
        .origin-help {
            font-size: 12px;
            color: #64748b;
            margin-top: 4px;
        }
        .creando-paquete-overlay {
            position: fixed;
            inset: 0;
            z-index: 10000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(15, 23, 42, .78);
            backdrop-filter: blur(3px);
        }
        .creando-paquete-overlay.is-visible {
            display: flex;
        }
        .creando-paquete-card {
            width: min(440px, 100%);
            padding: 32px 26px;
            border-radius: 18px;
            background: #fff;
            text-align: center;
            box-shadow: 0 24px 60px rgba(0, 0, 0, .28);
        }
        .creando-paquete-spinner {
            width: 54px;
            height: 54px;
            margin: 0 auto 20px;
            border: 5px solid #dbeafe;
            border-top-color: #20539A;
            border-radius: 50%;
            animation: creando-paquete-spin .8s linear infinite;
        }
        .creando-paquete-card h5 {
            color: #173b70;
            font-size: 21px;
            font-weight: 800;
        }
        .creando-paquete-card p {
            color: #64748b;
            margin-bottom: 0;
        }
        .creando-paquete-error {
            display: none;
            margin-top: 18px;
        }
        .creando-paquete-overlay.has-error .creando-paquete-spinner {
            display: none;
        }
        .creando-paquete-overlay.has-error .creando-paquete-error {
            display: block;
        }
        @keyframes creando-paquete-spin {
            to { transform: rotate(360deg); }
        }
        .frecuente-wrap {
            position: relative;
        }
        .frecuente-dropdown {
            position: absolute;
            z-index: 50;
            width: 100%;
            max-height: 220px;
            overflow-y: auto;
            background: #fff;
            border: 1px solid #ced4da;
            border-top: 0;
            border-radius: 0 0 8px 8px;
            box-shadow: 0 8px 16px rgba(0,0,0,.08);
            display: none;
        }
        .frecuente-item {
            display: block;
            width: 100%;
            text-align: left;
            border: 0;
            background: #fff;
            padding: 8px 10px;
            border-bottom: 1px solid #f1f1f1;
            cursor: pointer;
        }
        .frecuente-item:hover {
            background: #f8f9fa;
        }
        .frecuente-item small {
            color: #6b7280;
        }
        .envio-selector-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
        }
        .envio-selector-copy {
            max-width: 760px;
        }
        .envio-selector-copy h6 {
            margin: 0 0 6px;
            color: #0f172a;
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -.02em;
        }
        .envio-selector-copy p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
        }
        .envio-selector-badge {
            background: #e0ecff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            border-radius: 999px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }
        .envio-tipo-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
        }
        .envio-tipo-option {
            --envio-color: #1d4ed8;
            --envio-border: #93c5fd;
            --envio-bg: #eff6ff;
            --envio-soft: #dbeafe;
            --envio-rgb: 29, 78, 216;
            display: block;
            margin: 0;
            cursor: pointer;
        }
        .envio-tipo-option--periurbano {
            --envio-color: #047857;
            --envio-border: #6ee7b7;
            --envio-bg: #ecfdf5;
            --envio-soft: #d1fae5;
            --envio-rgb: 4, 120, 87;
        }
        .envio-tipo-option--provincial {
            --envio-color: #c2410c;
            --envio-border: #fdba74;
            --envio-bg: #fff7ed;
            --envio-soft: #ffedd5;
            --envio-rgb: 194, 65, 12;
        }
        .envio-tipo-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }
        .envio-tipo-card {
            display: block;
            position: relative;
            min-height: 168px;
            border: 1px solid var(--envio-border);
            border-top: 4px solid var(--envio-color);
            border-radius: 18px;
            padding: 18px;
            background: linear-gradient(180deg, #ffffff 0%, var(--envio-bg) 100%);
            cursor: pointer;
            transition: all .2s ease;
            overflow: hidden;
        }
        .envio-tipo-card::before {
            content: "";
            position: absolute;
            inset: 0;
            background:
                radial-gradient(circle at top right, rgba(var(--envio-rgb), .12), transparent 34%),
                linear-gradient(135deg, rgba(255,255,255,.75), rgba(255,255,255,0));
            pointer-events: none;
        }
        .envio-tipo-top {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }
        .envio-tipo-icon {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--envio-soft);
            color: var(--envio-color);
            font-size: 18px;
            font-weight: 800;
            box-shadow: inset 0 0 0 1px rgba(var(--envio-rgb), .12);
        }
        .envio-tipo-check {
            width: 24px;
            height: 24px;
            border-radius: 999px;
            border: 2px solid var(--envio-border);
            background: #fff;
            transition: all .2s ease;
        }
        .envio-tipo-card strong {
            position: relative;
            z-index: 1;
            display: block;
            color: var(--envio-color);
            margin-bottom: 8px;
            font-size: 21px;
            line-height: 1.1;
        }
        .envio-tipo-card small {
            position: relative;
            z-index: 1;
            display: block;
            color: #475569;
            font-size: 14px;
            line-height: 1.5;
            margin-bottom: 16px;
        }
        .envio-tipo-note {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 10px;
            border-radius: 999px;
            background: var(--envio-soft);
            color: var(--envio-color);
            font-size: 12px;
            font-weight: 700;
        }
        .envio-tipo-option input[type="radio"]:checked + .envio-tipo-card {
            border-color: var(--envio-color);
            background: linear-gradient(180deg, var(--envio-bg) 0%, var(--envio-soft) 100%);
            box-shadow: 0 0 0 2px var(--envio-color), 0 18px 34px rgba(var(--envio-rgb), .16);
            transform: translateY(-2px);
        }
        .envio-tipo-option input[type="radio"]:checked + .envio-tipo-card .envio-tipo-check {
            border-color: var(--envio-color);
            background: var(--envio-color);
            box-shadow: inset 0 0 0 5px #ffffff;
        }
        .envio-tipo-option:hover .envio-tipo-card {
            border-color: var(--envio-color);
            box-shadow: 0 12px 24px rgba(15, 23, 42, .08);
            transform: translateY(-1px);
        }
        .envio-tipo-option input[type="radio"]:focus-visible + .envio-tipo-card {
            outline: 3px solid var(--envio-color);
            outline-offset: 4px;
        }
        #resumenEnvioCopias dd {
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }
        @media (max-width: 991.98px) {
            .envio-tipo-grid {
                grid-template-columns: 1fr;
            }
            .envio-selector-head {
                flex-direction: column;
            }
            .envio-selector-copy h6 {
                font-size: 21px;
            }
        }
    </style>

    @if (session()->has('error'))
        <div class="alert alert-danger">
            <p class="mb-0">{{ session('error') }}</p>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0 pl-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="contrato-wrap">
        <div class="card contrato-card">
            <div class="contrato-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1">Crear contrato</h5>
                    <p class="hint-text mb-0" style="color:#dbe2ff;">Formulario simplificado para uso rapido</p>
                </div>
                <div class="top-actions">
                    <a href="{{ asset('videos/empresa-presentacion.mp4') }}" target="_blank" rel="noopener noreferrer" class="btn btn-warning btn-sm">
                        <i class="fas fa-play-circle mr-1" aria-hidden="true"></i> Ver video tutorial
                    </a>
                    <a href="{{ route('paquetes-contrato.index', [], false) }}" class="btn btn-light btn-sm">Volver</a>
                </div>
            </div>

            <div class="card-body">
                <form method="POST" action="{{ route('paquetes-contrato.store', [], false) }}" id="formContratoCreate">
                    @csrf
                    <input type="hidden" name="numero_copias" id="numeroCopiasInput" value="{{ old('numero_copias', 1) }}">

                    <div id="envioFrecuenteStatus" class="alert d-none mb-3" role="alert"></div>

                    <div class="section-block">
                        <div class="section-title">Tipo de envio</div>
                        <div class="envio-selector-head">
                            <div class="envio-selector-copy">
                                <h6>Elige primero como se movera el envio</h6>
                                <p>Selecciona una modalidad para que el sistema te muestre solo los campos necesarios y evites confusiones al registrar el contrato.</p>
                            </div>
                            <div class="envio-selector-badge">Paso 1 de 3</div>
                        </div>
                        <div class="form-group">
                            <label>Tipo de envio<span class="required-star">*</span></label>
                            <div class="envio-tipo-grid">
                                <label class="envio-tipo-option envio-tipo-option--periurbano mb-0">
                                    <input type="radio" name="tipo_envio" value="periurbano" {{ old('tipo_envio') === 'periurbano' ? 'checked' : '' }} required>
                                    <span class="envio-tipo-card">
                                        <span class="envio-tipo-top">
                                            <span class="envio-tipo-icon">P</span>
                                            <span class="envio-tipo-check"></span>
                                        </span>
                                        <strong>PERIURBANO</strong>
                                        <small>Bloquea departamento y usa el mismo origen.</small>
                                        <span class="envio-tipo-note">Misma ciudad de origen</span>
                                    </span>
                                </label>
                                <label class="envio-tipo-option envio-tipo-option--departamental mb-0">
                                    <input type="radio" name="tipo_envio" value="departamental" {{ old('tipo_envio') === 'departamental' ? 'checked' : '' }}>
                                    <span class="envio-tipo-card">
                                        <span class="envio-tipo-top">
                                            <span class="envio-tipo-icon">D</span>
                                            <span class="envio-tipo-check"></span>
                                        </span>
                                        <strong>ENVIO DEPARTAMENTAL</strong>
                                        <small>Muestra todo excepto provincia.</small>
                                        <span class="envio-tipo-note">Solo departamento destino</span>
                                    </span>
                                </label>
                                <label class="envio-tipo-option envio-tipo-option--provincial mb-0">
                                    <input type="radio" name="tipo_envio" value="provincial" {{ old('tipo_envio') === 'provincial' ? 'checked' : '' }}>
                                    <span class="envio-tipo-card">
                                        <span class="envio-tipo-top">
                                            <span class="envio-tipo-icon">R</span>
                                            <span class="envio-tipo-check"></span>
                                        </span>
                                        <strong>PROVINCIAL</strong>
                                        <small>Muestra departamento, direccion y provincia.</small>
                                        <span class="envio-tipo-note">Incluye provincia destino</span>
                                    </span>
                                </label>
                            </div>
                            <small class="form-text text-muted">
                                Al seleccionar una opcion se habilitara automaticamente el resto del formulario.
                            </small>
                        </div>
                    </div>

                    <div id="formFieldsBlock" style="display:none;">
                    <div class="section-block">
                        <div class="section-title">Remitente</div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Origen (autollenado y bloqueado)</label>
                                    <input type="text" class="form-control origin-input" value="{{ $origen }}" readonly>
                                    <div class="origin-help">Este dato se toma del origen o departamento del usuario logueado.</div>
                                </div>
                            </div>
                            @if(!empty($provinciaOrigen))
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Provincia origen</label>
                                        <input type="text" class="form-control origin-input" value="{{ $provinciaOrigen }}" readonly>
                                        <div class="origin-help">Este dato se toma de la provincia origen del usuario logueado.</div>
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Nombre remitente<span class="required-star">*</span></label>
                                    <div class="frecuente-wrap">
                                        <input
                                            type="text"
                                            name="nombre_r"
                                            id="nombreRemitenteInput"
                                            class="form-control"
                                            value="{{ old('nombre_r') }}"
                                            autocomplete="off"
                                        >
                                        <div id="frecuentesDropdown" class="frecuente-dropdown"></div>
                                    </div>
                                    <small class="form-text text-muted">
                                        Escribe el nombre del remitente para ver envios frecuentes guardados.
                                    </small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Telefono remitente<span class="required-star">*</span></label>
                                    <input type="text" name="telefono_r" class="form-control" value="{{ old('telefono_r') }}">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group mb-md-0">
                                    <label>Contenido<span class="required-star">*</span></label>
                                    <textarea name="contenido" rows="2" class="form-control">{{ old('contenido') }}</textarea>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group mb-0">
                                    <label>Direccion remitente<span class="required-star">*</span></label>
                                    <input type="text" name="direccion_r" class="form-control" value="{{ old('direccion_r') }}">
                                </div>
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-md-6">
                                <div class="form-group mb-md-0">
                                    <label>Cantidad<span class="required-star">*</span></label>
                                    <input type="number" name="cantidad" class="form-control" value="{{ old('cantidad') }}" min="1" step="1">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group mb-0">
                                    <label>Peso (opcional)</label>
                                    <input type="number" name="peso" class="form-control" value="{{ old('peso') }}" min="0" step="0.001" placeholder="0.000">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="section-block">
                        <div class="section-title">Destinatario</div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Nombre destinatario<span class="required-star">*</span></label>
                                    <input type="text" name="nombre_d" class="form-control" value="{{ old('nombre_d') }}">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Telefono destinatario<span class="required-star">*</span></label>
                                    <input type="text" name="telefono_d" class="form-control" value="{{ old('telefono_d') }}">
                                </div>
                            </div>
                        </div>
                        <div id="destinoFieldsBlock">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Destino (departamento)<span class="required-star">*</span></label>
                                    <select name="destino" id="destinoSelect" class="form-control">
                                        <option value="">Seleccione...</option>
                                        @foreach($departamentos as $dep)
                                            <option value="{{ $dep }}" {{ old('destino') === $dep ? 'selected' : '' }}>
                                                {{ $dep }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <input type="hidden" id="destinoLockedInput" value="">
                                </div>
                            </div>
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label>Direccion destinatario<span class="required-star">*</span></label>
                                    <textarea name="direccion" id="direccionInput" class="form-control" rows="3"
                                        placeholder="Escribe la direccion completa del destinatario...">{{ old('direccion') }}</textarea>
                                </div>
                            </div>
                        </div>
                        <div class="row" id="provinciaRow">
                            <div class="col-md-4">
                                <div class="form-group mb-0">
                                    <label for="provinciaInput">Provincia<span class="required-star">*</span></label>
                                    <input type="text" name="provincia" id="provinciaInput" class="form-control" value="{{ old('provincia') }}">
                                </div>
                            </div>
                            <div class="col-md-8">
                                <div class="alert alert-warning mb-0" role="alert">
                                    Toda documentacion o envio sera verificado y certificado por Correos de Bolivia.
                                </div>
                            </div>
                        </div>
                        </div>
                    </div>
                    @if ($servicioIdaVueltaHabilitado ?? false)
                    <div class="section-block">
                        <div class="section-title">Servicio adicional</div>
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="idaVueltaInput" name="ida_vuelta" value="1" {{ old('ida_vuelta') ? 'checked' : '' }}>
                            <label class="custom-control-label font-weight-bold" for="idaVueltaInput">SERVICIO IDA Y VUELTA</label>
                        </div>
                        <small class="form-text text-muted">Crea también una segunda guía de regreso, invirtiendo origen, destino, remitente y destinatario.</small>
                    </div>
                    @endif
                    </div>

                    <div class="top-actions" id="formActionsBlock" style="display:none;">
                        @if ($canContratoCreateFrecuente ?? false)
                        <button type="button" class="btn btn-guardar-frecuente" id="btnGuardarFrecuente">
                            Guardar envio frecuente
                        </button>
                        @endif
                        @if ($canContratoCreateSubmit ?? false)
                        <button type="submit" class="btn btn-primary">
                            Solicitar envío
                        </button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<div id="creandoPaqueteOverlay" class="creando-paquete-overlay" role="dialog" aria-modal="true" aria-labelledby="creandoPaqueteTitulo" aria-live="assertive">
    <div class="creando-paquete-card">
        <div class="creando-paquete-spinner" aria-hidden="true"></div>
        <h5 id="creandoPaqueteTitulo">Creando el paquete, espere por favor...</h5>
        <p id="creandoPaqueteMensaje">Estamos guardando y verificando el paquete en la base de datos. No cierres esta ventana.</p>
        <div class="creando-paquete-error">
            <button type="button" class="btn btn-primary" id="cerrarCreandoPaqueteBtn">Volver al formulario</button>
        </div>
    </div>
</div>

<div class="modal fade" id="envioFrecuenteSavedModal" tabindex="-1" role="dialog" aria-labelledby="envioFrecuenteSavedModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="envioFrecuenteSavedModalLabel">Envio frecuente guardado</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                Envio frecuente guardado correctamente.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-success" data-dismiss="modal">Aceptar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="copiasGuiaModal" tabindex="-1" role="dialog" aria-labelledby="copiasGuiaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="copiasGuiaModalLabel">Confirmar datos del envío y copias</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="idaVueltaModalAviso" class="alert alert-warning border border-warning shadow-sm d-none" role="status" aria-live="polite" hidden>
                    <div class="h5 font-weight-bold mb-2">SERVICIO IDA Y VUELTA ACTIVADO</div>
                    <div class="font-weight-bold mb-2">Se generarán 2 guías en esta solicitud:</div>
                    <div class="mb-1"><span class="badge badge-primary mr-2">GUÍA 1 · IDA</span><span id="rutaGuiaIdaTexto"></span></div>
                    <div><span class="badge badge-dark mr-2">GUÍA 2 · VUELTA</span><span id="rutaGuiaVueltaTexto"></span></div>
                </div>
                <div id="tipoEnvioCopiasAviso" class="alert" role="status">
                    Usted está enviando un envío <strong id="tipoEnvioCopiasTexto"></strong>.
                </div>
                <p class="text-muted">Revise los datos y el número de copias antes de confirmar su solicitud.</p>
                <div id="resumenEnvioCopias"></div>
                <div class="form-group mb-0">
                    <label for="numeroCopiasModalSelect">Cuantas copias quieres imprimir?</label>
                    <select id="numeroCopiasModalSelect" class="form-control">
                        @for($i = 1; $i <= 3; $i++)
                            <option value="{{ $i }}" {{ (int) old('numero_copias', 1) === $i ? 'selected' : '' }}>
                                {{ $i }} {{ $i === 1 ? 'copia' : 'copias' }}
                            </option>
                        @endfor
                    </select>
                    <small class="form-text text-muted">Puedes elegir hasta un maximo de 3 copias.</small>
                    <p id="resumenNumeroCopias" class="font-weight-bold mt-3 mb-0" aria-live="polite"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Volver a editar</button>
                <button type="button" class="btn btn-primary" id="confirmarCopiasGuiaBtn">Confirmar y solicitar envío</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('js')
<script>
    (function () {
        const form = document.getElementById('formContratoCreate');
        if (!form) return;

        const buscarEnviosFrecuentesUrl = @json($buscarEnviosFrecuentesUrl);
        const guardarEnvioFrecuenteUrl = @json($guardarEnvioFrecuenteUrl);
        const csrfToken = form.querySelector('input[name="_token"]')?.value || '';
        const statusBox = document.getElementById('envioFrecuenteStatus');
        const savedModal = document.getElementById('envioFrecuenteSavedModal');
        const copiasGuiaModal = document.getElementById('copiasGuiaModal');
        const tipoEnvioCopiasAviso = document.getElementById('tipoEnvioCopiasAviso');
        const tipoEnvioCopiasTexto = document.getElementById('tipoEnvioCopiasTexto');
        const resumenEnvioCopias = document.getElementById('resumenEnvioCopias');
        const resumenNumeroCopias = document.getElementById('resumenNumeroCopias');
        const idaVueltaInput = document.getElementById('idaVueltaInput');
        const idaVueltaModalAviso = document.getElementById('idaVueltaModalAviso');
        const rutaGuiaIdaTexto = document.getElementById('rutaGuiaIdaTexto');
        const rutaGuiaVueltaTexto = document.getElementById('rutaGuiaVueltaTexto');
        const numeroCopiasInput = document.getElementById('numeroCopiasInput');
        const numeroCopiasModalSelect = document.getElementById('numeroCopiasModalSelect');
        const confirmarCopiasGuiaBtn = document.getElementById('confirmarCopiasGuiaBtn');
        const creandoPaqueteOverlay = document.getElementById('creandoPaqueteOverlay');
        const creandoPaqueteTitulo = document.getElementById('creandoPaqueteTitulo');
        const creandoPaqueteMensaje = document.getElementById('creandoPaqueteMensaje');
        const cerrarCreandoPaqueteBtn = document.getElementById('cerrarCreandoPaqueteBtn');
        const saveBtn = document.getElementById('btnGuardarFrecuente');
        const remitenteInput = document.getElementById('nombreRemitenteInput');
        const dropdown = document.getElementById('frecuentesDropdown');
        const tipoEnvioInputs = Array.from(form.querySelectorAll('input[name="tipo_envio"]'));
        const formFieldsBlock = document.getElementById('formFieldsBlock');
        const formActionsBlock = document.getElementById('formActionsBlock');
        const destinoFieldsBlock = document.getElementById('destinoFieldsBlock');
        const destinoSelect = document.getElementById('destinoSelect');
        const destinoLockedInput = document.getElementById('destinoLockedInput');
        const direccionInput = document.getElementById('direccionInput');
        const provinciaRow = document.getElementById('provinciaRow');
        const provinciaInput = document.getElementById('provinciaInput');
        const origenValue = @json($origen);
        const provinciaOrigenValue = @json($provinciaOrigen ?? '');
        const requiredFieldNames = [
            'nombre_r',
            'telefono_r',
            'contenido',
            'direccion_r',
            'cantidad',
            'nombre_d',
            'telefono_d',
        ];
        const fields = [
            'tipo_envio',
            'nombre_r',
            'telefono_r',
            'contenido',
            'direccion_r',
            'cantidad',
            'peso',
            'nombre_d',
            'telefono_d',
            'destino',
            'direccion',
            'provincia'
        ];
        let enviandoContrato = false;
        let frecuentesSearchRequest = 0;
        let frecuentesSearchController = null;

        const mostrarCreandoPaquete = () => {
            if (!creandoPaqueteOverlay) return;
            creandoPaqueteOverlay.classList.remove('has-error');
            creandoPaqueteOverlay.classList.add('is-visible');
            creandoPaqueteTitulo.textContent = 'Creando el paquete, espere por favor...';
            creandoPaqueteMensaje.textContent = 'Estamos guardando y verificando el paquete en la base de datos. No cierres esta ventana.';
        };

        const mostrarErrorCreacion = (message) => {
            if (!creandoPaqueteOverlay) {
                setStatus(message, 'danger');
                return;
            }
            creandoPaqueteOverlay.classList.add('is-visible', 'has-error');
            creandoPaqueteTitulo.textContent = 'El paquete no fue confirmado';
            creandoPaqueteMensaje.textContent = message;
        };

        const enviarContrato = async () => {
            if (enviandoContrato) return;

            enviandoContrato = true;
            mostrarCreandoPaquete();
            let mensajeError = 'No se pudo conectar con el servidor. Verifique su conexión e intente nuevamente.';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const contentType = response.headers.get('content-type') || '';
                const payload = contentType.includes('application/json') ? await response.json() : null;

                if (!response.ok || payload?.persisted !== true || !payload?.contrato_id || !payload?.redirect_url) {
                    const validationErrors = payload?.errors
                        ? Object.values(payload.errors).flat().join(' ')
                        : '';
                    const mensajesPorEstado = {
                        401: 'Debe iniciar sesión nuevamente para solicitar el envío.',
                        403: 'No tiene permiso para solicitar este envío.',
                        404: 'No se encontró el servicio para solicitar el envío. Actualice la página.',
                        419: 'Su sesión ha vencido. Actualice la página e inicie sesión nuevamente.',
                        429: 'Se realizaron demasiadas solicitudes. Espere un momento e intente nuevamente.',
                    };
                    mensajeError = mensajesPorEstado[response.status]
                        || validationErrors
                        || ([409, 422].includes(response.status) ? payload?.message : '')
                        || 'No se pudo confirmar el envío. Revise los datos e intente nuevamente.';
                    throw new Error(mensajeError);
                }

                creandoPaqueteTitulo.textContent = 'Paquete creado correctamente';
                creandoPaqueteMensaje.textContent = `Confirmado en la base de datos con el codigo ${payload.codigo}. Preparando la guia...`;
                if (Array.isArray(payload.codigos) && payload.codigos.length > 1) {
                    creandoPaqueteMensaje.textContent = "Confirmadas las guias " + payload.codigos.join(" y ") + ". Preparando ambas guias...";
                }
                window.location.assign(payload.redirect_url);
            } catch (error) {
                console.error(error);
                enviandoContrato = false;
                form.dataset.copiasConfirmed = '0';
                mostrarErrorCreacion(mensajeError);
            }
        };

        const setStatus = (message, type) => {
            if (!statusBox) return;
            statusBox.className = `alert alert-${type}`;
            statusBox.textContent = message;
            statusBox.classList.remove('d-none');
            setTimeout(() => {
                statusBox.classList.add('d-none');
            }, 2500);
        };
        const showSavedModal = () => {
            if (!savedModal || typeof window.jQuery === 'undefined') {
                setStatus('Envio frecuente guardado correctamente.', 'success');
                return;
            }

            window.jQuery(savedModal).modal('show');
        };

        const getField = (name) => form.querySelector(`[name="${name}"]`);
        const getTipoEnvio = () => {
            const selected = form.querySelector('input[name="tipo_envio"]:checked');
            return selected ? selected.value : '';
        };
        const setTipoEnvio = (value) => {
            tipoEnvioInputs.forEach((input) => {
                input.checked = input.value === value;
            });
        };
        const syncDestinoLockedState = (isLocked) => {
            if (!destinoSelect || !destinoLockedInput) return;

            if (isLocked) {
                destinoLockedInput.name = 'destino';
                destinoLockedInput.value = String(destinoSelect.value || '').trim();
                destinoSelect.name = 'destino_visible';
                destinoSelect.style.pointerEvents = 'none';
                destinoSelect.tabIndex = -1;
                destinoSelect.classList.add('bg-light');
                return;
            }

            destinoLockedInput.name = '';
            destinoLockedInput.value = '';
            destinoSelect.name = 'destino';
            destinoSelect.style.pointerEvents = '';
            destinoSelect.tabIndex = 0;
            destinoSelect.classList.remove('bg-light');
        };
        const setFieldsRequired = (enabled) => {
            requiredFieldNames.forEach((name) => {
                const input = getField(name);
                if (!input) return;
                input.required = enabled;
            });
        };
        const applyTipoEnvio = (tipoEnvio) => {
            const mode = String(tipoEnvio || '').trim().toLowerCase();
            const hasSelection = mode !== '';
            const isPeriurbano = mode === 'periurbano';
            const isProvincial = mode === 'provincial';

            if (formFieldsBlock) {
                formFieldsBlock.style.display = hasSelection ? '' : 'none';
            }
            if (formActionsBlock) {
                formActionsBlock.style.display = hasSelection ? '' : 'none';
            }

            if (destinoFieldsBlock) {
                destinoFieldsBlock.style.display = hasSelection ? '' : 'none';
            }

            if (!hasSelection) {
                setFieldsRequired(false);
                if (destinoSelect) {
                    destinoSelect.required = false;
                }
                if (direccionInput) {
                    direccionInput.required = false;
                }
                if (provinciaInput) {
                    provinciaInput.required = false;
                }
                if (provinciaRow) {
                    provinciaRow.style.display = 'none';
                }
                syncDestinoLockedState(false);
                return;
            }

            setFieldsRequired(true);
            if (destinoSelect) {
                destinoSelect.required = true;
            }
            if (direccionInput) {
                direccionInput.required = true;
            }

            if (isPeriurbano) {
                if (destinoSelect) {
                    destinoSelect.value = origenValue;
                }
                syncDestinoLockedState(true);
            } else {
                syncDestinoLockedState(false);
            }

            if (provinciaRow) {
                provinciaRow.style.display = isProvincial ? '' : 'none';
            }
            if (provinciaInput) {
                provinciaInput.required = isProvincial;
                if (!isProvincial) {
                    provinciaInput.value = '';
                }
            }
        };
        const escapeHtml = (value) => String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
        const getFieldValue = (name) => {
            if (name === 'tipo_envio') {
                return getTipoEnvio();
            }

            const input = getField(name);
            return input ? input.value : '';
        };

        const setFieldValue = (name, value) => {
            if (name === 'tipo_envio') {
                setTipoEnvio(value || '');
                applyTipoEnvio(value || '');
                return;
            }

            const input = getField(name);
            if (!input) return;
            input.value = value || '';
        };

        const fillForm = (item) => {
            fields.forEach((name) => {
                setFieldValue(name, item[name] || '');
            });
        };

        const hideDropdown = () => {
            frecuentesSearchRequest += 1;
            frecuentesSearchController?.abort();
            if (!dropdown) return;
            dropdown.innerHTML = '';
            dropdown.style.display = 'none';
        };

        const renderSuggestions = (frecuentes) => {
            if (!dropdown || !remitenteInput) return;
            if (!Array.isArray(frecuentes) || frecuentes.length === 0) {
                hideDropdown();
                return;
            }

            dropdown.innerHTML = frecuentes.map((item, index) => `
                <button type="button" class="frecuente-item" data-index="${index}">
                    <div><strong>${escapeHtml(item.nombre_r || '-')}</strong></div>
                    <small>Destinatario: ${escapeHtml(item.nombre_d || '-')}</small>
                    <small>Direccion destinatario: ${escapeHtml(item.direccion || '-')}</small>
                </button>
            `).join('');

            dropdown.style.display = 'block';

            const buttons = dropdown.querySelectorAll('.frecuente-item');
            buttons.forEach((button) => {
                button.addEventListener('click', () => {
                    const idx = Number(button.getAttribute('data-index'));
                    const selected = frecuentes[idx];
                    if (!selected) return;
                    fillForm(selected);
                    hideDropdown();
                    setStatus('Envio frecuente cargado.', 'info');
                });
            });
        };

        const showSuggestions = async (query) => {
            if (!dropdown || !remitenteInput) return;
            const tipoEnvio = getTipoEnvio();
            const term = String(query || '').trim();
            if (!tipoEnvio || term.length === 0) {
                hideDropdown();
                return;
            }

            frecuentesSearchController?.abort();
            frecuentesSearchController = new AbortController();
            const requestId = ++frecuentesSearchRequest;
            const params = new URLSearchParams({ q: term, tipo_envio: tipoEnvio });

            try {
                const response = await fetch(`${buscarEnviosFrecuentesUrl}?${params.toString()}`, {
                    credentials: 'same-origin',
                    signal: frecuentesSearchController.signal,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (!response.ok) throw new Error('No se pudieron consultar los envios frecuentes.');

                const payload = await response.json();
                if (requestId !== frecuentesSearchRequest
                    || getTipoEnvio() !== tipoEnvio
                    || remitenteInput.value.trim() !== term) {
                    return;
                }

                renderSuggestions(payload.data || []);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    console.error(error);
                    if (requestId === frecuentesSearchRequest) hideDropdown();
                }
            }
        };

        if (remitenteInput) {
            remitenteInput.addEventListener('input', (event) => {
                showSuggestions(event.target.value);
            });

            remitenteInput.addEventListener('focus', (event) => {
                showSuggestions(event.target.value);
            });
        }

        document.addEventListener('click', (event) => {
            if (!dropdown || !remitenteInput) return;
            if (dropdown.contains(event.target) || remitenteInput === event.target) {
                return;
            }
            hideDropdown();
        });

        const nombresCampos = {
            tipo_envio: 'tipo de envío', nombre_r: 'nombre del remitente',
            telefono_r: 'teléfono del remitente', contenido: 'contenido',
            cantidad: 'cantidad', direccion_r: 'dirección del remitente',
            nombre_d: 'nombre del destinatario', telefono_d: 'teléfono del destinatario',
            destino: 'departamento de destino', destino_visible: 'departamento de destino',
            direccion: 'dirección del destinatario', provincia: 'provincia de destino', peso: 'peso',
        };
        form.addEventListener('invalid', (event) => {
            const campo = event.target;
            campo.setCustomValidity('');
            const nombre = nombresCampos[campo.name] || 'dato solicitado';
            const validez = campo.validity;
            if (validez.valueMissing) {
                campo.setCustomValidity(`Complete el campo ${nombre}.`);
            } else if (validez.badInput || validez.typeMismatch) {
                campo.setCustomValidity(`Ingrese un valor válido para ${nombre}.`);
            } else if (validez.rangeUnderflow) {
                campo.setCustomValidity(`El campo ${nombre} debe ser mayor o igual a ${campo.min}.`);
            } else if (validez.rangeOverflow) {
                campo.setCustomValidity(`El campo ${nombre} debe ser menor o igual a ${campo.max}.`);
            } else if (validez.stepMismatch) {
                campo.setCustomValidity(campo.step === '1'
                    ? `El campo ${nombre} debe ser un número entero.`
                    : `El campo ${nombre} debe usar incrementos de ${campo.step}.`);
            } else if (!validez.valid) {
                campo.setCustomValidity(`Revise el campo ${nombre}: el valor ingresado no es válido.`);
            }
        }, true);
        const limpiarValidaciones = () => {
            form.querySelectorAll('input, select, textarea').forEach((campo) => campo.setCustomValidity(''));
        };
        form.addEventListener('input', limpiarValidaciones);
        form.addEventListener('change', limpiarValidaciones);

        const actualizarResumenCopias = () => {
            if (!resumenNumeroCopias || !numeroCopiasModalSelect) return;
            const copias = numeroCopiasModalSelect.value || '1';
            resumenNumeroCopias.textContent = `Se imprimirán ${copias} ${copias === '1' ? 'copia' : 'copias'} de la guía.`;
            if (idaVueltaInput?.checked) resumenNumeroCopias.textContent += ' por cada guia (2 guias en total).';
        };

        const actualizarResumenEnvio = () => {
            if (!resumenEnvioCopias) return;
            resumenEnvioCopias.replaceChildren();
            const origenDatos = [['Origen', origenValue]];
            if (provinciaOrigenValue) origenDatos.push(['Provincia origen', provinciaOrigenValue]);
            const destinoDatos = [
                ['Nombre', getFieldValue('nombre_d')],
                ['Teléfono', getFieldValue('telefono_d')],
                ['Destino (departamento)', getFieldValue('destino')],
                ['Dirección', getFieldValue('direccion')],
            ];
            if (getTipoEnvio() === 'provincial') {
                destinoDatos.push(['Provincia destino', getFieldValue('provincia')]);
            }
            const grupos = [
                ['Remitente', [
                    ...origenDatos,
                    ['Nombre', getFieldValue('nombre_r')],
                    ['Teléfono', getFieldValue('telefono_r')],
                    ['Dirección', getFieldValue('direccion_r')],
                ]],
                ['Destinatario', destinoDatos],
                ['Detalle del envío', [
                    ['Contenido', getFieldValue('contenido')],
                    ['Cantidad', getFieldValue('cantidad')],
                    ['Peso (kg)', getFieldValue('peso') || 'No especificado'],
                ]],
            ];
            if (idaVueltaInput?.checked) {
                grupos[0][0] = 'Guia de ida - Remitente';
                grupos[1][0] = 'Guia de ida - Destinatario';
                grupos[2][0] = 'Guia de ida - Detalle del envio';

                const provinciaDestino = getTipoEnvio() === 'provincial' ? getFieldValue('provincia') : '';
                const datosVueltaRemitente = [['Origen', getFieldValue('destino')]];
                if (provinciaDestino) datosVueltaRemitente.push(['Provincia origen', provinciaDestino]);
                datosVueltaRemitente.push(
                    ['Nombre', getFieldValue('nombre_d')],
                    ['Telefono', getFieldValue('telefono_d')],
                    ['Direccion', getFieldValue('direccion')],
                );
                const datosVueltaDestinatario = [
                    ['Nombre', getFieldValue('nombre_r')],
                    ['Telefono', getFieldValue('telefono_r')],
                    ['Destino (departamento)', origenValue],
                    ['Direccion', getFieldValue('direccion_r')],
                ];
                if (provinciaOrigenValue) datosVueltaDestinatario.push(['Provincia destino', provinciaOrigenValue]);
                grupos.push(
                    ['Guia de vuelta - Remitente', datosVueltaRemitente],
                    ['Guia de vuelta - Destinatario', datosVueltaDestinatario],
                    ['Guia de vuelta - Detalle del envio', [
                        ['Contenido', getFieldValue('contenido')],
                        ['Cantidad', getFieldValue('cantidad')],
                        ['Peso (kg)', getFieldValue('peso') || 'No especificado'],
                    ]],
                );
            }
            grupos.forEach(([titulo, datos]) => {
                const seccion = document.createElement('section');
                seccion.className = 'border rounded p-3 mb-3';
                const encabezado = document.createElement('h6');
                encabezado.className = 'font-weight-bold text-primary';
                encabezado.textContent = titulo;
                const lista = document.createElement('dl');
                lista.className = 'row mb-0';
                datos.forEach(([etiqueta, valor]) => {
                    const nombre = document.createElement('dt');
                    nombre.className = 'col-sm-4';
                    nombre.textContent = etiqueta;
                    const detalle = document.createElement('dd');
                    detalle.className = 'col-sm-8';
                    detalle.textContent = String(valor ?? '').trim() || 'No especificado';
                    lista.append(nombre, detalle);
                });
                seccion.append(encabezado, lista);
                resumenEnvioCopias.append(seccion);
            });
            actualizarResumenCopias();
        };

        if (numeroCopiasModalSelect) {
            numeroCopiasModalSelect.addEventListener('change', actualizarResumenCopias);
        }

        form.addEventListener('submit', (event) => {
            hideDropdown();
            event.preventDefault();
            if (form.dataset.copiasConfirmed === '1') {
                enviarContrato();
                return;
            }

            if (typeof window.jQuery !== 'undefined' && copiasGuiaModal) {
                const tiposEnvio = {
                    periurbano: { nombre: 'periurbano', clase: 'alert-success' },
                    departamental: { nombre: 'departamental', clase: 'alert-primary' },
                    provincial: { nombre: 'provincial', clase: 'alert-warning' },
                };
                const tipoSeleccionado = tiposEnvio[getTipoEnvio()];
                const idaVueltaActiva = Boolean(idaVueltaInput?.checked);
                if (idaVueltaModalAviso) {
                    idaVueltaModalAviso.hidden = !idaVueltaActiva;
                    idaVueltaModalAviso.classList.toggle('d-none', !idaVueltaActiva);
                }
                if (idaVueltaActiva) {
                    const provinciaDestino = getTipoEnvio() === 'provincial' ? getFieldValue('provincia') : '';
                    const origenIda = `${origenValue}${provinciaOrigenValue ? ` - ${provinciaOrigenValue}` : ''}`;
                    const destinoIda = `${getFieldValue('destino')}${provinciaDestino ? ` - ${provinciaDestino}` : ''}`;
                    if (rutaGuiaIdaTexto) rutaGuiaIdaTexto.textContent = `${origenIda} → ${destinoIda}`;
                    if (rutaGuiaVueltaTexto) rutaGuiaVueltaTexto.textContent = `${destinoIda} → ${origenIda}`;
                }
                if (tipoEnvioCopiasAviso && tipoEnvioCopiasTexto) {
                    tipoEnvioCopiasAviso.hidden = !tipoSeleccionado;
                    tipoEnvioCopiasAviso.className = `alert ${tipoSeleccionado ? tipoSeleccionado.clase : ''}`;
                    tipoEnvioCopiasTexto.textContent = tipoSeleccionado ? tipoSeleccionado.nombre : '';
                    if (idaVueltaInput?.checked && tipoSeleccionado) tipoEnvioCopiasTexto.textContent += ' y su retorno (2 guias)';
                }
                if (confirmarCopiasGuiaBtn) {
                    confirmarCopiasGuiaBtn.textContent = idaVueltaInput?.checked
                        ? 'Confirmar y solicitar ambas guias'
                        : 'Confirmar y solicitar envio';
                }
                actualizarResumenEnvio();
                window.jQuery(copiasGuiaModal).modal('show');
                return;
            }

            form.dataset.copiasConfirmed = '1';
            enviarContrato();
        });

        if (confirmarCopiasGuiaBtn) {
            confirmarCopiasGuiaBtn.addEventListener('click', () => {
                if (numeroCopiasInput && numeroCopiasModalSelect) {
                    numeroCopiasInput.value = numeroCopiasModalSelect.value || '1';
                }

                form.dataset.copiasConfirmed = '1';
                if (typeof window.jQuery !== 'undefined' && copiasGuiaModal) {
                    window.jQuery(copiasGuiaModal).modal('hide');
                }
                form.requestSubmit();
            });
        }

        if (cerrarCreandoPaqueteBtn) {
            cerrarCreandoPaqueteBtn.addEventListener('click', () => {
                creandoPaqueteOverlay.classList.remove('is-visible', 'has-error');
            });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', async () => {
                const payload = {};
                fields.forEach((name) => {
                    payload[name] = getFieldValue(name);
                });

                if (!payload.tipo_envio) {
                    setStatus('Selecciona primero el tipo de envio para guardar el frecuente.', 'warning');
                    return;
                }

                if (!payload.nombre_r || !payload.nombre_d) {
                    setStatus('Para guardar envio frecuente, completa nombre de remitente y destinatario.', 'warning');
                    return;
                }

                saveBtn.disabled = true;
                try {
                    const response = await fetch(guardarEnvioFrecuenteUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify(payload),
                    });
                    const result = await response.json();
                    if (!response.ok) {
                        const validationErrors = result?.errors
                            ? Object.values(result.errors).flat().join(' ')
                            : '';
                        throw new Error(validationErrors || result?.message || 'No se pudo guardar el envio frecuente.');
                    }

                    showSavedModal();
                } catch (error) {
                    console.error(error);
                    setStatus(error.message || 'No se pudo guardar el envio frecuente.', 'danger');
                } finally {
                    saveBtn.disabled = false;
                }
            });
        }

        tipoEnvioInputs.forEach((input) => {
            input.addEventListener('change', () => {
                applyTipoEnvio(input.value);
                hideDropdown();
                if (remitenteInput) {
                    showSuggestions(remitenteInput.value);
                }
            });
        });

        applyTipoEnvio(getTipoEnvio());
    })();
</script>
@endsection

