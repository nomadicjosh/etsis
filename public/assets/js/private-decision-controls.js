/* Private confirmations retain one proof until acceptance is known and current reads finish. */
window.createPrivateDecisionControls = function (options) {
    'use strict';
    const { node, task, root, status, onDenied = () => {} } = options;
    const labels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    const deniedMessage = options.deniedMessage || labels.denied;
    let pending = false;
    const decisions = window.createAcademicDecisionControls({ node, task, active: window.privateWorkflowActive,
        labels: { decision_denied: deniedMessage, decision_saving: labels.confirmation_saving,
            decision_changed: labels.review_changed, decision_uncertain: labels.uncertain, decision_retry: labels.retry },
        onDenied: () => {
            pending = false; root.replaceChildren(); onDenied();
            if (!status.isConnected) root.append(status);
            status.textContent = deniedMessage; status.setAttribute('role', 'alert'); status.tabIndex = -1; status.focus();
        },
    });
    return {
        labels,
        get pending() { return pending; },
        guard: run => decisions.guard(root, run),
        finder({ labels: L, paired = false, active, read, describe, comparison = () => [] }) {
            const section = window.privateReceiptFinder({
                node, task, body: root, paired, available: active,
                labels: { receipt_find: L.lookup, receipt_reference: L.reference, receipt_submit: L.check,
                    receipt_reading: L.checking, receipt_missing: L.not_found },
                read: async value => {
                    const [first, second = first] = value.split('/');
                    return read(first, second);
                },
                denied: () => decisions.denied(root),
                render: row => [node('h3', { class: 'h6' }, L.original),
                    node('p', {}, describe(row) + ' · ' + new Date(row.effective_at).toLocaleString()),
                    node('p', {}, L.original_help), ...comparison(row)],
            });
            root.append(section);
            return section;
        },
        protect(leave = () => !pending, { navigation = false } = {}) {
            const surface = root.closest?.('.offcanvas, .modal');
            const eventName = surface?.classList.contains('modal') ? 'hide.bs.modal' : 'hide.bs.offcanvas';
            const cleanup = () => {
                surface?.removeEventListener(eventName, leaving);
                document.removeEventListener('click', navigating, true); window.removeEventListener('beforeunload', unloading);
            };
            const leaving = event => {
                if (!root.isConnected) { cleanup(); return; }
                if (!leave()) event.preventDefault();
            };
            const navigating = event => {
                if (!root.isConnected) { cleanup(); return; }
                if (window.privateWorkflowActive(root) && !leave() && event.target.closest?.('a[href]')) {
                    event.preventDefault(); event.stopImmediatePropagation();
                    (root.querySelector('[role="alert"]') || root.querySelector('[role="status"]'))?.focus();
                }
            };
            const unloading = event => {
                if (!root.isConnected) { cleanup(); return; }
                if (window.privateWorkflowActive(root) && !leave()) { event.preventDefault(); event.returnValue = ''; }
            };
            surface?.addEventListener(eventName, leaving);
            if (navigation || surface?.classList.contains('modal')) {
                document.addEventListener('click', navigating, true); window.addEventListener('beforeunload', unloading);
            }
        },
        mount(preview, options) {
            return decisions.mount(preview, { ...options,
                commit: async () => {
                    pending = true;
                    try { return await options.commit(); }
                    catch (error) {
                        if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) pending = false;
                        throw error;
                    }
                },
                saved: result => { pending = false; return options.saved(result); },
            });
        },
    };
};

