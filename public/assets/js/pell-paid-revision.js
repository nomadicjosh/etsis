/* Source-bound revised targets. Original money and the pending cash/federal clearance stay separate. */
window.createPellPaidRevision = ui => {
    'use strict';
    const { node, request, openDrawer, labels: t } = ui;
    const base = '/sis/pell-awards/paid-revision/';
    const money = value => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(value / 100);
    const text = value => node('p', { class: 'text-break' }, String(value));
    const details = rows => node('dl', { class: 'text-break' }, ...rows.flatMap(([label, value]) => [
        node('dt', {}, label), node('dd', {}, String(value))]));
    const moneyKeys = ['previous_approved_minor', 'target_minor', 'gross_minor', 'reduced_minor', 'net_minor',
        'excess_local_net_minor', 'target_above_local_net_minor'];
    let root, student, year, back, context, pending, busy, navigation, refresh, epoch = 0, sequence = 0;
    const valid = (view, ticket) => view === root && view.isConnected && ticket === epoch;
    function message(value) {
        const status = root.querySelector('[data-paid-revision-status]');
        if (status) { status.textContent = value; if (value) status.focus(); }
    }
    async function work(run) {
        const view = root; if (!view?.isConnected || busy === view) return;
        busy = view; view.setAttribute('aria-busy', 'true'); view.querySelectorAll('button').forEach(b => { b.disabled = true; });
        try { await run(); }
        catch (error) {
            if (root !== view || !view.isConnected) return;
            if ([401, 403].includes(error.status)) { ++epoch; pending = context = null; frame(); message(t.denied); }
            else {
                message((error.fields || []).map(f => f.message).join(' ') || error.message || t.failure);
                for (const f of error.fields || []) {
                    const input = typeof f.field === 'string' ? view.querySelector(`[name="${CSS.escape(f.field)}"]`) : null;
                    if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby',
                        view.querySelector('[data-paid-revision-status]').id); }
                }
            }
        } finally {
            if (busy === view) busy = null;
            view.removeAttribute('aria-busy');
            if (view === root) view.querySelectorAll('button').forEach(b => { b.disabled = false; });
        }
    }
    const button = (label, run, primary = false) => node('button', { type: 'button',
        class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'} me-2 mb-2`, onclick: () => work(run) }, label);
    function frame() {
        root.replaceChildren(node('h3', { class: 'h5', tabindex: '-1' }, t.title), text(t.intro),
            node('p', { id: `paid-revision-status-${++sequence}`, 'data-paid-revision-status': '', role: 'status',
                'aria-live': 'polite', tabindex: '-1', class: 'text-break' }));
        navigation = button(t.back, back); root.append(navigation); root.querySelector('h3').focus();
    }
    function preview(p) {
        return node('section', { class: 'border rounded p-3 mb-3' }, details(moneyKeys.map(key => [t[key], money(p[key])])),
            ...p.periods.map(c => node('section', { class: 'border rounded p-3 my-3' },
                node('h4', { class: 'h6 text-break' }, `${c.program.title} · ${c.period.code}`),
                text(`${c.period.starts_on} – ${c.period.ends_on}`),
                details(moneyKeys.filter(key => key !== 'previous_approved_minor').map(key => [t[key], money(c[key])])))),
            text(t.pending));
    }
    async function load() {
        const view = root, ticket = ++epoch; pending = context = null; frame();
        const result = await request(`${base}context/?${new URLSearchParams({ student_id: student, year })}`);
        if (!valid(view, ticket)) return;
        context = result; root.append(preview(result.preview));
        if (result.current_revision) root.append(node('section', { class: 'border rounded p-3 mb-3' },
            node('h4', { class: 'h6' }, t.recorded), details([[t.effective_on, result.current_revision.effective_on],
                [t.target_minor, money(result.current_revision.preview.target_minor)]])));
        refresh = button(t.refresh, load); root.append(refresh);
        if (!result.revision_needed || result.version >= 64) { root.append(text(t.already_recorded)); return; }
        build();
    }
    function build() {
        const form = node('form'), review = node('div', { tabindex: '-1' }), flags = {};
        root.append(form, review);
        const field = (name, type, maximum) => {
            const id = `paid-revision-field-${++sequence}`;
            const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name, required: true,
                class: 'form-control', autocomplete: 'off', maxlength: String(maximum),
                ...(type === 'textarea' ? { rows: '3' } : { type }) });
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, t[name]), input));
            return input;
        };
        const effective = field('effective_on', 'date', 10); effective.max = context.reviewed_on;
        const reference = field('reference', 'text', 200), reason = field('reason', 'textarea', 1000);
        for (const [key, label] of Object.entries(t.flags)) {
            const id = `paid-revision-field-${++sequence}`, input = node('input', {
                id, name: key, type: 'checkbox', required: true, class: 'form-check-input' });
            flags[key] = input; form.append(node('div', { class: 'form-check mb-3' }, input,
                node('label', { for: id, class: 'form-check-label' }, label)));
        }
        form.append(node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.review));
        const draft = () => JSON.stringify([effective.value, reference.value, reason.value, Object.values(flags).map(f => f.checked)]);
        let lastDraft = draft();
        const invalidate = event => {
            if (event && draft() === lastDraft) return;
            ++epoch; pending = null; review.replaceChildren(); message('');
            if (!Object.values(flags).includes(event?.target)) Object.values(flags).forEach(f => { f.checked = false; });
            if (event?.target) { event.target.removeAttribute('aria-invalid'); event.target.removeAttribute('aria-describedby'); }
            lastDraft = draft();
        };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            work(async () => {
                const view = root, ticket = ++epoch;
                const input = { student_id: student, year, version: context.version, context_id: context.context_id,
                    source_token: context.source_token, effective_on: effective.value, reference: reference.value,
                    reason: reason.value, ...Object.fromEntries(Object.entries(flags).map(([key, f]) => [key, f.checked])) };
                const result = await request(`${base}review/`, 'POST', input);
                if (!valid(view, ticket) || !form.isConnected) {
                    if (view === root && view.isConnected && form.isConnected) message(t.changed);
                    return;
                }
                pending = { proposal: result.proposal, payload: { ...input, operation_id: result.operation_id,
                    review_token: result.review_token } };
                navigation.hidden = refresh.hidden = true; form.hidden = true; render();
            });
        });
        function edit() {
            navigation.hidden = refresh.hidden = false; form.hidden = false; invalidate();
            Object.values(flags).forEach(f => { f.checked = false; }); lastDraft = draft(); reference.focus();
        }
        function render() {
            const current = pending, p = current.proposal;
            const confirm = async () => {
                const view = root; if (pending !== current) return;
                try {
                    const receipt = await request(`${base}confirm/`, 'POST', current.payload);
                    if (root !== view || !view.isConnected || pending !== current) return;
                    ++epoch; pending = context = null; frame(); root.append(text(t.saved), details([[t.receipt, receipt.event_id]]));
                } catch (error) {
                    if (root === view && view.isConnected && pending === current && ![401, 403].includes(error.status)) {
                        current.uncertain = current.uncertain || !error.status || error.status >= 500;
                        if (current.uncertain) render(); else edit();
                    }
                    throw error;
                }
            };
            review.replaceChildren(node('h4', { class: 'h5' }, t.review), text(current.uncertain ? t.uncertain : t.confirm_help),
                details([[t.effective_on, p.effective_on], [t.reference, p.reference], [t.reason, p.reason]]),
                preview(p.preview), button(current.uncertain ? t.retry : t.confirm, confirm, true),
                ...current.uncertain ? [] : [button(t.edit, edit)]);
            review.focus();
        }
    }
    return { open: (selectedStudent, selectedYear, returnToAward) => {
        ++epoch; student = selectedStudent; year = selectedYear; back = returnToAward; pending = context = null;
        const host = openDrawer(t.title); root = node('div', { 'data-pell-paid-revision': '' }); host.append(root); return work(load);
    } };
};
