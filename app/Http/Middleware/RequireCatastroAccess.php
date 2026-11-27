<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireCatastroAccess
{
    private const SESSION_KEY = 'catastro_access';

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isSuperAdmin()
            && ! $request->session()->has('impersonator_id'), 403);

        if ($mode === 'unlocked' && ! self::isUnlocked($request)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'El catastro está bloqueado. Vuelve a ingresar la contraseña.'], 423)
                : redirect()->route('catastro.index');
        }

        return $next($request);
    }

    public static function isUnlocked(Request $request): bool
    {
        $access = $request->session()->get(self::SESSION_KEY, []);

        return filled(config('catastro.password_hash'))
            && ($access['expires'] ?? 0) > now()->getTimestamp()
            && hash_equals(self::signature($request), $access['signature'] ?? '');
    }

    public static function unlock(Request $request): void
    {
        $request->session()->regenerate(true);
        $request->session()->put(self::SESSION_KEY, [
            'expires' => now()->addMinutes(30)->getTimestamp(),
            'signature' => self::signature($request),
        ]);
    }

    public static function lock(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    private static function signature(Request $request): string
    {
        return hash('sha256', $request->user()->getAuthIdentifier().'|'.config('catastro.password_hash'));
    }
}
