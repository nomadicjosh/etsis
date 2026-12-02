/* Private records of actual G5 bank outcomes. No bank or federal transfer is initiated here. */
window.createPellReturnBank = ui => {
    'use strict';
    const { node, request, openDrawer, labels: t } = ui;
    const base = '/sis/pell-cash/return-bank/';
    const money = minor => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(minor / 100);
    const text = value => node('p', { class: 'text-break' }, String(value));
    const details = rows => node('dl', { class: 'text-break' }, ...rows.flatMap(([k, v]) => [node('dt', {}, k), node('dd', {}, String(v))]));
    let root, scope, back, context, pending, navigation, busy, epoch = 0, sequence = 0;
    const valid = (view, ticket) => root === view && view.isConnected && ticket === epoch;
    function message(value) {
        const status = root.querySelector('[data-return-bank-status]');
        status.textContent = value; if (value) status.focus();
    }
    async function work(run) {
        const view = root;
        if (!view?.isConnected || busy === view) return;
        busy = view; view.setAttribute('aria-busy', 'true');
        view.querySelectorAll('button').forEach(b => { b.disabled = true; });
        try { await run(); }
        catch (error) {
            if (view !== root || !view.isConnected) return;
            if ([401, 403].includes(error.status)) {
                ++epoch; context = pending = null; frame(); message(t.denied);
            } else message((error.fields || []).map(f => f.message).join(' ') || error.message || t.failure);
        } finally {
            if (busy === view) busy = null;
            view.removeAttribute('aria-busy');
            if (view === root) view.querySelectorAll('button').forEach(b => { b.disabled = false; });
        }
    }
    const button = (label, run, primary = false) => node('button', { type: 'button',
        class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'} me-2 mb-2`, onclick: () => work(run) }, label);
    function frame() {
        if (navigation?.isConnected) navigation.hidden = false;
        root.replaceChildren(node('h3', { class: 'h5', tabindex: '-1' }, t.kinds[scope.kind]), text(t.intro),
            node('p', { id: `return-bank-status-${++sequence}`, 'data-return-bank-status': '', role: 'status',
                'aria-live': 'polite', tabindex: '-1', class: 'text-break' }));
        navigation = button(t.back, back); root.append(navigation); root.querySelector('h3').focus();
    }
    function field(parent, label, type = 'text', attrs = {}) {
        const id = `return-bank-${++sequence}`, input = node(type === 'textarea' ? 'textarea' : 'input', {
            ...(type === 'textarea' ? { rows: '3' } : { type }), class: 'form-control', id,
            required: true, autocomplete: 'off', ...attrs });
        parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    function select(parent, label, choices) {
        const id = `return-bank-${++sequence}`, input = node('select', { class: 'form-select', id, required: true },
            node('option', { value: '' }, t.choose), ...choices.map(([value, label]) => node('option', { value }, label)));
        parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    function amount(parent, label, max, optional = false) {
        const input = field(parent, label, 'text', { inputmode: 'decimal', maxlength: '12',
            pattern: '(0|[1-9][0-9]{0,7})(\\.[0-9]{1,2})?' });
        if (optional) input.value = '0';
        input.dataset.maximum = max; return input;
    }
    function minor(input, positive = false) {
        const raw = input.value;
        const [whole, cents = ''] = raw.split('.'), value = Number(whole) * 100 + Number(cents.padEnd(2, '0'));
        if (!/^(0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/.test(raw) || !Number.isSafeInteger(value) ||
            value > Number(input.dataset.maximum) || value < (positive ? 1 : 0)) {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', root.querySelector('[data-return-bank-status]').id);
            throw new Error(t.amount_invalid);
        }
        return value;
    }
    async function load() {
        const view = root, ticket = ++epoch; pending = context = null; frame();
        const query = new URLSearchParams({ student_id: scope.student, year: scope.year, payment_id: scope.payment_id,
            return_id: scope.return_id, kind: scope.kind, ...(scope.attempt_id ? { attempt_id: scope.attempt_id } : {}) });
        const result = await request(`${base}context/?${query}`);
        if (!valid(view, ticket)) return;
        context = result;
        root.append(details([[t.original_timezone, context.original_timezone], [t.deadline, context.return_due_on],
            [t.grant, context.grant_reference], ...context.posted_on ? [[t.posted_on, context.posted_on], [t.timezone, context.timezone]] : []]));
        build();
    }
    function build() {
        const form = node('form'), review = node('div', { tabindex: '-1' }); root.append(form, review);
        const financial = ['return_bank_recovered', 'return_bank_retry'].includes(scope.kind);
        const retry = scope.kind === 'return_bank_retry', flags = {}, rows = [];
        const on = field(form, t.on, 'date', { max: context.today });
        const reference = field(form, t.reference, 'text', { maxlength: '200' }); form.append(text(t.reference_help));
        let total, asset, method, evidence, transfer;
        if (financial) {
            form.append(text(t.money_help));
            total = amount(form, t.amount, Math.min(context.available_minor, 99999999));
            asset = select(form, t.asset, context.assets.items.map(a => [a.id, `${a.code} · ${a.title}`]));
            let after = context.assets.next_after;
            const more = button(t.more_assets, async () => {
                if (!after) return;
                const view = root, ticket = epoch, query = new URLSearchParams({ student_id: scope.student, year: scope.year, after });
                const result = await request(`/sis/pell-cash/assets/?${query}`);
                if (!valid(view, ticket) || !form.isConnected) return;
                for (const a of result.items) if (![...asset.options].some(o => o.value === a.id)) asset.append(node('option', { value: a.id }, `${a.code} · ${a.title}`));
                after = result.next_after; more.hidden = !after;
            }); more.hidden = !after; form.append(more);
            if (!context.assets.items.length) form.append(text(t.no_assets));
            if (!retry) method = select(form, t.method, Object.entries(t.methods));
            if (retry) transfer = field(form, t.transfer, 'text', { maxlength: '200' });
            evidence = field(form, t.evidence, 'text', { maxlength: '200' });
            form.append(text(t.allocations_help));
            for (const c of context.choices) {
                const group = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width:0' },
                    node('legend', { class: 'float-none w-auto h6 text-break' }, t.credit));
                group.append(details([[t.credit, c.credit_id], [t.liability, `${c.counterpart.code} · ${c.counterpart.title}`],
                    [t.available, money(c.available_minor)], ...retry ? [[t.recovery, c.recovery_id], [t.recovered_on, c.on]] : []]));
                rows.push({ c, input: amount(group, t.allocate, c.available_minor, true) }); form.append(group);
            }
        }
        const reason = field(form, t.reason, 'textarea', { maxlength: '1000' });
        for (const [key, label] of Object.entries(t.flags[scope.kind])) {
            const id = `return-bank-${++sequence}`, input = node('input', { id, type: 'checkbox', class: 'form-check-input', required: true });
            flags[key] = input;
            form.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' }, label)));
        }
        form.append(node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.review));
        function invalidate(event) {
            ++epoch; pending = null; review.replaceChildren(); message('');
            if (!Object.values(flags).includes(event?.target)) Object.values(flags).forEach(f => { f.checked = false; });
        }
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            work(async () => {
                const view = root, ticket = ++epoch;
                const payload = { student_id: scope.student, year: scope.year, payment_id: scope.payment_id,
                    return_id: scope.return_id, attempt_id: scope.attempt_id, kind: scope.kind,
                    version: context.version, account_version: context.account_version, award_version: context.award_version,
                    on: on.value, reference: reference.value, reason: reason.value,
                    qualifications: Object.fromEntries(Object.entries(flags).map(([key, f]) => [key, f.checked])) };
                if (financial) Object.assign(payload, { amount_minor: minor(total, true), asset_id: asset.value,
                    requirements_reference: evidence.value, allocations: rows.map(({ c, input }) => ({ credit_id: c.credit_id,
                        amount_minor: minor(input), ...retry ? { recovery_id: c.recovery_id } : {} })).filter(r => r.amount_minor > 0),
                    ...retry ? { transfer_reference: transfer.value } : { method: method.value } });
                if (financial && payload.allocations.reduce((sum, r) => sum + r.amount_minor, 0) !== payload.amount_minor) throw new Error(t.allocation_invalid);
                const result = await request(`${base}review/`, 'POST', payload);
                if (!valid(view, ticket) || !form.isConnected) return;
                pending = { payload: { ...payload, operation_id: result.operation_id, review_token: result.review_token }, action: result.proposal.action };
                navigation.hidden = true; form.hidden = true; render();
            });
        });
        function edit() {
            navigation.hidden = false; form.hidden = false; invalidate(); on.focus();
        }
        function render() {
            const current = pending, a = current.action;
            const confirm = async () => {
                if (pending !== current) return;
                const view = root;
                try {
                    const receipt = await request(`${base}confirm/`, 'POST', current.payload);
                    if (view !== root || !view.isConnected || pending !== current) return;
                    ++epoch; pending = context = null; frame(); root.append(text(t.saved), details([[t.receipt, receipt.event_id]]), button(t.back, back));
                } catch (error) {
                    if (view === root && view.isConnected && pending === current && ![401, 403].includes(error.status)) {
                        current.uncertain = current.uncertain || !error.status || error.status >= 500;
                        if (current.uncertain) render(); else edit();
                    }
                    throw error;
                }
            };
            review.replaceChildren(node('h4', { class: 'h5' }, t.review), text(current.uncertain ? t.uncertain : t.confirm_help),
                details([[t.on, a.on], [t.reference, a.reference], [t.reason, current.payload.reason],
                    ...financial ? [[t.amount, money(a.amount_minor)], [t.asset, `${a.asset.code} · ${a.asset.title}`],
                        [t.posted_on, a.posted_on], [t.evidence, a.requirements_reference],
                        ...retry ? [[t.transfer, a.transfer_reference], [t.grant, a.grant_reference], [t.deadline, a.return_due_on], [t.timing, t.timeliness[a.timeliness]]]
                            : [[t.method, t.methods[a.method]]]] : []]),
                ...financial ? a.allocations.map(r => details([[t.credit, r.credit_id], [t.allocate, money(r.amount_minor)],
                    [t.liability, `${r.counterpart.code} · ${r.counterpart.title}`], ...retry ? [[t.recovery, r.recovery_id]] : []])) : [],
                button(current.uncertain ? t.retry : t.confirm, confirm, true), ...current.uncertain ? [] : [button(t.edit, edit)]);
            review.focus();
        }
    }
    return { open: (selection, returnToPayments) => {
        ++epoch; scope = { ...selection }; back = returnToPayments; pending = context = null;
        const host = openDrawer(t.kinds[scope.kind]); root = node('div', { 'data-pell-return-bank': '' }); host.append(root);
        return work(load);
    } };
};
