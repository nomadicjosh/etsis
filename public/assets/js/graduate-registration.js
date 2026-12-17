/* Graduate decisions retain their original reviewed command until its outcome is known. */
window.createGraduateRegistration = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const labels = JSON.parse(document.getElementById('graduate-approval-recovery-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.trim() !== '' && [...value].length <= 2000;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2000;
    const trim = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '');
    const validReason = value => trim(value) !== '' && [...value].length <= 1000 && !/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
    const stamp = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 19) === value.slice(0, 19);
    const validSource = (value, pursuit) => value && id(value.pursuit_id) && (!pursuit || value.pursuit_id === pursuit) && integer(value.version)
        && ['required', 'can_advisor', 'can_registrar', 'advisor_recorded', 'registrar_recorded'].every(key => typeof value[key] === 'boolean')
        && Array.isArray(value.checks) && value.checks.length <= 3 && (!value.required || value.checks.length > 0)
        && value.checks.every(check => check && ['graduate_academic', 'graduate_advisor', 'graduate_registrar'].includes(check.code)
            && ['met', 'blocked'].includes(check.status) && text(check.label) && text(check.message))
        && new Set(value.checks.map(check => check.code)).size === value.checks.length;
    const available = value => [
        ...(value.can_advisor ? [...(value.required ? ['advisor_approve'] : []), ...(value.advisor_recorded ? ['advisor_revoke'] : [])] : []),
        ...(value.can_registrar ? [...(value.required ? ['registrar_override'] : []), ...(value.registrar_recorded ? ['registrar_revoke'] : [])] : []),
    ];
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null, policyEditor = null;
    function start(title, clear, back, student, backLabel = L.back) {
        if (session && !session.beforeLeave()) return null;
        session?.dispose();
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run), open: () => openDrawer(title, L.eyebrow, { studentId: student }), clear,
            onDenied: () => {
                ui.onDenied?.(session.root);
                session.root.append(node('p', {}, L.denied));
                if (back) {
                    const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, backLabel);
                    exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back); });
                    session.root.append(exit);
                }
            },
        }, title);
        return session;
    }
    function open(student, section, back = null, pursuit = null, restore = null, backLabel = L.back) {
        if (!id(student) || !id(section) || pursuit !== null && !id(pursuit)) return;
        let source = null, draft = restore || null, accepted = null;
        const s = start(L.approvals, () => { source = draft = accepted = null; }, back, student, backLabel); if (!s) return;
        const base = `${ui.prefix || '/sis'}/students/${student}/graduate-courses/${section}/`;
        const sameTarget = value => value?.student_id === student && value.section_id === section
            && (!pursuit || value.pursuit_id === pursuit);
        const button = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back?.(); } };
        async function receipt(operation, current, command = null) {
            try {
                const response = await request(base + 'receipt/', 'POST', { operation_id: operation, pursuit_id: pursuit });
                if (!current()) return;
                const result = response?.receipt;
                if (result === null) throw new Error(labels.receipt_missing);
                if (result?.status !== 'recorded' || result.operation_id !== operation || result.pursuit_id !== pursuit
                    || result.student_id !== student || result.section_id !== section || !stamp(result.effective_at)
                    || !integer(result.version) || result.version < 1
                    || !['advisor_approve', 'advisor_revoke', 'registrar_override', 'registrar_revoke'].includes(result.action)
                    || (command && (result.action !== command.action || result.version !== command.version + 1
                        || result.effective_at !== command.effective_at))) {
                    s.deny(); return;
                }
                return result;
            } catch (error) {
                if (current() && [401, 403, 404].includes(error.status)) s.deny();
                throw error;
            }
        }
        function savedDecision(result) {
            const turn = s.next();
            if (!result || turn === null || !s.current(turn)) return;
            const heading = node('h3', { class: 'h5', tabindex: '-1' }, labels.receipt_title);
            const comparison = node('div');
            const compare = button(turn, T('Compare current graduate approvals'), async () => {
                compare.disabled = true;
                comparison.replaceChildren();
                s.announce(T('Reading current graduate-course approvals…'));
                try {
                    const current = await request(`${base}current/`, 'POST', { pursuit_id: result.pursuit_id });
                    if (!s.current(turn)) return;
                    if (!sameTarget(current) || !validSource(current, result.pursuit_id) || current.version < result.version) {
                        s.deny(); return;
                    }
                    const title = node('h4', { class: 'h6', tabindex: '-1' }, T('Current graduate approvals'));
                    comparison.append(title,
                        node('p', {}, current.advisor_recorded ? T('Advisor approval is on file.') : T('No advisor approval is on file.')),
                        node('p', {}, current.registrar_recorded ? T('Registrar approval is on file.') : T('No registrar approval is on file.')),
                        checks(current));
                    s.announce('');
                    title.focus();
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else s.announce(T('Current approvals could not be read. Check the same pursuit again.'), true);
                } finally { if (s.current(turn)) compare.disabled = false; }
            });
            s.root.replaceChildren(s.status, heading, node('p', {}, L[result.action]),
                node('p', { class: 'text-break' }, labels.receipt_reference + ' · ' + result.operation_id),
                node('p', {}, labels.receipt_effective + ' · ' + new Date(result.effective_at).toLocaleString()),
                node('p', {}, labels.receipt_history), actions(compare, button(turn, L.refresh, () => read(result))), comparison);
            s.announce(''); heading.focus();
        }
        function checks(value) {
            return node('section', { 'aria-label': T('Current graduate-course eligibility'), class: 'text-break' },
                ...(!value.required ? [node('p', { role: 'status' }, L.not_required)] : []),
                ...value.checks.map(check => node('section', { class: 'border rounded bg-white p-3 my-3' },
                    node('h3', { class: 'h6' }, check.label), node('p', { class: check.status === 'met' ? 'text-success' : 'text-danger' }, check.message))));
        }
        async function read(acknowledgement = accepted) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = button(turn, T('Retry approval read'), () => read(acknowledgement)); retry.disabled = true;
            s.root.replaceChildren(s.status, ...(acknowledgement ? [node('p', { role: 'status' }, L.recorded),
                node('p', { class: 'text-break' }, T('Acknowledged decision: {reference}', { reference: acknowledgement.operation_id }))] : []),
                actions(retry, ...(draft ? [button(turn, T('Return to approval draft'), () => edit())] : []), ...(back ? [button(turn, backLabel, leave)] : [])));
            s.announce(T('Reading current graduate-course approvals…'));
            try {
                const current = await request(`${base}current/`, 'POST', pursuit ? { pursuit_id: pursuit } : {});
                if (!s.current(turn)) return;
                if (!sameTarget(current) || !validSource(current, pursuit) || acknowledgement && current.version < acknowledgement.version) { s.deny(); return; }
                const changed = source && JSON.stringify(source) !== JSON.stringify(current);
                source = current; pursuit = current.pursuit_id;
                if (draft && draft.pursuit !== pursuit) { s.deny(); return; }
                if (!draft) draft = { pursuit, action: available(source)[0] || '', reason: '' };
                edit(changed ? T('Current eligibility checked. Your action and reason are retained; review them against these checks.') : '', acknowledgement);
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(T('Approval details could not be read. Retry this read; your draft and any acknowledgement are retained.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '', acknowledgement = accepted) {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft) return;
            const allowed = available(source), form = node('form', { class: 'record-form' });
            s.root.replaceChildren(s.status, node('p', { class: 'form-text' }, L.approval_help),
                ...(acknowledgement ? [node('p', { role: 'status' }, L.recorded),
                    node('p', { class: 'text-break' }, T('Acknowledged decision: {reference}', { reference: acknowledgement.operation_id })),
                    node('p', {}, source.version === acknowledgement.version ? T('Current history includes this acknowledged decision.')
                        : T('Later decisions exist for this pursuit. The acknowledgement remains the original result.'))] : []), checks(source));
            if (source.can_advisor || source.can_registrar) s.root.append(window.privateReceiptFinder({
                node, task, body: s.root, labels, read: operation => receipt(operation, () => s.current(turn)),
                show: result => { if (s.current(turn)) savedDecision(result); },
            }));
            if (allowed.length || draft.action || draft.reason) {
                const action = node('select', { id: 'graduate-approval-action', class: 'form-select', required: true },
                    node('option', { value: '' }, T('Choose an approval action')),
                    ...allowed.map(key => node('option', { value: key }, L[key])));
                if (draft.action && !allowed.includes(draft.action)) action.append(node('option', { value: draft.action, disabled: true },
                    `${L[draft.action]}${T(' (no longer available)')}`));
                action.value = draft.action;
                const reason = node('textarea', { id: 'graduate-approval-reason', class: 'form-control', required: true, maxLength: 1000, rows: 3, value: draft.reason });
                form.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: action.id }, L.review_decision), action),
                    node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: reason.id }, L.reason), reason));
                action.addEventListener('change', () => { if (s.current(turn) && action.isConnected && draft) draft.action = action.value; });
                reason.addEventListener('input', () => { if (s.current(turn) && reason.isConnected && draft) draft.reason = reason.value; });
                const review = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review_decision); form.append(actions(review));
                form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn)) task(async () => {
                    if (!allowed.includes(draft.action)) { s.announce(T('Choose an action available under the current eligibility and duties. Your reason is retained.'), true); return; }
                    if (!form.reportValidity()) return;
                    if (!validReason(draft.reason)) { s.announce(T('Provide a reason of at most one thousand characters without control characters.'), true); return; }
                    return reviewDraft();
                }); });
                s.root.append(form);
            } else s.root.append(node('p', { role: 'status' }, T('No approval action is currently available to this account.')));
            const navigation = actions(button(turn, L.refresh, () => read()), ...(back ? [button(turn, backLabel, leave)] : []));
            if (ui.historyChecks && ui.can && ['sis:history:verify', 'sis:audit:read', 'sis:registration:manage', 'sis:student:read', 'sis:registration:graduate-override'].every(ui.can)) {
                const check = button(turn, L.check_approvals, () => {
                    let retained = structuredClone(draft); const selected = pursuit;
                    s.dispose(); let panel;
                    const observer = new MutationObserver(() => { if (!panel?.isConnected || !window.privateWorkflowActive(panel)) { retained = null; observer.disconnect(); } });
                    panel = ui.historyChecks().open('graduate', selected, () => {
                        if (!retained || !panel?.isConnected || !window.privateWorkflowActive(panel)) return;
                        const copy = retained; retained = null; observer.disconnect(); open(student, section, back, selected, copy, backLabel);
                    }, { studentId: student });
                    observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'] });
                });
                navigation.append(check);
                if (restore) { requestAnimationFrame(() => { if (s.current(turn) && check.isConnected) check.focus({ preventScroll: true }); }); restore = null; }
            }
            s.root.append(navigation); s.announce(message);
        }
        async function reviewDraft() {
            accepted = null;
            const intent = { pursuit_id: pursuit, action: draft.action, reason: draft.reason, version: source.version };
            let reviewTurn;
            await s.review({ label: L.confirm, returns: [[L.back, () => edit()]], refresh: () => read(),
                read: context => { reviewTurn = context.current; return request(base + 'review/', 'POST', intent); },
                checkReceipt: command => receipt(command.operation_id, reviewTurn, command),
                checkLabel: labels.receipt_check, checkingLabel: labels.receipt_reading, checkFailed: labels.receipt_missing,
                valid: value => sameTarget(value) && id(value.operation_id) && value.action === intent.action && value.version === intent.version
                    && value.reason === trim(intent.reason) && /^[a-f0-9]{64}$/.test(value.revision) && stamp(value.effective_at)
                    && typeof value.review_token === 'string' && value.review_token.length > 0 && value.review_token.length <= 8192,
                command: value => ({ ...Object.fromEntries(['operation_id', 'action', 'version', 'reason', 'revision', 'effective_at', 'review_token'].map(key => [key, value[key]])), pursuit_id: pursuit }),
                submit: command => request(`${base}confirm/`, 'POST', command),
                validReceipt: (value, command) => sameTarget(value) && value.status === 'recorded'
                    && value.operation_id === command.operation_id && value.version === command.version + 1
                    && value.action === command.action && value.effective_at === command.effective_at,
                present: value => [node('h3', { class: 'h5' }, L.decision_review), node('h4', { class: 'h6' }, L[value.action]),
                    node('p', { class: 'text-break' }, labels.receipt_reference + ' · ', node('code', { class: 'text-body' }, value.operation_id)),
                    node('p', { class: 'form-text' }, labels.receipt_help),
                    node('p', { class: 'text-break' }, value.reason), node('p', { class: 'form-text' }, T('This decision applies to this student, section and selected pursuit. New registration still requires current eligibility.'))],
                done: receipt => { accepted = receipt; draft = null; return read(receipt); },
            });
        }
        s.begin(() => read());
    }
    function choose(student, pursuit = null, back = null, restore = null) {
        if (!id(student) || pursuit !== null && !id(pursuit)) return;
        let query = restore?.query || '', cursor = restore?.cursor || null, rows = restore?.rows || [], failed = false, serial = 0;
        const s = start(L.approvals, () => { query = ''; cursor = null; rows = []; serial++; }, back, student); if (!s) return;
        const input = node('input', { id: 'graduate-section-search', type: 'search', class: 'form-control', maxLength: 80, value: query });
        const form = node('form', { class: 'record-form' }, node('label', { for: input.id, class: 'form-label' }, L.choose_section), input);
        const list = node('section', { 'aria-label': T('Matching course sections'), class: 'text-break' });
        const more = s.button(L.more_sections, () => load(true)), find = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, L.find_sections);
        form.append(actions(find)); more.hidden = !cursor;
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back?.(); } };
        const retry = s.button(T('Retry section read'), () => load(failed)); retry.hidden = true;
        function draw() {
            list.replaceChildren(...rows.map(row => s.button(`${row.course_code} · ${row.section_code} · ${row.term_code} — ${row.title}`, () => {
                const snapshot = { query, cursor, rows: structuredClone(rows) }; s.dispose();
                return open(student, row.id, () => choose(student, pursuit, back, snapshot), pursuit);
            })));
            if (!rows.length) list.append(node('p', {}, L.no_sections));
        }
        input.addEventListener('input', () => { if (!s.live() || !input.isConnected) return; serial++; cursor = null; more.hidden = true; retry.hidden = true; find.disabled = false;
            // A changed query must not relabel or reuse an earlier result page.
            query = input.value; rows = []; list.replaceChildren(); s.announce(T('Search changed. Find sections to read current results.')); });
        form.addEventListener('submit', event => { event.preventDefault(); if (s.live()) task(() => load(false)); });
        async function load(append) {
            if (!s.live() || append && !cursor) return;
            const own = ++serial, raw = query, after = append ? cursor : null;
            find.disabled = more.disabled = retry.disabled = true; retry.hidden = true; s.announce(T('Reading course sections…'));
            try {
                const page = await request(`/portal/api/courses/?${new URLSearchParams({ q: raw.trim(), ...(after ? { after } : {}) })}`);
                if (!s.live() || own !== serial || raw !== query) return;
                if (!page || !Array.isArray(page.items) || page.items.length > 24 || !page.items.every((row, index, values) => id(row.id)
                    && ['course_code', 'section_code', 'term_code', 'title'].every(key => text(row[key]))
                    && (!after || row.id < after) && (index === 0 || row.id < values[index - 1].id))
                    || !(page.next_after === null || page.items.length === 24 && page.next_after === page.items[23].id)) { s.deny(); return; }
                if ((append ? rows.length : 0) + page.items.length > 240) { cursor = null; more.hidden = true; s.announce(T('Two hundred forty sections are loaded. Refine the search to continue.'), true); return; }
                rows = append ? [...rows, ...page.items] : page.items; cursor = page.next_after; more.hidden = !cursor; draw(); s.announce('');
            } catch (error) {
                if (!s.live() || own !== serial) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else { failed = append; retry.hidden = false; s.announce(T('Course sections could not be read. Retry the same search or page.'), true); }
            } finally { if (s.live() && own === serial) find.disabled = more.disabled = retry.disabled = false; }
        }
        s.root.replaceChildren(s.status, form, list, actions(retry, more, ...(back ? [s.button(L.back, leave)] : [])));
        s.begin(() => restore ? (draw(), Promise.resolve()) : load(false));
    }
    return { open, choose, policy(back = null) {
        if (session && !session.beforeLeave()) return;
        session?.dispose(); return (policyEditor ??= window.createGraduatePolicyEditor(ui)).open(back);
    } };
};
