window.createPaymentActivity = function (ui) {
    "use strict";
    const { node, request, task, labels: L } = ui;
    const active = body => window.privateWorkflowActive(body);
    const button = (label, run, icon) => node("button", { type: "button", class: "btn btn-outline-primary me-2 mb-2",
        onclick: (event) => {
            const control = event.currentTarget;
            if (active(control) && !control.disabled) return task(run, control);
        } }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const money = (minor, currency) => new Intl.NumberFormat(undefined, { style: "currency", currency })
        .format(minor / 10 ** new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits);
    const controls = body => window.createPrivateDecisionControls({ node, task, root: body,
        status: node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }),
        onDenied: () => {
            body.removeAttribute('data-private-confirmation-pending');
            ui.invalidate?.(body, { retiredTitle: L.title });
        },
    });
    const idValid = id => typeof id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(id);
    const minorValid = value => Number.isSafeInteger(value) && value >= 0;
    const denied = error => [401,403,404].includes(error.status);
    const receiptStates = ['queued','sending','sent','uncertain','failed'];
    const eligible = receipt => receipt && ['sent','uncertain','failed'].includes(receipt.status);
    const targetPath = ({kind,id,after}) => `${ui.prefix}/payment-activity/${kind}/${encodeURIComponent(id)}/`
        + (after ? `?after=${encodeURIComponent(after)}` : '');

    async function ready(body) {
        const surface = body.closest('.modal, .offcanvas'), modal = surface?.classList.contains('modal') ? surface : null;
        surface?.addEventListener(modal ? 'hidden.bs.modal' : 'hidden.bs.offcanvas', () => {
            if (body.isConnected) body.replaceChildren();
        }, { once: true });
        if (modal && !modal.classList.contains('show')) await new Promise(resolve => {
            const done = () => { modal.removeEventListener('shown.bs.modal', done); modal.removeEventListener('hide.bs.modal', done); resolve(); };
            modal.addEventListener('shown.bs.modal', done); modal.addEventListener('hide.bs.modal', done);
        });
    }
    function validPage(data, context) {
        const source = data?.target;
        const channel = ui.prefix === '/sis' ? 'staff' : 'owner';
        if (source?.kind !== context.kind || source.id !== context.id || source.channel !== channel || source.after !== context.after
            || channel === 'staff' && (source.student_id !== context.student
                || (context.kind === 'account' || context.student !== null) && !idValid(context.student))
            || channel === 'staff' && context.kind === 'fee' && (!idValid(context.person)
                || source.person_id !== context.person || (source.linked_student_id ?? null) !== context.linkedStudent
                || context.linkedStudent !== null && (!idValid(context.linkedStudent) || context.student !== null))
            || !minorValid(data.held_minor) || !Array.isArray(data.items) || data.items.length > 20) return false;
        let cursor = context.after;
        const receipts = new Set();
        for (const row of data.items) {
            if (!idValid(row?.id) || cursor !== null && row.id >= cursor || typeof row.currency !== 'string'
                || !/^[A-Z]{3}$/.test(row.currency) || !['card','ach'].includes(row.collection)
                || !['open','reserved','processing','received','paid','cancelled','expired','review','returned','return_review','return_pending'].includes(row.state)
                || !['owner','payer'].includes(row.origin) || typeof row.can_retry !== 'boolean' || !minorValid(row.authorized_minor)
                || (row.posted_payment !== undefined && (channel !== 'owner' || context.kind !== 'account' || row.posted_payment !== true))
                || (row.fee_payment_version !== undefined && (channel !== 'owner' || context.kind !== 'fee'
                    || !Number.isSafeInteger(row.fee_payment_version) || row.fee_payment_version < 2 || row.fee_payment_version > 200))
                || ![row.capture_minor,row.received_minor].every(value => value === null || minorValid(value))
                || !Array.isArray(row.receipts) || row.receipts.length > 2) return false;
            cursor = row.id;
            for (const receipt of row.receipts) {
                if (!idValid(receipt?.id) || receipts.has(receipt.id) || !['student','payer'].includes(receipt.role)
                    || !receiptStates.includes(receipt.status) || !minorValid(receipt.version)) return false;
                receipts.add(receipt.id);
            }
        }
        return data.next_after === null || data.items.length === 20 && cursor === data.next_after;
    }
    function read(body, recovery, context) {
        return recovery.guard(async () => {
            const data = await request(targetPath(context));
            if (!active(body)) return null;
            if (!validPage(data, context)) throw Object.assign(new Error(L.denied), { status: 403 });
            return data;
        });
    }
    async function open(kind, id, back = null, student = null, person = null, linkedStudent = null, openStatement = null) {
        if (!['account','fee'].includes(kind) || !idValid(id)) return;
        await openPage({ kind, id, back, student, person, linkedStudent, openStatement, after: null, trail: [] });
    }
    async function openPage(initial, observed = null, returnTo = null) {
        const body = ui.open(L.title);
        const recovery = controls(body);
        const feedback = node('p', { class: 'form-text', role: 'status', tabindex: '-1' });
        const host = node('div');
        const retryHost = node('div');
        let busy = false, accepted = null;
        const tell = (message, focus = false, error = false) => {
            feedback.setAttribute('role', error ? 'alert' : 'status');
            feedback.textContent = message;
            if (focus) feedback.focus();
        };
        if (initial.back) body.append(button(L.back, initial.back, 'arrow-left'));
        body.append(node('p', { class: 'form-text' }, L.intro),feedback,retryHost,host);
        await ready(body);
        if (!active(body)) return;

        async function load(context, options = {}) {
            if (!active(body) || !body.contains(host) || busy) return;
            busy = true;
            ui.clearStudentPrivacy?.(body);
            retryHost.replaceChildren();
            tell(L.loading_page, !!options.focus);
            try {
                const data = options.observed ?? await read(body,recovery,context);
                if (!active(body) || !body.contains(host) || !data) return;
                if (context.student || context.linkedStudent) {
                    ui.setStudentPrivacy?.(body, context.student || context.linkedStudent, context.person);
                }
                accepted = context;
                host.replaceChildren();
                const focus = render(data, context, options.returnTo);
                tell(options.returnTo && !focus
                    ? options.returnTo.postedPayment ? L.posting_absent : L.receipt_absent : '', !!options.focus && !focus);
                focus?.focus();
            } catch (error) {
                if (!active(body) || !body.contains(host) || denied(error)) return;
                const retry = button(accepted ? L.retry_read : L.refresh,
                    () => load(context, { ...options, focus: true, observed: null }), 'arrow-clockwise');
                retryHost.replaceChildren(retry);
                tell(accepted ? L.page_retained : L.read_failed, true, true);
            } finally {
                busy = false;
            }
        }

        function render(data, context, selected) {
            const refresh = button(L.refresh, () => load(context, {focus:true}), 'arrow-clockwise');
            host.append(refresh);
            if (context.after !== null) host.append(button(L.first,
                () => load({...context,after:null,trail:[]}, {focus:true}), 'skip-backward'));
            if (data.held_minor > 0) host.append(node('p', { class: 'alert alert-info mt-3', role: 'status' },L.held));
            let focused = null;
            if (context.kind === 'account' && ui.prefix === '/portal/api' && context.openStatement) {
                const statement = button(L.statement, () => {
                    if (busy || accepted !== context) return;
                    return context.openStatement(() => openPage(context, null, { statement: true }));
                }, 'journal-text');
                host.append(statement);
                if (selected?.statement) focused = statement;
            }
            for (const row of data.items) {
                const bank = row.collection === 'ach';
                const stateLabel = bank && row.state === 'reserved' ? L.bank_reserved
                    : bank && row.state === 'cancelled' ? L.bank_cancelled : L[row.state];
                const heading = node('h3', { class: 'h6', tabindex: '-1' },stateLabel);
                const inner = node('div', { class: 'card-body' },heading);
                if (bank) inner.append(node('p', { class: 'form-text' },L.ach),node('p', { class: 'form-text' },L.bank_help));
                const amounts = node('dl', { class: 'detail-list' });
                for (const [key,label] of [['authorized_minor',L.quoted],['capture_minor',L.capture],['received_minor',L.received_amount]]) {
                    if (row[key] !== null) amounts.append(node('dt',{},label),node('dd',{},money(row[key],row.currency)));
                }
                inner.append(amounts);
                if (row.posted_payment && context.openStatement) {
                    const posting = button(L.view_posting, () => {
                        if (busy || accepted !== context) return;
                        return context.openStatement(() => openPage(context, null, { postedPayment: row.id }), row.id);
                    }, 'journal-text');
                    inner.append(posting);
                    if (selected?.postedPayment === row.id) focused = posting;
                }
                if (row.fee_payment_version && ui.openFeePayment) {
                    const posting = button(L.view_fee_payment, () => {
                        if (busy || accepted !== context) return;
                        return ui.openFeePayment(context.id, row.fee_payment_version, row.currency,
                            () => openPage(context, null, { postedPayment: row.id }));
                    }, 'journal-text');
                    inner.append(posting);
                    if (selected?.postedPayment === row.id) focused = posting;
                }
                const R = ui.receiptLabels;
                if (R) inner.append(node('p', { class: 'form-text' },R[`origin_${row.origin}`]));
                if (R && row.receipts.length) {
                    inner.append(node('h4', { class: 'h6 mt-3' }, R.receipts));
                    for (const receipt of row.receipts) {
                        const isSelected = selected?.id === receipt.id && selected?.payment === row.id;
                        const state = node('p', {tabindex:'-1'},`${R[receipt.role]} · ${R[receipt.status]}`);
                        const entry = node('section', { class: 'bg-white border rounded p-3 mb-2' },state);
                        let action = null;
                        if (ui.prefix === '/sis' && ui.canResend?.() && eligible(receipt)) {
                            action = button(R.resend, () => {
                                if (busy || accepted !== context) return;
                                return resend(receipt,{...context,payment:row.id});
                            }, 'envelope-arrow-up');
                            entry.append(action);
                        }
                        if (isSelected) focused = action || state;
                        inner.append(entry);
                    }
                }
                if (row.state === 'review' || row.state === 'return_review') inner.append(node('p', { class: 'form-text' },L.review_help));
                if (row.can_retry) inner.append(button(L.retry, async () => {
                    if (busy || accepted !== context) return;
                    try {
                        await recovery.guard(async () => {
                            try {
                                await request(`${ui.prefix}/payment-activity/${encodeURIComponent(row.id)}/retry/`, 'POST', {});
                            } catch (error) {
                                if (active(body) && body.contains(inner)) throw error;
                            }
                        });
                        if (active(body) && body.contains(inner)) inner.append(node('p', { class: 'alert alert-info mt-2', role: 'status' },L.queued));
                    } catch (error) {
                        if (active(body) && body.contains(inner) && !denied(error)) tell(L.verify_failed, true, true);
                    }
                }, 'arrow-repeat'));
                host.append(node('section', { class: 'card bg-white border mt-3' },inner));
            }
            if (!data.items.length) host.append(node('p', { class: 'mt-3' },L.empty));
            if (context.trail.length) host.append(button(L.previous, () => load({
                ...context,after:context.trail.at(-1),trail:context.trail.slice(0,-1),
            }, {focus:true}), 'chevron-left'));
            if (data.next_after && context.trail.length < 49) host.append(button(L.next, () => load({
                ...context,after:data.next_after,trail:[...context.trail,context.after],
            }, {focus:true}), 'chevron-right'));
            else if (data.next_after) host.append(node('p',{},L.page_bound));
            return focused;
        }
        await load(initial,{observed,returnTo,focus:returnTo !== null});
    }
    async function resend(receipt, context, retainedReason = '') {
        const R = ui.receiptLabels, body = ui.open(R.resend), recovery = controls(body);
        if (context.student || context.linkedStudent) {
            ui.setStudentPrivacy?.(body, context.student || context.linkedStudent, context.person);
        }
        const selected = {id:receipt.id,payment:context.payment};
        body.append(button(L.back, () => {
            if (recovery.pending) { body.querySelector('[role="alert"], [role="status"]')?.focus(); return; }
            return openPage(context,null,selected);
        }, 'arrow-left'), node('p', { class: 'form-text' }, R.resend_warning));
        const form = node('form'), reason = node('textarea', { id: 'payment-receipt-reason', name: 'reason', class: 'form-control', required: true, maxLength: 2000, rows: 4, value: retainedReason });
        form.append(node('label', { for: reason.id, class: 'form-label' }, R.resend_reason), reason);
        await ready(body); if (!active(body)) return;
        const current = accepted => recovery.guard(async () => {
            const data = await read(body,recovery,context);
            if (!active(body) || !data) return null;
            let latest = null;
            for (const row of data.items) for (const item of row.receipts) if (item.id === receipt.id) {
                if (row.id !== context.payment || item.role !== receipt.role) {
                    throw Object.assign(new Error(recovery.labels.denied), { status: 403 });
                }
                if (item.version < receipt.version || accepted && item.version === receipt.version
                    || accepted?.version && (item.version < accepted.version
                        || item.version === accepted.version && item.status !== accepted.status)) {
                    throw Object.assign(new Error(L.read_failed), { status: 409 });
                }
                latest = item;
            }
            if (accepted && latest === null) throw Object.assign(new Error(L.read_failed), { status: 409 });
            return { data, receipt:latest };
        });
        const matchesAttempt = (saved, reviewed) => saved?.receipt_id === receipt.id && saved.payment_id === context.payment
            && saved.attempt_id === reviewed.attempt_id && saved.role === receipt.role
            && Number.isSafeInteger(saved.version) && saved.version > receipt.version && receiptStates.includes(saved.status);
        window.mountPrivateReviewForm({ node, request, task, button, root: body, form, controls: recovery,
            labels: { review: R.review_resend, confirm: R.confirm_resend, refresh: R.refresh_receipt },
            readRecovery: {label:R.retry_activity,message:R.resend_recorded}, protectNavigation: true,
            checkSaved: {
                label: R.check_resend, failed: R.resend_unverified,
                read: async reviewed => {
                    const saved = await request('/sis/payment-receipts/status/', 'POST', { review_token: reviewed.review_token });
                    if (!matchesAttempt(saved, reviewed)) throw new Error(R.resend_unverified);
                    return saved;
                },
            },
            capture: () => ({ reason: reason.value }),
            refresh: async draft => {
                const latest = await current(); if (!active(body) || !latest) return;
                if (eligible(latest.receipt)) await resend(latest.receipt, context, draft.reason);
                else await openPage(context,latest.data,selected);
            },
            send: () => recovery.guard(async () => {
                const preview = await request(`/sis/payment-receipts/${encodeURIComponent(receipt.id)}/review/`, 'POST', { version: receipt.version, reason: reason.value });
                if (preview?.role !== receipt.role || preview.receipt_id !== receipt.id || preview.payment_id !== context.payment
                    || !idValid(preview.attempt_id) || preview.version !== receipt.version || preview.reason !== reason.value.trim()
                    || typeof preview.review_token !== 'string' || !preview.review_token) {
                    throw Object.assign(new Error(recovery.labels.denied), {status:403});
                }
                return preview;
            }),
            comparison: r => [node('section', { class: 'card bg-white border mt-3' }, node('div', { class: 'card-body text-break' }, node('p', {}, R[r.role]), node('p', {}, r.reason)))],
            commit: async (proof, reviewed) => {
                const response = await request('/sis/payment-receipts/confirm/', 'POST', { review_token: proof });
                if (!matchesAttempt(response, reviewed)) throw new Error(R.resend_unverified);
                return response;
            },
            current,
            saved: latest => openPage(context,latest.data,selected),
        });
    }
    return { open };
};
