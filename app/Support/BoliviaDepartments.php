<?php

namespace App\Support;

final class BoliviaDepartments
{
    public const LABELS = [
        'LA PAZ' => 'La Paz',
        'COCHABAMBA' => 'Cochabamba',
        'SANTA CRUZ' => 'Santa Cruz',
        'ORURO' => 'Oruro',
        'POTOSI' => 'Potosí',
        'TARIJA' => 'Tarija',
        'SUCRE' => 'Chuquisaca (Sucre)',
        'TRINIDAD' => 'Beni (Trinidad)',
        'COBIJA' => 'Pando (Cobija)',
    ];

    private const ALIASES = [
        'LA PAZ' => ['EL ALTO'],
        'COCHABAMBA' => ['COCHABAMBA IVIRGARZAMA'],
        'SANTA CRUZ' => ['SANTA CRUZ DE LA SIERRA'],
        'POTOSI' => ['POTOSÍ'],
        'SUCRE' => ['CHUQUISACA'],
        'TRINIDAD' => ['BENI', 'RIBERALTA', 'RURRENABAQUE', 'TRINIDAD-RIBERALTA'],
        'COBIJA' => ['PANDO'],
    ];

    public static function aliases(string $department): array
    {
        return [$department, ...(self::ALIASES[$department] ?? [])];
    }

    public static function forLocation(?string $location): ?string
    {
        $location = mb_strtoupper(trim((string) $location));

        foreach (array_keys(self::LABELS) as $department) {
            if (in_array($location, self::aliases($department), true)) {
                return $department;
            }
        }

        return null;
    }
}
