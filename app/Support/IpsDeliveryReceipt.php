<?php

namespace App\Support;

class IpsDeliveryReceipt
{
    public static function confirmed(array $package, int $office): bool
    {
        $event = (int) ($package['operational_event_cd'] ?? $package['event_cd'] ?? 0);
        $currentOffice = (int) ($package['operational_office_cd'] ?? $package['office_cd'] ?? -1);

        return $currentOffice === $office
            && ($package['destination_country'] ?? '') === 'BO'
            && empty($package['terminal'])
            && in_array((int) ($package['state_cd'] ?? -1), [0, 8], true)
            && in_array($event, [32, 36, 39, 74, 75], true)
            && ($event === 32 || ($package['destination_receipt_confirmed'] ?? false) === true);
    }

    /** History must be ordered from the most recent event to the oldest. */
    public static function fromHistory(iterable $events, int $office): bool
    {
        foreach ($events as $event) {
            $code = (int) data_get($event, 'EVENT_TYPE_CD', 0);
            $eventOffice = (int) data_get($event, 'EVENT_OFFICE_CD', -1);
            if ($code === 32) {
                return $eventOffice === $office;
            }
            if (in_array($code, [13, 30, 31, 34, 35, 37, 38, 72, 76, 1251], true)
                || (in_array($code, [36, 39, 74, 75], true) && $eventOffice !== $office)) {
                return false;
            }
        }

        return false;
    }

    public static function canDeliverAfterAttempt(array $package, int $office): bool
    {
        return in_array('DELIVER_AFTER_ATTEMPT', $package['allowed_actions'] ?? [], true)
            && (int) ($package['operational_event_cd'] ?? $package['event_cd'] ?? 0) === 36
            && (int) ($package['state_cd'] ?? -1) === 0
            && self::confirmed($package, $office);
    }

    public static function canDeliverAfterCustoms(array $package, int $office): bool
    {
        return in_array('DELIVER_AFTER_CUSTOMS', $package['allowed_actions'] ?? [], true)
            && (int) ($package['operational_office_cd'] ?? $package['office_cd'] ?? 0) === $office
            && in_array((int) ($package['operational_event_cd'] ?? $package['event_cd'] ?? 0), [31, 34], true)
            && (int) ($package['state_cd'] ?? -1) === 1
            && empty($package['terminal']);
    }

    public static function restrict(array $package, int $office, bool $warehouseDelivery = false): array
    {
        if ($warehouseDelivery && self::canDeliverAfterCustoms($package, $office)) {
            $package['customs_counter_delivery'] = true;
            $package['allowed_actions'] = array_values(array_unique([...$package['allowed_actions'], 'EMI']));
            unset($package['delivery_block_reason']);

            return $package;
        }
        if (! self::confirmed($package, $office)) {
            $package['allowed_actions'] = array_values(array_diff($package['allowed_actions'] ?? [], ['EMI']));
            $event = (int) ($package['operational_event_cd'] ?? $package['event_cd'] ?? 0);
            if ($event === 73) {
                $officeName = trim((string) ($package['office_name'] ?? ''));
                $location = $officeName !== '' ? ' en '.$officeName : ' en la oficina registrada';
                $package['delivery_block_reason'] = 'IPS marca el paquete como retenido en el punto de entrega (evento 73)'.$location.'. Consulta a esa oficina antes de confirmar la entrega.';

                return $package;
            }
            $package['delivery_block_reason'] = $event === 37
                ? 'Este paquete ya fue entregado en IPS (evento 37).'
                : 'Primero debes recibir el paquete en esta oficina (evento 32). Después podrás registrar la baja.';
        } elseif ($warehouseDelivery && self::canDeliverAfterAttempt($package, $office)) {
            $package['allowed_actions'] = array_values(array_unique([...$package['allowed_actions'], 'EMI']));
        }

        return $package;
    }
}
