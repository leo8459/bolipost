<?php

namespace App\Support;

class CatastroMunicipios
{
    public static function catalogo(): array
    {
        $archivo = new \SplFileObject(resource_path('data/catastro/municipios.csv'));
        $archivo->setCsvControl(',', '"', '');
        $archivo->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::DROP_NEW_LINE);

        $municipios = [];
        foreach ($archivo as $indice => $fila) {
            if ($indice === 0 || ! is_array($fila) || count($fila) !== 9) {
                continue;
            }

            [$codigo, $departamento, $nombreDepartamento, , $provincia, , $nombre, $capital, $superficie] = $fila;
            $municipios[] = [
                'codigo' => $codigo,
                'departamento' => $departamento,
                'nombreDepartamento' => $nombreDepartamento,
                'provincia' => $provincia,
                'nombre' => $nombre,
                'capital' => $capital,
                'superficie' => (float) $superficie,
            ];
        }

        return $municipios;
    }
}
