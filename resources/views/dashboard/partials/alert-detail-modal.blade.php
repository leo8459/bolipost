<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true"
     aria-labelledby="{{ $modalId }}Title" data-dashboard-alert-detail>
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header {{ $headerClass }} text-white">
                <h5 class="modal-title" id="{{ $modalId }}Title">Detalle</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" aria-live="polite"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

@once
    @push('js')
        <script defer src="{{ asset('js/dashboard-alert-details.js') }}?v={{ filemtime(public_path('js/dashboard-alert-details.js')) }}"></script>
    @endpush
@endonce
