/* Reasoned restoration of the selected withdrawn attempt, using the shared registration checks. */
window.reinstatementCeuText = (preservation, labels) => labels.reinstatement_preserves
    .replace(/\{(award|date|count)\}/g, (_, key) => ({
        award: window.earnedCeuText(preservation.award, labels),
        date: preservation.award.completed_on,
        count: preservation.decision_count,
    })[key]);
window.createEnrollmentReinstatement = function (ui) {
    "use strict";
    const { node, request, task, openDrawer } = ui;
    const labels = ui.reinstatementLabels;
    const offeringChanges = (changes, recordedAt = null) => {
        if (!changes?.length) return null;
        const list = node('dl', { class: 'mb-0' });
        for (const change of changes) {
            const value = current => change.field === 'fee_minor'
                ? ui.money(current, change.currency)
                : change.field === 'web_registration' ? (current ? labels.enabled : labels.disabled) : String(current);
            list.append(node('dt', {}, labels[change.field]), node('dd', { class: 'text-break' },
                change.field === 'faculty_user_id' ? labels.faculty_changed
                    : `${labels.previous}: ${value(change.previous)}. ${labels.current}: ${value(change.current)}.`));
        }
        return node('section', { class: 'alert alert-info', 'aria-label': labels.changes },
            node('h4', {}, labels.changes),
            recordedAt ? node('p', {}, labels.recorded.replace('{when}', recordedAt)) : null,
            node('p', {}, labels.help), list);
    };
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const instant = value => text(value) && Number.isFinite(Date.parse(value));
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value + 'T00:00:00Z')) && new Date(value + 'T00:00:00Z').toISOString().slice(0, 10) === value;
    const list = (value, max, valid) => Array.isArray(value) && value.length <= max && value.every(valid);
    const trim = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const format = (key, values = {}) => labels[key].replace(/\{(\w+)\}/g, (_, key) => String(values[key]));
    const paragraph = value => node('p', { class: 'text-break' }, value);
    const validChanges = value => list(value, 5, change => change && ['publication', 'capacity', 'web_registration', 'fee_minor', 'faculty_user_id'].includes(change.field)
        && (change.field === 'faculty_user_id' ? Object.keys(change).length === 1
            : change.field === 'web_registration' ? typeof change.previous === 'boolean' && typeof change.current === 'boolean'
                : integer(change.previous) && integer(change.current) && (change.field !== 'fee_minor' || /^[A-Z]{3}$/.test(change.currency))))
        && new Set(value.map(change => change.field)).size === value.length;
    function bounded(value, depth = 0, budget = { left: 24000 }) {
        if (--budget.left < 0 || depth > 20) return false;
        if (value == null || typeof value === 'boolean') return true;
        if (typeof value === 'string') return text(value);
        if (typeof value === 'number') return Number.isFinite(value);
        if (Array.isArray(value)) return value.length <= 2000 && value.every(item => bounded(item, depth + 1, budget));
        return typeof value === 'object' && Object.keys(value).length <= 1000 && Object.values(value).every(item => bounded(item, depth + 1, budget));
    }
    let session = null;
    function start(title, eyebrow = labels.eyebrow, inline = null, drawerOptions = {}) {
        if (session && !session.beforeLeave()) return null;
        session?.dispose();
        session = window.createRegistrationChangeSession({ node, request, task,
            open: title => inline?.host ?? openDrawer(title, eyebrow, drawerOptions),
            isCurrent: inline?.active,
            onDenied: inline?.denied ?? ui.onDenied,
            labels: { ...common, refresh: labels.refresh, loading: labels.loading, read_failed: labels.read_failed,
                fresh: labels.fresh, pending: labels.pending, saved: labels.saved, return: labels.view_history } }, title);
        return session;
    }
    function validReview(plan, student, record, reason) {
        if (!plan || plan.enrollment_id !== record.enrollment_id || !id(plan.operation_id) || !/^[a-f0-9]{64}$/.test(plan.revision)
            || typeof plan.review_token !== 'string' || !plan.review_token || plan.review_token.length > 8192
            || plan.reason !== trim(reason) || typeof plan.can_confirm !== 'boolean' || plan.previous_status !== 'W'
            || !['A', 'N'].includes(plan.restored_status) || !instant(plan.withdrawn_at) || !instant(plan.expires_at)
            || !integer(plan.attempted_milli) || plan.financial_effect !== 'preserve_existing_postings'
            || !bounded(plan.section) || !bounded(plan.student)) return false;
        const section = plan.section, owner = plan.student;
        if (!section || section.id !== record.section_id || !text(section.code) || !integer(section.seats_remaining)
            || typeof section.active !== 'boolean' || !(section.section_version_id === null || id(section.section_version_id))
            || !list(section.prerequisite_courses, 1000, item => item && (item.code === null || text(item.code)) && (item.title === null || text(item.title)))
            || !list(section.corequisite_courses, 1000, item => item && (item.code === null || text(item.code)) && (item.title === null || text(item.title)))
            || !owner || owner.id !== student || owner.enrollment_id !== null
            || !['given_name', 'family_name', 'institutional_id'].every(key => text(owner[key]))
            || !list(owner.issues, 1000, text) || !list(owner.readiness, 100, check => check && text(check.label) && text(check.status)
                && text(check.message) && (check.next_step == null || text(check.next_step)))
            || !owner.schedule || !text(owner.schedule.status) || typeof owner.schedule.blocked !== 'boolean'
            || !integer(owner.schedule.conflict_count) || !integer(owner.schedule.unpublished_count)
            || owner.schedule.conflicts !== undefined && !list(owner.schedule.conflicts, 1000, item => item && text(item.section_code) && instant(item.starts_at) && instant(item.ends_at))
            || !owner.prerequisites || !text(owner.prerequisites.status) || !owner.corequisites || !text(owner.corequisites.status)) return false;
        if (plan.can_confirm && (!section.active || section.seats_remaining < 1 || owner.issues.length || owner.schedule.blocked
            || owner.prerequisites.status === 'missing' || owner.corequisites.status === 'missing')) return false;
        const quantity = plan.registered_credit_restoration, ceus = plan.ceu_preservation;
        return (quantity === undefined || quantity && integer(quantity.original_milli) && integer(quantity.registered_milli)
                && integer(quantity.correction_count) && quantity.correction_count > 0)
            && (ceus === undefined || ceus && integer(ceus.decision_count) && ceus.decision_count > 0 && ceus.award
                && integer(ceus.award.offered_milli) && (ceus.award.earned_milli === null || integer(ceus.award.earned_milli) && ceus.award.earned_milli <= ceus.award.offered_milli)
                && id(ceus.award.section_version_id) && date(ceus.award.completed_on))
            && validChanges(plan.offering_changes);
    }
    const receiptBase = (student, record) =>
        `/sis/students/${student}/sections/${record.section_id}/enrollments/${record.enrollment_id}/reinstatement/`;
    const validReceipt = (receipt, record, operation, status = null) => receipt && receipt.operation_id === operation
        && receipt.enrollment_id === record.enrollment_id && (status ? receipt.status === status : ['A', 'N'].includes(receipt.status))
        && id(receipt.academic_credit_id) && integer(receipt.version) && receipt.version >= 2
        && integer(receipt.academic_version) && receipt.academic_version > 0;
    function showSaved(student, receipt, back, savedSession, restore = false, reopen = null) {
        const turn = savedSession.next(); if (turn === null) return;
        const exact = savedSession.button(labels.view_attempt, () => {
            if (!savedSession.current(turn)) return;
            savedSession.dispose();
            return history(student, () => {
                if (reopen) return reopen();
                const resumed = start(labels.title);
                resumed?.begin(() => showSaved(student, receipt, back, resumed, true));
            }, '', [], receipt.enrollment_id, receipt.enrollment_id, { backLabel: labels.back_saved });
        });
        savedSession.root.replaceChildren(savedSession.status, paragraph(labels.original_result),
            node('dl', { class: 'row' }, node('dt', { class: 'col-sm-4' }, labels.enrollment_reference),
                node('dd', { class: 'col-sm-8 text-break' }, receipt.enrollment_id),
                node('dt', { class: 'col-sm-4' }, labels.credit_reference), node('dd', { class: 'col-sm-8 text-break' }, receipt.academic_credit_id),
                node('dt', { class: 'col-sm-4' }, labels.receipt_reference),
                node('dd', { class: 'col-sm-8 text-break' }, receipt.operation_id)),
            exact, savedSession.button(labels.view_history, () => {
                if (savedSession.current(turn)) { savedSession.dispose(); return back(); }
            }));
        savedSession.announce(labels.saved);
        (restore ? exact : savedSession.status).focus({ preventScroll: true });
    }
    function lookup(student, record, back, savedReference = '', restore = false) {
        if (!id(student) || !id(record.section_id) || !id(record.enrollment_id)) return;
        const s = start(labels.find_receipt); if (!s) return;
        s.begin(() => {
            const turn = s.next(); if (turn === null) return;
            const field = node('input', { id: 'reinstatement-receipt-reference', class: 'form-control',
                maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
            field.value = savedReference;
            const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, labels.check_receipt);
            const form = node('form', { class: 'record-section' },
                node('label', { for: field.id, class: 'form-label' }, labels.receipt_reference), field, submit);
            s.root.replaceChildren(s.status, form, s.button(labels.back_history, () => {
                if (s.current(turn)) { s.dispose(); return back(); }
            }));
            field.focus({ preventScroll: true });
            async function read(restoreFocus = false) {
                if (!s.current(turn) || submit.disabled) return;
                const operation = field.value.trim().toUpperCase();
                if (!id(operation)) { s.announce(labels.receipt_invalid, true); return; }
                field.value = operation;
                field.disabled = submit.disabled = true;
                s.announce(labels.checking_receipt);
                try {
                    const receipt = await request(receiptBase(student, record) + `receipts/${operation}/`);
                    if (!s.current(turn)) return;
                    if (!validReceipt(receipt, record, operation)) { s.deny(); return; }
                    showSaved(student, receipt, back, s, restoreFocus, () => lookup(student, record, back, operation, true));
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403].includes(error.status)) s.deny();
                    else s.announce(error.status === 404 ? labels.receipt_missing : labels.receipt_failed, true);
                } finally { field.disabled = submit.disabled = false; }
            }
            form.addEventListener('submit', event => { event.preventDefault(); void read(); });
            if (restore) void read(true);
        });
    }
    function open(student, record, back) {
        if (!id(student) || !id(record.section_id) || !id(record.enrollment_id)) return;
        const s = start(labels.title); if (!s) return;
        const base = receiptBase(student, record);
        const checks = window.createRegistrationSchedule({ node });
        function edit(draft = '') {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const reason = node('textarea', { id: 'enrollment-reinstatement-reason', name: 'reason', class: 'form-control', required: true, maxlength: 1000, rows: 4 });
            reason.value = draft;
            const form = node('form', { class: 'record-form', 'aria-label': labels.form },
                node('label', { for: reason.id, class: 'form-label' }, labels.reason), reason,
                node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, labels.review));
            s.root.replaceChildren(s.status, paragraph(labels.guidance), form, s.button(labels.back_history, () => {
                if (s.current(turn)) { s.dispose(); return back(); }
            }));
            s.announce(''); reason.focus({ preventScroll: true });
            form.addEventListener('submit', event => { event.preventDefault();
                if (s.current(turn) && form.reportValidity()) void compare(reason.value);
            });
        }
        function compare(reason) {
            let reviewedReason = reason;
            return s.review({ label: labels.confirm,
                read: () => request(base + 'review/', 'POST', { reason }),
                reviewIssue: error => error.status === 422
                    && error.fields?.some(field => field.code === 'withdrawal_credit_requires_finance')
                    ? labels.finance_resolution : null,
                valid: plan => validReview(plan, student, record, reason), blocked: plan => !plan.can_confirm,
                present: plan => { reviewedReason = plan.reason;
                    return [node('h3', { class: 'text-break' }, `${plan.section.code} · ${plan.student.given_name} ${plan.student.family_name}`),
                        paragraph(labels.guidance), paragraph(format('restoration', { when: window.campusTime ? window.campusTime.recordText(plan.withdrawn_at) : plan.withdrawn_at,
                            origin: plan.restored_status === 'A' ? labels.staff_origin : labels.self_origin, credits: plan.attempted_milli / 1000 })),
                        ...plan.registered_credit_restoration ? [paragraph(format('quantity', {
                            current: plan.registered_credit_restoration.registered_milli / 1000, count: plan.registered_credit_restoration.correction_count,
                            original: plan.registered_credit_restoration.original_milli / 1000 }))] : [],
                        ...plan.ceu_preservation ? [paragraph(window.reinstatementCeuText(plan.ceu_preservation, ui.ceuLabels))] : [],
                        offeringChanges(plan.offering_changes), ...plan.section.section_version_id ? [] : [paragraph(labels.original_publication)],
                        checks.readiness(plan.student.readiness), checks.panel(plan.student.schedule),
                        checks.prerequisites(plan.student.prerequisites, plan.section.prerequisite_courses),
                        checks.corequisites(plan.student.corequisites, plan.section.corequisite_courses),
                        ...plan.can_confirm ? [] : [paragraph(labels.blocked)], paragraph(plan.reason), paragraph(labels.expiry),
                        ...(plan.can_confirm ? [paragraph(labels.receipt_help),
                            paragraph(format('history_reference_value', { reference: record.enrollment_id })),
                            paragraph(format('receipt_reference_value', { reference: plan.operation_id }))] : [])].filter(Boolean);
                },
                command: plan => ({ operation_id: plan.operation_id, revision: plan.revision, reason: plan.reason, review_token: plan.review_token }),
                binding: plan => ({ status: plan.restored_status }),
                refresh: () => compare(reviewedReason), returns: [[labels.revise, () => edit(reviewedReason)],
                    [labels.back_history, () => { s.dispose(); return back(); }]],
                submit: proof => request(base + 'confirm/', 'POST', proof),
                checkReceipt: proof => request(base + `receipts/${proof.operation_id}/`),
                checkLabel: labels.check_receipt,
                validReceipt: (receipt, proof, binding) => validReceipt(receipt, record, proof.operation_id, binding.status),
                done: receipt => showSaved(student, receipt, back, s),
            });
        }
        s.begin(() => edit());
    }
    const history = window.createEnrollmentHistory({ ...ui, labels, start, open, lookup, changes: offeringChanges, id, text, integer, instant, bounded, validChanges });
    return { open, changes: offeringChanges, history };
};
