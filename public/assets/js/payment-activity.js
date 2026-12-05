window.createPaymentActivity = function (ui) {
    "use strict";
    const { node, request, task, labels: L } = ui;
    const button = (label, run, icon) => node("button", { type: "button", class: "btn btn-outline-primary",
        onclick: (event) => task(run, event.currentTarget) }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const money = (minor, currency) => new Intl.NumberFormat(undefined, { style: "currency", currency })
        .format(minor / 10 ** new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits);
    const active = body => window.privateWorkflowActive(body);
    const controls = body => window.createPrivateDecisionControls({ node, task, root: body,
        status: node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }),
        onDenied: () => body.removeAttribute('data-private-confirmation-pending'),
    });
    async function ready(body) {
        const surface = body.closest('.modal, .offcanvas'), modal = surface?.classList.contains('modal') ? surface : null;
        surface?.addEventListener(modal ? 'hidden.bs.modal' : 'hidden.bs.offcanvas', () => { if (body.isConnected) body.replaceChildren(); }, { once: true });
        if (modal && !modal.classList.contains('show')) await new Promise(resolve => {
            const done = () => { modal.removeEventListener('shown.bs.modal', done); modal.removeEventListener('hide.bs.modal', done); resolve(); };
            modal.addEventListener('shown.bs.modal', done); modal.addEventListener('hide.bs.modal', done);
        });
    }
    async function open(kind, id, back = null, after = null, observed = null) {
        const body = ui.open(L.title);
        if (back) body.append(button(L.back, back, "arrow-left"));
        body.append(node("p", { class: "form-text" }, L.intro));
        const path = `${ui.prefix}/payment-activity/${kind}/${encodeURIComponent(id)}/` + (after ? `?after=${encodeURIComponent(after)}` : '');
        const recovery = controls(body); await ready(body);
        const again = () => open(kind, id, back, after);
        let data;
        try { data = observed ?? await recovery.guard(() => request(path)); }
        catch (error) {
            if (!active(body)) return;
            if (![401, 403, 404].includes(error.status)) body.append(button(L.refresh, again, 'arrow-clockwise'));
            throw Object.assign(new Error([401, 403, 404].includes(error.status) ? recovery.labels.denied : L.denied), { status: error.status });
        }
        if (!active(body)) return;
        body.append(button(L.refresh, again, "arrow-clockwise"));
        if (data.held_minor > 0) body.append(node("p", { class: "alert alert-info mt-3", role: "status" }, L.held));
        for (const row of data.items) {
            const bank = row.collection === "ach", stateLabel = bank && row.state === "reserved" ? L.bank_reserved : bank && row.state === "cancelled" ? L.bank_cancelled : L[row.state];
            const inner = node("div", { class: "card-body" }, node("h3", { class: "h6" }, stateLabel));
            if (bank) inner.append(node("p", { class: "form-text" }, L.ach), node("p", { class: "form-text" }, L.bank_help));
            const list = node("dl", { class: "detail-list" });
            for (const [key, label] of [["authorized_minor", L.quoted], ["capture_minor", L.capture], ["received_minor", L.received_amount]]) {
                if (row[key] !== null) list.append(node("dt", {}, label), node("dd", {}, money(row[key], row.currency)));
            }
            inner.append(list);
            const R = ui.receiptLabels;
            if (R && row.origin) inner.append(node("p", { class: "form-text" }, R[`origin_${row.origin}`]));
            if (R && row.receipts?.length) {
                inner.append(node("h4", { class: "h6 mt-3" }, R.receipts));
                for (const receipt of row.receipts) inner.append(node("section", { class: "bg-white border rounded p-3 mb-2" },
                    node("p", {}, `${R[receipt.role]} · ${R[receipt.status]}`),
                    ...(ui.prefix === "/sis" && ui.canResend?.() && ["sent", "uncertain", "failed"].includes(receipt.status)
                        ? [button(R.resend, () => resend(receipt, { kind, id, back, after, path, payment: row.id }), "envelope-arrow-up")] : [])));
            }

            if (row.state === "review" || row.state === "return_review") inner.append(node("p", { class: "form-text" }, L.review_help));
            if (row.can_retry) inner.append(button(L.retry, async () => {
                await recovery.guard(() => request(`${ui.prefix}/payment-activity/${encodeURIComponent(row.id)}/retry/`, "POST", {}));
                if (active(body) && inner.isConnected) {
                    inner.append(node("p", { class: "alert alert-info mt-2", role: "status" }, L.queued));
                }
            }, "arrow-repeat"));
            body.append(node("section", { class: "card bg-white border mt-3" }, inner));
        }
        if (!data.items.length) body.append(node("p", { class: "mt-3" }, L.empty));
        if (data.next_after) body.append(button(L.next, () => open(kind, id, back, data.next_after), "chevron-right"));
    }
    async function resend(receipt, context, retainedReason = '') {
        const { kind, id, back, after, path, payment } = context;
        const R = ui.receiptLabels, body = ui.open(R.resend), recovery = controls(body);
        body.append(button(L.back, () => {
            if (recovery.pending) { body.querySelector('[role="alert"], [role="status"]')?.focus(); return; }
            return open(kind, id, back, after);
        }, 'arrow-left'), node('p', { class: 'form-text' }, R.resend_warning));
        const form = node('form'), reason = node('textarea', { id: 'payment-receipt-reason', name: 'reason', class: 'form-control', required: true, maxLength: 2000, rows: 4, value: retainedReason });
        form.append(node('label', { for: reason.id, class: 'form-label' }, R.resend_reason), reason);
        await ready(body); if (!active(body)) return;
        const current = () => recovery.guard(async () => {
            const data = await request(path);
            let latest = null;
            for (const row of data.items) for (const item of row.receipts || []) if (item.id === receipt.id) {
                if (row.id !== payment || item.role !== receipt.role || !Number.isInteger(item.version) || item.version < 0) {
                    throw Object.assign(new Error(recovery.labels.denied), { status: 403 });
                }
                latest = item;
            }
            return { data, receipt: latest };
        });
        window.mountPrivateReviewForm({ node, request, task, button, root: body, form, controls: recovery,
            labels: { review: R.review_resend, confirm: R.confirm_resend, refresh: R.refresh_receipt },
            capture: () => ({ reason: reason.value }),
            refresh: async draft => {
                const latest = await current(); if (!active(body)) return;
                if (latest.receipt && ['sent', 'uncertain', 'failed'].includes(latest.receipt.status)) await resend(latest.receipt, context, draft.reason);
                else await open(kind, id, back, after, latest.data);
            },
            send: () => recovery.guard(() => request(`/sis/payment-receipts/${encodeURIComponent(receipt.id)}/review/`, 'POST', { version: receipt.version, reason: reason.value })),
            comparison: r => [node('section', { class: 'card bg-white border mt-3' }, node('div', { class: 'card-body text-break' }, node('p', {}, R[r.role]), node('p', {}, r.reason)))],
            commit: proof => request('/sis/payment-receipts/confirm/', 'POST', { review_token: proof }),
            current,
            saved: latest => open(kind, id, back, after, latest.data),
        });
    }
    return { open };
};
