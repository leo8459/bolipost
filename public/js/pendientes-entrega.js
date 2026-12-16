(() => {
    const report = document.querySelector('.pending-report');
    if (!report) return;

    const overview = report.querySelector('#pr-overview');
    const present = document.getElementById('pr-present');
    const dialog = report.querySelector('#pr-presentation');
    const copy = report.querySelector('#pr-copy');
    const text = report.querySelector('#pr-text');

    const nav = report.querySelectorAll('.pr-nav a');
    function updateNav() {
        const active = Array.from(nav).find(link => link.hash === location.hash)
            || (document.getElementById(location.hash.slice(1))?.classList.contains('pr-list') ? nav[nav.length - 1] : nav[0]);
        nav.forEach(link => link.removeAttribute('aria-current'));
        active?.setAttribute('aria-current', 'location');
    }
    window.addEventListener('hashchange', updateNav);
    updateNav();
    document.getElementById('pr-help-link').addEventListener('click', () => {
        document.getElementById('pr-help').open = true;
    });

    const areas = report.querySelectorAll('.pr-area[role=button]');
    areas.forEach(area => {
        function highlight() {
            areas.forEach(item => item.setAttribute('aria-pressed', item === area));
            report.querySelectorAll('#pr-regions li').forEach(row => {
                row.classList.toggle('pr-highlight', row.dataset.region === area.dataset.region);
            });
            report.querySelector('.pr-map-result').textContent = area.getAttribute('aria-label');
        }
        area.addEventListener('click', highlight);
        area.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                highlight();
            }
        });
    });

    if (dialog?.showModal) {
        let anchor, trigger;
        function expand(panel, button) {
            anchor = document.createComment('panel');
            trigger = button;
            panel.replaceWith(anchor);
            dialog.append(panel);
            dialog.showModal();
            dialog.scrollTop = 0;
        }
        present.hidden = false;
        present.addEventListener('click', () => expand(overview, present));
        report.querySelectorAll('.pr-charts > section').forEach(panel => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'pr-expand';
            button.innerHTML = '<i class="fas fa-expand-alt" aria-hidden="true"></i>';
            button.title = 'Ampliar ' + panel.querySelector('h3').textContent;
            button.setAttribute('aria-label', button.title);
            button.setAttribute('aria-haspopup', 'dialog');
            button.addEventListener('click', () => expand(panel, button));
            panel.prepend(button);
        });
        dialog.addEventListener('close', () => {
            anchor.replaceWith(dialog.lastElementChild);
            trigger.focus({ preventScroll: true });
        });
        dialog.addEventListener('click', event => {
            if (event.target.closest('a[href^="#"]')) dialog.close();
        });
    }

    const plot = report.querySelector('.pr-plot');
    if (plot && window.ResizeObserver) {
        const data = JSON.parse(plot.dataset.points);
        const format = new Intl.NumberFormat('es-BO').format;
        const max = Math.max(...data.map(point => point.total));
        const unit = 10 ** Math.floor(Math.log10(max / 4));
        const step = Math.max(1, Math.ceil(max / (4 * unit)) * unit);
        const ticks = Math.ceil(max / step);
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        const tip = document.createElement('div');
        tip.className = 'pr-tip';
        tip.hidden = true;
        svg.setAttribute('role', 'group');
        svg.setAttribute('aria-label', 'Guías pendientes y con cartero por período');
        plot.append(svg, tip);
        plot.hidden = false;
        plot.nextElementSibling.open = false;

        function add(tag, attrs, label) {
            const el = document.createElementNS(svg.namespaceURI, tag);
            for (const [name, value] of Object.entries(attrs)) el.setAttribute(name, value);
            if (label) el.textContent = label;
            svg.append(el);
            return el;
        }

        function draw() {
            const { clientWidth: width, clientHeight: height } = plot;
            if (!width || !height) return;
            svg.replaceChildren();
            tip.hidden = true;
            const left = Math.max(35, format(step * ticks).length * 7 + 10);
            const base = height - 30;
            const span = width - left - 24;
            const stride = span / Math.max(data.length - 1, 1);
            const x = i => left + (data.length === 1 ? span / 2 : stride * i);
            const y = count => base - count * (base - 14) / (ticks * step);
            const labelEvery = Math.max(1, Math.ceil(70 / stride));
            for (let i = 0; i <= ticks; i++) {
                const pos = y(i * step);
                add('line', { x1: left, x2: width - 10, y1: pos, y2: pos, stroke: '#cfdae9', 'stroke-dasharray': '4 4' });
                add('text', { x: left - 9, y: pos + 4, 'text-anchor': 'end' }, format(i * step));
            }
            const gradient = add('linearGradient', { id: 'pr-fill', x1: '0%', y1: '0%', x2: '0%', y2: '100%' });
            gradient.append(add('stop', { offset: '0%', 'stop-color': '#357fd8', 'stop-opacity': .28 }),
                add('stop', { offset: '100%', 'stop-color': '#357fd8', 'stop-opacity': .015 }));
            for (const key of ['total', 'assigned']) {
                const primary = key === 'total';
                const color = primary ? '#195fb5' : '#e29b0e';
                const points = data.map((point, i) => x(i) + ',' + y(point[key])).join(' ');
                if (primary) add('polygon', { points: x(0) + ',' + base + ' ' + points + ' ' + x(data.length - 1) + ',' + base, fill: 'url(#pr-fill)' });
                add('polyline', { points, fill: 'none', stroke: color, 'stroke-width': 2.7, 'stroke-dasharray': primary ? 'none' : '6 4' });
                data.forEach((point, i) => {
                    add('circle', { cx: x(i), cy: y(point[key]), r: stride < 18 ? 3 : 4.8, fill: color, stroke: 'white', 'stroke-width': 1.7 });
                });
            }
            data.forEach((point, i) => {
                const last = data.length - 1;
                if (i === last || (i % labelEvery === 0 && last - i >= labelEvery)) {
                    add('text', { x: x(i), y: height - 6, 'text-anchor': 'middle' }, point.label);
                }
                const label = point.range + '\nPendientes · ' + format(point.total) + '\nCon cartero · ' + format(point.assigned);
                const hover = add('rect', { x: x(i) - stride / 2, y: 0, height: base + 10, width: stride,
                    fill: 'transparent', tabindex: 0, role: 'img', 'aria-label': label });
                function show() {
                    tip.textContent = label;
                    tip.hidden = false;
                    tip.style.left = Math.max(0, Math.min(width - tip.offsetWidth, x(i) - tip.offsetWidth / 2)) + 'px';
                    tip.style.top = (y(point.total) < height / 2 ? base - tip.offsetHeight : 0) + 'px';
                }
                hover.addEventListener('focus', show);
                hover.addEventListener('pointerenter', show);
                hover.addEventListener('pointerdown', show);
                hover.addEventListener('blur', () => { tip.hidden = true; });
                hover.addEventListener('pointerleave', () => { tip.hidden = true; });
            });
        }
        new ResizeObserver(draw).observe(plot);
    }

    if (copy) {
        copy.hidden = false;
        const status = copy.querySelector('span');
        let timer;
        copy.addEventListener('click', async () => {
            clearTimeout(timer);
            try {
                await navigator.clipboard.writeText(text.textContent.replace(/\s+/g, ' ').trim());
                status.textContent = 'Texto copiado';
            } catch {
                const range = document.createRange();
                range.selectNodeContents(text);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
                status.textContent = 'Copia el texto seleccionado';
            }
            timer = setTimeout(() => { status.textContent = 'Copiar texto'; }, 3500);
        });
    }

    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    report.querySelectorAll('.pr-more').forEach(button => {
        const panel = button.parentElement;
        const items = Array.from(panel.querySelectorAll('li'), item => ({
            item,
            name: normalize(item.firstElementChild.textContent),
        }));
        const label = button.textContent;
        const input = panel.querySelector('input');
        const empty = panel.querySelector('[role="status"]');
        let expanded = false;

        function refresh() {
            const query = normalize(input?.value || '');
            let matches = 0;
            items.forEach(({ item, name }) => {
                const match = !query || name.includes(query);
                item.hidden = !match || (!query && !expanded && matches >= 5);
                if (match) matches++;
            });
            if (empty) empty.hidden = matches > 0;
            button.hidden = Boolean(query);
            button.setAttribute('aria-expanded', expanded);
            button.textContent = expanded ? 'Ver menos' : label;
        }

        if (input) {
            input.hidden = false;
            input.addEventListener('input', refresh);
        }
        button.addEventListener('click', () => {
            expanded = !expanded;
            refresh();
            if (!expanded) panel.scrollIntoView({ block: 'nearest' });
        });
        refresh();
    });

    const form = document.getElementById('pr-filters');
    if (!form) return;

    const applied = JSON.parse(form.dataset.applied);
    const formats = document.getElementById('pr-formats');
    const message = document.getElementById('pr-changed');
    const apply = document.getElementById('pr-apply');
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

        const changed = Array.from(new FormData(form)).some(([key, value]) => (applied[key] || '') !== value);
        message.hidden = !changed;
        if (formats) formats.hidden = changed;
        if (apply) apply.hidden = !changed;
        if (present) present.disabled = changed;
        report.querySelectorAll('.pr-expand').forEach(button => { button.disabled = changed; });
        if (copy) copy.disabled = changed;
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
