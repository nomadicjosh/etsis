window.createAttendanceBudgets = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = `${ui.staff ? '/sis' : '/portal/api'}/attendance-budgets/`;
    const keys = ['tuition', 'fees', 'books', 'housing', 'food', 'transportation', 'personal', 'dependent_care', 'disability', 'loan_fees', 'licensing'];
    let serial = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = s => node('p', { class: 'text-break mb-2' }, String(s));
    const card = (title, ...items) => node('section', { class: 'card bg-white border mb-3' }, node('div', { class: 'card-body text-break' },
        node('h3', { class: 'h6' }, title), ...items));
    const format = currency => new Intl.NumberFormat(undefined, { style: 'currency', currency });
    const factor = currency => 10 ** format(currency).resolvedOptions().maximumFractionDigits;
    const money = (minor, currency) => format(currency).format(minor / factor(currency));
    const allowed = p => ui.staff && ui.can(p);
    async function call(body, path = '', method = 'GET', data) {
        try { return await request(base + path, method, data); }
        catch (error) {
            if ([401, 403, 404].includes(error.status) && body.isConnected) body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
            throw error;
        }
    }
    function details(d) {
        const costs = node('dl', { class: 'row mb-2' });
        for (const key of keys) costs.append(node('dt', { class: 'col-7 fw-normal text-break' }, L[key]),
            node('dd', { class: 'col-5 text-end text-break' }, money(d.costs[key], d.currency)));
        return card(d.name, text(`${L.year}: ${d.year}–${String(d.year + 1).slice(-2)}`), text(`${L.term}: ${d.term.code}`),
            text(`${L.period}: ${d.term.starts_on} – ${d.term.ends_on}`), text(d.active ? L.active : L.inactive), costs,
            node('p', { class: 'fw-semibold' }, `${L.total}: ${money(keys.reduce((s, k) => s + d.costs[k], 0), d.currency)}`));
    }
    async function list(account = null, back = () => {}, after = null, choose = false, old = null) {
        const body = ui.open(account && !choose ? L.title : L.presets);
        body.append(button(choose ? (old ? L.back_budget : L.back_budgets) : account ? L.back_account : L.back_workspace, back, 'arrow-left'), text(L.help));
        const qs = new URLSearchParams();
        if (account) qs.set('account_id', account);
        if (after) qs.set('after', after);
        if (choose) qs.set('choices', '1');
        const r = await call(body, `?${qs}`);
        if (!body.isConnected) return;
        const again = () => list(account, back, after, choose, old);
        if (ui.staff && !choose) {
            if (!account && allowed('sis:aid:costs:manage')) body.append(button(L.create, () => edit(null, null, null, again), 'plus-circle'));
            if (account && allowed('sis:aid:costs:assign')) body.append(button(L.assign, () => list(account, again, null, true), 'calculator'));
        }
        if (!r.items.length) body.append(text(L.empty));
        for (const item of r.items) {
            const d = ui.staff ? item.definition : item.current;
            body.append(details(d), choose ? button(L.choose, () => edit(account, item, old, back), 'check2-circle') :
                button(L.view, () => show(item.id, again), 'eye'));
        }
        if (r.next_after) body.append(button(L.next, () => list(account, back, r.next_after, choose, old), 'chevron-right'));
    }
    async function show(id, back) {
        const body = ui.open(L.title); body.append(button(L.back_budgets, back, 'arrow-left'), text(L.help));
        const r = await call(body, `${encodeURIComponent(id)}/`);
        if (!body.isConnected) return;
        const d = ui.staff ? r.definition : r.current, again = () => show(id, back);
        body.append(details(d));
        if (ui.staff) {
            if (d.kind === 'preset' && allowed('sis:aid:costs:manage')) body.append(button(L.edit, () => edit(null, r, null, again), 'pencil-square'));
            if (d.kind === 'student' && allowed('sis:aid:costs:assign')) {
                body.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                    button(L.adjust, () => list(d.account_id, again, null, true, r), 'pencil-square')));
                if (d.active) body.append(button(L.withdraw, () => edit(d.account_id, null, r, again, true), 'x-circle'));
            }
            if (d.preset) body.append(card(L.source, text(`${d.preset.definition.name} · ${d.preset.version}`)),
                ...(d.adjustment_reference ? [text(d.adjustment_reference)] : []));
        }
        const history = node('details', { class: 'card card-body bg-white border mt-3' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const item of [...r.history].reverse()) {
            const entry = ui.staff ? item.definition : item;
            history.append(details(entry), text(`${item.version} · ${item.recorded_at}`));
            if (ui.staff) history.append(text(item.reason), ...(entry.adjustment_reference ? [text(entry.adjustment_reference)] : []));
        }
        body.append(history);
    }
    function field(form, label, value = '', type = 'text', required = true) {
        const id = `attendance-${++serial}`, input = node(type === 'textarea' ? 'textarea' : 'input', { id,
            class: 'form-control', required, ...(type === 'textarea' ? { rows: 3, maxLength: 1000 } : { type, maxLength: 120 }), value });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input)); return input;
    }
    async function edit(account, preset, old, back, withdraw = false) {
        const body = ui.open(withdraw ? L.withdraw : account ? L.adjust : L.create);
        body.append(button(account ? (old ? L.back_budget : L.back_budgets) : preset ? L.back_budget : L.back_standard, back, 'arrow-left'), text(L.help), text(account ? L.student_help : L.scope_help));
        const d = preset?.definition, saved = old?.definition;
        const form = node('form', { class: 'card card-body bg-white border mb-3', autocomplete: 'off' });
        let name, year, currency, term;
        if (!account) {
            name = field(form, L.name, d?.name || '');
            year = field(form, L.year, d?.year || '', 'number'); year.min = 1900; year.max = 9998;
            currency = field(form, L.currency, d?.currency || 'USD'); currency.maxLength = 3; currency.pattern = '[A-Z]{3}';
            if (d) { year.readOnly = true; currency.readOnly = true; term = { value: d.term.id }; form.append(text(`${L.term}: ${d.term.code}`)); }
            else {
                const id = `attendance-${++serial}`;
                term = node('select', { id, class: 'form-select', required: true }, node('option', { value: '' }, L.choose_term));
                form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.term), term));
                async function more(after = null) {
                    const r = await call(body, `terms/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
                    if (!body.isConnected) return;
                    for (const t of r.items) term.append(node('option', { value: t.id }, t.code));
                    if (r.next_after) { const next = button(L.next, async () => { await more(r.next_after); next.remove(); }); form.append(next); }
                }
                await more(); if (!body.isConnected) return;
            }
        } else {
            body.append(details(withdraw ? saved : d));
            currency = { value: (withdraw ? saved : d).currency };
        }
        const initial = saved?.costs || d?.costs || Object.fromEntries(keys.map(k => [k, 0]));
        const fields = {}, grid = node('div', { class: 'row g-3 mb-3' });
        for (const key of keys) {
            const cell = node('div', { class: 'col-12 col-md-6' });
            fields[key] = field(cell, L[key], String(initial[key] / factor(currency.value)));
            fields[key].inputMode = 'decimal'; fields[key].readOnly = withdraw;
            grid.append(cell);
        }
        form.append(grid, text(L.precision));
        let reference = null;
        if (account && !withdraw) { reference = field(form, L.reference, saved?.adjustment_reference || '', 'text', false); reference.maxLength = 100; form.append(text(L.reference_help)); }
        let active = null;
        if (!account) {
            const id = `attendance-${++serial}`;
            active = node('input', { id, type: 'checkbox', class: 'form-check-input', checked: d?.active ?? true });
            form.append(node('div', { class: 'form-check mb-3' }, active, node('label', { for: id, class: 'form-check-label' }, L.availability)));
        }
        if (withdraw) form.append(text(L.withdraw_help));
        const reason = field(form, L.reason, '', 'textarea'); form.append(text(L.no_tax));
        const preview = node('div', { 'aria-live': 'polite' }), submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
        form.append(submit); body.append(form, preview);
        let generation = 0, proof = null;
        const invalidate = () => { ++generation; proof = null; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        for (const input of Object.values(fields)) input.addEventListener('input', () => input.setCustomValidity(''));
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const at = generation, f = factor(currency.value), digits = Math.log10(f), costs = [];
                for (const key of keys) {
                    const v = fields[key].value.trim(), match = /^(\d+)(?:\.(\d+))?$/.exec(v);
                    const minor = match && (match[2]?.length || 0) <= digits ? Number(match[1]) * f + Number((match[2] || '').padEnd(digits, '0')) : NaN;
                    if (!Number.isSafeInteger(minor) || minor < 0 || minor > 99999999) { fields[key].setCustomValidity(L.invalid_amount); fields[key].reportValidity(); return; }
                    costs.push({ component: key, minor });
                }
                const input = { id: account ? old?.id || null : preset?.id || null, version: account ? old?.version || 0 : preset?.version || 0,
                    account_id: account, costs, reason: reason.value, active: account ? !withdraw : active.checked };
                if (account) Object.assign(input, { preset_id: withdraw ? saved.preset.id : preset.id,
                    adjustment_reference: withdraw ? saved.adjustment_reference : reference.value.trim() || null });
                else Object.assign(input, { name: name.value, year: Number(year.value), currency: currency.value, term_id: term.value });
                const r = await call(body, 'review/', 'POST', input);
                if (!body.isConnected || generation !== at) return;
                proof = { ...input, id: r.proposal.id, operation_id: r.operation_id, review_token: r.review_token };
                const confirm = button(L.confirm, async () => {
                    if (!proof) return;
                    try { const result = await call(body, 'confirm/', 'POST', proof); invalidate(); if (body.isConnected) await show(result.id, back); }
                    catch (error) { invalidate(); throw error; }
                }, 'check2-circle');
                preview.replaceChildren(details(r.proposal.definition), text(r.proposal.reason), confirm); confirm.focus();
            }, submit);
        });
    }
    return { list, show };
};
