window.createInstitutionalAid = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui;
    const base = `${ui.staff ? '/sis' : '/portal/api'}/aid/`;
    let serial = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = value => node('p', { class: 'form-text text-break' }, value);
    const actions = (...items) => node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, ...items);
    const card = (title, ...items) => node('section', { class: 'card bg-white border mb-3' }, node('div', { class: 'card-body text-break' },
        node('h3', { class: 'h6' }, title), ...items));
    const money = (minor, currency) => {
        const f = new Intl.NumberFormat(undefined, { style: 'currency', currency });
        return f.format(minor / 10 ** f.resolvedOptions().maximumFractionDigits);
    };
    const allowed = duty => ui.staff && ui.can(duty);
    async function call(body, path, method = 'GET', data) {
        try { return await request(base + path, method, data); }
        catch (error) {
            if ([401, 403, 404].includes(error.status) && body.isConnected) {
                body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
            }
            throw error;
        }
    }
    function field(form, name, label, value = '', type = 'text') {
        const id = `aid-field-${++serial}`;
        const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name, required: true, class: 'form-control', value,
            ...(type === 'textarea' ? { rows: 4, maxLength: 2000 } : { type, maxLength: 191 }) });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    function check(form, name, label, checked = false, required = false) {
        const id = `aid-check-${++serial}`, input = node('input', { id, name, type: 'checkbox', class: 'form-check-input', checked, required });
        form.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' }, label)));
        return input;
    }
    function details(d) {
        if (d.source === 'institutional_grant') return card(d.name, text(d.currency), text(`${L.liability}: ${d.liability.code} · ${d.liability.title}`),
            text(d.verify_enrollment ? L.enrollment_required : L.enrollment_optional), text(d.active ? L.active : L.inactive));
        const lines = d.lines.map(line => card(line.fund?.name || line.name, text(money(line.minor, d.currency)),
            ...(line.fund ? [text(`${L.liability}: ${line.fund.liability.code} · ${line.fund.liability.title}`)] : [])));
        return card(d.title, text(L[d.status]), node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, d.terms),
            text(`${L.deadline}: ${d.deadline}`), text(`${L.available_on}: ${d.available_on}`), ...lines,
            node('p', { class: 'fw-semibold' }, `${L.total}: ${money(d.total_minor, d.currency)}`));
    }
    function reviewed(body, form, send, done) {
        let generation = 0, proof = null;
        const preview = node('div', { 'aria-live': 'polite' }), submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
        const invalidate = () => { ++generation; proof = null; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.append(submit); body.append(form, preview);
        form.addEventListener('submit', e => { e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const at = generation, r = await send();
                if (!body.isConnected || generation !== at) return;
                proof = r.review_token;
                const confirm = button(L.confirm, async () => {
                    if (!proof) return;
                    const token = proof;
                    try {
                        const saved = await call(body, 'confirm/', 'POST', { review_token: token });
                        invalidate(); if (body.isConnected) await done(saved);
                    } catch (error) { invalidate(); throw error; }
                }, 'check2-circle');
                confirm.classList.add('btn-primary'); confirm.classList.remove('btn-outline-primary');
                preview.replaceChildren(details(r.definition));
                if (r.basis?.sources?.accounting) {
                    const before = r.basis.balance_minor, delta = r.definition.status === 'disbursed' ? -1 : 1;
                    preview.append(card(L.effects, text(`${L.posted_on}: ${r.basis.sources.accounting.posted_on}`),
                        text(`${L.balance_before}: ${money(before, r.definition.currency)}`),
                        text(`${L.balance_after}: ${money(before + delta * r.definition.total_minor, r.definition.currency)}`),
                        text(r.definition.status === 'disbursed' ? L.disburse_effect : L.return_effect)));
                }
                preview.append(confirm); confirm.focus();
            }, submit);
        });
    }
    async function list(account, back, after = null) {
        const body = ui.open(L.title);
        body.append(button(L.back_account, back, 'arrow-left'), text(L.intro));
        const nav = actions(); body.append(nav);
        if (allowed('sis:aid:award')) nav.append(button(L.offer, () => offer(account, () => list(account, back, after)), 'gift'));
        if (ui.staff) nav.append(button(L.funds, () => funds(() => list(account, back, after)), 'bank'));
        const r = await call(body, `accounts/${encodeURIComponent(account)}/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        body.append(node('p', { class: 'fw-semibold text-break' }, r.term_code));
        for (const row of r.items) body.append(card(row.definition.title, text(L[row.definition.status]),
            text(money(row.definition.total_minor, row.definition.currency)), button(L.view, () => show(row.id,
                () => list(account, back, after)), 'journal-check')));
        if (!r.items.length) body.append(text(L.empty));
        if (r.next_after) body.append(button(L.more, () => list(account, back, r.next_after), 'chevron-right'));
    }
    async function funds(back, after = null) {
        const body = ui.open(L.funds); body.append(button(L.back, back, 'arrow-left'), text(L.fund_help));
        if (allowed('sis:aid:manage') && allowed('sis:finance:ledger')) body.append(button(L.new_fund, () => fundForm(null, () => funds(back)), 'plus-lg'));
        const r = await call(body, `funds/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        for (const row of r.items) {
            const panel = details(row.definition);
            if (allowed('sis:aid:manage') && allowed('sis:finance:ledger')) panel.append(node('div', { class: 'card-footer bg-white' },
                button(L.edit_fund, () => fundForm(row, () => funds(back, after)), 'pencil')));
            body.append(panel);
        }
        if (!r.items.length) body.append(text(L.no_funds));
        if (r.next_after) body.append(button(L.more, () => funds(back, r.next_after), 'chevron-right'));
    }
    async function fundForm(row, back) {
        const d = row?.definition, body = ui.open(d ? L.edit_fund : L.new_fund), form = node('form', { class: 'card card-body bg-white border' });
        body.append(button(L.back_funds, back, 'arrow-left'), text(L.fund_help));
        const name = field(form, 'name', L.name, d?.name || '');
        const currency = field(form, 'currency', L.currency, d?.currency || 'USD'); currency.pattern = '[A-Z]{3}'; currency.maxLength = 3;
        if (d) currency.readOnly = true;
        const id = `aid-liability-${++serial}`, liability = node('select', { id, name: 'liability_id', class: 'form-select', required: true },
            node('option', { value: '' }, L.choose));
        const choices = node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.liability), liability);
        let after = null, chosenCurrency = null;
        const load = button(L.load_liabilities, async () => {
            if (!currency.reportValidity()) return;
            const selectedCurrency = currency.value;
            if (selectedCurrency !== chosenCurrency) { after = null; liability.replaceChildren(node('option', { value: '' }, L.choose)); }
            const r = await call(body, `chart/?currency=${encodeURIComponent(selectedCurrency)}${after ? `&after=${encodeURIComponent(after)}` : ''}`);
            if (!body.isConnected || currency.value !== selectedCurrency) return;
            chosenCurrency = selectedCurrency;
            for (const a of r.items) if (![...liability.options].some(o => o.value === a.id)) liability.append(node('option', { value: a.id }, `${a.code} · ${a.title}`));
            after = r.next_after; load.textContent = after ? L.more : L.load_liabilities;
            if (d) liability.value = d.liability.id;
            form.dispatchEvent(new Event('change'));
        }, 'arrow-clockwise');
        currency.addEventListener('input', () => { chosenCurrency = null; after = null; liability.replaceChildren(node('option', { value: '' }, L.choose)); });
        if (d) liability.append(node('option', { value: d.liability.id, selected: true }, `${d.liability.code} · ${d.liability.title}`));
        choices.append(load); form.append(choices);
        const enrolled = check(form, 'verify_enrollment', L.enrollment_required, d?.verify_enrollment ?? true);
        const active = check(form, 'active', L.active, d?.active ?? true);
        const reason = field(form, 'reason', L.reason, '', 'textarea');
        reviewed(body, form, () => call(body, 'funds/review/', 'POST', { id: row?.id || null, version: row?.version || 0,
            name: name.value, currency: currency.value, liability_id: liability.value, verify_enrollment: enrolled.checked,
            active: active.checked, reason: reason.value }), back);
    }
    function minor(input, currency) {
        const exponent = new Intl.NumberFormat(undefined, { style: 'currency', currency }).resolvedOptions().maximumFractionDigits;
        const match = /^([0-9]+)(?:\.([0-9]+))?$/.exec(input.value.trim());
        const digits = match?.[2] || '';
        if (!match || digits.length > exponent) { input.setCustomValidity(L.invalid_amount); input.reportValidity(); return null; }
        const value = BigInt(match[1]) * 10n ** BigInt(exponent) + BigInt(digits.padEnd(exponent, '0') || '0');
        if (value < 1n || value > 2000000000n) { input.setCustomValidity(L.invalid_amount); input.reportValidity(); return null; }
        input.setCustomValidity(''); return Number(value);
    }
    async function offer(account, back) {
        const body = ui.open(L.offer), form = node('form', { class: 'card card-body bg-white border' });
        body.append(button(L.back, back, 'arrow-left'), text(L.offer_help));
        const scope = await call(body, `accounts/${encodeURIComponent(account)}/`);
        if (!body.isConnected) return;
        const title = field(form, 'title', L.package_title);
        const terms = field(form, 'terms', L.terms, '', 'textarea');
        const deadline = field(form, 'deadline', L.deadline, '', 'date');
        const available = field(form, 'available_on', L.available_on, '', 'date');
        const awardRows = node('div'), choices = []; let after = null;
        const load = button(L.load_funds, async () => {
            const r = await call(body, `funds/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
            if (!body.isConnected) return;
            for (const row of r.items) if (row.definition.active && row.definition.currency === scope.currency && !choices.some(c => c.id === row.id)) choices.push(row);
            for (const select of awardRows.querySelectorAll('select')) {
                for (const row of choices) if (![...select.options].some(o => o.value === row.id)) select.append(node('option', { value: row.id }, row.definition.name));
            }
            after = r.next_after; load.hidden = !after;
            form.dispatchEvent(new Event('change'));
        }, 'chevron-down');
        function addLine() {
            if (awardRows.children.length >= 10) return;
            const row = node('fieldset', { class: 'border rounded p-3 bg-white mb-3' }, node('legend', { class: 'float-none w-auto fs-6 px-2' }, L.award));
            const id = `aid-award-${++serial}`, select = node('select', { id, class: 'form-select', required: true }, node('option', { value: '' }, L.choose),
                ...choices.map(c => node('option', { value: c.id }, c.definition.name)));
            row.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.fund), select));
            const amount = field(row, 'amount', `${L.amount} (${scope.currency})`); amount.inputMode = 'decimal'; amount.maxLength = 14;
            amount.addEventListener('input', () => amount.setCustomValidity(''));
            row.append(button(L.remove_award, () => { row.remove(); form.dispatchEvent(new Event('change')); }, 'dash-circle'));
            awardRows.append(row); form.dispatchEvent(new Event('change'));
        }
        form.append(awardRows, actions(button(L.add_award, addLine, 'plus-lg'), load)); addLine();
        const reason = field(form, 'reason', L.reason, '', 'textarea');
        reviewed(body, form, () => {
            const lines = [...awardRows.children].map(row => ({ fund_id: row.querySelector('select').value,
                minor: minor(row.querySelector('input'), scope.currency) }));
            if (lines.some(line => line.minor === null) || !lines.length) throw new Error(L.invalid_amount);
            return call(body, `accounts/${encodeURIComponent(account)}/offer/`, 'POST', { title: title.value, terms: terms.value,
                deadline: deadline.value, available_on: available.value, lines, reason: reason.value });
        }, saved => show(saved.id, back));
        load.click();
    }
    async function show(id, back, backLabel = L.back_packages) {
        const body = ui.open(L.view); body.append(button(backLabel, back, 'arrow-left'));
        const r = await call(body, `packages/${encodeURIComponent(id)}/`); if (!body.isConnected) return;
        body.append(text(r.term_code), details(r.definition));
        const nav = actions(); body.append(nav);
        if (!ui.staff && r.definition.status === 'offered') {
            nav.append(button(L.accept, () => action(r, 'accept', back, backLabel), 'check2-circle'), button(L.decline, () => action(r, 'decline', back, backLabel), 'x-circle'));
        }
        if (allowed('sis:aid:award') && ['offered', 'accepted'].includes(r.definition.status)) nav.append(button(L.cancel,
            () => action(r, 'cancel', back, backLabel), 'x-circle'));
        if (allowed('sis:aid:disburse') && allowed('sis:finance:post') && allowed('sis:finance:ledger')) {
            if (r.definition.status === 'accepted') nav.append(button(L.disburse, () => action(r, 'disburse', back, backLabel), 'cash-coin'));
            if (r.definition.status === 'disbursed') nav.append(button(L.return, () => action(r, 'return', back, backLabel), 'arrow-counterclockwise'));
        }
        const history = card(L.history);
        for (const h of r.history) history.lastElementChild.append(node('p', { class: 'text-break mb-2' },
            `${h.version} · ${L[h.status]} · ${h.recorded_on}${h.reason ? ` · ${h.reason}` : ''}`));
        body.append(history);
    }
    async function action(r, kind, back, backLabel = L.back_packages) {
        const body = ui.open(L[kind]), form = node('form', { class: 'card card-body bg-white border' });
        body.append(button(L.back_record, () => show(r.id, back, backLabel), 'arrow-left'), details(r.definition),
            text(L[`${kind}_help`]));
        const reason = ui.staff ? field(form, 'reason', L.reason, '', 'textarea') : null;
        const reference = kind === 'disburse' ? field(form, 'reference', L.reference) : null;
        if (reference) reference.maxLength = 120;
        const eligible = kind === 'disburse' ? check(form, 'eligible', L.eligible, false, true) : null;
        if (!ui.staff) check(form, 'decision', L.owner_decision, false, true);
        reviewed(body, form, () => call(body, `packages/${encodeURIComponent(r.id)}/review/`, 'POST', { version: r.version,
            action: kind, ...(reason ? { reason: reason.value } : {}), ...(reference ? { reference: reference.value, eligible: eligible.checked } : {}) }),
        () => show(r.id, back, backLabel));
    }
    return { list, show, funds };
};
