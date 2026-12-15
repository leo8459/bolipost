(() => {
    'use strict';
    const listing = document.getElementById('ips-listing');
    const status = document.getElementById('ips-listing-status');
    if (!listing || !status) return;
    let activeRequest;
    let renderedUrl = location.href;
    const workspace = document.querySelector('.ips-workspace');
    const officeTray = document.getElementById('ips-office-tray');
    const fixedWorkflow = workspace?.dataset.workflowAction || '';
    const directReception = workspace?.dataset.smartReception === '1' && workspace.dataset.scanEnabled === '1';
    const searchLoading = document.getElementById('ips-search-loading');
    searchLoading?.addEventListener('cancel', event => event.preventDefault());
    let suggestionTimer;
    const setScanPlaceholder = () => {
        if (fixedWorkflow) listing.querySelector('#ips-code')?.setAttribute('placeholder', 'Escanea un c\u00f3digo para buscar');
    };
    setScanPlaceholder();

    async function withSearchLoading(show, work) {
        const opened = show && searchLoading && !document.querySelector('dialog[open]');
        if (opened) searchLoading.showModal();
        try {
            return await work();
        } finally {
            if (opened && searchLoading.open) searchLoading.close();
        }
    }

    function showAlreadyReceived(code) {
        const dialog = document.getElementById('ips-already-received');
        if (!dialog) return;
        if (searchLoading?.open) searchLoading.close();
        document.getElementById('ips-already-received-code').textContent = code;
        if (!dialog.open) dialog.showModal();
    }

    function searchUrl(form) {
        const url = new URL(form.action, location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        return url;
    }

    function packageActionCell(code, mailitmPid = '') {
        const codeCell = [...listing.querySelectorAll('.ips-code')]
            .find(node => node.textContent.trim().toUpperCase() === code.toUpperCase()
                && (!mailitmPid || node.closest('tr')?.dataset.mailitmPid === mailitmPid));
        return codeCell?.closest('tr')?.querySelector('.ips-action-cell');
    }

    function showDeliveryResult(code, label) {
        const cell = packageActionCell(code);
        if (!cell) return;
        const result = document.createElement('span');
        result.className = 'text-success';
        result.textContent = label;
        cell.replaceChildren(result);
    }

    async function load(url, push = true, selectionMessage = '', replace = false) {
        if (url.origin !== location.origin || url.pathname !== location.pathname) {
            location.assign(url.href);
            return;
        }
        if (activeRequest) activeRequest.abort();
        const request = new AbortController();
        activeRequest = request;
        listing.setAttribute('aria-busy', 'true');
        listing.querySelectorAll('.ips-selection-add button').forEach(button => { button.disabled = true; });
        status.hidden = false;
        const recipientQuery = url.searchParams.get('recipient_address_q')?.trim() || '';
        const bandejaQuery = url.searchParams.get('bandeja')?.trim() || '';
        const codeLookup = /^[A-Z]{2}\d/i.test(recipientQuery);
        const localLookup = bandejaQuery !== '' || (recipientQuery !== '' && !codeLookup);
        status.textContent = selectionMessage ? 'Volviendo al listado de pendientes…'
            : (localLookup ? 'Buscando paquetes en BoliPost…'
                : (codeLookup ? 'Buscando código en IPS…' : 'Actualizando paquetes…'));
        try {
            const response = await fetch(url.href, {
                signal: request.signal,
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                cache: 'no-store',
            });
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('No se pudo cargar el listado. Si tu sesión venció, recarga la página para iniciar sesión.');
            }
            const result = await response.json();
            if (!response.ok || typeof result.html !== 'string') {
                throw new Error(result.message || 'No se pudo consultar IPS.');
            }
            if (request !== activeRequest) return;
            const previousSearchInput = document.activeElement;
            const restoreSearchFocus = previousSearchInput?.matches('#ips-code, #ips-bandeja') && listing.contains(previousSearchInput);
            const selectionStart = restoreSearchFocus ? previousSearchInput.selectionStart : null;
            const selectionEnd = restoreSearchFocus ? previousSearchInput.selectionEnd : null;
            const selectionDirection = restoreSearchFocus ? previousSearchInput.selectionDirection : null;
            // Server-rendered, escaped Blade markup from this authenticated same-origin route.
            listing.classList.remove('is-stale');
            listing.innerHTML = result.html;
            renderedUrl = url.href;
            setScanPlaceholder();
            if (restoreSearchFocus) {
                const nextSearchInput = listing.querySelector('#' + previousSearchInput.id);
                nextSearchInput?.focus({preventScroll: true});
                if (nextSearchInput && selectionStart !== null && selectionEnd !== null) {
                    const max = nextSearchInput.value.length;
                    nextSearchInput.setSelectionRange(
                        Math.min(selectionStart, max),
                        Math.min(selectionEnd, max),
                        selectionDirection || 'none'
                    );
                }
            }
            if (push) history.pushState(null, '', url.href);
            else if (replace) history.replaceState(null, '', url.href);
            status.hidden = !selectionMessage;
            if (selectionMessage) status.textContent = selectionMessage;
            return true;
        } catch (error) {
            if (request !== activeRequest || error.name === 'AbortError') return;
            listing.classList.add('is-stale');
            listing.querySelectorAll('.ips-selection-add button').forEach(button => { button.disabled = true; });
            status.hidden = false;
            status.textContent = selectionMessage
                ? 'La bandeja se actualizó. No se pudo volver al listado de pendientes. Pulsa «Limpiar» para reintentar.'
                : (localLookup
                    ? 'No se pudo buscar en BoliPost. Se mantienen resultados anteriores, que pueden no corresponder a esta búsqueda. Vuelve a intentar antes de agregar paquetes.'
                    : 'No se pudo consultar IPS. Se mantienen resultados anteriores, que pueden no corresponder a esta búsqueda. Vuelve a intentar antes de agregar paquetes.');
            return false;
        } finally {
            if (request === activeRequest) listing.removeAttribute('aria-busy');
        }
    }

    function deliverySearchToClear() {
        const clear = listing.querySelector('[data-clear-after-selection]');
        if (clear) return {clear, request: activeRequest};
    }

    function restorePendingListing(search, message) {
        if (!search?.clear.isConnected || search.request !== activeRequest) return false;
        load(new URL(search.clear.href, location.href), true, message).then(loaded => {
            if (loaded && document.activeElement === document.body) {
                listing.querySelector('#ips-code')?.focus({preventScroll: true});
            }
        });
        return true;
    }

    listing.addEventListener('input', event => {
        const input = event.target.closest('#ips-code');
        if (!input || !input.form) return;
        window.clearTimeout(suggestionTimer);
        if (activeRequest) activeRequest.abort();
        listing.classList.add('is-stale');
        listing.querySelectorAll('.ips-selection-add button').forEach(button => { button.disabled = true; });
        const code = String(input.value || '').trim();
        if (!/^(?=.*\d)[A-Z0-9-]{6,35}$/i.test(code)) {
            if (code && /^(?=.*\d)[A-Z0-9-]+$/i.test(code)) {
                status.hidden = false;
                status.textContent = 'Escribe al menos 6 caracteres para mostrar códigos similares.';
            } else {
                status.hidden = true;
            }
            return;
        }

        suggestionTimer = window.setTimeout(() => {
            if (input.isConnected && input.value.trim() === code) {
                load(searchUrl(input.form), false, '', true);
            }
        }, 450);
    });

    async function addSelectionForm(addForm, scanned = false) {
        const deliverySearch = deliverySearchToClear();
        const button = addForm.querySelector('button');
        if (button.disabled) return false;
        button.disabled = true;
        button.textContent = 'Guardando...';
        try {
            const response = await fetch(addForm.action, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body: new FormData(addForm),
                credentials: 'same-origin',
            });
            const result = await response.json().catch(() => ({}));
            if (result.error_code === 'already_received') showAlreadyReceived(result.code);
            if (!response.ok || !result.code) throw new Error(result.message || 'No se pudo guardar el paquete.');
            const actionCell = packageActionCell(result.code, result.mailitm_pid || result.package?.id || '');
            if (actionCell && directReception) {
                const review = document.createElement('button');
                review.type = 'button';
                review.className = 'btn btn-sm btn-outline-primary ips-review-reception';
                review.dataset.code = result.code;
                review.dataset.mailitmPid = result.mailitm_pid || result.package?.id || '';
                review.textContent = 'Revisar recepción';
                actionCell.replaceChildren(review);
            } else if (actionCell) {
                actionCell.innerHTML = '<span class="text-success"><i class="fas fa-check"></i> En bandeja</span>';
            }
            const trayCount = document.getElementById('ips-tray-count');
            if (trayCount) trayCount.textContent = result.count + '/50 paquetes';
            window.dispatchEvent(new CustomEvent('ips:selection-added', {detail: {...result, scanned}}));
            if (restorePendingListing(deliverySearch, 'Paquete agregado a la bandeja. Puedes buscar o seleccionar otro.')) return true;
            status.hidden = false;
            status.textContent = directReception
                ? (result.manual_receipt_override ? 'Revisa la anomalía y confirma la llegada física en el modal.' : 'Revisa en el modal el paso habilitado por IPS para este paquete.')
                : fixedWorkflow === 'EMG'
                ? 'Revisa los datos UPU y confirma la llegada f\u00edsica en el modal de recepci\u00f3n.'
                : result.route_mismatch_receipt
                ? 'Paquete con ruta a otra oficina agregado para revisar la recepción física. Confirma la diferencia de ruta en la bandeja antes de procesar.'
                : (scanned ? 'Paquete agregado al lote.' : 'Paquete guardado en la bandeja. Busca el siguiente y revisa el resultado.');
            const message = status.textContent;
            setTimeout(() => { if (status.textContent === message) status.hidden = true; }, 3000);
            return true;
        } catch (error) {
            button.disabled = false;
            button.innerHTML = '<i class="fas fa-plus"></i> ' + (document.querySelector('.ips-workspace')?.dataset.addLabel || 'Agregar');
            status.hidden = false;
            status.textContent = error.message;
            if (/código está duplicado|no se pudo comprobar si el código está duplicado/i.test(error.message)) window.alert(error.message);
            return false;
        }
    }

    async function reviewExactReception(code) {
        const exactRows = [...listing.querySelectorAll('tr[data-package-code]')]
            .filter(row => row.dataset.packageCode.toUpperCase() === code.toUpperCase());
        if (exactRows.length > 1) {
            status.hidden = false;
            status.textContent = 'El código está duplicado. Revisa si el envío ya está registrado y corrige el código antes de recibirlo.';
            window.alert(status.textContent);
            return true;
        }
        const mailitmPid = exactRows[0]?.dataset.mailitmPid || '';
        const cell = packageActionCell(code, mailitmPid);
        const review = cell?.querySelector('.ips-review-reception, .ips-already-received');
        if (review) {
            review.click();
            return true;
        }
        const addForms = [...(cell?.querySelectorAll('.ips-selection-add') || [])];
        const exactMatch = addForms.find(form => !form.querySelector('[name="manual_receipt_override"]')) || addForms[0];
        if (!exactMatch) return false;
        await addSelectionForm(exactMatch, true);
        return true;
    }

    listing.addEventListener('submit', async event => {
        const addForm = event.target.closest('.ips-selection-add');
        if (addForm) {
            event.preventDefault();
            if (listing.classList.contains('is-stale')) {
                status.hidden = false;
                status.textContent = 'Actualiza la búsqueda antes de agregar paquetes; la lista visible puede estar desactualizada.';
                return;
            }
            if (!searchLoading?.open) await withSearchLoading(directReception, () => addSelectionForm(addForm));
            return;
        }
        const form = event.target.closest('.ips-search');
        if (!form) return;
        event.preventDefault();
        if (searchLoading?.open) return;
        window.clearTimeout(suggestionTimer);
        const url = searchUrl(form);
        const code = directReception ? url.searchParams.get('q')?.trim().toUpperCase() : '';
        const focusSearch = await withSearchLoading(Boolean(code), async () => {
            if (code && url.href === renderedUrl && !listing.classList.contains('is-stale') && !listing.hasAttribute('aria-busy')
                && await reviewExactReception(code)) return false;
            if (!await load(url)) return false;
            return !code || !await reviewExactReception(code);
        });
        if (!focusSearch) return;
        const nextInput = listing.querySelector('#ips-code');
        nextInput?.focus({preventScroll: true});
        if (nextInput) nextInput.setSelectionRange(nextInput.value.length, nextInput.value.length);
    });
    listing.addEventListener('paste', event => {
        const input = event.target.closest('#ips-code[data-search-on-paste]');
        if (!input?.form) return;
        const code = event.clipboardData?.getData('text/plain').trim().toUpperCase();
        if (!/^[A-Z0-9-]{1,35}$/.test(code ?? '')) return;

        if (workspace?.dataset.deliveryOnly === '1' && !fixedWorkflow) {
            if (!/^[A-Z]{2}\d/.test(code)) return;
            event.preventDefault();
            input.value = code;
            load(searchUrl(input.form)).then(loaded => {
                if (!loaded) return;
                const nextInput = listing.querySelector('#ips-code');
                nextInput?.focus({preventScroll: true});
                if (nextInput) nextInput.setSelectionRange(nextInput.value.length, nextInput.value.length);
            });
            return;
        }

        event.preventDefault();
        input.value = code;
        load(searchUrl(input.form));
    });
    listing.addEventListener('click', event => {
        const trayLink = event.target.closest('.ips-office-tray-link');
        if (trayLink && officeTray && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            officeTray.focus({preventScroll: true});
            officeTray.scrollIntoView({block: 'start'});
            return;
        }
        const receivedButton = event.target.closest('.ips-already-received');
        if (receivedButton) {
            showAlreadyReceived(receivedButton.dataset.code);
            return;
        }
        const reviewButton = event.target.closest('.ips-review-reception');
        if (reviewButton && !listing.classList.contains('is-stale')) {
            window.dispatchEvent(new CustomEvent('ips:receipt-requested', {detail: {code: reviewButton.dataset.code, mailitm_pid: reviewButton.dataset.mailitmPid || ''}}));
            return;
        }
        const link = event.target.closest('.ips-tabs a, .ips-pagination a, .ips-search a');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        load(new URL(link.href, location.href));
    });
    window.addEventListener('ips:delivery-registered', event => showDeliveryResult(event.detail.code, 'Entrega registrada'));
    window.addEventListener('ips:delivery-attempt-registered', event => showDeliveryResult(event.detail.code, 'Intento registrado'));
    window.addEventListener('ips:selection-removed', event => {
        const code = event.detail?.code;
        if (!code) return;
        if (event.detail.delivered) {
            showDeliveryResult(code, 'Entrega registrada');
            return;
        }
        const cell = packageActionCell(code);
        if (cell && event.detail.customsHoldRecorded) {
            const label = document.createElement('span');
            label.className = 'text-success';
            label.textContent = 'Recepción registrada';
            const status = document.createElement('small');
            status.textContent = event.detail.message;
            cell.replaceChildren(label, status);
            return;
        }
        if (cell && event.detail.received) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-outline-success ips-already-received';
            button.dataset.code = code;
            button.textContent = 'Ya recibido';
            cell.replaceChildren(button);
            return;
        }
        if (!cell || cell.querySelector('.ips-selection-add')) return;
        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const workspace = document.querySelector('.ips-workspace');
        const deliveryOnly = workspace?.dataset.deliveryOnly === '1';
        const addUrl = workspace?.dataset.selectionAddUrl || '/ips/seleccionados';
        const workflowField = deliveryOnly ? '<input type="hidden" name="workflow" value="delivery">' : '';
        const addLabel = workspace?.dataset.addLabel || 'Agregar';
        cell.innerHTML = '<form class="ips-selection-add" method="POST" action="'+addUrl+'"><input type="hidden" name="_token" value="'+token+'"><input type="hidden" name="codigo" value="'+code+'">'+workflowField+'<button class="btn btn-sm btn-outline-primary"><i class="fas fa-plus"></i> '+addLabel+'</button></form>';
    });
    window.addEventListener('popstate', () => load(new URL(location.href), false));
})();
