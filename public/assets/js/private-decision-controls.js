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
            preview.replaceChildren(...comparison(result));
            const confirm = recovery.mount(preview, {
                label: L.confirm, revise: [...returns, refresh], beforeConfirm: () => !refreshing,
                readRecovery: () => receipt === undefined ? null : options.readRecovery,
                ...(options.checkSaved ? {checkSaved: {
                    label: options.checkSaved.label,
                    failed: options.checkSaved.failed,
                    read: async () => ({checkedReceipt: await options.checkSaved.read(result)}),
                }} : {}),
                commit: () => recovery.guard(async () => {
                    confirming = true; lock(true); body.setAttribute("data-private-confirmation-pending", "");
                    try {
                        const accepted = receipt ?? await commit(proof);
                        if (!active(body) || !form.isConnected) return null;
                        if (options.readRecovery) receipt = accepted;
                        try { return await options.current(accepted); }
                        catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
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
