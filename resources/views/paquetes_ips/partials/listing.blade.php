@if($error)<div class="alert alert-warning" role="alert">{{ $error }}</div>@endif
@php
    $pendingDelivery = ($warehouseView ?? null) === 'por-entregar';
    $officeReception = ($workflowAction ?? '') === 'EMG';
    $directReception = !empty($smartReception) && !$readOnly;
    $officeListing = $pendingDelivery || $officeReception;
    $hasSearch = $pendingDelivery ? (filled($recipientSearch ?? null) || filled($bandejaSearch ?? null) || filled($search)) : filled($search);
    $searchPurpose = ($deliveryOnly ?? false) ? 'entregar' : (in_array($workflowAction ?? '', ['EMR', 'EMG', 'CUSTOMS_RETURN'], true) ? 'recibir' : '');
    $addLabel = $directReception ? 'Revisar recepción' : ($officeReception ? 'Agregar a recepción' : (($workflowAction ?? null) ? 'Agregar al paso' : (($deliveryOnly ?? false) ? 'Agregar a entrega' : 'Agregar')));
    $receptionPackage = !empty($smartReception) && filled($search) ? $packages->firstWhere('codigo', $search) : null;
    $receptionNextStep = $receptionPackage['reception_next_step'] ?? null;
    $awaitingCustomsReturn = ($receptionNextStep['action'] ?? null) === 'devolucion-aduana';
