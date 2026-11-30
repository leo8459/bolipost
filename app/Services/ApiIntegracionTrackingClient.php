<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ApiIntegracionTrackingClient
{
    public function events(string $trackingCode): Collection
    {
        $baseUrl = rtrim(trim((string) config('services.api_integracion.public_tracking_url', '')), '/');
        $code = strtoupper(trim($trackingCode));

        if ($baseUrl === '' || preg_match('/^[A-Z0-9-]{5,30}$/', $code) !== 1) {
            return collect();
        }

        $response = Http::connectTimeout(3)
            ->timeout((int) config('services.api_integracion.timeout', 5))
            ->withOptions([
                'verify' => (bool) config('services.api_integracion.ssl_verify', true),
            ])
            ->acceptJson()
            ->get($baseUrl.'/'.rawurlencode($code), ['locale' => 'es']);

        if ($response->status() === 404) {
            return collect();
        }

        if (! $response->successful()) {
            Log::warning('api_integracion_public_tracking_failed', [
                'http_status' => $response->status(),
            ]);

            return collect();
        }

        $data = $response->json('data');
        if (! is_array($data)) {
            return collect();
        }

        return collect($data['events'] ?? [])
            ->map(fn ($event, int $index) => is_array($event)
                ? $this->transformEvent($event, $code, $index)
                : null)
            ->filter()
            ->values();
    }

    private function transformEvent(array $event, string $trackingCode, int $index): ?object
    {
        $occurredAt = trim((string) ($event['occurred_at'] ?? ''));
        if ($occurredAt === '') {
            return null;
        }

        try {
            $timestamp = Carbon::parse($occurredAt)->timestamp;
        } catch (\Throwable) {
            return null;
        }

        $eventCode = trim((string) ($event['event_code'] ?? ''));
        $status = strtolower(trim((string) ($event['status'] ?? '')));

        return (object) [
            'id' => null,
            'codigo' => $trackingCode,
            'evento_id' => null,
            'codigo_evento' => $eventCode,
            'event_code' => $eventCode,
            'user_id' => null,
            'created_at' => $occurredAt,
            'sort_at' => $occurredAt,
            'timezone_label' => 'UTC',
            'delivery_mode' => null,
            'updated_at' => $occurredAt,
            'nombre_evento' => $this->displayName($status, (string) ($event['status_label'] ?? '')),
            'servicio' => 'TRACKING',
            'tabla_origen' => 'api_integracion',
            'office' => trim((string) ($event['location'] ?? '')),
            'next_office' => '',
            'reason_code' => $event['reason_code'] ?? null,
            'descripcion' => null,
            'ciudad_origen' => null,
            'ciudad_destino' => null,
            'pais_origen_iso2' => null,
            'pais_destino_iso2' => null,
            'pais_origen_nombre' => null,
            'pais_destino_nombre' => null,
            'condition' => '',
            '_sort_ts' => $timestamp,
            '_sort_priority' => $index,
        ];
    }

    private function displayName(string $status, string $fallback): string
    {
        return match ($status) {
            'registrado' => 'Envío registrado',
            'pre_alerta_recibida' => 'Aviso de envío recibido',
            'recibido_api' => 'Recibido por operador',
            'aceptado_en_origen' => 'Paquete recibido del cliente en origen',
            'recibido_centro_clasificacion' => 'Recibido en centro de clasificación',
            'despachado_origen' => 'Despacho desde origen',
            'en_transito' => 'En tránsito',
            'arribado_destino' => 'Arribó a destino',
            'en_proceso_aduana' => 'En proceso de aduana',
            'retenido_aduana' => 'Retenido por aduana',
            'liberado_aduana' => 'Liberado por aduana',
            'disponible_retiro' => 'Listo para recoger en Ventanilla',
            'en_ruta_entrega' => 'Cartero en ruta de entrega',
            'intentos_carteros' => 'Intento fallido de entrega',
            'incidencia_entrega' => 'Incidencia de entrega',
            'en_devolucion' => 'Devolución en curso al remitente',
            'devuelto_remitente' => 'Paquete devuelto al remitente',
            'entregado' => 'Paquete entregado al destinatario',
            'perdido' => 'Paquete perdido',
            default => trim($fallback) !== '' ? trim($fallback) : 'Evento de seguimiento',
        };
    }
}
