/* Owner tuition browsing reads only the selected page or invoice, without changing financial facts. */
window.createTuitionInvoices = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui;
    let directory = null;
    const clearDirectory = () => { if (directory?.active()) directory.deny(false); };
    const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
        node, request, task, labels: L, onDenied: clearDirectory,
    });
    const text = value => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= 500;
    const minor = value => Number.isSafeInteger(value) && value >= 0;
    const currency = value => typeof value === 'string' && /^[A-Z]{3}$/.test(value);
    const instant = value => typeof value === 'string' && value.length <= 40 && Number.isFinite(Date.parse(value));
    const due = value => typeof value === 'string' && /^\d{4}-\d\d-\d\d$/.test(value) && instant(value)
        && new Date(value).toISOString().slice(0, 10) === value;
    const lines = items => Array.isArray(items) && items.length <= 100
        && items.every(item => text(item?.name) && minor(item.minor));
    const billRow = row => id(row?.id) && text(row.student_label) && text(row.term_label)
        && currency(row.currency) && minor(row.pending_minor);
    const invoiceRow = row => id(row?.id) && text(row.reference) && instant(row.issued_at) && minor(row.total_minor);
    const money = (value, code) => {
        const format = new Intl.NumberFormat(undefined, { style: 'currency', currency: code });
        return format.format(value / 10 ** format.resolvedOptions().maximumFractionDigits);
    };
    const card = (title, ...children) => node('section', { class: 'card bg-white border mb-3' },
        node('div', { class: 'card-body text-break' }, node('h3', { class: 'h6' }, title), ...children));
    const path = (base, name, after) => after === null ? base : `${base}?${new URLSearchParams({ [name]: after })}`;
    const issuedLine = (line, currency) => {
        const facts = node('dl', { class: 'detail-list' });
        const adjusted = minor(line.quoted_minor) && line.quoted_minor !== line.minor;
        if (adjusted) facts.append(node('dt', {}, L.quoted), node('dd', {}, money(line.quoted_minor, currency)));
        facts.append(node('dt', {}, L.invoiced_amount), node('dd', {}, money(line.minor, currency)));
        return card(line.name, ...window.tuitionCalculation.feeDetails(line, currency, node, money, L),
            ...window.tuitionCalculation.capDetails(line, currency, node, money, L), facts,
            ...(adjusted && line.minor === 0 ? [node('p', { class: 'form-text' }, L.excluded_line)] : []));
    };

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

    function term(bill, back, source = first(), selected = null, host = null, returnAction = null) {
        const body = host || ui.open(L.title);
        if (!body.isConnected) return;
        const v = view(body, () => {
            const modal = body.closest('.modal');
            if (modal?.classList.contains('show')) modal.addEventListener('hidden.bs.modal', back, { once: true });
            else back();
            ui.close?.();
        });
        const load = (target = source, focus = null, action = null) => v.run(path(`bills/${bill.id}/`, 'invoice_after', target.after),
            data => data?.id === bill.id && data.currency === bill.currency && text(data.term_label) && lines(data.lines)
                && window.tuitionCalculation.valid(data)
                && (data.account_id == null || id(data.account_id))
                && page(data.invoices, data.next_invoice_after, target, invoiceRow),
            data => {
                const invoiceScope = { ...bill, account_id: data.account_id };
                const refunds = v.button(ui.refundLabels.view_bill, () => window.createTuitionRefunds({ node, request, task,
                    staff: false, labels: ui.refundLabels, billingLabels: L, open: ui.open, onOwnerDenied: clearDirectory,
                    openInvoice: (invoiceId, goBack, host) => invoice(invoiceScope, invoiceId, goBack, ui.refundLabels.back_credit_detail, null, host),
                })
                    .list(() => term(bill, back, target, null, null, 'refunds'), bill.id, null, bill.currency));
                const plan = v.button(ui.planLabels.title, () => window.createPaymentPlans({ node, request, task, staff: false,
                    active: ui.active, labels: ui.planLabels, open: ui.open,
                    openInvoice: (invoiceId, goBack) => invoice(invoiceScope, invoiceId, goBack, ui.planLabels.back_plan),
                }).show(bill.id, () => term(bill, back, target, null, null, 'plan')));
                v.content.replaceChildren(node('p', { class: 'form-text' }, L.pending_notice), node('h3', { class: 'h6' }, data.term_label),
                    window.tuitionCalculation.render(data, node, money, L),
                    ...(data.adjustment_minor ? [node('p', { class: 'alert alert-warning', role: 'status' },
                        L.adjustment.replace('{amount}', money(data.adjustment_minor, data.currency)))] : []),
                    node('p', { class: 'fw-semibold' }, L.pending_total + ' · ' + money(data.pending_minor, data.currency)),
                    ...data.lines.map(line => card(line.name,
                        ...window.tuitionCalculation.feeDetails(line, data.currency, node, money, L),
                        node('p', {}, money(line.minor, data.currency)))),
                    refunds, plan,
                    node('h3', { class: 'h5' }, L.invoices),
                    ...data.invoices.map(row => card(row.reference,
                        node('p', {}, `${row.issued_at.slice(0, 10)} · ${money(row.total_minor, data.currency)}`),
                        v.button(L.invoice, () => invoice(invoiceScope, row.id, () => term(bill, back, target, row.id, body),
                            L.back_bill, row.reference, body), false, { 'data-owner-billing-row': row.id }))),
                    ...(data.invoices.length ? [] : [node('p', {}, L.empty)]));
                navigation(v, target, data.next_invoice_after, load);
                focusRow(v, focus, L.owner_missing_invoice);
                if (action) (action === 'plan' ? plan : refunds).focus();
            }, () => load(target, focus, action));
        v.start(() => load(source, selected, returnAction));
    }

    function invoice(bill, invoiceId, back, backLabel, reference = null, host = null, returning = false) {
        const body = host || ui.open(L.invoice);
        if (!body.isConnected) return;
        const v = view(body, back, backLabel, L.invoice);
        const load = () => v.run(`invoices/${invoiceId}/`, data => id(invoiceId) && data?.id === invoiceId && data.bill_id === bill.id
            && data.currency === bill.currency && text(data.reference) && (reference === null || reference === data.reference)
            && text(data.recipient?.name) && text(data.term_label) && instant(data.issued_at) && due(data.due_on)
            && (data.account_id == null || (id(data.account_id)
                && (!id(bill.account_id) || data.account_id === bill.account_id)))
            && minor(data.total_minor) && lines(data.lines) && window.tuitionCalculation.validFees(data.lines)
            && window.tuitionCalculation.validInvoiceCaps(data.lines)
            && data.lines.every(item => item.quoted_minor === undefined || minor(item.quoted_minor))
            && data.lines.reduce((sum, item) => sum + item.minor, 0) === data.total_minor, data => {
            const facts = node('dl', { class: 'detail-list text-break' });
            for (const [label, value] of [[L.reference, data.reference], [L.student, data.recipient.name],
                [L.term, data.term_label], [L.issued, data.issued_at], [L.due_on, data.due_on],
                [L.total, money(data.total_minor, data.currency)]]) facts.append(node('dt', {}, label), node('dd', {}, value));
            const statement = data.account_id && data.account_id === bill.account_id
                && ui.statementFor?.(data.account_id, data.currency);
            const openStatement = statement ? v.button(L.open_account,
                () => statement(() => invoice(bill, invoiceId, back, backLabel, data.reference, body, true), body, v.retire)) : null;
            v.content.replaceChildren(node('h2', { class: 'h5' }, L.invoice), facts,
                ...data.lines.map(line => issuedLine(line, data.currency)),
                ...(openStatement ? [openStatement] : []),
                node('a', { class: 'btn btn-outline-primary', href: `/portal/api/tuition/invoices/${invoiceId}/print/`,
                    target: '_blank', rel: 'noopener noreferrer' }, L.print));
            v.controls.replaceChildren(v.button(L.owner_refresh, load));
            v.say(L.owner_loaded);
            if (returning) {
                (openStatement || v.status).focus();
                returning = false;
            }
        }, load);
        if (id(invoiceId)) v.start(load);
        else v.say(L.owner_denied, true);
    }
    return { mount };
};
