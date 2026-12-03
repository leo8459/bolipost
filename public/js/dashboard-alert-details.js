(function () {
    'use strict';

    window.jQuery('[data-dashboard-alert-detail]').each(function () {
        const body = this.querySelector('.modal-body');
        const title = this.querySelector('.modal-title');
        let pendingRequest;

        window.jQuery(this).on('show.bs.modal', async function (event) {
            const button = event.relatedTarget;
            if (!button?.dataset.alertDetailUrl) {
                return;
            }

            pendingRequest?.abort();
            const request = new AbortController();
            pendingRequest = request;
            title.textContent = button.dataset.alertDetailTitle;
            body.textContent = 'Cargando detalle...';

            try {
                const response = await fetch(button.dataset.alertDetailUrl, {
                    signal: request.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok || response.redirected) {
                    throw new Error('Detalle no disponible');
                }
                const html = await response.text();
                if (!request.signal.aborted) {
                    body.innerHTML = html;
                }
            } catch (error) {
                if (!request.signal.aborted) {
                    body.textContent = 'No se pudo cargar el detalle. Cierra la ventana y vuelve a intentarlo.';
                }
            }
        }).on('hidden.bs.modal', function () {
            pendingRequest?.abort();
            if (window.jQuery('.modal.show').length > 0) {
                document.body.classList.add('modal-open');
            }
        });
    });
}());
