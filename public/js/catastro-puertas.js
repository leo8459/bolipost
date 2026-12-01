export function crearCapaPuertas(L, mapa, info, cargar) {
    const capa = L.layerGroup();
    let puertas;
    let cargando = false;
    const zoomCalle = 17;

    async function mostrar() {
        capa.clearLayers();
        if (!mapa.hasLayer(capa)) return;
        if (mapa.getZoom() < zoomCalle) {
            info.textContent = 'Acerca el mapa hasta una calle para ver sus números de puerta.';
            return;
        }
        if (!puertas) {
            if (cargando) return;
            cargando = true;
            info.textContent = 'Cargando números de puerta…';
            try {
                puertas = await cargar();
            } catch {
                if (mapa.hasLayer(capa) && mapa.getZoom() >= zoomCalle) {
                    info.textContent = 'No se pudieron cargar los números. Mueve el mapa para reintentar.';
                }
                return;
            } finally {
                cargando = false;
            }
            return mostrar();
        }

        const vista = mapa.getBounds();
        const ocupados = [];
        let total = 0;
        for (const [lat, lng, numero] of puertas) {
            if (lat < vista.getSouth()) continue;
            if (lat > vista.getNorth()) break; // El extracto está ordenado por latitud.
            if (lng < vista.getWest() || lng > vista.getEast()) continue;
            total++;
            const punto = mapa.latLngToContainerPoint([lat, lng]);
            const anchoMedio = (numero.length * 9 + 16) / 2;
            const espacio = L.bounds(punto.subtract([anchoMedio, 13]), punto.add([anchoMedio, 13]));
            if (ocupados.some((otro) => otro.intersects(espacio))) continue;
            ocupados.push(espacio);
            const texto = document.createElement('span');
            texto.textContent = numero;
            L.tooltip({ direction: 'center', className: 'catastro-puerta', opacity: 1 })
                .setLatLng([lat, lng]).setContent(texto).addTo(capa);
        }
        if (!total) {
            info.textContent = 'Esta parte del mapa aún no tiene números de puerta registrados en OpenStreetMap.';
        } else {
            const cantidad = total.toLocaleString('es-BO');
            info.textContent = (total === 1 ? '1 número de puerta en esta vista.' : `${cantidad} números de puerta en esta vista.`)
                + (ocupados.length < total && mapa.getZoom() < mapa.getMaxZoom() ? ' Acércate para separar las etiquetas.' : '');
        }
    }

    capa.on('add', () => {
        info.hidden = false;
        mapa.on('moveend', mostrar);
        mostrar();
    });
    capa.on('remove', () => {
        info.hidden = true;
        mapa.off('moveend', mostrar);
        capa.clearLayers();
    });
    return capa;
}
