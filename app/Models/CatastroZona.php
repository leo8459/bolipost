<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CatastroZona extends Model
{
    protected $table = 'catastro_zonas';

    protected $fillable = ['municipio', 'nombre', 'descripcion', 'geometria', 'barrios_referencia'];

    protected $casts = ['geometria' => 'array', 'barrios_referencia' => 'array'];

    protected $hidden = ['created_at', 'updated_at'];

    protected $appends = ['superficie_aproximada_m2'];

    protected function superficieAproximadaM2(): Attribute
    {
        return Attribute::get(function (): ?float {
            if ($this->barrios_referencia) {
                $superficie = 0;
                foreach ($this->barrios_referencia as $barrio) {
                    $geometria = $barrio['geometria'];
                    $poligonos = $geometria['type'] === 'Polygon' ? [$geometria['coordinates']] : $geometria['coordinates'];
                    foreach ($poligonos as $poligono) {
                        $superficie += $this->areaAnillo($poligono[0]);
                        foreach (array_slice($poligono, 1) as $hueco) {
                            $superficie -= $this->areaAnillo($hueco);
                        }
                    }
                }

                return round($superficie, 2);
            }

            $vertices = $this->geometria ?? [];

            return count($vertices) < 3 ? null : round($this->areaAnillo(array_map(
                fn (array $vertice): array => [$vertice['lng'], $vertice['lat']],
                $vertices,
            )), 2);
        });
    }

    private function areaAnillo(array $vertices): float
    {
        // Approximate spherical area, Chamberlain and Duquette (JPL 07-03).
        $radio = 6_371_008.8;
        $total = count($vertices);
        $suma = 0.0;
        foreach ($vertices as $index => [$lng, $lat]) {
            [$siguienteLng, $siguienteLat] = $vertices[($index + 1) % $total];
            $deltaLongitud = deg2rad($siguienteLng - $lng);
            $deltaLongitud = atan2(sin($deltaLongitud), cos($deltaLongitud));
            $suma += $deltaLongitud * (sin(deg2rad($lat)) + sin(deg2rad($siguienteLat)));
        }

        return abs($suma) * $radio ** 2 / 2;
    }

    /** Referencias de cobertura para el Catastro. */
    public function carteros(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'catastro_zona_carteros', 'zona_id', 'user_id')
            ->withTrashed()
            ->select('users.id', 'users.name', 'users.ciudad')
            ->orderBy('users.name');
    }
}
