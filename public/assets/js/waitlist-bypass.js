/* One reviewed priority exception retains its exact registration command until resolved. */
window.createWaitlistBypass = function (ui) {
    'use strict';
    const { node, request, task, labels: t } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = (value, max = 2000000000) => Number.isSafeInteger(value) && value >= 0 && value <= max;
    const list = (value, max, valid) => Array.isArray(value) && value.length <= max && value.every(valid);
    const money = (minor, currency) => {
        if (ui.money) return ui.money(minor, currency);
        const formatter = new Intl.NumberFormat(undefined, { style: 'currency', currency });
        return formatter.format(minor / 10 ** formatter.resolvedOptions().maximumFractionDigits);
    };
    let session = null;
    const receiptPath = (section, operation) => `/sis/sections/${section}/waitlist/bypass/receipts/${operation}/`;
    const validSaved = (saved, section, operation) => saved && saved.section_id === section
        && saved.operation_id === operation && id(saved.student_id) && id(saved.entry_id) && id(saved.enrollment_id)
        && integer(saved.accepted_position, 2000) && saved.accepted_position > 0;
    const reference = operation => node('p', { class: 'text-break' }, t.receipt_reference + ' ',
        node('code', { class: 'text-body' }, operation));
    function open(title, student = null) {
        if (session && !session.beforeLeave()) return null;
        session?.dispose();
        session = window.createRegistrationChangeSession({ node, request, task, open: label => ui.open(label, student),
            onDenied: ui.onDenied,
            labels: { ...common, refresh: t.refresh, loading: t.loading_review, read_failed: t.review_failed,
                fresh: t.fresh, pending: t.pending, saved: t.success, return: t.back_queue } }, title);
        return session;
    }
    function result(s, receipt, back, recovered = false, restore = false) {
        const history = s.button(t.enrollment_history, () => {
            if (!s.live() || !s.beforeLeave()) return;
            s.dispose();
            return ui.openHistory(receipt.student_id, receipt.enrollment_id,
                () => find({ id: receipt.section_id }, back, receipt), { backLabel: t.back_receipt });
        });
        s.root.replaceChildren(s.status, node('p', { class: 'text-break' }, t.original_result),
            reference(receipt.operation_id),
            node('dl', { class: 'row' }, node('dt', { class: 'col-sm-4' }, t.enrollment),
                node('dd', { class: 'col-sm-8 text-break' }, receipt.enrollment_id)),
            history,
            s.button(t.back_queue, () => { if (s.beforeLeave()) { s.dispose(); back(); } }));
        s.announce(recovered ? t.receipt_saved : t.success);
        if (restore) history.focus();
        else s.status.focus({ preventScroll: true });
    }
    function find(section, back, expected = null) {
        if (!id(section.id)) return;
        const s = open(t.receipt_find);
        if (!s) return;
        s.begin(() => {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const input = node('input', { id: 'bypass-reference', class: 'form-control', required: true,
                maxlength: 26, autocomplete: 'off', spellcheck: 'false' });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t.receipt_check);
            const form = node('form', { class: 'record-form' },
                node('label', { for: input.id, class: 'form-label' }, t.receipt_reference), input, submit);
            s.root.replaceChildren(s.status, form, s.button(t.back_queue, () => { if (s.beforeLeave()) { s.dispose(); back(); } }));
            input.focus({ preventScroll: true });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled || !form.reportValidity()) return;
                const operation = input.value.trim().toUpperCase();
                if (!id(operation)) { s.announce(common.receipt_invalid_reference, true); return; }
                input.value = operation;
                submit.disabled = input.disabled = true;
                s.announce(t.receipt_loading);
                void task(async () => {
                    try {
                        const saved = await request(receiptPath(section.id, operation));
                        if (!s.current(turn)) return;
                        if (!validSaved(saved, section.id, operation) || expected &&
                            ['operation_id', 'student_id', 'entry_id', 'enrollment_id', 'accepted_position']
                                .some(key => saved[key] !== expected[key])) { s.deny(); return; }
                        ui.bindPrivacy?.(s.root, saved.student_id);
                        result(s, saved, back, true, !!expected);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403].includes(error.status)) s.deny();
                        else s.announce(error.status === 404 ? t.receipt_missing : t.receipt_failed, true);
                    } finally { if (s.current(turn)) submit.disabled = input.disabled = false; }
                });
            });
            if (expected) {
                input.readOnly = true;
                input.value = expected.operation_id;
                form.requestSubmit();
            }
        });
    }
    function start(section, item, back) {
        if (!id(section.id) || !id(item.student_id) || !id(item.entry_id)) return;
        const s = open(t.title, item.student_id), base = `/sis/sections/${section.id}/waitlist/bypass/`;
        if (!s) return;
        // The session owns lifecycle disposal, including hidden and reattached controls.
        function valid(plan, reason) {
            if (!plan || plan.student_id !== item.student_id || plan.entry_id !== item.entry_id || !id(plan.person_id)
                || !id(plan.operation_id) || !integer(plan.version, 1999) || plan.version < 1
                || typeof plan.assessment_revision !== 'string' || !/^[a-f0-9]{64}$/.test(plan.assessment_revision)
                || typeof plan.review_token !== 'string' || plan.review_token.length > 8192 || !plan.review_token
                || plan.reason !== reason.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '')
                || !integer(plan.earlier_requests, 99) || plan.earlier_requests < 1 || typeof plan.can_confirm !== 'boolean') return false;
            const sectionSource = plan.section, student = plan.student, charges = student?.charges;
            return sectionSource && sectionSource.id === section.id && ['code', 'course_code', 'course_title'].every(key => text(sectionSource[key]))
                && integer(sectionSource.credits_milli) && integer(sectionSource.seats_remaining)
                && student && student.id === item.student_id && ['given_name', 'family_name', 'institutional_id'].every(key => text(student[key]))
                && (student.credits_milli === undefined || student.credits_milli === null || integer(student.credits_milli))
                && list(student.readiness, 100, check => check && text(check.code) && text(check.message))
                && list(student.issues, 100, text) && charges && list(charges.problems, 100, text)
                && (charges.total_minor === null || integer(charges.total_minor))
                && (charges.currency === null || typeof charges.currency === 'string' && /^[A-Z]{3}$/.test(charges.currency))
                && list(charges.items, 100, charge => charge && text(charge.name) && integer(charge.minor)
                    && typeof charge.currency === 'string' && /^[A-Z]{3}$/.test(charge.currency) && ['new', 'not_due'].includes(charge.status))
                && (!plan.can_confirm || sectionSource.seats_remaining > 0 && student.credits_milli !== null && student.issues.length === 0
                    && charges.problems.length === 0 && integer(charges.total_minor) && /^[A-Z]{3}$/.test(charges.currency));
        }
        const command = plan => Object.fromEntries(['operation_id', 'student_id', 'person_id', 'entry_id', 'version',
            'assessment_revision', 'reason', 'review_token'].map(key => [key, plan[key]]));
        function present(plan) {
            const details = node('dl', { class: 'row mb-0' }), student = plan.student, charges = student.charges;
            const credits = student.credits_milli === undefined ? plan.section.credits_milli : student.credits_milli;
            for (const [label, value] of [
                [t.student, `${student.given_name} ${student.family_name} · ${student.institutional_id}`],
                [t.section, plan.section.code], [t.course, `${plan.section.course_code} — ${plan.section.course_title}`],
                [t.credits, credits === null ? t.unavailable : String(credits / 1000)],
                [t.earlier, String(plan.earlier_requests)], [t.seats, String(plan.section.seats_remaining)], [t.reason, plan.reason],
            ]) details.append(node('dt', { class: 'col-sm-4' }, label), node('dd', { class: 'col-sm-8 text-break' }, value));
            return [node('p', {}, t.review_help), ...(plan.can_confirm ? [reference(plan.operation_id)] : []), node('section', { class: 'record-section' }, details),
                node('section', { class: 'record-section', 'aria-label': t.charges }, node('h3', { class: 'h6' }, t.charges),
                    node('ul', {}, ...charges.items.map(charge => node('li', {},
                        `${charge.name} · ${money(charge.minor, charge.currency)} · ${charge.status === 'new' ? t.new_charge : t.not_due}`))),
                    node('ul', { class: 'text-danger' }, ...charges.problems.map(problem => node('li', {}, problem))),
                    node('p', {}, `${t.total}: ${charges.total_minor === null || charges.currency === null ? t.unavailable : money(charges.total_minor, charges.currency)}`)),
                node('section', { class: 'record-section' }, node('h3', { class: 'h6' }, t.checks),
                    node('ul', {}, ...student.readiness.map(check => node('li', {}, check.code === 'waitlist' ? t.priority_notice : check.message))),
                    ...student.issues.length ? [node('ul', { class: 'text-danger' }, ...student.issues.map(issue => node('li', {}, issue)))] : []),
                !plan.can_confirm ? node('p', { role: 'status' }, t.blocked) : null];
        }
        function compare(reason) {
            return s.review({
                label: t.confirm,
                read: () => request(`${base}review/`, 'POST', { student_id: item.student_id, entry_id: item.entry_id, reason }),
                valid: plan => valid(plan, reason), blocked: plan => !plan.can_confirm, present, command,
                refresh: () => compare(reason),
                returns: [[t.revise, () => edit(reason)], [t.back_queue, back]],
                submit: proof => request(`${base}confirm/`, 'POST', proof),
                checkReceipt: async proof => {
                    const saved = await request(receiptPath(section.id, proof.operation_id));
                    return validSaved(saved, section.id, proof.operation_id) && saved.student_id === proof.student_id ? saved : null;
                },
                checkLabel: t.receipt_check, checkingLabel: t.receipt_loading, checkFailed: t.receipt_failed,
                validReceipt: (receipt, proof) => receipt && receipt.operation_id === proof.operation_id
                    && receipt.entry_id === proof.entry_id && id(receipt.enrollment_id)
                    && receipt.accepted_position === proof.version + 1,
                done: receipt => result(s, { ...receipt, student_id: item.student_id, section_id: section.id }, back),
            });
        }
        function edit(draft = '') {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            const reason = node('textarea', { id: 'waitlist-bypass-reason', class: 'form-control', required: true, maxlength: 1000, rows: 4 });
            reason.value = draft;
            const form = node('form', { class: 'record-form', 'aria-label': t.title },
                node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h6 text-break' }, item.current_name),
                    node('p', { class: 'text-secondary text-break' }, item.current_institutional_id),
                    node('label', { for: reason.id, class: 'form-label' }, t.reason_label), reason),
                node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, t.review));
            s.root.replaceChildren(s.status, node('p', {}, t.help), form, s.button(t.back_queue, back));
            s.announce(''); reason.focus({ preventScroll: true });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected || !form.reportValidity()) return;
                void compare(reason.value);
            });
        }
        s.begin(() => edit());
    }
    return { start, find };
};
