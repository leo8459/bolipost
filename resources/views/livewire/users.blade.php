<div>
    <style>
        :root {
            --azul: #20539a;
            --dorado: #fecc36;
            --bg: #f5f7fb;
            --line: #e5e7eb;
            --muted: #6b7280;
        }

        .users-wrap {
            background: var(--bg);
            padding: 18px;
            border-radius: 16px;
        }

        .users-card {
            border: 0;
            border-radius: 16px;
            box-shadow: 0 12px 26px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }

        .users-header {
            background: linear-gradient(90deg, var(--azul), #2a66b8);
            color: #fff;
            padding: 18px 20px;
        }

        .users-search {
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, 0.45);
            padding: 10px 12px;
            background: rgba(255, 255, 255, 0.95);
        }

        .btn-dorado {
            background: var(--dorado);
            color: #fff;
            font-weight: 800;
            border: none;
            border-radius: 12px;
            padding: 10px 14px;
        }

        .btn-dorado:hover {
            filter: brightness(0.95);
            color: #fff;
        }

        .btn-outline-light2 {
            border: 1px solid rgba(255, 255, 255, 0.75);
            color: #fff;
            font-weight: 800;
            border-radius: 12px;
            padding: 10px 14px;
            background: transparent;
        }

        .btn-outline-light2:hover {
            background: rgba(255, 255, 255, 0.12);
            color: #fff;
        }

        .users-filter-toolbar {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px;
            border: 1px solid rgba(255, 255, 255, 0.35);
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.12);
        }

        .users-filter-btn {
            border: 0;
            border-radius: 10px;
            background: transparent;
            color: rgba(255, 255, 255, 0.9);
            font-weight: 800;
            padding: 8px 12px;
            transition: background .15s ease, color .15s ease, box-shadow .15s ease;
        }

        .users-filter-btn:hover {
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
        }

        .users-filter-btn.is-active {
            background: #fff;
            color: var(--azul);
            box-shadow: 0 5px 14px rgba(0, 0, 0, 0.14);
        }

        .users-company-select {
            min-width: 280px;
            border: 0;
            border-radius: 12px;
            background: #fff;
            color: #22344d;
            font-weight: 700;
        }

        .table thead th {
            background: rgba(32, 83, 154, 0.08);
            color: var(--azul);
            font-weight: 900;
            border-bottom: 2px solid rgba(32, 83, 154, 0.2);
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }

        .badge-role {
            background: rgba(32, 83, 154, 0.12);
            color: var(--azul);
            font-weight: 700;
            border-radius: 999px;
            padding: 4px 10px;
            display: inline-block;
            margin: 2px;
        }

        .modal-content {
            border: 0;
            border-radius: 16px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.22);
        }

        .modal-header {
            background: linear-gradient(90deg, var(--azul), #2a66b8);
            color: #fff;
            border-bottom: 0;
        }

        .modal-footer {
            border-top: 1px solid var(--line);
            background: #fafafa;
        }

        .users-modal-footer {
            position: sticky;
            bottom: 0;
            z-index: 2;
        }

        .users-status-progress-title,
        .users-status-progress-body,
        #statusModal[data-status-processing] [data-status-progress-available] [data-status-confirmation] {
            display: none;
        }

        #statusModal[data-status-processing] .users-status-progress-title {
            display: inline;
        }

        #statusModal[data-status-processing] .users-status-progress-body {
            display: block;
        }

        .users-consolidator-illustration {
            position: relative;
            display: grid;
            place-items: center;
            width: min(14rem, 56vw, 38vh);
            aspect-ratio: 1;
        }

        .users-consolidator-illustration::before {
            content: '';
            position: absolute;
            inset: 8%;
            border: 1px solid #f1d278;
            border-radius: 50%;
            background: radial-gradient(circle at 42% 38%, #fffaf0, #ffe8a1);
            box-shadow: 0 0 0 .45rem #fff6dc;
        }

        .users-consolidator-illustration img {
            position: relative;
            width: 100%;
            height: auto;
            filter: drop-shadow(0 8px 8px rgb(24 50 84 / 22%));
        }

        .users-consolidator-shield {
            position: absolute;
            top: 5%;
            right: 1%;
            display: grid;
            place-items: center;
            width: 2.75rem;
            height: 2.75rem;
            border: 3px solid #fff;
            border-radius: 50%;
            background: var(--dorado);
            color: #183254;
            box-shadow: 0 3px 10px rgb(24 50 84 / 18%);
        }

        @media (prefers-reduced-motion: no-preference) {
            .users-consolidator-illustration img {
                animation: users-consolidator-float 1.5s ease-in-out infinite alternate;
            }
        }

        @keyframes users-consolidator-float {
            from { transform: translateY(0); }
            to { transform: translateY(-7px); }
        }

        .users-muted {
            color: var(--muted);
        }

        .users-user-modal .modal-dialog {
            max-width: 1140px;
            width: calc(100% - 1rem);
            margin: 1.5rem auto;
        }

        .users-user-modal .modal-body {
            overflow-y: visible;
        }

        .users-import-box {
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 12px;
            background: #fff;
        }

        .users-group-card {
            border: 1px solid #dbe4f1;
            border-radius: 14px;
            overflow: hidden;
            background: #fff;
            box-shadow: 0 8px 20px rgba(32, 83, 154, 0.06);
        }

        .users-group-card + .users-group-card {
            margin-top: 14px;
        }

        .users-group-card__head {
            padding: 14px 16px;
            background: linear-gradient(90deg, rgba(32, 83, 154, 0.08), rgba(42, 102, 184, 0.04));
            border-bottom: 1px solid #e3ebf5;
        }

        .users-group-card__title {
            color: var(--azul);
            font-size: 1rem;
            font-weight: 900;
            margin: 0;
        }

        .users-group-card__meta {
            color: var(--muted);
            font-size: 0.82rem;
            margin-top: 4px;
        }

        .users-group-list {
            padding: 0;
            margin: 0;
            list-style: none;
        }

        .users-group-list__item {
            display: grid;
            grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) minmax(0, 0.8fr) minmax(0, 1.2fr);
            gap: 14px;
            padding: 14px 16px;
            border-top: 1px solid #eef2f7;
            align-items: center;
        }

        .users-group-list__item:first-child {
            border-top: 0;
        }

        .users-group-user strong {
            display: block;
            color: #22344d;
            font-size: 0.95rem;
        }

        .users-group-user span,
        .users-group-user small,
        .users-group-roles small {
            color: var(--muted);
        }

        .users-group-roles {
            text-align: right;
        }

        .users-group-kpi {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            min-height: 34px;
            border-radius: 999px;
            background: rgba(32, 83, 154, 0.12);
            color: var(--azul);
            font-weight: 900;
            padding: 0 10px;
        }

        .users-wrap--empresas {
            background: #eef3f9;
            padding: 22px;
        }

        .users-wrap--empresas .users-card {
            border: 1px solid #e1e8f1;
            box-shadow: 0 14px 34px rgba(27, 55, 90, 0.1);
        }

        .users-header--empresas {
            flex-direction: column;
            align-items: stretch;
            gap: 18px;
            padding: 22px 24px;
        }

        .users-heading--empresas {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .users-heading-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            flex: 0 0 48px;
            border-radius: 15px;
            background: rgba(255, 255, 255, 0.16);
            color: #fff;
            font-size: 1.2rem;
        }

        .users-heading--empresas h4 {
            font-size: 1.35rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .users-heading--empresas small {
            color: rgba(255, 255, 255, 0.82);
            font-size: 0.9rem;
        }

        .users-toolbar--empresas {
            display: flex;
            align-items: center;
            gap: 9px;
            width: 100%;
            margin: 0 !important;
        }

        .users-toolbar--empresas .users-search {
            flex: 1 1 290px;
            min-width: 240px !important;
            min-height: 42px;
        }

        .users-toolbar--empresas .btn,
        .users-toolbar--empresas .users-company-select {
            min-height: 42px;
        }

        .users-toolbar--empresas .users-company-select {
            min-width: 220px;
            max-width: 330px;
        }

        .users-toolbar--empresas .btn-dorado {
            background: #ffd84d;
            color: #26364a;
        }

        .users-list-summary--empresas {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin: 0 0 16px;
            padding: 13px 16px;
            border: 1px solid #e4eaf2;
            border-radius: 12px;
            background: #f8fafc;
        }

        .users-list-summary--empresas .users-summary-copy {
            color: #506176;
        }

        .users-list-summary--empresas .users-summary-copy strong {
            color: #233c5e;
        }

        .users-total--empresas {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            flex: 0 0 auto;
            padding: 7px 12px;
            border-radius: 999px;
            background: #e6eef9;
            color: #20539a;
            font-size: 0.88rem;
            font-weight: 800;
        }

        .users-table-wrap--empresas {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 14px rgba(27, 55, 90, 0.04);
        }

        .users-table--empresas {
            min-width: 1180px;
            margin-bottom: 0;
        }

        .users-table--empresas thead th {
            padding: 13px 12px;
            background: #f1f5fa;
            border-top: 0;
            color: #3b5271;
            font-size: 0.77rem;
            letter-spacing: 0.035em;
            text-transform: uppercase;
        }

        .users-table--empresas tbody td {
            padding: 13px 12px;
            border-color: #edf1f6;
            color: #35465c;
            font-size: 0.9rem;
        }

        .users-table--empresas tbody tr {
            transition: background-color .15s ease;
        }

        .users-table--empresas tbody tr:hover {
            background: #f7faff;
        }

        .users-table--empresas .users-created-at {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: #52657d;
        }

        .users-created-at__icon {
            color: #6483aa;
            font-size: 1rem;
        }

        .users-created-at__value strong,
        .users-created-at__value small {
            display: block;
        }

        .users-created-at__value strong {
            color: #354b67;
            font-size: 0.86rem;
        }

        .users-created-at__value small {
            margin-top: 2px;
            color: #78879a;
        }

        .users-company-info {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 180px;
        }

        .users-company-code {
            flex: 0 0 auto;
            padding: 4px 7px;
            border-radius: 6px;
            background: #edf3fb;
            color: #315b91;
            font-size: 0.76rem;
            font-weight: 800;
        }

        .users-company-info__name strong,
        .users-company-info__name small {
            display: block;
        }

        .users-company-info__name strong {
            color: #35465c;
            font-weight: 700;
        }

        .users-company-info__name small {
            margin-top: 2px;
            color: #78879a;
        }

        .users-status--empresas {
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 800;
        }

        .users-actions--empresas {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
        }

        .users-actions--empresas .btn {
            border-radius: 7px !important;
        }

        .users-table-hint {
            display: none;
        }

        .users-empty--empresas {
            padding: 38px 16px !important;
            color: #6b7b90 !important;
        }

        .users-empty--empresas i {
            display: block;
            margin-bottom: 10px;
            color: #9aacc2;
            font-size: 1.7rem;
        }

        .users-import-progress {
            display: none;
            margin-top: 10px;
        }

        .users-import-progress .progress {
            height: 18px;
            border-radius: 999px;
            overflow: hidden;
            background: #e5e7eb;
        }

        .users-import-progress .progress-bar {
            font-size: 0.75rem;
            font-weight: 800;
            transition: width 0.35s ease;
        }

        .bulk-company-list {
            border: 1px solid #dbe4f1;
            border-radius: 12px;
            margin: 0;
            padding: 0;
            list-style: none;
            overflow: hidden;
        }

        .bulk-company-list li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 11px 13px;
            border-top: 1px solid #e9eef5;
        }

        .bulk-company-list li:first-child {
            border-top: 0;
        }

        .bulk-company-name {
            min-width: 0;
        }

        .bulk-company-name strong,
        .bulk-company-name small {
            display: block;
        }

        .bulk-company-count {
            flex: 0 0 auto;
            text-align: right;
        }

        .regional-picker {
            border: 1px solid #d9e2ef;
            border-radius: 8px;
            background: #f8fafc;
            padding: 10px;
        }

        .regional-picker-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 8px;
        }

        .regional-option {
            margin: 0;
        }

        .regional-option input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .regional-option-label {
            display: flex;
            align-items: center;
            min-height: 38px;
            border: 1px solid #d8dee9;
            border-radius: 8px;
            background: #fff;
            color: #263238;
            cursor: pointer;
            font-weight: 800;
            line-height: 1.1;
            padding: 8px 10px;
            transition: border-color .15s ease, background .15s ease, color .15s ease, box-shadow .15s ease;
            user-select: none;
        }

        .regional-option-label::before {
            content: "\f00c";
            font-family: "Font Awesome 5 Free";
            font-weight: 900;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            border: 1px solid #bac6d8;
            border-radius: 4px;
            color: transparent;
            margin-right: 8px;
            font-size: 11px;
            flex: 0 0 auto;
        }

        .regional-option input:checked + .regional-option-label {
            border-color: var(--azul);
            background: rgba(32, 83, 154, 0.08);
            color: var(--azul);
            box-shadow: 0 0 0 2px rgba(32, 83, 154, 0.08);
        }

        .regional-option input:checked + .regional-option-label::before {
            background: var(--azul);
            border-color: var(--azul);
            color: #fff;
        }

        .regional-option input:focus + .regional-option-label {
            box-shadow: 0 0 0 3px rgba(254, 204, 54, 0.35);
        }

        @media (max-width: 767.98px) {
            .users-wrap--empresas {
                padding: 12px;
            }

            .users-header--empresas {
                padding: 18px 16px;
            }

            .users-toolbar--empresas {
                align-items: stretch;
            }

            .users-toolbar--empresas .users-search {
                flex: 1 1 100%;
                width: 100%;
                min-width: 100% !important;
            }

            .users-toolbar--empresas .users-company-select {
                flex: 1 1 100%;
                width: 100%;
                min-width: 100%;
                max-width: none;
            }

            .users-toolbar--empresas > .btn,
            .users-toolbar--empresas > a {
                flex: 1 1 auto;
                justify-content: center;
            }

            .users-list-summary--empresas {
                align-items: flex-start;
                padding: 12px;
            }

            .users-table-hint {
                display: block;
                padding: 9px 12px;
                border: 1px solid #e2e8f0;
                border-bottom: 0;
                border-radius: 12px 12px 0 0;
                background: #f8fafc;
                color: #66788e;
                font-size: 0.8rem;
            }

            .users-table-wrap--empresas {
                border-radius: 0 0 12px 12px;
            }

            .regional-picker-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .users-group-list__item {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .users-group-roles {
                text-align: left;
            }
        }

        @media (max-width: 420px) {
            .users-heading--empresas {
                align-items: flex-start;
            }

            .users-heading-icon {
                width: 42px;
                height: 42px;
                flex-basis: 42px;
                border-radius: 12px;
            }

            .users-list-summary--empresas {
                flex-direction: column;
            }

            .regional-picker-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="users-wrap {{ $empresaMode ? 'users-wrap--empresas' : '' }}">
        <div class="card users-card">
            <div class="users-header {{ $empresaMode ? 'users-header--empresas' : '' }} d-flex flex-column flex-md-row justify-content-between align-items-md-center">
                <div class="{{ $empresaMode ? 'users-heading--empresas' : '' }}">
                    @if($empresaMode)
                        <span class="users-heading-icon" aria-hidden="true"><i class="fas fa-building"></i></span>
                    @endif
                    <div>
                    <h4 class="mb-0">{{ $empresaMode ? 'Usuarios empresas' : 'Gestion de Usuarios' }}</h4>
                    @if($empresaMode)
                        <small class="d-block mt-1">Administra los usuarios asociados a tus empresas.</small>
                    @endif
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center mt-3 mt-md-0 {{ $empresaMode ? 'users-toolbar--empresas' : '' }}" style="gap: 8px;">
                    <input
                        type="text"
                        wire:model="search"
                        wire:keydown.enter="searchUsers"
                        class="form-control users-search"
                        placeholder="Buscar por nombre, alias, email, CI, empresa o sucursal"
                        aria-label="Buscar usuarios por nombre, alias, correo, CI o empresa"
                        style="min-width: 260px;"
                    >
                    <button wire:click="searchUsers" class="btn btn-outline-light2" type="button"><i class="fas fa-search mr-1" aria-hidden="true"></i>Buscar</button>
                    @unless($empresaMode)
                        <button wire:click="toggleGroupByBillingSucursal" class="btn btn-outline-light2" type="button">
                            {{ $groupByBillingSucursal ? 'Ver lista normal' : 'Agrupar por sucursal facturacion' }}
                        </button>
                        <div class="users-filter-toolbar">
                            <button
                                wire:click="showAllUsers"
                                class="users-filter-btn {{ ! $showOnlyWithEmpresa ? 'is-active' : '' }}"
                                type="button"
                            >
                                <i class="fas fa-users mr-1"></i> Mostrar usuarios
                            </button>
                            <button
                                wire:click="showEmpresaUsers"
                                class="users-filter-btn {{ $showOnlyWithEmpresa ? 'is-active' : '' }}"
                                type="button"
                            >
                                <i class="fas fa-building mr-1"></i> Mostrar empresas
                            </button>
                        </div>
                    @endunless
                    @if($showOnlyWithEmpresa || $empresaMode)
                        <select wire:model.live="filterCodigoCliente" class="form-control users-company-select" aria-label="Filtrar por código de cliente">
                            <option value="">Todos los codigos de cliente</option>
                            @foreach($codigoClienteOptions as $codigoOption)
                                <option value="{{ $codigoOption['codigo'] }}">
                                    {{ $codigoOption['codigo'] }} - {{ $codigoOption['empresas_nombres'] ?: 'Sin nombre' }}
                                    ({{ $codigoOption['empresas_count'] }} empresa(s))
                                </option>
                            @endforeach
                        </select>
                        @if($filterCodigoCliente !== '')
                            <select wire:model.live="filterEmpresaId" class="form-control users-company-select" aria-label="Filtrar por empresa">
                                <option value="">Todas las empresas del codigo {{ $filterCodigoCliente }}</option>
                                @foreach($filterEmpresas as $empresa)
                                    <option value="{{ $empresa->id }}">{{ $empresa->nombre }} ({{ $empresa->sigla }})</option>
                                @endforeach
                            </select>
                        @endif
                        <button type="button" class="btn btn-outline-light2" wire:click="applyFilters">
                            <i class="fas fa-filter mr-1"></i> Aplicar filtrado
                        </button>
                        @error('filterEmpresaId') <small class="text-warning d-block">{{ $message }}</small> @enderror
                        @if(! $empresaMode && (auth()->user()?->can('feature.empresas.create') || auth()->user()?->can('empresas.index')))
                            <a href="{{ route('empresas.index', ['create' => 1]) }}" class="btn btn-dorado">
                                <i class="fas fa-building mr-1"></i> Crear empresa
                            </a>
                        @endif
                    @endif
                    @if($empresaMode)
                        @canany(['users.empresas.excel', 'users.excel', 'feature.users.empresas.export', 'feature.users.empresas.manage'])
                            <a href="{{ route('users.empresas.excel', ['codigo_cliente' => $appliedFilterCodigoCliente ?: null, 'empresa_id' => $appliedFilterEmpresaId ?: null]) }}" class="btn btn-success"><i class="fas fa-file-excel mr-1" aria-hidden="true"></i>Excel</a>
                        @endcanany
                        @canany(['users.empresas.pdf', 'users.pdf', 'feature.users.empresas.export', 'feature.users.empresas.manage'])
                            <a href="{{ route('users.empresas.pdf', ['codigo_cliente' => $appliedFilterCodigoCliente ?: null, 'empresa_id' => $appliedFilterEmpresaId ?: null]) }}" class="btn btn-danger"><i class="fas fa-file-pdf mr-1" aria-hidden="true"></i>PDF</a>
                        @endcanany
                    @else
                        <a href="{{ route('users.excel') }}" class="btn btn-success">Excel</a>
                        <a href="{{ route('users.pdf') }}" class="btn btn-danger">PDF</a>
                    @endif
                    @if($empresaMode && (auth()->user()?->can('feature.users.empresas.delete') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.destroy')))
                        <button type="button" class="btn btn-warning" wire:click="openBulkStatusModal('delete')">
                            <i class="fas fa-user-slash mr-1"></i> Dar de baja por codigo
                        </button>
                    @endif
                    @if($empresaMode && (auth()->user()?->can('feature.users.empresas.restore') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.restore')))
                        <button type="button" class="btn btn-success" wire:click="openBulkStatusModal('restore')">
                            <i class="fas fa-user-check mr-1"></i> Dar de alta por codigo
                        </button>
                    @endif
                    @unless($empresaMode)
                        <a href="{{ route('users.template-excel') }}" class="btn btn-info">Plantilla</a>
                    @endunless
                    @if($empresaMode ? auth()->user()?->can('feature.users.empresas.create') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.create') : auth()->user()?->can('users.create'))
                        <button type="button" class="btn btn-dorado" wire:click="openCreateModal">
                            @if($empresaMode)
                                <i class="fas fa-user-plus mr-1"></i> Nuevo usuario empresa
                            @else
                                Nuevo Usuario
                            @endif
                        </button>
                    @endif
                </div>
            </div>

            @if (session()->has('success'))
                <div class="alert alert-success m-3 mb-0">{{ session('success') }}</div>
            @endif
            @if (session()->has('warning'))
                <div class="alert alert-warning m-3 mb-0">{{ session('warning') }}</div>
            @endif
            @if (session()->has('import_errors'))
                <div class="alert alert-warning m-3 mb-0">
                    <strong>Errores de importacion:</strong>
                    <ul class="mb-0 mt-2">
                        @foreach(session('import_errors', []) as $importError)
                            <li>{{ $importError }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card-body">
                @unless($empresaMode)
                <div class="users-import-box mb-3">
                    <form method="POST" action="{{ route('users.import') }}" enctype="multipart/form-data" id="users-import-form" class="d-flex flex-column flex-md-row align-items-md-center" style="gap: 10px;">
                        @csrf
                        <div class="flex-grow-1">
                            <label class="mb-1 font-weight-bold">Importar usuarios masivamente</label>
                            <input type="file" name="archivo" class="form-control" accept=".xlsx,.xls,.csv" required>
                            <small class="text-muted">Usa la plantilla para crear usuarios nuevos. Puedes dejar empresa_sucursal_id en blanco. Si el alias o email ya existen, esa fila no se importa.</small>
                            <div class="users-import-progress" id="users-import-progress">
                                <div class="d-flex justify-content-between small text-muted mb-1">
                                    <span id="users-import-progress-text">Preparando importacion...</span>
                                    <span id="users-import-progress-time">0s</span>
                                </div>
                                <div class="progress">
                                    <div
                                        class="progress-bar bg-success"
                                        id="users-import-progress-bar"
                                        role="progressbar"
                                        style="width: 0%;"
                                        aria-valuenow="0"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                    >0%</div>
                                </div>
                                <small class="text-muted d-block mt-1">No cierres esta ventana hasta que termine la importacion.</small>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-2 mt-md-4" id="users-import-submit">
                            Importar Excel
                        </button>
                    </form>
                </div>
                @endunless

                <div class="d-flex justify-content-between align-items-center mb-3 {{ $empresaMode ? 'users-list-summary--empresas' : '' }}">
                    <div class="users-muted {{ $empresaMode ? 'users-summary-copy' : '' }}">
                        @if($searchQuery !== '')
                            Resultado para: <strong>{{ $searchQuery }}</strong>
                            @if($groupByBillingSucursal)
                                <span class="ml-2">| Vista agrupada por sucursal de facturacion</span>
                            @endif
                        @else
                            @if($showOnlyWithEmpresa)
                                Mostrando usuarios con empresa
                                @if($appliedFilterCodigoCliente !== '')
                                    del codigo <strong>{{ $appliedFilterCodigoCliente }}</strong>
                                @endif
                                @if($appliedFilterEmpresaId !== '')
                                    @php
                                        $empresaFiltro = $empresas->firstWhere('id', (int) $appliedFilterEmpresaId);
                                    @endphp
                                    @if($empresaFiltro)
                                        : <strong>{{ $empresaFiltro->nombre }}</strong>
                                    @endif
                                @endif
                                @if($groupByBillingSucursal)
                                    <span class="ml-2">| Vista agrupada por sucursal de facturacion</span>
                                @endif
                            @else
                                {{ $groupByBillingSucursal ? 'Mostrando usuarios agrupados por sucursal de facturacion' : 'Mostrando todos los usuarios' }}
                            @endif
                        @endif
                    </div>
                    <div class="users-muted small {{ $empresaMode ? 'users-total--empresas' : '' }}">
                        @if($empresaMode)<i class="fas fa-users" aria-hidden="true"></i>@endif
                        {{ $empresaMode ? '' : 'Total: ' }}<strong>{{ $groupByBillingSucursal ? $groupedUsers->sum(fn ($group) => $group['users']->count()) : $users->total() }}</strong>
                        @if($empresaMode)<span>usuarios</span>@endif
                    </div>
                </div>

                @if($groupByBillingSucursal)
                    <div class="mb-3 users-muted small">
                        Sucursales encontradas: <strong>{{ $groupedUsers->count() }}</strong>
                    </div>

                    @forelse ($groupedUsers as $group)
                        <section class="users-group-card">
                            <div class="users-group-card__head d-flex justify-content-between align-items-start" style="gap: 12px;">
                                <div>
                                    <h5 class="users-group-card__title">{{ $group['label'] }}</h5>
                                    <div class="users-group-card__meta">{{ $group['meta'] !== '' ? $group['meta'] : 'Sin detalle adicional.' }}</div>
                                </div>
                                <span class="users-group-kpi">{{ $group['users']->count() }}</span>
                            </div>
                            <ul class="users-group-list">
                                @foreach ($group['users'] as $user)
                                    <li class="users-group-list__item">
                                        <div class="users-group-user">
                                            <strong>{{ $user->name }}</strong>
                                            <span>{{ $user->email }}</span><br>
                                            <small>Alias: {{ $user->alias ?: '-' }}</small>
                                        </div>
                                        <div class="users-group-user">
                                            <small>Regional</small>
                                            <strong>{{ $user->regionalesTexto() ?: '-' }}</strong>
                                        </div>
                                        <div class="users-group-user">
                                            <small>Estado</small><br>
                                            <span class="badge {{ $user->trashed() ? 'badge-danger' : 'badge-success' }}">
                                                {{ $user->trashed() ? 'Inactivo' : 'Activo' }}
                                            </span>
                                        </div>
                                        <div class="users-group-roles">
                                            @forelse ($user->roles as $role)
                                                <span class="badge-role">{{ $role->name }}</span>
                                            @empty
                                                <small>Sin rol</small>
                                            @endforelse
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @empty
                        <div class="text-center py-4 users-muted">No se encontraron usuarios para agrupar.</div>
                    @endforelse
                @else
                @if($empresaMode)
                    <div class="users-table-hint"><i class="fas fa-arrows-alt-h mr-1" aria-hidden="true"></i> Desliza la tabla para ver todas las columnas.</div>
                @endif
                <div class="table-responsive users-table-wrap {{ $empresaMode ? 'users-table-wrap--empresas' : '' }}">
                    <table class="table table-hover {{ $empresaMode ? 'users-table--empresas' : '' }}">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Nombre</th>
                                <th>Alias</th>
                                <th>Email</th>
                                @if($empresaMode)
                                    <th>Fecha de creación</th>
                                @endif
                                <th>Regional</th>
                                <th>Provincia origen</th>
                                @unless($empresaMode)
                                    <th>Sucursal de Facturación</th>
                                @endunless
                                <th>Empresa</th>
                                <th>Sucursal de empresa</th>
                                <th>CI</th>
                                <th>Estado</th>
                                <th>Roles</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($users as $user)
                                <tr wire:key="user-row-{{ $user->id }}">
                                    <td>{{ ($users->currentPage() - 1) * $users->perPage() + $loop->iteration }}</td>
                                    <td>{{ $user->name }}</td>
                                    <td><span class="badge badge-primary">{{ $user->alias ?? '-' }}</span></td>
                                    <td>{{ $user->email }}</td>
                                    @if($empresaMode)
                                        <td class="text-nowrap">
                                            @if($user->created_at)
                                                <span class="users-created-at">
                                                    <i class="far fa-calendar-alt users-created-at__icon" aria-hidden="true"></i>
                                                    <span class="users-created-at__value">
                                                        <strong>{{ $user->created_at->format('d/m/Y') }}</strong>
                                                        <small>{{ $user->created_at->format('H:i') }}</small>
                                                    </span>
                                                </span>
                                            @else
                                                <span class="users-muted">-</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td>{{ $user->regionalesTexto() ?: '-' }}</td>
                                    <td>
                                        @if($empresaMode && (int) $provinciaEditingId === (int) $user->id)
                                            <form wire:submit.prevent="saveProvincia" style="min-width: 200px;">
                                                <input type="text" wire:model="provinciaInline" maxlength="255"
                                                    class="form-control form-control-sm text-uppercase @error('provinciaInline') is-invalid @enderror"
                                                    aria-label="Provincia origen de {{ $user->name }}"
                                                    wire:keydown.escape="cancelProvincia">
                                                @error('provinciaInline') <small class="text-danger d-block">{{ $message }}</small> @enderror
                                                <div class="d-flex mt-1" style="gap: 4px;">
                                                    <button type="submit" class="btn btn-sm btn-primary" wire:loading.attr="disabled" wire:target="saveProvincia">Guardar</button>
                                                    <button type="button" class="btn btn-sm btn-secondary" wire:click="cancelProvincia" wire:loading.attr="disabled" wire:target="saveProvincia">Cancelar</button>
                                                </div>
                                            </form>
                                        @else
                                            {{ $user->provincia_origen ?: '-' }}
                                            @if($empresaMode && !$user->trashed() && (auth()->user()?->can('feature.users.empresas.edit') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.edit') || auth()->user()?->can('users.update')))
                                                <button type="button" class="btn btn-sm btn-outline-primary ml-1"
                                                    wire:click="editProvincia({{ $user->id }})" title="Editar provincia"
                                                    aria-label="Editar provincia de {{ $user->name }}">
                                                    <i class="fa fa-edit" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                        @endif
                                    </td>
                                    @unless($empresaMode)
                                        <td>
                                            @if ($user->sucursal)
                                                Suc. {{ $user->sucursal->codigoSucursal }} / PV {{ $user->sucursal->puntoVenta }} - {{ $user->sucursal->municipio }}
                                            @else
                                                <span class="users-muted">Sin sucursal</span>
                                            @endif
                                        </td>
                                    @endunless
                                    <td>
                                        @if ($user->empresa)
                                            @if($empresaMode)
                                                <span class="users-company-info">
                                                    @if(filled($user->empresa->codigo_cliente))
                                                        <span class="users-company-code">{{ $user->empresa->codigo_cliente }}</span>
                                                    @endif
                                                    <span class="users-company-info__name">
                                                        <strong>{{ $user->empresa->nombre }}</strong>
                                                        @if(filled($user->empresa->sigla))<small>{{ $user->empresa->sigla }}</small>@endif
                                                    </span>
                                                </span>
                                            @else
                                                {{ $user->empresa->codigo_cliente }} - {{ $user->empresa->nombre }} ({{ $user->empresa->sigla }})
                                            @endif
                                        @else
                                            <span class="users-muted">Sin empresa</span>
                                        @endif
                                    </td>
                                    <td>{{ $user->empresaSucursal?->etiqueta ?? 'Sin asignar' }}</td>
                                    <td>{{ $user->ci }}</td>
                                    <td>
                                        <span class="badge {{ $user->trashed() ? 'badge-danger' : 'badge-success' }} {{ $empresaMode ? 'users-status--empresas' : '' }}">
                                            {{ $user->trashed() ? 'Inactivo' : 'Activo' }}
                                        </span>
                                    </td>
                                    <td>
                                        @forelse ($user->roles as $role)
                                            <span class="badge-role">{{ $role->name }}</span>
                                        @empty
                                            <span class="users-muted">Sin rol</span>
                                        @endforelse
                                    </td>
                                    <td>
                                        <div class="btn-group {{ $empresaMode ? 'users-actions--empresas' : '' }}" role="group">
                                            @if ($user->trashed())
                                                @if($empresaMode ? auth()->user()?->can('feature.users.empresas.restore') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.restore') : auth()->user()?->can('users.restore'))
                                                    <button
                                                        wire:click="confirmStatusAction({{ $user->id }}, 'restore')"
                                                        class="btn btn-sm btn-success"
                                                        type="button"
                                                        title="Reactivar"
                                                    >
                                                        <i class="fa fa-undo"></i>
                                                    </button>
                                                <button
                                                    wire:click="confirmStatusAction({{ $user->id }}, 'enable_consolidator')"
                                                    class="btn btn-sm btn-info"
                                                    type="button"
                                                    title="Habilitar consolidador"
                                                >
                                                    <i class="fa fa-user-shield mr-1"></i>Habilitar consolidador
                                                </button>
                                                @endif
                                            @else
                                                @if(auth()->user()?->isSuperAdmin() && !session()->has('impersonator_id') && (int) auth()->id() !== (int) $user->id)
                                                    <form method="POST" action="{{ route('users.impersonate', $user) }}" class="d-inline">
                                                        @csrf
                                                        <button
                                                            class="btn btn-sm btn-success"
                                                            type="submit"
                                                            title="Ingresar con este usuario"
                                                        >
                                                            <i class="fa fa-sign-in-alt mr-1"></i> Ingresar
                                                        </button>
                                                    </form>
                                                @endif
                                                @if($empresaMode ? auth()->user()?->can('feature.users.empresas.edit') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.edit') : auth()->user()?->can('users.edit'))
                                                    <button
                                                        wire:click="openEditModal({{ $user->id }})"
                                                        class="btn btn-sm btn-primary"
                                                        type="button"
                                                        title="Editar"
                                                    >
                                                        <i class="fa fa-edit"></i>
                                                    </button>
                                                @endif
                                                @if($empresaMode ? auth()->user()?->can('feature.users.empresas.edit') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.update') : auth()->user()?->can('users.update'))
                                                    <button
                                                        wire:click="openPasswordModal({{ $user->id }})"
                                                        class="btn btn-sm btn-info"
                                                        type="button"
                                                        title="Cambiar contraseña"
                                                    >
                                                        <i class="fa fa-key"></i>
                                                    </button>
                                                @endif
                                                @if($empresaMode ? auth()->user()?->can('feature.users.empresas.delete') || auth()->user()?->can('feature.users.empresas.manage') || auth()->user()?->can('users.destroy') : auth()->user()?->can('users.destroy'))
                                                    <button
                                                        wire:click="confirmStatusAction({{ $user->id }}, 'delete')"
                                                        class="btn btn-sm btn-warning"
                                                        type="button"
                                                        title="Dar de baja"
                                                    >
                                                        <i class="fa fa-arrow-down"></i>
                                                    </button>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="13" class="text-center py-4 users-muted {{ $empresaMode ? 'users-empty--empresas' : '' }}">
                                        @if($empresaMode)<i class="fas fa-user-friends" aria-hidden="true"></i>@endif
                                        No se encontraron usuarios.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-end mt-3">
                    {{ $users->links() }}
                </div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal fade users-user-modal" id="userModal" tabindex="-1" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form wire:submit.prevent="saveUser">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            @if($empresaMode)
                                {{ $editingId ? 'Editar usuario empresa' : 'Nuevo usuario empresa' }}
                            @else
                                {{ $editingId ? 'Editar usuario' : 'Nuevo usuario' }}
                            @endif
                        </h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Nombre completo<span class="required-star">*</span></label>
                                    <input type="text" wire:model.defer="name" class="form-control" placeholder="Nombre completo" required>
                                    @error('name') <small class="text-danger">{{ $message }}</small> @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Email<span class="required-star">*</span></label>
                                    <input type="email" wire:model.defer="email" class="form-control" placeholder="Correo electronico" required>
                                    @error('email') <small class="text-danger">{{ $message }}</small> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Alias de acceso *</label>
                                    <input type="text" wire:model.defer="alias" class="form-control" placeholder="Ej: juan.perez+lp" required>
                                    <small class="text-muted">Se permiten caracteres especiales. Evita solo duplicados.</small>
                                    @error('alias') <small class="text-danger d-block">{{ $message }}</small> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    @if ($empresaMode && ! $editingId)
                                        @if ($companyInitialPassword !== null)
                                            <label for="company-initial-password">Contraseña temporal</label>
                                            <input id="company-initial-password" type="text" class="form-control" value="{{ $companyInitialPassword }}" readonly>
                                            <small class="text-muted d-block mt-1">El usuario deberá cambiarla al iniciar sesión.</small>
                                        @elseif ($creatingCompanyUser)
                                            <p class="text-muted mb-0">Para mostrar la contraseña temporal, configura una clave específica para usuarios de empresa.</p>
                                        @endif
                                        @error('initialPassword') <small class="text-danger">{{ $message }}</small> @enderror
                                    @else
                                        <label>{{ $editingId ? 'Nueva contraseña (opcional)' : 'Contraseña' }}</label>
                                        <input type="password" wire:model.defer="password" class="form-control" placeholder="Contraseña">
                                        @error('password') <small class="text-danger">{{ $message }}</small> @enderror
                                    @endif
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Regional<span class="required-star">*</span></label>
                                    <div class="regional-picker">
                                        <div class="regional-picker-grid">
                                        @foreach($regionales as $regional)
                                            <div class="regional-option">
                                                <input
                                                    type="checkbox"
                                                    wire:model.defer="regionalesSeleccionadas"
                                                    id="regional_{{ \Illuminate\Support\Str::slug($regional) }}"
                                                    value="{{ $regional }}"
                                                >
                                                <label class="regional-option-label" for="regional_{{ \Illuminate\Support\Str::slug($regional) }}">
                                                    {{ $regional }}
                                                </label>
                                            </div>
                                        @endforeach
                                        </div>
                                    </div>
                                    <small class="text-muted">Puedes seleccionar varias regionales. La primera seleccionada sera la regional principal.</small>
                                    @error('regionalesSeleccionadas') <small class="text-danger d-block">{{ $message }}</small> @enderror
                                    @error('regionalesSeleccionadas.*') <small class="text-danger d-block">{{ $message }}</small> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Provincia origen (opcional)</label>
                                    <input type="text" wire:model.defer="provincia_origen" class="form-control text-uppercase" placeholder="Provincia origen">
                                    <small class="text-muted">Se guardara siempre en mayuscula.</small>
                                    @error('provincia_origen') <small class="text-danger d-block">{{ $message }}</small> @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Carnet de identidad (opcional)</label>
                                    <input type="text" wire:model.defer="ci" class="form-control" placeholder="CI (opcional)">
                                    @error('ci') <small class="text-danger">{{ $message }}</small> @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="userEmpresaId">
                                        Empresa
                                        @if($empresaMode)
                                            <span class="required-star">*</span>
                                        @else
                                            (opcional)
                                        @endif
                                    </label>
                                    <select id="userEmpresaId" wire:model.change="empresa_id" class="form-control" @required($empresaMode)>
                                        <option value="">{{ $empresaMode ? 'Selecciona una empresa' : 'Sin empresa asignada' }}</option>
                                        @foreach($empresas as $empresa)
                                            <option value="{{ $empresa->id }}">
                                                {{ $empresa->codigo_cliente }} - {{ $empresa->nombre }} ({{ $empresa->sigla }})
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('empresa_id') <small class="text-danger">{{ $message }}</small> @enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="userEmpresaSucursalId">Sucursal de empresa (opcional)</label>
                                    <select id="userEmpresaSucursalId" wire:key="user-empresa-sucursal-{{ $selectedEmpresaId }}"
                                        wire:model="empresa_sucursal_id" class="form-control"
                                        @disabled(! $selectedEmpresaId) wire:loading.attr="disabled" wire:target="empresa_id">
                                        <option value="">{{ $selectedEmpresaId ? 'Sin sucursal' : 'Selecciona una empresa primero' }}</option>
                                        @foreach($sucursalesEmpresa as $sucursalEmpresa)
                                            <option value="{{ $sucursalEmpresa->id }}">{{ $sucursalEmpresa->etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    @if($selectedEmpresaId && $sucursalesEmpresa->isEmpty())
                                        <small class="text-muted">Esta empresa aún no tiene sucursales registradas.</small>
                                    @endif
                                    @error('empresa_sucursal_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                                </div>
                            </div>
                            @unless($empresaMode)
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Sucursal de Facturación (opcional)</label>
                                    <select wire:model.defer="sucursal_id" class="form-control">
                                        <option value="">Sin sucursal</option>
                                        @foreach($sucursales as $sucursal)
                                            <option value="{{ $sucursal->id }}">
                                                Sucursal {{ $sucursal->codigoSucursal }} - Punto {{ $sucursal->puntoVenta }} - {{ $sucursal->municipio }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted d-block">La sucursal de facturacion no cambia las regionales seleccionadas.</small>
                                    @error('sucursal_id') <small class="text-danger">{{ $message }}</small> @enderror
                                </div>
                            </div>
                            @endunless
                        </div>

                        <div class="form-group mb-0">
                            <label>Roles</label>
                            @if($empresaMode)
                                <div>
                                    <span class="badge-role">empresa</span>
                                    <small class="text-muted d-block mt-1">Los usuarios creados desde esta vista se registran solo con el rol empresa.</small>
                                </div>
                            @else
                                <div class="row">
                                    @foreach($roles as $role)
                                        <div class="col-md-4 col-sm-6">
                                            <div class="form-check">
                                                <input
                                                    class="form-check-input"
                                                    type="checkbox"
                                                    wire:model.defer="roleIds"
                                                    id="role_{{ $role->id }}"
                                                    value="{{ $role->id }}"
                                                >
                                                <label class="form-check-label" for="role_{{ $role->id }}">{{ $role->name }}</label>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            @error('roleIds') <small class="text-danger">{{ $message }}</small> @enderror
                            @error('roleIds.*') <small class="text-danger d-block">{{ $message }}</small> @enderror
                        </div>

                        @if($editingId && !$empresaMode && auth()->user()?->can('admin-only-menu') && !session()->has('impersonator_id') && !session()->has('impersonator_cliente_admin_id'))
                            <div class="card border-primary mt-3 mb-0">
                                <div class="card-body py-3">
                                    <div class="form-check">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            id="userFacturacionTarjetaNfc"
                                            wire:model.defer="facturacionTarjetaNfc"
                                        >
                                        <label class="form-check-label font-weight-bold" for="userFacturacionTarjetaNfc">
                                            Habilitar Tarjeta NFC + factura para este facturador
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">La cajera vera este boton solo si el interruptor global esta activo y su rol permite Tarjeta NFC o QR + factura.</small>
                                </div>
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer users-modal-footer">
                        @if($editingId && !$empresaMode && auth()->user()?->can('admin-only-menu') && !session()->has('impersonator_id') && !session()->has('impersonator_cliente_admin_id'))
                            <a href="{{ route('users.edit', $editingId) }}#caja-qr" target="_blank" rel="noopener" class="btn btn-outline-primary mr-auto">
                                Configurar caja QR
                            </a>
                        @endif
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="empresa_id,saveUser">
                            {{ $editingId ? 'Guardar cambios' : 'Crear usuario' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="passwordModal" tabindex="-1" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog">
            <div class="modal-content">
                <form wire:submit.prevent="updatePassword">
                    <div class="modal-header">
                        <h5 class="modal-title">Cambiar contraseña</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="form-group mb-0">
                            <label>Nueva contraseña</label>
                            <input type="password" wire:model.defer="newPassword" class="form-control" placeholder="Minimo 8 caracteres">
                            @error('newPassword') <small class="text-danger">{{ $message }}</small> @enderror
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Actualizar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @php
        $enablingConsolidator = $statusAction === 'enable_consolidator';
        $statusProgressTitle = match ($statusAction) {
            'restore' => 'Reactivando usuario',
            'enable_consolidator' => 'Habilitando consolidador',
            default => null,
        };
    @endphp
    <div class="modal fade" id="statusModal" tabindex="-1" aria-hidden="true" aria-labelledby="usersStatusModalTitle"
        wire:ignore.self wire:loading.attr="data-status-processing" wire:target="applyStatusAction">
        <div class="modal-dialog">
            <div class="modal-content" @if($statusProgressTitle) data-status-progress-available @endif>
                <div class="modal-header">
                    <h5 class="modal-title" id="usersStatusModalTitle">
                        <span data-status-confirmation>Confirmar acción</span>
                        @if($statusProgressTitle)
                            <span class="users-status-progress-title">{{ $statusProgressTitle }}</span>
                        @endif
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar" data-status-confirmation>
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" data-status-confirmation>
                    @if($statusAction === 'restore')
                        Se reactivara el usuario seleccionado.
                    @elseif($statusAction === 'enable_consolidator')
                        Se habilitara la cuenta y se asignara el rol consolidador, quitando los demas roles. Este rol evitara la baja automatica por vencimiento del contrato.
                    @else
                        El usuario seleccionado sera dado de baja.
                    @endif
                </div>
                @if($statusProgressTitle)
                    <div class="modal-body users-status-progress-body text-center py-4" role="status">
                        <div @class(['mx-auto mb-3', 'users-consolidator-illustration' => $enablingConsolidator])>
                            <img src="{{ asset('images/eventos/cartero-buscando.webp') }}"
                                @class(['img-fluid', 'rounded-circle bg-light p-2' => ! $enablingConsolidator])
                                width="144" height="144" alt="">
                            @if($enablingConsolidator)
                                <span class="users-consolidator-shield" aria-hidden="true">
                                    <i class="fas fa-user-shield"></i>
                                </span>
                            @endif
                        </div>
                        <p class="mb-0 text-muted">
                            <span class="spinner-border spinner-border-sm text-primary mr-2" aria-hidden="true"></span>Espere por favor.
                        </p>
                    </div>
                @endif
                <div class="modal-footer" data-status-confirmation>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" wire:click="applyStatusAction" wire:loading.attr="disabled" wire:target="applyStatusAction">
                        {{ $statusAction === 'enable_consolidator' ? 'Habilitar consolidador' : 'Confirmar' }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if($empresaMode)
        <div class="modal fade" id="bulkStatusModal" tabindex="-1" aria-hidden="true" wire:ignore.self>
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            {{ $bulkStatusAction === 'restore' ? 'Dar de alta' : 'Dar de baja' }} usuarios por codigo de cliente
                        </h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="alert {{ $bulkStatusAction === 'restore' ? 'alert-success' : 'alert-warning' }}">
                            @if($bulkStatusAction === 'restore')
                                Esta accion reactivara solamente a los usuarios inactivos de las empresas dependientes que selecciones.
                            @else
                                Esta accion dejara inactivos solamente a los usuarios de las empresas dependientes que selecciones.
                            @endif
                        </div>

                        <div class="form-group">
                            <label for="bulkCodigoCliente" class="font-weight-bold">Codigo de cliente</label>
                            <select id="bulkCodigoCliente" wire:model.live="bulkCodigoCliente" class="form-control @error('bulkCodigoCliente') is-invalid @enderror">
                                <option value="">Selecciona un codigo de cliente</option>
                                @foreach($codigoClienteOptions as $codigoOption)
                                    <option value="{{ $codigoOption['codigo'] }}">
                                        {{ $codigoOption['codigo'] }} - {{ $codigoOption['empresas_nombres'] ?: 'Sin nombre' }}
                                        ({{ $codigoOption['empresas_count'] }} empresa(s))
                                    </option>
                                @endforeach
                            </select>
                            @error('bulkCodigoCliente') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        @if($bulkCodigoCliente !== '')
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong>Empresas dependientes del codigo {{ $bulkCodigoCliente }}</strong>
                                <div>
                                    <button type="button" class="btn btn-sm btn-outline-primary" wire:click="selectAllBulkCompanies">Seleccionar todas</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearBulkCompanies">Limpiar</button>
                                </div>
                            </div>

                            <div class="alert alert-light border py-2">
                                Seleccionadas: <strong>{{ count($bulkEmpresaIds) }} empresa(s)</strong> |
                                Usuarios {{ $bulkStatusAction === 'restore' ? 'inactivos' : 'activos' }} afectados:
                                <strong>{{ $bulkTotalAffectedUsers }}</strong>
                            </div>

                            @if($bulkEmpresas->isNotEmpty())
                                <ul class="bulk-company-list">
                                @foreach($bulkEmpresas as $bulkEmpresa)
                                    <li>
                                        <label class="bulk-company-name mb-0 d-flex align-items-center" style="gap: 10px; cursor: pointer;">
                                            <input type="checkbox" wire:model.live="bulkEmpresaIds" value="{{ $bulkEmpresa['id'] }}">
                                            <span>
                                                <strong>{{ $bulkEmpresa['nombre'] }}</strong>
                                                <small class="text-muted">{{ $bulkEmpresa['sigla'] ?: 'Sin sigla' }}</small>
                                            </span>
                                        </label>
                                        <div class="bulk-company-count">
                                            <span class="badge {{ $bulkStatusAction === 'restore' ? 'badge-danger' : 'badge-success' }}">
                                                {{ $bulkStatusAction === 'restore' ? $bulkEmpresa['usuarios_inactivos'].' inactivo(s)' : $bulkEmpresa['usuarios_activos'].' activo(s)' }}
                                            </span>
                                            <small class="d-block text-muted">{{ $bulkEmpresa['usuarios_total'] }} total</small>
                                        </div>
                                    </li>
                                @endforeach
                                </ul>
                            @else
                                <div class="alert alert-secondary mb-0">No se encontraron empresas para este codigo.</div>
                            @endif
                            @error('bulkEmpresaIds') <small class="text-danger d-block mt-2">{{ $message }}</small> @enderror
                        @else
                            <p class="text-muted mb-0">Selecciona un codigo para ver las empresas y usuarios que seran afectados.</p>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button
                            type="button"
                            class="btn {{ $bulkStatusAction === 'restore' ? 'btn-success' : 'btn-warning' }}"
                            wire:click="applyBulkStatusAction"
                            wire:loading.attr="disabled"
                            wire:target="applyBulkStatusAction"
                            {{ $bulkCodigoCliente === '' || count($bulkEmpresaIds) < 1 || $bulkTotalAffectedUsers < 1 ? 'disabled' : '' }}
                        >
                            <span wire:loading.remove wire:target="applyBulkStatusAction">
                                {{ $bulkStatusAction === 'restore' ? 'Dar de alta seleccionadas' : 'Dar de baja seleccionadas' }}
                            </span>
                            <span wire:loading wire:target="applyBulkStatusAction">Procesando...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

@script
<script>
    if (!window.__usersModalHandlersBound) {
        window.__usersModalHandlersBound = true;

        window.addEventListener('openUserModal', () => {
            $('#userModal').modal('show');
        });

        window.addEventListener('closeUserModal', () => {
            $('#userModal').modal('hide');
        });

        $(document).on('hidden.bs.modal', '#userModal', function () {
            const componentId = this.closest('[wire\\:id]')?.getAttribute('wire:id');
            const component = componentId && window.Livewire?.find(componentId);
            if (component?.creatingCompanyUser) {
                component.closeAllModals();
            }
        });

        window.addEventListener('openPasswordModal', () => {
            $('#passwordModal').modal('show');
        });

        window.addEventListener('closePasswordModal', () => {
            $('#passwordModal').modal('hide');
        });

        window.addEventListener('openStatusModal', () => {
            $('#statusModal').modal('show');
        });

        $(document).on('hide.bs.modal', '#statusModal[data-status-processing]', function (event) {
            if (this.querySelector('[data-status-progress-available]')) {
                event.preventDefault();
            }
        });

        window.addEventListener('closeStatusModal', () => {
            $('#statusModal').modal('hide');
        });

        window.addEventListener('openBulkStatusModal', () => {
            $('#bulkStatusModal').modal('show');
        });

        window.addEventListener('closeBulkStatusModal', () => {
            $('#bulkStatusModal').modal('hide');
        });
    }

    const usersImportForm = document.getElementById('users-import-form');
    if (usersImportForm && !window.__usersImportProgressBound) {
        window.__usersImportProgressBound = true;

        usersImportForm.addEventListener('submit', function () {
            const progressWrap = document.getElementById('users-import-progress');
            const progressBar = document.getElementById('users-import-progress-bar');
            const progressText = document.getElementById('users-import-progress-text');
            const progressTime = document.getElementById('users-import-progress-time');
            const submitButton = document.getElementById('users-import-submit');
            const startedAt = Date.now();

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = 'Importando...';
            }

            if (progressWrap) {
                progressWrap.style.display = 'block';
            }

            function updateProgress() {
                const elapsedSeconds = Math.floor((Date.now() - startedAt) / 1000);
                const percent = Math.min(95, 8 + Math.floor(elapsedSeconds * 1.4));

                if (progressBar) {
                    progressBar.style.width = percent + '%';
                    progressBar.setAttribute('aria-valuenow', String(percent));
                    progressBar.textContent = percent + '%';
                }

                if (progressTime) {
                    progressTime.textContent = elapsedSeconds + 's';
                }

                if (progressText) {
                    if (percent < 35) {
                        progressText.textContent = 'Leyendo archivo Excel...';
                    } else if (percent < 75) {
                        progressText.textContent = 'Validando y guardando usuarios...';
                    } else {
                        progressText.textContent = 'Finalizando importacion...';
                    }
                }
            }

            updateProgress();
            window.setInterval(updateProgress, 1000);
        });
    }
</script>
@endscript
