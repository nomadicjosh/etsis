/* Independent CEU decisions retain their original proof until the required current read succeeds. */
window.createEarnedCeus = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, limit = 2000) => typeof value === 'string' && [...value].length <= limit;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const milli = value => integer(value) && value <= 999999;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
    const nullableDate = value => value === null || date(value);
    const timestamp = value => text(value, 64) && Number.isFinite(Date.parse(value));
    const awardKeys = ['earned_milli', 'offered_milli', 'section_version_id', 'completed_on'];
    const award = value => value && Object.keys(value).length === awardKeys.length && (value.earned_milli === null || milli(value.earned_milli)) && milli(value.offered_milli)
        && (value.earned_milli === null || value.earned_milli <= value.offered_milli) && id(value.section_version_id) && date(value.completed_on);
    const sameAward = (first, second) => first === null || second === null ? first === second
        : !!first && !!second && awardKeys.every(key => first[key] === second[key]);
    const summary = value => value && text(value.course_code) && text(value.course_title) && typeof value.withdrawn === 'boolean'
        && (value.offered_milli === null || milli(value.offered_milli)) && (value.earned_ceus === null || award(value.earned_ceus))
        && (value.earned_ceus === null || value.earned_ceus.offered_milli === value.offered_milli)
        && nullableDate(value.completed_on) && integer(value.expected_version) && integer(value.expected_position) && value.expected_position > 0;
    const validView = value => summary(value) && date(value.today) && typeof value.can_manage === 'boolean' && typeof value.can_record === 'boolean'
        && (!value.can_record || value.can_manage && milli(value.offered_milli));
    const savedReceipt = (value, operation) => value && value.operation_id === operation
        && integer(value.first_version) && value.first_version > 0 && value.last_version === value.first_version
        && Array.isArray(value.event_ids) && value.event_ids.length === 1 && id(value.event_ids[0]);
    const validReceipt = (value, command) => savedReceipt(value, command.operation_id)
        && value.first_version === command.expected_position + 1;
    const quantity = value => window.earnedCeuText(value, L);
    const time = value => value === null ? L.earned_date_unknown : new Intl.DateTimeFormat(undefined, {
        year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short',
    }).format(new Date(value));
    const heading = label => node('h3', { class: 'h5 text-break', tabindex: '-1' }, label);
    const paragraph = label => node('p', { class: 'text-break' }, label);
    const details = pairs => node('dl', { class: 'detail-list' }, pairs.map(([label, value]) =>
        node('div', {}, node('dt', {}, label), node('dd', { class: 'text-break' }, value))));
    const actions = (...buttons) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...buttons);
    let session = null;
    function start(student, title, back, clear, returnLabel) {
        if (session && !session.beforeLeave()) return null;
        session?.dispose();
        session = window.createRegistrationChangeSession({ node, request, task, open: () => openDrawer(title, undefined, { studentId: student }), clear,
            labels: { ...common, refresh: L.earned_retry_review, loading: L.earned_loading, read_failed: L.earned_review_failed,
                saved: L.earned_saved },
            onDenied: () => {
                const root = session.root; ui.invalidate?.(root, { retiredTitle: L.earned_records });
                const safe = node('button', { type: 'button', class: 'btn btn-outline-primary mw-100 text-wrap' }, returnLabel);
                safe.addEventListener('click', () => { if (safe.isConnected && window.privateWorkflowActive(root)) task(back, safe); });
                root.append(safe);
            },
        }, title);
        return session;
    }
    const action = (s, turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
    async function read(s, path, input, valid, present, retry, returns = []) {
        const turn = s.next(); if (turn === null || !s.live()) return;
        const again = action(s, turn, L.earned_retry_read, retry);
        s.root.replaceChildren(s.status, actions(again, ...returns.map(([label, run]) => action(s, turn, label, run))));
        s.announce(L.earned_loading); again.disabled = true;
        try {
            const result = await request(path, 'POST', structuredClone(input));
            if (!s.current(turn)) return;
            if (!valid(result)) { s.deny(); return; }
            present(result, turn); if (s.live()) s.announce('');
        } catch (error) {
            if (!s.current(turn)) return;
            if ([401, 403, 404].includes(error.status)) s.deny();
            else { s.announce(L.earned_read_failed, true); s.status.scrollIntoView({ block: 'nearest' }); }
        } finally { if (s.current(turn)) again.disabled = false; }
    }
    const validChange = entry => integer(entry?.version) && entry.version > 0
        && timestamp(entry.effective_at) && timestamp(entry.recorded_at)
        && [entry.before, entry.after].every(value => award(value) && milli(value.earned_milli)
            && value.completed_on <= entry.effective_at.slice(0, 10))
        && entry.before.section_version_id === entry.after.section_version_id
        && entry.before.offered_milli === entry.after.offered_milli && !sameAward(entry.before, entry.after);
    const archivedReceiptDetails = receipt => details([
        [L.earned_attempt_reference, receipt.enrollment_id],
        [L.earned_archive_award_reference, receipt.award_decision_id],
        [L.earned_receipt_reference, receipt.operation_id],
        [L.earned_receipt_position, String(receipt.version)],
        [L.earned_before, quantity(receipt.before)],
        [L.earned_previous_completion, receipt.before.completed_on],
        [L.earned_after, quantity(receipt.after)],
        [L.earned_ceu_completion, receipt.after.completed_on],
        [L.earned_effective_at, time(receipt.effective_at)],
        [L.earned_recorded, time(receipt.recorded_at)],
    ]);
    function receiptForm(s, reference, options) {
        const { enrollment, base, correction, back, validComparison } = options;
        const direct = !enrollment;
        const turn = s.next(); if (turn === null || !s.live()) return;
        const field = node('input', { id: 'earned-ceu-receipt-reference', class: 'form-control', maxlength: 26,
            required: true, autocomplete: 'off', spellcheck: 'false' });
        field.value = reference;
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, L.earned_check_receipt);
        const form = node('form', { class: 'record-section' },
            node('label', { for: field.id, class: 'form-label' }, L.earned_receipt_reference), field, submit);
        const lookupTitle = correction ? L.earned_archive_find_receipt : L.earned_find_receipt;
        const returnToEvidence = correction?.back ?? back;
        const backLabel = direct ? L.earned_back_records : L.earned_receipt_back;
        s.root.replaceChildren(s.status, heading(lookupTitle),
            direct ? paragraph(L.earned_archive_lookup_help) : details([[L.earned_attempt_reference, enrollment]]),
            ...(correction?.award ? [details([[L.earned_archive_award_reference, correction.award]])] : []), form,
            action(s, turn, backLabel, returnToEvidence));
        s.announce('');
        field.focus({ preventScroll: true });
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!s.current(turn) || submit.disabled) return;
            const operation = field.value.trim().toUpperCase();
            if (!id(operation)) { s.announce(L.earned_receipt_invalid, true); return; }
            field.value = operation;
            field.disabled = submit.disabled = true;
            s.announce(L.earned_loading);
            void task(async () => {
                try {
                    const receipt = direct
                        ? await request(base + 'archived-corrections/receipt/', 'POST', { operation_id: operation })
                        : await request((correction?.path ?? base) + `receipts/${operation}/` + (correction ? '' : '?compare=1'));
                    if (!s.current(turn)) return;
                    if (!(correction ? correction.valid(receipt, operation) : validComparison(receipt, operation))) { s.deny(); return; }
                    const result = s.next(); if (result === null) return;
                    s.root.replaceChildren(s.status, heading(lookupTitle),
                        paragraph(correction ? L.earned_archive_receipt_found : L.earned_receipt_original),
                        correction ? archivedReceiptDetails(receipt) : details([
                            [L.earned_attempt_reference, enrollment],
                            [L.earned_receipt_reference, receipt.operation_id],
                            [L.earned_receipt_position, String(receipt.first_version)],
                            [L.earned_original_award, quantity(receipt.original_award)],
                            [L.earned_ceu_completion, receipt.original_award.completed_on],
                            [L.earned_current_award, quantity(receipt.current_award)],
                            [L.earned_current_completion, receipt.current_award?.completed_on || L.earned_date_unknown],
                        ]), actions(action(s, result, backLabel, returnToEvidence),
                            action(s, result, lookupTitle, () => receiptForm(s, operation, options))));
                    s.announce(correction ? L.earned_archive_receipt_found : L.earned_receipt_found);
                    s.status.focus({ preventScroll: true });
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403].includes(error.status)) s.deny();
                    else {
                        const missing = direct ? L.earned_archive_lookup_missing : L.earned_receipt_missing;
                        s.announce(error.status === 404 ? missing : L.earned_receipt_failed, true);
                    }
                } finally { field.disabled = submit.disabled = false; }
            }, submit);
        });
    }
    function open(student, section, enrollment, back, returnLabel = L.back, removed = false) {
        if (![student, section, enrollment].every(id)) return;
        let draft = null, evidence = null, historyPage = { cursor: null, stack: [] };
        const titleLabel = removed ? L.earned_removed_title : L.earned_title;
        const s = start(student, titleLabel, back, () => { draft = evidence = null; historyPage = null; }, returnLabel);
        if (!s) return;
        const base = `/sis/students/${student}/sections/${section}/enrollments/${enrollment}/earned-ceus/`;
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const backAction = turn => action(s, turn, returnLabel, leave);
        const matchesAttempt = value => value && value.student_id === student
            && value.section_id === section && value.enrollment_id === enrollment;
        const matchesCurrent = value => matchesAttempt(value) && value.removed === false && validView(value);
        const archivedScope = value => matchesAttempt(value) && value.removed === true;
        const context = () => node('div', {}, paragraph(`${evidence.course_code} · ${evidence.course_title}`), details([
            [L.section_title, window.continuingEducationText(evidence.offered_milli === null ? null : { ceu_milli: evidence.offered_milli }, L)],
            [L.earned_title, quantity(evidence.earned_ceus)],
            [L.earned_previous_completion, evidence.earned_ceus?.completed_on || L.earned_date_unknown],
        ]), evidence.withdrawn ? node('p', { class: 'alert alert-info' }, L.earned_withdrawn) : null);
        const attemptReference = () => details([[L.earned_attempt_reference, enrollment]]);
        const findReceipt = turn => {
            const button = action(s, turn, L.earned_find_receipt, () => lookup());
            button.setAttribute('data-ceu-receipt-lookup', '');
            return button;
        };
        function lookup(reference = '', correction = null) {
            receiptForm(s, reference, { enrollment, base, correction, back: () => load(false, true),
                validComparison: (receipt, operation) => savedReceipt(receipt, operation) && matchesAttempt(receipt)
                    && receipt.removed === removed && award(receipt.original_award)
                    && (receipt.current_award === null || award(receipt.current_award))
                    && integer(receipt.current_position) && receipt.current_position >= receipt.first_version
                    && (receipt.current_position > receipt.first_version || sameAward(receipt.current_award, receipt.original_award)),
            });
        }
        function load(saved = false, focusLookup = false) {
            if (removed) return read(s, base + 'view/', { removed: true }, result => summary(result)
                && archivedScope(result) && result.withdrawn === false && result.can_record === false && result.can_manage === false
                && result.earned_ceus?.earned_milli === null && timestamp(result.removed_at), (result, turn) => {
                    evidence = result;
                    const title = heading(titleLabel);
                    s.root.replaceChildren(s.status, title, paragraph(L.earned_removed_scope),
                        paragraph(`${result.course_code} · ${result.course_title}`), attemptReference(), details([
                            [L.earned_removed_final, L.earned_removed_revoked],
                            [L.earned_removed_effective, time(result.removed_at)],
                            [L.earned_previous_completion, result.earned_ceus.completed_on],
                        ]), actions(action(s, turn, L.earned_history, () => history()),
                            findReceipt(turn), action(s, turn, L.earned_reload, () => load()), backAction(turn)));
                    (focusLookup ? s.root.querySelector('[data-ceu-receipt-lookup]') : title).focus();
                }, () => load(false, focusLookup), [[returnLabel, leave]]);
            return read(s, base + 'view/', {}, matchesCurrent, result => {
                if (evidence?.can_manage && !result.can_manage) { s.deny(); return; }
                evidence = result;
                draft ??= { mode: 'value', value: result.earned_ceus?.earned_milli == null ? '' : String(result.earned_ceus.earned_milli / 1000),
                    completion: result.earned_ceus?.completed_on || result.completed_on || '', effective: result.today, reason: '', acknowledged: false };
                edit(saved, focusLookup);
            }, () => load(saved, focusLookup), [[returnLabel, leave]]);
        }
        function edit(saved = false, focusLookup = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const title = heading(L.earned_title);
            s.root.replaceChildren(s.status, title, ...(saved ? [node('p', { role: 'status', class: 'alert alert-success' }, L.earned_saved), paragraph(L.earned_current_help)] : []),
                context(), ...(evidence.can_manage ? [attemptReference()] : []), node('p', { class: 'form-text' }, L.earned_help));
            const navigation = actions(...(evidence.can_manage ? [action(s, turn, L.earned_history, () => history()), findReceipt(turn)] : []),
                action(s, turn, L.earned_reload, () => load()), backAction(turn));
            if (!evidence.can_record) {
                s.root.append(node('p', { role: 'status', class: 'alert alert-info' }, evidence.can_manage ? L.earned_unavailable
                    : evidence.withdrawn ? L.earned_withdrawn_read_only : L.earned_read_only), navigation);
                (focusLookup && s.root.querySelector('[data-ceu-receipt-lookup]') || title).focus(); return;
            }
            const field = (label, input) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input);
            const mode = node('select', { id: 'earned-ceu-mode', class: 'form-select', required: true }, node('option', { value: 'value' }, L.earned_value_mode),
                ...(evidence.earned_ceus || draft.mode === 'revoke' ? [node('option', { value: 'revoke' }, L.earned_revoke)] : [])); mode.value = draft.mode;
            const value = node('input', { id: 'earned-ceu-value', type: 'number', class: 'form-control', min: '0', max: String(evidence.offered_milli / 1000),
                step: '0.001', required: true, inputmode: 'decimal', value: draft.value });
            const completion = node('input', { id: 'earned-ceu-completion', type: 'date', class: 'form-control', max: evidence.today, required: true, value: draft.completion });
            const effective = node('input', { id: 'earned-ceu-effective', type: 'date', class: 'form-control', min: draft.completion, max: evidence.today, required: true, value: draft.effective });
            const reason = node('textarea', { id: 'earned-ceu-reason', class: 'form-control', maxlength: '1000', rows: '4', required: true }); reason.value = draft.reason;
            const ack = node('input', { id: 'earned-ceu-ack', type: 'checkbox', class: 'form-check-input', required: true, checked: draft.acknowledged });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.earned_review);
            const form = node('form', {}, node('fieldset', { class: 'record-form-section' }, node('legend', {}, L.earned_mode),
                field(L.earned_mode, mode), field(L.earned_value, value), field(L.earned_ceu_completion, completion), field(L.earned_effective, effective), field(L.earned_reason, reason),
                node('div', { class: 'form-check mb-3' }, ack, node('label', { for: ack.id, class: 'form-check-label' }, L.earned_ack))), submit);
            const retain = () => { if (s.current(turn) && form.isConnected) { draft = { mode: mode.value, value: value.value, completion: completion.value,
                effective: effective.value, reason: reason.value, acknowledged: ack.checked }; value.disabled = mode.value === 'revoke'; effective.min = completion.value; value.setCustomValidity(''); } };
            form.addEventListener('input', retain); form.addEventListener('change', retain); value.disabled = draft.mode === 'revoke';
            form.addEventListener('submit', event => { event.preventDefault(); if (!s.current(turn) || !form.reportValidity()) return;
                const raw = draft.value.trim();
                if (draft.mode !== 'revoke' && !/^\d{1,3}(?:\.\d{1,3})?$/.test(raw)) { value.setCustomValidity(L.earned_invalid); value.reportValidity(); return; }
                const [whole, fraction = ''] = raw.split('.');
                const amount = draft.mode === 'revoke' ? null : Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
                task(() => { if (s.current(turn)) return review(amount); }, submit);
            });
            s.root.append(form, navigation);
            (focusLookup && s.root.querySelector('[data-ceu-receipt-lookup]') || title).focus();
        }
        async function accepted(original, readReceipt) {
            const receipt = await readReceipt();
            if (!s.live() || !validReceipt(receipt, original.command)) return { receipt, current: null };
            try { return { receipt, current: await request(base + 'view/', 'POST', {}) }; }
            catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
        }
        function review(amount) {
            const source = structuredClone(evidence);
            const input = { expected_version: source.expected_version, expected_position: source.expected_position, earned_milli: amount,
                effective_on: draft.effective, reason: draft.reason, acknowledged: draft.acknowledged, completed_on: draft.completion };
            return s.review({
                read: () => request(base + 'review/', 'POST', structuredClone(input)),
                valid: plan => matchesAttempt(plan) && summary(plan) && ['course_code', 'course_title', 'withdrawn', 'offered_milli', 'completed_on', 'expected_version', 'expected_position'].every(key => plan[key] === source[key])
                    && sameAward(plan.earned_ceus, source.earned_ceus) && plan.command && Object.keys(plan.command).length === 8 && id(plan.command.operation_id)
                    && plan.command.expected_version === input.expected_version && plan.command.expected_position === input.expected_position
                    && sameAward(plan.command.previous_award, source.earned_ceus) && award(plan.command.award) && plan.command.award.earned_milli === amount
                    && plan.command.award.offered_milli === source.offered_milli && plan.command.award.completed_on === input.completed_on
                    && (source.earned_ceus === null || plan.command.award.section_version_id === source.earned_ceus.section_version_id)
                    && plan.command.effective_on === input.effective_on && plan.command.reason === input.reason.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '') && plan.command.acknowledged === true
                    && text(plan.review_token, 8192) && plan.review_token.length > 0,
                command: plan => ({ command: structuredClone(plan.command), review_token: plan.review_token }),
                present: plan => [heading(L.earned_review), context(), details([
                    [L.earned_before, quantity(plan.command.previous_award)], [L.earned_previous_completion, plan.command.previous_award?.completed_on || L.earned_date_unknown],
                    [L.earned_after, quantity(plan.command.award)], [L.earned_ceu_completion, plan.command.award.completed_on],
                    [L.earned_effective, plan.command.effective_on], [L.earned_reason, plan.command.reason],
                    [L.earned_attempt_reference, enrollment], [L.earned_receipt_reference, plan.command.operation_id],
                ]), paragraph(L.earned_receipt_keep)],
                returns: [[L.earned_edit, () => load()], [L.earned_history, () => history()], [returnLabel, leave]], label: L.earned_confirm,
                submit: original => accepted(original,
                    () => request(base + 'confirm/', 'POST', original)),
                checkReceipt: original => accepted(original,
                    () => request(base + `receipts/${original.command.operation_id}/`)),
                checkLabel: L.earned_check_receipt,
                validReceipt: (result, original) => result && validReceipt(result.receipt, original.command) && matchesCurrent(result.current)
                    && result.current.expected_version >= original.command.expected_version + 1 && result.current.expected_position >= original.command.expected_position + 1,
                done: result => { draft = null; evidence = result.current; historyPage = { cursor: null, stack: [] };
                    draft = { mode: 'value', value: evidence.earned_ceus?.earned_milli == null ? '' : String(evidence.earned_ceus.earned_milli / 1000),
                        completion: evidence.earned_ceus?.completed_on || evidence.completed_on || '', effective: evidence.today, reason: '', acknowledged: false }; edit(true); },
            });
        }
        function correctArchived(decision, original, draft = null) {
            const path = base + `archived-awards/${decision}/`;
            const back = () => history(null, [], decision);
            const label = L.earned_archive_correct;
            const validAward = (value, effective) => award(value) && milli(value.earned_milli)
                && value.section_version_id === original.section_version_id
                && value.offered_milli === original.offered_milli
                && value.completed_on <= effective.slice(0, 10);
            const matchesSource = value => value?.award_decision_id === decision
                && value.student_id === student && value.section_id === section && value.enrollment_id === enrollment;
            const validComparison = value => matchesSource(value) && sameAward(value.original, original)
                && timestamp(value.effective_at) && validAward(value.current, value.effective_at)
                && integer(value.expected_version) && (value.expected_version > 0 || sameAward(value.current, original));
            const validCorrection = entry => validChange(entry) && validAward(entry.before, entry.effective_at)
                && (entry.version > 1 || sameAward(entry.before, original));
            const validCorrectionReceipt = (result, operation) => matchesSource(result)
                && result.operation_id === operation && validCorrection(result);
            const receiptLookup = { path, award: decision, valid: validCorrectionReceipt,
                back: () => correctArchived(decision, original) };
            function correctionHistory(cursor = null, previous = []) {
                const label = L.earned_archive_history;
                const reopen = () => correctArchived(decision, original);
                const retry = () => correctionHistory(cursor, previous);
                const priorPage = previous.at(-1);
                const offset = priorPage?.last.version ?? 0;
                if (previous.length >= 50) { s.announce(L.earned_page_limit, true); return; }
                return read(s, path + 'history/', cursor ? { cursor } : {}, result =>
                    matchesSource(result) && result.cursor === cursor && Array.isArray(result.items)
                    && integer(result.version) && integer(result.through_version)
                    && result.through_version <= result.version
                    && (priorPage
                        ? result.through_version === priorPage.throughVersion && result.through_version > offset
                        : result.through_version === result.version)
                    && result.items.length === Math.min(20, result.through_version - offset)
                    && (result.next_cursor !== null) === (offset + 20 < result.through_version)
                    && result.items.every((entry, index, items) => {
                        if (!validCorrection(entry)) return false;
                        const prior = index ? items[index - 1] : priorPage?.last;
                        if (!prior) return entry.version === 1;
                        return entry.version === prior.version + 1 && entry.effective_at === prior.effective_at
                            && sameAward(entry.before, prior.after);
                    })
                    && (result.next_cursor === null || text(result.next_cursor, 8192) && result.next_cursor.length > 0
                        && result.items.length > 0 && result.next_cursor !== cursor
                        && !previous.some(page => page.cursor === result.next_cursor)), (result, turn) => {
                    const title = heading(label);
                    const entries = result.items.map(entry => node('section', { class: 'record-form-section' }, details([
                        [L.earned_receipt_position, String(entry.version)],
                        [L.earned_before, quantity(entry.before)], [L.earned_previous_completion, entry.before.completed_on],
                        [L.earned_after, quantity(entry.after)], [L.earned_ceu_completion, entry.after.completed_on],
                        [L.earned_effective_at, time(entry.effective_at)], [L.earned_recorded, time(entry.recorded_at)],
                    ])));
                    s.root.replaceChildren(s.status, title, details([[L.earned_archive_award_reference, decision]]),
                        ...(entries.length ? entries : [paragraph(L.earned_history_empty)]), actions(
                            ...(previous.length ? [action(s, turn, L.earned_previous,
                                () => correctionHistory(previous.at(-1).cursor, previous.slice(0, -1)))] : []),
                            ...(result.next_cursor ? [action(s, turn, L.earned_archive_history_next,
                                () => correctionHistory(result.next_cursor, [...previous, {
                                    cursor, last: result.items.at(-1), throughVersion: result.through_version,
                                }]))] : []),
                            action(s, turn, L.earned_archive_correct, reopen)));
                    title.focus();
                }, retry, [[L.earned_archive_correct, reopen]]);
            }
            const showSaved = receipt => {
                const turn = s.next();
                if (turn === null || !s.live()) return;
                const title = heading(L.earned_archive_receipt_found);
                s.root.replaceChildren(s.status, title, archivedReceiptDetails(receipt), actions(
                    action(s, turn, L.earned_receipt_back, receiptLookup.back),
                    action(s, turn, L.earned_archive_history, () => correctionHistory()),
                    action(s, turn, L.earned_archive_find_receipt, () => lookup('', receiptLookup)),
                    action(s, turn, L.earned_archived_decision, back)));
                title.focus();
            };
            const show = (value, turn) => {
                const title = heading(label);
                const input = (id, attributes) => node('input', { id, class: 'form-control', required: true, ...attributes });
                const amount = input('archived-ceu-amount', { type: 'number', min: '0', step: '0.001',
                    max: String(original.offered_milli / 1000),
                    value: String((draft?.earned_milli ?? value.current.earned_milli) / 1000) });
                const completion = input('archived-ceu-completion', {
                    type: 'date', max: value.effective_at.slice(0, 10),
                    value: draft?.completed_on ?? value.current.completed_on,
                });
                const reason = node('textarea', { id: 'archived-ceu-reason', class: 'form-control', required: true, maxlength: 1000 });
                reason.value = draft?.reason ?? '';
                const field = (label, control) => node('div', { class: 'mb-3' },
                    node('label', { for: control.id, class: 'form-label' }, label), control);
                const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.earned_review);
                const form = node('form', {}, field(L.earned_value, amount), field(L.earned_ceu_completion, completion),
                    field(L.earned_reason, reason), submit);
                s.root.replaceChildren(s.status, title, paragraph(L.earned_archive_help),
                    details([[L.earned_before, quantity(value.original)], [L.earned_current, quantity(value.current)],
                        [L.earned_previous_completion, value.current.completed_on],
                        [L.earned_effective_at, time(value.effective_at)], [L.earned_receipt_reference, decision]]),
                    form,
                    actions(action(s, turn, L.earned_archive_history, () => correctionHistory()),
                        action(s, turn, L.earned_archive_find_receipt, () => lookup('', receiptLookup)),
                        action(s, turn, L.earned_archived_decision, back)));
                title.focus();
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (!s.current(turn) || !form.reportValidity()) return;
                    const input = { expected_version: value.expected_version, earned_milli: Math.round(Number(amount.value) * 1000),
                        completed_on: completion.value, reason: reason.value.trim() };
                    const after = { ...value.current, earned_milli: input.earned_milli, completed_on: input.completed_on };
                    task(() => s.review({
                        read: () => request(path + 'review/', 'POST', input),
                        valid: plan => validComparison(plan) && plan.effective_at === value.effective_at
                            && plan.expected_version === input.expected_version && sameAward(plan.current, value.current)
                            && sameAward(plan.after, after) && id(plan.operation_id) && text(plan.review_token, 8192)
                            && plan.review_token.length > 0,
                        command: plan => ({ ...input, operation_id: plan.operation_id, review_token: plan.review_token }),
                        present: plan => [heading(L.earned_review), paragraph(L.earned_archive_help), details([
                            [L.earned_before, quantity(plan.current)], [L.earned_previous_completion, plan.current.completed_on],
                            [L.earned_after, quantity(plan.after)], [L.earned_ceu_completion, plan.after.completed_on],
                            [L.earned_effective_at, time(plan.effective_at)], [L.earned_reason, input.reason],
                            [L.earned_receipt_reference, plan.operation_id],
                        ]), paragraph(L.earned_receipt_keep)],
                        returns: [[L.earned_edit, () => correctArchived(decision, original, input)], [L.earned_archived_decision, back]],
                        label: L.earned_confirm,
                        submit: command => request(path + 'confirm/', 'POST', command),
                        checkReceipt: command => request(path + `receipts/${command.operation_id}/`),
                        checkLabel: L.earned_check_receipt,
                        validReceipt: (result, command) => validCorrectionReceipt(result, command.operation_id)
                            && result.version === command.expected_version + 1 && sameAward(result.before, value.current)
                            && sameAward(result.after, after) && result.effective_at === value.effective_at,
                        done: showSaved,
                    }), submit);
                });
            };
            return read(s, path + 'view/', {}, validComparison, show,
                () => correctArchived(decision, original, draft), [[L.earned_archived_decision, back]]);
        }
        function findArchivedDecision(reference = '') {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const field = node('input', { id: 'earned-ceu-archive-decision-reference', class: 'form-control',
                maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
            field.value = reference;
            const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, L.earned_find_archived_decision);
            const form = node('form', { class: 'record-section' },
                node('label', { for: field.id, class: 'form-label' }, L.earned_receipt_reference), field, submit);
            s.root.replaceChildren(s.status, heading(L.earned_find_archived_decision), attemptReference(), form,
                action(s, turn, L.earned_history, () => history()));
            s.announce('');
            field.focus({ preventScroll: true });
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled) return;
                const decision = field.value.trim().toUpperCase();
                if (!id(decision)) { s.announce(L.earned_receipt_invalid, true); return; }
                void task(() => history(null, [], decision), submit);
            });
        }
        function history(cursor = historyPage.cursor, stack = historyPage.stack, decision = null) {
            if (stack.length >= 50) { s.announce(L.earned_page_limit, true); s.status.scrollIntoView({ block: 'nearest' }); return; }
            if (!decision) historyPage = { cursor, stack: [...stack] };
            const historyReturn = removed ? L.earned_return_removed : L.earned_return;
            const body = { ...(removed ? { removed: true } : {}), ...(cursor ? { cursor } : {}),
                ...(decision ? { decision_id: decision } : {}) };
            return read(s, base + 'history/', body,
                result => matchesAttempt(result) && result.removed === removed && result.cursor === cursor
                && (decision ? result.decision_id === decision && result.next_cursor === null : result.decision_id === undefined)
                && Array.isArray(result.items) && result.items.length <= (decision ? 1 : 10)
                && result.items.every((item, index, items) => item && (item.before === null || award(item.before)) && award(item.after)
                    && (item.effective_at === null || timestamp(item.effective_at)) && timestamp(item.recorded_at) && (item.reason === null || text(item.reason, 1000))
                    && (item.actor_id === null || id(item.actor_id)) && (item.actor_name === null || text(item.actor_name))
                    && integer(item.position) && item.position > 0 && (index === 0 || item.position > items[index - 1].position))
                && (result.next_cursor === null || text(result.next_cursor, 8192) && result.next_cursor.length > 0 && result.next_cursor !== cursor && !stack.includes(result.next_cursor)), (result, turn) => {
                    const title = heading(decision ? L.earned_archived_decision : L.earned_history);
                    s.root.replaceChildren(s.status, title,
                        ...(decision ? [attemptReference(), details([[L.earned_receipt_reference, decision]])] : []),
                        ...result.items.map(item => node('section', { class: 'record-form-section' }, details([
                        [L.earned_before, quantity(item.before)], [L.earned_previous_completion, item.before?.completed_on || L.earned_date_unknown],
                        [L.earned_after, quantity(item.after)], [L.earned_ceu_completion, item.after.completed_on], [L.earned_effective_at, time(item.effective_at)],
                        [L.earned_recorded, time(item.recorded_at)], [L.earned_actor, item.actor_name || L.earned_actor_unknown], [L.earned_reason, item.reason ?? L.earned_date_unknown],
                    ]))), ...(!result.items.length ? [paragraph(decision ? L.earned_archived_decision_missing : L.earned_history_empty)] : []), actions(
                        ...(removed ? [action(s, turn, L.earned_find_archived_decision, () => findArchivedDecision(decision ?? ''))] : []),
                        ...(decision && milli(result.items[0]?.after.earned_milli)
                            ? [action(s, turn, L.earned_archive_correct, () => correctArchived(decision, result.items[0].after))] : []),
                        ...(decision ? [action(s, turn, L.earned_history, () => history())] : []),
                        ...(stack.length ? [action(s, turn, L.earned_previous, () => history(stack.at(-1), stack.slice(0, -1)))] : []),
                        ...(result.next_cursor ? [action(s, turn, L.earned_more, () => history(result.next_cursor, [...stack, cursor]))] : []),
                        action(s, turn, historyReturn, () => load()))); title.focus();
                }, () => history(cursor, stack, decision), [
                    ...(decision ? [[L.earned_find_archived_decision, () => findArchivedDecision(decision)]] : []),
                    [historyReturn, () => load()],
                ]);
        }
        s.begin(() => load()); return s.root;
    }
    function records(student, back, after = null, stack = [], focus = null, removed = false, enrollment = null) {
        if (!id(student)) return;
        const titleLabel = removed ? L.earned_removed_records : L.earned_records;
        const s = start(student, titleLabel, back, () => {}, L.back); if (!s) return;
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        function listing(cursor = after, previous = stack, selected = focus, exact = null) {
            if (previous.length >= 50) { s.announce(L.earned_page_limit, true); s.status.scrollIntoView({ block: 'nearest' }); return; }
            return read(s, `/sis/students/${student}/earned-ceus/records/`,
                { ...(removed ? { removed: true } : {}), ...(exact ? { enrollment_id: exact } : cursor ? { after: cursor } : {}) },
                result => result && result.student_id === student && result.after === (exact ? null : cursor) && result.removed === removed
                && (exact ? result.enrollment_id === exact && result.next_after === null : result.enrollment_id === undefined)
                && typeof result.can_read_removed === 'boolean' && (!removed || result.can_read_removed)
                && Array.isArray(result.items) && result.items.length <= 20
                && result.items.every((item, index, items) => item && id(item.id) && id(item.section_id) && id(item.enrollment_id) && text(item.course_code) && text(item.course_title)
                    && (exact ? item.enrollment_id === exact : cursor === null || item.id < cursor) && (index === 0 || item.id < items[index - 1].id))
                && new Set(result.items.map(item => item.enrollment_id)).size === result.items.length
                && (result.next_after === null || id(result.next_after) && (cursor === null || result.next_after < cursor)
                    && !previous.includes(result.next_after) && result.items.every(item => item.id >= result.next_after)), (result, turn) => {
                    const title = heading(titleLabel); s.root.replaceChildren(s.status, title);
                    if (removed) s.root.append(paragraph(L.earned_removed_scope));
                    const referenceInput = node('input', { id: 'earned-ceu-enrollment-search', class: 'form-control', type: 'text',
                        maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
                    referenceInput.value = exact || '';
                    const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, L.earned_find_attempt);
                    const search = node('form', { class: 'record-section' },
                        node('label', { for: referenceInput.id, class: 'form-label' }, L.earned_attempt_reference), referenceInput, submit);
                    search.addEventListener('submit', event => {
                        event.preventDefault();
                        if (!s.current(turn) || submit.disabled) return;
                        const reference = referenceInput.value.trim().toUpperCase();
                        if (!id(reference)) { s.announce(L.earned_attempt_invalid, true); return; }
                        void task(() => listing(cursor, previous, null, reference), submit);
                    });
                    s.root.append(search);
                    if (result.can_read_removed && !exact) {
                        s.root.append(action(s, turn, L.earned_archive_find_receipt, () => receiptForm(s, '', {
                            base: `/sis/students/${student}/earned-ceus/`,
                            back: () => listing(cursor, previous, selected, exact),
                            correction: {
                                valid: (receipt, operation) => receipt?.student_id === student
                                    && receipt.operation_id === operation && id(receipt.award_decision_id)
                                    && id(receipt.enrollment_id) && id(receipt.section_id) && validChange(receipt),
                            },
                        })));
                    }
                    for (const item of result.items) {
                        const control = action(s, turn, `${item.course_code} · ${item.course_title}`, () => open(student, item.section_id, item.enrollment_id,
                            () => records(student, back, cursor, [...previous], item.id, removed, exact),
                            L.earned_back_records, removed)); control.dataset.ceuRecord = item.id;
                        const reference = node('p', { id: `ceu-attempt-${item.enrollment_id}`, class: 'form-text text-break' },
                            L.earned_attempt_reference + ' ', node('code', {}, item.enrollment_id));
                        control.setAttribute('aria-describedby', reference.id);
                        s.root.append(control, reference);
                    }
                    s.root.append(...(!result.items.length ? [paragraph(exact ? L.earned_attempt_missing : removed ? L.earned_removed_empty : L.earned_records_empty)] : []), actions(
                        ...(exact ? [action(s, turn, L.earned_attempt_return, () => listing(cursor, previous, null, null))] : []),
                        ...(!exact && previous.length ? [action(s, turn, L.earned_records_previous, () => listing(previous.at(-1), previous.slice(0, -1)))] : []),
                        ...(result.next_after ? [action(s, turn, L.earned_records_more, () => listing(result.next_after, [...previous, cursor]))] : []),
                        ...(result.can_read_removed ? [action(s, turn,
                            removed ? L.earned_current_records : L.earned_removed_records,
                            () => records(student, back, null, [], null, !removed))] : []),
                        action(s, turn, L.back, leave)));
                    (selected ? s.root.querySelector(`[data-ceu-record="${CSS.escape(selected)}"]`) || title
                        : exact ? s.root.querySelector('[data-ceu-record]') || referenceInput : title).focus();
                }, () => listing(cursor, previous, selected, exact), [
                    ...(exact ? [[L.earned_attempt_return, () => listing(cursor, previous, null, null)]] : []), [L.back, leave],
                ]);
        }
        s.begin(() => listing(after, stack, focus, enrollment)); return s.root;
    }
    return { open, records };
};