@endphp
<section class="ips-panel">
                <div class="ips-panel-header">
                    <h2>{{ $officeListing ? 'Buscar paquetes' : ($pageTitle ?? 'Paquetes de tu oficina') }}</h2>
                    @unless($officeListing)<span>{{ $error ? 'Consulta no disponible' : $packages->total().' resultados' }}</span>@endunless
                </div>
                <form method="GET" action="{{ $listingUrl ?? route('ips.index', \App\Support\IpsOfficeContext::parameters(request(), [])) }}" class="ips-search {{ $searchPurpose ? 'ips-search--operation' : '' }}">
                    @if(empty($combinedOffices) && $link?->ips_office_cd !== null)<input type="hidden" name="office_cd" value="{{ $link->ips_office_cd }}">@endif
                    @if($officeListing)
                        <div class="ips-office-search-field ips-office-search-field--primary">
                            <label for="ips-code">{{ $pendingDelivery ? 'Código, destinatario o dirección' : 'Código del paquete' }}</label>
                            @if($pendingDelivery)
                                <input id="ips-code" type="search" name="recipient_address_q" minlength="2" maxlength="100" value="{{ filled($recipientSearch ?? null) ? $recipientSearch : $search }}" placeholder="Ej. RR123456789BO" class="form-control" autocomplete="off" spellcheck="false" aria-describedby="ips-search-help" data-search-on-paste>
                            @else
                                <input id="ips-code" type="search" name="q" maxlength="35" value="{{ $search }}" placeholder="Ej. RR123456789BO" class="form-control" autocomplete="off" spellcheck="false" aria-describedby="ips-search-help">
                            @endif
                        </div>
                        @if($pendingDelivery)
                            <div class="ips-office-search-field ips-office-search-field--bandeja">
                                <label for="ips-bandeja">Bandeja <span>(opcional)</span></label>
                                <input id="ips-bandeja" type="search" name="bandeja" maxlength="100" value="{{ $bandejaSearch ?? '' }}" placeholder="Filtrar por bandeja" class="form-control" autocomplete="off">
                            </div>
                        @endif
                    @else
                        <label for="ips-code" class="{{ $searchPurpose ? 'ips-search-label' : 'sr-only' }}">{{ $searchPurpose ? 'Escanea o escribe el código del paquete para '.$searchPurpose : 'Código de seguimiento o parte del código S10' }}</label>
                        <input id="ips-code" type="search" name="q" maxlength="35" value="{{ $search }}" placeholder="Escanea o escribe un código…" class="form-control" autocomplete="off">
                    @endif
                    @if($preferredReceptaclePid ?? null)<input type="hidden" name="receptacle_pid" value="{{ $preferredReceptaclePid }}">@endif
                    <button type="submit" class="btn btn-primary ips-search-submit"><i @class(['fas fa-search', 'mr-2' => !$officeListing]) aria-hidden="true"></i><span>{{ $directReception ? 'Buscar y revisar' : ($officeListing ? ($officeReception && !$readOnly ? 'Consultar código' : 'Buscar') : ($searchPurpose ? 'Buscar para '.$searchPurpose : 'Buscar')) }}</span></button>
                    @if($hasSearch)<a href="{{ $listingClearUrl ?? $listingUrl ?? route('ips.index', \App\Support\IpsOfficeContext::parameters(request(), [])) }}" class="btn btn-light" @if($pendingDelivery) data-clear-after-selection @endif>Limpiar</a>@endif
                    @if($officeListing)
                        <p id="ips-search-help">
                            @if($directReception)
                                Escanea o escribe el código y pulsa Enter para revisar la recepción.
                            @elseif($officeSearchRequired ?? false)
                                {{ $pendingDelivery ? 'Los envíos se consultan cuando buscas por código, destinatario, dirección o bandeja.' : 'Los paquetes se consultan en IPS cuando escribes o escaneas un código; el escaneo no lo agrega.' }}
                            @elseif($readOnly)
                                {{ $pendingDelivery ? 'Puedes combinar la búsqueda con el filtro de bandeja.' : 'Escribe o escanea un código para consultar su estado; al escribir una parte verás coincidencias.' }}
                            @elseif($pendingDelivery)
                                Revisa el código y su estado y pulsa Agregar a entrega para preparar la baja. Escanear no lo agrega.
                            @else
                                Escanea o escribe el código y pulsa Enter para buscar. Revisa el paquete y su estado; solo se agregará cuando pulses «Agregar».
                            @endif
                        </p>
                    @endif
                </form>
                @if($officeListing)
                    <div class="ips-office-results">
                        <h3>{{ $hasSearch ? 'Resultados de la búsqueda' : (($officeSearchRequired ?? false) ? 'Listo para buscar' : ($pendingDelivery ? 'Envíos pendientes' : 'Envíos por recibir')) }}</h3>
                        <span>{{ $error ? 'Consulta no disponible' : trans_choice('{1} :count paquete|[0,*] :count paquetes', $packages->total()) }}</span>
                        @if(!$readOnly && !$directReception)<a class="ips-office-tray-link" href="#ips-office-tray"><i class="fas fa-clipboard-list" aria-hidden="true"></i> Ver bandeja</a>@endif
                    </div>
                    @if($directReception && $packages->getCollection()->contains(fn ($package) => (int) ($package['_manual_duplicate_count'] ?? 1) > 1))
                        <div class="alert alert-danger mx-3 mt-3 mb-2" role="alert">
                            <strong>Código duplicado.</strong> Revisa si el envío ya está registrado y corrige el código antes de recibirlo. No se puede recibir mientras SITRA tenga más de un registro con ese código.
                        </div>
                    @endif
                @endif
                @if(!$officeListing && ($workflowHint ?? null))<p class="ips-footnote px-3 pt-0" role="note">{{ $workflowHint }}</p>@endif
                @if($receptionNextStep)
                    <section class="alert alert-warning mx-3 mt-3 mb-2" aria-labelledby="ips-reception-next-title">
                        <h3 id="ips-reception-next-title" class="h6 font-weight-bold">Pasos para recibir {{ $receptionPackage['codigo'] }}</h3>
                        <ol class="mb-0 pl-4">
                            @if($awaitingCustomsReturn)
                                <li>En {{ $receptionNextStep['office'] }}, registra la devolución de Aduana (evento 38) cuando el paquete regrese físicamente a Correo.</li>
                            @endif
                            <li>Desde {{ $receptionNextStep['office'] }}, registra el despacho (evento 35) a la oficina de destino indicada en el marbete.</li>
                            <li>Cuando el paquete llegue a la oficina de destino, búscalo en «Recibir en oficina» y confirma la recepción (evento 32).</li>
                        </ol>
                        @if($receptionNextStep['url'])
                            <a class="btn btn-sm btn-outline-dark mt-2" href="{{ $receptionNextStep['url'] }}">{{ $awaitingCustomsReturn ? 'Abrir devolución de Aduana' : 'Abrir despacho nacional' }}</a>
                        @endif
                    </section>
                @endif
                @unless($isInternationalPage ?? false)
                <nav class="ips-tabs" aria-label="Filtrar paquetes">
                    @foreach(['all'=>'Todos', 'reception'=>'Por recibir', 'pending'=>'Para retiro / reparto', 'returns'=>'Devoluciones IPS', 'delivered'=>'Entregados'] as $value=>$label)
                        <a class="{{ $stage===$value?'is-active':'' }}" href="{{ route('ips.index', \App\Support\IpsOfficeContext::parameters(request(), ['stage'=>$value,'q'=>$search])) }}" @if($stage===$value) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                @endunless
                <div class="table-responsive">
                    <table @class(['table ips-table', 'ips-office-table' => $officeListing]) @if($officeListing) data-no-responsive @endif>
                        <thead>
                            <tr>
                                @if($officeListing)
                                <th scope="col">Código / ID local</th>
                                <th scope="col">Destinatario</th>
                                <th scope="col">Dirección</th>
                                @if($pendingDelivery)<th scope="col">Bandeja</th>@endif
                                <th scope="col">Estado</th>
                                <th scope="col">Acción</th>
                                @else
                                <th scope="col">Código / ID local</th>
                                <th scope="col">Destinatario</th>
                                <th scope="col">Teléfono</th>
                                <th scope="col">Ciudad / dirección</th>
                                <th scope="col">{{ ($workflowAction ?? '') === 'EMG' ? 'Oficina de origen → entrega' : 'Oficina actual → destino' }}</th>
                                <th scope="col">Peso / clase</th>
                                <th scope="col">Tributable</th>
                                <th scope="col">Etapa / último movimiento</th>
                                <th scope="col">Acción</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                        @forelse($packages as $package)
                            @php
                                $address = $package['address'] ?? null;
                                $packageEvent = (int) ($package['operational_event_cd'] ?? $package['event_cd'] ?? 0);
                                $selectionEntry = $selection[$package['codigo']] ?? null;
                                $selectionMatchesPackage = $selectionEntry && strtolower((string) ($selectionEntry['package']['id'] ?? '')) === strtolower((string) ($package['id'] ?? ''));
                                $selectionStatus = $selectionMatchesPackage ? ($selectionEntry['status'] ?? null) : null;
                                $manualReceiptSelected = $selectionMatchesPackage && !empty($selectionEntry['manual_receipt_override']);
                                $recordedAttempt = $selectionStatus === 'succeeded' && ($selectionEntry['payload']['event'] ?? null) === 'EMH';
                                $displayStageLabel = ($workflowAction ?? '') === 'EMG'
                                    ? match ($packageEvent) {
                                        13 => 'En saca nacional · en tránsito',
                                        35, 72 => 'Despachado hacia esta oficina',
                                        default => $package['stage']['label'],
                                    }
                                    : $package['stage']['label'];
                            @endphp
                            <tr data-package-code="{{ $package['codigo'] }}" data-mailitm-pid="{{ $package['id'] ?? '' }}">
                                <td class="ips-code-cell"><strong class="ips-code">{{ $package['codigo'] }}</strong>@if(!empty($package['search_match']))<small class="ips-search-match">{{ $package['search_match'] }}</small>@endif @if(!empty($package['_manual_duplicate_count']) && $package['_manual_duplicate_count'] > 1)<small class="text-warning">Registro SITRA {{ substr((string) ($package['id'] ?? ''), 0, 8) }}</small>@endif @if(!$officeListing || filled($package['local_id']))<small>{{ $package['local_id'] ?: 'Sin ID local' }}</small>@endif</td>
                                @if($officeListing)
                                    <td class="ips-recipient-cell">
                                        <strong>{{ $package['recipient'] ?: 'Destinatario sin registrar' }}</strong>
                                        @if($package['phone'])<small><i class="fas fa-phone mr-1" aria-hidden="true"></i>{{ $package['phone'] }}</small>@endif
                                    </td>
                                    <td class="ips-address-cell">
                                        <div class="ips-office-address"><i class="fas fa-map-marker-alt" aria-hidden="true"></i><span>{{ filled($address) ? $address : 'Sin dirección registrada' }}</span></div>
                                        @if($package['city'])<small>{{ $package['city'] }}</small>@endif
                                    </td>
                                    @if($pendingDelivery)
                                        <td class="ips-bandeja-cell"><span class="sr-only">Bandeja </span><span class="ips-bandeja-tag">{{ filled($package['bandeja'] ?? null) ? $package['bandeja'] : 'Sin bandeja' }}</span></td>
                                    @endif
                                    <td class="ips-state-cell">
                                        <span class="badge badge-{{ $package['stage']['tone'] }}">{{ $displayStageLabel }}</span>
                                        @if(!empty($package['event_at_local']))<small>{{ \Illuminate\Support\Carbon::parse($package['event_at_local'])->format('d/m/Y H:i') }}</small>@endif
                                        <details class="ips-package-details">
                                            <summary aria-label="Detalles de {{ $package['codigo'] }}">Ver detalles</summary>
                                            <dl>
                                                <dt>Oficina en IPS</dt><dd>{{ $package['office_name'] ?: 'Sin oficina' }}</dd>
                                                @if($package['next_office_name'])<dt>Destino en IPS</dt><dd>{{ $package['next_office_name'] }}</dd>@endif
                                                @if(!empty($package['workbench_office_name']))<dt>Oficina de trabajo</dt><dd>{{ $package['workbench_office_name'] }}{{ !empty($package['workbench_office_fcd']) ? ' · '.$package['workbench_office_fcd'] : '' }}</dd>@endif
                                                <dt>Peso y clase</dt><dd>{{ $package['weight_kg'] !== null ? number_format($package['weight_kg'], 3, ',', '.') . ' kg' : 'Sin peso' }} · {{ $package['mail_class'] ?: 'Sin clase' }}</dd>
                                                <dt>Tributable</dt><dd>{{ match((string)($package['dutiable_ind'] ?? '')) {'Y','1'=>'Sí','N','0'=>'No',default=>'No registrado'} }}</dd>
                                                @if(!empty($directReception) || !empty($package['reception_block_reason']))<dt>Movimiento IPS</dt><dd>Evento {{ $package['operational_event_cd'] ?? $package['event_cd'] }} · estado {{ $package['state_cd'] ?? 'no informado' }}</dd>@endif
                                                @if(!empty($package['_manual_duplicate_count']) && $package['_manual_duplicate_count'] > 1)<dt>ID interno SITRA</dt><dd>{{ $package['id'] ?? 'No informado' }}</dd>@endif
                                            </dl>
                                        </details>
                                    </td>
                                @else
                                <td>{{ $package['recipient'] ?: 'No registrado' }}</td>
                                <td>{{ $package['phone'] ?: 'No registrado' }}</td>
                                <td>{{ $package['city'] ?: 'No registrada' }}<small>{{ filled($address) ? $address : 'Sin dirección registrada' }}</small></td>
                                <td>{{ $package['office_name'] ?: 'Sin oficina' }}@if($package['next_office_name'])<small>→ {{ $package['next_office_name'] }}</small>@endif @if(!empty($package['workbench_office_name']))<small class="font-weight-bold">{{ $package['workbench_office_name'] }} · {{ $package['workbench_office_fcd'] ?? '' }}</small>@endif</td>
                                <td>{{ $package['weight_kg'] !== null ? number_format($package['weight_kg'], 3, ',', '.') . ' kg' : 'Sin peso' }}<small>Clase {{ $package['mail_class'] ?: 'no registrada' }}</small></td>
                                <td>{{ match((string)($package['dutiable_ind'] ?? '')) {'Y','1'=>'Sí','N','0'=>'No',default=>'No registrado'} }}</td>
                                <td><span class="badge badge-{{ $package['stage']['tone'] }}">{{ $displayStageLabel }}</span><small>{{ !empty($package['event_at_local']) ? \Illuminate\Support\Carbon::parse($package['event_at_local'])->format('d/m/Y H:i') : 'Hora local no informada' }}</small>@if(!empty($directReception) || !empty($package['reception_block_reason']))<small>Evento {{ $package['operational_event_cd'] ?? $package['event_cd'] }} · estado IPS {{ $package['state_cd'] ?? 'no informado' }}</small>@endif</td>
                                @endif
                                <td class="ips-action-cell">
                                    @if($directReception && (int) ($package['_manual_duplicate_count'] ?? 1) > 1)
                                        <span class="badge badge-danger">Código duplicado</span>
                                        <small class="d-block text-danger" role="alert">Revisa si el envío ya está registrado y corrige el código. No se permite recibir este registro duplicado.</small>
                                    @elseif(!empty($package['_bolipost_only']) && ($pendingDelivery ?? false))
                                        <form method="POST" action="{{ route('internacional.destination.local.deliver', \App\Support\IpsOfficeContext::parameters(request(), [])) }}">
                                            @csrf
                                            <input type="hidden" name="codigo" value="{{ $package['codigo'] }}">
                                            <input type="hidden" name="destinatario" value="{{ $package['recipient'] }}">
                                            <input type="hidden" name="telefono" value="{{ $package['phone'] }}">
                                            <input type="hidden" name="zona" value="{{ $package['address'] }}">
                                            <input type="hidden" name="peso" value="{{ $package['weight_kg'] }}">
                                            <input type="hidden" name="bandeja" value="{{ $package['bandeja'] }}">
                                            <label class="small d-block"><input type="checkbox" name="physical_delivery_confirmed" value="1" required> Entrega física confirmada</label>
                                            <button class="btn btn-sm btn-success" type="submit">Registrar entrega local</button>
                                        </form>
                                        <small class="text-warning">Solo BOLIPOST · sin evento IPS</small>
                                    @elseif(!empty($package['delivery_after_attempt_url']))
                                        <a class="btn btn-sm btn-outline-success" href="{{ $package['delivery_after_attempt_url'] }}">Entregar directamente</a>
                                    @elseif($readOnly ?? false)<span class="text-muted">Solo consulta</span>
                                    @elseif($directReception && (in_array($selectionStatus, ['processing', 'uncertain'], true) || ($selectionStatus === 'ready' && ($manualReceiptSelected || $packageEvent !== 32 || !empty($package['route_mismatch_receipt'])))))
                                        <button type="button" class="btn btn-sm btn-outline-primary ips-review-reception" data-code="{{ $package['codigo'] }}" data-mailitm-pid="{{ $package['id'] ?? '' }}">Revisar recepción</button>
                                    @elseif(($workflowAction ?? '') === 'EMG' && $packageEvent === 32 && empty($package['route_mismatch_receipt']))<button type="button" class="btn btn-sm btn-outline-success ips-already-received" data-code="{{ $package['codigo'] }}"><i class="fas fa-check"></i> Ya recibido</button>
                                    @elseif(!empty($package['customs_hold_recorded']))<span class="text-success">Recepción registrada</span><small role="status">{{ $package['reception_block_reason'] }}</small>
                                    @elseif(!$directReception && isset($selection[$package['codigo']]))<span class="text-success"><i class="fas fa-check" aria-hidden="true"></i> {{ $recordedAttempt ? 'Intento registrado' : ($pendingDelivery && $selectionStatus === 'succeeded' ? 'Entrega registrada' : 'En bandeja') }}</span>
                                    @elseif(($workflowAction ?? '') === 'EMG' && !empty($package['receipt_office_options']))
                                        <form class="ips-selection-add" method="POST" action="{{ $selectionAddUrl }}">@csrf
                                            <input type="hidden" name="codigo" value="{{ $package['codigo'] }}">
                                            <input type="hidden" name="mailitm_pid" value="{{ $package['id'] ?? '' }}">
                                            <button class="btn btn-sm btn-outline-primary">{{ $addLabel }}</button>
                                        </form>
                                        <small class="text-warning">{{ $package['receipt_office_note'] }}</small>
                                    @elseif($receptionNextStep && $receptionPackage['codigo'] === $package['codigo'])
                                        <span class="text-muted">{{ $awaitingCustomsReturn ? 'Pendiente de devolución de Aduana' : 'Pendiente de despacho' }}</span>
                                    @elseif(($workflowAction ?? '') === 'EMG' && !empty($package['reception_block_reason']))<span class="text-muted">No recepcionable en esta oficina</span><small class="text-warning" role="status">{{ $package['reception_block_reason'] }}</small>
                                    @elseif(($workflowAction ?? '') === 'EMG' && !empty($package['route_mismatch_receipt']))<form class="ips-selection-add" method="POST" action="{{ $selectionAddUrl ?? route('ips.selection.add', \App\Support\IpsOfficeContext::parameters(request(), [])) }}">@csrf<input type="hidden" name="codigo" value="{{ $package['codigo'] }}">
                                            <input type="hidden" name="mailitm_pid" value="{{ $package['id'] ?? '' }}"><button class="btn btn-sm btn-outline-warning"><i class="fas fa-exclamation-triangle"></i> Revisar recepción aquí</button></form><small class="text-warning" role="status">{{ $package['route_mismatch_note'] }}</small>
                                    @elseif(!empty($smartReception) && !empty($package['bolivian_destination_confirmation_required']))
                                        <form class="ips-selection-add" method="POST" action="{{ $selectionAddUrl }}">@csrf
                                            <input type="hidden" name="codigo" value="{{ $package['codigo'] }}">
                                            <input type="hidden" name="mailitm_pid" value="{{ $package['id'] ?? '' }}">
                                            <button class="btn btn-sm btn-outline-warning">Revisar recepción</button>
                                        </form>
                                        <small class="text-warning">La ruta IPS llega a esta oficina. Verifica el país de destino en el marbete.</small>
                                    @elseif(!empty($smartReception) && !empty($package['cross_office_customs_receipt_action']))
                                        <form class="ips-selection-add" method="POST" action="{{ $selectionAddUrl }}">@csrf
                                            <input type="hidden" name="codigo" value="{{ $package['codigo'] }}">
                                            <input type="hidden" name="mailitm_pid" value="{{ $package['id'] ?? '' }}">
                                            <button class="btn btn-sm btn-outline-warning">{{ $package['cross_office_customs_receipt_action'] === 'CUSTOMS_RETURN' ? 'Recibir devolución de Aduana aquí' : 'Recibir en Aduana aquí' }}</button>
                                        </form>
                                    @elseif(($deliveryOnly ?? false) && !empty($package['customs_return_available']))<a class="btn btn-sm btn-outline-warning" href="{{ route('internacional.section', \App\Support\IpsOfficeContext::parameters(request(), ['section' => 'recepcion-oficina', 'q' => strtoupper($package['codigo'])])) }}"><i class="fas fa-undo mr-1" aria-hidden="true"></i>Registrar retorno de Aduana (38)</a><small>Usa esta opción solo si Aduana ya lo devolvió físicamente.</small>
                                    @elseif(($deliveryOnly ?? false) && empty(array_intersect(array_keys($deliveryActionLabels), $package['allowed_actions'] ?? [])))<span class="text-muted">Sin paso de distribución habilitado</span>@if(!empty($package['delivery_block_reason']))<small class="text-warning">{{ $package['delivery_block_reason'] }}</small>@endif
                                    @elseif(!empty($smartReception) ? empty($package['allowed_actions']) : (($workflowAction ?? null) && !in_array($workflowAction, $package['allowed_actions'] ?? [], true)))<span class="text-muted">No habilitado para el siguiente paso</span>
                                    @elseif(!($workflowAction ?? null) && !($deliveryOnly ?? false) && !empty($package['allowed_actions']) && empty(array_intersect($package['allowed_actions'], array_keys($actions))))<span class="text-muted">Continúa desde Internacional</span>
                                    @elseif(empty($package['allowed_actions']) && strtoupper($search) !== strtoupper($package['codigo']))<span class="text-muted" title="Este paquete no tiene movimientos pendientes">Histórico</span>
                                    @else
                                        <form class="ips-selection-add" method="POST" action="{{ $selectionAddUrl ?? route('ips.selection.add', \App\Support\IpsOfficeContext::parameters(request(), [])) }}">
                                            @csrf
                                            <input type="hidden" name="codigo" value="{{ $package['codigo'] }}">
                                            <input type="hidden" name="mailitm_pid" value="{{ $package['id'] ?? '' }}">
                                            @if(($workflowAction ?? '') === 'CUSTOMS_RETURN' && $preferredReceptaclePid)<input type="hidden" name="receptacle_pid" value="{{ $preferredReceptaclePid }}">@endif
                                            @if($deliveryOnly ?? false)<input type="hidden" name="workflow" value="delivery">@endif
                                            <button class="btn btn-sm btn-outline-primary"><i class="fas fa-plus" aria-hidden="true"></i>
                                                @if(!empty($package['customs_counter_delivery'])) Agregar devolución y entrega
                                                @else {{ $addLabel === 'Agregar' && empty($package['allowed_actions']) ? 'Agregar consulta' : $addLabel }}
                                                @endif
                                            </button>
                                        </form>
                                    @endif
                                    @if($directReception && (int) ($package['_manual_duplicate_count'] ?? 1) <= 1 && !$readOnly && !$manualReceiptSelected && !in_array($selectionStatus, ['processing', 'uncertain'], true))
                                        <form class="ips-selection-add mt-2" method="POST" action="{{ $selectionAddUrl }}">
                                            @csrf
                                            <input type="hidden" name="codigo" value="{{ $package['codigo'] }}">
                                            <input type="hidden" name="mailitm_pid" value="{{ $package['id'] ?? '' }}">
                                            <input type="hidden" name="manual_receipt_override" value="1">
                                            <input type="hidden" name="manual_receipt_duplicate_count" value="{{ $package['_manual_duplicate_count'] ?? 1 }}">
                                            <button class="btn btn-sm btn-outline-warning" type="submit">Recibir con revisión manual</button>
                                        </form>
                                        <small class="d-block text-warning mt-1">{{ $package['manual_receipt_anomaly'] ?? 'Se verificará y mostrará la etapa de IPS antes de registrar la recepción.' }}</small>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $officeListing ? ($pendingDelivery ? 6 : 5) : 9 }}" class="ips-empty"><i class="fas fa-{{ $hasSearch ? 'search' : 'inbox' }}" aria-hidden="true"></i><p>{{ $error ? 'Listado no disponible.' : (($officeSearchRequired ?? false) ? $emptyMessage : (!$hasSearch && $pendingDelivery ? 'No hay paquetes por entregar en esta oficina.' : ($emptyMessage ?? 'No hay paquetes que coincidan con esta búsqueda y oficina.'))) }}</p></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if(!$error && (!$officeListing || $packages->hasPages()))<div class="ips-pagination"><span>Página {{ $packages->currentPage() }} de {{ $packages->lastPage() }}</span>{{ $packages->links() }}</div>@endif
            </section>
            @unless($officeListing)
                @if($workflowAction ?? null)
                    <p class="ips-footnote">Cada paquete conserva su propio evento e historial IPS; trabaja en lotes compatibles.</p>
                @elseif($deliveryOnly ?? false)
                    <p class="ips-footnote">Primero recibe el paquete en esta oficina (evento 32). Después podrás registrar la baja. La devolución de Aduana se registra en su paso correspondiente y requiere recepción antes de la entrega.</p>
                @else
                    <p class="ips-footnote">La etapa se obtiene del historial IPS. Un paquete retornado de aduana aún no equivale a un despacho. La oficina de destino se muestra cuando IPS la registra.</p>
                @endif
            @endunless
