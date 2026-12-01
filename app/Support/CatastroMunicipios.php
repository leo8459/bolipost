<?php

namespace App\Support;

use Illuminate\Support\Str;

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

    public static function departamentoParaRegional(array $municipios, ?string $regional): ?string
    {
        $regional = Str::upper(Str::ascii(trim((string) $regional)));
        $departamento = match ($regional) {
            'SUCRE' => 'CHUQUISACA',
            'TRINIDAD' => 'BENI',
            'COBIJA' => 'PANDO',
            default => $regional,
        };

        foreach ($municipios as $municipio) {
            if (Str::upper(Str::ascii($municipio['nombreDepartamento'])) === $departamento) {
                return $municipio['departamento'];
            }
        }

        return null;
    }
}
