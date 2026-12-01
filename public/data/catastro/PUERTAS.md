# Números de puerta de Bolivia

Datos © colaboradores de OpenStreetMap, distribuidos bajo la Open Database License 1.0. [Atribución de OpenStreetMap](https://www.openstreetmap.org/copyright) · [Licencia ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/).

`puertas.json` procede del [extracto de Bolivia de Geofabrik del 30 de noviembre de 2026](https://download.geofabrik.de/south-america/bolivia/bolivia-261130.osm.pbf). Cada fila contiene la latitud, la longitud, el número de puerta como texto, la calle o lugar indicado en OSM, el código del municipio y el barrio. Los campos sin referencia quedan vacíos. El municipio se obtiene del contorno municipal del mapa. Para el barrio se usa el nombre registrado en OSM o, en su ausencia, el contorno de barrio más pequeño que contiene el punto. [Fuente de los barrios](barrios/FUENTE.md) · [Límites municipales de Lab TecnoSocial](https://lab-tecnosocial.github.io/municipios-bolivia-2024/).

Para los edificios se usa un punto interior representativo. La numeración alfanumérica y los ceros iniciales se conservan. Se omiten los valores sin numeración reconocible y los puntos fuera del límite referencial del mapa.

Para actualizar el archivo, instala los paquetes Python `osmium` y `shapely`, descarga el extracto y ejecuta `python scripts/catastro_puertas.py bolivia.osm.pbf`. Actualiza la fecha del extracto en esta nota y en la atribución del mapa.
