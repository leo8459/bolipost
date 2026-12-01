"""Uso: python scripts/catastro_puertas.py bolivia.osm.pbf (requiere osmium y shapely)."""

import argparse
import json
import re
from pathlib import Path

import osmium
from shapely import STRtree, from_wkb
from shapely.geometry import Point, shape
from shapely.prepared import prep


def main():
    parser = argparse.ArgumentParser(description="Extrae los números de puerta registrados en OpenStreetMap.")
    parser.add_argument("pbf", type=Path)
    args = parser.parse_args()
    clave = "addr:housenumber"
    carpeta = Path(__file__).resolve().parents[1] / "public/data/catastro"
    limite = prep(shape(json.loads((carpeta / "bolivia.geojson").read_text(encoding="utf-8"))["geometry"]))
    identificador = r"(?:[A-Z]{1,2}[- ]?)?\d+(?:\s*-?\s*[A-Z]{1,2})?"
    formato = re.compile(rf"{identificador}(?:\s*[-/;,]\s*{identificador})*", re.IGNORECASE)
    objetos = osmium.FileProcessor(args.pbf).with_areas(osmium.filter.KeyFilter(clave))
    geometria = osmium.geom.WKBFactory()
    municipios = json.loads((carpeta / "municipios.geojson").read_text(encoding="utf-8"))["features"]
    codigos = [p["idep"] + p["iprov"] + p["imun"] for p in (f["properties"] for f in municipios)]
    indice_municipios = STRtree([shape(f["geometry"]) for f in municipios])
    catalogo = json.loads((carpeta / "barrios/catalogo.json").read_text(encoding="utf-8"))
    barrios = []
    poligonos = []
    for archivo in sorted((carpeta / "barrios").glob("*.geojson")):
        for f in json.loads(archivo.read_text(encoding="utf-8"))["features"]:
            barrios.append(catalogo[f["properties"]["codigo"]]["nombre"])
            poligonos.append(shape(f["geometry"]))
    indice_barrios = STRtree(poligonos)
    puertas = {}
    for objeto in objetos.with_filter(osmium.filter.KeyFilter(clave)):
        numero = re.sub(r"^(?:#|N°|N\.-|puerta\s+)\s*", "", objeto.tags[clave].strip(), flags=re.IGNORECASE).rstrip(",")
        if not formato.fullmatch(numero):
            continue
        if objeto.is_node():
            lat, lng = objeto.location.lat, objeto.location.lon
        elif objeto.is_area():
            punto = from_wkb(geometria.create_multipolygon(objeto)).representative_point()
            lat, lng = punto.y, punto.x
        else:
            continue
        punto = Point(lng, lat)
        if limite.covers(punto):
            clave_puerta = (round(lat, 6), round(lng, 6), numero)
            calle, municipio, barrio = puertas.get(clave_puerta, ("", "", ""))
            zona = indice_municipios.query(punto, predicate="intersects")
            if len(zona):
                municipio = codigos[min(zona)]
            barrio = objeto.tags.get("addr:suburb") or barrio
            if not barrio:
                candidatos = indice_barrios.query(punto, predicate="intersects")
                if len(candidatos):
                    barrio = barrios[min(candidatos, key=lambda i: poligonos[i].area)]
            calle = objeto.tags.get("addr:street") or objeto.tags.get("addr:place") or calle
            puertas[clave_puerta] = (calle, municipio, barrio)

    if not puertas:
        raise ValueError("El extracto no contiene números de puerta.")
    destino = carpeta / "puertas.json"
    filas = [clave + puertas[clave] for clave in sorted(puertas)]
    destino.write_text(json.dumps(filas, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")
    print(f"{len(puertas)} números de puerta")


if __name__ == "__main__":
    main()
