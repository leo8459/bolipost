"""Prepare Hogaria's 2026-10 neighborhood layers for the Catastro map."""

import csv
import hashlib
import json
import sys
from collections import defaultdict
from pathlib import Path
from urllib.request import urlopen

BASE = "https://images.hogaria.com/geodata/2026-10/"
FILES = {
    "barrios.geojson": "442084e4e3c79e1340be4e40b0e250176f7363bfd0671c21c93cbfaa19c822b5",
    "barrios_puntos.geojson": "16629d4d1fc08fd1d97cbe70d543feeaf258444e96c129c8c9e220b6073ba84f",
}
ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "public/data/catastro/barrios"


def polygons(geometry):
    kind = geometry["type"]
    if kind == "Polygon":
        yield geometry["coordinates"]
    elif kind == "MultiPolygon":
        yield from geometry["coordinates"]
    elif kind == "GeometryCollection":
        for part in geometry["geometries"]:
            yield from polygons(part)


def save(name, data):
    (OUTPUT / name).write_text(
        json.dumps(data, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8"
    )


def main():
    with (ROOT / "resources/data/catastro/municipios.csv").open(encoding="utf-8") as handle:
        municipios = {row["codigo_ine"] for row in csv.DictReader(handle)}

    catalog = {}
    boundaries = defaultdict(list)
    for filename, expected in FILES.items():
        if len(sys.argv) > 1:
            data = (Path(sys.argv[1]) / filename).read_bytes()
        else:
            with urlopen(BASE + filename, timeout=60) as response:
                data = response.read()
        if hashlib.sha256(data).hexdigest() != expected:
            raise ValueError(f"Unexpected SHA-256 for {filename}")

        for feature in json.loads(data)["features"]:
            props = feature["properties"]
            code = props["codigo"]
            municipio = props["municipio_ine"]
            if filename == "barrios_puntos.geojson" and code in catalog:
                code += "-punto"
            if municipio not in municipios or code in catalog:
                raise ValueError(f"Unmatched municipality or duplicate neighborhood: {code}")
            shapes = list(polygons(feature["geometry"]))
            catalog[code] = {
                "municipio": municipio,
                "nombre": props["nombre"],
                "latitud": props["latitud"],
                "longitud": props["longitud"],
                "contorno": bool(shapes),
                "fuente": props["fuente"],
                "poblacion": props["poblacion"],
                "viviendas": props["viviendas"],
            }
            if shapes:
                boundaries[municipio[:2]].append({
                    "type": "Feature",
                    "properties": {"codigo": code},
                    "geometry": {"type": "MultiPolygon", "coordinates": shapes},
                })

    OUTPUT.mkdir(parents=True, exist_ok=True)
    save("catalogo.json", dict(sorted(catalog.items())))
    for departamento, features in sorted(boundaries.items()):
        save(f"{departamento}.geojson", {"type": "FeatureCollection", "features": features})
    print(f"{sum(map(len, boundaries.values()))} polygons and {len(catalog)} named places in {len(boundaries)} departments")


if __name__ == "__main__":
    main()
