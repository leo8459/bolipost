(() => {
    const form = document.getElementById('pr-filters');
    if (!form) return;

    const applied = JSON.parse(form.dataset.applied);
    const formats = document.getElementById('pr-formats');
    const message = document.getElementById('pr-changed');
    const submit = form.querySelector('button[type="submit"]');
    const label = submit.innerHTML;
    const { desde, hasta, servicio } = form.elements;

    function update() {
        desde.required = Boolean(hasta.value);
        hasta.required = Boolean(desde.value);
        hasta.min = desde.value;
        const dates = servicio.value === 'contratos' ? 'Se usa la fecha de recojo.'
            : servicio.value ? 'Se usa el ingreso a almacén o, si falta, el registro del envío.'
            : 'Se usa la fecha de recojo o ingreso según el servicio.';
        document.getElementById('pr-date-help').textContent = dates + ' Deja ambas fechas en blanco para ver todo.';

        if (formats && message) {
            const changed = Array.from(new FormData(form)).some(([key, value]) => (applied[key] || '') !== value);
            formats.hidden = changed;
            message.hidden = !changed;
        }
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', () => {
        submit.disabled = true;
        submit.textContent = 'Consultando…';
    });
    window.addEventListener('pageshow', () => {
        submit.disabled = false;
        submit.innerHTML = label;
        update();
    });
    update();
})();
