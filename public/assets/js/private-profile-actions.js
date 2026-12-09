/* Preserve one exact profile instruction through its write and private refresh. */
(() => {
    'use strict';
    let sequence = 0;
    window.createPrivateProfileAction = ({ root, request, task, status = null, onDenied = () => {}, onConflict = () => {} }) => {
        const recovery = window.createPrivateWorkflowAction({ root });
        const live = () => window.privateWorkflowActive(root);
        const notice = status || document.createElement('p');
        notice.id ||= `profile-action-status-${++sequence}`;
        notice.classList.add('form-text'); notice.setAttribute('role', 'status'); notice.setAttribute('aria-live', 'polite');
        notice.tabIndex = -1;
        if (!status) root.append(notice);
        let busy = false, buttons = null;
        const restore = () => {
            if (!live()) return;
            for (const [control, disabled] of buttons || []) if (control.isConnected) control.disabled = disabled;
        };
        return {
            get pending() { return busy || buttons !== null; },
            submit(data, control, send, apply = () => {}) {
                if (busy || !live()) return;
                buttons ||= new Map([...root.querySelectorAll('button')].map(button => [button, button.disabled]));
                busy = true; notice.textContent = ''; notice.setAttribute('role', 'status');
                return task(async () => {
                    let settled = false, conflicted = false;
                    try {
                        const result = await recovery.submit(data, send, control);
                        if (!live()) return;
                        settled = true; restore(); buttons = null;
                        await apply(result);
                    } catch (error) {
                        if (!live()) return;
                        settled = [400, 401, 403, 404, 409, 410, 422].includes(error.status);
                        if ([401, 403, 404].includes(error.status)) {
                            onDenied(error);
                            root.replaceChildren(notice); notice.textContent = recovery.labels.denied;
                        } else {
                            const fields = Array.isArray(error.fields) ? error.fields : [];
                            notice.textContent = fields.map(field => field.message).filter(value => typeof value === 'string').join(' ')
                                || error.message || recovery.labels.profile_failed;
                            for (const field of fields) {
                                if (typeof field.field !== 'string') continue;
                                const input = root.querySelector(`[name="${CSS.escape(field.field)}"]`);
                                if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', notice.id); }
                            }
                        }
                        notice.setAttribute('role', 'alert'); notice.focus();
                        conflicted = error.status === 409;
                    } finally {
                        busy = false; restore(); if (settled) buttons = null; recovery.sync();
                        if (conflicted) onConflict();
                    }
                });
            },
        };
    };
})();
