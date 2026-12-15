/* Verify the current fee definition after a write, including a lost response. */
window.mountBillingRuleForm = function (ui, body, form, fields, id, show, rule) {
    'use strict';
    const { node, task, request, formData, billingLabels: L } = ui;
    const active = () => window.privateWorkflowActive(body) && body.contains(form);
    const path = '/sis/billing-rules/' + id + '/';
    const status = node('p', { role: 'status', tabindex: '-1' });
    const controls = window.createPrivateDecisionControls({
        node, task, root: body, status,
        onDenied: () => {
            body.removeAttribute('data-private-confirmation-pending');
            body.replaceChildren(status);
            ui.invalidate?.(body, { retiredTitle: L.rule_unavailable });
        },
    });
    const actions = node('div', { class: 'inline-actions mt-3' });
    const inputs = [...form.querySelectorAll('input, textarea, select, button')].filter(field => !field.disabled);
    const returns = [...body.querySelectorAll('button')].filter(button => !button.disabled);
    let pending = null, acknowledged = false, rejected = false;
    function lock(value) {
        body.toggleAttribute('data-private-confirmation-pending', value);
        for (const control of [...inputs, ...returns]) control.disabled = value;
    }
    async function current() {
        const saved = await request(path);
        const expected = rule || pending;
        if (saved?.id !== id || saved.term_id !== expected.term_id
            || saved.program_id !== (expected.program_id ?? null) || saved.name !== expected.name.trim()
            || saved.kind !== expected.kind || saved.pricing_basis !== expected.pricing_basis
            || saved.currency !== expected.currency || saved.amount_minor !== expected.amount_minor
            || typeof saved.retired !== 'boolean' || saved.position !== (saved.retired ? 2 : 1)
            || rule && !saved.retired) throw new Error(L.rule_unverified);
        return saved;
    }
    async function commit() {
        if (!pending) {
            const data = formData(form, fields);
            pending = Object.freeze(rule ? { ...data, position: rule.position } : { ...data, operation_id: id });
            lock(true);
        }
        if (!acknowledged) {
            try {
                const result = await request(rule ? path + 'retire/' : '/sis/billing-rules/', 'POST', pending);
                acknowledged = rule ? ['retired', 'already_recorded'].includes(result?.status) : result?.id === id;
                if (!acknowledged) throw new Error(L.rule_unverified);
            } catch (error) {
                if ([400, 409, 410, 422].includes(error.status) && active()) {
                    rejected = true;
                    pending = null;
                    lock(false);
                }
                throw error;
            }
        }
        if (!active()) return;
        try { return await current(); }
        catch (error) {
            if ([401, 403].includes(error.status)) throw error;
            throw new Error(L.rule_unverified);
        }
    }
    function mount() {
        rejected = false;
        actions.replaceChildren();
        return controls.mount(actions, {
            label: rule ? L.retire : L.save,
            beforeConfirm: () => active() && (pending !== null || form.reportValidity()),
            commit,
            readRecovery: () => acknowledged ? { label: L.refresh_rule, message: L.rule_saved } : null,
            checkSaved: { label: L.check_rule, failed: L.rule_unverified, read: current },
            saved: result => {
                if (!active()) return;
                pending = null;
                lock(false);
                show(result);
                void task(() => ui.refreshDirectory());
            },
        });
    }
    controls.protect(undefined, { navigation: true });
    form.elements.reason.maxLength = 2000;
    form.append(node('p', { class: 'form-text text-break' }, L.rule_reference + ' ', node('code', {}, id)), actions);
    body.append(form);
    let confirm = mount();
    form.addEventListener('input', () => { if (active() && rejected) confirm = mount(); });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (active() && !pending) confirm.click();
    });
};
