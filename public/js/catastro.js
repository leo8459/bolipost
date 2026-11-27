import { contieneAnillo, contieneGeoJSON, crearCuadricula } from './catastro-geometria.js';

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
    const buscadorBarrio = element('search-barrio');
    const resultadosBarrio = element('barrio-results');
    const barrios = new Map();
    const barriosPorMunicipio = new Map();
    const archivosBarrios = new Map();
    const contornosBarrios = new Map();
    let vistaBarrios = '';
    let zonas = [];
    let terrenos = [];
    let registrosCargados = false;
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
    const mapa = L.map(mapElement, { minZoom: 4, maxZoom: 22, zoomSnap: 0.5, zoomControl: false });
    L.control.zoom({ position: 'topright', zoomInTitle: 'Acercar', zoomOutTitle: 'Alejar' }).addTo(mapa);
    L.control.scale({ imperial: false }).addTo(mapa);
    const bolivia = L.latLngBounds([[-22.91, -69.66], [-9.67, -57.45]]);
    mapa.fitBounds(bolivia, { padding: [18, 18] });
    const base = L.tileLayer(settings.tiles, {
        maxNativeZoom: 19,
        maxZoom: 22,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    });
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
    const barriosLayer = L.layerGroup().addTo(zonasLayer);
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

    for (const [name, layer] of [
        ['base', base], ['mun', municipiosLayer], ['zonas', zonasLayer], ['terrenos', terrenosLayer],
    ]) {
        const checkbox = element(`layer-${name}`);
        const toggle = () => checkbox.checked ? mapa.addLayer(layer) : mapa.removeLayer(layer);
        checkbox.addEventListener('change', toggle);
        toggle();
    }
    element('layer-zonas').addEventListener('change', renderBarrios);

    function coordenada({ lat, lng }) {
        return { lat: +lat.toFixed(7), lng: +lng.toFixed(7) };
    }

    function capturandoMapa() {
        return dibujo || ajuste || cuadricula.seleccionando();
    }

    function ubicacionDeCelda(centro) {
        const codigoSeleccionado = filtro.municipio.value;
        const coincide = (layer) => layer?.getBounds().contains(centro)
            && contieneGeoJSON(layer.feature.geometry, centro);
        const municipio = coincide(shapes.get(codigoSeleccionado)) ? codigoSeleccionado
            : [...shapes].find(([, layer]) => coincide(layer))?.[0] ?? (shapes.size ? '' : codigoSeleccionado);
        const zonaPropia = zonas.find((zona) => zona.municipio === municipio && zona.geometria?.length
            && contieneAnillo(zona.geometria.map(({ lat, lng }) => [lng, lat]), centro.lat, centro.lng));
        const barrio = (barriosPorMunicipio.get(municipio) ?? []).find(({ id }) => {
            const geometriaBarrio = contornosBarrios.get(id)?.geometry;
            return geometriaBarrio && contieneGeoJSON(geometriaBarrio, centro);
        });
        const idSeleccionado = filtro.zona.value;
        const propiaSeleccionada = zonas.find(({ id }) => String(id) === idSeleccionado);
        const seleccionSinContorno = barrios.get(idSeleccionado)?.contorno === false
            || (propiaSeleccionada && !propiaSeleccionada.geometria?.length);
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
        if (zona?.geometria?.length) {
            bounds.extend(L.latLngBounds(zona.geometria));
        } else if (selectedPolygon) {
            bounds.extend(selectedPolygon.getBounds());
        } else if (departamento) {
            for (const [codigo, layer] of shapes) {
                if (codigo.startsWith(departamento)) bounds.extend(layer.getBounds());
            }
        }
        if (bounds.isValid()) mapa.fitBounds(bounds, { padding: [24, 24], maxZoom: zona ? 18 : 13 });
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
        barrioInfo.hidden = !currentBarrio && (!currentTown || !barrios.size);
        if (currentBarrio) {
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

    function selectBarrio(barrio) {
        buscadorBarrio.value = barrio.nombre;
        resultadosBarrio.hidden = true;
        if (!element('layer-zonas').checked) element('layer-zonas').click();
        seleccionar(barrio.municipio.slice(0, 2), barrio.municipio, barrio.id, true);
    }

    function buscarBarrios() {
        const consulta = normalize(buscadorBarrio.value);
        resultadosBarrio.hidden = consulta.length < 2;
        if (resultadosBarrio.hidden) return;

        const terms = consulta.split(/\s+/);
        const coincidencias = [...barrios.values()].filter((barrio) => terms.every((term) => barrio.busqueda.includes(term)));
        coincidencias.sort((a, b) => (b.busqueda === consulta) - (a.busqueda === consulta)
            || Number(b.contorno) - Number(a.contorno) || a.nombre.localeCompare(b.nombre, 'es'));
        const content = document.createDocumentFragment();
        for (const barrio of coincidencias.slice(0, 12)) {
            const town = municipioPorCodigo.get(barrio.municipio);
            const button = node('button', null, 'catastro-result');
            button.type = 'button';
            const label = node('span');
            label.append(node('strong', barrio.nombre),
                node('small', [town.nombre, town.nombreDepartamento, barrio.unidad && `UV ${barrio.unidad}`,
                    !barrio.contorno && 'Punto'].filter(Boolean).join(' · ')));
            button.append(label);
            button.addEventListener('click', () => selectBarrio(barrio));
            content.append(button);
        }
        if (!coincidencias.length) content.append(node('p', 'No se encontraron barrios con ese nombre.', 'catastro-empty'));
        resultadosBarrio.replaceChildren(content);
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
        }).catch(() => showMessage(status, 'No se pudieron cargar algunos contornos de barrios. Se muestran sus puntos de referencia.', true));
        archivosBarrios.set(departamento, carga);
    }

    function renderBarrios() {
        if (!barrios.size || !element('layer-zonas').checked) return;

        const { departamento, municipio, zona } = filtro;
        const selected = barrios.get(zona.value);
        const detallado = !!municipio.value || mapa.getZoom() >= 10;
        const etiquetas = mapa.getZoom() >= 15;
        const bounds = mapa.getBounds().pad(.3);
        const lugares = municipio.value ? barriosPorMunicipio.get(municipio.value) ?? [] : [...barrios.values()];
        const visibles = lugares.filter((barrio) => (!departamento.value || barrio.municipio.startsWith(departamento.value))
            && (!detallado || municipio.value || bounds.contains([barrio.latitud, barrio.longitud])));
        const clave = JSON.stringify([detallado, etiquetas, zona.value, visibles.map(({ id }) => id)]);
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
                        if (!capturandoMapa()) seleccionar(town.departamento, town.codigo, '', true);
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
                if (!capturandoMapa()) selectBarrio(barrio);
            }).addTo(barriosLayer);
            if (destacado) layer.bringToFront?.();
        }
    }

    function renderRecords() {
        const { departamento, municipio, zona } = filtro;
        const insideArea = (record) => (!departamento.value || record.municipio.startsWith(departamento.value))
            && (!municipio.value || record.municipio === municipio.value);
        const search = normalize(element('search').value).split(/\s+/);
        const found = terrenos.filter((terreno) => insideArea(terreno)
            && (!zona.value || zonaTerreno(terreno) === zona.value)
            && search.every((word) => normalize([terreno.nombre, terreno.codigo_catastral, terreno.direccion].join(' ')).includes(word)));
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
            button.append(summary, node('span', '›'));
            button.addEventListener('click', () => openEditor('terreno', terreno));
            content.append(button);
            drawTerreno(terreno);
        }
        if (!found.length) {
            const message = !registrosCargados ? 'Cargando terrenos…' : terrenos.length
                ? 'No hay terrenos para esta búsqueda.' : 'Todavía no hay terrenos registrados.';
            content.append(node('p', message, 'catastro-empty'));
        }
        feed.replaceChildren(content);
        element('count').textContent = count;
        zonasLayer.eachLayer((layer) => {
            if (layer !== barriosLayer) zonasLayer.removeLayer(layer);
        });
        for (const item of zonas) {
            if (!item.geometria?.length || !insideArea(item) || (zona.value && zona.value !== String(item.id))) continue;
            const layer = L.polygon(item.geometria, styleZona).addTo(zonasLayer);
            layer.bindTooltip(node('span', item.nombre), { sticky: true });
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
    seleccionar();
    filtro.departamento.addEventListener('change', () => seleccionar(filtro.departamento.value, '', '', true));
    filtro.municipio.addEventListener('change', () => seleccionar(filtro.departamento.value, filtro.municipio.value, '', true));
    filtro.zona.addEventListener('change', () => seleccionar(filtro.departamento.value, filtro.municipio.value, filtro.zona.value, true));
    element('search').addEventListener('input', renderRecords);
    buscadorBarrio.addEventListener('input', buscarBarrios);
    buscadorBarrio.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') resultadosBarrio.hidden = true;
        if (event.key === 'Enter' && !resultadosBarrio.hidden) resultadosBarrio.querySelector('button')?.click();
    });
    mapa.on('moveend', renderBarrios);
    mapa.on('zoomend', () => municipiosLayer.setStyle(formaMunicipal));
    element('reset').addEventListener('click', () => {
        cuadricula.cerrar();
        element('search').value = '';
        buscadorBarrio.value = '';
        resultadosBarrio.hidden = true;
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
        renderDraft();
        if (record && tipo === 'terreno') zoomTerreno(record);
        else if (record?.geometria?.length) zoomTo(departamento, municipio, record);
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
        preview.clearLayers();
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

    element('new-zone').addEventListener('click', () => openEditor('zona'));
    element('edit-zone').addEventListener('click', () => openEditor('zona', zonas.find(({ id }) => String(id) === filtro.zona.value)));
    element('new-terrain').addEventListener('click', () => openEditor('terreno'));
    element('cancel').addEventListener('click', closeEditor);
    element('add-field').addEventListener('click', () => addField()?.focus());
    fields.departamento.addEventListener('change', () => {
        updateEditorPlaces();
        zoomTo(fields.departamento.value, '');
    });
    fields.municipio.addEventListener('change', () => {
        if (!fields.departamento.value) fields.departamento.value = municipioPorCodigo.get(fields.municipio.value)?.departamento ?? '';
        updateEditorPlaces(fields.municipio.value);
        zoomTo(fields.departamento.value, fields.municipio.value);
    });
    for (const field of [fields.latitud, fields.longitud]) field.addEventListener('input', renderDraft);

    function renderDraft() {
        preview.clearLayers();
        const points = dibujo?.puntos ?? geometria;
        const hasPosition = fields.latitud.value !== '' && fields.longitud.value !== '' && fields.latitud.validity.valid && fields.longitud.validity.valid;
        const style = { color: '#08776d', fillOpacity: .28, weight: 3, interactive: false, pane: 'borrador' };
        formaBorrador = locationLayer(points, hasPosition ? +fields.latitud.value : null, hasPosition ? +fields.longitud.value : null, style);
        formaBorrador?.addTo(preview);
        if (dibujo?.mode === 'polygon') {
            for (const point of points) L.circleMarker(point, { ...style, radius: 3, fillOpacity: 1 }).addTo(preview);
            if (points.length === 2) L.polyline(points, style).addTo(preview);
        }
        element('geometry-summary').textContent = geometria?.length ? `Perímetro de ${geometria.length} vértices.`
            : hasPosition ? 'Punto ubicado en el mapa.' : 'Sin ubicación marcada.';
        element('clear-geometry').hidden = !geometria?.length;
        element('adjust').hidden = !geometria?.length || !!dibujo || !!ajuste;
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
        fields.latitud.value = '';
        fields.longitud.value = '';
        stopDrawing();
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
        const path = isZone ? settings.zonas : settings.terrenos;
        const value = (name) => fields[name].value.trim() || null;
        const payload = { municipio: value('municipio'), nombre: value('nombre'), geometria };
        if (isZone) payload.descripcion = value('descripcion');
        else {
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

    element('new-zone').disabled = true;
    element('new-terrain').disabled = true;
    request(settings.registros).then((records) => {
        zonas = records.zonas;
        terrenos = records.terrenos;
        registrosCargados = true;
        gridButton.disabled = false;
        element('new-zone').disabled = false;
        element('new-terrain').disabled = false;
        seleccionar(filtro.departamento.value, filtro.municipio.value, filtro.zona.value);
    }).catch((error) => {
        feed.replaceChildren(node('p', 'No se pudieron cargar las fichas.', 'catastro-empty'));
        showMessage(status, error.message, true, error.locked);
    });

    leerCartografia(settings.geojson).then((data) => {
        municipiosLayer.addData(data);
        if (filtro.departamento.value && !filtro.zona.value && !editing) zoomTo(filtro.departamento.value, filtro.municipio.value);
    }).catch(() => showMessage(status, 'No se pudieron cargar los límites municipales.', true));

    leerCartografia(`${settings.barrios}/catalogo.json`).then((catalogo) => {
        for (const [codigo, datos] of Object.entries(catalogo)) {
            const id = `ref:${codigo}`;
            const unidad = /-uv-(.+)$/.exec(codigo)?.[1].toUpperCase();
            const barrio = { ...datos, id, codigo, unidad, busqueda: normalize(`${datos.nombre}${unidad ? ` UV ${unidad}` : ''}`) };
            barrios.set(id, barrio);
            if (!barriosPorMunicipio.has(barrio.municipio)) barriosPorMunicipio.set(barrio.municipio, []);
            barriosPorMunicipio.get(barrio.municipio).push(barrio);
        }
        buscadorBarrio.disabled = false;
        if (editing) updateEditorPlaces(fields.municipio.value, fields.zona_id.value);
        seleccionar(filtro.departamento.value, filtro.municipio.value, filtro.zona.value);
    }).catch(() => showMessage(status, 'No se pudo cargar el catálogo de barrios de Bolivia.', true));
})();
