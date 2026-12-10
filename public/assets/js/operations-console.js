/* Reviewed server operations. Private drafts and tokens stay in this view's memory only. */
window.createOperationsConsole = ({ node, request, icon, task, openDrawer, labels: t, root }) => {
    let generation = 0;
    const base = '/sis/operations-console/';
    const actionLabel = key => t[key] || t.unavailable;
    const button = (label, run, glyph = 'arrow-right') => node('button', {
        type: 'button', class: 'btn btn-outline-primary d-inline-flex align-items-center gap-2', onclick: event => task(run, event.currentTarget),
    }, icon(glyph), node('span', {}, label));
    const card = (...children) => node('div', { class: 'bg-white border rounded-3 p-3 p-lg-4 mb-3' }, ...children);
    function outcome(record) {
        const view = node('section', { 'aria-label': t.result_title, class: 'text-break' });
        view.append(node('h2', { class: 'h5' }, actionLabel(record.action)),
            node('p', { class: 'mb-2' }, record.reason),
            node('p', { role: 'status' }, `${t.status}: ${t[record.status === 'running' ? 'running_state' : record.status] || t.uncertain}`));
        const data = record.result;
        view.append(node('p', {}, data ? (t[data.status] || t.not_verified) : t.empty_result));
        if (data) {
            const facts = node('dl', { class: 'row g-2 mb-0' });
            for (const key of ['streams_completed', 'events_checked', 'inventory_rows_checked', 'receipts_checked', 'receipt_events_checked']) {
                if (Number.isSafeInteger(data[key]) && data[key] >= 0) facts.append(
                    node('dt', { class: 'col-8' }, t[key]), node('dd', { class: 'col-4 mb-0' }, String(data[key])));
            }
            view.append(facts);
        }
        return view;
    }
    function show(record) {
        const body = openDrawer(t.result_title, t.title);
        const view = outcome(record);
        body.append(button(t.back, () => { body.closest('.offcanvas') && bootstrap.Offcanvas.getInstance(body.closest('.offcanvas'))?.hide(); return load(); }, 'arrow-left'), card(view));
        const controls = node('div', { class: 'd-flex flex-wrap gap-2' });
        controls.append(button(t.refresh, async () => {
            const updated = await request(`${base}${encodeURIComponent(record.id)}/`);
            if (view.isConnected) show(updated);
        }, 'arrow-clockwise'));
        if (record.can_continue) controls.append(button(t.continue, () => {
            bootstrap.Offcanvas.getInstance(body.closest('.offcanvas'))?.hide();
            return load('', [], record.id);
        }, 'arrow-right'));
        body.append(controls);
    }
    async function load(after = '', stack = [], previous = null) {
        if (!root) return;
        const revision = ++generation;
        root.setAttribute('aria-busy', 'true');
        const controls = [...root.querySelectorAll('button, input, select, textarea')].map(control => [control, control.disabled]);
        for (const [control] of controls) control.disabled = true;
        let data;
        try {
            data = await request(`${base}${after ? `?after=${encodeURIComponent(after)}` : ''}`);
        } catch (error) {
            if (generation === revision) for (const [control, disabled] of controls) control.disabled = disabled;
            throw error;
        } finally {
            if (generation === revision) root.removeAttribute('aria-busy');
        }
        if (generation !== revision) return;
        root.replaceChildren();
        root.append(card(node('h2', { class: 'h5' }, `${t.maintenance}: ${t[data.maintenance] || t.unavailable}`),
            node('p', { class: 'mb-0' }, t.scope)));
        const probeStatus = node('p', { role: 'status', class: 'mt-2 mb-0 text-break' });
        const probe = button(t.web_log_send, async () => {
            probeStatus.textContent = '';
            try {
                const result = await request(`${base}php-log/`, 'POST', {});
                if (generation !== revision || !probeStatus.isConnected) return;
                if (!result || result.delivery_confirmed !== false || result.records_changed !== false
                    || !['submitted', 'unavailable'].includes(result.status)
                    || !(result.reference === null || (typeof result.reference === 'string'
                        && /^[0-9a-f]{32}$/.test(result.reference)))
                    || (result.status === 'submitted' && result.reference === null)) {
                    probeStatus.textContent = t.web_log_unavailable;
                    return;
                }
                probeStatus.textContent = result.status === 'submitted' ? t.web_log_submitted : t.web_log_unavailable;
                if (result.reference) probeStatus.append(document.createTextNode(
                    ` ${t.web_log_reference}: ${result.reference}`
                ));
            } catch (error) {
                if (generation === revision && probeStatus.isConnected) {
                    probeStatus.textContent = t.web_log_unavailable;
                    throw error;
                }
            }
        }, 'activity');
        root.append(card(node('h2', { class: 'h5' }, t.web_log_title),
            node('p', {}, t.web_log_help), probe, probeStatus));
        const form = node('form', { style: 'max-width:52rem' });
        const fields = node('fieldset');
        const action = node('select', { id: 'operations-console-action', class: 'form-select', required: true });
        for (const key of ['maintenance_down', 'maintenance_up', 'history_verify', 'documents_verify']) action.append(node('option', { value: key }, t[key]));
        if (previous) action.value = 'history_verify';
        const reason = node('textarea', { class: 'form-control', required: true, maxlength: 500, rows: 3 });
        const retry = node('input', { type: 'number', class: 'form-control', value: '300', min: 30, max: 3600, step: 1, required: true });
        const retryGroup = node('div', { class: 'mb-3', style: 'max-width:20rem' }, node('label', { class: 'form-label d-block' }, t.retry, retry));
        fields.append(node('div', { class: 'mb-3' }, node('label', { for: 'operations-console-action', class: 'form-label d-block' }, t.action), action),
            retryGroup, node('div', { class: 'mb-3' }, node('label', { class: 'form-label d-block' }, t.reason, reason)),
            node('p', { class: 'form-text' }, t.reason_help), node('p', { class: 'form-text' }, t.bounds));
        const continuationHelp = previous ? node('p', { class: 'alert alert-info' }, t.continuation) : null;
        if (continuationHelp) fields.append(continuationHelp);
        const review = node('button', { type: 'submit', class: 'btn btn-primary d-inline-flex align-items-center gap-2' }, icon('clipboard-check'), node('span', {}, t.review));
        fields.append(review);
        form.append(fields);
        const preview = node('section', { 'aria-label': t.reviewed, class: 'mt-3' });
        const status = node('p', { role: 'status', 'aria-live': 'polite', class: 'mt-3 text-break', tabindex: '-1' });
        let token = null, busy = false;
        function changed() {
            token = null;
            preview.replaceChildren();
            retryGroup.hidden = action.value !== 'maintenance_down';
            retry.disabled = retryGroup.hidden;
            if (action.value !== 'history_verify') previous = null;
            if (continuationHelp) continuationHelp.hidden = !previous;
        }
        changed();
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (busy || !form.reportValidity()) return;
            task(async () => {
                busy = true; fields.disabled = true;
                try {
                    const result = await request(`${base}review/`, 'POST', {
                        action: action.value, reason: reason.value, retry_after: action.value === 'maintenance_down' ? Number(retry.value) : 300,
                        ...(previous ? { previous } : {}),
                    });
                    if (generation !== revision) return;
                    token = result.review_token;
                    const acknowledgement = node('input', { type: 'checkbox', class: 'form-check-input me-2' });
                    const confirm = node('button', { type: 'button', class: 'btn btn-primary d-inline-flex align-items-center gap-2', disabled: true }, icon('play-circle'), node('span', {}, t.confirm));
                    acknowledgement.addEventListener('change', () => { confirm.disabled = !acknowledgement.checked; });
                    confirm.addEventListener('click', () => task(async () => {
                        if (!token || busy || !acknowledgement.checked) return;
                        busy = true; fields.disabled = true; confirm.disabled = true; acknowledgement.disabled = true;
                        status.textContent = t.running; status.focus();
                        try {
                            const receipt = await request(`${base}execute/`, 'POST', { review_token: token });
                            token = null;
                            if (generation !== revision) return;
                            preview.replaceChildren(card(outcome(receipt)));
                            if (receipt.can_continue) preview.append(button(t.continue, () => load('', [], receipt.id)));
                            preview.append(button(t.refresh, () => load(), 'arrow-clockwise'));
                            status.textContent = t[receipt.status] || t.uncertain;
                        } catch (error) {
                            token = null;
                            if (generation === revision) {
                                status.textContent = t.uncertain;
                                preview.replaceChildren(button(t.refresh, () => load(), 'arrow-clockwise'));
                            }
                            throw error;
                        } finally {
                            if (generation === revision) { fields.disabled = false; busy = false; }
                        }
                    }, confirm));
                    preview.replaceChildren(card(node('h2', { class: 'h5' }, t.reviewed), node('p', {}, actionLabel(result.action)),
                        node('p', { class: 'text-break' }, result.reason),
                        ...(result.continuation ? [node('p', { class: 'alert alert-info' }, t.continuation)] : []),
                        ...(result.action === 'maintenance_down' ? [node('p', {}, `${t.retry}: ${result.retry_after}`)] : []),
                        node('label', { class: 'd-block mb-3' }, acknowledgement, t.attest), confirm));
                    status.textContent = '';
                    acknowledgement.focus();
                } finally {
                    if (generation === revision) { fields.disabled = false; busy = false; }
                }
            }, review);
        });
        if (!data.runner_ready) {
            fields.disabled = true;
            root.append(node('p', { role: 'status', class: 'alert alert-warning' }, t.runner_missing));
        }
        root.append(card(form, preview, status));
        const history = node('section', { 'aria-label': t.recent });
        history.append(node('div', { class: 'd-flex flex-wrap align-items-center gap-2 mb-3' }, node('h2', { class: 'h5 mb-0' }, t.recent), button(t.refresh, () => load(after, stack), 'arrow-clockwise')));
        if (!data.items.length) history.append(node('p', {}, t.empty));
        for (const item of data.items) {
            history.append(card(node('h3', { class: 'h6' }, actionLabel(item.action)),
                node('p', { class: 'text-break mb-2' }, item.reason),
                node('p', { class: 'form-text' }, `${t.status}: ${t[item.status === 'running' ? 'running_state' : item.status] || t.uncertain}`),
                node('p', { class: 'form-text' }, node('time', { datetime: new Date(item.created_at * 1000).toISOString() }, new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(item.created_at * 1000))),
                button(t.open, () => show(item), 'eye')));
        }
        const paging = node('div', { class: 'd-flex flex-wrap gap-2' });
        if (stack.length) paging.append(button(t.previous, () => load(stack.at(-1), stack.slice(0, -1)), 'arrow-left'));
        if (data.next_after) paging.append(button(t.next, () => load(data.next_after, [...stack, after])));
        history.append(paging); root.append(history);
    }
    return { load, leave: () => { generation++; root?.replaceChildren(); } };
};
