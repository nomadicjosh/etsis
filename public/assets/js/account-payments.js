window.createAccountPayments = function (ui) {
    "use strict";
    const { node, request, task, labels: L } = ui;
    let serial = 0;
    const digits = currency => new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits;
    const money = (v, currency) => new Intl.NumberFormat(undefined, { style: "currency", currency }).format(v / 10 ** digits(currency));
    const text = value => node("p", { class: "form-text text-break" }, value);
    const card = (title, ...children) => node("section", { class: "card bg-white border mb-3" }, node("div", { class: "card-body text-break" }, node("h3", { class: "h6" }, title), ...children));
    const button = (label, run, icon = "arrow-right") => node("button", { type: "button", class: "btn btn-outline-primary",
        onclick: e => task(run, e.currentTarget) }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const actions = (...children) => node("div", { class: "d-flex flex-wrap gap-2 mb-3" }, ...children);
    function parse(value, currency) {
        const n = digits(currency), pattern = new RegExp(`^\\d+(?:\\.\\d{1,${Math.max(1, n)}})?$`);
        if (!pattern.test(value) || (n === 0 && value.includes("."))) throw new Error(L.amount_error);
        const [whole, fraction = ""] = value.split(".");
        if (whole.length > 12) throw new Error(L.amount_error);
        const amount = BigInt(whole) * 10n ** BigInt(n) + BigInt(fraction.padEnd(n, "0") || "0");
        if (amount < 1n || amount > 2000000000n) throw new Error(L.amount_error); return Number(amount);
    }
    function redirect(value) {
        const url = new URL(value);
        if (url.protocol !== "https:" || url.hostname !== "checkout.stripe.com" || url.username || url.password) throw new Error(L.unavailable);
        if (ui.redirect) ui.redirect(url.href); else location.assign(url.href);
    }
    function checkoutForm(body, data, send) {
        const methods = data.methods || [];
        if (!methods.length) { body.append(text(L.disabled)); return; }
        const form = node("form", { class: "record-form" }), key = `account-checkout-${++serial}`, preview = node("div", { "aria-live": "polite" });
        const method = node('select', { id: `${key}-collection`, class: 'form-select', required: true },
            ...(methods.length > 1 ? [node('option', { value: '' }, L.method_choose)] : []),
            ...methods.map(value => node('option', { value }, L[`method_${value}`])));
        const methodHelp = text('');
        const showMethod = () => { methodHelp.textContent = method.value === 'ach' ? L.bank_help : method.value === 'card' ? L.card_help : L.method_help; };
        method.addEventListener('change', showMethod); showMethod();
        form.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: method.id }, L.method), method, methodHelp));
        const amount = node("input", { id: `${key}-amount`, class: "form-control", type: "number", inputmode: "decimal", required: true,
            min: String(10 ** -digits(data.currency)), max: String(data.available_minor / 10 ** digits(data.currency)), step: String(10 ** -digits(data.currency)),
            value: String(data.available_minor / 10 ** digits(data.currency)) });
        form.append(node("div", { class: "mb-3" }, node("label", { class: "form-label", for: amount.id }, L.amount), amount));
        const flags = {};
        for (const [name, label] of [["email_student", L.email_student], ["email_payer", L.email_payer]]) {
            const input = node("input", { class: "form-check-input", type: "checkbox", id: `${key}-${name}` }); flags[name] = input;
            form.append(node("div", { class: "form-check mb-3" }, input, node("label", { class: "form-check-label", for: input.id }, label)));
        }
        const email = node("input", { id: `${key}-email`, class: "form-control", type: "email", autocomplete: "email", maxLength: 254, disabled: true });
        const emailBox = node("div", { class: "mb-3", hidden: true }, node("label", { class: "form-label", for: email.id }, L.payer_email), email);
        flags.email_payer.addEventListener("change", () => { emailBox.hidden = !flags.email_payer.checked; email.disabled = !flags.email_payer.checked; email.required = flags.email_payer.checked; });
        form.append(emailBox, text(L.email_help), text(L.provider_help));
        const review = node("button", { type: "submit", class: "btn btn-primary" }, L.review_payment); form.append(review); body.append(form, preview);
        let revision = 0;
        const clear = () => { revision++; preview.replaceChildren(); };
        form.addEventListener("input", clear); form.addEventListener("change", clear);
        form.addEventListener("submit", e => {
            e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const amountMinor = parse(amount.value, data.currency); if (amountMinor > data.available_minor) throw new Error(L.amount_error);
                const choices = { amount_minor: amountMinor, email_student: flags.email_student.checked, email_payer: flags.email_payer.checked,
                    payer_email: flags.email_payer.checked ? email.value.trim() : null, collection: method.value };
                const seq = revision, chosen = [choices.email_student ? L.student : null, choices.email_payer ? L.payer : null].filter(Boolean);
                const confirm = button(L.continue, async () => {
                    if (seq !== revision) return;
                    const r = await send(choices); if (body.isConnected && seq === revision) redirect(r.url);
                }, "shield-lock");
                preview.replaceChildren(card(L.review_title, text(L[`method_${choices.collection}`]),
                    text(money(amountMinor, data.currency)), text(choices.collection === 'ach' ? L.bank_help : L.card_help),
                    text(chosen.length ? chosen.join(" · ") : L.no_receipts), confirm)); confirm.focus();
            }, review);
        });
    }
    async function link(account, back) {
        const body = ui.open(L.link_title); if (back) body.append(button(L.back, back, "arrow-left")); body.append(text(L.scope));
        let r;
        try { r = await request(`/portal/api/accounts/${account.id || account}/payer-link/`); }
        catch (error) { if (body.isConnected) body.replaceChildren(text(L.unavailable)); throw error; }
        if (!body.isConnected) return;
        const again = () => link(account, back);
        if (r.url) {
            const input = node("input", { class: "form-control", id: "payer-share-url", type: "url", value: r.url, readOnly: true, autocomplete: "off", spellcheck: false });
            const feedback = node("p", { class: "form-text", role: "status" });
            body.append(card(L.link, node("label", { for: input.id, class: "form-label" }, L.link), input,
                button(L.copy, async () => { try { await navigator.clipboard.writeText(r.url); feedback.textContent = L.copied; }
                    catch (_) { input.focus(); input.select(); feedback.textContent = L.copy_help; } }, "clipboard"), feedback));
        }
        const consent = node("input", { class: "form-check-input", type: "checkbox", id: "payer-share-consent" });
        body.append(node("div", { class: "form-check mb-3" }, consent, node("label", { class: "form-check-label", for: consent.id }, L.consent)), text(L.rotation));
        const preview = node("div", { "aria-live": "polite" }); let revision = 0;
        consent.addEventListener("change", () => { revision++; preview.replaceChildren(); });
        async function review(action) {
            if (action === "regenerate" && !consent.checked) { consent.focus(); consent.setCustomValidity(L.consent); consent.reportValidity(); consent.setCustomValidity(""); return; }
            const seq = revision, result = await request(`/portal/api/accounts/${r.account_id}/payer-link/review/`, "POST", { version: r.version, action, consent: consent.checked });
            if (!body.isConnected || seq !== revision) return;
            const confirm = button(L.confirm_link, async () => { if (seq !== revision) return;
                await request('/portal/api/payer-link/confirm/', "POST", { review_token: result.review_token });
                if (body.isConnected) { ui.notify?.(L.link_saved); await again(); } }, "check2-circle");
            preview.replaceChildren(card(L.review_title, text(action === "revoke" ? L.revoke : L.regenerate), text(L.scope), confirm)); confirm.focus();
        }
        body.append(actions(button(r.url ? L.regenerate : L.create, () => review("regenerate"), "link-45deg"),
            ...(r.url ? [button(L.revoke, () => review("revoke"), "x-circle")] : [])), preview);
    }
    async function ownerPay(account, payment, term, back, pending = null, available = null, methods = []) {
        const body = ui.open(L.payment_title); if (back) body.append(button(L.back, back, "arrow-left"));
        body.append(card(term, text(`${L.due}: ${money(Number(account.balance_minor), account.currency)}`)));
        if (pending) {
            if (pending.collection) body.append(text(L[`method_${pending.collection}`]));
            if (pending.can_resume === false) {
                const heading = pending.state === 'reserved' ? L.bank_reserved : L[pending.state] || L.processing;
                body.append(card(heading, text(money(pending.amount_minor, account.currency)), text(L.payment_wait_help)));
                return;
            }
            body.append(card(L.resume, text(money(pending.amount_minor, account.currency)), text(L.resume_help),
                button(L.continue, async () => {
                    const r = await request('/portal/api/payments/checkout/', "POST", { account_id: account.id, resume: true });
                    if (body.isConnected) redirect(r.url);
                }, "shield-lock")));
            return;
        }
        if (available === 0) { body.append(text(L.payment_wait_help)); return; }
        checkoutForm(body, { currency: account.currency, available_minor: available ?? Number(account.balance_minor), methods }, choices => request('/portal/api/payments/checkout/', "POST", { ...choices, payment_id: payment, account_id: account.id }));
    }
    function receiptCards(rows) { return (rows || []).map(r => card(L[r.role], text(L[r.status]))); }
    return { link, ownerPay, checkoutForm, receiptCards, money, button, card, text, redirect };
};