/* Reviewed forms share locking, exact-proof recovery and source refresh for private decisions. */
window.mountPrivateReviewForm = function (ui) {
    "use strict";
    const { node, task, button, root: body, form, controls: recovery, labels: L, send, comparison, commit, saved: done, ...options } = ui;
    const active = root => window.privateWorkflowActive(root);
    for (const field of form.querySelectorAll("textarea[name=reason]")) field.maxLength = 2000;
    const returns = [...body.querySelectorAll("button")];
    const preview = node("div", { "aria-live": "polite" }), submit = node("button", { type: "submit", class: "btn btn-primary" }, L.review);
    let revision = 0, confirming = false, refreshing = false, reviewing = false, needsRefresh = false, frozen = null;
    function lock(locked) {
        if (locked && !frozen) frozen = [...form.querySelectorAll("input, select, textarea, button")].map(field => [field, field.disabled]);
        if (locked) frozen.forEach(([field]) => { field.disabled = true; });
        else if (frozen) { frozen.forEach(([field, disabled]) => { field.disabled = disabled; }); frozen = null; }
    }
    const refresh = button(L.refresh, async () => {
        if (!active(body) || confirming || refreshing) return;
        const draft = options.capture(); refreshing = true; revision++;
        lock(true); const buttons = [...preview.querySelectorAll("button")].map(field => [field, field.disabled]);
        buttons.forEach(([field]) => { field.disabled = true; });
        try {
            const refreshed = await options.refresh(draft);
            if (refreshed !== false && active(body) && form.isConnected) { needsRefresh = false; invalidate(); }
        }
        finally {
            refreshing = false;
            if (active(body) && form.isConnected) {
                lock(false); submit.disabled = needsRefresh || reviewing;
                buttons.forEach(([field, disabled]) => { field.disabled = disabled; });
            }
        }
    }, "arrow-clockwise");
    form.append(submit); body.append(refresh, form, preview);
    const invalidate = () => { if (!confirming) { revision++; preview.replaceChildren(); } };
    form.addEventListener("input", invalidate); form.addEventListener("change", invalidate);
    recovery.protect(undefined, { navigation: options.protectNavigation });
    form.addEventListener("submit", e => {
        e.preventDefault();
        if (!active(body) || confirming || refreshing || reviewing || needsRefresh || !form.reportValidity()) return;
        task(async () => {
            invalidate(); const seq = revision; reviewing = true;
            let result;
            submit.disabled = true;
            try { result = await send(); }
            catch (error) {
                if (options.refreshOnReviewConflict && error.status === 409 && active(body) && form.isConnected) {
                    needsRefresh = true;
                    refresh.focus();
                }
                throw error;
            }
            finally { reviewing = false; if (active(body) && form.isConnected) submit.disabled = refreshing || confirming || needsRefresh; }
            if (!active(body) || !form.isConnected || seq !== revision) return;
            const proof = result.review_token;
            let receipt;
            async function currentAfter(accepted) {
                if (!active(body) || !form.isConnected) return null;
                if (options.readRecovery) receipt = accepted;
                try { return await options.current(accepted); }
                catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
            }
            preview.replaceChildren(...comparison(result));
            const confirm = recovery.mount(preview, {
                label: L.confirm, revise: [...returns, refresh], beforeConfirm: () => !refreshing,
                readRecovery: () => receipt === undefined ? null : options.readRecovery,
                ...(options.checkSaved ? {checkSaved: {
                    label: options.checkSaved.label,
                    failed: options.checkSaved.failed,
                    available: () => receipt === undefined,
                    read: async () => {
                        const saved = await options.checkSaved.read(result);
                        if (options.checkSaved.show) return { checkedReceipt: saved };
                        return currentAfter(saved);
                    },
                }} : {}),
                commit: () => recovery.guard(async () => {
                    confirming = true; lock(true); body.setAttribute("data-private-confirmation-pending", "");
                    try {
                        return await currentAfter(receipt ?? await commit(proof, result));
                    } catch (error) {
                        if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                            confirming = false; needsRefresh = true; body.removeAttribute("data-private-confirmation-pending");
                            if (active(body) && form.isConnected) { lock(false); submit.disabled = true; }
                        }
                        throw error;
                    }
                }),
                saved: async current => {
                    confirming = false; body.removeAttribute("data-private-confirmation-pending");
                    if (active(body) && form.isConnected) {
                        if (current?.checkedReceipt && options.checkSaved) await options.checkSaved.show(current.checkedReceipt);
                        else await done(current);
                    }
                },
            });
            confirm.focus();
        });
    });

};

window.privateReceiptFinder = function (ui) {
    'use strict';
    const { node, task, body, labels: L, read, show, paired = false } = ui;
    const active = () => window.privateWorkflowActive(body) && (!ui.available || ui.available());
    const part = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';
    const input = node('input', { class: 'form-control', type: 'text', required: true, autocomplete: 'off',
        maxlength: paired ? 53 : 26, pattern: paired ? part + '(/' + part + ')?' : part });
    const submit = node('button', { class: 'btn btn-outline-primary text-wrap mw-100', type: 'submit' },
        L.receipt_submit || L.receipt_find);
    const status = node('div', { role: 'status', tabindex: '-1', class: 'text-break mt-2' });
    const form = node('form', {}, node('label', { class: 'form-label' }, L.receipt_reference, input), submit, status);
    const details = node('details', { class: 'mb-3' }, node('summary', {}, L.receipt_find), form);
    let serial = 0;
    function clear() { serial++; submit.disabled = false; status.replaceChildren(); }
    details.addEventListener('toggle', () => {
        if (details.open) return;
        input.value = ''; clear();
    });
    input.addEventListener('input', clear);
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!active() || !form.isConnected || !details.open || submit.disabled || !form.reportValidity()) return;
        const ticket = ++serial, operation = input.value.toUpperCase();
        const current = () => active() && form.isConnected && details.open && ticket === serial;
        submit.disabled = true; status.textContent = L.receipt_reading;
        task(async () => {
            try {
                const saved = await read(operation);
                if (!current()) return;
                if (ui.render) {
                    status.replaceChildren(...ui.render(saved));
                    status.focus();
                } else show(saved);
            } catch (error) {
                if (!current()) return;
                if (ui.denied && [401, 403].includes(error.status)) return ui.denied(error);
                status.textContent = L.receipt_missing; status.focus();
            } finally { if (current()) submit.disabled = false; }
        });
    });
    return details;
};
