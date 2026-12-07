@php
    $isNational = $scope === $nationalScope;
    $formId = $isNational ? 'pb-national' : 'pb-regional';
@endphp

@if ($isNational)
    <p class="small text-muted mb-2">
        <i class="far fa-clock mr-1" aria-hidden="true"></i>
        Envío automático todos los días a las {{ \App\Console\Commands\SendNationalPendingReports::SEND_AT }} (hora de Bolivia).
    </p>
@endif

@forelse ($recipients[$scope] ?? [] as $email => $name)
    <div class="pb-recipient">
        <div class="pb-recipient-address">
            <strong>{{ $name }}</strong>
            <div class="small text-muted">{{ $email }}</div>
        </div>
        <div class="d-flex align-items-center">
            @if ($isNational)
                <form method="POST" action="{{ route($routePrefix.'.send') }}" class="pb-send mr-2">
                    @csrf
                    <input type="hidden" name="email" value="{{ $email }}">
                    <button type="submit" class="btn btn-sm pb-primary">
                        Enviar informe nacional<span class="sr-only"> a {{ $name }} ({{ $email }})</span>
                    </button>
                </form>
            @endif
            <form method="POST" action="{{ route($routePrefix.'.recipients.destroy') }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="department" value="{{ $scope }}">
                <input type="hidden" name="email" value="{{ $email }}">
                <button type="submit" class="btn btn-sm btn-outline-secondary" title="{{ $isNational ? 'Eliminar destinatario' : 'Eliminar responsable' }}" aria-label="Eliminar a {{ $name }} ({{ $email }})">
                    <i class="far fa-trash-alt" aria-hidden="true"></i>
                </button>
            </form>
        </div>
    </div>
@empty
    <p class="text-muted">{{ $isNational ? 'Agregue a quien debe recibir el informe nacional.' : 'Agregue el nombre de quien está a cargo de las bitácoras de este departamento.' }}</p>
@endforelse

<form method="POST" action="{{ route($routePrefix.'.recipients.store') }}" class="pb-add">
    @csrf
    <input type="hidden" name="department" value="{{ $scope }}">
    <div class="form-row align-items-end">
        <div class="form-group col-sm-5">
            <label for="{{ $formId }}-name">{{ $isNational ? 'Nombre del destinatario' : 'Nombre del responsable' }}</label>
            <input id="{{ $formId }}-name" name="name" class="form-control" maxlength="120" required
                value="{{ old('department') === $scope ? old('name') : '' }}">
        </div>
        <div class="form-group col-sm-7">
            <label for="{{ $formId }}-email">Correo electrónico</label>
            <input id="{{ $formId }}-email" name="email" type="email" class="form-control" maxlength="254" required
                value="{{ old('department') === $scope ? old('email') : '' }}">
        </div>
    </div>
    <button type="submit" class="btn btn-sm btn-outline-primary">
        <i class="fas fa-plus mr-1" aria-hidden="true"></i> {{ $isNational ? 'Guardar destinatario' : 'Guardar responsable' }}
    </button>
</form>
