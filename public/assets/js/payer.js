(() => {
    "use strict";
    let token = location.hash ? location.hash.slice(1) : null;
    history.replaceState(null, "", location.pathname);
    document.addEventListener("DOMContentLoaded", async () => {
        const L = JSON.parse(document.getElementById('payer-config').textContent), body = document.getElementById('payer-content'), feedback = document.getElementById('payer-feedback');
        let leaving = false, renderVersion = 0, taskVersion = 0, linkVersion = 0, exchanges = Promise.resolve();
        window.addEventListener('pagehide', () => {
            leaving = true; token = null; renderVersion++; taskVersion++; linkVersion++; body.replaceChildren(); feedback.replaceChildren();
        });
        window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
        const node = (tag, attrs = {}, ...children) => { const e = document.createElement(tag);
            for (const [k, v] of Object.entries(attrs)) { if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else if (k in e) e[k] = v; else e.setAttribute(k, String(v)); }
            for (const child of children.flat()) if (child != null) e.append(child instanceof Node ? child : document.createTextNode(String(child))); return e; };
        async function request(path, method = 'GET', data) {
            const response = await fetch(path, { method, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json',
                ...(method === 'GET' ? {} : { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': document.querySelector('#payer-csrf input').value, 'X-Requested-With': 'XMLHttpRequest' }) },
                ...(method === 'GET' ? {} : { body: new URLSearchParams({ _workspace_json: JSON.stringify(data || {}) }) }) });
            let result;
            try { result = await response.json(); }
            catch (_) { throw Object.assign(new Error(L.unavailable), { status: response.status }); }
            if (!response.ok) throw Object.assign(new Error(L.unavailable), { status: response.status });
            return result;
        }
        async function task(run, control) {
            if (leaving) return; const at = ++taskVersion;
            if (control) control.disabled = true; feedback.textContent = '';
            try { await run(); }
            catch (error) { if (!leaving && at === taskVersion) { if ([401, 403, 404].includes(error.status)) body.replaceChildren(); feedback.replaceChildren(node('p', { class: 'alert alert-warning' }, error.message || L.unavailable)); } }
            finally { if (!leaving && at === taskVersion) { if (control?.isConnected) control.disabled = false; body.setAttribute('aria-busy', 'false'); } }
        }
        const ui = window.createAccountPayments({ node, request, task, labels: L, redirect: value => { if (!leaving) location.assign(value); } });
        async function render() {
            if (leaving) return;
            const at = ++renderVersion, current = () => !leaving && at === renderVersion && body.isConnected;
            body.setAttribute('aria-busy', 'true'); let r;
            try { r = await request('/payer/api/state/'); }
            catch (error) { if (!current()) return; if ([401, 403, 404].includes(error.status)) body.replaceChildren(); throw error; }
            if (!current()) return;
            body.replaceChildren();
            if (!r.access_active) body.append(ui.text(L.access_ended));
            if (r.access_active && r.term_label) body.append(ui.card(r.term_label, ui.text(`${L.due}: ${ui.money(r.due_minor, r.currency)}`), ui.text(`${L.available}: ${ui.money(r.available_minor, r.currency)}`)));
            if (r.payment) {
                const bank = r.payment.collection === 'ach', status = bank && r.payment.state === 'reserved' ? 'bank_reserved' : bank && r.payment.state === 'cancelled' ? 'bank_cancelled' : r.payment.state;
                body.append(ui.card(L[status], ui.text(`${L.authorized}: ${ui.money(r.payment.authorized_minor, r.currency)}`),
                    ui.text(`${L.received_amount}: ${ui.money(r.payment.received_minor, r.currency)}`), ...(bank ? [ui.text(L.bank_help)] : [])));
            }
            body.append(...ui.receiptCards(r.receipts));
            const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, ui.button(L.refresh, render, 'arrow-clockwise'));
            if (r.can_resume) controls.append(ui.button(L.resume, async () => {
                const taskAt = taskVersion, renderAt = renderVersion;
                const checkout = await request('/payer/api/checkout/', 'POST', { resume: true });
                if (!leaving && taskAt === taskVersion && renderAt === renderVersion && body.isConnected) ui.redirect(checkout.url);
            }, 'shield-lock'));
            if (r.payment?.can_verify) controls.append(ui.button(L.verify, async () => { const at = taskVersion; await request('/payer/api/verify/', 'POST', {}); if (!leaving && at === taskVersion) { feedback.textContent = L.verification_queued; await render(); } }, 'arrow-repeat'));
            if (r.can_next) controls.append(ui.button(L.next_payment, async () => { const at = taskVersion; await request('/payer/api/next/', 'POST', {}); if (!leaving && at === taskVersion) await render(); }, 'plus-circle'));
            body.append(controls);
            if (r.access_active && r.can_start) ui.checkoutForm(body, r, choices => request('/payer/api/checkout/', 'POST', choices));
            else if (!r.payment && r.access_active) body.append(ui.text(r.available_minor === 0 ? L.zero : L.disabled));
            body.setAttribute('aria-busy', 'false');
        }
        function exchange(value) {
            if (leaving) return;
            const at = ++linkVersion, previous = exchanges; let release;
            exchanges = new Promise(resolve => { release = resolve; });
            renderVersion++; body.replaceChildren(ui.text(L.loading)); body.setAttribute('aria-busy', 'true');
            return task(async () => {
                try {
                    await previous;
                    if (leaving || at !== linkVersion) return;
                    await request('/payer/api/session/', 'POST', { token: value });
                    if (!leaving && at === linkVersion) await render();
                } finally { release(); }
            });
        }
        window.addEventListener('hashchange', () => {
            if (!location.hash) return;
            const value = location.hash.slice(1); history.replaceState(null, '', location.pathname); void exchange(value);
        });
        if (token) { const once = token; token = null; await exchange(once); }
        else await task(render);
    });
})();
