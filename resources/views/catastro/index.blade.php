@extends('adminlte::page')

@section('title', 'Catastro privado')

@section('css')
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
<link rel="stylesheet" href="{{ asset('css/catastro.css') }}">
@stop

@section('content')
<div id="catastro" class="catastro" data-index="{{ route('catastro.index', [], false) }}"
     data-registros="{{ route('catastro.registros', [], false) }}"
     data-zonas="{{ route('catastro.zonas.store', [], false) }}"
     data-terrenos="{{ route('catastro.terrenos.store', [], false) }}"
     data-departamento-inicial="{{ $departamentoInicial }}"
     data-geojson="{{ asset('data/catastro/municipios.geojson') }}"
     data-limite="{{ asset('data/catastro/bolivia.geojson') }}"
     data-barrios="{{ asset('data/catastro/barrios') }}"
     data-puertas="{{ asset('data/catastro/puertas.json') }}"
     data-tiles="{{ $tileUrl }}" data-token="{{ csrf_token() }}">
    <header class="catastro-header">
        <div class="catastro-heading">
            <span class="catastro-heading-icon"><i class="fas fa-map-marked-alt" aria-hidden="true"></i></span>
            <div>
                <h1>Catastro de Bolivia</h1>
                <p id="catastro-location">9 departamentos · {{ count($municipios) }} unidades del nivel municipal</p>
            </div>
        </div>
        <form method="POST" action="{{ route('catastro.lock') }}">
            @csrf
            <button class="catastro-secondary" type="submit"><i class="fas fa-lock" aria-hidden="true"></i> Bloquear acceso</button>
        </form>
    </header>
    <p id="catastro-status" class="catastro-status" role="status" hidden></p>
    <button id="catastro-reintentar-registros" class="catastro-secondary mb-2" type="button" hidden>Reintentar cargar registros</button>

    <div class="catastro-workspace">
        <aside class="catastro-sidebar" aria-label="Búsqueda y fichas">
            <section id="catastro-browse">
                <div class="catastro-filters">
                    <h2><label for="catastro-buscar" class="catastro-buscar-titulo">Buscar en todo el catastro</label></h2>
                    <div class="catastro-search">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input id="catastro-buscar" class="form-control" type="search" placeholder="Calle, puerta, barrio, cartero…" autocomplete="off" aria-controls="catastro-coincidencias">
                    </div>
                    <div id="catastro-coincidencias" class="catastro-barrio-results" hidden>
                        <p id="catastro-busqueda-estado" class="catastro-empty" role="status"></p>
                        <div id="catastro-busqueda-lista"></div>
                        <button id="catastro-busqueda-mas" type="button" class="catastro-muted-button" hidden>Ver más resultados</button>
                    </div>
                    <label for="catastro-departamento">Departamento</label>
                    <select id="catastro-departamento" class="form-control"></select>
                    <label for="catastro-municipio">Municipio o territorio</label>
                    <select id="catastro-municipio" class="form-control"></select>
                    <label for="catastro-zona">Barrio o zona</label>
                    <select id="catastro-zona" class="form-control"></select>
                    <button id="catastro-edit-zone" class="catastro-muted-button" type="button" hidden>Editar zona y referencias</button>
                    <div id="catastro-barrio-info" class="catastro-municipio-info" aria-live="polite" hidden></div>
                    <div id="catastro-municipio-info" class="catastro-municipio-info" hidden></div>
                </div>

                <section class="catastro-mis-zonas" aria-labelledby="catastro-mis-zonas-title">
                    <div class="catastro-list-heading">
                        <h2 id="catastro-mis-zonas-title">Mis zonas</h2>
                        <button id="catastro-new-zone" class="catastro-secondary" type="button" disabled><i class="fas fa-plus" aria-hidden="true"></i> Crear zona</button>
                    </div>
                    <button id="catastro-new-group" class="catastro-muted-button mt-1" type="button" disabled><i class="fas fa-layer-group" aria-hidden="true"></i> Combinar barrios</button>
                    <div id="catastro-cartero-filtro-box" hidden>
                        <label for="catastro-cartero-filtro">Filtrar por cartero de referencia</label>
                        <select id="catastro-cartero-filtro" class="form-control"></select>
                    </div>
                    <div id="catastro-zonas-propias" class="catastro-results"></div>
                </section>

                <div class="catastro-terrenos">
                    <div class="catastro-list-heading"><h2>Terrenos <span id="catastro-count">0</span></h2></div>
                    <label class="sr-only" for="catastro-search">Buscar terrenos</label>
                    <div class="catastro-search">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input id="catastro-search" class="form-control" type="search" placeholder="Nombre, código, dirección o puerta">
                    </div>
                    <button id="catastro-new-terrain" class="catastro-primary catastro-add" type="button">
                        <i class="fas fa-plus" aria-hidden="true"></i> Registrar terreno
                    </button>
                    <div id="catastro-results" class="catastro-results" aria-live="polite"></div>
                </div>
            </section>

            <form id="catastro-editor" class="catastro-editor" hidden>
                <div class="catastro-editor-heading">
                    <h2 id="catastro-editor-title"></h2>
                    <button class="catastro-muted-button" type="button" id="catastro-cancel">Volver</button>
                </div>
                <p id="catastro-puerta-ficha" class="catastro-puerta-ficha" hidden></p>
                <div class="catastro-form-grid">
                    <label class="catastro-full">Departamento
                        <select class="form-control" name="departamento" required></select>
                    </label>
                    <label class="catastro-full">Municipio o territorio
                        <select class="form-control" name="municipio" required></select>
                    </label>
                    <label class="catastro-full" data-terreno>Barrio o zona
                        <select class="form-control" name="zona_id"></select>
                    </label>
                    <label class="catastro-full">Nombre
                        <input class="form-control" name="nombre" required maxlength="160">
                    </label>
                    <label class="catastro-full" data-zona>Descripción
                        <textarea class="form-control" name="descripcion" rows="2" maxlength="2000"></textarea>
                    </label>
                    <fieldset class="catastro-full catastro-cartero-picker" data-zona>
                        <legend>Carteros de referencia</legend>
                        <p class="catastro-empty mb-2">Referencias del Catastro para comparar cobertura y entregas.</p>
                        <label class="sr-only" for="catastro-cartero-buscar">Buscar carteros por nombre o ciudad</label>
                        <input class="form-control" type="search" id="catastro-cartero-buscar" placeholder="Nombre o ciudad" autocomplete="off">
                        <div id="catastro-cartero-opciones" class="catastro-cartero-opciones"></div>
                        <p id="catastro-cartero-cantidad" class="catastro-empty" aria-live="polite"></p>
                    </fieldset>
                    <label data-terreno>Código catastral
                        <input class="form-control" name="codigo_catastral" maxlength="80">
                    </label>
                    <label data-terreno>Superficie (m²)
                        <input class="form-control" name="superficie_m2" type="number" step="0.01" min="0.01" max="999999999999.99">
                    </label>
                    <label class="catastro-full" data-terreno>Dirección
                        <input class="form-control" name="direccion" maxlength="250">
                    </label>
                    <div class="catastro-full catastro-drawing">
                        <h3>Ubicación en el mapa</h3>
                        <div class="catastro-drawing-buttons">
                            <button class="catastro-secondary" id="catastro-pick" type="button" data-terreno>Elegir punto</button>
                            <button class="catastro-secondary" id="catastro-draw" type="button">Dibujar perímetro</button>
                            <button class="catastro-secondary" id="catastro-combine" type="button" data-zona aria-pressed="false">Seleccionar barrios</button>
                            <button class="catastro-secondary" id="catastro-adjust" type="button" hidden>Ajustar vértices</button>
                            <button class="catastro-muted-button" id="catastro-clear-geometry" type="button" hidden>Quitar perímetro</button>
                        </div>
                        <p id="catastro-geometry-summary" aria-live="polite"></p>
                        <div id="catastro-combine-options" hidden>
                            <p>Marca barrios del mismo municipio en el mapa o en esta lista.</p>
                            <label class="sr-only" for="catastro-combine-search">Buscar barrios para combinar</label>
                            <input class="form-control" id="catastro-combine-search" type="search" placeholder="Buscar barrios del municipio" autocomplete="off">
                            <div id="catastro-combine-list" class="catastro-cartero-opciones"></div>
                        </div>
                    </div>
                    <label data-terreno>Latitud
                        <input class="form-control" name="latitud" type="number" min="-90" max="90" step="0.000001">
                    </label>
                    <label data-terreno>Longitud
                        <input class="form-control" name="longitud" type="number" min="-180" max="180" step="0.000001">
                    </label>
                    <label class="catastro-full" data-terreno>Observaciones
                        <textarea class="form-control" name="observaciones" rows="2" maxlength="4000"></textarea>
                    </label>
                    <div class="catastro-full" data-terreno>
                        <div class="catastro-list-heading">
                            <h3>Campos adicionales</h3>
                            <button id="catastro-add-field" class="catastro-muted-button" type="button">+ Agregar</button>
                        </div>
                        <div id="catastro-fields"></div>
                    </div>
                </div>
                <div id="catastro-errors" role="alert" hidden></div>
                <button id="catastro-submit" class="catastro-primary catastro-add" type="submit">Guardar</button>
            </form>
        </aside>

        <section id="catastro-map-panel" class="catastro-map-panel" aria-label="Mapa catastral">
            <div class="catastro-map-toolbar">
                <div class="catastro-layers" aria-label="Capas del mapa">
                    <label><input id="catastro-layer-mun" type="checkbox" checked> <i class="catastro-key catastro-key-mun" aria-hidden="true"></i> Municipios</label>
                    <label><input id="catastro-layer-zonas" type="checkbox" checked> <i class="catastro-key catastro-key-zona" aria-hidden="true"></i> Barrios y zonas</label>
                    <label><input id="catastro-layer-terrenos" type="checkbox" checked> <i class="catastro-key catastro-key-terreno" aria-hidden="true"></i> Terrenos</label>
                    <label><input id="catastro-layer-puertas" type="checkbox" checked> <i class="fas fa-door-open" aria-hidden="true"></i> Números de puerta</label>
                    <label><input id="catastro-layer-base" type="checkbox" checked> Mapa base al acercar</label>
                    <label><input id="catastro-solo-rutas" type="checkbox"> Mostrar solo rutas creadas</label>
                </div>
                <div class="catastro-map-actions">
                    <button id="catastro-grid" class="catastro-secondary" type="button" aria-pressed="false" disabled>
                        <i class="fas fa-th" aria-hidden="true"></i> Cuadrícula de registro
                    </button>
                    <button id="catastro-reset" class="catastro-secondary" type="button" title="Restablecer vista nacional">
                        <i class="fas fa-globe-americas" aria-hidden="true"></i> Ver Bolivia
                    </button>
                    <button id="catastro-fullscreen" class="catastro-secondary" type="button">
                        <i class="fas fa-expand" aria-hidden="true"></i> <span>Pantalla completa</span>
                    </button>
                </div>
            </div>
            <p id="catastro-puertas-info" class="catastro-puertas-info" role="status"></p>
            <div id="catastro-grid-options" class="catastro-grid-options" hidden>
                <label for="catastro-grid-size">Lado aproximado</label>
                <select id="catastro-grid-size" class="form-control">
                    <option value="25">25 m</option>
                    <option value="50" selected>50 m</option>
                    <option value="100">100 m</option>
                </select>
                <span id="catastro-grid-help" role="status"></span>
            </div>
            <div class="catastro-map-frame">
                <div id="catastro-map" aria-label="Mapa interactivo de Bolivia"></div>
                <div id="catastro-draw-bar" class="catastro-draw-bar" hidden>
                    <span id="catastro-draw-message" role="status"></span>
                    <div>
                        <button id="catastro-undo" class="catastro-secondary" type="button">Deshacer</button>
                        <button id="catastro-finish" class="catastro-primary" type="button">Terminar</button>
                        <button id="catastro-stop-drawing" class="catastro-muted-button" type="button">Cancelar</button>
                    </div>
                </div>
                <div id="catastro-adjust-bar" class="catastro-draw-bar" hidden>
                    <span>Arrastra las esquinas o pulsa + para añadir un vértice.</span>
                    <div>
                        <button id="catastro-remove-vertex" class="catastro-secondary" type="button" disabled>Quitar vértice</button>
                        <button id="catastro-finish-adjust" class="catastro-primary" type="button">Listo</button>
                    </div>
                </div>
            </div>
            <div class="catastro-source">
                Límites referenciales · <a href="https://lab-tecnosocial.github.io/municipios-bolivia-2024/" target="_blank" rel="noopener noreferrer">Lab TecnoSocial, CPV 2024</a>
                · <a href="https://creativecommons.org/licenses/by/4.0/deed.es" target="_blank" rel="noopener noreferrer">CC BY 4.0</a>
                <br>Barrios y zonas · <a href="https://hogaria.com/geo" target="_blank" rel="noopener noreferrer">Hogaria 2026-10</a>
                · Números de puerta · <a href="https://download.geofabrik.de/south-america/bolivia.html" target="_blank" rel="noopener noreferrer">Geofabrik, 30/11/2026</a>
                · <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap</a>
                · <a href="https://opendatacommons.org/licenses/odbl/1-0/" target="_blank" rel="noopener noreferrer">ODbL 1.0</a>
            </div>
        </section>
    </div>
</div>
<template id="catastro-field-template">
    <div class="catastro-field">
        <input type="text" class="form-control" maxlength="80" placeholder="Nombre" aria-label="Nombre del campo adicional">
        <input type="text" class="form-control" maxlength="600" placeholder="Valor" aria-label="Valor del campo adicional">
        <button type="button" class="catastro-muted-button" title="Quitar campo" aria-label="Quitar campo adicional"><i class="fas fa-times" aria-hidden="true"></i></button>
    </div>
</template>
@stop

@section('js')
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script>
    window.catastroMunicipios = {{ Illuminate\Support\Js::from($municipios) }};
</script>
<script src="{{ asset('js/catastro.js') }}" type="module"></script>
@stop
