/* Private confirmations retain one proof until acceptance is known and current reads finish. */
window.createPrivateDecisionControls = function (options) {
    'use strict';
    const { node, task, root, status, onDenied = () => {} } = options;
    const labels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    let pending = false;
    const decisions = window.createAcademicDecisionControls({ node, task, active: window.privateWorkflowActive,
        labels: { decision_denied: labels.denied, decision_saving: labels.confirmation_saving,
            decision_changed: labels.review_changed, decision_uncertain: labels.uncertain, decision_retry: labels.retry },
        onDenied: () => {
            pending = false; root.replaceChildren(); onDenied();
            if (!status.isConnected) root.append(status);
            status.textContent = labels.denied; status.setAttribute('role', 'alert'); status.tabIndex = -1; status.focus();
        },
    });
    return {
        labels,
        get pending() { return pending; },
        guard: run => decisions.guard(root, run),
        protect(leave = () => !pending) {
            const drawer = root.closest?.('.offcanvas');
            const leaving = event => {
                if (!root.isConnected) { drawer?.removeEventListener('hide.bs.offcanvas', leaving); return; }
                if (!leave()) event.preventDefault();
            };
            drawer?.addEventListener('hide.bs.offcanvas', leaving);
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
