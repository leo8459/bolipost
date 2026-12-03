<div class="border rounded p-3 mb-3 bg-light" data-alert-recipient-selector>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <strong>{{ $label }}</strong>
        <button class="btn btn-link btn-sm p-0" type="button">Seleccionar todos</button>
    </div>
    <input class="form-control form-control-sm mb-2" type="search" placeholder="{{ $searchPlaceholder }}" aria-label="{{ $searchPlaceholder }}">
    <div style="max-height:190px;overflow-y:auto">
        @forelse($recipients as $recipient)
            @php
                $name = $isCompany ? $recipient->nombre : $recipient->name;
                $details = $isCompany ? $recipient->sigla.' · '.$recipient->codigo_cliente : $recipient->email;
                $searchText = $isCompany ? $name.' '.$recipient->sigla.' '.$recipient->codigo_cliente : $name.' '.$details;
            @endphp
            <div data-search="{{ mb_strtolower($searchText) }}">
                <label class="d-flex align-items-start bg-white border rounded p-2 mb-2">
                    <input class="mt-1 mr-2" type="checkbox" name="{{ $field }}[]" value="{{ $recipient->id }}" @checked(in_array((string) $recipient->id, $selectedIds, true))>
                    <span><strong class="d-block">{{ $name }}</strong><small class="text-muted">{{ $details }}</small></span>
                </label>
            </div>
        @empty
            <div class="text-muted small py-3 text-center">{{ $isCompany ? 'No hay empresas.' : 'No hay usuarios sin empresa.' }}</div>
        @endforelse
    </div>
    <small class="text-muted"><span data-selection-count>0</span> {{ $isCompany ? 'empresa(s) seleccionada(s)' : 'usuario(s) seleccionado(s)' }}.</small>
</div>
