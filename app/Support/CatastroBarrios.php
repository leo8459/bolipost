<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class CatastroBarrios
{
    public static function catalogo(): array
    {
        return self::leer('catalogo.json');
    }

    public static function componentes(string $municipio, array $codigos, array $guardados): array
    {
        $porCodigo = array_column($guardados, null, 'codigo');
        $nuevos = array_diff($codigos, array_keys($porCodigo));
        if ($nuevos) {
            $catalogo = self::catalogo();
            $faltantes = array_fill_keys($nuevos, true);
            foreach ($nuevos as $codigo) {
                if (($catalogo[$codigo]['municipio'] ?? null) !== $municipio || ! $catalogo[$codigo]['contorno']) {
                    throw ValidationException::withMessages(['barrio_ids' => 'Selecciona barrios con perímetro del mismo municipio.']);
                }
            }

            $archivo = self::leer(substr($municipio, 0, 2).'.geojson');
            foreach ($archivo['features'] as $feature) {
                $codigo = $feature['properties']['codigo'];
                if (! isset($faltantes[$codigo])) {
                    continue;
                }
                $porCodigo[$codigo] = [
                    'codigo' => $codigo,
                    'nombre' => $catalogo[$codigo]['nombre'],
                    'geometria' => $feature['geometry'],
                ];
                unset($faltantes[$codigo]);
            }

            if ($faltantes) {
                throw ValidationException::withMessages(['barrio_ids' => 'Faltan los límites de uno o más barrios seleccionados.']);
            }
        }

        return array_map(fn (string $codigo): array => $porCodigo[$codigo], $codigos);
    }

    private static function leer(string $archivo): array
    {
        return json_decode(file_get_contents(public_path('data/catastro/barrios/'.$archivo)), true, flags: JSON_THROW_ON_ERROR);
    }
}
