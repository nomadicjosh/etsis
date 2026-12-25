/* Private, curated enrollment history retries one selected page without creating academic facts. */
window.createEnrollmentHistory = function (ui) {
    'use strict';
    const { node, request, labels: t, start, id, text, integer, instant, bounded, validChanges } = ui;
    const format = (key, values = {}) => t[key].replace(/\{(\w+)\}/g, (_, key) => String(values[key]));
    const paragraph = value => node('p', { class: 'form-text text-break' }, value);
    // Recorded moments in the institution's zone, named, with the viewer's own time when their device differs.
    const stamp = value => window.campusTime ? window.campusTime.recordText(value) : new Date(value).toLocaleString();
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
    function validCompletionRequirements(requirements) {
        return Array.isArray(requirements) && requirements.length <= 100 && requirements.every((requirement, i) => {
            if (!requirement || !integer(requirement.requirement) || requirement.requirement < 1
                || (i && requirement.requirement <= requirements[i - 1].requirement)
                || typeof requirement.met !== 'boolean' || !requirement.window) return false;
            const { window, anchor } = requirement;
            const hasAge = window.max_age_months != null;
            return (window.from === null || date(window.from)) && (window.through === null || date(window.through))
                && (window.from !== null || window.through !== null || hasAge)
                && (!hasAge || integer(window.max_age_months) && window.max_age_months >= 1 && window.max_age_months <= 1200)
                && (anchor === null || hasAge && date(anchor?.starts_on) && date(anchor.earliest_completion_on));
        });
    }
    function validCoursework(p) {
        const rows = p.coursework_requirements;
        return ['verified', 'permission'].includes(p.status) && integer(p.requirement_group_count)
            && p.requirement_group_count <= 100 && integer(p.required_course_count) && integer(p.supporting_record_count)
            && Array.isArray(rows) && rows.length > 0 && rows.length <= 100 && rows.every((row, index) => {
                const floor = row?.minimum_grade_points_milli;
                return integer(row?.requirement) && row.requirement > (index ? rows[index - 1].requirement : 0)
                    && row.requirement <= p.requirement_group_count
                    && integer(row.required_count) && row.required_count > 0 && row.required_count <= p.required_course_count
                    && integer(row.completed_count) && row.completed_count <= p.required_course_count
                    && row.completed_count <= p.supporting_record_count
                    && ['institutional', 'transfer', 'either'].includes(row.credit_origin)
                    && (floor === null || integer(floor) && floor <= 10000);
            });
    }
    function courseworkEvidence(row) {
        return paragraph([
            format('accepted_coursework', { number: row.requirement, completed: row.completed_count, required: row.required_count }),
            t['accepted_origin_' + row.credit_origin],
            row.minimum_grade_points_milli === null ? t.accepted_passing
                : format('accepted_grade_floor', { points: row.minimum_grade_points_milli / 1000 }),
        ].join(' '));
    }
    function completionEvidence(requirement) {
        const { window, anchor } = requirement;
        const details = [format('accepted_completion_requirement', { number: requirement.requirement }),
            t[requirement.met ? 'accepted_completion_met' : 'accepted_completion_unmet']];
        if (window.from) details.push(format('accepted_completion_from', { date: window.from }));
        if (window.through) details.push(format('accepted_completion_through', { date: window.through }));
        if (window.max_age_months != null) {
            details.push(format('accepted_recency', { months: window.max_age_months }),
                anchor ? format('accepted_recency_bounds', { start: anchor.starts_on, earliest: anchor.earliest_completion_on })
                    : t.accepted_recency_unknown);
        }
        return paragraph(details.join(' '));
    }
    const schedule = window.createRegistrationSchedule({ node });
    const chargeAmount = value => value === null || value && integer(value.minor) && value.minor > 0
        && value.minor <= 2000000000 && typeof value.currency === 'string' && /^[A-Z]{3}$/.test(value.currency);
    return function history(student, back, after = '', stack = [], focus = null, enrollment = null, inline = null, focusLookup = false) {
        if (!id(student) || after !== '' && !id(after) || stack.length > 49 || enrollment !== null && !id(enrollment)) return;
        const s = start(t.history_title, t.history_eyebrow, inline, { skipPrivacy: true }); if (!s) return;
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
                    || window.status === 'published' && !integer(window.version)
                    || window.courses_before !== undefined && (!integer(window.courses_before)
                        || window.courses_before < 0 || window.courses_before >= window.course_limit))) return false;
                if (prerequisites?.coursework_requirements !== undefined && !validCoursework(prerequisites)) return false;
                if (prerequisites?.completion_requirements !== undefined
                    && !validCompletionRequirements(prerequisites.completion_requirements)) return false;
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
        function retainedMarks(record, turn) {
            const withdrawn = record.status === 'W';
            const archiveOnly = ['A', 'N'].includes(record.status);
            const sequence = withdrawn ? record.items.at(-1).section_sequence : undefined;
            const box = node('div', { class: 'my-3 text-break' });
            const panel = node('section', { class: 'mt-2', hidden: true });
            let generation = 0, opener = null;
            const unassigned = kind => kind.startsWith('unassigned_');
            const scores = kind => kind.endsWith('scores');
            const validMark = (item, kind) => id(item?.id) && integer(item.version) && item.version > 0
                && (scores(kind) ? id(item.assignment_id) && typeof item.excused === 'boolean'
                    && (item.earned_hundredths === null || integer(item.earned_hundredths) && item.earned_hundredths <= 1000000)
                    : date(item.held_on) && ['present', 'absent', 'late', 'excused'].includes(item.status));
            const valid = (page, kind, cursor, mark) => page?.student_id === student
                && page.enrollment_id === (unassigned(kind) ? null : record.enrollment_id)
                && page.review_enrollment_id === record.enrollment_id && page.section_id === record.section_id
                && page.after === (cursor || null)
                && page.withdrawal_sequence === (unassigned(kind) ? undefined : sequence)
                && page.kind === kind && Array.isArray(page.items) && page.items.length <= 25
                && (mark ? page.mark_id === mark && page.next_after === null
                    && (page.items.length === 0 || page.items.length === 1 && page.items[0]?.id === mark)
                    : page.mark_id === undefined)
                && (!cursor || page.items.length > 0)
                && page.items.every((item, i) => validMark(item, kind) && item.id > (i ? page.items[i - 1].id : cursor))
                && (page.next_after === null || page.items.length === 25 && page.next_after === page.items.at(-1).id);
            function close() {
                generation++;
                panel.replaceChildren();
                panel.hidden = true;
                if (opener === find) reference.value = '';
                opener.setAttribute('aria-expanded', 'false');
                opener.focus();
                opener = null;
            }
            function line(item, kind) {
                const parts = !scores(kind) ? [item.held_on, t['marks_' + item.status]] : [
                    format('marks_assignment', { id: item.assignment_id }),
                    item.earned_hundredths === null ? t.marks_ungraded
                        : format('marks_points', { points: (item.earned_hundredths / 100).toFixed(2) }),
                    ...(item.excused ? [t.marks_excused] : []),
                ];
                parts.unshift(format('marks_reference', { id: item.id }));
                return node('li', {}, [...parts, format('marks_version', { version: item.version })].join(' · '));
            }
            function comparison(kind, item, current) {
                const referenceField = name => node('input', { id: 'compare-' + name + '-' + record.enrollment_id,
                    type: 'text', class: 'form-control', maxlength: 26, autocomplete: 'off', spellcheck: 'false' });
                const other = referenceField('removed'), field = referenceField('current');
                const order = node('input', { id: 'compare-order-' + record.enrollment_id, type: 'text',
                    inputmode: 'numeric', class: 'form-control', maxlength: 10, autocomplete: 'off' });
                const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, t.marks_compare);
                const result = node('div', { id: 'compare-result-' + record.enrollment_id, class: 'mt-2' });
                const earlier = unassigned(kind);
                const attribution = node('div', { class: 'mt-3' });
                const markPath = `/sis/students/${student}/registration-history/${record.enrollment_id}/marks/${kind}/`;
                const matchesAttribution = data => data?.student_id === student && data.section_id === record.section_id
                    && data.mark_id === item.id && data.kind === kind && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(data.enrollment_id);
                const attributionReference = reference => paragraph(format('marks_attribution_reference', { id: reference }));
                function attributionFinder() {
                    const input = node('input', { class: 'form-control', maxlength: '26', required: true,
                        autocomplete: 'off', spellcheck: 'false' });
                    const check = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, t.marks_attribution_check);
                    const output = node('div');
                    const form = node('form', {}, node('label', { class: 'd-block' }, t.marks_attribution_receipt_reference, input), check, output);
                    form.addEventListener('submit', async event => {
                        event.preventDefault();
                        if (!current() || !attribution.contains(form) || check.disabled || !form.reportValidity()) return;
                        const reference = input.value.trim().toUpperCase();
                        const status = node('p', { role: 'status', tabindex: '-1' });
                        output.replaceChildren(status);
                        if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(reference)) {
                            status.textContent = t.marks_attribution_receipt_failed;
                            status.focus();
                            return;
                        }
                        check.disabled = input.readOnly = true;
                        try {
                            const receipt = await request(markPath + 'attribute/receipt/', 'POST', {
                                section_id: record.section_id, mark_id: item.id, operation_id: reference,
                            });
                            if (!current() || !attribution.contains(form)) return;
                            if (!matchesAttribution(receipt) || receipt.enrollment_id !== record.enrollment_id
                                || receipt.operation_id !== reference || !['attributed', 'voided'].includes(receipt.status)
                                || !Number.isSafeInteger(receipt.version) || receipt.version < 1
                                || !Number.isSafeInteger(receipt.current_version) || receipt.current_version < receipt.version
                                || typeof receipt.recorded_at !== 'string' || !Number.isFinite(Date.parse(receipt.recorded_at))) return s.deny();
                            status.textContent = receipt.status === 'attributed' ? t.marks_original_attributed : t.marks_original_voided;
                            output.append(attributionReference(reference), paragraph(stamp(receipt.recorded_at)));
                            if (receipt.current_version > receipt.version) output.append(paragraph(t.marks_later_attribution));
                        } catch (error) {
                            if (!current() || !attribution.contains(form)) return;
                            if ([401, 403].includes(error.status)) return s.deny();
                            status.textContent = t.marks_attribution_receipt_failed;
                            status.setAttribute('role', 'alert');
                        } finally {
                            check.disabled = input.readOnly = false;
                            if (current() && output.contains(status) && attribution.contains(form)) status.focus();
                        }
                    });
                    return node('details', { class: 'mb-3' }, node('summary', {}, t.marks_attribution_find), form);
                }
                function showAttribution(data) {
                    const previous = data.attribution;
                    const recorded = previous ? paragraph(format('marks_attributed', { id: previous.enrollment_id })) : null;
                    if (previous && (!matchesAttribution(previous)
                        || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(previous.operation_id))) return s.deny();
                    if (previous && previous.enrollment_id !== record.enrollment_id) {
                        attribution.replaceChildren(recorded, attributionFinder());
                        return;
                    }
                    const operation = data.attribution_operation_id;
                    if (operation === undefined) return;
                    if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(operation)
                        || !Number.isSafeInteger(data.attribution_version) || data.attribution_version < 0
                        || !/^[a-f0-9]{64}$/.test(data.source_hash)) return s.deny();
                    const evidence = node('input', { class: 'form-control', maxlength: '200', required: true, autocomplete: 'off' });
                    const reason = node('input', { class: 'form-control', maxlength: '1000', required: true, autocomplete: 'off' });
                    const verified = node('input', { type: 'checkbox', class: 'form-check-input me-2', required: true });
                    const fieldset = node('fieldset', {},
                        node('legend', { class: 'h6' }, previous ? t.marks_void_attribution : t.marks_attribute),
                        paragraph(format('marks_attribute_target', { id: record.enrollment_id })),
                        node('label', { class: 'd-block mb-2' }, t.marks_attribute_evidence, evidence),
                        node('label', { class: 'd-block mb-2' }, previous ? t.marks_void_reason : t.marks_attribute_reason, reason),
                        node('label', { class: 'd-block mb-2' }, verified, previous ? t.marks_void_verified : t.marks_attribute_verified));
                    const save = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, previous ? t.marks_void_attribution : t.marks_attribute_save);
                    const checkSaved = node('button', { type: 'button', class: 'btn btn-outline-primary', hidden: true },
                        t.marks_attribute_check_saved);
                    const notice = node('p', { tabindex: '-1', role: 'status' });
                    const editor = node('form', {}, attributionReference(operation), fieldset,
                        node('div', { class: 'd-flex flex-wrap gap-2' }, save, checkSaved), notice);
                    let command = null;
                    const activeEditor = () => current() && attribution.contains(editor);
                    function complete(receipt, fromLookup = false) {
                        if (!matchesAttribution(receipt) || receipt.operation_id !== operation
                            || receipt.enrollment_id !== record.enrollment_id
                            || receipt.status !== (previous ? 'voided' : 'attributed')
                            || receipt.version !== data.attribution_version + 1
                            || !Number.isSafeInteger(receipt.current_version)
                            || receipt.current_version < receipt.version
                            || fromLookup && (typeof receipt.recorded_at !== 'string' || !Number.isFinite(Date.parse(receipt.recorded_at)))) {
                            s.deny(); return;
                        }
                        notice.textContent = receipt.current_version !== receipt.version ? t.marks_later_attribution
                            : previous ? t.marks_void_recorded
                            : format('marks_attributed', { id: receipt.enrollment_id });
                        result.querySelector('[role="status"]').textContent = t.marks_compare_attributed;
                        attribution.replaceChildren(notice, attributionReference(operation), attributionFinder());
                        notice.focus();
                    }
                    checkSaved.addEventListener('click', async () => {
                        if (!activeEditor() || !command || checkSaved.disabled) return;
                        save.disabled = checkSaved.disabled = submit.disabled = true;
                        try {
                            const receipt = await request(markPath + 'attribute/receipt/', 'POST', {
                                section_id: record.section_id, mark_id: item.id, operation_id: operation,
                            });
                            if (activeEditor()) complete(receipt, true);
                        } catch (error) {
                            if (!activeEditor()) return;
                            if ([401, 403].includes(error.status)) return s.deny();
                            notice.textContent = t.marks_attribution_receipt_failed;
                            notice.focus();
                        } finally {
                            if (current() && attribution.contains(notice)) {
                                save.disabled = checkSaved.disabled = submit.disabled = false;
                            }
                        }
                    });
                    attribution.replaceChildren(...(recorded ? [recorded] : []), attributionFinder(), editor);
                    editor.addEventListener('submit', async event => {
                        event.preventDefault();
                        if (!current() || !attribution.contains(editor) || save.disabled || !editor.reportValidity()) return;
                        command ??= { section_id: record.section_id, mark_id: item.id, version: item.version,
                            operation_id: operation, source_hash: data.source_hash, verified: verified.checked,
                            attribution_version: data.attribution_version,
                            ...(previous ? { target_operation_id: previous.operation_id } : {}),
                            evidence_reference: evidence.value.trim(), reason: reason.value.trim() };
                        fieldset.disabled = true;
                        save.disabled = checkSaved.disabled = submit.disabled = true;
                        try {
                            const receipt = await request(markPath + 'attribute/', 'POST', command);
                            if (!current() || !attribution.contains(editor)) return;
                            complete(receipt);
                        } catch (error) {
                            if (!current() || !attribution.contains(editor)) return;
                            if ([401, 403, 404].includes(error.status)) return s.deny();
                            if ([400, 409, 422].includes(error.status)) {
                                command = null;
                                checkSaved.hidden = true;
                                fieldset.disabled = false;
                                notice.textContent = error.status === 409 ? t.marks_compare_changed : t.marks_attribute_invalid;
                            } else {
                                notice.textContent = t.marks_attribute_retry;
                                checkSaved.hidden = false;
                            }
                        } finally {
                            if (current() && attribution.contains(notice)) {
                                save.disabled = checkSaved.disabled = submit.disabled = false;
                                notice.focus();
                            }
                        }
                    });
                }
                const form = node('form', {}, paragraph(earlier ? (archiveOnly || withdrawn ? t.marks_compare_active_scope : t.marks_compare_scope) : t.marks_retained_scope),
                    node('label', { for: other.id, class: 'form-label' }, t.marks_compare_other), other,
                    node('label', { for: field.id, class: 'form-label mt-2' }, t.marks_compare_active), field,
                    node('label', { for: order.id, class: 'form-label mt-2' }, t.marks_compare_order), order, submit, result);
                const same = candidate => validMark(candidate, kind) && (scores(kind)
                    ? candidate.assignment_id === item.assignment_id : candidate.held_on === item.held_on);
                const original = candidate => same(candidate) && candidate.id === item.id && candidate.version === item.version
                    && (scores(kind) ? candidate.earned_hundredths === item.earned_hundredths && candidate.excused === item.excused
                        : candidate.status === item.status);
                const show = (title, value) => result.append(node('h4', { class: 'h6 mt-3' }, title),
                    value ? node('ul', {}, line(value, kind)) : paragraph(t.marks_compare_empty));
                const retained = (candidate, enrollment) => candidate === null
                    || enrollment !== null && same(candidate) && candidate.enrollment_id === enrollment;
                const fields = [other, field, order];
                function clearResult() {
                    result.replaceChildren();
                    attribution.replaceChildren();
                    for (const input of fields) {
                        input.removeAttribute('aria-invalid');
                        input.removeAttribute('aria-describedby');
                    }
                }
                for (const input of fields) input.addEventListener('input', clearResult);
                form.addEventListener('submit', async event => {
                    event.preventDefault();
                    if (!current() || submit.disabled) return;
                    clearResult();
                    const selected = new Set([record.enrollment_id]);
                    for (const input of [other, field]) {
                        input.value = input.value.trim().toUpperCase();
                        if (!input.value) continue;
                        if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(input.value) || selected.has(input.value)) {
                            result.replaceChildren(node('p', { role: 'alert' }, t.marks_compare_invalid));
                            input.setAttribute('aria-invalid', 'true');
                            input.setAttribute('aria-describedby', result.id);
                            input.focus();
                            return;
                        }
                        selected.add(input.value);
                    }
                    const active = field.value || null, archived = other.value || null;
                    const value = order.value.trim();
                    const sequence = value ? Number(value) : undefined;
                    if (value && (!active || !/^[1-9][0-9]{0,9}$/.test(value) || sequence > 2147483646)) {
                        const invalid = active ? order : field;
                        result.replaceChildren(node('p', { role: 'alert' }, t.marks_compare_invalid_order));
                        invalid.setAttribute('aria-invalid', 'true');
                        invalid.setAttribute('aria-describedby', result.id);
                        invalid.focus();
                        return;
                    }
                    if (!earlier && !active && !archived) {
                        result.replaceChildren(node('p', { role: 'alert' }, t.marks_retained_scope));
                        other.setAttribute('aria-invalid', 'true');
                        other.setAttribute('aria-describedby', result.id);
                        other.focus();
                        return;
                    }
                    other.disabled = field.disabled = order.disabled = submit.disabled = true;
                    const status = node('p', { role: 'status', tabindex: '-1' }, t.marks_compare_loading);
                    result.replaceChildren(status);
                    status.focus();
                    try {
                        const data = await request(
                            markPath + 'compare/',
                            'POST', { section_id: record.section_id, mark_id: item.id, version: item.version,
                                ...(archived ? { other_removed_enrollment_id: archived } : {}),
                                ...(sequence ? { withdrawal_sequence: sequence } : {}),
                                ...(active ? { current_enrollment_id: active } : {}) });
                        if (!current() || !result.contains(status)) return;
                        if (data?.student_id !== student || data.section_id !== record.section_id
                            || data.review_enrollment_id !== record.enrollment_id || data.current_enrollment_id !== active
                            || data.other_removed_enrollment_id !== archived || data.withdrawal_sequence !== sequence
                            || data.kind !== kind || (earlier ? !original(data.unassigned)
                                : data.unassigned !== null || !original(data.removed))
                            || !retained(data.removed, record.enrollment_id)
                            || !retained(data.other_removed, archived)
                            || !retained(data.current, active)) return s.deny();
                        const marks = [data.removed, data.other_removed, data.current].filter(Boolean);
                        if (new Set(marks.map(mark => mark.id)).size !== marks.length) return s.deny();
                        status.textContent = earlier
                            ? (data.attribution ? t.marks_compare_attributed : t.marks_compare_done)
                            : t.marks_retained_done;
                        show(format(archiveOnly || withdrawn ? 'marks_compare_selected' : 'marks_compare_removed',
                            { id: record.enrollment_id }), data.removed);
                        if (archived) show(format('marks_compare_removed', { id: archived }), data.other_removed);
                        if (active) show(format(sequence ? 'marks_compare_withdrawn' : 'marks_compare_current',
                            { id: active, order: sequence }), data.current);
                        if (earlier) showAttribution(data);
                    } catch (error) {
                        if (!current()) return;
                        if ([401, 403, 404].includes(error.status)) return s.deny();
                        if (error.status === 409) {
                            resetLookup();
                            feedback.textContent = t.marks_compare_changed;
                            find.focus();
                            return;
                        }
                        status.setAttribute('role', 'alert');
                        status.textContent = t.marks_compare_failed;
                    } finally { other.disabled = field.disabled = order.disabled = submit.disabled = false; }
                });
                return node('div', {}, form, attribution);
            }
            async function load(kind, cursor = '', stack = [], mark = null) {
                const serial = ++generation;
                const current = () => s.current(turn) && panel.isConnected && serial === generation;
                const control = (label, run) => controls(turn, label, () => current() && run());
                const notice = node('p', { role: 'status', tabindex: '-1' }, t.marks_loading);
                panel.hidden = false;
                panel.setAttribute('aria-label', t['marks_' + kind]);
                panel.replaceChildren(paragraph(unassigned(kind) ? t.marks_unassigned_help : withdrawn ? t.marks_withdrawn_note : t.marks_note),
                    notice, control(unassigned(kind) ? t.marks_unassigned_close : t.marks_close, close));
                notice.focus();
                try {
                    const page = await request(`/sis/students/${student}/registration-history/${record.enrollment_id}/marks/${kind}/`,
                        'POST', { section_id: record.section_id, ...(withdrawn && !unassigned(kind) ? { withdrawal_sequence: sequence } : {}),
                            ...(cursor ? { after: cursor } : {}), ...(mark ? { mark_id: mark } : {}) });
                    if (!current()) return;
                    if (!valid(page, kind, cursor, mark)) return s.deny();
                    if (mark) notice.textContent = page.items.length ? t.marks_lookup_result : t.marks_lookup_empty;
                    else notice.textContent = page.items.length
                        ? format('marks_page', { page: stack.length + 1, count: page.items.length }) : unassigned(kind) ? t.marks_unassigned_empty : t.marks_empty;
                    if (scores(kind)) panel.append(paragraph(t.marks_score_help));
                    if (page.items.length) panel.append(node('ul', {}, ...page.items.map(item => line(item, kind))));
                    if ((!withdrawn || unassigned(kind)) && mark && page.items.length) panel.append(comparison(kind, page.items[0], current));
                    if (stack.length) panel.append(control(t.marks_previous, () => load(kind, stack.at(-1), stack.slice(0, -1))));
                    if (page.next_after) panel.append(control(t.marks_next, () => load(kind, page.next_after, [...stack, cursor])));
                } catch (error) {
                    if (!current()) return;
                    if ([401, 403, 404].includes(error.status)) return s.deny();
                    notice.setAttribute('role', 'alert');
                    notice.textContent = t.marks_failed;
                    panel.append(control(mark ? t.marks_lookup_retry : t.marks_retry, () => load(kind, cursor, stack, mark)));
                }
            }
            const earlier = node('fieldset', { class: 'mt-3' },
                node('legend', { class: 'h6' }, t.marks_unassigned_title),
                paragraph(t.marks_unassigned_scope));
            const kinds = archiveOnly ? [] : ['scores', 'attendance'];
            kinds.push('unassigned_scores', 'unassigned_attendance');
            const source = node('select', { id: 'mark-kind-' + record.enrollment_id, class: 'form-select' },
                ...kinds.map(kind => node('option', { value: kind }, t['marks_' + kind])));
            const reference = node('input', { id: 'mark-reference-' + record.enrollment_id, type: 'text', class: 'form-control', maxlength: '26',
                autocomplete: 'off', spellcheck: 'false', required: true });
            const find = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, t.marks_find);
            const feedback = node('p', { role: 'alert', class: 'text-danger' });
            const lookup = node('form', { class: 'mt-3' },
                node('label', { for: source.id, class: 'form-label' }, t.marks_kind), source,
                node('label', { for: reference.id, class: 'form-label mt-2' }, t.marks_lookup_reference), reference, feedback, find);
            function resetLookup() {
                feedback.textContent = '';
                reference.removeAttribute('aria-invalid');
                if (opener !== find) return;
                generation++;
                opener = null;
                find.setAttribute('aria-expanded', 'false');
                panel.replaceChildren();
                panel.hidden = true;
            }
            reference.addEventListener('input', resetLookup);
            source.addEventListener('change', resetLookup);
            lookup.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || !lookup.isConnected) return;
                const mark = reference.value.trim().toUpperCase();
                if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(mark)) {
                    reference.setAttribute('aria-invalid', 'true');
                    feedback.textContent = t.marks_lookup_invalid;
                    reference.focus();
                    return;
                }
                reference.value = mark;
                opener?.setAttribute('aria-expanded', 'false');
                opener = find;
                find.setAttribute('aria-expanded', 'true');
                void load(source.value, '', [], mark);
            });
            for (const kind of kinds) {
                const open = controls(turn, t['marks_' + kind], () => {
                    if (opener === open) return close();
                    opener?.setAttribute('aria-expanded', 'false');
                    opener = open;
                    open.setAttribute('aria-expanded', 'true');
                    void load(kind);
                });
                open.setAttribute('aria-expanded', 'false');
                (unassigned(kind) ? earlier : box).append(open);
            }
            box.append(earlier);
            box.append(lookup, panel);
            return box;
        }
        function removedCharge(receipt, section, enrollment) {
            return receipt?.student_id === student && receipt.section_id === section && receipt.enrollment_id === enrollment
                && date(receipt.effective_on) && receipt.academic_records_removed === true && receipt.cash_refund_issued === false
                && ['reversed', 'none'].includes(receipt.course_charge)
                && receipt.withdrawal_credit === undefined && receipt.proposed_tuition_credit === undefined;
        }
        function compareCharges(original, turn, base) {
            const reference = node('input', { class: 'form-control', maxlength: 26, required: true, autocomplete: 'off' });
            const submit = node('button', { class: 'btn btn-outline-primary mt-2', type: 'submit' }, t.charge_compare);
            const result = node('div', { class: 'mt-2', 'aria-live': 'polite' });
            const form = node('form', { class: 'my-3' }, paragraph(t.charge_compare_help),
                node('label', { class: 'form-label d-block' }, t.charge_compare_reference, reference), submit, result);
            let revision = 0;
            const clear = () => { revision++; result.replaceChildren(); };
            reference.addEventListener('input', clear);
            const report = key => result.replaceChildren(node('p', { role: 'alert' }, t[key]));
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (submit.disabled || !s.current(turn) || !form.isConnected) return;
                clear();
                const current = revision, later = reference.value.trim().toUpperCase();
                if (!id(later) || later === original.enrollment_id) { report('charge_compare_invalid'); return; }
                submit.disabled = true;
                result.append(paragraph(t.charge_loading));
                try {
                    const pair = await request(base + 'original-course-charge/compare/', 'POST', { later_enrollment_id: later });
                    if (!s.current(turn) || !form.isConnected || current !== revision) return;
                    if (!removedCharge(pair?.original, original.section_id, original.enrollment_id)
                        || pair.original.course_charge !== original.course_charge || pair.original.effective_on !== original.effective_on
                        || !removedCharge(pair.later, original.section_id, later)) {
                        s.deny(); return;
                    }
                    const heading = node('h5', { class: 'h6', tabindex: '-1' }, t.charge_compare_heading);
                    result.replaceChildren(heading, paragraph(format('charge_compare_attempt', { reference: later })),
                        paragraph(t['charge_' + pair.later.course_charge]),
                        paragraph(format('charge_effective', { date: pair.later.effective_on })), paragraph(t.charge_no_cash),
                        controls(turn, t.charge_compare_clear, () => { clear(); reference.value = ''; reference.focus(); }));
                    heading.focus();
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403].includes(error.status)) { s.deny(); return; }
                    if (form.isConnected && current === revision) report(error.status === 404 ? 'charge_compare_missing' : 'charge_failed');
                } finally { submit.disabled = false; }
            });
            return form;
        }
        function chargeEvidence(record, turn, sequence = null) {
            const withdrawn = sequence !== null;
            const title = withdrawn ? format('withdrawal_charge_evidence', { order: sequence }) : t.charge_evidence;
            const region = node('section', { 'aria-label': title });
            const notice = node('p', { role: 'status', tabindex: '-1', class: 'text-break' });
            const details = node('div', { class: 'text-break' });
            let busy = false;
            const reveal = controls(turn, withdrawn ? format('withdrawal_charge_open', { order: sequence }) : t.charge_open, async () => {
                if (busy || !region.isConnected) return;
                busy = true;
                region.append(notice, details);
                notice.setAttribute('role', 'status');
                notice.textContent = t.charge_loading;
                details.replaceChildren();
                try {
                    const base = `/sis/students/${student}/registration-history/${record.enrollment_id}/`;
                    const receipt = await request(base + (withdrawn
                        ? `withdrawals/${sequence}/course-charge/` : 'original-course-charge/'));
                    if (!s.current(turn) || !region.isConnected) return;
                    if (!receipt || receipt.student_id !== student || receipt.enrollment_id !== record.enrollment_id
                        || receipt.section_id !== record.section_id || !date(receipt.effective_on)
                        || receipt.academic_records_removed !== !withdrawn || receipt.cash_refund_issued !== false
                        || (withdrawn ? receipt.section_sequence !== sequence || receipt.course_charge !== 'kept'
                            || !chargeAmount(receipt.withdrawal_credit) || !chargeAmount(receipt.proposed_tuition_credit)
                            : !removedCharge(receipt, record.section_id, record.enrollment_id))) {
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
                    if (!withdrawn) details.append(compareCharges(receipt, turn, base));
                    reveal.textContent = t.charge_refresh;
                    notice.focus({ preventScroll: true });
                } catch (error) {
                    if (!s.current(turn) || !region.isConnected) return;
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
        function timeline(record, turn) {
            const host = node('div');
            const size = 20;
            const total = record.items.length;
            const finance = !record.earlier_history_unknown && ui.can('sis:registration:manage') && ui.can('sis:finance:read');
            function draw(offset, focus = false) {
                const items = record.items.slice(offset, offset + size);
                const range = node('p', { role: 'status', tabindex: '-1' }, format('history_decision_range', {
                    first: offset + 1, last: offset + items.length, total,
                }));
                const go = target => () => {
                    if (host.isConnected && range.isConnected) draw(target, true);
                };
                host.replaceChildren();
                if (total > size) {
                    const nav = node('div', { class: 'inline-actions' });
                    if (offset) nav.append(controls(turn, t.history_earlier_decisions, go(offset - size)));
                    if (offset + size < total) nav.append(controls(turn, t.history_later_decisions, go(offset + size)));
                    host.append(range, nav);
                }
                host.append(node('div', { class: 'table-responsive', tabindex: '0', role: 'region', 'aria-label': t.decisions },
                    ui.table([t.decision, t.order, t.effective, t.recorded_column], items.map(item => [
                        closure(item) ? node('div', {}, t[item.action], closureEvidence(item)) : t[item.action],
                        item.section_sequence ?? t.unknown, item.effective_at ? stamp(item.effective_at) : t.unknown,
                        stamp(item.recorded_at),
                    ]), t.decisions)));
                for (const item of items) {
                    if (item.offering_changes?.length) host.append(ui.changes(item.offering_changes, item.recorded_at));
                    if (finance && item.action === 'late_drop' && integer(item.section_sequence) && item.section_sequence > 0) {
                        host.append(chargeEvidence(record, turn, item.section_sequence));
                    }
                    if (finance && record.status === 'D' && item.action === 'early_drop') {
                        host.append(chargeEvidence(record, turn));
                    }
                }
                if (focus) range.focus();
            }
            draw(Math.floor((total - 1) / size) * size);
            return host;
        }
        async function page(cursor, previous, selected = null, exact = null, focusPage = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            if (!inline?.host) ui.clearPrivacy(s.root);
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
                if (result?.student_id !== student || result.after !== (exact ? null : cursor || null)
                    || result.enrollment_id !== exact || !validPage(result, exact ? '' : cursor, exact ? [] : previous)
                    || exact && (result.next_after !== null || result.items.length > 1
                        || result.items.some(record => record.enrollment_id !== exact))) { s.deny(); return; }
                if (!inline?.host) ui.bindPrivacy(s.root, student, null, () => {
                    if (s.current(turn)) s.deny();
                });
                let findCorrection = null;
                if (!inline && !exact && ui.findArchivedCorrection && ['sis:student:read', 'sis:registration:manage',
                    'sis:registration:credits:amend', 'sis:gradebook:closed'].every(duty => ui.can(duty))) {
                    findCorrection = controls(turn, t.archived_credit_find, () => {
                        s.dispose();
                        return ui.findArchivedCorrection(student,
                            () => history(student, back, cursor, previous, null, null, null, 'find-correction'));
                    });
                    prefix.push(findCorrection);
                }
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
                        opens: stamp(window.opens_at), closes: stamp(window.closes_at), limit: window.course_limit,
                        publication: window.status === 'published' ? format('window_version', { version: window.version }) : t.unknown_window,
                    })));
                    if (window?.courses_before !== undefined) panel.append(paragraph(format('accepted_course_count', {
                        count: window.courses_before,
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
                    panel.append(paragraph(explanation), ...(p?.coursework_requirements ?? []).map(courseworkEvidence),
                        ...(p?.completion_requirements ?? []).map(completionEvidence), timeline(record, turn));
                    if (!inline && record.items.some(item => item.action === 'late_drop')
                        && ui.can('sis:registration:manage') && ui.can('sis:registration:reinstate') && ui.can('sis:gradebook:closed')) {
                        const find = controls(turn, t.find_receipt, () => ui.lookup(student, record,
                            () => history(student, back, cursor, previous, record.enrollment_id, exact, null, true)));
                        find.setAttribute('data-reinstatement-lookup', record.enrollment_id);
                        panel.append(find);
                    }
                    const last = record.items.at(-1);
                    const withdrawal = record.status === 'W' && last.action === 'late_drop' && last.section_sequence > 0;
                    const archiveEligible = ['A', 'N'].includes(record.status);
                    if (!inline && exact && (record.current_records_removed || withdrawal || archiveEligible)
                        && !record.earlier_history_unknown
                        && ['sis:student:read', 'sis:registration:manage', 'sis:gradebook:manage', 'sis:gradebook:closed']
                            .every(duty => ui.can(duty))) panel.append(retainedMarks(record, turn));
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
                if (findCorrection && focusLookup === 'find-correction' && !restoreFocus) findCorrection.focus();
                else if (selected) {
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
