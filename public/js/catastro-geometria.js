export function contieneAnillo(anillo, lat, lng) {
    let dentro = false;
    for (let i = 0, j = anillo.length - 1; i < anillo.length; j = i++) {
        const [x, y] = anillo[i];
        const [anteriorX, anteriorY] = anillo[j];
        if ((y > lat) !== (anteriorY > lat) && lng < (anteriorX - x) * (lat - y) / (anteriorY - y) + x) {
            dentro = !dentro;
        }
    }
    return dentro;
}

export function contieneGeoJSON(geometria, { lat, lng }) {
    const poligonos = geometria.type === 'MultiPolygon' ? geometria.coordinates : [geometria.coordinates];
    return poligonos.some(([exterior, ...huecos]) => contieneAnillo(exterior, lat, lng)
        && !huecos.some((anillo) => contieneAnillo(anillo, lat, lng)));
}

export function verticesDeCelda(proyeccion, posicion, lado, crearPunto) {
    const centro = proyeccion.project(posicion);
    const x = Math.floor(centro.x / lado) * lado;
    const y = Math.floor(centro.y / lado) * lado;
    return [[x, y], [x + lado, y], [x + lado, y + lado], [x, y + lado]]
        .map(([este, norte]) => proyeccion.unproject(crearPunto(este, norte)));
}

export function crearCuadricula(L, mapa, { boton, opciones, tamano, ayuda }, alElegir) {
    const proyeccion = L.CRS.EPSG3857;
    const pane = mapa.createPane('cuadricula');
    pane.style.zIndex = 435;
    pane.style.pointerEvents = 'none';
    const lineas = L.polyline([], {
        pane: 'cuadricula', interactive: false, color: '#155c67', weight: 1, opacity: .6, dashArray: '3 3',
    }).addTo(mapa);
    const resaltado = L.polygon([], {
        pane: 'cuadricula', interactive: false, color: '#08665e', weight: 2, opacity: 1, fillOpacity: .27,
    }).addTo(mapa);
    let activa = false;
    let visible = false;

    const lado = () => Number(tamano.value);
    const desproyectar = (x, y) => proyeccion.unproject(L.point(x, y));
    const zoomMinimo = () => Math.ceil(2 * Math.log2(15 * 2 * Math.PI * 6378137 / (256 * lado()))) / 2;

    function render() {
        visible = activa && mapa.getZoom() >= zoomMinimo();
        mapa.getContainer().classList.toggle('catastro-map-grid', visible);
        resaltado.setLatLngs([]);
        if (!visible) {
            lineas.setLatLngs([]);
            if (activa) ayuda.textContent = 'Acércate a una zona del mapa para elegir una celda.';
            return;
        }

        ayuda.textContent = 'Selecciona una celda en el mapa para registrar un terreno.';
        const vista = mapa.getBounds();
        const inferior = proyeccion.project(vista.getSouthWest());
        const superior = proyeccion.project(vista.getNorthEast());
        const paso = lado();
        const segmentos = [];
        for (let x = Math.floor(inferior.x / paso) * paso; x <= superior.x; x += paso) {
            segmentos.push([desproyectar(x, inferior.y), desproyectar(x, superior.y)]);
        }
        for (let y = Math.floor(inferior.y / paso) * paso; y <= superior.y; y += paso) {
            segmentos.push([desproyectar(inferior.x, y), desproyectar(superior.x, y)]);
        }
        lineas.setLatLngs(segmentos);
    }

    function cambiarEstado(encendida) {
        activa = encendida;
        boton.setAttribute('aria-pressed', String(activa));
        opciones.hidden = !activa;
        if (activa && mapa.getZoom() >= 13 && mapa.getZoom() < zoomMinimo()) mapa.setZoom(zoomMinimo());
        render();
    }

    function elegir(posicion) {
        if (!visible) return;
        const vertices = verticesDeCelda(proyeccion, posicion, lado(), L.point);
        const centro = L.latLngBounds(vertices).getCenter();
        cambiarEstado(false);
        alElegir(vertices, centro);
    }

    boton.addEventListener('click', () => cambiarEstado(!activa));
    tamano.addEventListener('change', () => cambiarEstado(activa));
    mapa.on('moveend', render);
    mapa.on('click', ({ latlng }) => elegir(latlng));
    mapa.on('mousemove', ({ latlng }) => {
        if (visible) resaltado.setLatLngs(verticesDeCelda(proyeccion, latlng, lado(), L.point));
    });
    mapa.getContainer().addEventListener('mouseleave', () => resaltado.setLatLngs([]));
    mapa.getContainer().addEventListener('keydown', (event) => {
        if (!visible || event.target !== mapa.getContainer() || event.key !== 'Enter') return;
        event.preventDefault();
        elegir(mapa.getCenter());
    });

    return {
        seleccionando: () => visible,
        cerrar: () => cambiarEstado(false),
        enfocar(posicion) {
            if (!activa) return false;
            mapa.setView(posicion, Math.max(zoomMinimo(), mapa.getZoom()));
            return true;
        },
    };
}
