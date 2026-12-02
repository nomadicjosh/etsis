/* Reviewed annual institutional settings. Private references and proofs stay in page memory. */
(() => {
    'use strict';
    let sequence = 0;
    window.createPellSettings = ({ node, request, openDrawer, labels: t }) => {
        const base = '/sis/pell-settings/';
        let body = null, current = null, draft = null, busy = false, epoch = 0, reviewed = null, uncertain = false;
        const title = text => node('h3', { class: 'h5', tabindex: '-1' }, text);
        const status = () => node('p', { id: `pell-settings-status-${++sequence}`, role: 'status', 'aria-live': 'polite', tabindex: '-1', class: 'form-text text-break' });
        const valid = (root, ticket) => root.isConnected && root === body && ticket === epoch;
        const message = text => { const target = body?.querySelector('[role="status"]'); if (target) { target.textContent = text; target.focus(); } };
        const button = (label, run, primary = false) => node('button', { type: 'button', class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'}`, onclick: () => work(run) }, label);
        const actions = (...items) => node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, ...items);
        async function work(run) {
            if (busy || !body?.isConnected) return;
            const root = body;
            busy = true; root.querySelectorAll('button, select[name="year"]').forEach(b => { b.disabled = true; });
            try { await run(); }
            catch (error) {
                if (root !== body || !root.isConnected) return;
                if ([401, 403].includes(error.status)) {
                    epoch++; current = null; draft = null; reviewed = null; uncertain = false;
                    root.replaceChildren(title(t.title), status()); message(t.denied);
                } else {
                    const ambiguous = reviewed && (!error.status || error.status >= 500);
                    uncertain = Boolean(ambiguous);
                    if (reviewed && !ambiguous) { reviewed = null; editor(); }
                    const text = (error.fields || []).map(f => f.message).join(' ') || error.message || t.failure;
                    message(ambiguous ? `${text} ${t.retry}` : text);
                    for (const f of error.fields || []) {
                        const input = typeof f.field === 'string' ? root.querySelector(`[name="${CSS.escape(f.field)}"]`) : null;
                        if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', root.querySelector('[role="status"]').id); }
                    }
                }
            } finally { busy = false; if (root === body) root.querySelectorAll('button, select[name="year"]').forEach(b => { b.disabled = uncertain && b.dataset.reviewEdit === 'true'; }); }
        }
        async function load(year = current?.year ?? null) {
            const root = body, ticket = ++epoch;
            const result = await request(`${base}${year === null ? '' : `?year=${year}`}`);
            if (!valid(root, ticket)) return;
            current = result; reviewed = null; uncertain = false; editor();
        }
        const describe = (settings, enabled) => node('dl', { class: 'text-break' },
            node('dt', {}, t.year), node('dd', {}, `${settings.year}–${String(settings.year + 1).slice(-2)}`),
            node('dt', {}, t.enabled), node('dd', {}, enabled ? t.enabled_status : t.disabled_status),
            ...['source_kind', 'source_routing_id', 'reporting_routing_id', 'attended_routing_id', 'enrollment_school_code', 'participation_reference', 'transport'].flatMap(key => [
                node('dt', {}, t[key]), node('dd', {}, key === 'source_kind' ? (settings[key] === 'School' ? t.school : t.servicer)
                    : key === 'transport' && settings[key] === 'saig' ? t.saig : String(settings[key]))]));
        function editor() {
            const root = body, values = draft || { ...current.settings, enabled: current.enabled, qualified: false, reason: '' };
            const form = node('form', { class: 'border rounded bg-white p-3' });
            const controls = {};
            const field = (key, control, help = '') => {
                const id = `pell-settings-${++sequence}`; control.id = id; control.name = key; controls[key] = control;
                const row = node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, t[key]), control);
                if (help) { const hint = `${id}-help`; control.setAttribute('aria-describedby', hint); control.dataset.help = hint; row.append(node('p', { id: hint, class: 'form-text' }, help)); }
                form.append(row);
            };
            const checkbox = (key, required = false) => {
                const id = `pell-settings-${++sequence}`, input = node('input', { id, name: key, type: 'checkbox', class: 'form-check-input', required });
                input.checked = values[key] === true; controls[key] = input;
                form.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' }, t[key])));
            };
            const year = node('select', { class: 'form-select', required: true }, ...current.years.map(value =>
                node('option', { value: String(value) }, `${value}–${String(value + 1).slice(-2)}`)));
            year.value = String(current.year); field('year', year);
            year.addEventListener('change', () => work(async () => {
                const selected = Number(year.value);
                epoch++; current = null; draft = null; reviewed = null;
                root.replaceChildren(title(t.title), status(), button(t.refresh, () => load(selected)));
                await load(selected);
            }));
            checkbox('enabled');
            const readinessId = `pell-settings-readiness-${++sequence}`;
            controls.enabled.disabled = !current.readiness.authorizations_available;
            controls.enabled.setAttribute('aria-describedby', readinessId);
            controls.enabled.dataset.help = readinessId;
            const readiness = node('p', { id: readinessId, class: 'form-text' },
                current.readiness.authorizations_available ? t.rules_ready : t.setup_only);
            const kind = node('select', { class: 'form-select', required: true }, node('option', { value: 'School' }, t.school), node('option', { value: 'ThirdPartyServicer' }, t.servicer)); kind.value = values.source_kind; field('source_kind', kind);
            for (const key of ['source_routing_id', 'reporting_routing_id', 'attended_routing_id', 'enrollment_school_code']) {
                const input = node('input', { type: 'text', class: 'form-control', inputmode: 'numeric', pattern: '[0-9]{8}', maxlength: '8', required: true, autocomplete: 'off' }); input.value = values[key]; field(key, input, key === 'enrollment_school_code' ? t.identifiers : '');
            }
            const reference = node('input', { type: 'text', class: 'form-control', maxlength: '200', required: true, autocomplete: 'off' }); reference.value = values.participation_reference; field('participation_reference', reference, t.reference_help);
            const routes = [...new Set([...current.providers, values.transport])];
            const transport = node('select', { class: 'form-select', required: true }, ...routes.map(name => node('option', { value: name, disabled: !current.providers.includes(name) }, name === 'saig' ? t.saig : name))); transport.value = values.transport; field('transport', transport, t.provider_help);
            checkbox('qualified', true);
            const reason = node('textarea', { class: 'form-control', rows: '3', maxlength: '1000', required: true }); reason.value = values.reason; field('reason', reason);
            form.append(node('button', { type: 'submit', class: 'btn btn-primary' }, t.review));
            const capture = () => Object.fromEntries(Object.entries(controls).map(([key, input]) => [key, input.type === 'checkbox' ? input.checked : key === 'year' ? Number(input.value) : input.value]));
            form.addEventListener('input', event => {
                reviewed = null; draft = capture(); epoch++;
                event.target.removeAttribute('aria-invalid');
                if (event.target.dataset.help) event.target.setAttribute('aria-describedby', event.target.dataset.help);
                else event.target.removeAttribute('aria-describedby');
            });
            form.addEventListener('submit', event => { event.preventDefault(); work(async () => {
                if (!form.reportValidity()) return;
                const input = capture(), signature = JSON.stringify(input), ticket = ++epoch;
                draft = input;
                const result = await request(base + 'review/', 'POST', { ...input, version: current.version });
                if (!valid(root, ticket) || JSON.stringify(capture()) !== signature) { if (root.isConnected && root === body) message(t.changed); return; }
                reviewed = { ...input, version: current.version, operation_id: result.operation_id, review_token: result.review_token };
                confirmation(result.proposal);
            }); });
            root.replaceChildren(title(t.title), node('p', { class: 'form-text' }, t.intro), status(), readiness,
                node('p', {}, `${t.revision}: ${current.version}`), ...(current.version === 0 ? [node('p', { class: 'form-text' }, t.unconfigured)] : []),
                actions(button(t.refresh, async () => { draft = null; await load(); }), button(t.history, () => history())), form);
            root.querySelector('h3').focus();
        }
        function confirmation(proposal) {
            const root = body;
            const edit = button(t.edit, () => { reviewed = null; epoch++; editor(); });
            edit.dataset.reviewEdit = 'true';
            root.replaceChildren(title(t.review), status(), describe(proposal.definition.settings, proposal.definition.enabled),
                node('p', { class: 'text-break', style: 'white-space:pre-wrap' }, proposal.reason), actions(
                    button(t.confirm, async () => {
                        const input = reviewed, ticket = ++epoch;
                        await request(base + 'confirm/', 'POST', input);
                        if (!valid(root, ticket)) return;
                        draft = null; await load(); message(t.saved);
                    }, true), edit));
            root.querySelector('h3').focus();
        }
        async function history(before = null) {
            const root = body, ticket = ++epoch;
            const result = await request(`${base}?year=${current.year}${before ? `&before=${before}` : ''}`);
            if (!valid(root, ticket)) return;
            reviewed = null;
            root.replaceChildren(title(t.history), status(), button(t.back, load));
            for (const item of result.history) root.append(node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' },
                node('h4', { class: 'h6' }, `${t.revision} ${item.version} · ${item.recorded_at}`), describe(item.definition.settings, item.definition.enabled),
                node('p', { style: 'white-space:pre-wrap' }, item.reason)));
            if (!result.history.length) root.append(node('p', {}, t.empty));
            if (result.next_before) root.append(button(t.more, () => history(result.next_before)));
            root.querySelector('h3').focus();
        }
        return { open() { epoch++; current = null; draft = null; reviewed = null; uncertain = false; body = openDrawer(t.title); body.append(status()); return work(load); } };
    };
})();
