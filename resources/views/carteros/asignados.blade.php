@extends('adminlte::page')
@section('title', 'Carteros - Asignados')
@section('template_title')
    Carteros - Asignados
@endsection

@section('content')
    @php
        $canChangeAsignados = auth()->user()?->can('feature.carteros.asignados.change') ?? false;
        $canUnassignAsignados = auth()->user()?->can('feature.carteros.asignados.unassign') ?? false;
        $canReportAsignados = auth()->user()?->can('feature.carteros.asignados.report') ?? false;
    @endphp
    <div class="carteros-wrap">
        <div class="card card-carteros">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center flex-wrap">
                    <h3 class="card-title mb-0">Paquetes en Estado CARTERO</h3>
                    <div class="d-flex align-items-center flex-wrap asignados-header-actions">
                        @if($canReportAsignados)
                            <button
                                type="button"
                                class="btn btn-carteros-report"
                                data-toggle="modal"
                                data-target="#assignedHistoryReportModal"
                            >
                                <i class="fas fa-file-pdf mr-1"></i> Generar reporte
                            </button>
                        @endif
                        <span class="carteros-chip">Asignados</span>
                    </div>
                </div>
                <div class="asignados-toolbar">
                    <div class="asignados-search-cluster">
                        <input
                            id="asignados-search"
                            type="text"
                            class="form-control asignados-search-input"
                            placeholder="Buscar por codigo, cod_especial o nombre del cartero"
                        >
                        <select id="asignados-city-filter" class="form-control asignados-city-select">
                            <option value="">Todas las ciudades</option>
                            @foreach ($ciudadesAsignadas as $ciudad)
                                <option value="{{ $ciudad['value'] }}">{{ $ciudad['label'] }}</option>
                            @endforeach
                        </select>
                        <select id="asignados-cartero-filter" class="form-control asignados-cartero-select">
                            <option value="">Todos los carteros</option>
                            @foreach ($carterosAsignados as $cartero)
                                <option value="{{ $cartero['id'] }}" data-city="{{ $cartero['city'] }}">
                                    {{ $cartero['name'] }}{{ $cartero['city_label'] !== 'Sin ciudad' ? ' - ' . $cartero['city_label'] : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="asignados-actions">
                            <button id="asignados-search-btn" type="button" class="btn btn-carteros-secondary">Buscar</button>
                            <button id="asignados-clear-btn" type="button" class="btn btn-carteros-clear">Limpiar</button>
                        </div>
                    </div>
                    <div id="asignados-count" class="asignados-count">Mostrando 0 registros</div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive asignados-table-wrap">
                    <table class="table table-striped table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Codigo</th>
                                <th>Destinatario</th>
                                <th>Telefono</th>
                                <th>Ciudad</th>
                                <th>Zona</th>
                                <th>Peso</th>
                                <th>Estado</th>
                                <th>Asignado a</th>
                                <th>Intento</th>
                                <th>Fecha</th>
                                <th>Accion</th>
                            </tr>
                        </thead>
                        <tbody id="tabla-asignados-body">
                            <tr>
                                <td colspan="12" class="text-center py-4">Cargando datos...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer clearfix asignados-pagination-wrap">
                <ul class="pagination pagination-sm m-0 float-right asignados-pagination">
                    <li class="page-item" id="prev-page-item">
                        <a class="page-link" href="#" id="prev-page-link">Anterior</a>
                    </li>
                    <li class="page-item disabled">
                        <span class="page-link" id="page-indicator">Pagina 1 de 1</span>
                    </li>
                    <li class="page-item" id="next-page-item">
                        <a class="page-link" href="#" id="next-page-link">Siguiente</a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <div class="modal fade" id="changeAssignedCarteroModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form id="changeAssignedCarteroForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Cambiar cartero</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">
                            Paquete: <strong id="changeAssignedCarteroCode">-</strong>
                        </p>
                        <p class="text-muted small mb-3">
                            Cartero actual: <span id="changeAssignedCarteroCurrent">Sin cartero</span>
                        </p>
                        <div class="form-group mb-0">
                            <label for="changeAssignedCarteroUser" class="font-weight-bold">Nuevo cartero</label>
                            <select
                                id="changeAssignedCarteroUser"
                                class="form-control"
                                required
                                @disabled(collect($carterosDisponibles ?? [])->isEmpty())
                            >
                                <option value="">Seleccione cartero...</option>
                                @foreach(($carterosDisponibles ?? collect()) as $cartero)
                                    <option value="{{ $cartero->id }}">
                                        {{ $cartero->name }} - {{ $cartero->ciudad ?: 'SIN CIUDAD' }}
                                    </option>
                                @endforeach
                            </select>
                            @if(collect($carterosDisponibles ?? [])->isEmpty())
                                <small class="form-text text-danger">No hay carteros disponibles en tu departamento.</small>
                            @endif
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
                        <button
                            type="submit"
                            id="changeAssignedCarteroSubmit"
                            class="btn btn-primary"
                            @disabled(collect($carterosDisponibles ?? [])->isEmpty())
                        >
                            Cambiar cartero
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if($canReportAsignados)
    <div class="modal fade" id="assignedHistoryReportModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form method="GET" action="{{ route('carteros.asignados.report') }}" target="_blank">
                    <div class="modal-header report-modal-header">
                        <div>
                            <h5 class="modal-title">Generar reporte por cartero</h5>
                            <small>Paquetes que salieron con el cartero segun el historial de eventos.</small>
                        </div>
                        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="reportAssignedCartero" class="font-weight-bold">Cartero</label>
                            <select
                                id="reportAssignedCartero"
                                name="user_id"
                                class="form-control"
                                required
                                @disabled(collect($carterosDisponibles ?? [])->isEmpty())
                            >
                                <option value="">Seleccione un cartero...</option>
                                @foreach(($carterosDisponibles ?? collect()) as $cartero)
                                    <option value="{{ $cartero->id }}">
                                        {{ $cartero->name }} - {{ $cartero->ciudad ?: 'SIN CIUDAD' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group mb-md-0">
                                    <label for="reportFechaDesde" class="font-weight-bold">Fecha desde</label>
                                    <input id="reportFechaDesde" name="fecha_desde" type="date" class="form-control" value="{{ now()->toDateString() }}" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group mb-0">
                                    <label for="reportFechaHasta" class="font-weight-bold">Fecha hasta</label>
                                    <input id="reportFechaHasta" name="fecha_hasta" type="date" class="form-control" value="{{ now()->toDateString() }}" required>
                                </div>
                            </div>
                        </div>
                        @if(collect($carterosDisponibles ?? [])->isEmpty())
                            <div class="alert alert-warning mt-3 mb-0">No hay carteros habilitados en tu departamento.</div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-carteros-report" @disabled(collect($carterosDisponibles ?? [])->isEmpty())>
                            <i class="fas fa-file-pdf mr-1"></i> Generar PDF
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
@endsection

@section('css')
    @include('carteros.partials.theme')
    <style>
        .asignados-toolbar {
            margin-top: 14px;
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .asignados-header-actions {
            gap: 10px;
        }

        .btn-carteros-report {
            background: #dc2626;
            border: 1px solid #dc2626;
            color: #fff;
            border-radius: 10px;
            font-weight: 800;
            padding: 8px 14px;
        }

        .btn-carteros-report:hover,
        .btn-carteros-report:focus {
            background: #b91c1c;
            border-color: #b91c1c;
            color: #fff;
        }

        .report-modal-header {
            background: var(--carteros-primary);
            color: #fff;
        }

        .asignados-search-cluster {
            flex: 1 1 980px;
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .asignados-search-input {
            flex: 2.2 1 320px;
        }

        .asignados-city-select {
            flex: 1 1 210px;
            max-width: 240px;
        }

        .asignados-cartero-select {
            flex: 1.2 1 260px;
            max-width: 320px;
        }

        .asignados-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 0 0 auto;
        }

        .asignados-count {
            color: rgba(255, 255, 255, 0.9);
            font-weight: 800;
            white-space: nowrap;
            flex: 0 0 auto;
            min-height: 44px;
            display: flex;
            align-items: center;
            margin-left: auto;
        }

        .asignados-search-cluster .form-control {
            min-height: 44px;
            border-radius: 10px;
            border-color: #cbd5e1;
            box-shadow: none;
        }

        .asignados-search-cluster .form-control:focus {
            border-color: var(--carteros-primary);
            box-shadow: 0 0 0 0.15rem rgba(32, 83, 154, 0.12);
        }

        .btn-carteros-secondary {
            background: var(--carteros-secondary);
            border-color: var(--carteros-secondary);
            color: #fff;
            min-height: 44px;
            border-radius: 12px;
            font-weight: 800;
        }

        .btn-carteros-secondary:hover {
            background: #f4c21d;
            border-color: #f4c21d;
            color: #fff;
        }

        .btn-carteros-clear {
            background: #fff;
            border: 1px solid rgba(32, 83, 154, 0.22);
            color: var(--carteros-primary);
            min-height: 44px;
            border-radius: 12px;
            font-weight: 800;
        }

        .btn-carteros-clear:hover {
            background: rgba(32, 83, 154, 0.05);
            color: var(--carteros-primary);
        }

        .asignados-actions .btn {
            min-width: 92px;
        }

        .asignados-table-wrap {
            border-top: 1px solid #e4e8f2;
        }

        .asignados-pagination-wrap {
            overflow-x: auto;
        }

        .asignados-pagination {
            flex-wrap: nowrap;
            width: max-content;
        }

        .btn-carteros-danger {
            background: #fff1f2;
            border: 1px solid #f5c2c7;
            color: #b42318;
            min-height: 38px;
            border-radius: 10px;
            font-weight: 800;
            padding: 8px 14px;
        }

        .btn-carteros-danger:hover {
            background: #ffe4e6;
            color: #912018;
        }

        @media (max-width: 1399.98px) {
            .asignados-search-cluster {
                flex: 1 1 100%;
            }

            .asignados-count {
                margin-left: 0;
            }
        }

        @media (max-width: 991.98px) {
            .asignados-toolbar {
                align-items: stretch;
            }

            .asignados-search-input,
            .asignados-city-select,
            .asignados-cartero-select {
                flex: 1 1 100%;
                max-width: none;
            }

            .asignados-actions {
                width: 100%;
            }

            .asignados-actions .btn {
                flex: 1 1 0;
            }

            .asignados-count {
                width: 100%;
                justify-content: flex-start;
            }
        }
    </style>
@endsection

@section('js')
    <script>
        (function() {
            let currentPage = 1;
            const perPage = 25;
            let currentSearch = '';

            const body = document.getElementById('tabla-asignados-body');
            const pageIndicator = document.getElementById('page-indicator');
            const prevItem = document.getElementById('prev-page-item');
            const nextItem = document.getElementById('next-page-item');
            const prevLink = document.getElementById('prev-page-link');
            const nextLink = document.getElementById('next-page-link');
            const searchInput = document.getElementById('asignados-search');
            const searchBtn = document.getElementById('asignados-search-btn');
            const clearBtn = document.getElementById('asignados-clear-btn');
            const cityFilter = document.getElementById('asignados-city-filter');
            const carteroFilter = document.getElementById('asignados-cartero-filter');
            const countText = document.getElementById('asignados-count');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const canChangeAsignados = @json($canChangeAsignados);
            const canUnassignAsignados = @json($canUnassignAsignados);
            const changeModal = document.getElementById('changeAssignedCarteroModal');
            const changeForm = document.getElementById('changeAssignedCarteroForm');
            const changeCode = document.getElementById('changeAssignedCarteroCode');
            const changeCurrent = document.getElementById('changeAssignedCarteroCurrent');
            const changeUserSelect = document.getElementById('changeAssignedCarteroUser');
            const changeSubmit = document.getElementById('changeAssignedCarteroSubmit');
            let pendingChangeRow = null;
            const carteroOptions = Array.from(carteroFilter.options).map(function(option) {
                return {
                    value: option.value,
                    label: option.textContent,
                    city: option.getAttribute('data-city') || ''
                };
            });

            function escapeHtml(value) {
                if (value === null || value === undefined) return '';
                return String(value)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function packageTypeLabel(type) {
                return type === 'POSTAL_SHOPPER' ? 'POSTAL SHOPPER' : (type || '');
            }

            function setLoading() {
                body.innerHTML = '<tr><td colspan="12" class="text-center py-4">Cargando datos...</td></tr>';
                countText.textContent = 'Cargando registros...';
            }

            function setError() {
                body.innerHTML = '<tr><td colspan="12" class="text-center text-danger py-4">Error cargando datos.</td></tr>';
                countText.textContent = 'No se pudo contar los registros';
            }

            function syncCarteroOptions() {
                const selectedCity = cityFilter.value || '';
                const selectedCartero = carteroFilter.value || '';
                const filteredOptions = carteroOptions.filter(function(option) {
                    if (option.value === '') {
                        return true;
                    }

                    return selectedCity === '' || option.city === selectedCity;
                });

                carteroFilter.innerHTML = filteredOptions.map(function(option) {
                    const selected = option.value === selectedCartero ? ' selected' : '';
                    const cityAttr = option.city ? ' data-city="' + escapeHtml(option.city) + '"' : '';

                    return '<option value="' + escapeHtml(option.value) + '"' + cityAttr + selected + '>' + escapeHtml(option.label) + '</option>';
                }).join('');

                if (selectedCartero !== '' && !filteredOptions.some(function(option) { return option.value === selectedCartero; })) {
                    carteroFilter.value = '';
                }
            }

            function actionButtons(row) {
                const buttons = [];

                if (canChangeAsignados) {
                    buttons.push(
                        '<button type="button" class="btn btn-carteros-primary btn-sm asignados-change-btn mr-1" data-id="' + escapeHtml(row.id) + '" data-tipo="' + escapeHtml(row.tipo_paquete) + '" data-codigo="' + escapeHtml(row.codigo) + '" data-cartero-id="' + escapeHtml(row.user_id || '') + '" data-cartero-name="' + escapeHtml(row.asignado_a || 'Sin cartero') + '">Cambiar cartero</button>'
                    );
                }

                if (canUnassignAsignados) {
                    buttons.push(
                        '<button type="button" class="btn btn-carteros-danger btn-sm asignados-unassign-btn" data-id="' + escapeHtml(row.id) + '" data-tipo="' + escapeHtml(row.tipo_paquete) + '" data-codigo="' + escapeHtml(row.codigo) + '">Quitar cartero</button>'
                    );
                }

                return buttons.length ? buttons.join('') : '-';
            }

            function renderRows(rows) {
                if (!rows.length) {
                    body.innerHTML = '<tr><td colspan="12" class="text-center py-4">No hay paquetes en estado CARTERO.</td></tr>';
                    return;
                }

                body.innerHTML = rows.map(function(row) {
                    return '<tr>' +
                        '<td>' + escapeHtml(packageTypeLabel(row.tipo_paquete)) + '</td>' +
                        '<td>' + escapeHtml(row.codigo) + '</td>' +
                        '<td>' + escapeHtml(row.destinatario) + '</td>' +
                        '<td>' + escapeHtml(row.telefono) + '</td>' +
                        '<td>' + escapeHtml(row.ciudad) + '</td>' +
                        '<td>' + escapeHtml(row.zona) + '</td>' +
                        '<td>' + escapeHtml(row.peso) + '</td>' +
                        '<td>' + escapeHtml(row.estado_id) + '</td>' +
                        '<td>' + escapeHtml(row.asignado_a) + '</td>' +
                        '<td>' + escapeHtml(row.intento) + '</td>' +
                        '<td>' + escapeHtml(row.created_at) + '</td>' +
                        '<td>' + actionButtons(row) + '</td>' +
                        '</tr>';
                }).join('');
            }

            function openChangeModal(button) {
                pendingChangeRow = {
                    id: Number(button.getAttribute('data-id')),
                    tipo_paquete: button.getAttribute('data-tipo') || '',
                    codigo: button.getAttribute('data-codigo') || '',
                    cartero_id: button.getAttribute('data-cartero-id') || '',
                    cartero_name: button.getAttribute('data-cartero-name') || 'Sin cartero'
                };

                if (changeCode) {
                    changeCode.textContent = pendingChangeRow.codigo || '-';
                }

                if (changeCurrent) {
                    changeCurrent.textContent = pendingChangeRow.cartero_name || 'Sin cartero';
                }

                if (changeUserSelect) {
                    changeUserSelect.value = '';
                    if (pendingChangeRow.cartero_id) {
                        Array.from(changeUserSelect.options).forEach(function(option) {
                            option.disabled = option.value !== '' && option.value === String(pendingChangeRow.cartero_id);
                        });
                    } else {
                        Array.from(changeUserSelect.options).forEach(function(option) {
                            option.disabled = false;
                        });
                    }
                }

                if (window.jQuery && changeModal) {
                    window.jQuery(changeModal).modal('show');
                }
            }

            async function submitChangeCartero() {
                if (!pendingChangeRow || !changeUserSelect || !changeUserSelect.value) {
                    window.alert('Seleccione el nuevo cartero.');
                    return;
                }

                if (changeSubmit) {
                    changeSubmit.disabled = true;
                    changeSubmit.textContent = 'Procesando...';
                }

                try {
                    const response = await fetch('{{ route('api.carteros.cambiar-cartero') }}', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            user_id: Number(changeUserSelect.value),
                            items: [
                                {
                                    id: pendingChangeRow.id,
                                    tipo_paquete: pendingChangeRow.tipo_paquete,
                                }
                            ]
                        })
                    });

                    const payload = await response.json().catch(function() {
                        return {};
                    });

                    if (!response.ok) {
                        throw new Error(payload.message || 'No se pudo cambiar el cartero.');
                    }

                    if (window.jQuery && changeModal) {
                        window.jQuery(changeModal).modal('hide');
                    }

                    window.alert(payload.message || ('El paquete ' + pendingChangeRow.codigo + ' cambio de cartero correctamente.'));
                    pendingChangeRow = null;
                    loadPage(currentPage);
                } catch (error) {
                    window.alert(error.message || 'Ocurrio un error al cambiar el cartero.');
                } finally {
                    if (changeSubmit) {
                        changeSubmit.disabled = false;
                        changeSubmit.textContent = 'Cambiar cartero';
                    }
                }
            }

            async function unassignRow(id, tipoPaquete, codigo, button) {
                const confirmed = window.confirm('Se quitara este paquete del cartero y volvera a su estado anterior. Deseas continuar?');
                if (!confirmed) {
                    return;
                }

                if (button) {
                    button.disabled = true;
                    button.textContent = 'Procesando...';
                }

                try {
                    const response = await fetch('{{ route('api.carteros.desasignar') }}', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            items: [
                                {
                                    id: Number(id),
                                    tipo_paquete: tipoPaquete,
                                }
                            ]
                        })
                    });

                    const payload = await response.json().catch(function() {
                        return {};
                    });

                    if (!response.ok) {
                        throw new Error(payload.message || 'No se pudo quitar el cartero del paquete.');
                    }

                    window.alert(payload.message || ('El cartero fue quitado del paquete ' + codigo + ' correctamente.'));
                    loadPage(currentPage);
                } catch (error) {
                    window.alert(error.message || 'Ocurrio un error al quitar el cartero del paquete.');
                    if (button) {
                        button.disabled = false;
                        button.textContent = 'Quitar cartero';
                    }
                }
            }

            function updatePagination(meta) {
                const page = Math.max(1, Number(meta.page) || 1);
                const lastPage = Math.max(1, Number(meta.last_page) || 1);

                pageIndicator.textContent = 'Pagina ' + page + ' de ' + lastPage;
                if (page <= 1) prevItem.classList.add('disabled');
                else prevItem.classList.remove('disabled');
                if (page >= lastPage) nextItem.classList.add('disabled');
                else nextItem.classList.remove('disabled');

                document.querySelectorAll('[data-asignados-pagination-item]').forEach(function(item) {
                    item.remove();
                });

                const firstPages = Array.from(
                    { length: Math.min(10, lastPage) },
                    function(_, index) { return index + 1; }
                );
                const lastPages = lastPage > 10
                    ? Array.from(
                        { length: Math.min(10, lastPage - 10) },
                        function(_, index) { return lastPage - Math.min(10, lastPage - 10) + index + 1; }
                    )
                    : [];
                const pages = firstPages.concat(lastPages);
                const fragment = document.createDocumentFragment();

                pages.forEach(function(pageNumber, index) {
                    if (index > 0 && pageNumber > pages[index - 1] + 1) {
                        const ellipsisItem = document.createElement('li');
                        ellipsisItem.className = 'page-item disabled';
                        ellipsisItem.setAttribute('data-asignados-pagination-item', '');
                        ellipsisItem.innerHTML = '<span class="page-link" aria-hidden="true">&hellip;</span>';
                        fragment.appendChild(ellipsisItem);
                    }

                    const item = document.createElement('li');
                    item.className = 'page-item' + (pageNumber === page ? ' active' : '');
                    item.setAttribute('data-asignados-pagination-item', '');

                    const link = document.createElement('a');
                    link.className = 'page-link';
                    link.href = '#';
                    link.textContent = pageNumber;
                    link.setAttribute('aria-label', 'Ir a la pagina ' + pageNumber);
                    if (pageNumber === page) {
                        link.setAttribute('aria-current', 'page');
                    }
                    link.addEventListener('click', function(event) {
                        event.preventDefault();
                        if (pageNumber !== currentPage) {
                            loadPage(pageNumber);
                        }
                    });

                    item.appendChild(link);
                    fragment.appendChild(item);
                });

                nextItem.parentNode.insertBefore(fragment, nextItem);
            }

            function updateCount(meta, rows) {
                const total = Number(meta.total || 0);
                const shown = Array.isArray(rows) ? rows.length : 0;
                const hasExtraFilter = currentSearch !== '' || cityFilter.value !== '' || carteroFilter.value !== '';
                const suffix = hasExtraFilter ? ' para el filtro actual' : '';
                countText.textContent = 'Mostrando ' + shown + ' de ' + total + ' registros' + suffix;
            }

            async function loadPage(page) {
                setLoading();
                try {
                    const queryParts = [];
                    if (currentSearch !== '') {
                        queryParts.push('search=' + encodeURIComponent(currentSearch));
                    }
                    if (cityFilter.value !== '') {
                        queryParts.push('ciudad=' + encodeURIComponent(cityFilter.value));
                    }
                    if (carteroFilter.value !== '') {
                        queryParts.push('user_id=' + encodeURIComponent(carteroFilter.value));
                    }
                    const query = queryParts.length ? '&' + queryParts.join('&') : '';
                    const url = '{{ route('api.carteros.asignados') }}?page=' + page + '&per_page=' + perPage + query;
                    const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    if (!response.ok) throw new Error('Request failed');
                    const payload = await response.json();
                    const meta = payload.meta || { page: 1, last_page: 1 };
                    const rows = payload.data || [];
                    currentPage = meta.page;
                    renderRows(rows);
                    updatePagination(meta);
                    updateCount(meta, rows);
                } catch (e) {
                    setError();
                }
            }

            prevLink.addEventListener('click', function(e) {
                e.preventDefault();
                if (!prevItem.classList.contains('disabled')) loadPage(currentPage - 1);
            });

            nextLink.addEventListener('click', function(e) {
                e.preventDefault();
                if (!nextItem.classList.contains('disabled')) loadPage(currentPage + 1);
            });

            searchBtn.addEventListener('click', function() {
                currentSearch = (searchInput.value || '').trim();
                loadPage(1);
            });

            cityFilter.addEventListener('change', function() {
                syncCarteroOptions();
                loadPage(1);
            });

            carteroFilter.addEventListener('change', function() {
                loadPage(1);
            });

            clearBtn.addEventListener('click', function() {
                currentSearch = '';
                searchInput.value = '';
                cityFilter.value = '';
                syncCarteroOptions();
                carteroFilter.value = '';
                loadPage(1);
            });

            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    currentSearch = (searchInput.value || '').trim();
                    loadPage(1);
                }
            });

            if (changeForm) {
                changeForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    submitChangeCartero();
                });
            }

            if (window.jQuery && changeModal) {
                window.jQuery(changeModal).on('hidden.bs.modal', function() {
                    pendingChangeRow = null;
                    if (changeUserSelect) {
                        changeUserSelect.value = '';
                        Array.from(changeUserSelect.options).forEach(function(option) {
                            option.disabled = false;
                        });
                    }
                });
            }

            body.addEventListener('click', function(e) {
                const changeButton = e.target.closest('.asignados-change-btn');
                if (changeButton) {
                    openChangeModal(changeButton);
                    return;
                }

                const button = e.target.closest('.asignados-unassign-btn');
                if (!button) {
                    return;
                }

                unassignRow(
                    button.getAttribute('data-id'),
                    button.getAttribute('data-tipo'),
                    button.getAttribute('data-codigo'),
                    button
                );
            });

            syncCarteroOptions();
            loadPage(1);
        })();
    </script>
@endsection
