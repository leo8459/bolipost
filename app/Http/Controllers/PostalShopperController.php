<?php

namespace App\Http\Controllers;

use App\Models\PaqueteIntPostalShepper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PostalShopperController extends Controller
{
    private const DESTINOS = [
        'LA PAZ',
        'SANTA CRUZ',
        'COBIJA',
        'TRINIDAD',
        'TARIJA',
        'SUCRE',
        'ORURO',
        'COCHABAMBA',
        'POTOSI',
    ];

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 403);

        $origen = strtoupper(trim((string) $user->ciudad));
        if ($origen === '') {
            $origen = strtoupper(trim((string) $user->name));
        }

        $destinos = self::DESTINOS;
        $userId = (int) $user->id;

        return view('internacional.postal-shopper', compact('origen', 'destinos', 'userId'));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.codigo' => ['required', 'string', 'max:255'],
            'items.*.origen' => ['nullable', 'string', 'max:255'],
            'items.*.destino' => ['required', 'string', Rule::in(self::DESTINOS)],
            'items.*.peso' => ['required', 'numeric', 'min:0.001'],
            'items.*.cantidad' => ['nullable', 'integer', 'min:1'],
            'items.*.direccion_de_origen' => ['nullable', 'string', 'max:255'],
            'items.*.direccion_destinatario' => ['nullable', 'string', 'max:255'],
            'items.*.provincia' => ['nullable', 'string', 'max:255'],
        ]);

        $origen = strtoupper(trim((string) $user->ciudad));
        if ($origen === '') {
            $origen = strtoupper(trim((string) $user->name));
        }

        $items = collect($validated['items'])->map(function (array $item) use ($origen): array {
            return [
                'codigo' => strtoupper((string) preg_replace('/\s+/', '', trim($item['codigo']))),
                'origen' => $origen,
                'destino' => strtoupper(trim($item['destino'])),
                'peso' => (float) $item['peso'],
                'cantidad' => $item['cantidad'] ?? null,
                'direccion_de_origen' => $this->nullableUppercase($item['direccion_de_origen'] ?? null),
                'direccion_destinatario' => $this->nullableUppercase($item['direccion_destinatario'] ?? null),
                'provincia' => $this->nullableUppercase($item['provincia'] ?? null),
            ];
        })->values();

        if ($items->contains(fn (array $item): bool => $item['codigo'] === '' || $item['origen'] === '' || $item['destino'] === '')) {
            return response()->json(['message' => 'Completa codigo, origen y destino en todos los registros.'], 422);
        }

        $duplicateCodes = $items->groupBy('codigo')->filter(fn ($group) => $group->count() > 1)->keys()->all();
        if ($duplicateCodes !== []) {
            return response()->json([
                'message' => 'Hay codigos repetidos en la prelista: '.implode(', ', $duplicateCodes),
            ], 422);
        }

        $codes = $items->pluck('codigo')->all();
        $existingCodes = PaqueteIntPostalShepper::query()
            ->whereIn(DB::raw('trim(upper(codigo))'), $codes)
            ->pluck('codigo')
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->unique()
            ->values();

        if ($existingCodes->isNotEmpty()) {
            return response()->json([
                'message' => 'Estos codigos ya estan registrados: '.$existingCodes->implode(', '),
            ], 422);
        }

        $created = DB::transaction(function () use ($items, $user) {
            return $items->map(function (array $item) use ($user) {
                $package = PaqueteIntPostalShepper::query()->create($item + [
                    'user_id' => (int) $user->id,
                ]);

                return [
                    'id' => (int) $package->id,
                    'codigo' => (string) $package->codigo,
                ];
            });
        });

        return response()->json([
            'success' => true,
            'message' => 'Se registraron '.$created->count().' paquete(s) Postal Shopper correctamente.',
            'items' => $created->values()->all(),
        ]);
    }

    private function nullableUppercase(?string $value): ?string
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }
}
