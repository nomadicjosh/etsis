/* Exact in-memory recovery for private working records; authoritative acceptance remains server-side. */
'use strict';
window.privateWorkflowActive = element => {
    if (!element.isConnected) return false;
    const surface = element.closest('dialog, #record-drawer, .modal');
    if (!surface) return true;
    if (surface.tagName === 'DIALOG') return surface.open;
    if (surface.id === 'record-drawer') return surface.matches('.show, .showing') && !surface.matches('.hiding');
    return surface.classList.contains('show');
};
window.createPrivateWorkflowAction = function ({ root }) {
    const labels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    const active = () => window.privateWorkflowActive(root);
    const fields = new Map();
    let original = null, busy = false, uncertain = false, retry = null, label = '';
    function sync() {
        if (!active()) return;
        if (busy || uncertain) {
            for (const field of root.querySelectorAll('input, textarea, select')) {
                if (!fields.has(field)) fields.set(field, field.disabled);
                field.disabled = true;
            }
            root.querySelectorAll('button').forEach(button => { button.disabled = true; });
            if (retry && uncertain && !busy) retry.disabled = false;
        } else {
            for (const [field, disabled] of fields) if (field.isConnected) field.disabled = disabled;
            fields.clear();
        }
    }
    function reset() {
        original = null; uncertain = false;
        if (active() && retry?.isConnected && retry.lastChild) retry.lastChild.textContent = label;
        retry = null; label = '';
    }
    async function submit(data, send, control) {
        if (!active() || busy) return null;
        if (!original) {
            original = structuredClone(data); retry = control; label = control.lastChild.textContent;
        }
        busy = true; sync();
        try {
            const result = await send(original);
            reset();
            return result;
        } catch (error) {
            if (!active()) { reset(); return null; }
            if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) { reset(); throw error; }
            uncertain = true;
            retry.lastChild.textContent = labels.retry;
            throw new Error(labels.uncertain);
        } finally { busy = false; sync(); }
    }
    return { submit, sync, reset, labels, get pending() { return busy || uncertain; } };
};
