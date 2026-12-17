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
    const matches = (item, scope) => /^[0-9A-HJKMNP-TV-Z]{26}$/.test(scope?.student_id)
        && item?.student_id === scope.student_id && item.account_id === scope.account_id && item.currency === scope.currency;
    const validList = (result, scope) => matches(result, scope) && Array.isArray(result.items)
        && result.items.every(row => matches(row?.definition, scope));
    const currentScope = (body, account, original) => call(body, `accounts/${encodeURIComponent(account)}/`, 'GET', undefined,
        r => r.account_id === account && validList(r, original));
    const currentFund = (body, id) => call(body, `funds/${encodeURIComponent(id)}/`, 'GET', undefined, r => r.id === id);
    const currentPackage = (body, id, original = null) => call(body, `packages/${encodeURIComponent(id)}/`, 'GET', undefined,
        r => r.id === id && matches(r.definition, original));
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
    const key = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    function validCurrentReceipt(receipt) {
        const current = receipt.current;
        const versions = { offered: [1], accepted: [2], declined: [2], cancelled: [2, 3], disbursed: [3], returned: [4] };
        const later = { offered: ['accepted', 'declined', 'cancelled', 'disbursed', 'returned'],
            accepted: ['cancelled', 'disbursed', 'returned'], disbursed: ['returned'] };
        return current?.id === receipt.id && current.account_id === receipt.account_id
            && versions[current.status]?.includes(current.version)
            && /^\d{4}-\d{2}-\d{2}$/.test(current.recorded_on) && current.recorded_on >= receipt.recorded_on
            && (current.version === receipt.version && current.status === receipt.status && current.recorded_on === receipt.recorded_on
                || current.version > receipt.version && later[receipt.status]?.includes(current.status));
    }
    async function readReceipt(body, scope, operation, review = null, compare = false) {
        const input = { operation_id: operation, ...(compare ? { compare: true } : {}) };
        const response = await call(body, `accounts/${scope.account_id}/receipt/`, 'POST', input, result => {
            const r = result?.receipt;
            if (r === null) return true;
            const states = ui.staff ? ['offered', 'cancelled', 'disbursed', 'returned'] : ['accepted', 'declined'];
            return key(r?.id) && r.operation_id === operation && r.account_id === scope.account_id
                && r.currency === scope.currency && (!ui.staff || matches(r, scope)) && states.includes(r.status)
                && Number.isInteger(r.version) && r.version >= 1 && r.version <= 4
                && typeof r.title === 'string' && Number.isSafeInteger(r.total_minor) && r.total_minor > 0
                && /^\d{4}-\d{2}-\d{2}$/.test(r.recorded_on)
                && (!compare || validCurrentReceipt(r))
                && (!review || (review.id === r.id && review.decision_version === r.version
                    && review.definition.status === r.status && review.definition.total_minor === r.total_minor
                    && review.definition.title === r.title));
        });
        if (!response?.receipt) throw new Error(L.receipt_missing);
        return response.receipt;
    }
    function samePublication(d, expected) {
        return ['name', 'active', 'currency', 'source', 'verify_enrollment'].every(field => d?.[field] === expected[field])
            && ['id', 'code', 'title'].every(field => d.liability?.[field] === expected.liability[field]);
    }
    async function readPublication(body, operation, review = null) {
        const response = await call(body, 'funds/receipt/', 'POST', { operation_id: operation }, result => {
            const r = result?.receipt;
            if (r === null) return true;
            const d = r?.definition;
            return key(r?.id) && r.operation_id === operation && Number.isInteger(r.version) && r.version >= 1 && r.version <= 64
                && /^\d{4}-\d{2}-\d{2}$/.test(r.recorded_on) && d?.source === 'institutional_grant'
                && typeof d.name === 'string' && /^[A-Z]{3}$/.test(d.currency) && key(d.liability?.id)
                && typeof d.liability.code === 'string' && typeof d.liability.title === 'string'
                && typeof d.active === 'boolean' && typeof d.verify_enrollment === 'boolean'
                && (!review || (review.id === r.id && review.decision_version === r.version
                    && samePublication(d, review.definition)));
        });
        if (!response?.receipt) throw new Error(L.publication_missing);
        return response.receipt;
    }
    function receiptFinder(body, scope, ownerView = null) {
        const output = node('div');
        const finder = window.privateReceiptFinder({
            node, task, body,
            labels: scope ? L : { ...L, receipt_find: L.publication_find,
                receipt_reference: L.publication_reference, receipt_missing: L.publication_missing },
            read: async operation => {
                if (!scope) return readPublication(body, operation);
                try { return await readReceipt(ownerView ? finder : body, scope, operation, null, true); }
                catch (error) {
                    if (ownerView?.active() && [401, 403, 404].includes(error.status)) ownerView.deny();
                    throw error;
                }
            },
            show: r => {
                const result = !scope ? card(L.publication_title, details(r.definition),
                    text(L.publication_revision + ' ' + r.version), text(r.recorded_on),
                    node('code', {}, r.operation_id), text(L.publication_note)) : card(L.receipt_title, text(r.title), text(L['receipt_' + r.status]),
                    text(money(r.total_minor, r.currency)), text(r.recorded_on), node('code', {}, r.operation_id), text(L.receipt_note),
                    node('h4', { class: 'h6' }, L.receipt_current), text(L['receipt_' + r.current.status]), text(r.current.recorded_on));
                result.tabIndex = -1;
                output.replaceChildren(result);
                result.focus();
            },
        });
        finder.addEventListener('input', () => output.replaceChildren());
        finder.addEventListener('submit', () => output.replaceChildren());
        finder.addEventListener('toggle', () => { if (!finder.open) output.replaceChildren(); });
        finder.append(output);
        return finder;
    }
    function sameAward(d, original) {
        return ['account_id', 'currency', 'title', 'terms', 'deadline', 'available_on', 'total_minor']
            .every(field => d?.[field] === original[field])
            && Array.isArray(d.lines) && d.lines.length === original.lines.length
            && d.lines.every((line, i) => {
                const expected = original.lines[i];
                return line?.minor === expected.minor && (ui.staff
                    ? line.fund_id === expected.fund_id && line.fund_version === expected.fund_version
                        && line.fund_event_id === expected.fund_event_id && line.fund?.name === expected.fund?.name
                    : line.name === expected.name);
            });
    }
    function reviewed(body, form, send, done, options) {
        let reviewedId, reviewedVersion, reviewedStatus, definition;
        const denied = () => Object.assign(new Error(controls(body).labels.denied), { status: 403 });
        window.mountPrivateReviewForm({ node, task, button, root: body, form, controls: controls(body), labels: L,
            send: async () => {
                const review = await send();
                if (!key(review?.id) || !key(review.operation_id) || review.decision_version !== options.version() + 1)
                    return controls(body).guard(() => { throw denied(); });
                return review;
            },
            comparison: r => {
                reviewedId = r.id;
                reviewedVersion = r.decision_version;
                definition = r.definition;
                reviewedStatus = r.definition.status;
                const items = [details(r.definition)];
                items.push(node('p', { class: 'text-break' }, (options.scope ? L.receipt_reference : L.publication_reference) + ' ',
                    node('code', { 'data-aid-reference': '' }, r.operation_id)), text(options.scope ? L.receipt_help : L.publication_help));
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
            commit: async proof => {
                const receipt = await request(base + 'confirm/', 'POST', { review_token: proof });
                if (receipt?.id !== reviewedId || receipt.version !== reviewedVersion
                    || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(receipt.event_id)) throw denied();
                return receipt;
            },
            saved: done,
            readRecovery: { label: L.reload_recorded, message: L.recorded },
            protectNavigation: true,
            ...options,
            checkSaved: options.scope ? {
                label: L.receipt_check, failed: L.receipt_missing,
                read: review => readReceipt(body, options.scope, review.operation_id, review),
            } : {
                label: L.publication_check, failed: L.publication_missing,
                read: review => readPublication(body, review.operation_id, review),
            },
            capture: () => Object.fromEntries([...form.elements].filter(field => field.name).map(field =>
                [field.name, field.type === 'checkbox' ? field.checked : field.value])),
            current: async receipt => {
                const current = await options.current(receipt);
                if (!activeView(body)) return null;
                if (current?.id !== reviewedId || !Number.isSafeInteger(current.version)) throw denied();
                if (current.version < receipt.version) throw new Error(L.recorded);
                if (options.scope && !sameAward(current.definition, definition)) throw denied();
                if (!options.scope && current.version === reviewedVersion && !samePublication(current.definition, definition))
                    throw denied();
                if (reviewedStatus && current.history?.find(row => row.version === receipt.version)?.status !== reviewedStatus)
                    throw denied();
                return current;
            },
        });
    }
    function ownerList(account, back) {
        const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
            node, request, task, labels: L, prefix: base,
        });
        const scope = ui.account;
        const versions = { offered: [1], accepted: [2], declined: [2], cancelled: [2, 3], disbursed: [3], returned: [4] };
        const preceding = { accepted: ['offered'], declined: ['offered'], cancelled: ['offered', 'accepted'],
            disbursed: ['accepted'], returned: ['disbursed'] };
        const label = (value, max = 500) => typeof value === 'string' && value.trim() !== '' && value.length <= max;
        const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
        const positive = n => Number.isSafeInteger(n) && n > 0;
        const row = r => {
            const d = r?.definition;
            return id(r?.id) && Number.isInteger(r.version) && r.version >= 1 && r.version <= 4
                && d?.account_id === account && d.currency === scope.currency && label(d.title) && label(d.terms, 4000)
                && Object.hasOwn(versions, d.status) && versions[d.status].includes(r.version)
                && date(d.deadline) && date(d.available_on)
                && (['disbursed', 'returned'].includes(d.status) ? date(d.disbursed_on) : d.disbursed_on == null)
                && (d.status === 'returned' ? date(d.returned_on) : d.returned_on == null)
                && Array.isArray(d.lines) && d.lines.length >= 1 && d.lines.length <= 10
                && d.lines.every(line => label(line?.name) && positive(line.minor))
                && positive(d.total_minor) && d.total_minor === d.lines.reduce((sum, line) => sum + line.minor, 0);
        };
        const bound = (r, selected) => row(r) && r.id === selected && label(r.term_code)
            && Array.isArray(r.history) && r.history.length === r.version
            && r.history.every((h, i) => h?.version === i + 1 && date(h.recorded_on)
                && (i === 0 ? h.status === 'offered' : Object.hasOwn(preceding, h.status)
                    && preceding[h.status].includes(r.history[i - 1].status)))
            && r.history.at(-1).status === r.definition.status;
        const display = d => details({ title: d.title, status: d.status, terms: d.terms, deadline: d.deadline,
            available_on: d.available_on, total_minor: d.total_minor, currency: d.currency,
            lines: d.lines.map(line => ({ name: line.name, minor: line.minor })),
        });
        const openList = (body, source = first(), selected = null) => {
            const v = view(body, back, L.back_account);
            const load = (target = source, focus = null) => v.run(
                `accounts/${account}/${target.after ? `?${new URLSearchParams({ after: target.after })}` : ''}`,
                r => r?.account_id === account && r.after === (target.after || null)
                    && r.currency === scope.currency && label(r.term_code)
                    && page(r.items, r.next_after, target, row, true), r => {
                    v.content.replaceChildren(text(L.intro),
                        receiptFinder(body, { account_id: account, currency: scope.currency }, v), node('p', { class: 'fw-semibold text-break' }, r.term_code),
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
    async function list(account, back, after = null, scope = null) {
        if (!ui.staff) return ownerList(account, back);
        const body = ui.open(L.title);
        body.append(button(L.back_account, back, 'arrow-left'), text(L.intro));
        const r = await call(body, `accounts/${encodeURIComponent(account)}/${after ? `?after=${encodeURIComponent(after)}` : ''}`,
            'GET', undefined, result => result?.account_id === account && result.after === after && validList(result, scope));
        if (!activeView(body)) return;
        ui.setStudentPrivacy(body, scope.student_id);
        body.append(receiptFinder(body, scope));
        const restore = () => list(account, back, after, scope);
        const nav = actions(); body.append(nav);
        if (allowed('sis:aid:award')) nav.append(button(L.offer, () => offer(account, restore, scope), 'gift'));
        nav.append(button(L.funds, () => funds(restore), 'bank'));
        body.append(node('p', { class: 'fw-semibold text-break' }, r.term_code));
        for (const row of r.items) body.append(card(row.definition.title, text(L[row.definition.status]),
            text(money(row.definition.total_minor, row.definition.currency)), button(L.view, () => show(row.id,
                restore, L.back_packages, null, scope), 'journal-check')));
        if (!r.items.length) body.append(text(L.empty));
        if (r.next_after) body.append(button(L.more, () => list(account, back, r.next_after, scope), 'chevron-right'));
    }
    async function funds(back, after = null) {
        const body = ui.open(L.funds); body.append(button(L.back, back, 'arrow-left'), text(L.fund_help));
        if (allowed('sis:aid:manage') && allowed('sis:finance:ledger')) {
            body.append(receiptFinder(body, null), button(L.new_fund, () => fundForm(null, () => funds(back)), 'plus-lg'));
        }
        const r = await call(body, `funds/${after ? `?after=${encodeURIComponent(after)}` : ''}`, 'GET', undefined,
            result => result?.after === after && Array.isArray(result.items)
                && result.items.every(row => typeof row?.id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(row.id)));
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
        reviewed(body, form, () => {
            const draft = { id: row?.id || null, version: row?.version || 0, name: name.value, currency: currency.value,
                liability_id: liability.value, verify_enrollment: enrolled.checked, active: active.checked, reason: reason.value };
            return call(body, 'funds/review/', 'POST', draft, review => {
                const publication = review?.definition;
                return (!draft.id || review?.id === draft.id) && publication?.source === 'institutional_grant'
                    && publication.name === draft.name.trim() && publication.currency === draft.currency
                    && publication.liability?.id === draft.liability_id && publication.active === draft.active
                    && publication.verify_enrollment === draft.verify_enrollment;
            });
        }, back, {
            version: () => row?.version || 0,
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
    async function offer(account, back, expected) {
        const body = ui.open(L.offer), form = node('form', { class: 'card card-body bg-white border' });
        body.append(button(L.back, back, 'arrow-left'), text(L.offer_help));
        let scope = await currentScope(body, account, expected);
        if (!activeView(body)) return;
        ui.setStudentPrivacy(body, scope.student_id);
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
            const draft = { title: title.value, terms: terms.value, deadline: deadline.value, available_on: available.value,
                lines, reason: reason.value };
            const ordered = [...lines].sort((a, b) => a.fund_id.localeCompare(b.fund_id));
            return call(body, `accounts/${encodeURIComponent(account)}/offer/`, 'POST', draft, result => {
                const d = result?.definition;
                return matches(d, scope) && d.status === 'offered' && d.title === draft.title.trim()
                    && d.terms === draft.terms.trim() && d.deadline === draft.deadline && d.available_on === draft.available_on
                    && d.total_minor === lines.reduce((sum, line) => sum + line.minor, 0)
                    && Array.isArray(d.lines) && d.lines.length === ordered.length
                    && d.lines.every((line, i) => line?.fund_id === ordered[i].fund_id && line.minor === ordered[i].minor);
            });
        }, current => show(current.id, back, L.back_packages, current, scope), {
            scope,
            version: () => 0,
            current: result => currentPackage(body, result.id, scope),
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
    async function show(id, back, backLabel = L.back_packages, observed = null, scope = null) {
        const body = ui.open(L.view); body.append(button(backLabel, back, 'arrow-left'));
        const r = observed ?? await currentPackage(body, id, scope); if (!activeView(body)) return;
        ui.setStudentPrivacy(body, scope.student_id);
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
        if (ui.staff) ui.setStudentPrivacy(body, r.definition.student_id);
        const packageDetails = owner?.display ?? details;
        const context = node('div', {}, packageDetails(r.definition));
        const resume = current => owner ? owner.resume(current) : show(r.id, back, backLabel, current, r.definition);
        const read = () => owner ? call(body, `packages/${r.id}/`, 'GET', undefined, owner.verify)
            : currentPackage(body, r.id, r.definition);
        body.append(button(L.back_record, () => resume(null), 'arrow-left'), context, text(L[`${kind}_help`]));
        const reason = ui.staff ? field(form, 'reason', L.reason, '', 'textarea') : null;
        const reference = kind === 'disburse' ? field(form, 'reference', L.reference) : null;
        if (reference) reference.maxLength = 120;
        const eligible = kind === 'disburse' ? check(form, 'eligible', L.eligible, false, true) : null;
        if (!ui.staff) check(form, 'decision', L.owner_decision, false, true);
        const expected = { accept: 'accepted', decline: 'declined', cancel: 'cancelled', disburse: 'disbursed', return: 'returned' };
        reviewed(body, form, () => call(body, `packages/${encodeURIComponent(r.id)}/review/`, 'POST', { version: r.version,
            action: kind, ...(reason ? { reason: reason.value } : {}), ...(reference ? { reference: reference.value, eligible: eligible.checked } : {}) },
        review => review?.id === r.id && review.definition?.status === expected[kind]
            && sameAward(review.definition, r.definition) && (!ui.staff || matches(review.definition, r.definition))),
        resume, {
            scope: r.definition,
            version: () => r.version,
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
