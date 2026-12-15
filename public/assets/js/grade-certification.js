/* Class certifications retain original observations; current readiness is read separately. */
window.createGradeCertification = function (ui) {
    'use strict';
    const { node, request, task, can, openDrawer } = ui;
    const L = JSON.parse(document.getElementById('grade-certification-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, maximum = 2000) => typeof value === 'string' && [...value].length <= maximum;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const quantity = value => value === null || integer(value);
    const timestamp = value => text(value, 64) && Number.isFinite(Date.parse(value));
    const tr = (key, values = {}) => L[key].replace(/\{([a-z_]+)\}/g, (_, name) => String(values[name] ?? ''));
    const validRows = rows => Array.isArray(rows) && rows.length <= 50 && rows.every(row => row && id(row.student_id)
        && text(row.current_name) && (row.current_institutional_id === null || text(row.current_institutional_id))
        && text(row.course_code) && text(row.course_title) && ['A', 'N', 'W'].includes(row.status)
        && (row.grade_code === null || text(row.grade_code)) && quantity(row.attempted_milli) && quantity(row.completed_milli))
        && new Set(rows.map(row => row.student_id)).size === rows.length;
    const metadata = item => item && id(item.operation_id) && integer(item.version) && item.version > 0 && timestamp(item.recorded_at)
        && integer(item.student_count) && item.student_count > 0 && item.student_count <= 50 && typeof item.history_gaps === 'boolean'
        && [true, false, null].includes(item.matches_current);
    const header = (data, section) => data && data.section && data.section.id === section.id && text(data.section.code) && text(data.section.term_code);
    const validView = (data, section) => header(data, section) && typeof data.ready === 'boolean' && [null, true, false].includes(data.history_gaps)
        && validRows(data.rows) && Array.isArray(data.issues) && data.issues.length <= 50
        && data.issues.every(issue => issue && data.rows.some(row => row.student_id === issue.student_id)
            && ['unrecorded_history', 'pending_grade_change', 'missing_final_grade'].includes(issue.status))
        && new Set(data.issues.map(issue => issue.student_id)).size === data.issues.length
        && data.ready === (data.rows.length > 0 && data.issues.length === 0)
        && (!data.ready || typeof data.history_gaps === 'boolean' && data.rows.every(row => typeof row.grade_code === 'string' && row.grade_code.length > 0));
    const validReadiness = (data, section) => validView(data, section) && integer(data.expected_version)
        && (data.latest === null ? data.expected_version === 0 : metadata(data.latest) && data.latest.version === data.expected_version);
    const number = value => value === null ? L.not_recorded : (value / 1000).toFixed(3);
    function rows(data, current) {
        const headers = [L.student, L.institutional_id, L.course, L.registration, L.grade, L.attempted, L.completed, L.readiness];
        const items = data.rows.map(row => {
            const issue = data.issues?.find(item => item.student_id === row.student_id);
            return [row.current_name, row.current_institutional_id ?? L.not_recorded,
                `${row.course_code} · ${row.course_title}`, ({ A: L.staff, N: L.self, W: L.withdrawn })[row.status],
                row.grade_code || L.missing, number(row.attempted_milli), number(row.completed_milli),
                ({ unrecorded_history: L.unrecorded, pending_grade_change: L.pending_grade,
                    missing_final_grade: L.grade_needed })[issue?.status] || L.posted];
        });
        return window.studentPrivacyRoster(ui, L.roster, headers, items, data.rows, current);
    }
    const heading = value => node('h3', { class: 'h5 text-break', tabindex: '-1' }, value);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null;
    return { open(section, back) {
        if (!id(section?.id) || session && !session.beforeLeave()) return;
        session?.dispose();
        let reason = '', acknowledged = false, data = null, accepted = null, page = { before: 0, trail: [] };
        session = window.createRegistrationChangeSession({ node, request, task,
            open: title => openDrawer(title), clear: () => { reason = ''; acknowledged = false; data = accepted = null; page = { before: 0, trail: [] }; },
            labels: { ...common, refresh: L.retry_review, loading: L.review_loading, read_failed: L.review_failed,
                fresh: L.changed, pending: L.pending, saved: L.recorded, return: L.show_receipt, return_failed: L.return_failed },
        }, L.title);
        const s = session, base = `/sis/sections/${section.id}/grade-certification/`;
        const action = (turn, label, run, primary = false) => s.button(label, () => { if (s.current(turn)) return run(); }, primary);
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back?.(); } };
        function sourceActions(turn) {
            return actions(...(accepted ? [action(turn, L.show_receipt, () => receipt(accepted))] : []), action(turn, L.back_section, leave));
        }
        async function read(path, valid, present, retry, returns) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const again = action(turn, L.retry_read, retry);
            s.root.replaceChildren(s.status, actions(again, ...returns.map(([label, run]) => action(turn, label, run))), sourceActions(turn));
            s.announce(L.loading); again.disabled = true;
            try {
                const result = await request(path);
                if (!s.current(turn)) return;
                if (!valid(result)) { s.deny(); return; }
                present(result, turn); s.announce('');
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else { s.announce([400, 409, 410, 422].includes(error.status) ? L.changed : L.read_failed, true); s.status.scrollIntoView({ block: 'nearest' }); }
            } finally { if (s.current(turn)) again.disabled = false; }
        }
        function readiness() {
            return read(base, result => validReadiness(result, section), (result, turn) => {
                data = result;
                const narrative = node('textarea', { id: 'certification-reason', class: 'form-control', maxlength: '1000', required: true, rows: '3' }); narrative.value = reason;
                const ack = node('input', { id: 'certification-gaps', type: 'checkbox', class: 'form-check-input', checked: acknowledged, required: data.history_gaps === true });
                narrative.addEventListener('input', () => { if (s.current(turn)) reason = narrative.value; });
                ack.addEventListener('change', () => { if (s.current(turn)) acknowledged = ack.checked; });
                const form = node('form', { class: 'record-form', 'aria-label': L.form }, node('label', { for: narrative.id, class: 'form-label' }, L.reason), narrative,
                    data.history_gaps ? node('div', { class: 'form-check my-3' }, ack, node('label', { for: ack.id, class: 'form-check-label' }, L.acknowledgement)) : null);
                const submit = node('button', { type: 'submit', class: 'btn btn-primary', disabled: !data.ready }, L.review);
                form.append(submit); form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && data.ready && form.reportValidity()) task(() => {
                    if (s.current(turn)) return review();
                }, submit); });
                const title = heading(`${data.section.code} · ${data.section.term_code}`);
                s.root.replaceChildren(s.status, title, node('p', { class: 'form-text' }, L.scope),
                    node('p', { role: 'status', class: data.ready ? 'alert alert-info' : 'alert alert-warning' }, data.ready ? L.ready : L.blocked),
                    data.latest ? node('p', { role: 'status' }, data.latest.matches_current === true ? tr('matches', { version: data.latest.version }) : L.previous) : null,
                    rows(data, () => s.current(turn)), form, actions(action(turn, L.refresh, readiness), action(turn, L.history, () => listing()),
                        action(turn, L.receipt_find, finder)), sourceActions(turn));
                title.focus();
            }, readiness, []);
        }
        function review() {
            const command = { reason, acknowledged_history_gaps: acknowledged }, version = data.expected_version;
            return s.review({
                read: () => request(base + 'review/', 'POST', structuredClone(command)),
                valid: plan => validView(plan, section) && plan.ready && id(plan.operation_id) && integer(plan.expected_version) && plan.expected_version >= version
                    && typeof plan.revision === 'string' && /^[a-f0-9]{64}$/.test(plan.revision) && text(plan.reason, 1000) && plan.reason === command.reason.trim()
                    && plan.acknowledged_history_gaps === command.acknowledged_history_gaps && (!plan.history_gaps || plan.acknowledged_history_gaps)
                    && text(plan.review_token, 8192) && plan.review_token.length > 0,
                present: (plan, { current }) => [heading(L.review_title), node('p', { class: 'form-text' }, L.scope), rows(plan, current),
                    node('p', { class: 'text-break' }, tr('review_reason', { reason: plan.reason })),
                    node('p', { class: 'text-break' }, L.receipt_reference + ' ', node('code', {}, plan.operation_id)), plan.history_gaps ? node('p', {}, L.gaps_confirmed) : null,
                    node('p', { class: 'form-text' }, L.expiry)],
                command: plan => Object.fromEntries(['operation_id', 'revision', 'expected_version', 'reason', 'acknowledged_history_gaps', 'review_token'].map(key => [key, plan[key]])),
                submit: original => request(base + 'confirm/', 'POST', original),
                checkReceipt: original => fetchReceipt(original.operation_id),
                checkLabel: L.receipt_check, checkFailed: L.receipt_failed,
                binding: plan => ({studentCount:plan.rows.length}),
                validReceipt: (result, original, binding) => result && result.status === 'recorded'
                    && result.operation_id === original.operation_id && integer(result.version)
                    && result.version === original.expected_version + 1
                    && (result.student_count === undefined || result.student_count === binding.studentCount),
                returns: [[L.revise, readiness], [L.back_section, leave]], label: L.confirm,
                done: result => { reason = ''; acknowledged = false; data = null; accepted = structuredClone(result); receipt(accepted); },
            });
        }
        function receipt(result) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const title = heading(L.recorded);
            s.root.replaceChildren(s.status, title, node('p', { class: 'text-break' }, tr('original', { version: result.version })),
                node('p', { class: 'text-break' }, L.receipt_reference + ' ', node('code', {}, result.operation_id)),
                ...(result.recorded_at ? [node('p', {}, tr('metadata', { date: result.recorded_at, count: result.student_count }))] : []),
                actions(action(turn, L.refresh, readiness), action(turn, L.history, () => listing()), action(turn, L.back_section, leave)));
            s.announce(''); title.focus();
        }
        async function fetchReceipt(reference) {
            const result = await request(base + `receipts/${reference}/`);
            if (result?.section_id !== section.id || result.operation_id !== reference || result.status !== 'recorded'
                || !integer(result.version) || result.version < 1 || !timestamp(result.recorded_at)
                || !integer(result.student_count) || result.student_count < 1 || result.student_count > 50)
                throw Object.assign(new Error(), {status:403});
            return result;
        }
        function finder() {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const form = node('form', {class:'record-form'});
            const input = node('input', {id:'certification-reference', class:'form-control', type:'text',
                maxlength:26, required:true, pattern:'[0-7][0-9A-HJKMNP-TV-Z]{25}', autocomplete:'off', spellcheck:'false'});
            const submit = node('button', {type:'submit',class:'btn btn-primary mt-2'}, L.receipt_check);
            form.append(node('label', {for:input.id,class:'form-label'}, L.receipt_reference),input,submit);
            s.root.replaceChildren(s.status,heading(L.receipt_find),form,actions(action(turn,L.back_readiness,readiness)));
            s.announce('');input.focus();
            let busy = false;
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || busy || !form.reportValidity() || !id(input.value)) return;
                const reference = input.value;
                busy = true; input.readOnly = true; submit.disabled = true; s.announce(L.loading);
                task(async () => {
                    try {
                        const result = await fetchReceipt(reference);
                        if (s.current(turn)) receipt(result);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401,403].includes(error.status)) s.deny();
                        else s.announce(L.receipt_failed,true);
                    } finally {busy = false;input.readOnly = false;submit.disabled = false;}
                });
            });
        }
        function listing(before = page.before, trail = page.trail, focus = null) {
            if (trail.length >= 50) { s.announce(L.limit, true); s.status.scrollIntoView({ block: 'nearest' }); return; }
            page = { before, trail: [...trail] };
            return read(base + 'history/' + (before ? `?before=${before}` : ''), result => result && Array.isArray(result.items) && result.items.length <= 10
                && result.items.every((item, index, items) => metadata(item) && (before === 0 || item.version < before) && (index === 0 || item.version < items[index - 1].version))
                && new Set(result.items.map(item => item.operation_id)).size === result.items.length
                && (result.next_before === null || integer(result.next_before) && result.next_before > 0 && result.items.length === 10
                    && result.next_before === result.items.at(-1).version && !trail.includes(result.next_before) && (before === 0 || result.next_before < before)), (result, turn) => {
                    const title = heading(L.history_title);
                    s.root.replaceChildren(s.status, title, node('p', { class: 'form-text' }, L.history_help));
                    for (const item of result.items) {
                        const card = node('section', { class: 'record-section border rounded p-3 mb-3', 'aria-label': tr('certification', { version: item.version }) },
                            node('h4', { class: 'h6' }, tr('certification', { version: item.version })), node('p', {}, tr('metadata', { date: item.recorded_at, count: item.student_count })),
                            item.history_gaps ? node('p', {}, L.gaps_confirmed) : null);
                        if (can('sis:audit:read') && can('sis:student:read')) {
                            const open = action(turn, L.open_roster, () => detail(item)); open.dataset.certificationId = item.operation_id; card.append(open);
                        }
                        s.root.append(card);
                    }
                    if (!result.items.length) s.root.append(node('p', {}, L.empty));
                    s.root.append(actions(...(trail.length ? [action(turn, L.previous_page, () => listing(trail.at(-1), trail.slice(0, -1)))] : []),
                        ...(result.next_before ? [action(turn, L.next_page, () => listing(result.next_before, [...trail, before]))] : []),
                        action(turn, L.refresh_history, () => listing(before, trail)), action(turn, L.back_readiness, readiness)), sourceActions(turn));
                    (focus ? s.root.querySelector(`[data-certification-id="${CSS.escape(focus)}"]`) || title : title).focus();
                }, () => listing(before, trail, focus), [[L.back_readiness, readiness]]);
        }
        function detail(item) {
            return read(base + `history/${item.operation_id}/`, result => header(result, section) && metadata(result)
                && result.operation_id === item.operation_id && result.version === item.version && result.recorded_at === item.recorded_at
                && result.student_count === item.student_count && result.history_gaps === item.history_gaps && validRows(result.rows) && result.rows.length === item.student_count
                && text(result.reason, 1000) && result.reason.trim().length > 0 && typeof result.acknowledged_history_gaps === 'boolean'
                && (!result.history_gaps || result.acknowledged_history_gaps), (result, turn) => {
                    const title = heading(tr('detail_title', { section: result.section.code, version: result.version }));
                    s.root.replaceChildren(s.status, title, node('p', { class: 'text-break' }, tr('observed', { date: result.recorded_at, reason: result.reason })),
                        node('p', { class: 'form-text' }, L.detail_help), rows(result, () => s.current(turn)), actions(action(turn, L.back_history, () => listing(page.before, page.trail, item.operation_id))), sourceActions(turn));
                    title.focus();
                }, () => detail(item), [[L.back_history, () => listing(page.before, page.trail, item.operation_id)]]);
        }
        s.begin(readiness);
    } };
};
