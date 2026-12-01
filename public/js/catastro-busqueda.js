function normalizar(texto) {
    return String(texto ?? '').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
        .replace(/[#°,º]/g, ' ').replace(/\s+/g, ' ').trim();
}

export function indexarCatastro({ departamentos, municipios, barrios, zonas, terrenos, carteros, puertas }) {
    const indice = [];
    const lugares = new Map(municipios.map((m) => [m.codigo, m]));
    const zonasPorId = new Map(zonas.map((z) => [z.id, z]));
    const unir = (partes) => partes.filter((valor) => valor != null && valor !== '').join(' · ');
    function agregar(tipo, registro, titulo, municipio, detalle, claves, otros = []) {
        const lugar = lugares.get(municipio);
        const ubicacion = [...new Set([lugar?.nombre, lugar?.nombreDepartamento])];
        const descripcion = unir([detalle, ...ubicacion]);
        const item = {
            tipo, registro, titulo, descripcion, municipio,
            claves: claves.filter((c) => c != null && c !== '').map(normalizar),
            texto: normalizar(unir([tipo, titulo, descripcion, municipio, lugar?.provincia, ...claves, ...otros])),
        };
        indice.push(item);
        return item;
    }
    for (const d of departamentos) agregar('Departamento', d, d.nombre, '', '', [d.nombre, d.codigo]);
    for (const m of municipios) {
        agregar('Municipio', m, m.nombre, m.codigo, 'INE ' + m.codigo, [m.nombre, m.codigo], [m.capital, m.superficie]);
    }
    for (const b of barrios.values()) {
        agregar('Barrio', b, b.nombre, b.municipio, b.unidad && 'UV ' + b.unidad, [b.nombre, b.codigo],
            [b.fuente, b.latitud, b.longitud, b.poblacion, b.viviendas]);
    }
    for (const c of carteros.values()) {
        agregar('Cartero', c, c.name, '', c.ciudad, [c.name, c.id]);
    }
    for (const z of zonas) {
        const carteros = (z.carteros ?? []).flatMap((c) => [c.name, c.ciudad]);
        agregar('Zona', z, z.nombre, z.municipio, unir((z.carteros ?? []).map((c) => c.name)), [z.nombre, z.id],
            [z.descripcion, z.superficie_aproximada_m2, ...carteros, ...(z.barrios_referencia ?? []).map((b) => b.nombre)]);
    }
    for (const t of terrenos) {
        const zona = zonasPorId.get(t.zona_id) ?? barrios.get('ref:' + t.zona_referencia);
        agregar('Terreno', t, t.nombre, t.municipio, unir([t.codigo_catastral, t.direccion, zona?.nombre]),
            [t.nombre, t.codigo_catastral, t.direccion, t.id], [t.observaciones, t.superficie_m2, t.latitud, t.longitud,
                ...(t.campos ?? []).flatMap((c) => [c.nombre, c.valor]), ...(zona?.carteros ?? []).map((c) => c.name)]);
    }
    for (const puerta of puertas) {
        const [lat, lng, numero, calle, municipio, barrio] = puerta;
        const referencia = !calle || !municipio ? [lat, lng].join(', ') : '';
        const item = agregar('Puerta', puerta, 'Puerta ' + numero, municipio, unir([calle, barrio]), [numero, calle]);
        item.coordenadas = [String(lat), String(lng)];
        item.descripcion = unir([item.descripcion, referencia]);
    }
    return indice;
}

export function buscarEnCatastro(indice, entrada, municipioPreferido) {
    const consulta = normalizar(entrada);
    if (!consulta) return [];
    const palabras = consulta.split(' ');
    const resultados = [];
    for (const item of indice) {
        if (!palabras.every((p) => item.texto.includes(p) || item.coordenadas?.some((c) => c.startsWith(p)))) continue;
        let prioridad = 0;
        for (const clave of item.claves) {
            if (clave === consulta) prioridad = Math.max(prioridad, 5);
            else if (palabras.includes(clave)) prioridad = Math.max(prioridad, 4);
            else if (clave.startsWith(consulta)) prioridad = Math.max(prioridad, 3);
            else if (palabras.some((p) => clave.includes(p))) prioridad = Math.max(prioridad, 1);
        }
        resultados.push({ item, orden: prioridad * 2 + Number(!!municipioPreferido && item.municipio === municipioPreferido) });
    }
    return resultados.sort((a, b) => b.orden - a.orden).map(({ item }) => item);
}
