/* Registered quantities retain their own reviewed command, separate from awards and charges. */
window.createRegisteredCreditCorrection = function (ui) {
    'use strict';
    const { node, request, task } = ui;
    const labels = JSON.parse(document.getElementById('enrollment-load-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const t = (key, values = {}) => labels[key].replace(/\{([a-z_]+)\}/g, (_, name) => String(values[name] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const quantity = value => value === null ? t('credit_unknown') : (value / 1000).toLocaleString(undefined, { maximumFractionDigits: 3 });
    const summary = ['current_registered_milli', 'original_registered_milli', 'awarded_attempted_milli', 'awarded_completed_milli', 'course_code', 'course_title'];
    const validSummary = data => data && ['current_registered_milli', 'original_registered_milli'].every(key => data[key] === null || integer(data[key]))
        && ['awarded_attempted_milli', 'awarded_completed_milli'].every(key => integer(data[key]))
        && text(data.course_code) && text(data.course_title);
    const savedReceipt = (receipt, reference) => receipt && receipt.operation_id === reference
        && integer(receipt.first_version) && receipt.first_version > 0 && receipt.last_version === receipt.first_version
        && Array.isArray(receipt.event_ids) && receipt.event_ids.length === 1 && id(receipt.event_ids[0]);
    const date = value => text(value) && Number.isFinite(Date.parse(value));
    const trim = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    let session = null;
    return function open(container, student, item, back, { archived = false, archiveCorrection = false } = {}) {
        const direct = archiveCorrection && item === null;
        const receiptOnly = archived || direct;
        if (!id(student) || !direct && (!id(item?.section_id) || !id(item.enrollment_id))) return;
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        let draft = null, evidence = null, historyView = { cursor: null, previous: [] };
        session = window.createRegistrationChangeSession({ node, request, task,
            open: () => {
                const panel = node('section', { 'aria-label': t('credit_region'), class: 'registered-credit-correction text-break' });
                container.replaceChildren(panel); return panel;
            },
            onDenied: ui.onDenied,
            clear: () => { draft = evidence = null; historyView = null; },
            labels: { ...common, loading: t('credit_loading'), refresh: t('credit_retry_review'),
                read_failed: t('credit_review_failed'), saved: t('credit_saved') },
        }, t('credit_region'));
        const s = session;
        const base = direct ? `/sis/students/${student}/archived-registered-credits/` : `/sis/students/${student}/sections/${item.section_id}/enrollments/${item.enrollment_id}/${archiveCorrection ? 'archived-registered-credits' : 'registered-credits'}/`;
        const action = (turn, key, run, primary = false) => s.button(t(key), () => { if (s.current(turn)) return run(); }, primary);
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const paragraph = value => node('p', { class: 'text-break' }, value);
        const field = (label, input) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input);
        async function read(path, body, valid, present, retry, returns, loading) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retryButton = action(turn, 'credit_retry_read', retry);
            s.root.replaceChildren(s.status, node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, retryButton,
                ...returns.map(([key, run]) => action(turn, key, run))));
            retryButton.disabled = true; s.announce(t(loading));
            try {
                const result = await request(base + path, 'POST', structuredClone(body));
                if (!s.current(turn)) return;
                if (!valid(result)) { s.deny(); return; }
                present(result, turn);
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(t([400, 409, 410, 422].includes(error.status) ? 'credit_read_fresh' : 'credit_read_failed'), true);
            } finally { if (s.current(turn)) retryButton.disabled = false; }
        }
        const attemptReference = () => paragraph(t('credit_enrollment_reference', { reference: item.enrollment_id }));
        const receiptPath = reference => base + `receipts/${reference}/`;
        const matchesAttempt = data => data?.student_id === student && data.section_id === item.section_id
            && data.enrollment_id === item.enrollment_id;
        const validArchiveChange = entry => entry.previous_registered_milli !== entry.registered_milli
            && entry.registered_milli <= 999999 && (entry.version === 1 || entry.previous_registered_milli <= 999999)
            && (!evidence || entry.effective_at === evidence.removed_at
                && (entry.version !== 1 || entry.previous_registered_milli === evidence.registered_milli_at_removal));
        const archiveReceipt = (receipt, reference) => receipt && receipt.operation_id === reference
            && (direct ? receipt.student_id === student && id(receipt.section_id) && id(receipt.enrollment_id)
                : matchesAttempt(receipt))
            && integer(receipt.version) && receipt.version > 0 && integer(receipt.previous_registered_milli)
            && integer(receipt.registered_milli) && date(receipt.effective_at) && date(receipt.recorded_at)
            && validArchiveChange(receipt);
        const validReceipt = archiveCorrection ? archiveReceipt : savedReceipt;
        const historyLabel = archiveCorrection ? 'credit_archive_history' : 'credit_history';
        const goBack = direct ? 'credit_back_registration' : (archived || archiveCorrection) ? 'credit_back_archived' : 'credit_back';
        function showSaved(receipt, checked = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            if (!checked) { draft = evidence = null; historyView = { cursor: null, previous: [] }; }
            s.root.replaceChildren(s.status, paragraph(t(archiveCorrection ? 'credit_archive_effect' : archived ? 'credit_archived_receipt_help' : 'credit_receipt_help')),
                paragraph(t('credit_enrollment_reference', { reference: direct ? receipt.enrollment_id : item.enrollment_id })),
                paragraph(t('credit_reference_value', { reference: receipt.operation_id })),
                paragraph(t('credit_position', { position: archiveCorrection ? receipt.version : receipt.first_version })),
                ...(archiveCorrection ? [
                    paragraph(t('credit_history_comparison', { before: quantity(receipt.previous_registered_milli), after: quantity(receipt.registered_milli) })),
                    paragraph(t('credit_effective', { date: receipt.effective_at })),
                    paragraph(t('credit_recorded', { date: receipt.recorded_at })),
                ] : []),
                node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, action(turn, (archived || archiveCorrection) ? goBack : 'credit_refresh', leave),
                    ...(receiptOnly ? [] : [action(turn, 'credit_current', () => load(checked))]),
                    ...(receiptOnly ? [] : [action(turn, historyLabel, () => history())]),
                    ...(checked ? [action(turn, 'credit_find_receipt', () => lookup(receipt.operation_id))] : [])));
            s.announce(t(checked ? 'credit_receipt_found' : 'credit_saved'));
            s.status.focus({ preventScroll: true });
        }
        function lookup(reference = '') {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const input = node('input', { id: 'registered-credit-reference', type: 'text', class: 'form-control',
                maxlength: 26, autocomplete: 'off', spellcheck: 'false', required: true });
            input.value = reference;
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t('credit_check_receipt'));
            const form = node('form', { class: 'record-section' },
                field(t('credit_reference'), input), submit);
            s.root.replaceChildren(s.status, direct ? paragraph(t('credit_archive_lookup')) : attemptReference(), form, node('div', { class: 'my-3' },
                ...(receiptOnly ? [] : [action(turn, 'credit_current', () => load(true))]), action(turn, goBack, leave)));
            s.announce('');
            input.focus({ preventScroll: true });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled) return;
                const operation = input.value.trim().toUpperCase();
                if (!id(operation)) { s.announce(t('credit_reference_invalid'), true); return; }
                input.value = operation;
                input.disabled = true;
                s.announce(t('credit_loading'));
                void task(async () => {
                    try {
                        const receipt = direct
                            ? await request(base + 'receipt/', 'POST', { operation_id: operation })
                            : await request(receiptPath(operation));
                        if (!s.current(turn)) return;
                        if (!validReceipt(receipt, operation)) { s.deny(); return; }
                        showSaved(receipt, true);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403].includes(error.status)) s.deny();
                        else {
                            const missing = direct ? 'credit_archive_missing' : 'credit_receipt_missing';
                            s.announce(t(error.status === 404 ? missing : 'credit_receipt_failed'), true);
                        }
                    } finally { input.disabled = false; }
                }, submit);
            });
        }
        function load(focusLookup = false) {
            if (archiveCorrection) {
                return read('view/', {}, data => matchesAttempt(data) && integer(data.registered_milli_at_removal)
                    && integer(data.archived_registered_milli) && integer(data.expected_version) && date(data.removed_at),
                data => {
                    if (draft && evidence && data.expected_version !== evidence.expected_version) {
                        draft.acknowledged = false;
                    }
                    evidence = { ...data, current_registered_milli: data.archived_registered_milli, can_correct: true };
                    draft ??= { credits: String(data.archived_registered_milli / 1000), reason: '', acknowledged: false };
                    edit(focusLookup);
                }, () => load(focusLookup), [[historyLabel, () => history()], [goBack, leave]], 'credit_loading');
            }
            return read('view/', {}, data => validSummary(data) && text(data.term_code)
                && integer(data.expected_version) && integer(data.expected_position) && data.expected_position > 0
                && typeof data.can_correct === 'boolean'
                && (!data.can_correct || data.original_registered_milli !== null && data.current_registered_milli !== null), data => {
                    evidence = data;
                    draft ??= { credits: data.current_registered_milli === null ? '' : String(data.current_registered_milli / 1000), reason: '', acknowledged: false };
                    edit(focusLookup);
                }, () => load(focusLookup), [['credit_history', () => history()], ['credit_back', leave]], 'credit_loading');
        }
        function edit(focusLookup = false) {
            if (!evidence) return load();
            const turn = s.next(); if (turn === null || !s.live()) return;
            const data = evidence;
            const heading = node('h3', { class: 'h5', tabindex: '-1' }, t(archiveCorrection ? 'credit_archive_title' : 'credit_title'));
            const details = archiveCorrection ? [
                paragraph(t('credit_archive_quantities', {
                    original: quantity(data.registered_milli_at_removal), current: quantity(data.archived_registered_milli),
                })),
                paragraph(t('credit_archive_removed', { date: data.removed_at })),
                paragraph(t('credit_archive_effect')),
            ] : [
                paragraph(t('credit_course', { code: data.course_code, title: data.course_title, term: data.term_code })),
                paragraph(t('credit_quantities', { original: quantity(data.original_registered_milli), current: quantity(data.current_registered_milli) })),
                paragraph(t('credit_awards', { attempted: quantity(data.awarded_attempted_milli), completed: quantity(data.awarded_completed_milli) })),
                node('p', { class: 'form-text' }, t('credit_warning')),
            ];
            s.root.replaceChildren(s.status, heading, attemptReference(), ...details);
            s.announce('');
            const find = action(turn, 'credit_find_receipt', () => lookup());
            const actions = node('div', { class: 'd-flex flex-wrap gap-2 my-3' },
                action(turn, historyLabel, () => history()),
                find, action(turn, 'credit_reload', load), action(turn, goBack, leave));
            if (!data.can_correct) {
                s.root.append(paragraph(t('credit_blocked')), actions);
                (focusLookup ? find : heading).focus({ preventScroll: true }); return;
            }
            const amount = node('input', { id: 'registered-credit-amount', type: 'number', min: '0', max: '999.999', step: '0.001', required: true, class: 'form-control', value: draft.credits });
            const reason = node('textarea', { id: 'registered-credit-reason', rows: '3', maxlength: '1000', required: true, class: 'form-control' }); reason.value = draft.reason;
            const acknowledged = node('input', { id: 'registered-credit-evidence', type: 'checkbox', required: true, class: 'form-check-input' }); acknowledged.checked = draft.acknowledged;
            amount.addEventListener('input', () => { if (s.current(turn)) { draft.credits = amount.value; amount.setCustomValidity(''); } });
            reason.addEventListener('input', () => { if (s.current(turn)) draft.reason = reason.value; });
            acknowledged.addEventListener('change', () => { if (s.current(turn)) draft.acknowledged = acknowledged.checked; });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t('credit_review'));
            actions.prepend(submit);
            const form = node('form', {}, node('fieldset', { class: 'border-0 p-0 m-0' }, node('legend', { class: 'visually-hidden' }, t('credit_region')),
                field(t('credit_amount'), amount), field(t('credit_reason'), reason),
                node('div', { class: 'form-check mb-3' }, acknowledged, node('label', { for: acknowledged.id, class: 'form-check-label' }, t('credit_acknowledge'))), actions));
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || !form.reportValidity()) return;
                if (!/^(?:0|[1-9]\d{0,2})(?:\.\d{1,3})?$/.test(draft.credits)) { amount.setCustomValidity(t('credit_invalid')); amount.reportValidity(); return; }
                const [whole, fraction = ''] = draft.credits.split('.');
                const input = { expected_version: data.expected_version, expected_position: data.expected_position,
                    registered_milli: Number(whole) * 1000 + Number(fraction.padEnd(3, '0')), reason: draft.reason, acknowledged: draft.acknowledged };
                task(() => archiveCorrection ? reviewArchive(data, input) : review(data, input), submit);
            });
            s.root.append(form);
            if (archiveCorrection) s.root.append(compareLater(turn, data));
            (focusLookup ? find : amount).focus({ preventScroll: true });
        }
        function compareLater(turn, data) {
            const referenceInput = node('input', { id: 'later-enrollment-reference', class: 'form-control', required: true, maxlength: 26, autocomplete: 'off' });
            const type = node('select', { id: 'later-enrollment-record', class: 'form-select' },
                node('option', { value: 'retained' }, t('credit_compare_retained')),
                node('option', { value: 'removed' }, t('credit_compare_removed')));
            const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, t('credit_compare_later'));
            const result = node('div', { 'aria-live': 'polite', class: 'mt-2' });
            const form = node('form', { class: 'mt-3 pt-3 border-top' }, paragraph(t('credit_compare_help')),
                field(t('credit_compare_type'), type),
                field(t('credit_compare_reference'), referenceInput), submit, result);
            let revision = 0;
            const clear = () => { revision++; result.replaceChildren(); };
            referenceInput.addEventListener('input', clear);
            type.addEventListener('change', clear);
            const report = key => result.replaceChildren(node('p', { role: 'alert' }, t(key)));
            const publication = value => t(value === null ? 'credit_compare_unknown'
                : value ? 'credit_compare_same' : 'credit_compare_different');
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled) return;
                clear();
                const later = referenceInput.value.trim().toUpperCase(), current = revision;
                const removed = type.value === 'removed';
                if (!id(later) || later === item.enrollment_id) { report('credit_compare_invalid'); return; }
                result.append(paragraph(t('credit_compare_loading')));
                task(async () => {
                    let value;
                    try {
                        value = await request(base + 'compare/', 'POST', {
                            later_enrollment_id: later, ...(removed ? { later_removed: true } : {}),
                        });
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403].includes(error.status)) { s.deny(); return; }
                        if (revision === current) report(error.status === 404 ? 'credit_compare_missing' : 'credit_compare_failed');
                        return;
                    }
                    if (!s.current(turn) || current !== revision) return;
                    const archive = value?.later_archive;
                    const verified = removed
                        ? archive?.student_id === student && archive.section_id === item.section_id && archive.enrollment_id === later
                            && integer(archive.archived_registered_milli) && integer(archive.registered_milli_at_removal)
                            && integer(archive.expected_version) && date(archive.removed_at)
                            && ['later_registered_milli', 'later_attempted_milli', 'later_completed_milli'].every(key => !(key in value))
                        : archive === undefined && (value?.later_registered_milli === null || integer(value?.later_registered_milli))
                            && integer(value?.later_attempted_milli) && integer(value?.later_completed_milli);
                    if (!verified || !matchesAttempt(value) || value.later_enrollment_id !== later
                        || !(removed ? value.later_status === 'dropped'
                            : ['registered', 'withdrawn', 'reinstated'].includes(value.later_status))
                        || !date(value.later_status_at)
                        || new Date(value.later_status_at).toISOString().replace('.000Z', 'Z') !== value.later_status_at
                        || !(value.later_original_milli === null || integer(value.later_original_milli))
                        || ![value.same_course_publication, value.same_section_publication, value.same_registration_pursuit]
                            .every(v => v === null || typeof v === 'boolean')) {
                        s.deny(); return;
                    }
                    if (['expected_version', 'registered_milli_at_removal', 'archived_registered_milli', 'removed_at']
                        .some(key => data[key] !== value[key])) {
                        draft.acknowledged = false;
                        return load();
                    }
                    const heading = node('h4', { class: 'h6', tabindex: '-1' },
                        t(removed ? 'credit_compare_removed_heading' : 'credit_compare_heading'));
                    const original = quantity(value.later_original_milli);
                    const facts = removed ? [
                        paragraph(t('credit_compare_original', { original })),
                        paragraph(t('credit_archive_removed', { date: archive.removed_at })),
                        paragraph(t('credit_archive_quantities', {
                            original: quantity(archive.registered_milli_at_removal), current: quantity(archive.archived_registered_milli),
                        })),
                        paragraph(t('credit_compare_version', { version: archive.expected_version })),
                    ] : [
                        paragraph(t('credit_compare_registered', { original, current: quantity(value.later_registered_milli) })),
                        paragraph(t('credit_compare_awards', {
                            attempted: quantity(value.later_attempted_milli), completed: quantity(value.later_completed_milli),
                        })),
                    ];
                    result.replaceChildren(heading, paragraph(t('credit_enrollment_reference', { reference: later })),
                        node('p', {}, t(`credit_compare_${value.later_status}_status`), ' · ',
                            t('credit_compare_status_time'), ' ',
                            node('time', { datetime: value.later_status_at }, value.later_status_at.slice(0, 19).replace('T', ' '))),
                        ...facts,
                        paragraph(t('credit_compare_pursuit', {
                            result: t(value.same_registration_pursuit === null ? 'credit_compare_unknown'
                                : value.same_registration_pursuit ? 'credit_compare_same_pursuit' : 'credit_compare_different_pursuit'),
                        })),
                        paragraph(t('credit_compare_pursuit_help')),
                        paragraph(t('credit_compare_course', { result: publication(value.same_course_publication) })),
                        paragraph(t('credit_compare_section', { result: publication(value.same_section_publication) })),
                        action(turn, 'credit_compare_clear', () => { clear(); referenceInput.value = ''; referenceInput.focus(); }));
                    heading.focus();
                }, submit);
            });
            return form;
        }
        function review(data, input) {
            return s.review({
                read: () => request(base + 'review/', 'POST', structuredClone(input)),
                valid: plan => validSummary(plan) && summary.every(key => plan[key] === data[key]) && id(plan.operation_id)
                    && plan.expected_version === input.expected_version && plan.expected_position === input.expected_position
                    && plan.previous_registered_milli === data.current_registered_milli && plan.registered_milli === input.registered_milli
                    && plan.reason === trim(input.reason) && plan.acknowledged === true
                    && typeof plan.review_token === 'string' && plan.review_token.length > 0 && plan.review_token.length <= 8192,
                command: plan => Object.fromEntries(['operation_id', 'expected_version', 'expected_position', 'previous_registered_milli',
                    'registered_milli', 'reason', 'acknowledged', 'review_token'].map(key => [key, plan[key]])),
                submit: command => request(base + 'confirm/', 'POST', command),
                checkReceipt: command => request(receiptPath(command.operation_id)),
                checkLabel: t('credit_check_receipt'),
                validReceipt: (receipt, command) => savedReceipt(receipt, command.operation_id)
                    && receipt.first_version === command.expected_position + 1,
                label: t('credit_confirm'),
                present: plan => [node('h3', { class: 'h5' }, t('credit_review')),
                    paragraph(t('credit_comparison', { code: data.course_code, before: quantity(plan.previous_registered_milli), after: quantity(plan.registered_milli) })),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, plan.reason), paragraph(t('credit_warning')),
                    node('p', { class: 'form-text' }, t('credit_effect')),
                    attemptReference(), paragraph(t('credit_reference_value', { reference: plan.operation_id })), paragraph(t('credit_reference_keep'))],
                returns: [['credit_revise', edit], ['credit_reload', load], ['credit_back', leave]].map(([key, run]) => [t(key), run]),
                done: receipt => showSaved(receipt),
            });
        }
        function reviewArchive(data, input) {
            const { expected_version, registered_milli, reason } = input;
            const instruction = { expected_version, registered_milli, reason };
            return s.review({
                read: () => request(base + 'review/', 'POST', instruction),
                valid: plan => matchesAttempt(plan) && id(plan.operation_id) && plan.expected_version === expected_version
                    && plan.previous_registered_milli === data.archived_registered_milli
                    && plan.registered_milli === registered_milli && plan.removed_at === data.removed_at
                    && typeof plan.review_token === 'string' && plan.review_token.length > 0 && plan.review_token.length <= 8192,
                command: plan => ({ ...instruction, operation_id: plan.operation_id, review_token: plan.review_token }),
                submit: command => request(base + 'confirm/', 'POST', command),
                checkReceipt: command => request(receiptPath(command.operation_id)),
                checkLabel: t('credit_check_receipt'),
                validReceipt: (receipt, command) => archiveReceipt(receipt, command.operation_id)
                    && receipt.version === command.expected_version + 1
                    && receipt.registered_milli === command.registered_milli
                    && receipt.previous_registered_milli === data.archived_registered_milli
                    && receipt.effective_at === data.removed_at,
                label: t('credit_confirm'),
                present: plan => [node('h3', { class: 'h5' }, t('credit_review')),
                    paragraph(t('credit_history_comparison', { before: quantity(plan.previous_registered_milli), after: quantity(plan.registered_milli) })),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, reason), paragraph(t('credit_archive_effect')),
                    attemptReference(), paragraph(t('credit_reference_value', { reference: plan.operation_id })), paragraph(t('credit_archive_reference_keep'))],
                returns: [['credit_revise', load], [goBack, leave]].map(([key, run]) => [t(key), run]),
                done: receipt => showSaved(receipt),
            });
        }
        function history(source = historyView) {
            if (!s.live()) return;
            if (source.previous.length >= 50) { s.announce(t(archiveCorrection ? 'credit_archive_page_limit' : 'credit_page_limit'), true); return; }
            const snapshot = { cursor: source.cursor, previous: [...source.previous] };
            historyView = snapshot;
            const valid = page => page && Array.isArray(page.items) && page.items.length <= 20
                && (!archiveCorrection || matchesAttempt(page) && page.cursor === snapshot.cursor)
                && page.items.every(entry => entry && integer(entry.previous_registered_milli) && integer(entry.registered_milli)
                    && integer(entry.version) && entry.version > 0 && text(entry.recorded_at) && Number.isFinite(Date.parse(entry.recorded_at))
                    && text(entry.effective_at) && Number.isFinite(Date.parse(entry.effective_at)))
                && (!archiveCorrection || page.items.every((entry, index, items) => {
                    const prior = index ? items[index - 1] : snapshot.previous.at(-1)?.last;
                    if (!validArchiveChange(entry)) return false;
                    if (!prior) return entry.version === 1;
                    return entry.version === prior.version + 1 && entry.effective_at === prior.effective_at
                        && entry.previous_registered_milli === prior.registered_milli;
                }))
                && new Set(page.items.map(entry => entry.version)).size === page.items.length
                && (page.next_cursor === null || typeof page.next_cursor === 'string' && page.next_cursor.length > 0
                    && page.next_cursor.length <= 8192 && page.next_cursor !== snapshot.cursor && !snapshot.previous.some(previous => previous.cursor === page.next_cursor)
                    && (!archiveCorrection || page.items.length > 0));
            return read('history/', { cursor: snapshot.cursor }, valid, (page, turn) => {
                const heading = node('h3', { class: 'h5', tabindex: '-1' }, t(historyLabel));
                s.root.replaceChildren(s.status, heading, node('p', { class: 'form-text' }, t(archiveCorrection ? 'credit_archive_effect' : 'credit_history_help'))); s.announce('');
                for (const entry of page.items) s.root.append(node('article', { class: 'surface border p-3 my-2' },
                    node('h4', { class: 'h6' }, t('credit_history_comparison', { before: quantity(entry.previous_registered_milli), after: quantity(entry.registered_milli) })),
                    paragraph(t('credit_effective', { date: entry.effective_at })), paragraph(t('credit_recorded', { date: entry.recorded_at }))));
                if (!page.items.length) s.root.append(paragraph(t('credit_empty')));
                const actions = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
                if (snapshot.previous.length) actions.append(action(turn, 'credit_previous', () => history({ cursor: snapshot.previous.at(-1).cursor, previous: snapshot.previous.slice(0, -1) })));
                if (page.next_cursor) actions.append(action(turn, 'credit_more', () => history({ cursor: page.next_cursor, previous: [...snapshot.previous, { cursor: snapshot.cursor, last: archiveCorrection ? page.items.at(-1) : null }] })));
                actions.append(action(turn, 'credit_back_correction', edit), action(turn, goBack, leave)); s.root.append(actions); heading.focus({ preventScroll: true });
            }, () => history(snapshot), [['credit_back_correction', edit], [goBack, leave]], 'credit_history_loading');
        }
        s.begin(receiptOnly ? () => lookup() : load);
    };
};
