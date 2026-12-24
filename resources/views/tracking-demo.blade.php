<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TrackingBo | Estatus de Envio</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon-32x32.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Sora:wght@600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Sora:wght@600;700;800&display=swap" rel="stylesheet"></noscript>
    @include('partials.google-analytics-lazy', ['trackingId' => 'G-V3Z5RRF35Y'])
    <link rel="stylesheet" href="{{ asset('css/landing-shared.css') }}">
    <link rel="stylesheet" href="{{ asset('css/preregistro-modal.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tracking-demo.css') }}?v={{ filemtime(public_path('css/tracking-demo.css')) }}">
    @php
        $activeDesignTheme = \App\Support\FestiveDesign::activeTheme();
    @endphp
    @include('partials.festive-design-styles')
</head>
<body @if($activeDesignTheme !== 'off')class="bp-festive design-theme-{{ $activeDesignTheme }} bp-public"@endif>
    @php
        $fechaUltima = \Illuminate\Support\Carbon::parse($ultimoEvento->created_at);
        $servicioActual = strtoupper((string) ($ultimoEvento->servicio ?? 'EMS'));
        $origenLabel = 'Correos de Bolivia';
        $origenIso2 = null;
        $codigoS10 = strtoupper(trim((string) $codigo));
        $esCodigoS10 = preg_match('/^[A-Z]{2}\d{9}[A-Z]{2}$/', $codigoS10) === 1;
        $esCodigoBoliviano = $esCodigoS10 && str_ends_with($codigoS10, 'BO');
        $esTrackingInternacionalExterno = in_array(($fuenteTracking ?? null), ['api', 'mixta'], true) && !$esCodigoBoliviano;

        $pasosOriginales = array_values($trackingProgress['steps']);
        $pasoActualOriginal = (int) $trackingProgress['current_index'];
        $estadoGlobal = $trackingProgress['status'];
        $envioCancelado = $trackingProgress['is_cancelled'];
        $envioEnDevolucion = $trackingProgress['is_returning'] ?? false;
        $codigoEstadoDevolucion = $trackingProgress['return_status_cd'] ?? null;
        $devolucionCompletada = $trackingProgress['is_return_completed'] ?? false;
        $envioEnAduana = $trackingProgress['is_customs'] ?? false;
        $tramoAduanaVentanilla = $trackingProgress['has_customs_counter_flow'] ?? false;
        $gestionAduanaRequerida = $trackingProgress['customs_action_required'] ?? false;
        $respaldoCompraRequerido = $trackingProgress['customs_purchase_proof_required'] ?? false;
        $disponibleParaRecojo = $trackingProgress['is_pickup_available'] ?? false;
        $aduanaDevueltaAlFlujoPostal = $trackingProgress['customs_returned_to_postal_flow'] ?? false;
        $ventanillaEnOtraOficina = $trackingProgress['pickup_at_non_destination_office'] ?? false;
        $envioEnGestionAduanera = $envioEnAduana && !$envioCancelado && !$envioEnDevolucion;
        $envioEnExpedicionHaciaDestino = $tramoAduanaVentanilla
            && $pasoActualOriginal === 3
            && !$disponibleParaRecojo
            && !$envioCancelado
            && !$envioEnDevolucion;

        // Aduana y disponibilidad en Ventanilla son estados distintos. Solo
        // los eventos de disponibilidad deben presentarse como retiro en oficina.
        $pasos = [];
        $indicesPasosVista = [];
        foreach ($pasosOriginales as $indiceOriginal => $pasoOriginal) {
            $pasoVista = in_array($pasoOriginal, ['Aduana', 'Ventanilla = Aduana'], true)
                ? (($indiceOriginal === $pasoActualOriginal && !$disponibleParaRecojo)
                    ? 'Expedicion'
                    : 'Ventanilla')
                : $pasoOriginal;
            $ultimoPasoVista = $pasos !== [] ? $pasos[array_key_last($pasos)] : null;

            if (($pasoVista === 'Ventanilla' && $ultimoPasoVista === 'Ventanilla')
                || ($pasoVista === 'Expedicion' && $ultimoPasoVista === 'Expedicion')) {
                $indicesPasosVista[$indiceOriginal] = count($pasos) - 1;
                continue;
            }

            $indicesPasosVista[$indiceOriginal] = count($pasos);
            $pasos[] = $pasoVista;
        }

        $agregarVentanillaPendiente = $tramoAduanaVentanilla
            && $pasoActualOriginal === 3
            && !$disponibleParaRecojo
            && !$envioCancelado
            && !$envioEnDevolucion
            && !in_array('Ventanilla', $pasos, true);
        if ($agregarVentanillaPendiente) {
            $indiceInsertarVentanilla = array_search('Cartero', $pasos, true);
            if ($indiceInsertarVentanilla === false) {
                $indiceInsertarVentanilla = array_search('Entregado', $pasos, true);
            }
            if ($indiceInsertarVentanilla === false) {
                $indiceInsertarVentanilla = count($pasos);
            }

            array_splice($pasos, $indiceInsertarVentanilla, 0, ['Ventanilla']);
            foreach ($indicesPasosVista as $indiceOriginal => $indiceVista) {
                if ($indiceVista >= $indiceInsertarVentanilla) {
                    $indicesPasosVista[$indiceOriginal]++;
                }
            }
        }

        $pasoActual = $indicesPasosVista[$pasoActualOriginal] ?? 0;
        $idxEntregado = count($pasos) - 1;

        if ($envioEnGestionAduanera || $envioEnExpedicionHaciaDestino) {
            $estadoGlobal = 'En Expedición';
        }

        $ultimoNombre = $envioEnDevolucion
            ? 'El paquete está regresando al remitente.'
            : (($envioEnGestionAduanera || $envioEnExpedicionHaciaDestino)
                ? 'Tu envío continúa su ruta hacia la oficina de destino.'
                : ($ultimoEvento->nombre_evento ?? ('Evento #' . ($ultimoEvento->evento_id ?? '-'))));
        $imagenesPasos = [
            'Admision' => 'admision',
            'Clasificacion' => 'admision',
            'Despacho' => 'despacho',
            'Expedicion' => 'expedision',
            'Ventanilla' => 'ventanilla',
            'Cartero' => 'cartero',
            'Entregado' => 'entregado',
            'Devolución' => 'expedision',
            'Retorno recibido' => 'ventanilla',
            'Devuelto al remitente' => 'entregado',
        ];
        $ayudasPasos = [
            'Admision' => 'Tu envio fue recibido y registrado.',
            'Clasificacion' => 'Tu envio fue recibido y clasificado.',
            'Despacho' => 'Fue preparado para su traslado.',
            'Expedicion' => 'Esta en movimiento dentro de la red postal.',
            'Ventanilla' => 'Etapa de atención en oficina postal.',
            'Cartero' => 'Esta con el cartero para su entrega.',
            'Entregado' => 'La entrega fue confirmada.',
            'Devolución' => 'IPS marcó el envío para devolución al remitente.',
            'Retorno recibido' => 'La oficina de origen recibió el retorno.',
            'Devuelto al remitente' => 'La devolución al remitente fue completada.',
        ];
        if ($envioEnDevolucion) {
            $ayudasPasos['Expedicion'] = 'El envío fue marcado por IPS para devolución al remitente.';
        }
        if ($disponibleParaRecojo) {
            $ayudasPasos['Ventanilla'] = 'Tu envío está disponible para recoger en Ventanilla.';
        } elseif ($ventanillaEnOtraOficina) {
            $ayudasPasos['Ventanilla'] = 'El envío está en una oficina de tránsito. Espera su llegada a la oficina de destino antes de recogerlo.';
        } elseif ($envioEnGestionAduanera || $envioEnExpedicionHaciaDestino) {
            $ayudasPasos['Expedicion'] = $respaldoCompraRequerido
                ? 'Se requiere el respaldo de compra o valor solicitado para que el envío continúe su ruta.'
                : ($gestionAduanaRequerida
                    ? 'El envío requiere completar una gestión antes de continuar hacia la oficina de destino.'
                    : 'El envío continúa su ruta y todavía no está disponible para recoger.');
        } elseif ($aduanaDevueltaAlFlujoPostal) {
            $ayudasPasos['Ventanilla'] = 'Tu envío continúa en la red postal hacia Ventanilla.';
        }
        if ($agregarVentanillaPendiente) {
            $ayudasPasos['Ventanilla'] = 'Paso pendiente: el retiro se habilitará cuando el envío llegue a la oficina de destino.';
        }
        $entregaConfirmada = $estadoGlobal === 'Entregado';

        $normalizarIso2 = function (?string $valor): ?string {
            $iso = strtoupper(trim((string) $valor));
            return preg_match('/^[A-Z]{2}$/', $iso) === 1 ? $iso : null;
        };
        $iso2DesdeCodigoS10 = function (?string $valor) use ($normalizarIso2): ?string {
            $codigo = strtoupper(trim((string) $valor));
            if (preg_match('/^[A-Z]{2}\d{9}[A-Z]{2}$/', $codigo) !== 1) {
                return null;
            }

            return $normalizarIso2(substr($codigo, -2));
        };
        $normalizarNombrePais = function (?string $valor): string {
            $texto = mb_strtoupper(trim((string) $valor));
            if ($texto === '') {
                return '';
            }

            if (class_exists(\Normalizer::class)) {
                $texto = \Normalizer::normalize($texto, \Normalizer::FORM_D) ?: $texto;
                $texto = preg_replace('/\p{Mn}+/u', '', $texto) ?: $texto;
            }

            return preg_replace('/\s+/', ' ', $texto) ?: $texto;
        };
        $mapaPaisesConocidos = [
            'BOLIVIA' => 'BO',
            'PERU' => 'PE',
            'SPAIN' => 'ES',
            'ESPANA' => 'ES',
            'ARGENTINA' => 'AR',
            'BRAZIL' => 'BR',
            'BRASIL' => 'BR',
            'CHILE' => 'CL',
            'UNITED STATES' => 'US',
            'ESTADOS UNIDOS' => 'US',
            'COLOMBIA' => 'CO',
            'PARAGUAY' => 'PY',
            'URUGUAY' => 'UY',
            'ECUADOR' => 'EC',
            'VENEZUELA' => 'VE',
            'MEXICO' => 'MX',
            'FRANCE' => 'FR',
            'FRANCIA' => 'FR',
            'GERMANY' => 'DE',
            'ALEMANIA' => 'DE',
            'ITALY' => 'IT',
            'ITALIA' => 'IT',
            'UNITED KINGDOM' => 'GB',
            'REINO UNIDO' => 'GB',
            'CHINA' => 'CN',
            'JAPAN' => 'JP',
            'JAPON' => 'JP',
            'SOUTH KOREA' => 'KR',
            'COREA DEL SUR' => 'KR',
            'NETHERLANDS (THE)' => 'NL',
            'THE NETHERLANDS' => 'NL',
            'NETHERLANDS' => 'NL',
            'NEDERLAND' => 'NL',
            'PAISES BAJOS' => 'NL',
        ];
        $mapaIso2APais = [
            'BO' => 'Bolivia',
            'PE' => 'Peru',
            'ES' => 'Espana',
            'AR' => 'Argentina',
            'NL' => 'Paises Bajos',
            'CA' => 'Canada',
            'BR' => 'Brasil',
            'CL' => 'Chile',
            'US' => 'Estados Unidos',
            'CO' => 'Colombia',
            'PY' => 'Paraguay',
            'UY' => 'Uruguay',
            'EC' => 'Ecuador',
            'VE' => 'Venezuela',
            'MX' => 'Mexico',
            'FR' => 'Francia',
            'DE' => 'Alemania',
            'IT' => 'Italia',
            'GB' => 'Reino Unido',
            'CN' => 'China',
            'JP' => 'Japon',
            'KR' => 'Corea del Sur',
        ];
        $iso2DesdeNombrePais = function (?string $valor) use ($normalizarNombrePais, $normalizarIso2, $mapaPaisesConocidos): ?string {
            $pais = $normalizarNombrePais($valor);
            if ($pais === '') {
                return null;
            }

            if (isset($mapaPaisesConocidos[$pais])) {
                return $mapaPaisesConocidos[$pais];
            }

            if (!class_exists(\ResourceBundle::class)) {
                return null;
            }

            foreach (['en', 'es', 'fr', 'pt', 'de', 'it'] as $locale) {
                $bundle = \ResourceBundle::create($locale, 'ICUDATA-region');
                if (!$bundle) {
                    continue;
                }

                $countries = $bundle->get('Countries');
                if (!$countries) {
                    continue;
                }

                foreach ($countries as $iso => $label) {
                    $isoCode = $normalizarIso2((string) $iso);
                    if ($isoCode === null) {
                        continue;
                    }

                    if ($normalizarNombrePais((string) $label) === $pais) {
                        return $isoCode;
                    }
                }
            }

            return null;
        };
        $nombrePaisDesdeIso2 = function (?string $valor) use ($normalizarIso2, $mapaIso2APais): ?string {
            $iso = $normalizarIso2($valor);
            if ($iso === null) {
                return null;
            }

            if (isset($mapaIso2APais[$iso])) {
                return $mapaIso2APais[$iso];
            }

            if (!class_exists(\ResourceBundle::class)) {
                return null;
            }

            foreach (['es', 'en', 'fr', 'pt', 'de', 'it'] as $locale) {
                $bundle = \ResourceBundle::create($locale, 'ICUDATA-region');
                if (!$bundle) {
                    continue;
                }

                $countries = $bundle->get('Countries');
                if (!$countries) {
                    continue;
                }

                $label = $countries->get($iso);
                if (is_string($label) && trim($label) !== '') {
                    return trim($label);
                }
            }

            return null;
        };
        $extraerRutaInternacional = function (?string $texto) use ($normalizarIso2, $nombrePaisDesdeIso2): ?array {
            $raw = strtoupper(trim((string) $texto));
            if ($raw === '') {
                return null;
            }

            if (preg_match('/RECEPTACULO|ENVASE|DESPACHO|RUTA/', $raw) !== 1) {
                return null;
            }

            if (preg_match('/([A-Z]{2}[A-Z]{3}[A-Z0-9][A-Z]{2}[A-Z]{3}[A-Z0-9][A-Z0-9]*)/', $raw, $match) !== 1) {
                return null;
            }

            $token = (string) ($match[1] ?? '');
            if (strlen($token) < 12) {
                return null;
            }

            $origenIso2 = $normalizarIso2(substr($token, 0, 2));
            $destinoIso2 = $normalizarIso2(substr($token, 6, 2));

            if ($origenIso2 === null || $destinoIso2 === null) {
                return null;
            }

            if ($nombrePaisDesdeIso2($origenIso2) === null || $nombrePaisDesdeIso2($destinoIso2) === null) {
                return null;
            }

            return [
                'origen' => $origenIso2,
                'destino' => $destinoIso2,
            ];
        };
        $extraerPaisDesdeOffice = function (?string $valor) use ($normalizarNombrePais, $iso2DesdeNombrePais, $nombrePaisDesdeIso2): string {
            $textoOriginal = trim((string) $valor);
            if ($textoOriginal === '') {
                return '';
            }

            $textoNormalizado = $normalizarNombrePais($textoOriginal);

            if (preg_match('/(?:PAIS\s+ORIGEN|COUNTRY\s*ORIGIN)\s*:\s*(.+)$/u', $textoNormalizado, $m) === 1) {
                $paisNormalizado = trim((string) $m[1]);
                $paisIso2 = $iso2DesdeNombrePais($paisNormalizado);

                if ($paisIso2 !== null) {
                    return $nombrePaisDesdeIso2($paisIso2) ?? $paisNormalizado;
                }

                return $paisNormalizado;
            }

            return '';
        };
        $extraerCodigoUpuOficina = function (?string $valor): ?string {
            $textoOriginal = strtoupper(trim((string) $valor));
            if ($textoOriginal === '') {
                return null;
            }

            if (preg_match('/^([A-Z]{2}[A-Z]{3}[A-Z0-9])(?:\b|\s*-)/', $textoOriginal, $match) === 1) {
                return (string) ($match[1] ?? null);
            }

            return null;
        };
        $esEtiquetaUpuRecortable = function (?string $valor) use ($extraerCodigoUpuOficina, $normalizarIso2, $iso2DesdeNombrePais): bool {
            $textoOriginal = trim((string) $valor);
            $codigoUpu = $extraerCodigoUpuOficina($textoOriginal);

            if ($codigoUpu === null || preg_match('/^[A-Z]{2}[A-Z]{3}[A-Z0-9]\s*-\s*(.+)$/u', $textoOriginal, $match) !== 1) {
                return false;
            }

            $etiqueta = trim((string) ($match[1] ?? ''));
            if ($etiqueta === '') {
                return false;
            }

            $isoCodigo = $normalizarIso2(substr($codigoUpu, 0, 2));
            $isoPaisTexto = $iso2DesdeNombrePais($etiqueta);

            if ($isoCodigo !== null && $isoPaisTexto !== null) {
                return $isoCodigo === $isoPaisTexto;
            }

            return true;
        };
        $limpiarEtiquetaOficina = function (?string $valor) use ($extraerPaisDesdeOffice, $extraerCodigoUpuOficina, $esEtiquetaUpuRecortable): string {
            $textoOriginal = trim((string) $valor);
            if ($textoOriginal === '') {
                return '';
            }

            $pais = trim($extraerPaisDesdeOffice($textoOriginal));
            if ($pais !== '') {
                return $pais;
            }

            if ($extraerCodigoUpuOficina($textoOriginal) !== null
                && $esEtiquetaUpuRecortable($textoOriginal)
                && preg_match('/^[A-Z]{2}[A-Z]{3}[A-Z0-9]\s*-\s*(.+)$/u', $textoOriginal, $match) === 1) {
                return trim((string) ($match[1] ?? ''));
            }

            return $textoOriginal;
        };
        $limpiarNombreEvento = function (?string $valor) use ($limpiarEtiquetaOficina, $extraerCodigoUpuOficina, $esEtiquetaUpuRecortable): string {
            $textoOriginal = trim((string) $valor);
            if ($textoOriginal === '') {
                return 'Evento de seguimiento';
            }

            if (preg_match('/^(.*?)-\s*([A-Z]{2}[A-Z]{3}[A-Z0-9]\s*-\s*.+)$/u', $textoOriginal, $match) === 1
                && $extraerCodigoUpuOficina((string) ($match[2] ?? '')) !== null
                && $esEtiquetaUpuRecortable((string) ($match[2] ?? ''))) {
                $prefijo = rtrim(trim((string) ($match[1] ?? '')), '- ');
                $ubicacion = $limpiarEtiquetaOficina((string) ($match[2] ?? ''));

                if ($prefijo !== '' && $ubicacion !== '') {
                    return $prefijo . ' - ' . $ubicacion;
                }
            }

            return $textoOriginal;
        };

        $iso2DesdeOficina = function (?string $texto) use ($normalizarIso2, $extraerPaisDesdeOffice, $iso2DesdeNombrePais, $extraerCodigoUpuOficina): ?string {
            $valor = strtoupper(trim((string) $texto));
            if ($valor === '') {
                return null;
            }

            $paisDesdeOffice = $extraerPaisDesdeOffice($texto);
            if ($paisDesdeOffice !== '') {
                return $iso2DesdeNombrePais($paisDesdeOffice);
            }

            $paisPorNombreDirecto = $iso2DesdeNombrePais($texto);
            if ($paisPorNombreDirecto !== null) {
                return $paisPorNombreDirecto;
            }

            $codigoUpu = $extraerCodigoUpuOficina($valor);
            if ($codigoUpu !== null) {
                return $normalizarIso2(substr($codigoUpu, 0, 2));
            }

            return null;
        };
        $detectarDepartamentoBolivia = function (?string $texto): ?string {
            $valor = mb_strtoupper(trim((string) $texto));
            if ($valor === '') {
                return null;
            }

            $mapa = [
                'LA PAZ' => 'La Paz',
                'ORURO' => 'Oruro',
                'POTOSI' => 'Potosi',
                'COCHABAMBA' => 'Cochabamba',
                'SANTA CRUZ' => 'Santa Cruz',
                'SUCRE' => 'Sucre',
                'TARIJA' => 'Tarija',
                'TRINIDAD' => 'Trinidad',
                'COBIJA' => 'Cobija',
            ];

            foreach ($mapa as $clave => $nombre) {
                if (str_contains($valor, $clave)) {
                    return $nombre;
                }
            }

            return null;
        };
        $eventoOrigen = $eventos->first(function ($item) use ($extraerPaisDesdeOffice) {
            return $extraerPaisDesdeOffice($item->office ?? '') !== '';
        });
        $esOficinaPaisOrigenGenerico = function (?string $texto) use ($extraerPaisDesdeOffice): bool {
            return $extraerPaisDesdeOffice($texto) !== '';
        };
        $paisOrigenExterno = $eventoOrigen ? $extraerPaisDesdeOffice($eventoOrigen->office ?? '') : '';
        $origenExternoIso2 = $eventoOrigen
            ? ($iso2DesdeCodigoS10($eventoOrigen->codigo ?? $codigo) ?? $iso2DesdeNombrePais($paisOrigenExterno))
            : null;
        $ciudadOrigenLocal = trim((string) ($eventos->firstWhere('ciudad_origen')?->ciudad_origen ?? ''));
        $origenIso2DesdeCiudad = $ciudadOrigenLocal !== '' ? $iso2DesdeNombrePais($ciudadOrigenLocal) : null;
        $ciudadOrigenDesdeOficina = $eventos
            ->reverse()
            ->map(function ($item) use ($detectarDepartamentoBolivia) {
                return $detectarDepartamentoBolivia($item->office ?? '')
                    ?? $detectarDepartamentoBolivia($item->next_office ?? '');
            })
            ->first(fn (?string $ciudad) => $ciudad !== null && $ciudad !== '');
        $ciudadOrigenDesdeEventos = $eventos
            ->reverse()
            ->map(function ($item) use ($detectarDepartamentoBolivia) {
                return $detectarDepartamentoBolivia($item->office ?? '')
                    ?? $detectarDepartamentoBolivia($item->next_office ?? '');
            })
            ->first(fn (?string $ciudad) => $ciudad !== null && $ciudad !== '');
        $ciudadDestinoLocal = trim((string) ($eventos->firstWhere('ciudad_destino')?->ciudad_destino ?? ''));
        $ciudadDestinoDesdeOficina = $eventos
            ->map(function ($item) use ($detectarDepartamentoBolivia) {
                return $detectarDepartamentoBolivia($item->office ?? '')
                    ?? $detectarDepartamentoBolivia($item->next_office ?? '');
            })
            ->first(fn (?string $ciudad) => $ciudad !== null && $ciudad !== '');
        $ultimoEventoDestino = $eventos->first();
        $ultimoTextoDestino = mb_strtolower(trim((string) ($ultimoEventoDestino->nombre_evento ?? '')));
        $ultimaOficinaConfirmaRecojo = in_array((int) ($ultimoEventoDestino->codigo_evento ?? 0), [32, 75], true)
            || str_contains($ultimoTextoDestino, 'oficina de entrega')
            || str_contains($ultimoTextoDestino, 'available for collection')
            || str_contains($ultimoTextoDestino, 'collection point for pick-up')
            || str_contains($ultimoTextoDestino, 'collection point for pickup');
        if ($ciudadDestinoLocal === '' && $ultimaOficinaConfirmaRecojo && $ciudadDestinoDesdeOficina) {
            $ciudadDestinoLocal = $ciudadDestinoDesdeOficina;
        }
        $destinoIso2DesdePayload = $normalizarIso2($eventos->firstWhere('pais_destino_iso2')?->pais_destino_iso2 ?? null);
        $destinoNombreDesdePayload = trim((string) ($eventos->firstWhere('pais_destino_nombre')?->pais_destino_nombre ?? ''));
        $destinoIso2DesdeCiudad = $destinoIso2DesdePayload ?? ($ciudadDestinoLocal !== '' ? $iso2DesdeNombrePais($ciudadDestinoLocal) : null);
        $rutaInternacionalSaliente = $eventos
            ->reverse()
            ->map(function ($item) use ($extraerRutaInternacional) {
                foreach ([
                    $item->descripcion ?? null,
                    $item->office ?? null,
                    $item->next_office ?? null,
                ] as $texto) {
                    $ruta = $extraerRutaInternacional($texto);
                    if ($ruta !== null) {
                        return $ruta;
                    }
                }

                return null;
            })
            ->first(function (?array $ruta) {
                return is_array($ruta)
                    && ($ruta['origen'] ?? null) === 'BO'
                    && ($ruta['destino'] ?? null) !== null
                    && ($ruta['destino'] ?? null) !== 'BO';
            });
        $preferirOrigenExterno = $paisOrigenExterno !== '' && $origenExternoIso2 !== 'BO' && !$esCodigoBoliviano;

        if ($esCodigoBoliviano && is_array($rutaInternacionalSaliente)) {
            $origenLabel = $nombrePaisDesdeIso2('BO') ?? 'Bolivia';
            $origenIso2 = 'BO';
        } elseif (!$esCodigoBoliviano && ($iso2DesdeCodigoS10($codigo) ?? null) !== null) {
            // The S10 suffix is the issuing postal administration and is more reliable than a free-text origin.
            $origenIso2 = $iso2DesdeCodigoS10($codigo);
            $origenLabel = $nombrePaisDesdeIso2($origenIso2) ?? $origenIso2;
        } elseif ($preferirOrigenExterno) {
            $origenLabel = $paisOrigenExterno;
            $origenIso2 = $origenExternoIso2;
        } elseif ($origenIso2DesdeCiudad !== null && $origenIso2DesdeCiudad !== 'BO') {
            $origenLabel = $nombrePaisDesdeIso2($origenIso2DesdeCiudad) ?? $ciudadOrigenLocal;
            $origenIso2 = $origenIso2DesdeCiudad;
        } elseif ($ciudadOrigenLocal !== '') {
            $origenLabel = ucwords(mb_strtolower($ciudadOrigenLocal));
            $origenIso2 = 'BO';
        } elseif ($servicioActual === 'CONTRATO' && $ciudadOrigenDesdeEventos) {
            $origenLabel = $ciudadOrigenDesdeEventos;
            $origenIso2 = 'BO';
        } elseif ($ciudadOrigenDesdeOficina) {
            $origenLabel = $ciudadOrigenDesdeOficina;
            $origenIso2 = 'BO';
        } elseif ($eventoOrigen) {
            $origenLabel = $paisOrigenExterno;
            $origenIso2 = $origenExternoIso2;
        } else {
            $origenIso2 = $iso2DesdeCodigoS10($codigo);
            if ($origenIso2 !== null) {
                $origenLabel = $nombrePaisDesdeIso2($origenIso2) ?? $origenIso2;
            }
        }
        $origenNombrePais = $origenIso2 ? (string) ($nombrePaisDesdeIso2($origenIso2) ?? $origenIso2) : '';
        $origenMostrarComoPais = $origenIso2
            && mb_strtolower(trim($origenLabel)) === mb_strtolower(trim($origenNombrePais));

        $destinoIso2Raw = $eventos->flatMap(function ($item) use ($iso2DesdeOficina, $esOficinaPaisOrigenGenerico) {
            $candidatos = [];

            foreach ([$item->office ?? '', $item->next_office ?? ''] as $texto) {
                if ($texto === '' || $esOficinaPaisOrigenGenerico($texto)) {
                    continue;
                }

                $iso = $iso2DesdeOficina($texto);
                if ($iso) {
                    $candidatos[] = strtoupper((string) $iso);
                }
            }

            return $candidatos;
        })->filter()->values();
        $destinoIso2 = $destinoIso2Raw->first(fn ($iso) => strtoupper((string) $iso) !== 'BO')
            ?? $destinoIso2Raw->first();
        $hasEdiInboundSignals = $eventos->contains(function ($item) {
            $nombre = mb_strtolower((string) ($item->nombre_evento ?? ''));
            $fuente = mb_strtolower((string) ($item->tabla_origen ?? ''));
            return str_contains($nombre, '(entrada)')
                || str_contains($nombre, ' entrada ')
                || str_contains($nombre, '(inb)')
                || str_contains($nombre, ' inb')
                || str_contains($fuente, 'ips5db-edi')
                || str_contains($fuente, '-edi');
        });
        $forzarInternacional = $esCodigoS10
            && str_ends_with($codigoS10, 'BO')
            && $ciudadDestinoLocal === ''
            && $hasEdiInboundSignals;
        $destinoDeducidoSoloPorOficinaBoliviana = $esCodigoBoliviano
            && $ciudadDestinoLocal === ''
            && !is_array($rutaInternacionalSaliente)
            && $destinoIso2 === 'BO';
        $esDestinoNacional = !$forzarInternacional
            && !$destinoDeducidoSoloPorOficinaBoliviana
            && (
                ($ciudadDestinoLocal !== '' && $destinoIso2DesdeCiudad === null)
                || $destinoIso2 === 'BO'
                || $servicioActual === 'CONTRATO'
            );
        $esIngresoInternacionalSinDestinoExplicito = !$esCodigoBoliviano
            && $origenIso2 !== null
            && $origenIso2 !== 'BO'
            && $destinoIso2DesdePayload === null
            && $destinoNombreDesdePayload === '';
        $destinoIso2Explicito = $destinoIso2DesdePayload
            ?? $iso2DesdeNombrePais($destinoNombreDesdePayload);
        $destinoEsBolivia = $destinoIso2Explicito === 'BO'
            || $destinoIso2DesdeCiudad === 'BO'
            || ($destinoIso2 === 'BO' && !$destinoIso2Raw->contains(fn ($iso) => strtoupper((string) $iso) !== 'BO'))
            || ($esDestinoNacional && $destinoIso2Explicito === null)
            || $esIngresoInternacionalSinDestinoExplicito;
        $tieneEventosEntradaInternacional = $eventos->contains(function ($evento) {
            $codigoEvento = is_numeric($evento->codigo_evento ?? null) ? (int) $evento->codigo_evento : null;
            $nombreEvento = mb_strtolower((string) ($evento->nombre_evento ?? ''));
            $codigoTag = strtoupper(trim((string) ($evento->event_tag ?? $evento->eventTag ?? $evento->event_code ?? $evento->eventCode ?? '')));

            return in_array($codigoEvento, [31, 34, 38, 76], true)
                || $codigoTag === 'EME'
                || str_contains($nombreEvento, '(inb)')
                || str_contains($nombreEvento, '(entrada)');
        });
        $esIngresoInternacionalBolivia = !is_array($rutaInternacionalSaliente)
            && ($forzarInternacional
                || (!$esCodigoBoliviano
                    && (($origenIso2 !== null && $origenIso2 !== 'BO' && $destinoEsBolivia)
                        || $tieneEventosEntradaInternacional)));
        $destinoCiudadEspecifica = $ciudadDestinoLocal !== ''
            && !in_array(mb_strtolower(trim($ciudadDestinoLocal)), ['bo', 'bolivia', 'plurinational state of bolivia'], true);
        if ($destinoCiudadEspecifica) {
            $destinoBanderaIso2 = $destinoIso2DesdePayload ?? 'BO';
            $destinoLabel = ucwords(mb_strtolower($ciudadDestinoLocal));
        } elseif ($destinoIso2DesdeCiudad !== null) {
            $destinoBanderaIso2 = $destinoIso2DesdeCiudad;
            $destinoLabel = $destinoNombreDesdePayload !== ''
                ? $destinoNombreDesdePayload
                : ($nombrePaisDesdeIso2($destinoBanderaIso2) ?? $ciudadDestinoLocal);
        } elseif ($esIngresoInternacionalSinDestinoExplicito) {
            $destinoBanderaIso2 = 'BO';
            $destinoLabel = 'Bolivia';
        } elseif ($esCodigoBoliviano && is_array($rutaInternacionalSaliente)) {
            $destinoBanderaIso2 = $rutaInternacionalSaliente['destino'];
            $destinoLabel = $nombrePaisDesdeIso2($destinoBanderaIso2) ?? $destinoBanderaIso2;
        } elseif ($destinoDeducidoSoloPorOficinaBoliviana) {
            $destinoLabel = 'Internacional';
            $destinoBanderaIso2 = null;
        } else {
            $destinoBanderaIso2 = $destinoIso2DesdeCiudad
                ?? ($esIngresoInternacionalSinDestinoExplicito ? 'BO' : ($esDestinoNacional ? 'BO' : $destinoIso2));
            $destinoLabel = $ciudadDestinoLocal !== ''
                ? ucwords(mb_strtolower($ciudadDestinoLocal))
                : ($esDestinoNacional
                    ? ($destinoBanderaIso2 === 'BO' ? 'Bolivia' : 'Nacional')
                    : (($esIngresoInternacionalSinDestinoExplicito ? 'Bolivia' : $destinoIso2) ?? 'Internacional'));
        }

        $esEventoLocalBolivia = function ($evento) use ($detectarDepartamentoBolivia) {
            $office = trim((string) ($evento->office ?? ''));
            $nextOffice = trim((string) ($evento->next_office ?? ''));
            $ciudadEvento = trim((string) ($evento->ciudad_evento ?? ''));
            $ciudadDestino = trim((string) ($evento->ciudad_destino ?? ''));
            $tablaOrigen = mb_strtolower(trim((string) ($evento->tabla_origen ?? '')));

            if (str_starts_with($tablaOrigen, 'eventos_')) {
                return true;
            }
            if ($detectarDepartamentoBolivia($office) !== null || $detectarDepartamentoBolivia($nextOffice) !== null) {
                return true;
            }
            if ($ciudadEvento !== '' && $detectarDepartamentoBolivia($ciudadEvento) !== null) {
                return true;
            }
            if ($ciudadDestino !== '' && $detectarDepartamentoBolivia($ciudadDestino) !== null) {
                return true;
            }

            return false;
        };
        $eventosLocalesBolivia = $eventos->filter($esEventoLocalBolivia)->values();
        $eventosInternacionales = $eventos->reject($esEventoLocalBolivia)->values();
        $historial = $eventos->groupBy(fn($item) => \Illuminate\Support\Carbon::parse($item->created_at)->format('Y-m-d'));
        $historialLocal = $eventosLocalesBolivia->groupBy(fn($item) => \Illuminate\Support\Carbon::parse($item->created_at)->format('Y-m-d'));
        $historialInternacional = $eventosInternacionales->groupBy(fn($item) => \Illuminate\Support\Carbon::parse($item->created_at)->format('Y-m-d'));

        if ($esIngresoInternacionalBolivia) {
            $ultimoEventoInternacional = $eventos->first();
            $codigoUltimoEventoInternacional = is_numeric($ultimoEventoInternacional->codigo_evento ?? null)
                ? (int) $ultimoEventoInternacional->codigo_evento
                : null;
            $textoUltimoEventoInternacional = mb_strtolower((string) ($ultimoEventoInternacional->nombre_evento ?? ''));
            $oficinaUltimoEventoInternacional = trim((string) ($ultimoEventoInternacional->office ?? ''));
            $ubicacionUltimoEventoIso2 = $oficinaUltimoEventoInternacional !== ''
                ? $iso2DesdeOficina($oficinaUltimoEventoInternacional)
                : null;
            // `ciudad_destino` identifica el destino del paquete, no dónde ocurrió
            // el último evento. Para esta decisión usamos su oficina real.
            $ultimoEventoOcurrioEnBolivia = str_starts_with(
                mb_strtolower((string) ($ultimoEventoInternacional->tabla_origen ?? '')),
                'eventos_'
            ) || $detectarDepartamentoBolivia($oficinaUltimoEventoInternacional) !== null
                || $ubicacionUltimoEventoIso2 === 'BO'
                || ($oficinaUltimoEventoInternacional === ''
                    && $detectarDepartamentoBolivia($ultimoEventoInternacional->ciudad_evento ?? '') !== null);
            $tieneEventoAduanaEntrante = $tramoAduanaVentanilla
                || $eventos->contains(function ($evento) {
                    $codigo = is_numeric($evento->codigo_evento ?? null) ? (int) $evento->codigo_evento : null;
                    $texto = mb_strtolower((string) ($evento->nombre_evento ?? ''));

                    return in_array($codigo, [31, 34, 38, 76], true)
                        || (str_contains($texto, 'customs') && (str_contains($texto, 'inb') || str_contains($texto, 'entrada')))
                        || (str_contains($texto, 'aduana') && (str_contains($texto, 'entrada') || str_contains($texto, 'ingreso')));
                });
            $tieneLlegadaABolivia = $eventos->contains(function ($evento) use ($detectarDepartamentoBolivia, $iso2DesdeOficina) {
                $tabla = mb_strtolower((string) ($evento->tabla_origen ?? ''));
                $oficina = trim((string) ($evento->office ?? ''));
                $ciudadEvento = trim((string) ($evento->ciudad_evento ?? ''));

                return str_starts_with($tabla, 'eventos_')
                    || $detectarDepartamentoBolivia($oficina) !== null
                    || ($oficina !== '' && $iso2DesdeOficina($oficina) === 'BO')
                    || ($oficina === '' && $detectarDepartamentoBolivia($ciudadEvento) !== null);
            }) || $tieneEventoAduanaEntrante;
            $pasoOriginalActual = $pasosOriginales[$pasoActualOriginal] ?? '';
            $tienePasoCartero = in_array('Cartero', $pasosOriginales, true);

            $pasos = ['Origen internacional', 'Tránsito internacional', 'Llegada a Bolivia'];
            if ($envioCancelado) {
                $pasos[] = 'Cancelado';
                $pasoActualInternacional = 'Cancelado';
            } else {
                if ($tieneEventoAduanaEntrante) {
                    $pasos[] = 'Aduana';
                    $pasos[] = 'Retorno a Correos';
                }
                $pasos[] = 'Tránsito nacional';

                if ($envioEnDevolucion) {
                    if ($tienePasoCartero) {
                        $pasos[] = 'Cartero';
                    }
                    $pasos[] = 'Devolución';
                    $pasos[] = 'Retorno recibido';
                    $pasos[] = 'Devuelto al remitente';
                    $pasoActualInternacional = $devolucionCompletada
                        ? 'Devuelto al remitente'
                        : 'Devolución';
                } else {
                    $pasos[] = 'Ventanilla';
                    if ($tienePasoCartero) {
                        $pasos[] = 'Cartero';
                    }
                    $pasos[] = 'Entregado';

                    if ($entregaConfirmada) {
                        $pasoActualInternacional = 'Entregado';
                    } elseif ($codigoUltimoEventoInternacional === 38) {
                        $pasoActualInternacional = 'Retorno a Correos';
                    } elseif ($tieneEventoAduanaEntrante
                        && !$aduanaDevueltaAlFlujoPostal
                        && ($envioEnAduana || in_array($codigoUltimoEventoInternacional, [31, 34, 76], true))) {
                        $pasoActualInternacional = 'Aduana';
                    } elseif ($disponibleParaRecojo || in_array($pasoOriginalActual, ['Ventanilla', 'Ventanilla = Aduana'], true)) {
                        $pasoActualInternacional = 'Ventanilla';
                    } elseif ($pasoOriginalActual === 'Cartero' && $tienePasoCartero) {
                        $pasoActualInternacional = 'Cartero';
                    } elseif ($ultimoEventoOcurrioEnBolivia || $tieneLlegadaABolivia) {
                        $pasoActualInternacional = in_array($pasoOriginalActual, ['Despacho', 'Expedicion'], true)
                            ? 'Tránsito nacional'
                            : 'Llegada a Bolivia';
                    } elseif (in_array($pasoOriginalActual, ['Despacho', 'Expedicion'], true)
                        || str_contains($textoUltimoEventoInternacional, 'transit')
                        || str_contains($textoUltimoEventoInternacional, 'transito')
                        || str_contains($textoUltimoEventoInternacional, 'dispatch')) {
                        $pasoActualInternacional = 'Tránsito internacional';
                    } else {
                        $pasoActualInternacional = 'Origen internacional';
                    }
                }
            }

            $pasoActual = array_search($pasoActualInternacional, $pasos, true);
            $pasoActual = $pasoActual === false ? 0 : $pasoActual;
            $pasoActualOriginal = $pasoActual;
            $idxEntregado = count($pasos) - 1;
            $agregarVentanillaPendiente = false;
            $imagenesPasos = [
                'Origen internacional' => [
                    'active' => 'Paquete postal de origen internacional-3',
                    'pending' => 'Paquete postal global en escala de grises-4',
                ],
                'Tránsito internacional' => [
                    'active' => 'Avión postal en tránsito internacional-1',
                    'pending' => 'Paquete global en escala de grises-5',
                ],
                'Llegada a Bolivia' => [
                    'active' => 'Paquete recibido en Correos de Bolivia-2',
                    'pending' => 'Paquete postal global en tonos grises-6',
                ],
                'Aduana' => [
                    'active' => 'aduana',
                    'pending' => 'aduana',
                ],
                'Retorno a Correos' => [
                    'active' => 'Paquete recibido en Correos de Bolivia-2',
                    'pending' => 'Paquete postal global en tonos grises-6',
                ],
                'Tránsito nacional' => 'expedision',
                'Ventanilla' => 'ventanilla',
                'Cartero' => 'cartero',
                'Entregado' => 'entregado',
                'Devolución' => 'expedision',
                'Retorno recibido' => 'ventanilla',
                'Devuelto al remitente' => 'entregado',
            ];
            $ayudasPasos = [
                'Origen internacional' => 'El envío fue registrado por el correo del país de origen.',
                'Tránsito internacional' => 'El envío viaja por la red postal internacional rumbo a Bolivia.',
                'Llegada a Bolivia' => 'El envío llegó a la red postal de Correos de Bolivia.',
                'Aduana' => 'El envío está en el proceso de control aduanero.',
                'Retorno a Correos' => 'Aduana devolvió el envío al flujo postal.',
                'Tránsito nacional' => 'El envío continúa su recorrido dentro de Bolivia.',
                'Ventanilla' => 'Tu envío está disponible para recoger en Ventanilla.',
                'Cartero' => 'El envío está con el cartero para su entrega.',
                'Entregado' => 'La entrega fue confirmada.',
                'Devolución' => 'El envío está regresando al remitente.',
                'Retorno recibido' => 'La oficina de origen recibió el retorno.',
                'Devuelto al remitente' => 'La devolución al remitente fue completada.',
                'Cancelado' => 'El envío fue cancelado.',
            ];
        }

        $contactosRegional = [
            'La Paz' => [
                'regional' => 'Oficina Central: La Paz',
                'direccion' => 'Avenida Mariscal Santa Cruz Esquina Calle Oruro Edificio Telecomunicaciones',
                'coords' => '-16.4980703,-68.1355719',
            ],
            'Cochabamba' => [
                'regional' => 'Regional: Cochabamba',
                'direccion' => 'Calle Ayacucho esquina Av. Heroinas N° 113',
                'coords' => "17°23'34.1\"S 66°09'31.0\"W",
            ],
            'Santa Cruz' => [
                'regional' => 'Regional: Santa Cruz',
                'direccion' => 'Calle Adriana Coimbra, entre 3er Anillo Externo y 4to Anillo',
                'coords' => '-17.7567141,-63.1787119',
            ],
            'Oruro' => [
                'regional' => 'Regional: Oruro',
                'direccion' => 'Calle Presidente Montes Esquina Junin N° 1456',
                'coords' => "17°58'07.3\"S 67°06'53.6\"W",
            ],
            'Potosi' => [
                'regional' => 'Regional: Potosi',
                'direccion' => 'Calle Hoyos Esquina Topater, Villa Imperial de Potosi',
                'coords' => "19°35'19.3\"S 65°44'56.2\"W",
            ],
            'Tarija' => [
                'regional' => 'Regional: Tarija',
                'direccion' => 'Calle Mariscal Sucre esquina Virginio Lema N° 397',
                'coords' => "21°32'10.0\"S 64°44'04.5\"W",
            ],
            'Sucre' => [
                'regional' => 'Regional: Sucre',
                'direccion' => 'Calle Junin Esquina Ayacucho N° 699',
                'coords' => "19°02'49.8\"S 65°15'41.0\"W",
            ],
            'Trinidad' => [
                'regional' => 'Regional: Trinidad',
                'direccion' => 'Calle Cipriano Barace N°10 Entre Manuel Limpias y Calle Sucre',
                'coords' => "14°50'04.0\"S 64°54'11.8\"W",
            ],
            'Cobija' => [
                'regional' => 'Regional: Cobija',
                'direccion' => 'Av. Bruno Recua N.- 59',
                'coords' => "11°01'03.8\"S 68°45'15.9\"W",
            ],
        ];

        $ultimoEventoTracking = $eventos->first();
        // En este flujo, llegar a Ventanilla (32) o al punto de recogida (75)
        // activa el aviso de retiro para el destinatario.
        $eventoListoParaEntregar = $ultimoEventoTracking && $disponibleParaRecojo
            ? $ultimoEventoTracking
            : null;

        $mostrarAvisoRecojo = false;
        $mensajeAvisoRecojo = '';
        $detalleRegionalRecojo = null;
        $mapUrlRegionalRecojo = null;
        if ($envioEnDevolucion) {
            $mensajeAvisoRecojo = $devolucionCompletada
                ? 'La devolución fue completada. El envío ya fue retornado al remitente.'
                : ($codigoEstadoDevolucion === 6
                ? 'Este envío está siendo redirigido en tránsito hacia su retorno.'
                : 'Este envío está en devolución.');
            $mostrarAvisoRecojo = true;
        } elseif ($entregaConfirmada) {
            $mensajeAvisoRecojo = 'Tu paquete ya fue entregado. No tienes acciones pendientes en oficina.';
            $mostrarAvisoRecojo = true;
        } elseif ($ventanillaEnOtraOficina) {
            $oficinaAviso = trim((string) ($ultimoEventoTracking->office ?? ''));
            $departamentoAviso = $detectarDepartamentoBolivia($oficinaAviso);
            $destinoAviso = trim($ciudadDestinoLocal);
            $mensajeAvisoRecojo = $departamentoAviso && $destinoAviso !== ''
                ? 'El último registro ubica tu envío en una oficina de tránsito en ' . $departamentoAviso . ', pero su destino es ' . ucwords(mb_strtolower($destinoAviso)) . '. Todavía no está disponible para recoger; espera la llegada a la oficina de destino.'
                : 'El paquete figura en una oficina de tránsito. Espera la confirmación de llegada a tu destino antes de recogerlo.';
            $mostrarAvisoRecojo = true;
        } elseif ($tramoAduanaVentanilla && $aduanaDevueltaAlFlujoPostal && $disponibleParaRecojo) {
            $oficinaAviso = trim((string) ($ultimoEventoTracking->office ?? ''));
            $departamentoAviso = $detectarDepartamentoBolivia($oficinaAviso);
            $mensajeAvisoRecojo = $departamentoAviso
                ? 'Tu paquete ya llegó a la oficina de destino en ' . $departamentoAviso . '. Ya puedes recogerlo en Ventanilla.'
                : 'Tu paquete ya llegó a la oficina de destino. Ya puedes recogerlo en Ventanilla.';
            if ($departamentoAviso && isset($contactosRegional[$departamentoAviso])) {
                $detalleRegionalRecojo = $contactosRegional[$departamentoAviso];
            }
            $mostrarAvisoRecojo = true;
        } elseif ($tramoAduanaVentanilla && $aduanaDevueltaAlFlujoPostal && !$disponibleParaRecojo) {
            $oficinaAviso = trim((string) ($ultimoEventoTracking->office ?? ''));
            $departamentoAviso = $detectarDepartamentoBolivia($oficinaAviso);
            $destinoAviso = trim($ciudadDestinoLocal);
            $destinoAvisoEspecifico = $destinoAviso !== ''
                && !in_array(mb_strtolower($destinoAviso), ['bo', 'bolivia', 'plurinational state of bolivia'], true);
            $mensajeAvisoRecojo = $departamentoAviso && $destinoAvisoEspecifico
                && mb_strtolower($departamentoAviso) !== mb_strtolower($destinoAviso)
                ? 'Tu paquete continúa en tránsito en ' . $departamentoAviso . '. Espera su llegada a Ventanilla de ' . ucwords(mb_strtolower($destinoAviso)) . ' antes de recogerlo.'
                : ($departamentoAviso
                    ? 'Tu paquete continúa su recorrido desde ' . $departamentoAviso . '. Espera la confirmación de llegada a Ventanilla antes de recogerlo.'
                    : 'Tu paquete continúa en tránsito. Espera la actualización de llegada a Ventanilla antes de recogerlo.');
            $mostrarAvisoRecojo = true;
        } elseif ($tramoAduanaVentanilla && $envioEnGestionAduanera && !$disponibleParaRecojo) {
            $oficinaAviso = trim((string) ($ultimoEventoTracking->office ?? $ultimoEventoTracking->nextOffice ?? ''));
            $departamento = $detectarDepartamentoBolivia($oficinaAviso);

            if ($respaldoCompraRequerido) {
                $mensajeAvisoRecojo = 'Tu envío requiere el respaldo de compra o valor solicitado para continuar su ruta.';
            } elseif ($gestionAduanaRequerida) {
                $mensajeAvisoRecojo = 'Tu envío requiere completar una gestión antes de continuar hacia la oficina de destino. Consulta las indicaciones registradas.';
            } else {
                $mensajeAvisoRecojo = '';
            }

            if (($respaldoCompraRequerido || $gestionAduanaRequerida)
                && $departamento && isset($contactosRegional[$departamento])) {
                $detalleRegionalRecojo = $contactosRegional[$departamento];
            }

            if ($detalleRegionalRecojo) {
                $mapQuery = trim((string) ($detalleRegionalRecojo['coords'] ?? ''));
                if ($mapQuery === '') {
                    $mapQuery = trim($detalleRegionalRecojo['direccion'] . ' ' . $detalleRegionalRecojo['regional'] . ' Bolivia');
                }
                $mapUrlRegionalRecojo = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($mapQuery);
            }
            $mostrarAvisoRecojo = $respaldoCompraRequerido || $gestionAduanaRequerida;
        } elseif ($eventoListoParaEntregar) {
            $oficinaAviso = trim((string) ($eventoListoParaEntregar->office ?? $eventoListoParaEntregar->nextOffice ?? ''));
            $isoOficinaAviso = $iso2DesdeOficina($oficinaAviso);
            $departamento = $detectarDepartamentoBolivia($oficinaAviso);
            $esBolivia = $isoOficinaAviso === 'BO' || $departamento !== null || $esDestinoNacional;

            if ($esBolivia) {
                $mensajeAvisoRecojo = $departamento
                    ? 'Tu paquete esta listo para entregar. Debes pasar a recoger en el departamento de ' . $departamento . '.'
                    : 'Tu paquete esta listo para entregar. Debes pasar a recoger en tu oficina de destino en Bolivia.';
                if ($departamento && isset($contactosRegional[$departamento])) {
                    $detalleRegionalRecojo = $contactosRegional[$departamento];
                }
                if ($detalleRegionalRecojo) {
                    $mapQuery = trim((string) ($detalleRegionalRecojo['coords'] ?? ''));
                    if ($mapQuery === '') {
                        $mapQuery = trim($detalleRegionalRecojo['direccion'] . ' ' . $detalleRegionalRecojo['regional'] . ' Bolivia');
                    }
                    $mapUrlRegionalRecojo = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($mapQuery);
                }
            } else {
                $mensajeAvisoRecojo = 'Tu paquete está listo para entregar. Puedes pasar a recogerlo en el punto de Ventanilla indicado en el seguimiento.';
            }
            $mostrarAvisoRecojo = true;
        }

        // The customs-release ready branch also displays the regional office.
        // Build its map link here so every branch that assigns an office gets
        // the same clickable address.
        if ($detalleRegionalRecojo && !$mapUrlRegionalRecojo) {
            $mapQuery = trim((string) ($detalleRegionalRecojo['coords'] ?? ''));
            if ($mapQuery === '') {
                $mapQuery = trim($detalleRegionalRecojo['direccion'] . ' ' . $detalleRegionalRecojo['regional'] . ' Bolivia');
            }
            $mapUrlRegionalRecojo = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($mapQuery);
        }
    @endphp

    @include('partials.landing-header')

    <main class="track-page">
        <section class="tracking-shell">
            @include('partials.festive-design-banner', ['bannerClass' => 'bp-postcard--public'])
            <div class="container tracking-layout">
                <article class="status-card reveal-block" style="--reveal-delay: 30ms;">
                    <div class="status-banner">
                        <div class="status-orb status-orb-a" aria-hidden="true"></div>
                        <div class="status-orb status-orb-b" aria-hidden="true"></div>
                        <div class="status-icon">{!! $pasoActual === $idxEntregado ? '&#10003;' : '&#8226;' !!}</div>
                        <div>
                            <h1>{{ $estadoGlobal }}</h1>
                            <p>{{ $ultimoNombre }}</p>
                            <span>Tracking: {{ $codigo }}</span>
                        </div>
                    </div>

                    <div class="status-meta">
                        <div class="meta-item meta-accent-a">
                            <small>Origen postal</small>
                            <strong><span @if($origenMostrarComoPais && $origenIso2) data-country-name data-country-iso="{{ strtolower($origenIso2) }}" @endif>{{ $origenLabel }}</span> @if($origenIso2)<img class="country-flag" src="https://flagcdn.com/16x12/{{ strtolower($origenIso2) }}.png" alt="Bandera origen">@endif</strong>
                        </div>
                        <div class="meta-item meta-accent-b">
                            <small>Destino de entrega</small>
                            <strong><span @if(!$esDestinoNacional && $destinoBanderaIso2) data-country-name data-country-iso="{{ strtolower($destinoBanderaIso2) }}" @endif>{{ $destinoLabel }}</span> @if($destinoBanderaIso2)<img class="country-flag" src="https://flagcdn.com/16x12/{{ strtolower($destinoBanderaIso2) }}.png" alt="Bandera destino">@endif</strong>
                        </div>
                        <div class="meta-item meta-accent-c">
                            <small>Servicio</small>
                            <strong>{{ $servicioActual }}</strong>
                        </div>
                        <div class="meta-item meta-accent-d">
                            <small>Última actualización</small>
                            <strong>{{ $fechaUltima->format('d/m/Y H:i') }}</strong>
                        </div>
                    </div>
                    <div class="tracking-search-panel">
                        <div class="tracking-search-copy">
                            <small>Nueva busqueda</small>
                            <strong>Volver a buscar otro envio</strong>
                            <p>Si quieres consultar otro codigo, escribelo aqui mismo y busca sin volver a la pagina principal.</p>
                        </div>
                        <form class="tracking-search-box" method="GET" action="{{ route('tracking.demo') }}">
                            <label for="trackingSearchCurrentCode">Buscar otro codigo</label>
                            <div class="tracking-search-box-row">
                                <input
                                    id="trackingSearchCurrentCode"
                                    type="text"
                                    name="codigo"
                                    value="{{ $codigo }}"
                                    inputmode="text"
                                    autocomplete="off"
                                    autocapitalize="characters"
                                    spellcheck="false"
                                    maxlength="50"
                                    pattern="[A-Za-z0-9\\/-]+"
                                    aria-label="Buscar otro codigo de seguimiento"
                                    required
                                >
                                <button class="tracking-search-btn" type="submit">Buscar ahora</button>
                            </div>
                        </form>
                    </div>

                </article>

                <article class="card progress-card reveal-block" style="--reveal-delay: 110ms;">
                    <div class="card-head">
                        <div class="progress-heading">
                            <h2>Progreso del envío</h2>
                            <p class="progress-help"><span aria-hidden="true">i</span> Pasa o toca un icono para ver los detalles.</p>
                        </div>
                        <div class="progress-status">
                            <small>{{ $entregaConfirmada ? count($pasos) : $pasoActual }} de {{ count($pasos) }} etapas completadas</small>
                            <span class="{{ $entregaConfirmada ? 'is-delivered' : ($envioEnDevolucion ? 'is-returning' : '') }}">
                                {{ $entregaConfirmada ? 'Envío:' : 'En curso:' }} <strong>{{ $entregaConfirmada ? 'Entregado' : $pasos[$pasoActual] }}</strong>
                            </span>
                        </div>
                    </div>
                    <button class="progress-mobile-nav progress-mobile-nav-prev" id="progressPrev" type="button" aria-label="Ver pasos anteriores" hidden>&lsaquo;</button>
                    <ol class="progress-track" style="--steps-count: {{ count($pasos) }};">
                        @foreach ($pasos as $index => $paso)
                            @php
                                $done = $index < $pasoActual;
                                $current = $index === $pasoActual;
                                $cancelledCurrent = $envioCancelado && $current;
                                $deliveredCurrent = $entregaConfirmada && $current;
                                $returningCurrent = $envioEnDevolucion && $current;
                                $imagenConfig = $imagenesPasos[$paso] ?? null;
                                if (is_array($imagenConfig)) {
                                    $imagenPendiente = $done || $current
                                        ? ($imagenConfig['active'] ?? null)
                                        : ($imagenConfig['pending'] ?? null);
                                } else {
                                    $imagenPendiente = $imagenConfig && !$done && !$current
                                        ? $imagenConfig . '-blanco'
                                        : $imagenConfig;
                                }
                                $ayudaPaso = $ayudasPasos[$paso] ?? $paso;
                                $estadoPaso = $cancelledCurrent
                                    ? 'Cancelado'
                                    : ($returningCurrent ? 'Devolución en curso'
                                    : ($deliveredCurrent ? 'Entregado' : ($done ? 'Listo' : ($current ? 'En curso' : 'Pendiente'))));
                            @endphp
                            <li class="{{ $done ? 'is-done' : '' }} {{ $current ? 'is-current' : '' }} {{ $cancelledCurrent ? 'is-cancelled' : '' }} {{ $deliveredCurrent ? 'is-delivered' : '' }} {{ $returningCurrent ? 'is-returning' : '' }}" style="--step-index: {{ $index }};">
                                <span class="step-tooltip" id="progreso-ayuda-{{ $index }}" role="tooltip">{{ $ayudaPaso }}</span>
                                <button class="step-dot" type="button" aria-describedby="progreso-ayuda-{{ $index }}" aria-expanded="false" aria-label="{{ $paso }}. {{ $ayudaPaso }}. Estado: {{ $estadoPaso }}">
                                    @if ($imagenPendiente)
                                        <img src="{{ asset('images/eventos/' . rawurlencode($imagenPendiente) . '.png') }}" alt="" aria-hidden="true">
                                    @else
                                        {!! $cancelledCurrent ? '!' : '&#9675;' !!}
                                    @endif
                                </button>
                                <span class="step-name">{{ $paso }}</span>
                                <span class="step-state">{{ $estadoPaso }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <button class="progress-mobile-nav progress-mobile-nav-next" id="progressNext" type="button" aria-label="Ver pasos siguientes" hidden>&rsaquo;</button>
                </article>

                @if ($mostrarAvisoRecojo)
                    <article class="card pickup-notice reveal-block {{ $envioEnDevolucion ? 'return-notice' : '' }}" style="--reveal-delay: 170ms;">
                        <p>{{ $mensajeAvisoRecojo }}</p>
                        @if ($detalleRegionalRecojo)
                            <div class="pickup-contact-grid">
                                <div class="pickup-contact-row">
                                    <span class="pickup-contact-label">Oficina</span>
                                    <strong>{{ $detalleRegionalRecojo['regional'] }}</strong>
                                </div>
                                <div class="pickup-contact-row">
                                    <span class="pickup-contact-label">Direccion</span>
                                    <strong>
                                        @if ($mapUrlRegionalRecojo)
                                            <a class="pickup-map-link" href="{{ $mapUrlRegionalRecojo }}" target="_blank" rel="noopener noreferrer">{{ $detalleRegionalRecojo['direccion'] }}</a>
                                        @else
                                            {{ $detalleRegionalRecojo['direccion'] }}
                                        @endif
                                    </strong>
                                </div>
                            </div>
                        @endif
                    </article>
                @endif

                <article class="card history-card reveal-block" style="--reveal-delay: 230ms;">
                    <div class="card-head">
                        <h2>Historial de seguimiento</h2>
                    </div>

                    @foreach ($historial as $fecha => $items)
                        <section class="history-group">
                            <div class="history-group-head">
                                <h3>{{ \Illuminate\Support\Carbon::parse($fecha)->locale('es')->translatedFormat('j M Y') }}</h3>
                                <span>{{ $items->count() }} evento(s)</span>
                            </div>

                            <div class="history-feed">
                                @foreach ($items as $evento)
                                    @php
                                        $esUltimo = $loop->first && $loop->parent->first;
                                    @endphp
                                    <article class="history-event {{ $esUltimo ? 'is-latest' : '' }} reveal-item" style="--item-index: {{ $loop->iteration }};">
                                        <div class="history-event-side">
                                            <time>{{ \Illuminate\Support\Carbon::parse($evento->created_at)->format('H:i') }}</time>
                                        </div>
                                        <div class="history-event-body">
                                            <div class="history-event-head">
                                                <h4>{{ $limpiarNombreEvento($evento->nombre_evento ?? ('Evento #' . ($evento->evento_id ?? '-'))) }}</h4>
                                            </div>
                                            @if((int) ($evento->codigo_evento ?? 0) === 37 && !empty($evento->delivery_mode))
                                                <p class="history-event-delivery-mode"><i class="fas fa-truck" aria-hidden="true"></i> Entrega: {{ $evento->delivery_mode === 'DOMICILIARIA' ? 'Cartero · domiciliaria' : 'Ventanilla · no domiciliaria' }}</p>
                                            @endif
                                            <div class="history-event-meta">
                                                @php
                                                    $office = trim((string) ($evento->office ?? ''));
                                                    $nextOffice = trim((string) ($evento->next_office ?? ''));
                                                    $officeLabel = $limpiarEtiquetaOficina($office);
                                                    $nextOfficeLabel = $limpiarEtiquetaOficina($nextOffice);
                                                    $codigoEvento = trim((string) ($evento->codigo ?? $codigo));
                                                    $paisDesdeOffice = $extraerPaisDesdeOffice($office);
                                                    $officeEsPaisOrigenGenerico = str_starts_with(mb_strtolower($office), 'país origen:')
                                                        || str_starts_with(mb_strtolower($office), 'pais origen:');
                                                    $isoOffice = $paisDesdeOffice !== ''
                                                        ? $iso2DesdeNombrePais($paisDesdeOffice)
                                                        : $iso2DesdeOficina($office);
                                                    $isoNextOffice = $iso2DesdeOficina($nextOffice);
                                                @endphp
                                                @if ($office !== '' && !$officeEsPaisOrigenGenerico)
                                                    <div class="history-meta-row">
                                                        <span class="history-meta-label"><i class="fas fa-map-marker-alt" aria-hidden="true"></i> Lugar:</span>
                                                        <span class="history-meta-value">{{ $officeLabel }} @if($isoOffice)<img class="country-flag" src="https://flagcdn.com/16x12/{{ strtolower($isoOffice) }}.png" alt="Bandera oficina">@endif</span>
                                                    </div>
                                                @endif
                                                @if ($nextOffice !== '')
                                                    <div class="history-meta-row">
                                                        <span class="history-meta-label"><i class="fas fa-route" aria-hidden="true"></i> Siguiente:</span>
                                                        <span class="history-meta-value">{{ $nextOfficeLabel }} @if($isoNextOffice)<img class="country-flag" src="https://flagcdn.com/16x12/{{ strtolower($isoNextOffice) }}.png" alt="Bandera siguiente oficina">@endif</span>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </article>
            </div>
        </section>
    </main>

    @if ($eventoListoParaEntregar || (!empty($avisoPagoQr) && ($avisoPagoQr['etapa'] ?? '') === 'Ventanilla'))
        @php
            $modalPaqueteListo = (bool) $eventoListoParaEntregar;
        @endphp
        <div
            class="tracking-payment-modal"
            id="trackingPaymentNotice"
            role="dialog"
            aria-modal="true"
            aria-labelledby="trackingPaymentTitle"
            aria-describedby="trackingPaymentDescription"
            aria-hidden="true"
            hidden
        >
            <section class="tracking-payment-modal__panel {{ $modalPaqueteListo ? 'tracking-payment-modal__panel--ready' : '' }}" tabindex="-1">
                <button class="tracking-payment-modal__close" type="button" data-close-tracking-payment aria-label="Cerrar aviso">&times;</button>
                <div class="tracking-modal-heading">
                    <div class="tracking-payment-modal__icon {{ $modalPaqueteListo ? 'tracking-payment-modal__icon--ready' : '' }}" aria-hidden="true">
                        @if ($modalPaqueteListo)
                            <svg viewBox="0 0 64 64" fill="none">
                                <path d="m12 22 20-10 20 10v23L32 56 12 45V22Z" fill="currentColor" opacity=".12" />
                                <path d="m12 22 20-10 20 10v23L32 56 12 45V22Z" stroke="currentColor" stroke-width="3" stroke-linejoin="round" />
                                <path d="m12 22 20 11 20-11M32 33v23M23 17l20 11" stroke="currentColor" stroke-width="3" stroke-linejoin="round" />
                                <path d="m39 10 2.2 4.4 4.8.7-3.5 3.4.8 4.8-4.3-2.3-4.3 2.3.8-4.8-3.5-3.4 4.8-.7L39 10Z" fill="#fecb34" stroke="#fff" stroke-width="1.5" stroke-linejoin="round" />
                            </svg>
                        @else
                            <svg viewBox="0 0 48 48" fill="none">
                                <path d="M8 8h12v12H8zM28 8h12v12H28zM8 28h12v12H8z" stroke="currentColor" stroke-width="3" stroke-linejoin="round" />
                                <path d="M12 12h4v4h-4zM32 12h4v4h-4zM12 32h4v4h-4zM28 28h5v5h-5zM36 28h4v4h-4zM36 36h4v4h-4zM28 37h4" fill="currentColor" />
                            </svg>
                        @endif
                    </div>
                    <div class="tracking-modal-heading__copy">
                        <span class="tracking-payment-modal__eyebrow {{ $modalPaqueteListo ? 'tracking-payment-modal__eyebrow--ready' : '' }}">
                            {{ $modalPaqueteListo ? 'BUENAS NOTICIAS' : 'INFORMACIÓN DEL ENVÍO' }}
                        </span>
                        <span class="tracking-modal-state {{ $modalPaqueteListo ? 'tracking-modal-state--ready' : '' }}">
                            {{ $modalPaqueteListo ? 'Listo para recoger' : 'Ventanilla' }}
                        </span>
                    </div>
                </div>
                <h2 id="trackingPaymentTitle">
                    @if ($modalPaqueteListo)
                        ¡Ya puedes recoger tu paquete!
                    @else
                        Tu envío continúa en Ventanilla
                    @endif
                </h2>
                <p class="tracking-payment-modal__description" id="trackingPaymentDescription">
                    @if ($modalPaqueteListo)
                        Tu paquete ya llegó a la oficina de destino. Presenta tu código de seguimiento al recogerlo.
                    @else
                        Tu envío está en Ventanilla y tiene un pago pendiente. Puedes completar el pago con QR al recogerlo.
                    @endif
                </p>

                @if ($modalPaqueteListo && $detalleRegionalRecojo)
                    <div class="tracking-ready-location">
                        <div class="tracking-ready-location__details">
                            <span class="tracking-ready-location__eyebrow">Oficina de destino</span>
                            <strong>{{ $detalleRegionalRecojo['regional'] }}</strong>
                            <p>{{ $detalleRegionalRecojo['direccion'] }}</p>
                        </div>
                        @if ($mapUrlRegionalRecojo)
                            <a class="tracking-ready-location__map" href="{{ $mapUrlRegionalRecojo }}" target="_blank" rel="noopener noreferrer">
                                Ver en mapa
                                <span aria-hidden="true">&nearr;</span>
                            </a>
                        @endif
                    </div>
                @endif
                @if (!empty($avisoPagoQr))
                    <div class="tracking-payment-modal__amount">
                        <span>{{ $modalPaqueteListo ? 'Pago pendiente al recoger' : 'Importe final de tu envío' }}</span>
                        <strong><small>Bs</small> {{ $avisoPagoQr['importe'] }}</strong>
                        <p>Este es el total registrado para tu paquete.</p>
                    </div>

                    <div class="tracking-payment-modal__tip">
                        <span class="tracking-payment-modal__tip-icon" aria-hidden="true">i</span>
                        <p>
                            Puedes completar el pago con QR en Ventanilla al momento de recogerlo.
                        </p>
                    </div>
                @endif

            </section>
        </div>
    @endif

    @include('partials.preregistro-modal')
    @include('partials.landing-footer')

    <script>
        const topbar = document.getElementById('topbar');
        const menuToggle = document.getElementById('menuToggle');
        const menu = document.getElementById('menu');
        const preregistroModal = document.getElementById('preregistroModal');
        const preregistroClose = document.getElementById('preregistroClose');
        const preregistroTriggers = document.querySelectorAll('[data-open-preregistro]');
        const preregistroSuccessModal = document.getElementById('preregistroSuccessModal');
        const closePreregistroSuccess = document.getElementById('closePreregistroSuccess');
        const copyPreregistroCode = document.getElementById('copyPreregistroCode');
        const preregistroSuccessCode = document.getElementById('preregistroSuccessCode');
        const preregistroTicketUrl = @json(session('preregistro_ticket_url'));


        menuToggle?.addEventListener('click', () => { const isOpen = menu.classList.toggle('open'); menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false'); });
        menu.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => { menu.classList.remove('open'); menuToggle?.setAttribute('aria-expanded', 'false'); }));

        const onScroll = () => topbar.classList.toggle('scrolled', window.scrollY > 8);
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();

        const openPreregistroModal = () => {
            if (!preregistroModal) return;
            preregistroModal.classList.add('is-open');
            preregistroModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('has-loading-modal');
        };

        const closePreregistroModal = () => {
            if (!preregistroModal) return;
            preregistroModal.classList.remove('is-open');
            preregistroModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('has-loading-modal');
        };

        const openPreregistroSuccessModal = () => {
            if (!preregistroSuccessModal) return;
            preregistroSuccessModal.classList.add('is-open');
            preregistroSuccessModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('has-loading-modal');
        };

        const closePreregistroSuccessModal = () => {
            if (!preregistroSuccessModal) return;
            preregistroSuccessModal.classList.remove('is-open');
            preregistroSuccessModal.setAttribute('aria-hidden', 'true');
            if (!preregistroModal?.classList.contains('is-open')) {
                document.body.classList.remove('has-loading-modal');
            }
        };

        preregistroTriggers.forEach((trigger) => {
            trigger.addEventListener('click', (event) => {
                if (!preregistroModal) return;
                event.preventDefault();
                openPreregistroModal();
            });
        });

        preregistroClose?.addEventListener('click', closePreregistroModal);
        preregistroModal?.addEventListener('click', (event) => {
            if (event.target === preregistroModal) {
                closePreregistroModal();
            }
        });
        preregistroSuccessModal?.addEventListener('click', (event) => {
            if (event.target === preregistroSuccessModal) {
                closePreregistroSuccessModal();
            }
        });
        closePreregistroSuccess?.addEventListener('click', closePreregistroSuccessModal);
        copyPreregistroCode?.addEventListener('click', async () => {
            const code = preregistroSuccessCode?.textContent?.trim();
            if (!code) return;

            try {
                await navigator.clipboard.writeText(code);
                copyPreregistroCode.textContent = 'Codigo copiado';
                setTimeout(() => {
                    copyPreregistroCode.textContent = 'Copiar codigo';
                }, 1600);
            } catch (error) {
                window.prompt('Copia tu codigo generado:', code);
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closePreregistroModal();
                closePreregistroSuccessModal();
            }
        });

        @if ($errors->any())
            openPreregistroModal();
        @endif

        @if (session('preregistro_codigo'))
            openPreregistroSuccessModal();
            if (preregistroTicketUrl) {
                const iframe = document.createElement('iframe');
                iframe.style.display = 'none';
                iframe.src = preregistroTicketUrl;
                document.body.appendChild(iframe);
                setTimeout(() => iframe.remove(), 5000);
            }
        @endif

        const revealBlocks = document.querySelectorAll('.reveal-block');
        const revealItems = document.querySelectorAll('.reveal-item');
        const progressItems = document.querySelectorAll('.progress-track li');
        const progressDots = document.querySelectorAll('.progress-track .step-dot');
        const progressCard = document.querySelector('.progress-card');
        const progressTrack = document.querySelector('.progress-track');
        const progressCurrent = progressTrack?.querySelector('li.is-current') ?? progressTrack?.querySelector('li:last-child');
        const progressPrev = document.getElementById('progressPrev');
        const progressNext = document.getElementById('progressNext');

        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                io.unobserve(entry.target);
            });
        }, { threshold: 0.12 });

        revealBlocks.forEach((el) => io.observe(el));
        revealItems.forEach((el) => io.observe(el));

        const animateProgress = () => {
            progressItems.forEach((li, idx) => {
                window.setTimeout(() => li.classList.add('is-animated'), idx * 90);
            });
        };
        window.setTimeout(animateProgress, 220);

        const syncProgressMobileState = () => {
            if (!progressTrack) return;

            const isMobile = window.matchMedia('(max-width: 720px)').matches;
            const hasOverflow = progressTrack.scrollWidth - progressTrack.clientWidth > 10;
            const maxScroll = Math.max(progressTrack.scrollWidth - progressTrack.clientWidth, 0);
            const scrollLeft = progressTrack.scrollLeft;

            progressTrack.classList.toggle('has-overflow', isMobile && hasOverflow);
            progressCard?.classList.toggle('has-progress-overflow', isMobile && hasOverflow);
            if (progressPrev) {
                progressPrev.hidden = !(isMobile && hasOverflow);
                progressPrev.disabled = scrollLeft <= 8;
            }
            if (progressNext) {
                progressNext.hidden = !(isMobile && hasOverflow);
                progressNext.disabled = scrollLeft >= (maxScroll - 8);
            }
        };

        const centerCurrentProgressStep = () => {
            if (!progressTrack || !progressCurrent) return;
            if (!window.matchMedia('(max-width: 720px)').matches) return;

            const targetLeft = progressCurrent.offsetLeft - ((progressTrack.clientWidth - progressCurrent.clientWidth) / 2);
            const maxLeft = Math.max(progressTrack.scrollWidth - progressTrack.clientWidth, 0);
            progressTrack.scrollLeft = Math.min(Math.max(targetLeft, 0), maxLeft);
        };

        window.setTimeout(() => {
            centerCurrentProgressStep();
            syncProgressMobileState();
        }, 260);

        window.addEventListener('resize', () => {
            centerCurrentProgressStep();
            syncProgressMobileState();
        }, { passive: true });

        progressTrack?.addEventListener('scroll', () => {
            syncProgressMobileState();
        }, { passive: true });

        const scrollProgressByStep = (direction) => {
            if (!progressTrack) return;
            const stepWidth = progressTrack.querySelector('li')?.clientWidth ?? 96;
            progressTrack.scrollBy({
                left: direction * stepWidth * 1.35,
                behavior: 'smooth',
            });
        };

        progressPrev?.addEventListener('click', () => scrollProgressByStep(-1));
        progressNext?.addEventListener('click', () => scrollProgressByStep(1));

        const closeProgressTooltips = (except = null) => {
            progressItems.forEach((item) => {
                if (item === except) return;
                item.classList.remove('is-tooltip-open');
                item.querySelector('.step-dot')?.setAttribute('aria-expanded', 'false');
            });
        };

        progressDots.forEach((dot) => {
            dot.addEventListener('click', () => {
                const item = dot.closest('li');
                if (!item) return;

                const willOpen = !item.classList.contains('is-tooltip-open');
                closeProgressTooltips(item);
                item.classList.toggle('is-tooltip-open', willOpen);
                dot.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            });
        });

        document.addEventListener('click', (event) => {
            if (!event.target.closest('.progress-track li')) {
                closeProgressTooltips();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeProgressTooltips();
            }
        });

        if (typeof Intl !== 'undefined' && typeof Intl.DisplayNames !== 'undefined') {
            const regionNames = new Intl.DisplayNames(['es', 'en'], { type: 'region' });
            document.querySelectorAll('[data-country-name][data-country-iso]').forEach((el) => {
                const iso = (el.getAttribute('data-country-iso') || '').toUpperCase();
                if (!/^[A-Z]{2}$/.test(iso)) return;
                if ((el.textContent || '').trim() !== '') return;
                const label = regionNames.of(iso);
                if (label) el.textContent = label;
            });
        }

        const trackingPaymentNotice = document.getElementById('trackingPaymentNotice');
        if (trackingPaymentNotice) {
            const trackingPaymentPanel = trackingPaymentNotice.querySelector('.tracking-payment-modal__panel');
            const trackingPaymentCloseButtons = trackingPaymentNotice.querySelectorAll('[data-close-tracking-payment]');
            const trackingPaymentPreviousFocus = document.activeElement;

            const closeTrackingPaymentNotice = () => {
                trackingPaymentNotice.hidden = true;
                trackingPaymentNotice.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('tracking-payment-modal-open');
                document.removeEventListener('keydown', handleTrackingPaymentKeydown);
                if (trackingPaymentPreviousFocus instanceof HTMLElement && trackingPaymentPreviousFocus !== document.body) {
                    trackingPaymentPreviousFocus.focus({ preventScroll: true });
                }
            };

            const handleTrackingPaymentKeydown = (event) => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeTrackingPaymentNotice();
                    return;
                }

                if (event.key !== 'Tab') return;
                const focusable = [...trackingPaymentNotice.querySelectorAll('button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])')]
                    .filter((element) => element.getClientRects().length > 0);
                if (focusable.length === 0) {
                    event.preventDefault();
                    trackingPaymentPanel?.focus();
                    return;
                }

                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            };

            trackingPaymentNotice.hidden = false;
            trackingPaymentNotice.setAttribute('aria-hidden', 'false');
            document.body.classList.add('tracking-payment-modal-open');
            trackingPaymentCloseButtons.forEach((button) => button.addEventListener('click', closeTrackingPaymentNotice));
            trackingPaymentNotice.addEventListener('click', (event) => {
                if (event.target === trackingPaymentNotice) closeTrackingPaymentNotice();
            });
            document.addEventListener('keydown', handleTrackingPaymentKeydown);

            window.requestAnimationFrame(() => {
                trackingPaymentPanel?.focus({ preventScroll: true });
            });
        }
    </script>
</body>
</html>






