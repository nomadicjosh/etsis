/* Private original-return reconciliation. Accepted federal records and bank settlement remain distinct. */
window.createPellReturnCod = ui => {
    'use strict';
    const { node, request, openDrawer, labels: t } = ui;
    const base = '/sis/pell-cash/return-cod/';
    const money = n => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(n / 100);
    const text = value => node('p', { class: 'text-break' }, String(value));
    const details = rows => node('dl', { class: 'text-break' }, ...rows.flatMap(([k, v]) => [node('dt', {}, k), node('dd', {}, String(v))]));
    let root, scope, back, context, pending, busy, navigation, epoch = 0, sequence = 0;
    const valid = (view, ticket) => root === view && view.isConnected && ticket === epoch;
    function message(value) {
        const status = root.querySelector('[data-return-cod-status]'); status.textContent = value; if (value) status.focus();
    }
    async function work(run) {
        const view = root; if (!view?.isConnected || busy === view) return;
        busy = view; view.setAttribute('aria-busy', 'true'); view.querySelectorAll('button').forEach(b => { b.disabled = true; });
        try { await run(); }
        catch (error) {
            if (view !== root || !view.isConnected) return;
            if ([401, 403].includes(error.status)) { ++epoch; context = pending = null; frame(); message(t.denied); }
            else message((error.fields || []).map(f => f.message).join(' ') || error.message || t.failure);
        } finally {
            if (busy === view) busy = null; view.removeAttribute('aria-busy');
            if (view === root) view.querySelectorAll('button').forEach(b => { b.disabled = false; });
        }
    }
    const button = (label, run, primary = false) => node('button', { type: 'button',
        class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'} me-2 mb-2`, onclick: () => work(run) }, label);
    function frame() {
        root.replaceChildren(node('h3', { class: 'h5', tabindex: '-1' }, t.title), text(t.intro),
            node('p', { id: `return-cod-status-${++sequence}`, 'data-return-cod-status': '', role: 'status',
                'aria-live': 'polite', tabindex: '-1', class: 'text-break' }));
        navigation = button(t.back, back); root.append(navigation); root.querySelector('h3').focus();
    }
    function group(g) {
        return node('section', { class: 'border rounded p-3 mb-3' }, details([
            [t.source_kind, t.source_kinds[g.source_kind]], [t.file_id, g.file_id], [t.number, g.number], [t.sequence, g.sequence], [t.disbursed_on, g.disbursed_on],
            ...['gross_minor', 'reduced_minor', 'amount_minor', 'return_minor'].map(key => [t[key], money(g[key])]),
            [t.credit_ids, g.credit_ids.join(', ')]
        ]));
    }
    function field(parent, label, multiline = false) {
        const id = `return-cod-${++sequence}`, input = node(multiline ? 'textarea' : 'input', {
            id, class: 'form-control', required: true, autocomplete: 'off', maxlength: multiline ? '1000' : '200',
            ...(multiline ? { rows: '3' } : { type: 'text' })
        });
        parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    async function load() {
        const view = root, ticket = ++epoch; pending = context = null; frame();
        const query = new URLSearchParams({ student_id: scope.student, year: scope.year, payment_id: scope.payment_id, return_id: scope.return_id });
        const result = await request(`${base}context/?${query}`); if (!valid(view, ticket)) return; context = result;
        root.append(details([[t.original_on, result.original_on], [t.original_amount, money(result.original_amount_minor)],
            [t.deadline, result.return_due_on], [t.on, result.on], [t.timezone, result.timezone],
            [t.bank_settled, money(result.bank.settled_minor)]]), text(t.bank_pending));
        if (result.current === true) { root.append(text(t.already_current)); return; }
        if (!result.choices.length) { root.append(text(t.no_choices)); return; }
        build();
    }
    function build() {
        const form = node('form'), review = node('div', { tabindex: '-1' }), reports = [], flags = {};
        root.append(form, review);
        const choices = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width:0' },
            node('legend', { class: 'float-none w-auto h6 text-break' }, t.choices), text(t.choices_help));
        form.append(choices);
        for (const g of context.choices) {
            const id = `return-cod-${++sequence}`, input = node('input', { id, type: 'checkbox', class: 'form-check-input' });
            reports.push({ id: g.file_id, input }); const card = group(g);
            card.prepend(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' },
                `${t.select_report}: ${t.number} ${g.number} · ${t.sequence} ${g.sequence}`))); choices.append(card);
        }
        const reference = field(form, t.reference), reason = field(form, t.reason, true);
        for (const [key, label] of Object.entries(t.flags)) {
            const id = `return-cod-${++sequence}`, input = node('input', { id, type: 'checkbox', required: true, class: 'form-check-input' });
            flags[key] = input;
            form.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' }, label)));
        }
        form.append(node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.review));
        const draftState = () => JSON.stringify([reports.map(r => r.input.checked), reference.value, reason.value,
            Object.values(flags).map(f => f.checked)]);
        let lastDraft = draftState();
        function invalidate(event) {
            if (event && draftState() === lastDraft) return;
            ++epoch; pending = null; review.replaceChildren(); message('');
            if (!Object.values(flags).includes(event?.target)) Object.values(flags).forEach(f => { f.checked = false; });
            lastDraft = draftState();
        }
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            work(async () => {
                const reportIds = reports.filter(r => r.input.checked).map(r => r.id);
                if (!reportIds.length) { choices.setAttribute('aria-describedby', root.querySelector('[data-return-cod-status]').id); throw new Error(t.selection_required); }
                const view = root, ticket = ++epoch;
                const payload = { student_id: scope.student, year: scope.year, payment_id: scope.payment_id, return_id: scope.return_id,
                    version: context.version, account_version: context.account_version, award_version: context.award_version,
                    report_ids: reportIds, reference: reference.value, reason: reason.value,
                    qualifications: Object.fromEntries(Object.entries(flags).map(([key, f]) => [key, f.checked])) };
                const result = await request(`${base}review/`, 'POST', payload);
                if (!valid(view, ticket) || !form.isConnected) {
                    if (root === view && view.isConnected && form.isConnected) message(t.changed);
                    return;
                }
                pending = { payload: { ...payload, operation_id: result.operation_id, review_token: result.review_token }, proposal: result.proposal };
                navigation.hidden = true; form.hidden = true; render();
            });
        });
        function edit() { navigation.hidden = false; form.hidden = false; invalidate(); reference.focus(); }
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
                details([[t.on, p.on], [t.timezone, p.timezone], [t.reference, p.reference], [t.reason, p.reason]]), ...p.groups.map(group),
                button(current.uncertain ? t.retry : t.confirm, confirm, true), ...current.uncertain ? [] : [button(t.edit, edit)]);
            review.focus();
        }
    }
    return { open: (selection, returnToPayments) => {
        ++epoch; scope = { ...selection }; back = returnToPayments; pending = context = null;
        const host = openDrawer(t.title); root = node('div', { 'data-pell-return-cod': '' }); host.append(root); return work(load);
    } };
};
