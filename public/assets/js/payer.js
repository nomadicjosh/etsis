(() => {
    "use strict";
    let token = location.hash ? location.hash.slice(1) : null;
    history.replaceState(null, "", location.pathname);
    document.addEventListener("DOMContentLoaded", async () => {
        const L = JSON.parse(document.getElementById('payer-config').textContent), body = document.getElementById('payer-content'), feedback = document.getElementById('payer-feedback');
        const node = (tag, attrs = {}, ...children) => { const e = document.createElement(tag);
            for (const [k, v] of Object.entries(attrs)) { if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else if (k in e) e[k] = v; else e.setAttribute(k, String(v)); }
            for (const child of children.flat()) if (child != null) e.append(child instanceof Node ? child : document.createTextNode(String(child))); return e; };
        async function request(path, method = 'GET', data) {
            const response = await fetch(path, { method, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json',
                ...(method === 'GET' ? {} : { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': document.querySelector('#payer-csrf input').value, 'X-Requested-With': 'XMLHttpRequest' }) },
                ...(method === 'GET' ? {} : { body: new URLSearchParams({ _workspace_json: JSON.stringify(data || {}) }) }) });
            const result = await response.json();
            if (!response.ok) { if ([401,403,404].includes(response.status)) body.replaceChildren(); throw new Error(result.error || result.message || L.unavailable); }
            return result;
        }
        async function task(run, control) { if (control) control.disabled = true; feedback.textContent = '';
            try { await run(); } catch (error) { feedback.replaceChildren(node('p', { class: 'alert alert-warning' }, error.message || L.unavailable)); }
            finally { if (control?.isConnected) control.disabled = false; body.setAttribute('aria-busy', 'false'); } }
        const ui = window.createAccountPayments({ node, request, task, labels: L });
        async function render() {
            body.setAttribute('aria-busy', 'true'); const r = await request('/payer/api/state/'); body.replaceChildren();
            if (!r.access_active) body.append(ui.text(L.access_ended));
            if (r.term_label) body.append(ui.card(r.term_label, ui.text(`${L.due}: ${ui.money(r.due_minor, r.currency)}`), ui.text(`${L.available}: ${ui.money(r.available_minor, r.currency)}`)));
            if (r.payment) {
                const bank = r.payment.collection === 'ach', status = bank && r.payment.state === 'reserved' ? 'bank_reserved' : bank && r.payment.state === 'cancelled' ? 'bank_cancelled' : r.payment.state;
                body.append(ui.card(L[status], ui.text(`${L.authorized}: ${ui.money(r.payment.authorized_minor, r.currency)}`),
                    ui.text(`${L.received_amount}: ${ui.money(r.payment.received_minor, r.currency)}`), ...(bank ? [ui.text(L.bank_help)] : [])));
            }
            body.append(...ui.receiptCards(r.receipts));
            const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, ui.button(L.refresh, render, 'arrow-clockwise'));
            if (r.can_resume) controls.append(ui.button(L.resume, async () => {
                const checkout = await request('/payer/api/checkout/', 'POST', { resume: true });
                if (body.isConnected) ui.redirect(checkout.url);
            }, 'shield-lock'));
            if (r.payment?.can_verify) controls.append(ui.button(L.verify, async () => { await request('/payer/api/verify/', 'POST', {}); feedback.textContent = L.verification_queued; await render(); }, 'arrow-repeat'));
            if (r.can_next) controls.append(ui.button(L.next_payment, async () => { await request('/payer/api/next/', 'POST', {}); await render(); }, 'plus-circle'));
            body.append(controls);
            if (r.can_start) ui.checkoutForm(body, r, choices => request('/payer/api/checkout/', 'POST', choices));
            else if (!r.payment && r.access_active) body.append(ui.text(r.available_minor === 0 ? L.zero : L.disabled));
            body.setAttribute('aria-busy', 'false');
        }
        await task(async () => { if (token) { const once = token; token = null; await request('/payer/api/session/', 'POST', { token: once }); } await render(); });
    });
})();
