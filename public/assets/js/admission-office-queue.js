/* Bounded private work pages. A retry reads a page and never repeats a case decision. */
window.createAdmissionOfficeQueue = function (ui) {
    'use strict';
    const { node, request, task, container, openApplication, initial = null, withdrawal = false } = ui;
    const L = JSON.parse(document.getElementById('admission-office-queue-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, empty = false) => typeof value === 'string' && (empty || value.length > 0) && value.length <= 2000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value + 'T00:00:00Z')) && new Date(value + 'T00:00:00Z').toISOString().slice(0,10) === value;
    const format = (key, values = {}) => L[key].replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const root = node('section', { 'data-admission-office-queue': '' }), fields = node('form', { class: 'admission-queue-filter' });
    const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
    const summary = node('p', { class: 'form-text text-break' }), hint = node('p', { class: 'form-text', role: 'status' });
    const content = node('div'), controls = node('nav', { class: 'inline-actions mb-3', 'aria-label': L.pages });
    const list = node(withdrawal ? 'div' : 'ul', { class: 'admission-followup-list', 'aria-label': withdrawal ? L.withdrawals : L.cases });
    const scope = node('select', { name: 'casework_scope', id: 'admission-queue-scope', class: 'form-select' },
        ['all','mine','unassigned'].map(value => node('option', { value }, L['scope_' + value])));
    const due = node('input', { type: 'checkbox', name: 'casework_due', id: 'admission-queue-due', class: 'form-check-input' });
    const saved = initial || { scope: 'all', due: false, after: '', stack: [], selected: null };
    scope.value = saved.draft?.scope || saved.scope; due.checked = saved.draft?.due ?? saved.due;
    let accepted = null, failed = null, busy = false, retired = false, view = 0, selected = saved.selected || null;
    const live = () => !retired && container.isConnected && root.parentNode === container && window.privateWorkflowActive(root);
    const checks = ui.can?.('sis:student:read') ? window.createStudentPrivacyChecks(ui, root, () => live() && !busy) : null;
    const candidate = () => ({ scope: scope.value, due: due.checked, after: '', stack: [] });
    const changed = () => !withdrawal && accepted && (scope.value !== accepted.query.scope || due.checked !== accepted.query.due);
    function focusAt(target) {
        const generation = view, surface = root.closest('.offcanvas');
        const focus = () => {
            if (generation === view && target.isConnected && container.isConnected && window.privateWorkflowActive(root))
                target.focus({ preventScroll: true });
        };
        if (surface?.matches('.showing')) surface.addEventListener('shown.bs.offcanvas', focus, { once: true });
        else focus();
    }
    function button(label, run, disabled = false) {
        const generation = view;
        return node('button', { type: 'button', class: 'btn btn-outline-primary', disabled,
            onclick: () => { if (live() && !busy && generation === view && !disabled) void task(run); } }, label);
    }
    function retire() {
        if (retired) return;
        checks?.clear();
        retired = true; view++; accepted = null; failed = null; selected = null; busy = false;
        observer.disconnect(); window.removeEventListener('pagehide', retire); window.removeEventListener('etsis:workspace-navigation', retire);
        root.replaceChildren();
    }
    function deny() {
        retire(); status.setAttribute('role', 'alert'); status.textContent = L.denied;
        root.append(status); focusAt(status);
    }
    function valid(data, query) {
        if (!data || data.after !== (query.after || null) || !Array.isArray(data.items) || data.items.length > 20
            || !withdrawal && (data.scope !== query.scope || data.due !== query.due || !date(data.today))) return false;
        const next = data[withdrawal ? 'next' : 'next_after'];
        if (!(next === null || id(next))) return false;
        let previous = query.after || null;
        for (const row of data.items) {
            if (!row || !id(row.id) || !id(row.application_id) || !text(row.given_name) || !text(row.family_name)
                || previous && (withdrawal ? row.id <= previous : row.id >= previous)) return false;
            previous = row.id;
            if (withdrawal) {
                if (!['submitted','accepted','rejected','withdrawn','matriculated'].includes(row.application_status)) return false;
            } else if (row.id !== row.application_id || !text(row.institutional_id) || !text(row.assignee_name)
                || !(row.office === null || text(row.office, true)) || typeof row.casework_missing !== 'boolean'
                || !Number.isSafeInteger(row.requests_pending) || row.requests_pending < 0 || row.requests_pending > 100
                || !(row.next_due_on === null || date(row.next_due_on))
                || row.casework_missing && (row.work_status !== null || row.office !== null || row.next_due_on !== null || !row.requests_pending)
                || !row.casework_missing && !['open','waiting','done'].includes(row.work_status)
                || row.work_status === 'done' && !row.requests_pending
                || query.due && (row.next_due_on === null || row.next_due_on > data.today)) return false;
        }
        return next === null || data.items.length === 20 && next === previous;
    }
    function paint(message = '', alert = false, focus = false, returning = false) {
        checks?.clear();
        view++; status.setAttribute('role', alert ? 'alert' : 'status'); status.textContent = message;
        list.replaceChildren(); controls.replaceChildren();
        fields.querySelector('[type="submit"]').disabled = busy;
        root.setAttribute('aria-busy', String(busy)); list.inert = busy;
        if (failed) controls.append(button(L.retry, () => load(failed, true, returning)));
        if (accepted) {
            const { query, data } = accepted, next = data[withdrawal ? 'next' : 'next_after'];
            summary.textContent = withdrawal ? format('position', { page: query.stack.length + 1 })
                : format('criteria', { scope: L['scope_' + query.scope], due: query.due ? L.due : L.any_due, page: query.stack.length + 1 });
            const refresh = button(withdrawal ? L.withdrawal_refresh : L.current, () => load(query, true));
            controls.append(refresh);
            if (!withdrawal || query.stack.length) controls.append(button(withdrawal ? L.withdrawal_previous : L.previous,
                () => load({ ...query, after: query.stack.at(-1), stack: query.stack.slice(0,-1) }, true),
                busy || changed() || !query.stack.length));
            if (!withdrawal || next) controls.append(button(withdrawal ? L.withdrawal_next : L.next,
                () => load({ ...query, after: next, stack: [...query.stack, query.after] }, true),
                busy || changed() || !next || query.stack.length >= 49));
            controls.append(button(withdrawal ? L.withdrawal_first : L.first, () => load({ ...query, after: '', stack: [] }, true)));
            if (next && query.stack.length >= 49) controls.append(node('p', {}, L.limit));
            for (const row of data.items) {
                const choose = button(withdrawal ? L.review : L.open, async () => {
                    selected = row.id; busy = true; paint(L.opening);
                    await openApplication({ id: row.application_id, openWithdrawal: withdrawal, openChangeRequests: !withdrawal && row.requests_pending > 0 },
                        { ...query, stack: [...query.stack], selected, draft: { scope: scope.value, due: due.checked } });
                }, busy);
                choose.dataset.admissionQueueRow = row.id;
                const card = node('article', { class: 'surface admission-followup-card record-section mb-3' },
                    node('h3', { class: 'h6 text-break' }, `${row.given_name} ${row.family_name}`));
                if (withdrawal) card.append(node('p', {}, format('application_status', { status: L['application_' + row.application_status] })));
                else {
                    card.append(node('p', { class: 'form-text text-break' }, `${row.institutional_id} · ${row.office || L.office_empty} · ${row.assignee_name}`),
                        node('p', {}, row.casework_missing ? L.case_missing : L['work_' + row.work_status]));
                    if (row.next_due_on) card.append(node('p', {}, format('due_on', { date: row.next_due_on })));
                    if (row.requests_pending) card.append(node('p', { class: 'fw-semibold' }, format('pending', { count: row.requests_pending })));
                }
                card.append(choose);
                if (checks) card.append(checks.button(row.application_id, row.given_name + ' ' + row.family_name, { application: true }));
                list.append(withdrawal ? card : node('li', {}, card));
            }
            if (!data.items.length) list.append(withdrawal ? node('p', {}, L.empty) : node('li', {}, L.empty));
        } else summary.textContent = '';
        hint.textContent = changed() ? L.changed : '';
        if (busy) controls.querySelectorAll('button').forEach(control => { control.disabled = true; });
        if (focus) {
            const target = returning && selected ? list.querySelector(`[data-admission-queue-row="${selected}"]`) || status : status;
            focusAt(target);
        }
    }
    async function load(query, focus = false, returning = false) {
        if (busy || !live() || query.stack.length > 49) return;
        const draftKey = JSON.stringify([scope.value, due.checked]);
        busy = true; failed = null; paint(L.loading);
        try {
            const params = new URLSearchParams(withdrawal ? {} : { scope: query.scope, due: query.due ? '1' : '0' });
            if (query.after) params.set('after', query.after);
            const data = await request((withdrawal ? '/sis/admissions/withdrawal-requests/' : '/sis/admissions/follow-ups/') + '?' + params);
            if (!live()) return;
            if (!valid(data, query)) { deny(); return; }
            if (draftKey !== JSON.stringify([scope.value, due.checked])) {
                busy = false; paint(L.changed); return;
            }
            accepted = { query: { ...query, stack: [...query.stack] }, data }; busy = false;
            const moved = returning && selected && !data.items.some(row => row.id === selected);
            paint(moved ? L.moved : format(withdrawal ? 'count' : 'count_today', { count: data.items.length, date: data.today }), false, focus, returning);
        } catch (error) {
            if (!live()) return;
            busy = false;
            if ([401,403,404].includes(error.status)) { deny(); return; }
            failed = { ...query, stack: [...query.stack] };
            paint(accepted ? L.retained : L.failed, true, true, returning);
        }
    }
    const formFields = node('div', { class: 'admission-queue-fields' });
    formFields.append(node('div', {}, node('label', { for: scope.id, class: 'form-label' }, L.assignment), scope),
        node('div', { class: 'form-check mb-3' }, due, node('label', { for: due.id, class: 'form-check-label' }, L.due)));
    fields.append(node('fieldset', { class: 'record-form-section' }, node('legend', {}, L.find), formFields,
        node('div', { class: 'inline-actions' }, node('button', { type: 'submit', class: 'btn btn-primary' }, withdrawal ? L.withdrawal_refresh : L.apply))));
    fields.hidden = withdrawal;
    fields.addEventListener('submit', event => { event.preventDefault(); if (live() && !busy) void load(candidate(), true); });
    [scope,due].forEach(control => control.addEventListener('change', () => { if (live() && !busy) paint(status.textContent); }));
    content.append(summary, controls);
    if (checks) content.append(checks.panel);
    content.append(list);
    root.append(fields, status, hint, content); container.append(root);
    const observer = new MutationObserver(() => { if (!container.isConnected || !root.isConnected) retire(); });
    observer.observe(document.body, { childList: true, subtree: true });
    window.addEventListener('pagehide', retire); window.addEventListener('etsis:workspace-navigation', retire);
    if (!withdrawal && !['all','mine','unassigned'].includes(saved.scope) || typeof saved.due !== 'boolean'
        || !Array.isArray(saved.stack) || saved.stack.length > 49 || saved.after && !id(saved.after)
        || saved.stack.some(value => value !== '' && !id(value)) || selected && !id(selected)) { deny(); return; }
    void load({ scope: saved.scope, due: saved.due, after: saved.after, stack: [...saved.stack] }, Boolean(selected), Boolean(selected));
};
