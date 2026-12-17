/* Registrar decisions retain their exact reviewed command; drafts stay in page memory. */
window.createWorkspacePrerequisitePermissions = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, can } = ui;
    const L = JSON.parse(document.getElementById('prerequisite-permission-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, max = 2000) => typeof value === 'string' && [...value].length <= max;
    const reasonText = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const hash = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
    const integer = value => Number.isSafeInteger(value) && value >= 1 && value < 2147483647;
    const stamp = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/.test(value) && Number.isFinite(Date.parse(value)) && new Date(value.slice(0, 19) + 'Z').toISOString().slice(0, 19) === value.slice(0, 19);
    const approvalValid = value => value === null || value && Object.keys(value).length === 3 && id(value.term_id) && id(value.course_version_id) && stamp(value.expires_at);
    const equalApproval = (a, b) => a === null || b === null ? a === b : a.term_id === b.term_id && a.course_version_id === b.course_version_id && Date.parse(a.expires_at) === Date.parse(b.expires_at);
    const sectionValid = value => value && id(value.id) && ['code', 'course_title', 'term_code'].every(key => text(value[key]) && value[key].trim() !== '');
    const summary = (value, label = L.approved) => value
        ? label.replace('{expiry}', new Date(value.expires_at).toLocaleString(undefined, { timeZoneName: 'short' }))
        : L.none;
    const localTime = stamp => {
        if (!stamp) return '';
        const date = new Date(stamp), pad = n => String(n).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    };
    const heading = title => node('h3', { class: 'h5 text-break', tabindex: '-1' }, title);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null;
    function open(student, pursuit) {
        if (!id(student) || !id(pursuit) || !can('sis:registration:prerequisite-exception') || !can('sis:student:read') || session && !session.beforeLeave()) return;
        session?.dispose();
        let section = null, source = null, expiry = '', reason = '', needsSource = false, accepted = null;
        let view = { search: '', after: null, stack: [] };
        session = window.createRegistrationChangeSession({ node, request, task, onDenied: ui.onDenied,
            open: () => openDrawer(L.title, L.eyebrow, { studentId: student }),
            labels: common, clear: () => { section = source = accepted = null; expiry = reason = ''; view = null; },
        }, L.title);
        const s = session, base = `/sis/students/${student}/programs/${pursuit}/prerequisite-exceptions/`;
        const action = (turn, title, run) => s.button(title, () => { if (s.current(turn)) return run(); });
        const reference = operation => node('p', { class: 'text-break' }, L.receipt_reference + ' ',
            node('code', { class: 'text-body' }, operation));
        const acknowledgement = () => accepted ? [node('p', { class: 'alert alert-info' },
            L[accepted.status === 'approved' ? 'accepted_approval' : 'accepted_revocation'].replace('{version}', accepted.version)),
            reference(accepted.operation_id)] : [];
        const receiptPath = (sectionId, operation) => `${base}${sectionId}/receipts/${operation}/`;
        const validSaved = (receipt, operation, sectionId, stream) => receipt && receipt.operation_id === operation
            && receipt.student_id === student && receipt.pursuit_id === pursuit && receipt.section_id === sectionId
            && id(receipt.stream_id) && (stream === null || receipt.stream_id === stream) && integer(receipt.version) && stamp(receipt.recorded_at)
            && approvalValid(receipt.approval) && receipt.status === (receipt.approval === null ? 'revoked' : 'approved');
        function findReceipt() {
            const turn = s.next(); if (turn === null || !s.live() || !source) return;
            const sectionId = section, stream = source.stream_id;
            const input = node('input', { id: 'prerequisite-receipt', class: 'form-control', required: true,
                maxlength: 26, autocomplete: 'off', spellcheck: 'false' });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.receipt_check);
            const form = node('form', { class: 'record-form' }, node('label', { for: input.id, class: 'form-label' },
                L.receipt_reference), input, submit);
            const back = action(turn, L.back, () => edit());
            const output = node('div');
            s.root.replaceChildren(s.status, heading(L.receipt_find), form, output, actions(back));
            input.focus({ preventScroll: true });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled || !form.reportValidity()) return;
                const operation = input.value.trim().toUpperCase();
                if (!id(operation)) { s.announce(common.receipt_invalid_reference, true); return; }
                input.value = operation; submit.disabled = input.disabled = true;
                output.replaceChildren(); s.announce(L.loading);
                void task(async () => {
                    try {
                        const saved = await request(receiptPath(sectionId, operation));
                        if (!s.current(turn)) return;
                        if (!validSaved(saved, operation, sectionId, stream)) { s.deny(); return; }
                        const title = heading(L.receipt_title);
                        const comparison = node('div');
                        const compare = action(turn, L.receipt_compare, async () => {
                            const current = () => s.current(turn) && output.contains(compare);
                            if (!current()) return;
                            compare.disabled = true;
                            comparison.replaceChildren();
                            s.announce(L.loading);
                            try {
                                const latest = await request(`${base}${sectionId}/view/`, 'POST', {});
                                if (!current()) return;
                                if (!sourceValid(latest) || latest.stream_id !== saved.stream_id || latest.state.position < saved.version
                                    || (latest.state.position === saved.version && !equalApproval(latest.state.approval, saved.approval))) {
                                    s.deny(); return;
                                }
                                const label = L.receipt_current_title, title = heading(label);
                                comparison.append(node('section', { 'aria-label': label, class: 'record-section text-break' }, title,
                                    node('p', {}, summary(latest.state.approval, latest.active ? L.approved : L.inactive_approval))));
                                s.announce(''); title.focus({ preventScroll: true });
                            } catch (error) {
                                if (!current()) return;
                                if ([401, 403, 404].includes(error.status)) s.deny();
                                else s.announce(L.read_failed, true);
                            } finally { if (current()) compare.disabled = false; }
                        });
                        output.replaceChildren(node('section', { 'aria-label': L.receipt_title, class: 'record-section text-break' },
                            title, reference(operation), node('p', {},
                                L[saved.status === 'approved' ? 'accepted_approval' : 'accepted_revocation'].replace('{version}', saved.version)),
                            ...(saved.approval ? [node('p', {}, summary(saved.approval))] : []),
                            node('time', { datetime: saved.recorded_at }, new Date(saved.recorded_at).toLocaleString()),
                            node('p', { class: 'form-text' }, L.receipt_help)),
                            actions(compare, action(turn, L.receipt_current, () => { accepted = null; return readSource('refresh'); })), comparison);
                        s.announce(''); title.focus({ preventScroll: true });
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403].includes(error.status)) s.deny();
                        else s.announce(error.status === 404 ? L.receipt_unknown : L.receipt_failed, true);
                    } finally { if (s.current(turn)) submit.disabled = input.disabled = false; }
                });
            });
        }
        const failed = (turn, error, retry, returns = []) => {
            if (!s.current(turn)) return;
            if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
            s.root.replaceChildren(s.status, ...acknowledgement(), actions(action(turn, L.retry, retry), ...returns)); s.announce(L.read_failed, true);
        };
        function choices(next = view) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            view = structuredClone(next);
            const input = node('input', { id: 'exception-search', type: 'search', class: 'form-control', maxlength: '80' }); input.value = next.search;
            const form = node('form', { class: 'mb-3', 'aria-label': L.search }, node('label', { for: input.id, class: 'form-label' }, L.search_label), input,
                node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, L.search));
            form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.reportValidity()) task(() => choices({ search: input.value, after: null, stack: [] })); });
            const list = node('div'); s.root.replaceChildren(s.status, node('p', {}, L.intro), form, list); s.announce(L.loading);
            task(async () => {
                try {
                    const page = await request(base + 'sections/', 'POST', { search: next.search, after: next.after });
                    if (!s.current(turn)) return;
                    if (!page || !Array.isArray(page.items) || page.items.length > 20 || !page.items.every((row, i) => sectionValid(row)
                        && row.id > (i ? page.items[i - 1].id : next.after || '')) || !(page.next_after === null
                        || page.items.length === 20 && page.next_after === page.items.at(-1).id)) { s.deny(); return; }
                    for (const row of page.items) list.append(actions(action(turn, `${row.code} · ${row.course_title} · ${row.term_code}`, () => {
                        section = row.id; source = accepted = null; expiry = reason = ''; needsSource = true; return readSource('initial');
                    })));
                    if (!page.items.length) list.append(node('p', {}, L.empty));
                    list.append(actions(...(next.stack.length ? [action(turn, L.previous, () => choices({ ...next, after: next.stack.at(-1), stack: next.stack.slice(0, -1) }))] : []),
                        ...(page.next_after && next.stack.length < 49 ? [action(turn, L.more, () => choices({ ...next, after: page.next_after, stack: [...next.stack, next.after] }))] : [])));
                    s.announce(page.next_after && next.stack.length >= 49 ? L.limit : '');
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { list.replaceChildren(action(turn, L.retry, () => choices(next))); s.announce(L.read_failed, true); }
                }
            });
        }
        const sourceValid = data => data && sectionValid(data.section) && data.section.id === section && hash(data.revision)
            && typeof data.editable === 'boolean' && typeof data.active === 'boolean' && (!data.active || data.state?.approval != null) && data.source && data.source.section_id === section
            && id(data.source.term_id) && (data.source.course_version_id === null || id(data.source.course_version_id))
            && (data.state === null ? data.stream_id === null : id(data.stream_id) && data.state?.id === data.stream_id && integer(data.state.position)
                && id(data.state.operation_id) && data.state.scope?.student_id === student && data.state.scope.pursuit_id === pursuit
                && data.state.scope.section_id === section && approvalValid(data.state.approval));
        async function readSource(mode) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const returns = source ? [action(turn, L.back_edit, () => edit())] : [action(turn, L.change, () => choices())];
            s.root.replaceChildren(s.status, ...acknowledgement(), actions(...returns)); s.announce(L.loading);
            try {
                const data = await request(`${base}${section}/view/`, 'POST', {});
                if (!s.current(turn)) return;
                if (!sourceValid(data)) { s.deny(); return; }
                source = data; needsSource = false;
                if (mode === 'initial' || mode === 'accepted') { expiry = localTime(data.state?.approval?.expires_at); reason = ''; }
                edit(mode === 'refresh' ? L.refreshed : '');
            } catch (error) { failed(turn, error, () => readSource(mode), returns); }
        }
        function edit(message = '') {
            const turn = s.next(); if (turn === null || !s.live() || !source) return;
            const date = node('input', { id: 'exception-expiry', type: 'datetime-local', class: 'form-control', step: '60', 'aria-describedby': 'exception-date-help' }); date.value = expiry;
            const input = node('textarea', { id: 'exception-reason', class: 'form-control', maxlength: '1000', required: true }); input.value = reason;
            date.addEventListener('input', () => { if (s.current(turn)) { expiry = date.value; date.setCustomValidity(''); } });
            input.addEventListener('input', () => { if (s.current(turn)) reason = input.value; });
            const form = node('form', { class: 'record-form', 'aria-label': L.single },
                node('label', { for: date.id, class: 'form-label' }, L.expiry), date,
                node('p', { id: 'exception-date-help', class: 'form-text' }, L.date_help.replace('{zone}', Intl.DateTimeFormat().resolvedOptions().timeZone)),
                node('label', { for: input.id, class: 'form-label' }, L.reason), input);
            const submit = node('button', { type: 'submit', class: 'btn btn-primary', disabled: needsSource }, source.state?.approval ? L.renew : L.approve);
            const review = revoke => {
                if (!s.current(turn) || needsSource || !source.editable || !(revoke ? input.reportValidity() : form.reportValidity())) return;
                let expires = null;
                if (!revoke) {
                    const parsed = new Date(expiry);
                    if (!expiry || !Number.isFinite(parsed.getTime()) || localTime(parsed.toISOString()) !== expiry) {
                        date.setCustomValidity(L.invalid_expiry); date.reportValidity(); return;
                    }
                    expires = parsed.toISOString().replace('.000Z', 'Z');
                }
                accepted = null;
                return confirm({ expires_at: expires, reason, revision: source.revision });
            };
            form.addEventListener('submit', event => { event.preventDefault(); task(() => review(false)); });
            if (source.editable) form.append(actions(submit, ...(source.state?.approval ? [action(turn, L.revoke, () => review(true))] : [])));
            if (needsSource) for (const control of form.querySelectorAll('button')) control.disabled = true;
            s.root.replaceChildren(s.status, ...acknowledgement(), heading(`${source.section.code} · ${source.section.course_title} · ${source.section.term_code}`),
                node('section', { 'aria-label': L.current, class: 'record-section text-break' }, heading(L.current),
                    node('p', {}, summary(source.state?.approval ?? null, source.active ? L.approved : L.inactive_approval))),
                node('p', { class: 'form-text' }, L.scope),
                ...(source.editable ? [form] : [node('p', {}, L.readonly)]), actions(action(turn, L.refresh, () => readSource('refresh')),
                    action(turn, L.history, () => history()), action(turn, L.receipt_find, findReceipt), action(turn, L.change, () => choices())));
            s.announce(message || (needsSource ? L.fresh : ''));
            (message || needsSource ? s.status : s.root.querySelector('h3')).focus({ preventScroll: true });
        }
        function confirm(original) {
            const before = structuredClone(source.state?.approval ?? null), position = source.state?.position ?? 0, stream = source.stream_id;
            const context = structuredClone(source.source), expectedSection = section;
            const mark = error => { if ([400, 409, 410, 422].includes(error.status)) needsSource = true; throw error; };
            return s.review({ label: L.confirm, returns: [[L.back_edit, () => edit()]], refresh: () => readSource('refresh'),
                read: () => request(`${base}${expectedSection}/review/`, 'POST', structuredClone(original)).catch(mark),
                valid: plan => plan && id(plan.stream_id) && (stream === null || plan.stream_id === stream) && id(plan.operation_id)
                    && plan.revision === original.revision && plan.reason === reasonText(original.reason) && approvalValid(plan.approval)
                    && approvalValid(plan.before) && approvalValid(plan.after) && equalApproval(plan.before, before) && equalApproval(plan.after, plan.approval)
                    && !equalApproval(before, plan.after) && sectionValid(plan.section) && plan.section.id === expectedSection
                    && (original.expires_at === null ? plan.approval === null : plan.approval !== null && plan.approval.term_id === context.term_id
                        && plan.approval.course_version_id === context.course_version_id && Date.parse(plan.approval.expires_at) === Date.parse(original.expires_at))
                    && text(plan.review_token, 20000) && plan.review_token.length > 0,
                command: plan => ({ stream_id: plan.stream_id, operation_id: plan.operation_id, approval: structuredClone(plan.approval),
                    revision: plan.revision, reason: plan.reason, review_token: plan.review_token }),
                submit: proof => request(`${base}${expectedSection}/commit/`, 'POST', proof).catch(mark),
                checkReceipt: proof => request(receiptPath(expectedSection, proof.operation_id)).then(saved => {
                    if (!validSaved(saved, proof.operation_id, expectedSection, proof.stream_id)
                        || !equalApproval(saved.approval, proof.approval)) return null;
                    return saved;
                }),
                checkLabel: L.receipt_check, checkFailed: L.receipt_failed,
                validReceipt: (receipt, proof) => receipt && receipt.operation_id === proof.operation_id && receipt.version === position + 1
                    && receipt.status === (proof.approval === null ? 'revoked' : 'approved'),
                present: plan => [heading(L.review_title), reference(plan.operation_id), node('p', { class: 'text-break' }, `${source.section.code} · ${source.section.course_title}`),
                    node('dl', { class: 'text-break' }, node('dt', {}, L.before), node('dd', {}, summary(plan.before)), node('dt', {}, L.after), node('dd', {}, summary(plan.after)),
                        node('dt', {}, L.reason), node('dd', {}, plan.reason)), node('p', { class: 'form-text' }, L.review_help)],
                done: receipt => { accepted = structuredClone(receipt); needsSource = true; return readSource('accepted'); },
            });
        }
        function history(cursor = null, stack = [], lower = 0) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const controls = actions(action(turn, L.back, () => edit()));
            s.root.replaceChildren(s.status, heading(L.history_title), controls); s.announce(L.loading);
            task(async () => {
                try {
                    const page = await request(`${base}${section}/history/`, 'POST', { cursor });
                    if (!s.current(turn)) return;
                    if (!page || !Array.isArray(page.items) || page.items.length > 20 || !page.items.every((row, i) => integer(row.version)
                        && row.version > (i ? page.items[i - 1].version : lower) && approvalValid(row.approval) && stamp(row.effective_at) && text(row.reason, 1000) && reasonText(row.reason) !== '')
                        || !(page.next_cursor === null || page.items.length === 20 && text(page.next_cursor, 8192) && page.next_cursor.length > 0 && page.next_cursor !== cursor && !stack.some(item => item.cursor === page.next_cursor))) { s.deny(); return; }
                    const list = node('ol', { class: 'list-unstyled text-break' });
                    for (const row of page.items) list.append(node('li', { class: 'border-bottom py-3' }, heading(L.history_version.replace('{version}', row.version)),
                        node('strong', {}, summary(row.approval)), node('p', {}, new Date(row.effective_at).toLocaleString()), node('p', {}, row.reason)));
                    s.root.insertBefore(list, controls);
                    if (!page.items.length) list.append(node('p', {}, L.history_empty));
                    if (stack.length) { const previous = stack.at(-1); controls.append(action(turn, L.previous_history, () => history(previous.cursor, stack.slice(0, -1), previous.lower))); }
                    if (page.next_cursor && stack.length < 49 && page.items.length) controls.append(action(turn, L.more_history, () => history(page.next_cursor, [...stack, { cursor, lower }], page.items.at(-1).version)));
                    s.announce(page.next_cursor && stack.length >= 49 ? L.limit : ''); s.root.querySelector('h3').focus({ preventScroll: true });
                } catch (error) { failed(turn, error, () => history(cursor, stack, lower), [action(turn, L.back, () => edit())]); }
            });
        }
        s.begin(() => choices());
    }
    return { open };
};
