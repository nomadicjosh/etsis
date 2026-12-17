/* Shared recovery for reviewed student decisions. Proofs remain private and command-bound. */
window.createAcademicDecisionControls = function (ui) {
    'use strict';
    const { node, task, active, labels: L } = ui;
    function denied(body) {
        if (!active(body)) return;
        const status = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' }, L.decision_denied);
        body.replaceChildren(status); status.focus();
        ui.onDenied?.(body);
    }
    async function guard(body, run) {
        if (!active(body)) return null;
        try { return await run(); }
        catch (error) {
            if (!active(body)) return null;
            if ([401, 403, 404].includes(error.status)) {
                denied(body);
                throw Object.assign(new Error(L.decision_denied), { status: error.status });
            }
            throw error;
        }
    }
    function mount(body, options) {
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        let busy = false, uncertain = false, rejected = false;
        const confirm = node('button', { type: 'button', class: 'btn btn-primary' }, options.label);
        const check = options.checkSaved ? node('button', { type: 'button',
            class: options.checkSaved.className || 'btn btn-outline-primary ms-2' },
            options.checkSaved.label) : null;
        const update = () => {
            confirm.disabled = busy || rejected;
            if (check) { check.hidden = !uncertain || options.checkSaved.available?.() === false; check.disabled = busy || rejected; }
            for (const control of options.revise || []) control.disabled = busy || uncertain;
        };
        confirm.addEventListener('click', () => {
            if (!active(body) || !confirm.isConnected || !body.contains(confirm) || confirm.disabled
                || confirm.closest('[hidden], [inert]') || busy || rejected || options.beforeConfirm?.() === false) return;
            return task(async () => {
                if (!active(body) || busy || rejected || options.beforeConfirm?.() === false) return;
                busy = true; update(); status.textContent = L.decision_saving;
                try {
                    const result = await options.commit();
                    if (active(body)) await options.saved(result);
                } catch (error) {
                    if (!active(body)) return;
                    if ([401, 403, 404].includes(error.status)) { denied(body); return; }
                    status.className = 'alert alert-warning'; status.setAttribute('role', 'alert');
                    if ([400, 409, 410, 422].includes(error.status)) {
                        rejected = true; uncertain = false; status.textContent = L.decision_changed;
                    } else {
                        const recovery = options.readRecovery?.();
                        uncertain = true; status.textContent = recovery?.message ?? L.decision_uncertain;
                        confirm.textContent = recovery?.label ?? L.decision_retry;
                    }
                    status.focus();
                } finally { busy = false; if (active(body)) update(); }
            });
        });
        check?.addEventListener('click', () => {
            if (!active(body) || !body.contains(check) || busy || rejected || !uncertain || check.disabled || check.hidden) return;
            return task(async () => {
                if (!active(body) || !body.contains(check) || busy || rejected || !uncertain) return;
                busy = true; update(); status.textContent = L.decision_saving;
                try {
                    const result = await options.checkSaved.read();
                    if (active(body)) await options.saved(result);
                } catch (error) {
                    if (!active(body)) return;
                    if ([401, 403].includes(error.status)) { denied(body); return; }
                    status.className = 'alert alert-warning';
                    status.setAttribute('role', 'alert');
                    const recovery = options.readRecovery?.();
                    if (recovery) confirm.textContent = recovery.label;
                    status.textContent = recovery?.message ?? options.checkSaved.failed;
                    status.focus();
                } finally { busy = false; if (active(body)) update(); }
            });
        });
        if (check) check.hidden = true;
        body.append(status, confirm, ...(check ? [check] : []));
        return confirm;
    }
    return { guard, mount, denied };
};
