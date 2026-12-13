/* Private, curated enrollment history retries one selected page without creating academic facts. */
window.createEnrollmentHistory = function (ui) {
    'use strict';
    const { node, request, labels: t, start, id, text, integer, instant, bounded, validChanges } = ui;
    const format = (key, values = {}) => t[key].replace(/\{(\w+)\}/g, (_, key) => String(values[key]));
    const paragraph = value => node('p', { class: 'form-text text-break' }, value);
    const closure = item => ['early_drop', 'late_drop'].includes(item.action);
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(`${value}T12:00:00Z`))
        && new Date(`${value}T12:00:00Z`).toISOString().slice(0, 10) === value;
    const validClosure = item => item.closure_policy === undefined || closure(item) && (item.closure_policy === null
        || date(item.closure_policy?.grace_ends_on)
            && (item.closure_policy.version === null || integer(item.closure_policy.version)));
    const closureEvidence = item => {
        if (!item.closure_policy) return paragraph(t.history_closure_unknown);
        const policy = item.closure_policy;
        return paragraph(format('history_closure_policy', { grace: policy.grace_ends_on,
            revision: policy.version === null ? t.history_closure_unversioned : format('window_version', { version: policy.version }) }));
    };
    const schedule = window.createRegistrationSchedule({ node });
    const chargeAmount = value => value === null || value && integer(value.minor) && value.minor > 0
        && value.minor <= 2000000000 && typeof value.currency === 'string' && /^[A-Z]{3}$/.test(value.currency);
    return function history(student, back, after = '', stack = [], focus = null, enrollment = null, inline = null, focusLookup = false) {
        if (!id(student) || after !== '' && !id(after) || stack.length > 49 || enrollment !== null && !id(enrollment)) return;
        const s = start(t.history_title, t.history_eyebrow, inline); if (!s) return;
        const search = node('input', { id: 'enrollment-history-reference', type: 'text', class: 'form-control',
            maxlength: '26', required: true, autocomplete: 'off', spellcheck: 'false', value: enrollment || '' });
        const form = node('form', { class: 'record-section' },
            node('label', { for: search.id, class: 'form-label' }, t.history_reference),
            search, node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, t.history_find));
        let position = { cursor: after, previous: stack };
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!s.live() || !form.isConnected) return;
            const reference = search.value.trim().toUpperCase();
            if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(reference)) { s.announce(t.history_invalid_reference, true); return; }
            search.value = reference;
            void page(position.cursor, position.previous, reference, reference);
        });
        function validPage(data, cursor, previous) {
            if (!data || !Array.isArray(data.items) || data.items.length > 20
                || new Set(data.items.map(item => item?.enrollment_id)).size !== data.items.length) return false;
            let last = cursor;
            for (const record of data.items) {
                if (!record || !bounded(record) || !id(record.enrollment_id) || record.enrollment_id <= last
                    || record.student_id !== student || !id(record.section_id) || !text(record.section_code) || !text(record.term_code)
                    || !['A', 'N', 'D', 'W', 'C'].includes(record.status) || typeof record.current_records_removed !== 'boolean'
                    || record.current_records_removed !== (record.status === 'D') || typeof record.earlier_history_unknown !== 'boolean'
                    || !Array.isArray(record.items) || !record.items.length || record.items.length > 2000
                    || record.selected_credits_milli !== undefined && !integer(record.selected_credits_milli)) return false;
                for (const item of record.items) {
                    if (!item || !['registered', 'observed_existing', 'early_drop', 'late_drop', 'reinstated'].includes(item.action)
                        || !(item.section_sequence === null || integer(item.section_sequence) && item.section_sequence > 0)
                        || !(item.effective_at === null || instant(item.effective_at)) || !instant(item.recorded_at)
                        || !validClosure(item)
                        || item.offering_changes !== undefined && !validChanges(item.offering_changes)) return false;
                }
                const window = record.registration_window, prerequisites = record.prerequisites;
                if (window?.opens_at && (!instant(window.opens_at) || !instant(window.closes_at) || !integer(window.course_limit)
                    || window.status === 'published' && !integer(window.version))) return false;
                if (prerequisites?.status === 'verified' && (!integer(prerequisites.supporting_record_count)
                    || !(prerequisites.requirement_group_count != null ? integer(prerequisites.requirement_group_count)
                        && (prerequisites.required_group_count == null || integer(prerequisites.required_group_count))
                        : integer(prerequisites.required_course_count)))) return false;
                last = record.enrollment_id;
            }
            return data.next_after === null || data.items.length > 0 && data.next_after === last && last > cursor && !previous.includes(last);
        }
        function controls(turn, label, run) {
            return s.button(label, () => { if (s.current(turn)) return run(); });
        }
        function chargeEvidence(record, turn, sequence = null) {
            const withdrawn = sequence !== null;
            const title = withdrawn ? format('withdrawal_charge_evidence', { order: sequence }) : t.charge_evidence;
            const region = node('section', { 'aria-label': title });
            const notice = node('p', { role: 'status', tabindex: '-1', class: 'text-break' });
            const details = node('div', { class: 'text-break' });
            let busy = false;
            const reveal = controls(turn, withdrawn ? format('withdrawal_charge_open', { order: sequence }) : t.charge_open, async () => {
                if (busy) return;
                busy = true;
                region.append(notice, details);
                notice.setAttribute('role', 'status');
                notice.textContent = t.charge_loading;
                details.replaceChildren();
                try {
                    const base = `/sis/students/${student}/registration-history/${record.enrollment_id}/`;
                    const receipt = await request(base + (withdrawn
                        ? `withdrawals/${sequence}/course-charge/` : 'original-course-charge/'));
                    if (!s.current(turn)) return;
                    if (!receipt || receipt.student_id !== student || receipt.enrollment_id !== record.enrollment_id
                        || receipt.section_id !== record.section_id || !date(receipt.effective_on)
                        || receipt.academic_records_removed !== !withdrawn || receipt.cash_refund_issued !== false
                        || (withdrawn ? receipt.section_sequence !== sequence || receipt.course_charge !== 'kept'
                            || !chargeAmount(receipt.withdrawal_credit) || !chargeAmount(receipt.proposed_tuition_credit)
                            : !['reversed', 'none'].includes(receipt.course_charge))) {
                        s.deny(); return;
                    }
                    notice.textContent = title;
                    const amount = value => ui.money(value.minor, value.currency);
                    details.replaceChildren(paragraph(t[`charge_${receipt.course_charge}`]),
                        paragraph(format(withdrawn ? 'withdrawal_charge_effective' : 'charge_effective', { date: receipt.effective_on })),
                        ...(receipt.withdrawal_credit ? [paragraph(format('withdrawal_charge_credit', {
                            amount: amount(receipt.withdrawal_credit) }))] : []),
                        ...(receipt.proposed_tuition_credit ? [paragraph(format('withdrawal_charge_proposal', {
                            amount: amount(receipt.proposed_tuition_credit) }))] : []),
                        paragraph(t.charge_no_cash));
                    reveal.textContent = t.charge_refresh;
                    notice.focus({ preventScroll: true });
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403].includes(error.status)) { s.deny(); return; }
                    notice.setAttribute('role', 'alert');
                    notice.textContent = error.status === 404 ? (withdrawn ? t.withdrawal_charge_missing : t.charge_missing) : t.charge_failed;
                    reveal.textContent = t.charge_retry;
                    notice.focus({ preventScroll: true });
                } finally { busy = false; }
            });
            region.append(reveal);
            return region;
        }
        async function page(cursor, previous, selected = null, exact = null, focusPage = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            position = { cursor, previous };
            const restoreFocus = focusPage || s.root.contains(document.activeElement);
            const retry = controls(turn, t.history_retry, () => page(cursor, previous, selected, exact, true)); retry.hidden = true;
            const returnButton = back ? controls(turn, inline?.backLabel ?? t.back_student, () => { s.dispose(); return back(); }) : null;
            const returnPage = exact && !inline ? controls(turn, t.history_back_results, () => page(cursor, previous, null, null, true)) : null;
            const prefix = inline ? [node('h3', { class: 'h5' }, t.history_title)] : [form];
            s.root.replaceChildren(...prefix, s.status, retry, ...(returnPage ? [returnPage] : []),
                ...(returnButton ? [returnButton] : [])); s.announce(t.history_loading);
            if (restoreFocus) s.status.focus({ preventScroll: true });
            try {
                const result = await request(`/sis/students/${student}/registration-history/`, 'POST',
                    exact ? { enrollment_id: exact } : { after: cursor });
                if (!s.current(turn)) return;
                if (!validPage(result, exact ? '' : cursor, exact ? [] : previous)
                    || exact && (result.next_after !== null || result.items.length > 1
                        || result.items.some(record => record.enrollment_id !== exact))) { s.deny(); return; }
                const cards = result.items.map(record => {
                    const heading = node('h3', { tabindex: '-1', 'data-enrollment-history': record.enrollment_id }, `${record.section_code} · ${record.term_code}`);
                    const panel = node('section', { class: 'record-section' }, heading,
                        paragraph(format('history_reference_value', { reference: record.enrollment_id })));
                    if (record.current_records_removed) panel.append(paragraph(t.removed));
                    if (record.earlier_history_unknown) panel.append(paragraph(t.unknown_history));
                    panel.append(paragraph(format('accepted_timetable', { schedule: schedule.text(record.schedule) })));
                    if (record.selected_credits_milli != null) panel.append(paragraph(format('selected_credits', { credits: record.selected_credits_milli / 1000 })));
                    const window = record.registration_window;
                    if (window?.opens_at) panel.append(paragraph(format('accepted_window', {
                        opens: new Date(window.opens_at).toLocaleString(), closes: new Date(window.closes_at).toLocaleString(), limit: window.course_limit,
                        publication: window.status === 'published' ? format('window_version', { version: window.version }) : t.unknown_window,
                    })));
                    const p = record.prerequisites;
                    const explanation = p?.status === 'verified'
                        ? p.requirement_group_count != null
                            ? format(p.nested_rule ? 'nested_prerequisites' : 'group_prerequisites', {
                                total: p.requirement_group_count, required: p.required_group_count ?? p.requirement_group_count, records: p.supporting_record_count,
                            }) : format('course_prerequisites', { count: p.required_course_count, records: p.supporting_record_count,
                                courses: p.required_course_count === 1 ? t.one_course : t.many_courses,
                                record: p.supporting_record_count === 1 ? t.one_record : t.many_records })
                        : p?.status === 'permission' ? t.prerequisite_permission : p?.status === 'not_required' ? t.no_prerequisites : t.unknown_prerequisites;
                    panel.append(paragraph(explanation), node('div', { class: 'table-responsive', tabindex: '0', role: 'region', 'aria-label': t.decisions },
                        ui.table([t.decision, t.order, t.effective, t.recorded_column], record.items.map(item => [
                            closure(item) ? node('div', {}, t[item.action], closureEvidence(item)) : t[item.action],
                            item.section_sequence ?? t.unknown, item.effective_at ?? t.unknown, item.recorded_at,
                        ]), t.decisions)));
                    for (const item of record.items) if (item.offering_changes?.length) panel.append(ui.changes(item.offering_changes, item.recorded_at));
                    if (!inline && record.items.some(item => item.action === 'late_drop')
                        && ui.can('sis:registration:manage') && ui.can('sis:registration:reinstate') && ui.can('sis:gradebook:closed')) {
                        const find = controls(turn, t.find_receipt, () => ui.lookup(student, record,
                            () => history(student, back, cursor, previous, record.enrollment_id, exact, null, true)));
                        find.setAttribute('data-reinstatement-lookup', record.enrollment_id);
                        panel.append(find);
                    }
                    if (!record.earlier_history_unknown && ui.can('sis:registration:manage') && ui.can('sis:finance:read')) {
                        if (record.status === 'D') panel.append(chargeEvidence(record, turn));
                        for (const item of record.items) if (item.action === 'late_drop' && integer(item.section_sequence)
                            && item.section_sequence > 0) panel.append(chargeEvidence(record, turn, item.section_sequence));
                    }
                    if (!inline && record.current_records_removed && !record.earlier_history_unknown && ui.archivedCreditLookup
                        && ['sis:student:read', 'sis:registration:manage', 'sis:registration:credits:amend'].every(duty => ui.can(duty))) {
                        const findCredit = controls(turn, t.archived_credit_lookup, () => {
                            s.dispose();
                            return ui.archivedCreditLookup(student, record,
                                () => history(student, back, cursor, previous, record.enrollment_id, exact, null, 'archived-credit'));
                        });
                        findCredit.setAttribute('data-archived-credit-lookup', record.enrollment_id);
                        panel.append(findCredit);
                    }
                    if (!inline && exact && record.current_records_removed && !record.earlier_history_unknown
                        && ui.correctArchivedCredits && ['sis:student:read', 'sis:registration:manage',
                            'sis:registration:credits:amend', 'sis:gradebook:closed'].every(duty => ui.can(duty))) {
                        const correct = controls(turn, t.archived_credit_correct, () => {
                            s.dispose();
                            return ui.correctArchivedCredits(student, record,
                                () => history(student, back, cursor, previous, record.enrollment_id, exact, null, 'archive-correction'));
                        });
                        correct.setAttribute('data-archive-correction', record.enrollment_id);
                        panel.append(correct);
                    }
                    if (!inline && ui.reRegister && record.status === 'D' && !record.earlier_history_unknown
                        && record.items.some(item => item.action === 'early_drop') && ui.can('sis:registration:manage')) {
                        const reviewNew = controls(turn, t.open_new_registration, () => ui.reRegister(student, record,
                            () => history(student, back, cursor, previous, record.enrollment_id, exact, inline, 'new-registration')));
                        reviewNew.setAttribute('data-new-registration-attempt', record.enrollment_id);
                        panel.append(reviewNew);
                    }
                    if (!inline && record.status === 'W' && !record.earlier_history_unknown && ui.can('sis:registration:reinstate') && ui.can('sis:gradebook:closed'))
                        panel.append(controls(turn, t.open_withdrawal, () => ui.open(student, record,
                            () => history(student, back, cursor, previous, record.enrollment_id, exact))));
                    return panel;
                });
                const nav = node('div', { class: 'inline-actions' });
                if (!exact && previous.length) nav.append(controls(turn, t.history_previous, () => page(previous.at(-1), previous.slice(0, -1))));
                if (!exact && result.next_after !== null && previous.length < 49) nav.append(controls(turn, t.history_next, () => page(result.next_after, [...previous, cursor])));
                if (returnPage) nav.append(returnPage);
                nav.append(controls(turn, t.history_refresh, () => exact ? page(cursor, previous, selected, exact) : page('', [])));
                s.root.replaceChildren(...prefix, s.status, paragraph(t.history_help), ...cards,
                    ...cards.length || exact ? [] : [paragraph(t.history_empty)],
                    ...result.next_after !== null && previous.length >= 49 ? [paragraph(t.history_limit)] : [], nav,
                    ...returnButton ? [returnButton] : []);
                s.announce(exact && !cards.length ? t.history_reference_missing : '');
                if (exact && !cards.length) s.status.focus({ preventScroll: true });
                if (selected) {
                    const heading = s.root.querySelector(`[data-enrollment-history="${selected}"]`);
                    const target = focusLookup === 'new-registration'
                        ? s.root.querySelector(`[data-new-registration-attempt="${selected}"]`) || heading
                        : focusLookup === 'archive-correction'
                            ? s.root.querySelector(`[data-archive-correction="${selected}"]`) || heading
                        : focusLookup === 'archived-credit'
                            ? s.root.querySelector(`[data-archived-credit-lookup="${selected}"]`) || heading
                            : focusLookup ? s.root.querySelector(`[data-reinstatement-lookup="${selected}"]`) || heading : heading;
                    target?.focus({ preventScroll: true });
                }
                else if (restoreFocus) (s.root.querySelector('[data-enrollment-history]') || s.status).focus({ preventScroll: true });
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else { retry.hidden = false; s.announce(t.history_failed, true); }
            }
        }
        s.begin(() => page(after, stack, focus, enrollment));
    };
};
