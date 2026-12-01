<?php

namespace App\Support;

use App\Models\Bitacora;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class BitacoraSpecialCode
{
    public const DUPLICATE_MESSAGE = 'Ya existe una bitácora registrada para este código especial.';

    public static function exists(string $code): bool
    {
        return Bitacora::query()
            ->useWritePdo()
            ->whereRaw('trim(upper(cod_especial)) = upper(?)', [trim($code)])
            ->exists();
    }

    public static function ensureAvailable(string $code, string $message = self::DUPLICATE_MESSAGE): void
    {
        if (self::exists($code)) {
            throw ValidationException::withMessages(['cod_especial' => $message]);
        }
    }

    public static function create(array $attributes, string $message = self::DUPLICATE_MESSAGE): Bitacora
    {
        $code = $attributes['cod_especial'];

        return self::synchronized($code, function () use ($code, $attributes, $message): Bitacora {
            self::ensureAvailable($code, $message);

            return Bitacora::query()->create($attributes);
        });
    }

    public static function synchronized(string $code, Closure $write): mixed
    {
        $connection = (new Bitacora)->getConnection();
        $code = trim($code);

        if ($connection->getDriverName() === 'pgsql') {
            return $connection->transaction(function () use ($connection, $code, $write) {
                // Keep the code locked until the transaction commits or rolls back.
                $connection->selectOne(
                    'select pg_advisory_xact_lock(hashtext(?), hashtext(upper(cast(? as text))))',
                    ['bitacoras.cod_especial', $code],
                    false
                );

                return $write();
            });
        }

        $key = 'bitacoras.cod_especial:' . hash('sha256', mb_strtoupper($code));

        return Cache::lock($key, 30)->block(5, fn () => $connection->transaction($write));
    }
}
