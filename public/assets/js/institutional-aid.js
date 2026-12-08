window.createInstitutionalAid = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui;
    const activeView = body => window.privateWorkflowActive(body), views = new WeakMap();
    function controls(body) {
        if (!views.has(body)) views.set(body, window.createPrivateDecisionControls({ node, task, root: body,
            status: node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }),
            onDenied: () => { body.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(body); },
        }));
        return views.get(body);
    }
    const base = `${ui.staff ? '/sis' : '/portal/api'}/aid/`;
    let serial = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => { if (!e.currentTarget.closest("[data-private-confirmation-pending]")) task(run, e.currentTarget); } }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = value => node('p', { class: 'form-text text-break' }, value);
    const actions = (...items) => node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, ...items);
    const card = (title, ...items) => node('section', { class: 'card bg-white border mb-3' }, node('div', { class: 'card-body text-break' },
        node('h3', { class: 'h6' }, title), ...items));
    const money = (minor, currency) => {
        const f = new Intl.NumberFormat(undefined, { style: 'currency', currency });
        return f.format(minor / 10 ** f.resolvedOptions().maximumFractionDigits);
    };
    const allowed = duty => ui.staff && ui.can(duty);
    async function call(body, path, method = 'GET', data, verify = () => true) {
        const modal = body.closest('.modal');
        if (modal && !modal.classList.contains('show')) await new Promise(resolve => {
            const ready = () => {
                modal.removeEventListener('shown.bs.modal', ready); modal.removeEventListener('hide.bs.modal', ready); resolve();
            };
            modal.addEventListener('shown.bs.modal', ready); modal.addEventListener('hide.bs.modal', ready);
        });
        return controls(body).guard(async () => {
            const result = await request(base + path, method, data);
            if (!verify(result)) throw Object.assign(new Error(controls(body).labels.denied), { status: 403 });
            return result;
        });
    }
    const currentScope = (body, account, original = null) => call(body, `accounts/${encodeURIComponent(account)}/`, 'GET', undefined,
        r => r.account_id === account && (!original || r.currency === original.currency));
    const currentFund = (body, id) => call(body, `funds/${encodeURIComponent(id)}/`, 'GET', undefined, r => r.id === id);
    const currentPackage = (body, id, original = null) => call(body, `packages/${encodeURIComponent(id)}/`, 'GET', undefined,
        r => r.id === id && (!original || r.definition.account_id === original.account_id && r.definition.currency === original.currency));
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
    function reviewed(body, form, send, done, options) {
        window.mountPrivateReviewForm({ node, task, button, root: body, form, controls: controls(body), labels: L,
            send, comparison: r => {
                const items = [details(r.definition)];
                if (r.basis?.sources?.accounting) {
                    const before = r.basis.balance_minor, delta = r.definition.status === 'disbursed' ? -1 : 1;
                    items.push(card(L.effects, text(`${L.posted_on}: ${r.basis.sources.accounting.posted_on}`),
                        text(`${L.balance_before}: ${money(before, r.definition.currency)}`),
                        text(`${L.balance_after}: ${money(before + delta * r.definition.total_minor, r.definition.currency)}`),
                        text(r.definition.status === 'disbursed' ? L.disburse_effect : L.return_effect)));
                }
                if (r.reason) items.push(node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, r.reason));
                return items;
            },
            commit: proof => request(base + 'confirm/', 'POST', { review_token: proof }), saved: done,
            capture: () => Object.fromEntries([...form.elements].filter(field => field.name).map(field =>
                [field.name, field.type === 'checkbox' ? field.checked : field.value])), ...options,
        });
    }
    function ownerList(account, back) {
        const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
            node, request, task, labels: L, prefix: base,
        });
        const scope = ui.account;
        const states = ['offered', 'accepted', 'declined', 'cancelled', 'disbursed', 'returned'];
        const label = (value, max = 500) => typeof value === 'string' && value.trim() !== '' && value.length <= max;
        const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
        const positive = n => Number.isSafeInteger(n) && n > 0;
        const row = r => {
            const d = r?.definition;
            return id(r?.id) && Number.isInteger(r.version) && r.version >= 1 && r.version <= 4
                && d?.account_id === account && d.currency === scope.currency && label(d.title) && label(d.terms, 4000)
                && states.includes(d.status) && date(d.deadline) && date(d.available_on)
                && (d.disbursed_on == null || date(d.disbursed_on)) && (d.returned_on == null || date(d.returned_on))
                && Array.isArray(d.lines) && d.lines.length >= 1 && d.lines.length <= 10
                && d.lines.every(line => label(line?.name) && positive(line.minor))
                && positive(d.total_minor) && d.total_minor === d.lines.reduce((sum, line) => sum + line.minor, 0);
        };
        const bound = (r, selected) => row(r) && r.id === selected && label(r.term_code)
            && Array.isArray(r.history) && r.history.length === r.version
            && r.history.every((h, i) => h?.version === i + 1 && date(h.recorded_on) && states.includes(h.status))
            && r.history.at(-1).status === r.definition.status;
        const display = d => details({ title: d.title, status: d.status, terms: d.terms, deadline: d.deadline,
            available_on: d.available_on, total_minor: d.total_minor, currency: d.currency,
            lines: d.lines.map(line => ({ name: line.name, minor: line.minor })),
        });
        const openList = (body, source = first(), selected = null) => {
            const v = view(body, back, L.back_account);
            const load = (target = source, focus = null) => v.run(
                `accounts/${account}/${target.after ? `?${new URLSearchParams({ after: target.after })}` : ''}`,
                r => r?.account_id === account && r.currency === scope.currency && label(r.term_code)
                    && page(r.items, r.next_after, target, row, true), r => {
                    v.content.replaceChildren(text(L.intro), node('p', { class: 'fw-semibold text-break' }, r.term_code),
                        ...r.items.map(item => card(item.definition.title, text(L[item.definition.status]),
                            text(money(item.definition.total_minor, item.definition.currency)),
                            v.button(L.view, () => openPackage(body, item.id, target), false, { 'data-owner-billing-row': item.id }))),
                        ...(r.items.length ? [] : [text(L.empty)]));
                    navigation(v, target, r.next_after, load);
                    focusRow(v, focus, L.owner_missing);
                }, () => load(target, focus));
            v.start(() => load(source, selected));
        };
        function openPackage(body, selected, source, observed = null) {
            const v = view(body, () => openList(body, source, selected), L.back_packages, L.view);
            const render = r => {
                const d = r.definition;
                const decide = kind => {
                    v.retire();
                    return action(r, kind, null, L.back_packages, {
                        verify: current => bound(current, selected), display,
                        resume: (current = null) => openPackage(ui.open(L.view), selected, source, current),
                    });
                };
                v.content.replaceChildren(text(L.intro), text(r.term_code), display(d),
                    ...(d.disbursed_on ? [text(`${L.owner_posted} ${d.disbursed_on}`)] : []),
                    ...(d.returned_on ? [text(`${L.owner_returned} ${d.returned_on}`)] : []),
                    ...(d.status === 'offered' ? [actions(v.button(L.accept, () => decide('accept')),
                        v.button(L.decline, () => decide('decline')))] : []),
                    card(L.history, ...r.history.map(h => text(`${h.version} · ${L[h.status]} · ${h.recorded_on}`))));
                v.controls.replaceChildren(v.button(L.owner_refresh, load));
                v.say(L.owner_loaded);
                v.status.focus();
            };
            const load = () => v.run(`packages/${selected}/`, r => bound(r, selected), render, load);
            v.start(() => {
                if (!observed) return load();
                if (bound(observed, selected)) render(observed);
                else v.deny();
            });
        }
        const body = ui.open(L.title);
        if (id(account) && scope?.id === account && /^[A-Z]{3}$/.test(scope.currency)) openList(body);
        else view(body).deny(false);
    }
    async function list(account, back, after = null) {
        if (!ui.staff) return ownerList(account, back);
        const body = ui.open(L.title);
        body.append(button(L.back_account, back, 'arrow-left'), text(L.intro));
        const nav = actions(); body.append(nav);
        if (allowed('sis:aid:award')) nav.append(button(L.offer, () => offer(account, () => list(account, back, after)), 'gift'));
        if (ui.staff) nav.append(button(L.funds, () => funds(() => list(account, back, after)), 'bank'));
        const r = await call(body, `accounts/${encodeURIComponent(account)}/${after ? `?after=${encodeURIComponent(after)}` : ''}`, 'GET', undefined, r => r.account_id === account);
        if (!activeView(body)) return;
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
        if (!activeView(body)) return;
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
            form.dispatchEvent(new Event('change'));
            const selectedCurrency = currency.value, selected = currency.value === chosenCurrency ? liability.value : '';
            if (selectedCurrency !== chosenCurrency) { after = null; liability.replaceChildren(node('option', { value: '' }, L.choose)); }
            const r = await call(body, `chart/?currency=${encodeURIComponent(selectedCurrency)}${after ? `&after=${encodeURIComponent(after)}` : ''}`);
            if (!activeView(body) || controls(body).pending || currency.value !== selectedCurrency) return;
            chosenCurrency = selectedCurrency;
            for (const a of r.items) if (![...liability.options].some(o => o.value === a.id)) liability.append(node('option', { value: a.id }, `${a.code} · ${a.title}`));
            after = r.next_after; load.textContent = after ? L.more : L.load_liabilities;
            liability.value = selected || d?.liability.id || '';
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
            active: active.checked, reason: reason.value }), back, {
                current: result => currentFund(body, result.id),
                refresh: async () => {
                    if (row) row = await currentFund(body, row.id);
                    else await call(body, 'funds/');
                },
            });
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
        let scope = await currentScope(body, account);
        if (!activeView(body)) return;
        const title = field(form, 'title', L.package_title);
        const terms = field(form, 'terms', L.terms, '', 'textarea');
        const deadline = field(form, 'deadline', L.deadline, '', 'date');
        const available = field(form, 'available_on', L.available_on, '', 'date');
        const awardRows = node('div'), choices = []; let after = null;
        const load = button(L.load_funds, async () => {
            form.dispatchEvent(new Event('change'));
            const r = await call(body, `funds/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
            if (!activeView(body) || controls(body).pending) return;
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
        }, current => show(current.id, back, L.back_packages, current), {
            current: result => currentPackage(body, result.id, { account_id: account, currency: scope.currency }),
            refresh: async () => {
                const fresh = await currentScope(body, account, scope);
                if (!activeView(body)) return;
                const selected = [...new Set([...awardRows.querySelectorAll('select')].map(select => select.value).filter(Boolean))];
                const publications = await Promise.all(selected.map(id => currentFund(body, id)));
                if (!activeView(body)) return;
                scope = fresh;
                for (const current of publications) {
                    const i = choices.findIndex(row => row.id === current.id);
                    if (i >= 0) choices[i] = current; else choices.push(current);
                    for (const option of awardRows.querySelectorAll('option')) if (option.value === current.id) option.textContent = current.definition.name;
                }
            },
        });
        load.click();
    }
    async function show(id, back, backLabel = L.back_packages, observed = null) {
        const body = ui.open(L.view); body.append(button(backLabel, back, 'arrow-left'));
        const r = observed ?? await currentPackage(body, id); if (!activeView(body)) return;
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
    async function action(r, kind, back, backLabel = L.back_packages, owner = null) {
        const body = ui.open(L[kind]), form = node('form', { class: 'card card-body bg-white border' });
        const packageDetails = owner?.display ?? details;
        const context = node('div', {}, packageDetails(r.definition));
        const resume = current => owner ? owner.resume(current) : show(r.id, back, backLabel, current);
        const read = () => owner ? call(body, `packages/${r.id}/`, 'GET', undefined, owner.verify)
            : currentPackage(body, r.id, r.definition);
        body.append(button(L.back_record, () => resume(null), 'arrow-left'), context, text(L[`${kind}_help`]));
        const reason = ui.staff ? field(form, 'reason', L.reason, '', 'textarea') : null;
        const reference = kind === 'disburse' ? field(form, 'reference', L.reference) : null;
        if (reference) reference.maxLength = 120;
        const eligible = kind === 'disburse' ? check(form, 'eligible', L.eligible, false, true) : null;
        if (!ui.staff) check(form, 'decision', L.owner_decision, false, true);
        reviewed(body, form, () => call(body, `packages/${encodeURIComponent(r.id)}/review/`, 'POST', { version: r.version,
            action: kind, ...(reason ? { reason: reason.value } : {}), ...(reference ? { reference: reference.value, eligible: eligible.checked } : {}) }),
        resume, {
            current: read,
            refresh: async () => {
                const current = await read();
                if (!activeView(body)) return;
                const available = { accept: ['offered'], decline: ['offered'], cancel: ['offered', 'accepted'], disburse: ['accepted'], return: ['disbursed'] };
                if (!available[kind].includes(current.definition.status)) await resume(current);
                else { r = current; context.replaceChildren(packageDetails(current.definition)); }
            },
        });
    }
    return { list, show, funds };
};
