import { contieneAnillo, contieneGeoJSON, crearCuadricula } from './catastro-geometria.js';
import { crearCapaPuertas } from './catastro-puertas.js';
import { buscarEnCatastro, indexarCatastro } from './catastro-busqueda.js';

(() => {
    const root = document.getElementById('catastro');
    if (!root) return;

    const element = (name) => document.getElementById(`catastro-${name}`);
    const settings = root.dataset;
    const municipios = window.catastroMunicipios;
    const municipioPorCodigo = new Map(municipios.map((municipio) => [municipio.codigo, municipio]));
    const departamentos = [...new Map(municipios.map((municipio) => [
        municipio.departamento, { codigo: municipio.departamento, nombre: municipio.nombreDepartamento },
    ])).values()];
    const number = new Intl.NumberFormat('es-BO');
    const filtro = { departamento: element('departamento'), municipio: element('municipio'), zona: element('zona') };
    const editor = element('editor');
    const fields = editor.elements;
    const feed = element('results');
    const status = element('status');
    const mapElement = element('map');
    const buscador = element('buscar');
    const coincidencias = element('coincidencias');
    const listaBusqueda = element('busqueda-lista');
    const masResultados = element('busqueda-mas');
    const filtroCartero = element('cartero-filtro');
    const carteros = new Map();
    const barrios = new Map();
    const barriosPorMunicipio = new Map();
    const archivosBarrios = new Map();
    const contornosBarrios = new Map();
    let vistaBarrios = '';
    let zonas = [];
    let terrenos = [];
    let puertas;
    let cargaPuertas;
    let errorPuertas = false;
    let estadoBarrios = 'cargando';
    let indiceBusqueda;
    let limiteResultados = 15;
    let registrosCargados = false;
    let errorCargandoRegistros = false;
    let editing = null;
    let geometria = null;
    let dibujo = null;
    let ajuste = null;
    let formaBorrador = null;

    function node(tag, value, className) {
        const item = document.createElement(tag);
        if (value != null) item.textContent = value;
        if (className) item.className = className;
        return item;
    }

    function showMessage(container, message, error = false, locked = false) {
        container.replaceChildren(node('span', message));
        container.dataset.error = String(error);
        container.hidden = !message;
        if (locked) {
            const link = node('a', 'Reabrir el catastro');
            link.href = settings.index;
            container.append(' ', link);
        }
    }

    if (!window.L) {
        showMessage(status, 'No se pudo iniciar el mapa. Recarga la página.', true);
        return;
    }

    const L = window.L;
    const bolivia = L.latLngBounds([[-22.91, -69.66], [-9.67, -57.45]]);
    const mapa = L.map(mapElement, {
        minZoom: 4,
        maxZoom: 22,
        zoomSnap: 0.5,
        zoomControl: false,
        maxBounds: bolivia,
        maxBoundsViscosity: 1,
        trackResize: false,
    });
    L.control.zoom({ position: 'topright', zoomInTitle: 'Acercar', zoomOutTitle: 'Alejar' }).addTo(mapa);
    L.control.scale({ imperial: false }).addTo(mapa);
    mapa.fitBounds(bolivia, { padding: [18, 18] });

    const panelMapa = element('map-panel');
    const pantallaCompleta = element('fullscreen');
    const iconoPantallaCompleta = pantallaCompleta.querySelector('i');
    const textoPantallaCompleta = pantallaCompleta.querySelector('span');

    function actualizarPantallaCompleta() {
        const activa = document.fullscreenElement === panelMapa || panelMapa.classList.contains('is-expanded');
        iconoPantallaCompleta.classList.toggle('fa-expand', !activa);
        iconoPantallaCompleta.classList.toggle('fa-compress', activa);
        textoPantallaCompleta.textContent = activa ? 'Salir de pantalla completa' : 'Pantalla completa';
    }

    function expandirMapa(expandido) {
        panelMapa.classList.toggle('is-expanded', expandido);
        document.documentElement.classList.toggle('catastro-map-expanded', expandido);
        actualizarPantallaCompleta();
    }

    pantallaCompleta.addEventListener('click', async () => {
        if (document.fullscreenElement === panelMapa) {
            await document.exitFullscreen();
        } else if (panelMapa.classList.contains('is-expanded')) {
            expandirMapa(false);
        } else if (document.fullscreenEnabled) {
            try {
                await panelMapa.requestFullscreen();
            } catch {
                expandirMapa(true);
            }
        } else {
            expandirMapa(true);
        }
    });
    document.addEventListener('fullscreenchange', actualizarPantallaCompleta);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && panelMapa.classList.contains('is-expanded')) {
            expandirMapa(false);
            pantallaCompleta.focus();
        }
    });
    new ResizeObserver(() => mapa.invalidateSize({ debounceMoveend: true })).observe(mapElement);

    const zoomMapaBase = 8;
    const base = L.layerGroup();
    mapa.createPane('limite-base').style.zIndex = 250;
    let cargandoLimite = false;

    async function cargarMapaBase() {
        if (!mapa.hasLayer(base) || Math.round(mapa.getZoom()) < zoomMapaBase
            || cargandoLimite || base.getLayers().length) return;

        cargandoLimite = true;
        try {
            const { geometry } = await leerCartografia(settings.limite);
            const exterior = [[-85, -180], [85, -180], [85, 180], [-85, 180]];
            const contornos = geometry.coordinates.map(([anillo]) => L.GeoJSON.coordsToLatLngs(anillo));
            // Los anillos de Bolivia son huecos en la máscara que cubre las calles del exterior.
            L.polygon([exterior, ...contornos], {
                pane: 'limite-base',
                className: 'catastro-base-mask',
                interactive: false,
                stroke: false,
                fillOpacity: 1,
            }).addTo(base);
            L.tileLayer(settings.tiles, {
                bounds: bolivia,
                noWrap: true,
                minZoom: zoomMapaBase,
                maxNativeZoom: 19,
                maxZoom: 22,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            }).addTo(base);
        } catch {
            showMessage(status, 'No se pudo cargar el mapa base de Bolivia.', true);
        } finally {
            cargandoLimite = false;
        }
    }

    base.on('add', cargarMapaBase);
    mapa.on('zoomend', cargarMapaBase);

    const colores = {
        '01': '#638f87', '02': '#25828d', '03': '#569359', '04': '#8b6798', '05': '#ab7847',
        '06': '#9e6570', '07': '#609067', '08': '#5387a4', '09': '#797ea7',
    };
    const formaMunicipal = ({ properties }) => {
        const codigo = properties.idep + properties.iprov + properties.imun;
        const seleccionado = filtro.municipio.value === codigo;
        const apagado = filtro.departamento.value && filtro.departamento.value !== properties.idep;
        return {
            color: seleccionado ? '#03655b' : colores[properties.idep],
            weight: seleccionado ? 2.4 : 1,
            opacity: apagado ? .34 : .85,
            fillOpacity: mapa.getZoom() >= 11 ? .04 : seleccionado ? .34 : apagado ? .055 : .18,
        };
    };

    const shapes = new Map();
    const municipiosLayer = L.geoJSON(null, {
        style: formaMunicipal,
        onEachFeature(feature, layer) {
            const { idep, iprov, imun, nombre_mun } = feature.properties;
            const codigo = idep + iprov + imun;
            shapes.set(codigo, layer);
            layer.bindTooltip(node('span', nombre_mun), { sticky: true });
            layer.on('click', () => {
                if (!capturandoMapa()) seleccionar(idep, codigo, '', true);
            });
        },
    });
    for (const [key, zIndex] of [['barrios', 415], ['zonas', 425], ['terrenos', 450], ['borrador', 475], ['vertices', 630]]) {
        mapa.createPane(key).style.zIndex = zIndex;
    }
    const zonasLayer = L.featureGroup();
    const barriosLayer = L.layerGroup();
    const terrenosLayer = L.featureGroup();
    const preview = L.layerGroup().addTo(mapa);
    const verticesLayer = L.layerGroup().addTo(mapa);
    const gridButton = element('grid');
    const cuadricula = crearCuadricula(L, mapa, {
        boton: gridButton,
        opciones: element('grid-options'),
        tamano: element('grid-size'),
        ayuda: element('grid-help'),
    }, (vertices, centro) => {
        openEditor('terreno', null, { ...ubicacionDeCelda(centro), geometria: vertices.map(coordenada) });
    });
    const styleZona = { color: '#7751a8', weight: 2, dashArray: '5 4', fillOpacity: .16, pane: 'zonas' };
    const styleTerreno = { color: '#925319', fillColor: '#ffbd4c', weight: 2, fillOpacity: .78, pane: 'terrenos' };

    const soloRutas = element('solo-rutas');
    const controlBase = element('layer-base');
    const controlZonas = element('layer-zonas');
    const puertasLayer = crearCapaPuertas(L, mapa, element('puertas-info'), cargarPuertas);
    const capasMapa = [
        [controlBase, base], [element('layer-mun'), municipiosLayer],
        [controlZonas, barriosLayer], [element('layer-terrenos'), terrenosLayer],
        [element('layer-puertas'), puertasLayer],
    ];

    function actualizarCapasMapa() {
        for (const [control, capa] of capasMapa) {
            control.disabled = soloRutas.checked && control !== controlBase;
            if (control.checked && !control.disabled) mapa.addLayer(capa);
            else mapa.removeLayer(capa);
        }
        if (soloRutas.checked || controlZonas.checked) mapa.addLayer(zonasLayer);
        else mapa.removeLayer(zonasLayer);
        renderBarrios();
    }

    for (const [control] of capasMapa) control.addEventListener('change', actualizarCapasMapa);
    soloRutas.addEventListener('change', () => {
        actualizarCapasMapa();
        renderRecords();
    });
    actualizarCapasMapa();

    function coordenada({ lat, lng }) {
        return { lat: +lat.toFixed(7), lng: +lng.toFixed(7) };
    }

    function capturandoMapa() {
        return dibujo || ajuste || editing?.combinando || cuadricula.seleccionando();
    }

    function capaZonaPropia(zona, estilo) {
        if (zona.barrios_referencia?.length) {
            return L.geoJSON(zona.barrios_referencia.map(({ geometria: forma }) => forma), { ...estilo, style: estilo });
        }
        return zona.geometria?.length ? L.polygon(zona.geometria, estilo) : null;
    }

    function ubicacionDeCelda(centro) {
        const codigoSeleccionado = filtro.municipio.value;
        const coincide = (layer) => layer?.getBounds().contains(centro)
            && contieneGeoJSON(layer.feature.geometry, centro);
        const municipio = coincide(shapes.get(codigoSeleccionado)) ? codigoSeleccionado
            : [...shapes].find(([, layer]) => coincide(layer))?.[0] ?? (shapes.size ? '' : codigoSeleccionado);
        const zonaPropia = zonas.find((zona) => zona.municipio === municipio
            && (zona.barrios_referencia?.some(({ geometria: forma }) => contieneGeoJSON(forma, centro))
                || (zona.geometria?.length && contieneAnillo(zona.geometria.map(({ lat, lng }) => [lng, lat]), centro.lat, centro.lng))));
        const barrio = (barriosPorMunicipio.get(municipio) ?? []).find(({ id }) => {
            const geometriaBarrio = contornosBarrios.get(id)?.geometry;
            return geometriaBarrio && contieneGeoJSON(geometriaBarrio, centro);
        });
        const idSeleccionado = filtro.zona.value;
        const propiaSeleccionada = zonas.find(({ id }) => String(id) === idSeleccionado);
        const seleccionSinContorno = barrios.get(idSeleccionado)?.contorno === false
            || (propiaSeleccionada && !propiaSeleccionada.geometria?.length && !propiaSeleccionada.barrios_referencia?.length);
        const zonaAlternativa = municipio === codigoSeleccionado && seleccionSinContorno ? idSeleccionado : '';
        return { municipio, zona: String(zonaPropia?.id ?? barrio?.id ?? zonaAlternativa) };
    }

    function options(select, records, placeholder, selected = '') {
        select.replaceChildren(new Option(placeholder, ''));
        for (const { codigo, nombre } of records) select.add(new Option(nombre, codigo));
        select.value = String(selected ?? '');
        if (select.selectedIndex < 0) select.value = '';
    }

    function municipalityOptions(select, departamento, placeholder, codigo) {
        const records = municipios.filter((municipio) => !departamento || municipio.departamento === departamento);
        options(select, records, placeholder, codigo);
    }

    function zoneOptions(select, municipio, placeholder, selected) {
        const records = zonas.filter((zona) => zona.municipio === municipio)
            .map((zona) => ({ codigo: zona.id, nombre: `${zona.nombre} (propia)` }));
        for (const barrio of barriosPorMunicipio.get(municipio) ?? []) {
            const detalle = barrio.unidad ? ` · UV ${barrio.unidad}` : barrio.contorno ? '' : ' (punto)';
            records.push({ codigo: barrio.id, nombre: barrio.nombre + detalle });
        }
        if (String(selected ?? '').startsWith('ref:') && !barrios.has(selected)) {
            records.push({ codigo: selected, nombre: 'Barrio guardado' });
        }
        records.sort((first, second) => first.nombre.localeCompare(second.nombre, 'es'));
        options(select, records, placeholder, selected);
        select.disabled = records.length === 0;
    }

    function zonaTerreno(terreno) {
        return terreno.zona_referencia ? `ref:${terreno.zona_referencia}` : String(terreno.zona_id ?? '');
    }

    function barrioContorno(barrio) {
        const feature = contornosBarrios.get(barrio.id);
        return feature && L.geoJSON(feature).getBounds();
    }

    function zoomBarrio(barrio) {
        if (cuadricula.enfocar([barrio.latitud, barrio.longitud])) return;
        const bounds = barrioContorno(barrio);
        if (bounds?.isValid()) {
            mapa.fitBounds(bounds, { maxZoom: 17, padding: [24, 24] });
        } else {
            mapa.setView([barrio.latitud, barrio.longitud], 15);
        }
    }

    function zoomTo(departamento, municipio, zona = null) {
        if (zona?.codigo) {
            zoomBarrio(zona);
            return;
        }
        const bounds = L.latLngBounds([]);
        const selectedPolygon = shapes.get(municipio);
        const capaZona = zona && capaZonaPropia(zona);
        if (capaZona) {
            bounds.extend(capaZona.getBounds());
        } else if (selectedPolygon) {
            bounds.extend(selectedPolygon.getBounds());
        } else if (departamento) {
            for (const [codigo, layer] of shapes) {
                if (codigo.startsWith(departamento)) bounds.extend(layer.getBounds());
            }
        }
        if (bounds.isValid()) mapa.fitBounds(bounds, { padding: [24, 24], maxZoom: zona ? 18 : 13, animate: false });
        else if (!departamento) mapa.fitBounds(bolivia, { padding: [18, 18] });
    }

    function seleccionar(departamento = '', municipio = '', zona = '', zoom = false) {
        filtro.departamento.value = departamento || municipioPorCodigo.get(municipio)?.departamento || '';
        municipalityOptions(filtro.municipio, filtro.departamento.value, 'Todos los municipios', municipio);
        zoneOptions(filtro.zona, filtro.municipio.value, 'Todas las zonas', zona);
        const currentZone = zonas.find(({ id }) => String(id) === filtro.zona.value);
        const currentBarrio = barrios.get(filtro.zona.value);
        const currentTown = municipioPorCodigo.get(filtro.municipio.value);
        const currentDepartment = departamentos.find(({ codigo }) => codigo === filtro.departamento.value);
        const title = [currentDepartment?.nombre, currentTown?.nombre, (currentBarrio ?? currentZone)?.nombre].filter(Boolean);
        if (currentBarrio?.unidad) title.push(`UV ${currentBarrio.unidad}`);
        const coverage = barrios.size ? ` · ${number.format(barrios.size)} barrios y zonas` : '';
        element('location').textContent = title.length ? title.join(' / ') : `9 departamentos · ${municipios.length} unidades del nivel municipal${coverage}`;
        element('edit-zone').hidden = !currentZone;
        const info = element('municipio-info');
        info.hidden = !currentTown;
        if (currentTown) {
            info.replaceChildren(
                node('div', `Provincia ${currentTown.provincia} · INE ${currentTown.codigo}`),
                node('div', [currentTown.capital && `Capital ${currentTown.capital}`,
                    currentTown.superficie && `${number.format(currentTown.superficie)} km²`].filter(Boolean).join(' · ')),
            );
        }
        const barrioInfo = element('barrio-info');
        barrioInfo.hidden = !currentZone && !currentBarrio && (!currentTown || !barrios.size);
        if (currentZone) {
            const referentes = (currentZone.carteros ?? []).map((cartero) => cartero.name
                + (carteros.has(cartero.id) ? '' : ' (no habilitado)'));
            const superficie = formatoSuperficie(currentZone.superficie_aproximada_m2);
            barrioInfo.replaceChildren(node('div', superficie ? `Superficie aproximada · ${superficie}` : 'Dibuja un perímetro para calcular la superficie.'),
                node('strong', 'Carteros de referencia'), node('div', referentes.join(', ') || 'Sin carteros de referencia.'));
            if (currentZone.barrios_referencia?.length) {
                barrioInfo.prepend(node('div', currentZone.barrios_referencia.map(({ nombre }) => nombre).join(' · ')));
            }
        } else if (currentBarrio) {
            const detalles = [];
            if (currentBarrio.poblacion != null) detalles.push(`${number.format(currentBarrio.poblacion)} habitantes`);
            if (currentBarrio.viviendas != null) detalles.push(`${number.format(currentBarrio.viviendas)} viviendas`);
            barrioInfo.replaceChildren(node('div', currentBarrio.contorno ? 'Contorno referencial' : 'Ubicación aproximada por punto'));
            if (detalles.length) barrioInfo.append(node('div', `${detalles.join(' · ')} · Censo 2024`));
        } else if (currentTown && barrios.size) {
            const cantidad = barriosPorMunicipio.get(currentTown.codigo)?.length ?? 0;
            barrioInfo.textContent = cantidad ? `${number.format(cantidad)} barrios y zonas disponibles` : 'Este municipio aún no tiene barrios en la cartografía; puedes registrar una zona.';
        }
        municipiosLayer.setStyle(formaMunicipal);
        renderRecords();
        if (zoom) zoomTo(filtro.departamento.value, filtro.municipio.value, currentBarrio ?? currentZone);
        renderBarrios();
    }

    function normalize(value) {
        return String(value ?? '').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
    }

    function formatoSuperficie(metros) {
        if (metros == null) return '';
        return metros >= 10000 ? `${number.format(metros / 10000)} ha` : `${number.format(metros)} m²`;
    }

    function coincideCartero(zona) {
        if (!filtroCartero.value) return true;
        const asignados = zona.carteros ?? [];
        if (filtroCartero.value === 'sin-asignar') return asignados.length === 0;
        return asignados.some(({ id }) => String(id) === filtroCartero.value);
    }

    function cargarFiltroCarteros(incluir = null) {
        const asignados = new Map();
        if (incluir) asignados.set(incluir.id, incluir);
        for (const zona of zonas) {
            for (const cartero of zona.carteros ?? []) asignados.set(cartero.id, cartero);
        }
        const records = [{ codigo: 'sin-asignar', nombre: 'Sin carteros de referencia' }];
        for (const cartero of [...asignados.values()].sort((a, b) => a.name.localeCompare(b.name, 'es'))) {
            records.push({ codigo: cartero.id, nombre: [cartero.name, cartero.ciudad].filter(Boolean).join(' · ') });
        }
        options(filtroCartero, records, 'Todos los carteros', filtroCartero.value);
        element('cartero-filtro-box').hidden = !incluir && zonas.length === 0;
    }

    function renderMisZonas(visibles) {
        const lista = element('zonas-propias');
        const contenido = document.createDocumentFragment();
        for (const zona of visibles) {
            const boton = node('button', null, 'catastro-result');
            boton.type = 'button';
            const etiqueta = node('span');
            const cantidad = zona.carteros?.length ?? 0;
            const municipio = municipioPorCodigo.get(zona.municipio)?.nombre;
            const superficie = formatoSuperficie(zona.superficie_aproximada_m2);
            etiqueta.append(node('strong', zona.nombre),
                node('small', [municipio, superficie && `≈ ${superficie}`, cantidad === 1 ? '1 referencia' : `${cantidad} referencias`]
                    .filter(Boolean).join(' · ')));
            boton.append(etiqueta, node('span', '›'));
            boton.addEventListener('click', () => {
                if (!element('layer-zonas').checked) element('layer-zonas').click();
                seleccionar(zona.municipio.slice(0, 2), zona.municipio, zona.id, true);
            });
            contenido.append(boton);
        }
        if (registrosCargados && !visibles.length) {
            contenido.append(node('p', zonas.length ? 'No hay zonas propias para estos filtros.' : 'Aquí aparecerán las zonas que crees.', 'catastro-empty'));
        }
        lista.replaceChildren(contenido);
    }

    function selectBarrio(barrio) {
        buscador.value = barrio.nombre;
        coincidencias.hidden = true;
        if (!element('layer-zonas').checked) element('layer-zonas').click();
        seleccionar(barrio.municipio.slice(0, 2), barrio.municipio, barrio.id, true);
    }

    function cargarPuertas() {
        if (!cargaPuertas) {
            errorPuertas = false;
            cargaPuertas = leerCartografia(settings.puertas).then((datos) => {
                puertas = datos;
                actualizarIndiceBusqueda();
                return datos;
            }).catch((error) => {
                cargaPuertas = null;
                errorPuertas = true;
                if (!coincidencias.hidden) mostrarBusqueda();
                throw error;
            });
        }
        return cargaPuertas;
    }

    function actualizarIndiceBusqueda() {
        indiceBusqueda = null;
        if (!coincidencias.hidden) mostrarBusqueda();
    }

    function mostrarBusqueda() {
        const consulta = buscador.value.trim();
        coincidencias.hidden = !consulta;
        if (!consulta) return;
        indiceBusqueda ??= indexarCatastro({ departamentos, municipios, barrios, zonas, terrenos, carteros, puertas: puertas ?? [] });
        const resultados = buscarEnCatastro(indiceBusqueda, consulta, filtro.municipio.value);
        const content = document.createDocumentFragment();
        for (const item of resultados.slice(0, limiteResultados)) {
            const button = node('button', null, 'catastro-result');
            button.type = 'button';
            const label = node('span');
            label.append(node('strong', item.titulo), node('small', [item.tipo, item.descripcion].filter(Boolean).join(' · ')));
            button.append(label);
            button.addEventListener('click', () => abrirResultado(item));
            content.append(button);
        }
        listaBusqueda.replaceChildren(content);
        masResultados.hidden = resultados.length <= limiteResultados;
        const estado = resultados.length ? (resultados.length === 1 ? '1 resultado.' : number.format(resultados.length) + ' resultados.') : '';
        const pendientes = (!puertas && !errorPuertas) || estadoBarrios === 'cargando' || (!registrosCargados && !errorCargandoRegistros);
        const incompleto = [errorPuertas && 'puertas', estadoBarrios === 'error' && 'barrios', errorCargandoRegistros && 'fichas'].filter(Boolean);
        const aviso = [pendientes && 'Cargando datos…', incompleto.length && 'Búsqueda parcial. Faltan ' + incompleto.join(' y ') + '.'].filter(Boolean).join(' ');
        element('busqueda-estado').textContent = [estado || (!pendientes && 'Sin coincidencias.'), aviso].filter(Boolean).join(' ');
    }

    function abrirResultado({ tipo, registro, municipio, titulo, descripcion }) {
        coincidencias.hidden = true;
        buscador.value = titulo;
        filtroCartero.value = '';
        element('search').value = '';
        if (tipo === 'Cartero') {
            cargarFiltroCarteros(registro);
            filtroCartero.value = String(registro.id);
            if (!soloRutas.checked) soloRutas.click();
            seleccionar('', '', '', true);
            const limites = zonasLayer.getBounds();
            if (limites.isValid()) mapa.fitBounds(limites, { maxZoom: 17, padding: [24, 24] });
            filtroCartero.focus();
            return;
        }
        if (soloRutas.checked) soloRutas.click();
        const capa = { Puerta: 'puertas', Terreno: 'terrenos', Barrio: 'zonas', Zona: 'zonas', Departamento: 'mun', Municipio: 'mun' }[tipo];
        const control = element('layer-' + capa);
        if (!control.checked) control.click();
        mapa.closePopup();
        if (tipo === 'Barrio') selectBarrio(registro);
        else if (tipo === 'Puerta') {
            seleccionar(municipio?.slice(0, 2), municipio);
            const posicion = registro.slice(0, 2);
            mapa.setView(posicion, 20, { animate: false });
            const ficha = node('div');
            ficha.append(node('strong', titulo), node('div', descripcion));
            L.popup().setLatLng(posicion).setContent(ficha).openOn(mapa);
        } else if (tipo === 'Terreno') {
            seleccionar(municipio.slice(0, 2), municipio, zonaTerreno(registro));
            openEditor('terreno', registro);
            return;
        } else if (tipo === 'Departamento') seleccionar(registro.codigo, '', '', true);
        else seleccionar(municipio.slice(0, 2), municipio, tipo === 'Zona' ? registro.id : '', true);
        if (window.matchMedia('(max-width: 767px)').matches) mapElement.scrollIntoView({ block: 'center' });
    }

    async function leerCartografia(url) {
        const response = await fetch(url);
        if (!response.ok) throw new Error('Cartografía no disponible');
        return response.json();
    }

    function cargarContornos(departamento) {
        if (archivosBarrios.has(departamento)) return;
        const carga = leerCartografia(`${settings.barrios}/${departamento}.geojson`).then(({ features }) => {
            for (const feature of features) contornosBarrios.set(`ref:${feature.properties.codigo}`, feature);
            const seleccionado = barrios.get(filtro.zona.value);
            if (seleccionado?.municipio.startsWith(departamento) && !editing) zoomBarrio(seleccionado);
            vistaBarrios = '';
            renderBarrios();
            if (editing?.combinando) renderDraft();
        }).catch(() => showMessage(status, 'No se pudieron cargar algunos contornos de barrios. Se muestran sus puntos de referencia.', true));
        archivosBarrios.set(departamento, carga);
    }

    function renderBarrios() {
        if (!barrios.size || !mapa.hasLayer(barriosLayer)) return;

        const { departamento, municipio, zona } = filtro;
        const combinado = editing?.combinando;
        const municipioMapa = combinado ? fields.municipio.value : municipio.value;
        const departamentoMapa = combinado ? fields.departamento.value : departamento.value;
        const selected = combinado ? null : barrios.get(zona.value);
        const detallado = !!municipioMapa || mapa.getZoom() >= 10;
        const etiquetas = mapa.getZoom() >= 15;
        const bounds = mapa.getBounds().pad(.3);
        const lugares = municipioMapa ? barriosPorMunicipio.get(municipioMapa) ?? [] : [...barrios.values()];
        const visibles = lugares.filter((barrio) => (!departamentoMapa || barrio.municipio.startsWith(departamentoMapa))
            && (!detallado || municipioMapa || bounds.contains([barrio.latitud, barrio.longitud])));
        const clave = JSON.stringify([detallado, etiquetas, zona.value, !!combinado, visibles.map(({ id }) => id)]);
        if (clave === vistaBarrios) return;
        vistaBarrios = clave;
        barriosLayer.clearLayers();

        if (!detallado) {
            const marcados = new Set();
            for (const barrio of visibles) {
                if (marcados.has(barrio.municipio)) continue;
                marcados.add(barrio.municipio);
                const town = municipioPorCodigo.get(barrio.municipio);
                const total = barriosPorMunicipio.get(barrio.municipio).length;
                L.circleMarker([barrio.latitud, barrio.longitud], {
                    pane: 'barrios', radius: Math.min(8, 3 + Math.log2(total) / 2), color: '#fff',
                    weight: 1, fillColor: '#6d469a', fillOpacity: .83,
                }).bindTooltip(node('span', `${town.nombre} · ${total} barrios y zonas`))
                    .on('click', () => {
                        if (editing?.combinando && !dibujo) seleccionarMunicipioEditor(town.codigo, true);
                        else if (!capturandoMapa()) seleccionar(town.departamento, town.codigo, '', true);
                    }).addTo(barriosLayer);
            }
            return;
        }

        for (const dep of new Set(visibles.filter(({ contorno }) => contorno).map(({ municipio: code }) => code.slice(0, 2)))) {
            cargarContornos(dep);
        }
        const palette = ['#7261be', '#276d9d', '#197c6d', '#b3692e', '#ad4e71', '#517d3d'];
        for (const barrio of visibles) {
            const destacado = selected?.id === barrio.id;
            const color = palette[[...barrio.codigo].reduce((sum, ch) => sum + ch.charCodeAt(0), 0) % palette.length];
            const style = {
                pane: 'barrios', color: destacado ? '#432768' : color, weight: destacado ? 2.6 : 1.15,
                fillColor: color, opacity: .86, fillOpacity: destacado ? .38 : selected ? .18 : .29,
            };
            const feature = contornosBarrios.get(barrio.id);
            const layer = feature
                ? L.geoJSON(feature, { pane: 'barrios', style })
                : L.circleMarker([barrio.latitud, barrio.longitud], { ...style, radius: destacado ? 7 : 4, fillOpacity: .7 });
            layer.bindTooltip(node('span', barrio.nombre), {
                permanent: destacado || (etiquetas && bounds.contains([barrio.latitud, barrio.longitud])),
                className: 'catastro-barrio-label', direction: 'center',
            });
            layer.on('click', () => {
                if (editing?.combinando && !dibujo) alternarBarrio(barrio);
                else if (!capturandoMapa()) selectBarrio(barrio);
            }).addTo(barriosLayer);
            if (destacado) layer.bringToFront?.();
        }
    }

    function puertaRegistrada(terreno) {
        const campo = terreno.campos?.find(({ nombre, valor }) =>
            /^(?:numero|nro\.?|num\.?|n[°º])\s*(?:de\s+)?(?:puerta|casa|domicilio)$/u.test(normalize(nombre))
            && String(valor ?? '').trim());
        if (campo) return String(campo.valor).trim();
        const coincidencia = terreno.direccion?.match(/(?:#|\bn(?:[º°]|ro\.?|úm(?:ero)?\.?))\s*(\d[\w/-]*)\b/iu);
        return coincidencia?.[1] ?? '';
    }

    function renderRecords() {
        const { departamento, municipio, zona } = filtro;
        const insideArea = (record) => (!departamento.value || record.municipio.startsWith(departamento.value))
            && (!municipio.value || record.municipio === municipio.value);
        const search = normalize(element('search').value).split(/\s+/);
        const found = terrenos.filter((terreno) => insideArea(terreno)
            && (!zona.value || zonaTerreno(terreno) === zona.value)
            && search.every((word) => normalize([terreno.nombre, terreno.codigo_catastral, terreno.direccion, puertaRegistrada(terreno)].join(' ')).includes(word)));
        const content = document.createDocumentFragment();
        const count = number.format(found.length);
        terrenosLayer.clearLayers();
        for (const terreno of found) {
            const button = node('button', null, 'catastro-result');
            button.type = 'button';
            const place = barrios.get(zonaTerreno(terreno))?.nombre ?? municipioPorCodigo.get(terreno.municipio)?.nombre;
            const summary = node('span');
            summary.append(node('strong', terreno.nombre),
                node('small', [terreno.codigo_catastral, place].filter(Boolean).join(' · ')));
            const puerta = puertaRegistrada(terreno);
            if (puerta) summary.prepend(node('span', 'Puerta ' + puerta, 'catastro-puerta-ficha'));
            button.append(summary, node('span', '›'));
            button.addEventListener('click', () => openEditor('terreno', terreno));
            content.append(button);
            drawTerreno(terreno);
        }
        if (!found.length) {
            const message = !registrosCargados ? (errorCargandoRegistros ? 'Registros sin cargar.' : 'Cargando terrenos…') : terrenos.length
                ? 'No hay terrenos para esta búsqueda.' : 'Todavía no hay terrenos registrados.';
            content.append(node('p', message, 'catastro-empty'));
        }
        feed.replaceChildren(content);
        element('count').textContent = count;
        const zonasVisibles = zonas.filter((item) => insideArea(item) && coincideCartero(item));
        renderMisZonas(zonasVisibles);
        zonasLayer.clearLayers();
        const zonaSeleccionada = soloRutas.checked && zona.value.startsWith('ref:') ? '' : zona.value;
        for (const item of zonasVisibles) {
            if (zonaSeleccionada && zonaSeleccionada !== String(item.id)) continue;
            const layer = capaZonaPropia(item, styleZona);
            if (!layer) continue;
            layer.addTo(zonasLayer);
            const etiqueta = node('div');
            etiqueta.append(node('strong', item.nombre));
            const nombres = (item.carteros ?? []).map(({ name }) => name);
            if (nombres.length) etiqueta.append(node('div', nombres.slice(0, 3).join(', ') + (nombres.length > 3 ? ` +${nombres.length - 3}` : '')));
            layer.bindTooltip(etiqueta, { sticky: true });
            layer.on('click', () => {
                if (!capturandoMapa()) seleccionar(item.municipio.slice(0, 2), item.municipio, item.id, true);
            });
        }
    }

    function drawTerreno(terreno) {
        const layer = locationLayer(terreno.geometria, terreno.latitud, terreno.longitud, styleTerreno);
        if (!layer) return;
        layer.on('click', () => {
            if (capturandoMapa()) return;
            const popup = node('div');
            popup.append(node('strong', terreno.nombre));
            const puerta = puertaRegistrada(terreno);
            if (puerta) popup.prepend(node('span', 'Puerta ' + puerta, 'catastro-puerta-ficha'));
            const details = [
                terreno.codigo_catastral && `Código ${terreno.codigo_catastral}`,
                terreno.direccion,
                terreno.superficie_m2 && `${number.format(terreno.superficie_m2)} m²`,
            ].filter(Boolean);
            const open = node('button', 'Abrir ficha', 'catastro-muted-button');
            open.type = 'button';
            open.addEventListener('click', () => openEditor('terreno', terreno));
            if (details.length) popup.append(node('div', details.join(' · ')));
            popup.append(open);
            layer.bindPopup(popup).openPopup();
        });
        layer.addTo(terrenosLayer);
    }

    function locationLayer(vertices, latitud, longitud, style) {
        if (vertices?.length >= 3) return L.polygon(vertices, style);
        if (latitud != null && longitud != null) return L.circleMarker([latitud, longitud], { ...style, radius: 6 });
        return null;
    }

    function zoomTerreno(terreno) {
        if (terreno.geometria?.length) {
            mapa.fitBounds(L.latLngBounds(terreno.geometria), { maxZoom: 19, padding: [30, 30] });
        } else if (terreno.latitud != null && terreno.longitud != null) {
            mapa.setView([terreno.latitud, terreno.longitud], Math.max(17, mapa.getZoom()));
        }
    }

    options(filtro.departamento, departamentos, 'Toda Bolivia');
    seleccionar(settings.departamentoInicial);
    filtro.departamento.addEventListener('change', () => seleccionar(filtro.departamento.value, '', '', true));
    filtro.municipio.addEventListener('change', () => seleccionar(filtro.departamento.value, filtro.municipio.value, '', true));
    filtro.zona.addEventListener('change', () => {
        const propia = zonas.find(({ id }) => String(id) === filtro.zona.value);
        if (propia && !coincideCartero(propia)) filtroCartero.value = '';
        seleccionar(filtro.departamento.value, filtro.municipio.value, filtro.zona.value, true);
    });
    filtroCartero.addEventListener('change', () => {
        const propia = zonas.find(({ id }) => String(id) === filtro.zona.value);
        const zona = !filtroCartero.value || (propia && coincideCartero(propia)) ? filtro.zona.value : '';
        seleccionar(filtro.departamento.value, filtro.municipio.value, zona);
    });
    element('search').addEventListener('input', renderRecords);
    function iniciarBusqueda() {
        limiteResultados = 15;
        if (buscador.value.trim()) cargarPuertas().catch(() => {});
        mostrarBusqueda();
    }
    buscador.addEventListener('input', iniciarBusqueda);
    buscador.addEventListener('focus', iniciarBusqueda);
    coincidencias.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            buscador.focus();
            coincidencias.hidden = true;
        }
    });
    masResultados.addEventListener('click', () => {
        const anteriores = limiteResultados;
        limiteResultados += 15;
        mostrarBusqueda();
        listaBusqueda.children[anteriores]?.focus();
    });
    buscador.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') coincidencias.hidden = true;
        if (!coincidencias.hidden && event.key === 'ArrowDown') {
            event.preventDefault();
            listaBusqueda.firstElementChild?.focus();
        }
        if (event.key === 'Enter' && !coincidencias.hidden) listaBusqueda.firstElementChild?.click();
    });
    mapa.on('moveend', renderBarrios);
    mapa.on('zoomend', () => municipiosLayer.setStyle(formaMunicipal));
    element('reset').addEventListener('click', () => {
        cuadricula.cerrar();
        element('search').value = '';
        filtroCartero.value = '';
        buscador.value = '';
        coincidencias.hidden = true;
        seleccionar('', '', '', true);
    });

    function openEditor(tipo, record = null, celda = null) {
        if (!registrosCargados) return;
        cuadricula.cerrar();
        gridButton.disabled = true;
        cerrarAjuste();
        stopDrawing();
        mapa.closePopup();
        editing = { tipo, id: record?.id };
        editor.reset();
        if (tipo === 'zona') {
            const asignados = record?.carteros ?? [];
            editing.carteroIds = new Set(asignados.map(({ id }) => id));
            editing.carterosDisponibles = new Map([...asignados.map((cartero) => [cartero.id, cartero]), ...carteros]);
            editing.barriosGuardados = new Map((record?.barrios_referencia ?? []).map((barrio) => [barrio.codigo, barrio]));
            editing.barriosElegidos = new Set(editing.barriosGuardados.keys());
            editing.combinando = editing.barriosElegidos.size > 0;
            if (editing.combinando && soloRutas.checked) soloRutas.click();
            renderCarterosEditor();
        }
        geometria = celda?.geometria ?? record?.geometria?.map((punto) => ({ ...punto })) ?? null;
        element('fields').replaceChildren();
        element('add-field').disabled = false;
        element('editor-title').textContent = record
            ? (tipo === 'zona' ? 'Editar zona' : 'Ficha del terreno')
            : (tipo === 'zona' ? 'Nueva zona' : 'Registrar terreno');
        editor.querySelectorAll('[data-zona]').forEach((item) => { item.hidden = tipo !== 'zona'; });
        editor.querySelectorAll('[data-terreno]').forEach((item) => { item.hidden = tipo !== 'terreno'; });
        const municipio = celda?.municipio ?? record?.municipio ?? filtro.municipio.value;
        const departamento = municipioPorCodigo.get(municipio)?.departamento ?? filtro.departamento.value;
        options(fields.departamento, departamentos, 'Seleccionar departamento', departamento);
        updateEditorPlaces(municipio, celda?.zona ?? (record ? zonaTerreno(record) : filtro.zona.value));
        fields.departamento.disabled = tipo === 'zona' && !!record;
        fields.municipio.disabled = fields.departamento.disabled;
        if (record) {
            for (const key of ['nombre', 'descripcion', 'codigo_catastral', 'direccion', 'superficie_m2', 'latitud', 'longitud', 'observaciones']) {
                fields[key].value = record[key] ?? '';
            }
            for (const field of record.campos ?? []) addField(field);
        }
        fields.nombre.maxLength = tipo === 'zona' ? 120 : 160;
        element('errors').hidden = true;
        element('browse').hidden = true;
        editor.hidden = false;
        const puerta = record && tipo === 'terreno' ? puertaRegistrada(record) : '';
        const placa = element('puerta-ficha');
        placa.hidden = !puerta;
        placa.textContent = puerta ? 'Puerta ' + puerta : '';
        refrescarCombinacion();
        if (record && tipo === 'terreno') zoomTerreno(record);
        else if (record?.geometria?.length || record?.barrios_referencia?.length) zoomTo(departamento, municipio, record);
        fields.nombre.focus({ preventScroll: true });
        if (celda) iniciarAjuste();
        else if (window.matchMedia('(max-width: 767px)').matches) editor.scrollIntoView({ block: 'start' });
    }

    function updateEditorPlaces(municipio, zona) {
        municipalityOptions(fields.municipio, fields.departamento.value, 'Seleccionar municipio', municipio);
        zoneOptions(fields.zona_id, fields.municipio.value, 'Sin zona asignada', zona);
    }

    function closeEditor() {
        cerrarAjuste();
        stopDrawing();
        editing = null;
        geometria = null;
        refrescarCombinacion();
        editor.hidden = true;
        element('browse').hidden = false;
        gridButton.disabled = !registrosCargados;
    }

    function addField(field = {}) {
        const list = element('fields');
        if (list.children.length >= 30) return;
        const row = element('field-template').content.firstElementChild.cloneNode(true);
        const [label, value] = row.querySelectorAll('input');
        label.value = field.nombre ?? '';
        value.value = field.valor ?? '';
        row.querySelector('button').addEventListener('click', () => {
            row.remove();
            element('add-field').disabled = false;
        });
        list.append(row);
        element('add-field').disabled = list.children.length >= 30;
        return label;
    }

    function renderCarterosEditor() {
        if (editing?.tipo !== 'zona') return;
        const consulta = normalize(element('cartero-buscar').value);
        const contenido = document.createDocumentFragment();
        const lista = [...editing.carterosDisponibles.values()].sort((a, b) => a.name.localeCompare(b.name, 'es'));
        for (const cartero of lista) {
            if (!normalize(`${cartero.name} ${cartero.ciudad ?? ''}`).includes(consulta)) continue;
            const opcion = node('label', null, 'catastro-cartero-opcion');
            const casilla = node('input');
            casilla.type = 'checkbox';
            casilla.value = cartero.id;
            casilla.checked = editing.carteroIds.has(cartero.id);
            casilla.addEventListener('change', () => {
                if (casilla.checked) editing.carteroIds.add(cartero.id);
                else editing.carteroIds.delete(cartero.id);
                actualizarCantidadCarteros();
            });
            const detalle = [cartero.ciudad, !carteros.has(cartero.id) && 'No habilitado'].filter(Boolean).join(' · ');
            const etiqueta = node('span', cartero.name);
            if (detalle) etiqueta.append(node('small', detalle));
            opcion.append(casilla, etiqueta);
            contenido.append(opcion);
        }
        if (!contenido.childNodes.length) {
            contenido.append(node('p', lista.length ? 'No hay coincidencias.' : 'No hay carteros habilitados.', 'catastro-empty'));
        }
        element('cartero-opciones').replaceChildren(contenido);
        actualizarCantidadCarteros();
    }

    function actualizarCantidadCarteros() {
        const total = editing.carteroIds.size;
        element('cartero-cantidad').textContent = total === 1 ? '1 cartero seleccionado' : `${total} carteros seleccionados`;
    }

    function renderBarriosEditor() {
        const lista = element('combine-list');
        const municipio = fields.municipio.value;
        const consulta = normalize(element('combine-search').value);
        const disponibles = new Map();
        for (const barrio of barriosPorMunicipio.get(municipio) ?? []) {
            if (barrio.contorno) disponibles.set(barrio.codigo, barrio);
        }
        for (const barrio of editing.barriosGuardados.values()) {
            if (!disponibles.has(barrio.codigo)) disponibles.set(barrio.codigo, { ...barrio, municipio, contorno: true });
        }
        const contenido = document.createDocumentFragment();
        for (const barrio of [...disponibles.values()].sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'))) {
            const nombre = [barrio.nombre, barrio.unidad && `UV ${barrio.unidad}`].filter(Boolean).join(' · ');
            if (!normalize(nombre).includes(consulta)) continue;
            const etiqueta = node('label', null, 'catastro-cartero-opcion');
            const casilla = node('input');
            casilla.type = 'checkbox';
            casilla.value = barrio.codigo;
            casilla.checked = editing.barriosElegidos.has(barrio.codigo);
            casilla.addEventListener('change', () => alternarBarrio(barrio));
            etiqueta.append(casilla, node('span', nombre));
            contenido.append(etiqueta);
        }
        if (!contenido.childNodes.length) {
            const aviso = municipio ? 'No se encontraron barrios con perímetro.' : 'Elige un municipio para ver sus barrios.';
            contenido.append(node('p', aviso, 'catastro-empty'));
        }
        const scroll = lista.scrollTop;
        const foco = lista.contains(document.activeElement) ? document.activeElement.value : null;
        lista.replaceChildren(contenido);
        lista.scrollTop = scroll;
        if (foco) [...lista.querySelectorAll('input')].find((input) => input.value === foco)?.focus({ preventScroll: true });
    }

    function refrescarCombinacion() {
        const activa = !!editing?.combinando;
        element('combine-options').hidden = !activa;
        element('combine').setAttribute('aria-pressed', String(activa));
        if (activa) renderBarriosEditor();
        renderDraft();
        renderBarrios();
    }

    function iniciarCombinacion() {
        cerrarAjuste();
        stopDrawing();
        editing.combinando = true;
        if (soloRutas.checked) soloRutas.click();
        const barrioActual = barrios.get(filtro.zona.value);
        if (!editing.barriosElegidos.size && barrioActual?.contorno && barrioActual.municipio === fields.municipio.value) {
            editing.barriosElegidos.add(barrioActual.codigo);
        }
        if (!element('layer-zonas').checked) element('layer-zonas').click();
        refrescarCombinacion();
    }

    function seleccionarMunicipioEditor(codigo, centrar = true) {
        const municipio = municipioPorCodigo.get(codigo);
        if (municipio) fields.departamento.value = municipio.departamento;
        updateEditorPlaces(codigo);
        if (centrar) zoomTo(fields.departamento.value, fields.municipio.value);
        refrescarCombinacion();
    }

    function alternarBarrio(barrio) {
        if (!barrio.contorno) {
            showMessage(element('errors'), 'Elige un barrio con perímetro en el mapa.');
            return;
        }
        if (!fields.municipio.value) seleccionarMunicipioEditor(barrio.municipio, false);
        if (fields.municipio.value !== barrio.municipio) return;
        element('errors').hidden = true;
        if (editing.barriosElegidos.has(barrio.codigo)) editing.barriosElegidos.delete(barrio.codigo);
        else editing.barriosElegidos.add(barrio.codigo);
        renderBarriosEditor();
        renderDraft();
    }

    element('new-zone').addEventListener('click', () => openEditor('zona'));
    element('new-group').addEventListener('click', () => {
        openEditor('zona');
        iniciarCombinacion();
    });
    element('combine').addEventListener('click', iniciarCombinacion);
    element('combine-search').addEventListener('input', renderBarriosEditor);
    element('combine-search').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') event.preventDefault();
    });
    element('cartero-buscar').addEventListener('input', renderCarterosEditor);
    element('cartero-buscar').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') event.preventDefault();
    });
    element('edit-zone').addEventListener('click', () => openEditor('zona', zonas.find(({ id }) => String(id) === filtro.zona.value)));
    element('new-terrain').addEventListener('click', () => openEditor('terreno'));
    element('cancel').addEventListener('click', closeEditor);
    element('add-field').addEventListener('click', () => addField()?.focus());
    fields.departamento.addEventListener('change', () => {
        editing?.barriosElegidos?.clear();
        seleccionarMunicipioEditor('');
    });
    fields.municipio.addEventListener('change', () => {
        editing?.barriosElegidos?.clear();
        seleccionarMunicipioEditor(fields.municipio.value);
    });
    for (const field of [fields.latitud, fields.longitud]) field.addEventListener('input', renderDraft);

    function renderDraft() {
        preview.clearLayers();
        const combinado = editing?.combinando && !dibujo;
        mapElement.classList.toggle('catastro-map-combining', !!combinado);
        const points = dibujo?.puntos ?? (combinado ? null : geometria);
        const hasPosition = fields.latitud.value !== '' && fields.longitud.value !== '' && fields.latitud.validity.valid && fields.longitud.validity.valid;
        const style = { color: '#08776d', fillOpacity: .28, weight: 3, interactive: false, pane: 'borrador' };
        formaBorrador = locationLayer(points, hasPosition ? +fields.latitud.value : null, hasPosition ? +fields.longitud.value : null, style);
        formaBorrador?.addTo(preview);
        if (combinado) {
            const formas = [...editing.barriosElegidos].map((codigo) => editing.barriosGuardados.get(codigo)?.geometria
                ?? contornosBarrios.get(`ref:${codigo}`)?.geometry).filter(Boolean);
            if (formas.length) L.geoJSON(formas, { ...style, style }).addTo(preview);
        }
        if (dibujo?.mode === 'polygon') {
            for (const point of points) L.circleMarker(point, { ...style, radius: 3, fillOpacity: 1 }).addTo(preview);
            if (points.length === 2) L.polyline(points, style).addTo(preview);
        }
        const totalBarrios = combinado ? editing.barriosElegidos.size : 0;
        element('geometry-summary').textContent = combinado ? (totalBarrios === 1 ? '1 barrio seleccionado.' : `${totalBarrios} barrios seleccionados.`)
            : geometria?.length ? `Perímetro de ${geometria.length} vértices.`
            : hasPosition ? 'Punto ubicado en el mapa.' : 'Sin ubicación marcada.';
        element('clear-geometry').hidden = combinado || !geometria?.length;
        element('adjust').hidden = combinado || !geometria?.length || !!dibujo || !!ajuste;
    }

    function actualizarSeleccionVertice() {
        verticesLayer.eachLayer((marker) => marker.getElement()?.classList.toggle('is-selected', marker.options.indice === ajuste.seleccion));
        element('remove-vertex').disabled = ajuste.seleccion == null || geometria.length <= 3;
    }

    function dibujarControlesVertices() {
        verticesLayer.clearLayers();
        const icono = (className, size, html = '') => L.divIcon({
            className, html, iconSize: [size, size], iconAnchor: [size / 2, size / 2],
        });
        geometria.forEach((punto, indice) => {
            const nombre = `Vértice ${indice + 1}`;
            const vertice = L.marker(punto, {
                pane: 'vertices', icon: icono('catastro-vertex', 18), title: nombre, indice, draggable: true, zIndexOffset: 1000,
            }).addTo(verticesLayer);
            vertice.getElement()?.setAttribute('aria-label', nombre);
            vertice.on('click', () => {
                ajuste.seleccion = indice;
                actualizarSeleccionVertice();
            });
            vertice.on('dragstart', () => {
                ajuste.seleccion = indice;
                actualizarSeleccionVertice();
            });
            vertice.on('drag', () => {
                geometria[indice] = coordenada(vertice.getLatLng().wrap());
                formaBorrador.setLatLngs(geometria);
            });
            vertice.on('dragend', dibujarControlesVertices);

            if (geometria.length >= 500) return;
            const siguiente = geometria[(indice + 1) % geometria.length];
            const mitad = [(punto.lat + siguiente.lat) / 2, (punto.lng + siguiente.lng) / 2];
            const titulo = `Añadir vértice después del punto ${indice + 1}`;
            const nuevo = L.marker(mitad, {
                pane: 'vertices', icon: icono('catastro-midpoint', 16, '+'), title: titulo,
            }).addTo(verticesLayer);
            nuevo.getElement()?.setAttribute('aria-label', titulo);
            nuevo.on('click', () => {
                geometria.splice(indice + 1, 0, coordenada(nuevo.getLatLng()));
                ajuste.seleccion = indice + 1;
                renderDraft();
                dibujarControlesVertices();
            });
        });
        actualizarSeleccionVertice();
    }

    function iniciarAjuste() {
        if (!geometria?.length) return;
        stopDrawing();
        ajuste = { seleccion: null };
        element('adjust-bar').hidden = false;
        mapa.fitBounds(L.latLngBounds(geometria), { maxZoom: 20, padding: [45, 65], animate: false });
        renderDraft();
        dibujarControlesVertices();
        if (window.matchMedia('(max-width: 767px)').matches) mapElement.scrollIntoView({ block: 'center' });
    }

    function cerrarAjuste() {
        ajuste = null;
        verticesLayer.clearLayers();
        element('adjust-bar').hidden = true;
    }

    function updateDrawing() {
        element('draw-bar').hidden = !dibujo;
        mapElement.classList.toggle('catastro-map-drawing', !!dibujo);
        if (dibujo) {
            const polygon = dibujo.mode === 'polygon';
            const count = dibujo.puntos.length;
            element('draw-message').textContent = polygon
                ? `Haz clic en cada vértice del perímetro · ${count}`
                : 'Haz clic en el mapa para guardar las coordenadas.';
            element('undo').hidden = !polygon;
            element('undo').disabled = count === 0;
            element('finish').hidden = !polygon;
            element('finish').disabled = count < 3;
        }
        renderDraft();
    }

    function startDrawing(mode) {
        cerrarAjuste();
        dibujo = { mode, puntos: [] };
        updateDrawing();
        if (window.matchMedia('(max-width: 767px)').matches) mapElement.scrollIntoView({ block: 'center' });
    }

    function stopDrawing() {
        dibujo = null;
        updateDrawing();
    }

    element('pick').addEventListener('click', () => startDrawing('point'));
    element('draw').addEventListener('click', () => startDrawing('polygon'));
    element('adjust').addEventListener('click', iniciarAjuste);
    element('finish-adjust').addEventListener('click', () => {
        cerrarAjuste();
        renderDraft();
        if (window.matchMedia('(max-width: 767px)').matches) editor.scrollIntoView({ block: 'start' });
    });
    element('remove-vertex').addEventListener('click', () => {
        if (!ajuste || ajuste.seleccion == null || geometria.length <= 3) return;
        geometria.splice(ajuste.seleccion, 1);
        ajuste.seleccion = null;
        renderDraft();
        dibujarControlesVertices();
    });
    element('undo').addEventListener('click', () => {
        dibujo?.puntos.pop();
        updateDrawing();
    });
    element('finish').addEventListener('click', () => {
        if (!dibujo || dibujo.puntos.length < 3) return;
        geometria = dibujo.puntos;
        if (editing) editing.combinando = false;
        fields.latitud.value = '';
        fields.longitud.value = '';
        stopDrawing();
        refrescarCombinacion();
    });
    element('stop-drawing').addEventListener('click', stopDrawing);
    element('clear-geometry').addEventListener('click', () => {
        cerrarAjuste();
        geometria = null;
        renderDraft();
    });
    mapa.on('click', ({ latlng }) => {
        if (!dibujo) return;
        const { lat, lng } = latlng.wrap();
        if (dibujo.mode === 'point') {
            fields.latitud.value = lat.toFixed(6);
            fields.longitud.value = lng.toFixed(6);
            geometria = null;
            stopDrawing();
            return;
        }
        const point = { lat: +lat.toFixed(7), lng: +lng.toFixed(7) };
        if (dibujo.puntos.length < 500 && !dibujo.puntos.some((existing) => existing.lat === point.lat && existing.lng === point.lng)) {
            dibujo.puntos.push(point);
            updateDrawing();
        }
    });

    async function request(url, method = 'GET', payload) {
        const response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': settings.token },
            body: payload ? JSON.stringify(payload) : undefined,
        });
        if (response.ok) return response.json();
        const body = await response.json().catch(() => ({}));
        const locked = [401, 419, 423].includes(response.status);
        const error = new Error(locked ? 'La sesión del catastro venció.' : (body.message || 'No se pudo completar la operación.'));
        error.locked = locked;
        error.fields = body.errors;
        throw error;
    }

    editor.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!editing) return;
        if (dibujo) {
            showMessage(element('errors'), 'Termina o cancela el dibujo antes de guardar.', true);
            return;
        }
        const { tipo, id } = editing;
        const isZone = tipo === 'zona';
        if (isZone && editing.combinando && !editing.barriosElegidos.size) {
            showMessage(element('errors'), 'Selecciona al menos un barrio con perímetro para crear tu zona.', true);
            return;
        }
        const path = isZone ? settings.zonas : settings.terrenos;
        const value = (name) => fields[name].value.trim() || null;
        const payload = { municipio: value('municipio'), nombre: value('nombre'), geometria };
        if (isZone) {
            payload.descripcion = value('descripcion');
            payload.cartero_ids = [...editing.carteroIds];
            payload.barrio_ids = editing.combinando ? [...editing.barriosElegidos] : [];
            if (editing.combinando) payload.geometria = null;
        } else {
            const zona = value('zona_id');
            const referencia = zona?.startsWith('ref:');
            payload.zona_id = referencia ? null : zona;
            payload.zona_referencia = referencia ? zona.slice(4) : null;
            for (const key of ['codigo_catastral', 'direccion', 'superficie_m2', 'latitud', 'longitud', 'observaciones']) {
                payload[key] = value(key);
            }
            payload.campos = [...element('fields').children].map((row) => {
                const [nombre, valor] = row.querySelectorAll('input');
                return { nombre: nombre.value.trim(), valor: valor.value.trim() };
            }).filter(({ nombre, valor }) => nombre || valor);
        }
        const submit = element('submit');
        cerrarAjuste();
        renderDraft();
        submit.disabled = true;
        element('cancel').disabled = true;
        element('errors').hidden = true;
        try {
            const record = await request(id ? `${path}/${id}` : path, id ? 'PUT' : 'POST', payload);
            const current = isZone ? zonas : terrenos;
            const index = current.findIndex((item) => item.id === record.id);
            if (index < 0) current.push(record);
            else current[index] = record;
            current.sort((first, second) => first.nombre.localeCompare(second.nombre, 'es'));
            actualizarIndiceBusqueda();
            if (isZone) {
                cargarFiltroCarteros();
                if (!coincideCartero(record)) filtroCartero.value = '';
            }
            closeEditor();
            element('search').value = '';
            seleccionar(record.municipio.slice(0, 2), record.municipio, isZone ? record.id : zonaTerreno(record), isZone);
            if (!isZone) zoomTerreno(record);
            showMessage(status, isZone ? 'Zona guardada.' : 'Terreno guardado.');
        } catch (error) {
            const errors = element('errors');
            if (error.fields) {
                const list = node('ul');
                for (const message of new Set(Object.values(error.fields).flat())) list.append(node('li', message));
                errors.replaceChildren(list);
                errors.hidden = false;
            } else {
                showMessage(errors, error.message, true, error.locked);
            }
        } finally {
            submit.disabled = false;
            element('cancel').disabled = false;
        }
    });

    async function cargarRegistros() {
        const reintentar = element('reintentar-registros');
        if (errorCargandoRegistros) showMessage(status, '');
        errorCargandoRegistros = false;
        reintentar.hidden = true;
        renderRecords();
        try {
            const records = await request(settings.registros);
            zonas = records.zonas;
            terrenos = records.terrenos;
            for (const cartero of records.carteros ?? []) carteros.set(cartero.id, cartero);
            cargarFiltroCarteros();
            registrosCargados = true;
            actualizarIndiceBusqueda();
            gridButton.disabled = false;
            element('new-zone').disabled = false;
            element('new-group').disabled = !barrios.size;
            element('new-terrain').disabled = false;
            seleccionar(filtro.departamento.value, filtro.municipio.value, filtro.zona.value);
        } catch (error) {
            errorCargandoRegistros = true;
            actualizarIndiceBusqueda();
            renderRecords();
            const message = error.locked ? error.message : 'No se pudieron cargar las zonas y terrenos del catastro.';
            showMessage(status, message, true, error.locked);
            reintentar.hidden = !!error.locked;
        }
    }

    element('new-terrain').disabled = true;
    element('reintentar-registros').addEventListener('click', cargarRegistros);
    cargarRegistros();

    leerCartografia(settings.geojson).then((data) => {
        municipiosLayer.addData(data);
        if (filtro.departamento.value && !filtro.zona.value && !editing && !mapa.getPane('popupPane').childElementCount) {
            zoomTo(filtro.departamento.value, filtro.municipio.value);
        }
    }).catch(() => showMessage(status, 'No se pudieron cargar los límites municipales.', true));

    leerCartografia(`${settings.barrios}/catalogo.json`).then((catalogo) => {
        for (const [codigo, datos] of Object.entries(catalogo)) {
            const id = `ref:${codigo}`;
            const unidad = /-uv-(.+)$/.exec(codigo)?.[1].toUpperCase();
            const barrio = { ...datos, id, codigo, unidad };
            barrios.set(id, barrio);
            if (!barriosPorMunicipio.has(barrio.municipio)) barriosPorMunicipio.set(barrio.municipio, []);
            barriosPorMunicipio.get(barrio.municipio).push(barrio);
        }
        estadoBarrios = 'listo';
        actualizarIndiceBusqueda();
        element('new-group').disabled = !registrosCargados;
        if (editing) {
            updateEditorPlaces(fields.municipio.value, fields.zona_id.value);
            refrescarCombinacion();
        }
        seleccionar(filtro.departamento.value, filtro.municipio.value, filtro.zona.value);
    }).catch(() => {
        estadoBarrios = 'error';
        actualizarIndiceBusqueda();
        showMessage(status, 'No se pudo cargar el catálogo de barrios de Bolivia.', true);
    });
})();
