/* Owner tuition browsing reads only the selected page or invoice, without changing financial facts. */
window.createTuitionInvoices = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui;
    const views = new WeakMap();
    let directory = null;
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const text = value => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= 500;
    const minor = value => Number.isSafeInteger(value) && value >= 0;
    const currency = value => typeof value === 'string' && /^[A-Z]{3}$/.test(value);
    const instant = value => typeof value === 'string' && value.length <= 40 && Number.isFinite(Date.parse(value));
    const due = value => typeof value === 'string' && /^\d{4}-\d\d-\d\d$/.test(value) && instant(value)
        && new Date(value).toISOString().slice(0, 10) === value;
    const first = () => ({ after: null, previous: [] });
    const lines = items => Array.isArray(items) && items.length <= 100
        && items.every(item => text(item?.name) && minor(item.minor));
    const billRow = row => id(row?.id) && text(row.student_label) && text(row.term_label)
        && currency(row.currency) && minor(row.pending_minor);
    const invoiceRow = row => id(row?.id) && text(row.reference) && instant(row.issued_at) && minor(row.total_minor);
    function page(items, next, source, row, ascending = false) {
        const follows = (value, before) => ascending ? value > before : value < before;
        return Array.isArray(items) && items.length <= 20 && items.every(row)
            && items.every((item, index) => index ? follows(item.id, items[index - 1].id)
                : !source.after || follows(item.id, source.after))
            && (next === null || id(next) && items.length === 20 && next === items.at(-1).id);
    }
    const money = (value, code) => {
        const format = new Intl.NumberFormat(undefined, { style: 'currency', currency: code });
        return format.format(value / 10 ** format.resolvedOptions().maximumFractionDigits);
    };
    const card = (title, ...children) => node('section', { class: 'card bg-white border mb-3' },
        node('div', { class: 'card-body text-break' }, node('h3', { class: 'h6' }, title), ...children));
    const path = (base, name, after) => after === null ? base : `${base}?${new URLSearchParams({ [name]: after })}`;

    function view(body, back = null, backLabel = L.back, title = L.title) {
        views.get(body)?.retire();
        const modal = body.closest('.modal');
        const heading = modal?.querySelector('.modal-title');
        if (heading) heading.textContent = title;
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
        const content = node('div');
        const controls = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
        let retired = false, busy = false, ready = !modal || modal.classList.contains('show'), lastRender = null;
        const current = () => !retired && body.isConnected && views.get(body) === api;
        const active = () => current() && ready && window.privateWorkflowActive(body) && !body.closest('[hidden], [inert]');
        const say = (message, error = false) => {
            status.textContent = message;
            status.setAttribute('role', error ? 'alert' : 'status');
            if (error) status.focus();
        };
        const button = (label, run, allowPending = false, attributes = {}) => {
            const control = node('button', { type: 'button', class: 'btn btn-outline-primary text-wrap', ...attributes }, label);
            control.addEventListener('click', () => {
                if (active() && control.isConnected && (allowPending || !busy)) void task(run);
            });
            return control;
        };
        const backControl = back ? button(backLabel, () => { retire(); return back(); }, true) : null;
        const api = { active, button, content, controls, deny, run, say, status, retire };
        views.set(body, api);
        body.replaceChildren(...(backControl ? [backControl] : []), status, content, controls);
        const opening = () => { ready = true; begin?.(); };
        const hiding = () => retire();
        let begin = null;
        modal?.addEventListener('shown.bs.modal', opening);
        modal?.addEventListener('hide.bs.modal', hiding);
        window.addEventListener('pagehide', hiding);
        const observer = new MutationObserver(() => { if (!current()) retire(); });
        observer.observe(document.body, { childList: true, subtree: true });

        function retire() {
            if (retired) return;
            retired = true;
            begin = lastRender = null;
            modal?.removeEventListener('shown.bs.modal', opening);
            modal?.removeEventListener('hide.bs.modal', hiding);
            window.removeEventListener('pagehide', hiding);
            observer.disconnect();
            if (views.get(body) === api) {
                views.delete(body);
                body.replaceChildren();
            }
        }

        function deny(focus = true) {
            lastRender = null;
            if (heading) heading.textContent = L.title;
            content.replaceChildren();
            controls.replaceChildren();
            backControl?.remove();
            say(L.owner_denied, focus);
            if (!focus) status.setAttribute('role', 'alert');
            if (modal && directory?.active()) directory.deny(false);
        }

        async function run(url, verify, render, retry) {
            if (!active() || busy) return;
            busy = true;
            const focused = body.contains(document.activeElement);
            controls.querySelectorAll('button').forEach(control => { control.disabled = true; });
            content.querySelectorAll('button').forEach(control => { control.disabled = true; });
            say(L.owner_loading);
            if (focused) status.focus();
            try {
                const data = await request('/portal/api/tuition/' + url);
                if (!active()) return;
                if (!verify(data)) { deny(); return; }
                render(data);
                lastRender = () => render(data);
            } catch (error) {
                if (!active()) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else {
                    controls.replaceChildren(button(L.owner_retry, retry),
                        ...(lastRender ? [button(L.owner_keep, () => { lastRender?.(); status.focus(); })] : []));
                    say(L.owner_failed, true);
                }
            } finally { busy = false; }
        }
        api.start = callback => {
            if (ready) void callback();
            else begin = () => { begin = null; void callback(); };
        };
        return api;
    }

    function navigation(v, source, next, open) {
        const previous = source.previous;
        v.controls.replaceChildren(
            ...(previous.length ? [v.button(L.owner_previous,
                () => open({ after: previous.at(-1), previous: previous.slice(0, -1) }))] : []),
            ...(next && previous.length < 49 ? [v.button(L.more,
                () => open({ after: next, previous: [...previous, source.after] }))] : []),
            v.button(L.owner_refresh, () => open(source)),
            ...(next && previous.length >= 49 ? [node('p', { class: 'form-text' }, L.owner_limit)] : []),
        );
    }
    function focusRow(v, value, message) {
        if (!value) { v.say(L.owner_loaded); return; }
        const control = v.content.querySelector(`[data-owner-billing-row="${value}"]`);
        if (control) { v.say(L.owner_loaded); control.focus(); }
        else v.say(message, true);
    }

    function mount(body, source = first(), selected = null) {
        const v = view(body);
        directory = v;
        const load = (target = source, focus = null) => v.run(path('bills/', 'after', target.after),
            data => page(data?.items, data?.next_after, target, billRow, true), data => {
                v.content.replaceChildren(node('h2', { class: 'h5' }, L.title), node('p', { class: 'form-text' }, L.pending_notice),
                    ...data.items.map(row => card(`${row.student_label} · ${row.term_label}`,
                        node('p', {}, `${L.pending_total}: ${money(row.pending_minor, row.currency)}`),
                        v.button(L.view, () => term(row, () => mount(body, target, row.id)), false,
                            { 'data-owner-billing-row': row.id }))),
                    ...(data.items.length ? [] : [node('p', {}, L.empty)]));
                navigation(v, target, data.next_after, load);
                focusRow(v, focus, L.owner_missing_bill);
            }, () => load(target, focus));
        v.start(() => load(source, selected));
    }

    function term(bill, back, source = first(), selected = null, host = null) {
        const body = host || ui.open(L.title);
        if (!body.isConnected) return;
        const v = view(body, () => {
            const modal = body.closest('.modal');
            if (modal?.classList.contains('show')) modal.addEventListener('hidden.bs.modal', back, { once: true });
            else back();
            ui.close?.();
        });
        const load = (target = source, focus = null) => v.run(path(`bills/${bill.id}/`, 'invoice_after', target.after),
            data => data?.id === bill.id && data.currency === bill.currency && text(data.term_label) && lines(data.lines)
                && page(data.invoices, data.next_invoice_after, target, invoiceRow),
            data => {
                v.content.replaceChildren(node('p', { class: 'form-text' }, L.pending_notice), node('h3', { class: 'h6' }, data.term_label),
                    ...data.lines.map(line => card(line.name, node('p', {}, money(line.minor, data.currency)))),
                    v.button(ui.refundLabels.view_bill, () => window.createTuitionRefunds({ node, request, task,
                        staff: false, labels: ui.refundLabels, open: ui.open }).list(() => term(bill, back, target), bill.id)),
                    v.button(ui.planLabels.title, () => window.createPaymentPlans({ node, request, task, staff: false,
                        active: ui.active, labels: ui.planLabels, open: ui.open,
                        openInvoice: (invoiceId, goBack) => invoice(bill, invoiceId, goBack, ui.planLabels.back_plan),
                    }).show(bill.id, () => term(bill, back, target))),
                    node('h3', { class: 'h5' }, L.invoices),
                    ...data.invoices.map(row => card(row.reference,
                        node('p', {}, `${row.issued_at.slice(0, 10)} · ${money(row.total_minor, data.currency)}`),
                        v.button(L.invoice, () => invoice(bill, row.id, () => term(bill, back, target, row.id, body),
                            L.back_bill, row.reference, body), false, { 'data-owner-billing-row': row.id }))),
                    ...(data.invoices.length ? [] : [node('p', {}, L.empty)]));
                navigation(v, target, data.next_invoice_after, load);
                focusRow(v, focus, L.owner_missing_invoice);
            }, () => load(target, focus));
        v.start(() => load(source, selected));
    }

    function invoice(bill, invoiceId, back, backLabel, reference = null, host = null) {
        const body = host || ui.open(L.invoice);
        if (!body.isConnected) return;
        const v = view(body, back, backLabel, L.invoice);
        const load = () => v.run(`invoices/${invoiceId}/`, data => id(invoiceId) && data?.id === invoiceId && data.bill_id === bill.id
            && data.currency === bill.currency && text(data.reference) && (reference === null || reference === data.reference)
            && text(data.recipient?.name) && text(data.term_label) && instant(data.issued_at) && due(data.due_on)
            && minor(data.total_minor) && lines(data.lines)
            && data.lines.reduce((sum, item) => sum + item.minor, 0) === data.total_minor, data => {
            const facts = node('dl', { class: 'detail-list text-break' });
            for (const [label, value] of [[L.reference, data.reference], [L.student, data.recipient.name],
                [L.term, data.term_label], [L.issued, data.issued_at], [L.due_on, data.due_on],
                [L.total, money(data.total_minor, data.currency)]]) facts.append(node('dt', {}, label), node('dd', {}, value));
            v.content.replaceChildren(node('h2', { class: 'h5' }, L.invoice), facts,
                ...data.lines.map(line => card(line.name, node('p', {}, money(line.minor, data.currency)))),
                node('a', { class: 'btn btn-outline-primary', href: `/portal/api/tuition/invoices/${invoiceId}/print/`,
                    target: '_blank', rel: 'noopener noreferrer' }, L.print));
            v.controls.replaceChildren(v.button(L.owner_refresh, load));
            v.say(L.owner_loaded);
        }, load);
        if (id(invoiceId)) v.start(load);
        else v.say(L.owner_denied, true);
    }
    return { mount };
};
