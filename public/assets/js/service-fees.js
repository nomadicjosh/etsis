/* Private fee views stay in page memory. Browser return URLs never grant payment clearance. */
window.createServiceFees = function (ui) {
    "use strict";
    const { node, request, task, labels: l } = ui;
    const gates = new WeakMap();
    const staffViews = new WeakMap();
    const active = host => window.privateWorkflowActive(host);
    function staffControls(host) {
        if (!staffViews.has(host)) staffViews.set(host, window.createPrivateDecisionControls({ node, task, root: host,
            status: node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }),
            onDenied: () => { host.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(host); },
        }));
        return staffViews.get(host);
    }
    let serial = 0;
    const button = (label, run, glyph = 'arrow-right') => node('button', { type: 'button',
        class: 'btn btn-outline-primary d-inline-flex align-items-center gap-2', onclick: event => task(run, event.currentTarget) },
        node('i', { class: `bi bi-${glyph}`, 'aria-hidden': 'true' }), node('span', {}, label));
    const money = (minor, currency) => {
        const f = new Intl.NumberFormat(undefined, { style: 'currency', currency });
        return f.format(minor / 10 ** f.resolvedOptions().maximumFractionDigits);
    };
    const heading = (data) => `${l[data.purpose]} · ${data.labels.title}${data.labels.term ? ` · ${data.labels.term}` : ''}`;
    function summary(data) {
        const box = node('section', { class: 'service-fee-summary bg-white border rounded p-3 mb-3', 'aria-label': l.title });
        box.append(node('h3', { class: 'h5' }, heading(data)));
        const list = node('dl', { class: 'row mb-0' });
        for (const [label, value] of [[l.quoted, money(data.policy.minor, data.policy.currency)],
            [l.paid, money(data.net_minor, data.policy.currency)],
            [l.remaining, money(data.waived || (data.applied_to && !data.bank_returns?.length) ? 0 : Math.max(0, data.policy.minor - data.net_minor), data.policy.currency)]]) {
            list.append(node('dt', { class: 'col-sm-5' }, label), node('dd', { class: 'col-sm-7' }, value));
        }
        box.append(list, node('p', { class: 'mb-0 fw-semibold' }, data.applied_to ? l.used : data.waived ? l.waived : data.cleared ? l.cleared : l.due));
        if (data.bank_returns?.length) box.append(node('p', { class: 'alert alert-warning mt-3 mb-0' }, l.return_help));
        if (data.net_minor > data.policy.minor) box.append(node('p', { class: 'alert alert-warning mt-3' }, l.overpaid));
        return box;
    }
    async function ownerGate(host, data, onClear) {
        const generation = Symbol(); gates.set(host, generation);
        const current = () => host.isConnected && gates.get(host) === generation;
        const owned = async (...args) => {
            try { return await request(...args); }
            catch (error) {
                if (current() && [401, 403].includes(error.status)) {
                    gates.set(host, Symbol());
                    host.replaceChildren(node('p', { role: 'status', class: 'alert alert-warning' }, l.denied));
                }
                throw error;
            }
        };
        host.replaceChildren(); host.removeAttribute('role'); host.removeAttribute('aria-label');
        if (data.required && !Object.hasOwn(data, 'methods')) {
            data = await owned(`/portal/api/service-fees/${data.fee_id}/`);
            if (!current()) return;
        }
        if (!data.required || data.cleared) { await onClear(data); return; }
        host.setAttribute('role', 'region'); host.setAttribute('aria-label', l.due);
        if (ui.activity) host.append(button(l.payment_activity, () => ui.activity('fee', data.fee_id), 'credit-card'));
        host.append(summary(data), node('p', {}, l.checkout_help), node('p', { class: 'form-text' }, l.contact));
        const refresh = button(l.refresh, async () => {
            const fresh = await owned(`/portal/api/service-fees/${data.fee_id}/`);
            if (current()) await ownerGate(host, fresh, onClear);
        }, 'arrow-clockwise');
        const send = async choices => {
            const result = await owned(`/portal/api/service-fees/${data.fee_id}/checkout/`, 'POST', choices);
            if (!current()) return null;
            if (result.cleared) {
                const fresh = await owned(`/portal/api/service-fees/${data.fee_id}/`);
                if (current()) await ownerGate(host, fresh, onClear);
                return null;
            }
            const url = new URL(result.url);
            if (url.protocol !== 'https:' || url.hostname !== 'checkout.stripe.com' || url.username || url.password) throw new Error(l.contact);
            return url.href;
        };
        if (data.pending) {
            host.append(node('section', { class: 'card card-body bg-white mb-3' },
                node('h4', { class: 'h6' }, l[`method_${data.pending.collection}`]),
                node('p', {}, money(data.pending.amount_minor, data.policy.currency)),
                node('p', { class: 'mb-0' }, l.waiting_payment)));
            if (data.pending.can_resume && !data.applied_to) host.append(button(l.resume_checkout, async () => {
                const url = await send({}); if (url && current()) location.assign(url);
            }, 'arrow-repeat'));
            host.append(refresh); return;
        }
        const methods = data.methods || [];
        if (data.applied_to || !methods.length) { host.append(node('p', {}, l.unavailable), refresh); return; }
        const key = `service-fee-checkout-${++serial}`;
        const form = node('form', { class: 'card card-body bg-white border mb-3' });
        const select = node('select', { class: 'form-select', id: `${key}-method`, required: true },
            ...(methods.length > 1 ? [node('option', { value: '' }, l.method_choose)] : []),
            ...methods.map(value => node('option', { value }, l[`method_${value}`])));
        const help = node('p', { class: 'form-text', id: `${key}-help` });
        select.setAttribute('aria-describedby', help.id);
        const explain = () => { help.textContent = select.value === 'ach' ? l.bank_help : select.value === 'card' ? l.card_help : l.method_help; };
        select.addEventListener('change', explain); explain();
        const review = node('button', { class: 'btn btn-outline-primary align-self-start d-inline-flex align-items-center gap-2', type: 'submit' },
            node('i', { class: 'bi bi-eye', 'aria-hidden': 'true' }), node('span', {}, l.review_payment));
        form.append(node('label', { class: 'form-label', for: select.id }, l.method), select, help, review);
        const preview = node('div', { 'aria-live': 'polite' }); let revision = 0;
        const clear = () => { revision++; preview.replaceChildren(); };
        form.addEventListener('input', clear); form.addEventListener('change', clear);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            const at = revision, collection = select.value;
            const confirm = button(l.pay, async () => {
                if (at !== revision) return;
                const url = await send({ collection });
                if (url && current() && at === revision) location.assign(url);
            }, 'shield-lock');
            preview.replaceChildren(node('section', { class: 'card card-body bg-white border mb-3' },
                node('h4', { class: 'h6' }, l.review_checkout), node('p', {}, l[`method_${collection}`]),
                node('p', {}, money(data.available_minor ?? data.policy.minor - data.net_minor, data.policy.currency)),
                node('p', {}, collection === 'ach' ? l.bank_help : l.card_help), confirm));
            confirm.focus();
        });
        host.append(form, preview, refresh);
    }
    function ownerList(host, purpose, resume, person) {
        const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
            node, request, task, labels: l, prefix: '/portal/api/service-fees/',
        });
        const nonnegative = value => Number.isSafeInteger(value) && value >= 0;
        const label = value => typeof value === 'string' && value.length <= 500;
        const row = item => {
            const d = item.data;
            return id(item.id) && d.required === true && label(d.labels?.title) && label(d.labels?.term ?? '')
                && typeof d.cleared === 'boolean' && typeof d.waived === 'boolean' && (d.applied_to === null || id(d.applied_to))
                && typeof d.policy?.currency === 'string' && /^[A-Z]{3}$/.test(d.policy.currency)
                && nonnegative(d.policy.minor) && nonnegative(d.net_minor)
                && (d.bank_returns === undefined || Array.isArray(d.bank_returns))
                && (d.purpose === 'application' ? id(d.target?.program_id) && id(d.target?.term_id)
                    : d.purpose === 'transcript' && id(d.target?.student_id));
        };
        const decision = (item, before) => Number.isInteger(item?.version) && item.version >= 1 && item.version < before
            && ['assess', 'payment', 'waive', 'refund', 'apply', 'capture_progress', 'bank_return'].includes(item.action)
            && typeof item.recorded_at === 'string' && item.recorded_at.length <= 40 && Number.isFinite(Date.parse(item.recorded_at));
        const listView = (source = first(), selected = null) => {
            const v = view(host);
            const load = (target = source, focus = null) => v.run('page/',
                r => r?.person_id === person && r.after === target.after && Array.isArray(r.items) && r.items.length <= 10
                    && page(r.items.map(data => ({ id: data?.fee_id, data })), r.next_after, target, row, false, 10),
                r => {
                    const items = r.items.filter(item => item.purpose === purpose);
                    v.content.replaceChildren(node('h2', { class: 'h4' }, l.title), ...items.map(data => {
                        const box = summary(data);
                        box.append(node('div', { class: 'd-flex flex-wrap gap-2 mt-2' },
                            ...(ui.activity ? [v.button(l.payment_activity, () => ui.activity('fee', data.fee_id))] : []),
                            ...(!data.applied_to && resume ? [v.button(l.resume, () => resume(data))] : []),
                            v.button(l.history, () => timeline(data, target), false, { 'data-owner-billing-row': data.fee_id })));
                        return box;
                    }), ...(items.length ? [] : [node('p', {}, r.next_after || target.after ? l.owner_empty_page : l.empty)]));
                    navigation(v, target, r.next_after, load);
                    focusRow(v, focus, l.owner_missing);
                }, () => load(target, focus), { after: target.after });
            v.start(() => load(source, selected));
        };
        function timeline(data, source) {
            const fee = data.fee_id;
            const v = view(host, () => listView(source, fee), l.owner_back, l.history);
            const load = (target = { after: 201, previous: [] }) => v.run(`${fee}/history/`, r => r?.fee_id === fee
                && r.before === target.after && Array.isArray(r.items) && r.items.length <= 20
                && r.items.every((item, i) => decision(item, i === 0 ? target.after : r.items[i - 1].version))
                && (r.next_before === null || r.items.length === 20 && r.next_before === r.items.at(-1).version && r.next_before > 1),
                r => {
                    v.content.replaceChildren(node('h2', { class: 'h4' }, l.history), node('h3', { class: 'h5 text-break' }, heading(data)),
                        ...(r.items.length ? [node('ol', { class: 'list-group list-group-flush' }, ...r.items.map(item =>
                            node('li', { class: 'list-group-item text-break' }, `${l[item.action]} · ${item.recorded_at.slice(0, 10)}`)))]
                            : [node('p', {}, l.owner_no_history)]));
                    navigation(v, target, r.next_before, load, l.more_history);
                    v.say(l.owner_loaded);
                    v.status.focus();
                }, () => load(target), { before: target.after });
            v.start(load);
        }
        if (id(person)) listView();
        else view(host).deny(false);
    }
    async function history(host, data, before = null, list = null) {
        if (!list) {
            host.querySelector('[data-fee-history]')?.remove();
            list = node('section', { 'data-fee-history': '', class: 'mt-3', 'aria-label': l.history });
            list.append(node('h4', { class: 'h6' }, l.history)); host.append(list);
        }
        const page = await staffControls(host).guard(() => request(`/sis/service-fees/${data.fee_id}/history/`, 'POST', { before }));
        if (!active(host) || !list.isConnected) return;
        for (const item of page.items) list.append(node('p', { class: 'border-top pt-2' },
            `${l[item.action]} · ${item.recorded_at.slice(0, 10)}${item.reason ? ` · ${item.reason}` : ''}`));
        if (page.next_before) {
            const more = button(l.more_history, async () => { await history(host, data, page.next_before, list); more.remove(); }, 'chevron-down');
            list.append(more);
        }
    }
    async function policies() {
        const host = ui.openDrawer(l.policies); host.classList.add('service-fee-workbench');
        const data = await request('/sis/service-fees/policies/');
        if (!host.isConnected) return;
        host.append(node('p', {}, l.policy_help));
        for (const purpose of ['application', 'transcript']) {
            const p = data[purpose];
            const fields = [['minor', l.amount, 'money'], ['currency', l.currency, 'currency'], ['waivers', l.waivers, 'checkbox']];
            const digits = new Intl.NumberFormat(undefined, { style: 'currency', currency: p.currency }).resolvedOptions().maximumFractionDigits;
            const form = await ui.buildForm(fields, { ...p, minor: (p.minor / 10 ** digits).toFixed(digits) });
            if (!host.isConnected) return;
            form.elements.minor.min = '0';
            form.prepend(node('h3', { class: 'h5' }, l[purpose]));
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.save);
            form.append(save); host.append(node('section', { class: 'bg-white border rounded p-3 mb-3' }, form));
            form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
                if (!form.reportValidity()) return;
                const saved = await request(`/sis/service-fees/policies/${purpose}/`, 'POST', { ...ui.formData(form, fields), version: p.revision });
                p.revision = saved.revision; ui.notify?.(l.recorded);
            }, save); });
        }
    }
    async function person(personId, back, after = null, host = null) {
        if (!host) {
            host = ui.openDrawer(l.title); host.append(button(l.back, back, 'arrow-left'), node('p', { class: 'mt-3' }, l.person_help));
            const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
            for (const purpose of ['application', 'transcript']) actions.append(button(l[purpose], () => prepare(personId, purpose, back), 'plus-circle'));
            host.append(actions);
        }
        const page = await staffControls(host).guard(() => request(`/sis/people/${personId}/service-fees/page/`, 'POST', { after }));
        if (!active(host)) return;
        for (const data of page.items) {
            const box = summary(data); box.append(button(l.open, () => detail(data.fee_id, () => person(personId, back), back), 'receipt')); host.append(box);
        }
        if (!page.items.length && !after) host.append(node('p', {}, l.empty));
        if (page.next_after) {
            const more = button(l.more, async () => { await person(personId, back, page.next_after, host); more.remove(); }, 'chevron-down'); host.append(more);
        }
    }
    async function prepare(personId, purpose, back) {
        const host = ui.openDrawer(l.prepare); host.classList.add('service-fee-workbench');
        host.append(button(l.back_fees, () => person(personId, back), 'arrow-left'));
        const fields = purpose === 'application' ? [['program_id', l.program, 'lookup', 'programs'], ['term_id', l.term, 'lookup', 'terms']]
            : [['student_id', l.student, 'lookup', 'students']];
        const form = await ui.buildForm(fields);
        if (!active(host)) return;
        const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.prepare); form.append(save); host.append(form);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (!active(host) || !form.isConnected || !form.reportValidity()) return;
            const data = await staffControls(host).guard(() => request(`/sis/people/${personId}/service-fees/prepare/`, 'POST', { purpose, ...ui.formData(form, fields) }));
            if (!active(host)) return;
            if (data.required) return detail(data.fee_id, () => person(personId, back), back);
            host.append(node('p', { role: 'status', class: 'alert alert-info' }, l.free));
        }, save); });
    }
    async function detail(id, back, recordBack = null, backLabel = l.back_fees, observed = null) {
        const host = ui.openDrawer(l.title); host.classList.add('service-fee-workbench');
        const data = observed ?? await staffControls(host).guard(() => currentFee(id));
        if (!active(host)) return;
        if (recordBack) host.append(button(l.back, recordBack, 'arrow-left'));
        host.append(node('section', { class: 'my-3', 'aria-label': backLabel },
            button(backLabel, back, 'arrow-left')), summary(data));
        if (data.accounting) host.append(node('p', { class: 'form-text' }, l[`accounting_${data.accounting}`]));
        if (ui.activity) host.append(button(l.payment_activity, () => ui.activity('fee', id, () => detail(id, back, recordBack, backLabel)), 'credit-card'));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
        if (!data.cleared && (!data.applied_to || data.bank_returns?.length)) actions.append(button(l.payment, () => decision(data, 'payment', back, {}, recordBack, backLabel), 'cash-coin'));
        if (!data.cleared && !data.applied_to && data.policy.waivers) actions.append(button(l.waive, () => decision(data, 'waive', back, {}, recordBack, backLabel), 'shield-check'));
        if (data.payments.some(p => !data.bank_returns?.some(r => r.payment_id === p.payment_id) && p.minor > data.refunds.filter(r => r.payment_id === p.payment_id).reduce((n, r) => n + r.minor, 0))) {
            actions.append(button(l.refund, () => decision(data, 'refund', back, {}, recordBack, backLabel), 'arrow-return-left'));
        }
        host.append(actions);
        for (const key of ['payments', 'refunds', 'bank_returns']) {
            if (!data[key]?.length) continue;
            const section = node('section', { class: 'bg-white border rounded p-3 mb-3' }, node('h3', { class: 'h5' }, l[key]));
            for (const item of data[key]) section.append(node('p', {}, `${money(item.minor, data.policy.currency)}${item.method ? ` · ${l[item.method] || item.method}` : ''}${item.reference ? ` · ${item.reference}` : ''}`));
            host.append(section);
        }
        await history(host, data);
    }
    async function decision(data, action, back, draft = {}, recordBack = null, backLabel = l.back_fees) {
        const host = ui.openDrawer(l[action]); host.classList.add('service-fee-workbench'); host.append(button(l.edit, () => detail(data.fee_id, back, recordBack, backLabel), 'arrow-left'), summary(data));
        if (action !== 'waive') host.append(node('p', { class: 'alert alert-info' }, action === 'refund' ? l.refund_help : l.receipt_help));
        const fields = action === 'payment' ? [['minor', l.amount, 'money'], ['method', l.method, 'choice', ['cash', 'check', 'card', 'bank_transfer', 'wire_transfer', 'money_order', 'paypal', 'other'].map(value => ({ value, label: l[value] }))], ['reference', l.reference, 'text', '', false]]
            : action === 'refund' ? [['payment_id', l.receipt, 'choice', data.payments.map(p => ({ value: p.payment_id,
                label: `${money(p.minor, p.currency)}${p.reference ? ` · ${p.reference}` : ''} · ${p.payment_id.slice(-6)}` }))], ['minor', l.amount, 'money'], ['reference', l.refund_reference]] : [];
        fields.push(['reason', l.reason, 'textarea']);
        const digits = new Intl.NumberFormat(undefined, { style: 'currency', currency: data.policy.currency }).resolvedOptions().maximumFractionDigits;
        const preset = { ...draft };
        if (preset.minor !== undefined) preset.minor = (preset.minor / 10 ** digits).toFixed(digits);
        const form = await ui.buildForm(fields, preset); form.dataset.currency = data.policy.currency;
        if (!active(host)) return;
        if (form.elements.minor) {
            const digits = new Intl.NumberFormat(undefined, { style: 'currency', currency: data.policy.currency }).resolvedOptions().maximumFractionDigits;
            form.elements.minor.min = form.elements.minor.step = String(10 ** -digits);
            form.elements.minor.max = String(2000000000 / 10 ** digits);
        }
        form.elements.reason.maxLength = 1000;
        let revision = 0;
        form.addEventListener('input', () => { revision++; });
        form.addEventListener('change', () => { revision++; });
        const review = node('button', { type: 'submit', class: 'btn btn-primary' }, l.review); form.append(review); host.append(form);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (!active(host) || !form.isConnected || !form.reportValidity()) return;
            const values = ui.formData(form, fields), reason = values.reason; delete values.reason;
            if (action === 'payment') values.reference ??= null;
            const ticket = ++revision, inputs = [...form.querySelectorAll('input, select, textarea')].map(input => [input, input.disabled]);
            inputs.forEach(([input]) => { input.disabled = true; });
            let result;
            try { result = await staffControls(host).guard(async () => {
                const reviewed = await request(`/sis/service-fees/${data.fee_id}/review/`, 'POST', { action, details: values, reason });
                if (reviewed.fee_id !== data.fee_id || reviewed.summary.fee_id !== data.fee_id)
                    throw Object.assign(new Error(staffControls(host).labels.denied), { status: 403 });
                return reviewed;
            }); } finally { if (active(host) && form.isConnected) inputs.forEach(([input, disabled]) => { input.disabled = disabled; }); }
            if (!active(host) || !form.isConnected || ticket !== revision) return;
            const confirmHost = ui.openDrawer(l.review); confirmHost.classList.add('service-fee-workbench');
            const controls = staffControls(confirmHost);
            controls.protect();
            const revise = button(l.edit, async () => {
                if (controls.pending || !active(confirmHost)) return;
                const current = await controls.guard(() => currentFee(data.fee_id));
                if (active(confirmHost)) await decision(current, action, back, { ...values, reason }, recordBack, backLabel);
            }, 'arrow-left');
            confirmHost.append(revise, summary(result.summary),
                node('p', {}, l.review_help), node('p', { class: 'fw-semibold' }, l[action]), node('p', {}, result.reason));
            if (result.details.minor) confirmHost.append(node('p', {}, money(result.details.minor, data.policy.currency)));
            if (result.details.method) confirmHost.append(node('p', {}, `${l.method}: ${l[result.details.method] || result.details.method}`));
            if (action === 'refund') {
                const original = data.payments.find(p => p.payment_id === result.details.payment_id);
                if (original) confirmHost.append(node('p', {}, `${l.receipt}: ${money(original.minor, original.currency)}${original.reference ? ` · ${original.reference}` : ''}`));
            }
            if (result.details.reference) confirmHost.append(node('p', {}, result.details.reference));
            if (action === 'refund') confirmHost.append(node('p', { class: 'alert alert-info' }, l.refund_help));
            controls.mount(confirmHost, {
                label: l.confirm, revise: [revise],
                commit: () => controls.guard(async () => {
                    confirmHost.setAttribute('data-private-confirmation-pending', '');
                    try {
                        await request(`/sis/service-fees/${data.fee_id}/confirm/`, 'POST', result);
                        if (!active(confirmHost)) return null;
                        try { return await currentFee(data.fee_id); }
                        catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                    } catch (error) {
                        if ([400, 401, 403, 404, 409, 410, 422].includes(error.status))
                            confirmHost.removeAttribute('data-private-confirmation-pending');
                        throw error;
                    }
                }),
                saved: async current => {
                    confirmHost.removeAttribute('data-private-confirmation-pending');
                    if (!active(confirmHost)) return;
                    ui.notify?.(l.recorded); await detail(data.fee_id, back, recordBack, backLabel, current);
                },
            });
        }, review); });
    }
    async function currentFee(id) {
        const current = await request(`/sis/service-fees/${id}/`);
        if (current.fee_id !== id) throw Object.assign(new Error(JSON.parse(document.getElementById('workflow-recovery-labels').textContent).denied), { status: 403 });
        return current;
    }
    return { policies, person, detail, ownerGate, ownerList, summary };
};
