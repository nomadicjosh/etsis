window.createPaymentActivity = function (ui) {
    "use strict";
    const { node, request, task, labels: L } = ui;
    const button = (label, run, icon) => node("button", { type: "button", class: "btn btn-outline-primary",
        onclick: (event) => task(run, event.currentTarget) }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const money = (minor, currency) => new Intl.NumberFormat(undefined, { style: "currency", currency })
        .format(minor / 10 ** new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits);
    async function open(kind, id, back = null, after = null) {
        const body = ui.open(L.title);
        if (back) body.append(button(L.back, back, "arrow-left"));
        body.append(node("p", { class: "form-text" }, L.intro));
        const path = `${ui.prefix}/payment-activity/${kind}/${encodeURIComponent(id)}/`;
        let data;
        try { data = await request(path + (after ? `?after=${encodeURIComponent(after)}` : "")); }
        catch (error) {
            if (body.isConnected) body.replaceChildren(node("p", { class: "alert alert-warning", role: "status" }, L.denied));
            throw error;
        }
        if (!body.isConnected) return;
        const again = () => open(kind, id, back, after);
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
                        ? [button(R.resend, () => resend(receipt, again), "envelope-arrow-up")] : [])));
            }

            if (row.state === "review" || row.state === "return_review") inner.append(node("p", { class: "form-text" }, L.review_help));
            if (row.can_retry) inner.append(button(L.retry, async () => {
                await request(`${ui.prefix}/payment-activity/${encodeURIComponent(row.id)}/retry/`, "POST", {});
                if (body.isConnected) {
                    inner.append(node("p", { class: "alert alert-info mt-2", role: "status" }, L.queued));
                }
            }, "arrow-repeat"));
            body.append(node("section", { class: "card bg-white border mt-3" }, inner));
        }
        if (!data.items.length) body.append(node("p", { class: "mt-3" }, L.empty));
        if (data.next_after) body.append(button(L.next, () => open(kind, id, back, data.next_after), "chevron-right"));
    }
    async function resend(receipt, back) {
        const R = ui.receiptLabels, body = ui.open(R.resend); body.append(button(L.back, back, "arrow-left"), node("p", { class: "form-text" }, R.resend_warning));
        const form = node("form"), reason = node("textarea", { id: "payment-receipt-reason", class: "form-control", required: true, maxLength: 2000, rows: 4 });
        const submit = node("button", { type: "submit", class: "btn btn-primary mt-3" }, R.review_resend), preview = node("div", { "aria-live": "polite" });
        form.append(node("label", { for: reason.id, class: "form-label" }, R.resend_reason), reason, submit); body.append(form, preview);
        let revision = 0, proof = null; form.addEventListener("input", () => { revision++; proof = null; preview.replaceChildren(); });
        form.addEventListener("submit", e => { e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => { const seq = revision, r = await request(`/sis/payment-receipts/${receipt.id}/review/`, "POST", { version: receipt.version, reason: reason.value });
                if (!body.isConnected || seq !== revision) return; proof = r.review_token;
                const confirm = button(R.confirm_resend, async () => { if (!proof) return;
                    try { await request('/sis/payment-receipts/confirm/', "POST", { review_token: proof }); if (body.isConnected) await back(); }
                    catch (error) { proof = null; preview.replaceChildren(); throw error; } }, "envelope-arrow-up");
                preview.replaceChildren(node("section", { class: "card bg-white border mt-3" }, node("div", { class: "card-body" },
                    node("p", {}, R[r.role]), node("p", {}, r.reason), confirm))); confirm.focus(); }, submit); });
    }
    return { open };
};
