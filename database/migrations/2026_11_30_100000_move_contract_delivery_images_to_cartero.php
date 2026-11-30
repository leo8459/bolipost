<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RETURN_STATES = ['DEVOLUCION', 'DEVOLUCIÓN', 'DEVOLUCIÃ“N'];

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('LOCK TABLE paquetes_contrato IN SHARE ROW EXCLUSIVE MODE');
        }

        Schema::table('cartero', function (Blueprint $table) {
            $table->text('imagen_contrato_anterior')->nullable();
        });

        if (Schema::hasColumn('cartero', 'foto')) {
            DB::table('cartero')
                ->whereNotNull('id_paquetes_contrato')
                ->whereNotNull('foto')
                ->where('foto', '<>', '')
                ->whereRaw("NULLIF(imagen, '') IS NULL")
                ->update(['imagen' => DB::raw('foto')]);
        }

        // Conserva una foto adicional solo si el paquete tiene evidencia distinta
        // y la columna correspondiente de la asignación ya contiene una foto.
        DB::statement(<<<'SQL'
            WITH fotos AS (
                SELECT p.id, p.imagen,
                       COALESCE(UPPER(TRIM(e.nombre_estado)) IN (?, ?, ?), FALSE) AS devolucion
                FROM paquetes_contrato p
                LEFT JOIN estados e ON e.id = p.estados_id
                WHERE p.imagen IS NOT NULL AND p.imagen <> ''
            )
            UPDATE cartero AS c
            SET imagen = CASE WHEN NOT f.devolucion AND NULLIF(c.imagen, '') IS NULL
                              THEN f.imagen ELSE c.imagen END,
                imagen_devolucion = CASE WHEN f.devolucion AND NULLIF(c.imagen_devolucion, '') IS NULL
                                         THEN f.imagen ELSE c.imagen_devolucion END,
                imagen_contrato_anterior = CASE
                    WHEN f.devolucion AND NULLIF(c.imagen_devolucion, '') IS NOT NULL THEN f.imagen
                    WHEN NOT f.devolucion AND NULLIF(c.imagen, '') IS NOT NULL THEN f.imagen
                    ELSE c.imagen_contrato_anterior END
            FROM fotos f
            WHERE c.id_paquetes_contrato = f.id
              AND f.imagen <> COALESCE(c.imagen, '')
              AND f.imagen <> COALESCE(c.imagen_devolucion, '')
            SQL, self::RETURN_STATES);

        // Una evidencia de ventanilla puede existir sin un cartero asignado.
        DB::statement(<<<'SQL'
            INSERT INTO cartero (id_paquetes_contrato, id_estados, imagen, imagen_devolucion, created_at, updated_at)
            SELECT p.id,
                   COALESCE(p.estados_id, (SELECT id FROM estados WHERE UPPER(TRIM(nombre_estado)) = 'SOLICITUD' ORDER BY id LIMIT 1)),
                   CASE WHEN UPPER(TRIM(e.nombre_estado)) IN (?, ?, ?) THEN NULL ELSE p.imagen END,
                   CASE WHEN UPPER(TRIM(e.nombre_estado)) IN (?, ?, ?) THEN p.imagen ELSE NULL END,
                   p.created_at, p.updated_at
            FROM paquetes_contrato p
            LEFT JOIN estados e ON e.id = p.estados_id
            WHERE p.imagen IS NOT NULL AND p.imagen <> ''
              AND NOT EXISTS (SELECT 1 FROM cartero c WHERE c.id_paquetes_contrato = p.id)
            SQL, [...self::RETURN_STATES, ...self::RETURN_STATES]);

        Schema::table('paquetes_contrato', function (Blueprint $table) {
            $table->dropColumn('imagen');
        });
    }

    public function down(): void
    {
        Schema::table('paquetes_contrato', function (Blueprint $table) {
            $table->text('imagen')->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE paquetes_contrato AS p
            SET imagen = COALESCE(
                c.imagen_contrato_anterior,
                CASE WHEN p.estados_id IN (
                    SELECT id FROM estados WHERE UPPER(TRIM(nombre_estado)) IN (?, ?, ?)
                ) THEN COALESCE(NULLIF(c.imagen_devolucion, ''), NULLIF(c.imagen, ''))
                  ELSE NULLIF(c.imagen, '') END
            )
            FROM cartero AS c
            WHERE c.id_paquetes_contrato = p.id
            SQL, self::RETURN_STATES);

        Schema::table('cartero', function (Blueprint $table) {
            $table->dropColumn('imagen_contrato_anterior');
        });
    }
};
