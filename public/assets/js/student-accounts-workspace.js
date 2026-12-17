/* Account reads recover in place; authoritative amounts and payment decisions remain on the server. */
(() => {
    'use strict';
    window.createStudentAccountsWorkspace = ({ node, request, labels: t, renderAccounts, renderStatement, pay,
        refreshContext, openDialog, neutralDialog, closeDialog, active = () => true }) => ({
        mount(container) {
            const root = node('section', { class: 'student-accounts-workspace', 'aria-label': t.title }), body = node('div');
            const status = () => node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text text-break' });
            const message = status();
            let disposed = false, context = null, epoch = 0, contextJob = null, reader = null;
            const live = () => !disposed && active() && window.privateWorkflowActive(root) && !root.closest('[hidden], [inert]');
            const say = (target, value, alert = false) => { target.textContent = value; target.setAttribute('role', alert ? 'alert' : 'status'); if (alert) target.focus({ preventScroll: true }); };
            const pending = () => [...document.querySelectorAll('[data-private-confirmation-pending]')].find(window.privateWorkflowActive);
            const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
            const text = value => typeof value === 'string' && value.length <= 2000;
            const minor = value => Number.isSafeInteger(value) && Math.abs(value) <= 2000000000;
            const positive = value => minor(value) && value >= 0;
            function validAllocations(entry) {
                const links = entry.refund_allocations;
                if (links == null) return true;
                return entry.type === 'refund' && Array.isArray(links) && links.length >= 1 && links.length <= 10
                    && links.every(link => link && id(link.payment_operation_id) && positive(link.amount_minor) && link.amount_minor > 0)
                    && new Set(links.map(link => link.payment_operation_id.toUpperCase())).size === links.length
                    && links.reduce((total, link) => total + link.amount_minor, 0) === entry.minor;
            }
            function validContext(value) {
                return value && id(value.payment_id) && Array.isArray(value.students) && value.students.length <= 20
                    && value.students.every(item => item && id(item.id)) && Array.isArray(value.accounts) && value.accounts.length <= 1000
                    && new Set(value.accounts.map(item => item?.id)).size === value.accounts.length
                    && value.accounts.every(item => item && id(item.id) && id(item.student_id) && id(item.term_id)
                        && value.students.some(student => student.id === item.student_id) && /^[A-Z]{3}$/.test(item.currency) && minor(item.balance_minor));
            }
            function validStatement(value, account) {
                return value && value.id === account.id && value.currency === account.currency && minor(value.balance_minor)
                    && Array.isArray(value.entries) && value.entries.length <= 10000 && value.entries.every(item => item
                        && ['charge', 'charge_credit', 'payment', 'refund'].includes(item.type) && positive(item.minor)
                        && item.currency === account.currency && typeof item.reversed === 'boolean'
                        && (item.linked_refund_minor == null || item.type === 'payment' && positive(item.linked_refund_minor))
                        && (item.charge_source_label == null || text(item.charge_source_label))
                        && (item.registration_price == null || text(item.registration_price.name) && positive(item.registration_price.credits_milli)
                            && positive(item.registration_price.rate_minor) && item.registration_price.currency === account.currency)
                        && validAllocations(item));
            }
            function validPayment(value) {
                return value && typeof value.enabled === 'boolean' && (!value.enabled || Array.isArray(value.methods)
                    && value.methods.length > 0 && value.methods.length <= 2 && new Set(value.methods).size === value.methods.length
                    && value.methods.every(method => ['card', 'ach'].includes(method)) && positive(value.available_minor)
                    && (value.pending === null || value.pending && positive(value.pending.amount_minor)
                        && ['card', 'ach'].includes(value.pending.collection) && (value.pending.state === undefined || text(value.pending.state))
                        && (value.pending.can_resume === undefined || typeof value.pending.can_resume === 'boolean')));
            }
            function control(label, run) {
                const button = node('button', { type: 'button', class: 'btn campus-button-outline mw-100 text-wrap' }, label);
                button.addEventListener('click', () => {
                    if (!live() || button.disabled || !button.isConnected || button.closest('[hidden], [inert]')) return;
                    Promise.resolve().then(run).catch(() => { if (live()) say(message, t.failed, true); });
                }); return button;
            }
            const refresh = control(t.refresh, reload), retry = control(t.retry, reload); retry.hidden = true;
            root.append(refresh, message, retry, body); container.append(root);
            function current(account, turn) {
                if (!live()) { exit(); return false; }
                return epoch === turn && context?.accounts.includes(account);
            }
            function clearReader(value = reader) {
                if (!value) return;
                if (reader === value) reader = null;
                value.job = null;
                value.surface?.removeEventListener('shown.bs.modal', value.shown);
                value.surface?.removeEventListener('hidden.bs.modal', value.closed);
                value.surface?.removeEventListener('close', value.closed);
                if (value.host.isConnected) neutralDialog(t.neutral);
                value.host.replaceChildren();
            }
            function discard() { epoch++; context = null; body.replaceChildren(); }
            function deny(value = reader) {
                contextJob = null; discard(); refresh.disabled = false; retry.hidden = true;
                say(message, t.denied, !value?.host.isConnected);
                if (value?.host.isConnected && window.privateWorkflowActive(value.host)) {
                    clearReader(value); const notice = status(); value.host.append(notice); neutralDialog(t.neutral); say(notice, t.denied, true);
                } else clearReader(value);
            }
            function render(value) {
                if (!live()) return;
                discard(); context = value; const turn = epoch;
                renderAccounts(body, value, {
                    action: (account, run) => (...args) => { if (current(account, turn)) return run(...args); },
                    statement: (account, back = null, target = null, backLabel = t.back_payment_activity, payment = null) => {
                        if (current(account, turn)) show(account, turn, 'statement', back, target, backLabel, payment);
                    },
                    payment: account => { if (current(account, turn)) show(account, turn, 'payment'); },
                });
            }
            async function reload() {
                if (!live() || contextJob) return;
                const blocked = pending(); if (blocked) { blocked.querySelector('[role="alert"], [role="status"]')?.focus(); return; }
                const retryFocused = document.activeElement === retry;
                clearReader(); closeDialog(); discard();
                const job = {}; contextJob = job; refresh.disabled = true; retry.hidden = true; say(message, t.loading);
                if (retryFocused) message.focus({ preventScroll: true });
                try {
                    const value = await refreshContext();
                    if (!live()) { exit(); return; }
                    if (contextJob !== job) return;
                    if (!validContext(value)) { deny(); return; }
                    render(value); say(message, '');
                    if (document.activeElement === message) {
                        const destination = body.querySelector('h2') || body; destination.tabIndex = -1;
                        destination.focus({ preventScroll: true });
                    }
                } catch (error) {
                    if (!live()) { exit(); return; }
                    if (contextJob !== job) return;
                    if ([401, 403, 404].includes(error.status)) deny(); else { retry.hidden = false; say(message, t.failed, true); }
                } finally { if (contextJob === job) { contextJob = null; refresh.disabled = false; } }
            }
            function show(account, turn, kind, back = null, target = null, backLabel = t.back_payment_activity, payment = null) {
                if (!current(account, turn) || reader?.host.isConnected || pending()) return;
                const host = node('section', { class: 'student-account-reader' }), output = node('div'), message = status();
                const value = { host, output, message, account, turn, kind, payment, job: null, started: false, hasReturn: back !== null };
                value.retry = control(t[`${kind}_retry`], () => read(value)); value.retry.hidden = true;
                if (back) host.append(control(backLabel, () => {
                    if (!selected(value)) return;
                    clearReader(value);
                    back();
                }));
                host.append(message, value.retry, output);
                const title = kind === 'statement' ? t.statement_title.replace('{term}', account.term_label) : t.payment_title;
                if (target) {
                    neutralDialog(title);
                    target.replaceChildren(host);
                } else openDialog(title, host);
                reader = value; value.surface = host.closest('dialog, .modal');
                value.ready = !value.surface?.matches('.modal') || value.surface.classList.contains('show');
                value.closed = () => clearReader(value); value.shown = () => { value.ready = true; start(value); };
                value.surface?.addEventListener('shown.bs.modal', value.shown);
                value.surface?.addEventListener('hidden.bs.modal', value.closed); value.surface?.addEventListener('close', value.closed);
                requestAnimationFrame(() => start(value));
            }
            const selected = value => current(value.account, value.turn) && reader === value && value.host.isConnected && window.privateWorkflowActive(value.host);
            function start(value) {
                if (!value.host.isConnected) { clearReader(value); return; }
                if (!value.ready || value.started || !selected(value)) return;
                value.started = true; void read(value);
            }
            async function read(value) {
                if (!selected(value) || value.job) return;
                const retryFocused = document.activeElement === value.retry;
                const job = {}; value.job = job; value.retry.hidden = true; value.output.replaceChildren(); say(value.message, t[`${value.kind}_loading`]);
                if (retryFocused || value.hasReturn) value.message.focus({ preventScroll: true });
                try {
                    const statement = await request(`/portal/api/accounts/${value.account.id}/`);
                    if (!selected(value) || value.job !== job) return;
                    if (!validStatement(statement, value.account)) { deny(value); return; }
                    if (value.kind === 'payment') {
                        const payment = await request(`/portal/api/payments/status/?account_id=${encodeURIComponent(value.account.id)}`);
                        if (!selected(value) || value.job !== job) return;
                        if (!validPayment(payment)) { deny(value); return; }
                        if (payment.enabled) {
                            // The existing checkout flow performs its own explicit review and authoritative availability checks.
                            await pay({ ...value.account, balance_minor: statement.balance_minor }, payment, context.payment_id);
                            return;
                        }
                        value.output.append(node('p', {}, t.payment_unavailable), node('p', { class: 'campus-muted' }, t.statement_help));
                    } else value.output.append(renderStatement(statement, value.payment));
                    say(value.message, '');
                    if (document.activeElement === value.message) {
                        const destination = value.output.querySelector('[data-statement-payment]')
                            || value.output.querySelector('[tabindex="0"]') || value.output;
                        if (destination === value.output) destination.tabIndex = -1;
                        destination.focus({ preventScroll: true });
                    }
                } catch (error) {
                    if (!selected(value) || value.job !== job) return;
                    if ([401, 403, 404].includes(error.status)) deny(value); else { value.retry.hidden = false; say(value.message, t[`${value.kind}_failed`], true); }
                } finally { if (value.job === job) value.job = null; }
            }
            function exit() {
                if (disposed) return;
                disposed = true; contextJob = null; clearReader(); discard(); root.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', leaving);
            }
            const observer = new MutationObserver(() => {
                if (!live()) { exit(); return; }
                if (reader) {
                    if (!reader.host.isConnected || reader.started && !window.privateWorkflowActive(reader.host)) clearReader();
                    else if (!reader.started) start(reader);
                }
            });
            observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert', 'open'] });
            const leaving = () => { if (reader) neutralDialog(t.neutral); exit(); };
            window.addEventListener('pagehide', leaving);
            requestAnimationFrame(() => { if (!live()) exit(); else void reload(); });
            return {};
        },
    });
})();
