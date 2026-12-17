/* Private registration changes retain their original command until its result is known. */
window.describeRegistrationDropReview = (plan, labels) => {
    const outcome = plan.outcome;
    if (plan.basis === 'audit') return outcome.delete_records ? labels.audit_early : labels.audit_late;
    return outcome.delete_records ? labels.early : labels.late.replace('{grade}', outcome.grade_code)
        .replace('{gpa}', outcome.counts_gpa ? labels.included : labels.excluded);
};
window.validRegistrationDropCharge = receipt => receipt && typeof receipt.academic_records_removed === 'boolean'
    && ['standard', 'audit'].includes(receipt.basis ?? 'standard')
    && (receipt.basis !== 'audit' || receipt.academic_records_removed || receipt.grade_code === 'AU/W')
    && receipt.cash_refund_issued === false
    && (receipt.tuition_refund == null || receipt.withdrawal_credit == null
        && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(receipt.tuition_refund.id)
        && Number.isSafeInteger(receipt.tuition_refund.minor) && receipt.tuition_refund.minor >= 0
        && receipt.tuition_refund.status === (receipt.tuition_refund.minor ? 'pending' : 'not_due')
        && /^[A-Z]{3}$/.test(receipt.tuition_refund.currency))
    && (receipt.academic_records_removed ? ['reversed', 'none'].includes(receipt.course_charge) : receipt.course_charge === 'kept')
    && (receipt.withdrawal_credit == null || !receipt.academic_records_removed
        && Number.isSafeInteger(receipt.withdrawal_credit.minor) && receipt.withdrawal_credit.minor >= 0
        && receipt.withdrawal_credit.minor <= 2000000000 && typeof receipt.withdrawal_credit.currency === 'string'
        && /^[A-Z]{3}$/.test(receipt.withdrawal_credit.currency));
window.describeRegistrationDropCharge = (receipt, labels, money) => [
    labels[`drop_charge_${receipt.course_charge}`],
    ...(receipt.withdrawal_credit?.minor > 0 ? [labels.drop_charge_credit
        .replace('{amount}', money(receipt.withdrawal_credit.minor, receipt.withdrawal_credit.currency))] : []),
    ...(receipt.tuition_refund ? [receipt.tuition_refund.minor === 0 ? labels.drop_no_proposal
        : labels.drop_proposal.replace('{amount}', money(receipt.tuition_refund.minor, receipt.tuition_refund.currency))] : []),
    labels.drop_no_cash_refund,
].join(' ');
window.validSectionChangeQuantity = value => Number.isSafeInteger(value) && value >= 0 && value <= 999999;
window.validSavedSectionChangeCredits = (receipt, expected = null) => {
    const credits = receipt.registered_credits;
    if (credits === undefined) return expected === null;
    return credits !== null && (credits.from_milli === null || window.validSectionChangeQuantity(credits.from_milli))
        && window.validSectionChangeQuantity(credits.to_milli)
        && (!expected || credits.from_milli === expected.from_milli && credits.to_milli === expected.to_milli);
};
window.describeSavedSectionChangeCredits = ({ registered_credits: credits }, labels) => {
    if (!credits) return labels.saved_credits_unknown;
    return (credits.from_milli === null ? labels.saved_original_unknown
        : labels.saved_credits.replace('{from}', credits.from_milli / 1000)).replace('{to}', credits.to_milli / 1000);
};
window.validSavedSectionChangeCharges = financial => financial && /^[A-Z]{3}$/.test(financial.currency ?? '')
    && [financial.credit_minor, financial.new_charge_minor, financial.net_change_minor].every(Number.isSafeInteger)
    && financial.credit_minor >= 0 && financial.new_charge_minor >= 0;
window.describeSavedSectionChangeCharges = (financial, labels, money) => [
    labels.credit.replace('{amount}', money(financial.credit_minor, financial.currency)),
    labels.charge.replace('{amount}', money(financial.new_charge_minor, financial.currency)),
    labels.net.replace('{amount}', money(financial.net_change_minor, financial.currency)),
    labels.change_no_cash_refund,
];
window.createRegistrationChangeSession = function (ui, title) {
    'use strict';
    const { node, request, task } = ui;
    const L = ui.labels || JSON.parse(document.getElementById('registration-change-labels').textContent);
    const R = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    const root = ui.open(title, ui.student);
    root.classList.add('registration-change');
    const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1', class: 'text-break' });
    const surface = root.closest('.modal, #record-drawer, dialog');
    let generation = 0, disposed = false, started = false, busy = false, pending = false, controls = null, proof = null, binding = null;
    const live = () => !disposed && root.isConnected && window.privateWorkflowActive(root)
        && !root.closest('[hidden], [inert]') && (!ui.isCurrent || ui.isCurrent());
    const current = turn => live() && turn === generation;
    function announce(message, alert = false) {
        status.textContent = message; status.setAttribute('role', alert ? 'alert' : 'status');
        if (alert && live()) status.focus({ preventScroll: true });
    }
    function button(label, run, primary = false) {
        const control = node('button', { type: 'button', class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'} mw-100 text-wrap` }, label);
        control.addEventListener('click', () => {
            if (!live() || !control.isConnected || control.disabled || control.hidden) return;
            task(async () => { if (live() && control.isConnected) await run(); }, control);
        });
        return control;
    }
    function beforeLeave() {
        if (!live() || !pending && !busy) return true;
        announce(L.pending, true); return false;
    }
    function dispose(clear = true) {
        if (disposed) return;
        disposed = true; generation++; proof = binding = controls = null; busy = pending = false;
        root.removeAttribute('data-private-confirmation-pending');
        if (clear) root.replaceChildren();
        ui.clear?.(); observer.disconnect();
        surface?.removeEventListener('hide.bs.modal', leaving); surface?.removeEventListener('hide.bs.offcanvas', leaving);
        surface?.removeEventListener('shown.bs.modal', begin); surface?.removeEventListener('shown.bs.offcanvas', begin);
        surface?.removeEventListener('hidden.bs.modal', exited); surface?.removeEventListener('hidden.bs.offcanvas', exited);
        document.removeEventListener('click', navigating, true);
        window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exited);
    }
    function deny() {
        if (disposed) return;
        root.replaceChildren(status); announce(R.denied, true); ui.onDenied?.(root); dispose(false);
    }
    function next() {
        if (!beforeLeave()) return null;
        proof = binding = controls = null;
        return ++generation;
    }
    function sync() { root.toggleAttribute('data-private-confirmation-pending', busy || pending); }
    async function work(run) {
        if (!live() || busy || pending) return null;
        busy = true; sync();
        try { return await run(); }
        finally { busy = false; sync(); }
    }
    async function review(options) {
        const turn = next();
        if (turn === null || !live()) return;
        const refresh = button(L.refresh, () => {
            if (current(turn)) return options.refresh ? options.refresh() : review(options);
        });
        const returns = (options.returns || []).map(([label, run]) => button(label, () => {
            if (current(turn) && beforeLeave()) return run();
        }));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, refresh, ...returns);
        root.replaceChildren(status, actions); announce(L.loading); refresh.disabled = true;
        let plan;
        try {
            plan = await options.read({ current: () => current(turn) });
            if (!current(turn)) return;
            if (!options.valid(plan)) { deny(); return; }
        } catch (error) {
            if (!current(turn)) return;
            if ([401, 403, 404].includes(error.status)) deny();
            else if (error.status === 409 && options.conflict) announce(options.conflict, true);
            else announce(options.reviewIssue?.(error)
                || ([400, 409, 410, 422].includes(error.status) ? L.fresh : L.read_failed), true);
            return;
        } finally { if (current(turn)) refresh.disabled = false; }
        if (!current(turn)) return;
        const preview = node('div');
        let blocked = options.blocked?.(plan) === true, confirm = null;
        function invalidate() {
            if (!current(turn) || pending) return;
            blocked = true;
            if (confirm) confirm.disabled = true;
        }
        try {
            actions.replaceChildren(refresh, ...returns);
            root.replaceChildren(status, ...options.present(plan, { current: () => current(turn), invalidate }), actions, preview);
            // Direct forms capture once on first confirmation, then retain that exact command for recovery.
            proof = options.capture ? null : structuredClone(options.command(plan));
            binding = structuredClone(options.binding?.(plan) ?? null);
            plan = null;
        } catch { deny(); return; }
        let refused = false;
        const readSaved = options.checkReceipt || options.receipt;
        const check = readSaved ? button(options.checkLabel || L.check, async () => {
            if (!current(turn) || busy || !pending) return;
            busy = true; sync(); check.disabled = confirm.disabled = true;
            announce(options.checkingLabel || L.checking);
            try {
                const receipt = await readSaved(proof, binding);
                if (!current(turn)) return;
                if (!options.validReceipt(receipt, proof, binding)) { deny(); return; }
                await finish(receipt);
            } catch (error) {
                if (!current(turn)) return;
                if ([401, 403].includes(error.status)) deny();
                else if (error.status === 404 && options.authorized) {
                    try { if (!await options.authorized()) { if (current(turn)) deny(); return; } }
                    catch (failure) { if (current(turn) && [401, 403, 404].includes(failure.status)) { deny(); return; } }
                    if (current(turn)) announce(L.check_failed, true);
                } else announce(options.checkFailed || L.check_failed, true);
            } finally { if (current(turn)) { busy = false; check.disabled = false; confirm.disabled = refused || blocked; sync(); } }
        }) : null;
        if (check) { check.hidden = true; actions.append(check); }
        async function finish(receipt) {
            if (!current(turn)) return;
            generation++; busy = pending = false; proof = binding = controls = null; sync();
            const doneTurn = generation;
            root.replaceChildren(status, button(L.return, () => options.done(receipt), true));
            announce(L.saved);
            try { await options.done(receipt); }
            catch { if (current(doneTurn)) announce(L.return_failed, true); }
        }
        const consent = options.consent ? node('input', { type: 'checkbox', class: 'form-check-input flex-shrink-0 mt-1' }) : null;
        if (consent) preview.append(node('label', { class: 'form-check-label d-flex align-items-start gap-2 my-3' },
            consent, node('span', { class: 'text-break' }, options.consent)));
        controls = window.createPrivateDecisionControls({ node, task, root, status, onDenied: deny });
        confirm = controls.mount(preview, {
            label: options.label, revise: [...new Set([refresh, ...returns, ...root.querySelectorAll(options.capture ? 'button, input, select, textarea' : 'button'), ...(consent ? [consent] : [])])].filter(control => control !== check),
            beforeConfirm: () => current(turn) && !blocked && !busy && !refused && (!consent || consent.checked)
                && (proof !== null || !options.capture || options.validate?.() !== false),
            commit: async () => {
                if (!current(turn)) return null;
                if (options.capture && proof === null) proof = structuredClone(options.capture());
                busy = pending = true; sync();
                if (check) { check.hidden = false; check.disabled = true; }
                try {
                    const accepted = await controls.guard(() => options.submit(structuredClone(proof)));
                    if (!current(turn)) return null;
                    if (!options.validReceipt(accepted, proof, binding)) { deny(); return null; }
                    if (!options.receipt) return accepted;
                    try {
                        const saved = await options.receipt(proof);
                        if (!current(turn)) return null;
                        if (!options.validReceipt(saved, proof, binding)) { deny(); return null; }
                        return saved;
                    } catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                } catch (error) {
                    if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                        pending = false; refused = true;
                        if (check) check.hidden = true;
                        options.onRefused?.();
                    }
                    throw error;
                } finally { if (current(turn)) { busy = false; if (check) check.disabled = false; sync(); } }
            },
            saved: receipt => { if (receipt && current(turn)) return finish(receipt); },
        });
        consent?.addEventListener('change', () => {
            if (current(turn) && !busy && !pending && !refused) confirm.disabled = blocked || !consent.checked;
        });
        confirm.disabled = blocked || consent !== null; announce(''); (consent || confirm).focus({ preventScroll: true });
    }
    let initial = null;
    function begin() { if (started || !live()) return; started = true; initial?.(); initial = null; }
    const leaving = event => { if (!beforeLeave()) event.preventDefault(); };
    const navigating = event => {
        if (event.target.closest?.('a[href]') && !beforeLeave()) { event.preventDefault(); event.stopImmediatePropagation(); }
    };
    const unloading = event => { if (live() && (pending || busy)) { event.preventDefault(); event.returnValue = ''; } };
    const exited = () => dispose();
    const observer = new MutationObserver(() => { if (!root.isConnected || started && !live()) dispose(); });
    surface?.addEventListener('hide.bs.modal', leaving); surface?.addEventListener('hide.bs.offcanvas', leaving);
    surface?.addEventListener('shown.bs.modal', begin); surface?.addEventListener('shown.bs.offcanvas', begin);
    surface?.addEventListener('hidden.bs.modal', exited); surface?.addEventListener('hidden.bs.offcanvas', exited);
    document.addEventListener('click', navigating, true);
    window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exited);
    observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert', 'open'] });
    return { root, status, L, request, live, current, next, button, announce, review, work, deny, dispose, beforeLeave,
        begin(run) { initial = run; if (!surface || surface.tagName === 'DIALOG' || surface.matches('.show:not(.showing)')) requestAnimationFrame(begin); },
    };
};

window.createRegistrationDrop = function (ui) {
    'use strict';
    const D = JSON.parse(document.getElementById('registration-drop-labels').textContent);
    const L = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
    let session = null;
    return { start(student, section, enrollment, back) {
        if (!id(student) || !id(section) || !id(enrollment)) return;
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        const parent = ui.context?.() || (() => true);
        session = window.createRegistrationChangeSession({ ...ui, student, isCurrent: parent }, L.drop_title);
        const s = session, { node, request } = ui;
        const valid = plan => plan && plan.student_id === student && plan.section_id === section && plan.enrollment_id === enrollment
            && id(plan.operation_id) && /^[a-f0-9]{64}$/.test(plan.revision) && Number.isSafeInteger(plan.version) && plan.version >= 0
            && ['standard', 'audit'].includes(plan.basis ?? 'standard')
            && date(plan.effective_on) && ['section_code', 'given_name', 'family_name', 'institutional_id'].every(key => text(plan[key]))
            && plan.outcome && typeof plan.outcome.delete_records === 'boolean' && date(plan.outcome.grace_ends_on)
            && text(plan.outcome.term_code) && typeof plan.outcome.counts_gpa === 'boolean'
            && (plan.outcome.delete_records || text(plan.outcome.grade_code) && plan.outcome.grade_code.length > 0)
            && (plan.has_earned_ceus === undefined || typeof plan.has_earned_ceus === 'boolean')
            && (plan.withdrawal_credit == null || Number.isSafeInteger(plan.withdrawal_credit.minor) && plan.withdrawal_credit.minor >= 0
                && plan.withdrawal_credit.minor <= 2000000000 && (plan.withdrawal_credit.minor === 0 || /^[A-Z]{3}$/.test(plan.withdrawal_credit.currency)))
            && (!plan.corequisites || typeof plan.corequisites.blocked === 'boolean' && typeof plan.corequisites.warning === 'boolean'
                && Array.isArray(plan.corequisites.required_sections) && plan.corequisites.required_sections.length <= 1000 && plan.corequisites.required_sections.every(id));
        const options = {
            label: ui.confirmLabel || L.drop_confirm,
            conflict: L.drop_changed,
            read: () => request(ui.reviewPath(student, section), 'POST', {
                student_id: student, section_id: section, enrollment_id: enrollment,
            }),
            valid, blocked: plan => plan.corequisites?.blocked,
            binding: plan => ({ basis: plan.basis ?? 'standard', removed: plan.outcome.delete_records,
                grade: plan.basis === 'audit' ? 'AU/W' : plan.outcome.grade_code }),
            command: plan => Object.fromEntries(['student_id', 'section_id', 'enrollment_id', 'version', 'operation_id', 'revision', 'effective_on'].map(key => [key, plan[key]])),
            submit: command => request(ui.commitPath, 'POST', command),
            receipt: command => request(ui.receiptPath(command.operation_id)),
            authorized: () => ui.authorized(student),
            validReceipt: (receipt, command, reviewed) => receipt && receipt.operation_id === command.operation_id && receipt.student_id === student
                && (receipt.basis ?? 'standard') === reviewed.basis && receipt.academic_records_removed === reviewed.removed
                && (reviewed.removed || receipt.grade_code === reviewed.grade)
                && receipt.section_id === section && receipt.enrollment_id === command.enrollment_id && receipt.effective_on === command.effective_on
                && window.validRegistrationDropCharge(receipt)
                && (receipt.academic_records_removed || text(receipt.grade_code) && receipt.grade_code.length > 0),
            present: plan => [
                node('h3', { class: 'h5' }, `${plan.section_code} · ${plan.outcome.term_code}`),
                node('p', {}, `${plan.given_name} ${plan.family_name} · ${plan.institutional_id}`),
                node('p', {}, D.dates.replace('{effective}', plan.effective_on).replace('{deadline}', plan.outcome.grace_ends_on)),
                node('p', { class: 'alert alert-info' }, window.describeRegistrationDropReview(plan, D)),
                node('p', { class: 'form-text' }, L.drop_effects),
                ...(ui.lookupByReference && !plan.corequisites?.blocked ? [node('section', { 'aria-label': L.drop_reference },
                    node('h3', { class: 'h6' }, L.drop_reference),
                    node('p', { class: 'text-break' }, node('code', {}, plan.operation_id)),
                    node('p', {}, L.receipt_reference_help))] : []),
                ...(plan.has_earned_ceus ? [node('p', { class: 'alert alert-info' }, ui.ceuLabels?.withdrawal_preserves || D.ceu_preserved)] : []),
                ...(plan.tuition_refund ? [window.tuitionRefundNotice(node, plan.tuition_refund, ui.refundLabels, ui.money)] : []),
                ...(plan.withdrawal_credit ? [node('p', { class: 'alert alert-info' }, plan.withdrawal_credit.minor > 0
                    ? (ui.creditLabels?.review || D.credit_review).replace('{amount}', ui.money(plan.withdrawal_credit.minor, plan.withdrawal_credit.currency)) : D.credit_none)] : []),
                ...(plan.corequisites?.warning ? [node('p', { role: 'status', class: plan.corequisites.blocked ? 'alert alert-danger' : 'alert alert-warning' }, plan.corequisites.blocked ? D.blocked : D.warning)] : []),
            ],
            returns: [[L.back, () => { s.dispose(); ui.close?.(); return back?.(); }]],
            done: receipt => ui.done(receipt, back),
        };
        // Dependency handoff remains explicit and shares the reviewed grouped-drop workflow.
        const originalPresent = options.present;
        options.present = plan => [...originalPresent(plan), ...(plan.corequisites?.blocked ? [s.button(L.linked, () => {
            const sections = [...new Set([section, ...plan.corequisites.required_sections])];
            if (sections.length > 10) { s.announce(D.limit, true); return; }
            const rows = sections.map(value => ({ id: value, enrollment_id: value === section
                ? enrollment : plan.corequisites.required_enrollments?.[value] }));
            if (!rows.every(row => id(row.enrollment_id))) return s.deny();
            if (s.beforeLeave()) { s.dispose(); return ui.linked(student, back, rows); }
        })] : [])];
        s.begin(() => s.review(options));
    } };
};

/* Replacement choices and selected credits stay private to this one registration change. */
window.createSectionChange = function (ui) {
    'use strict';
    const { node, request, money } = ui;
    const presenter = window.createRegistrationSchedule({ node });
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
    const integer = value => Number.isSafeInteger(Number(value)) && /^\d+$/.test(String(value));
    const currency = value => typeof value === 'string' && /^[A-Z]{3}$/.test(value);
    const financial = value => value && currency(value.currency) && Number.isSafeInteger(value.credit_minor) && value.credit_minor >= 0
        && (value.new_charge_minor === null || Number.isSafeInteger(value.new_charge_minor) && value.new_charge_minor >= 0)
        && (value.net_change_minor === null || Number.isSafeInteger(value.net_change_minor)) && Array.isArray(value.problems) && value.problems.length <= 100;
    let session = null;
    return async function start({ student, from, enrollment, baseUrl, readReceipt, onComplete, onBack = null }) {
        if (!id(student) || !id(from) || !id(enrollment)) return;
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        const drafts = new Map();
        const L = JSON.parse(document.getElementById('registration-change-labels').textContent);
        session = window.createRegistrationChangeSession({ ...ui, student, clear: () => drafts.clear() }, L.change_title);
        const s = session;
        const selection = { student_id: student, from_section_id: from, from_enrollment_id: enrollment };
        let view = { search: '', after: null, stack: [] };
        const validChoices = (data, source) => data?.student_id === student && data.from_section_id === from
            && data.from_enrollment_id === enrollment && data.search === source.search && data.after === source.after
            && text(data.from_code) && date(data.grace_ends_on)
            && Array.isArray(data.items) && data.items.length <= 20
            && (data.next_after == null || id(data.next_after) && data.next_after !== source.after && !source.stack.includes(data.next_after) && data.items.length > 0)
            && new Set(data.items.map(row => row?.id)).size === data.items.length
            && data.items.every(row => row && id(row.id) && row.id !== from && text(row.code) && integer(row.capacity)
                && integer(row.fee_minor) && currency(row.currency) && (!row.student_selectable_credits || row.credit_policy
                    && ['minimum_milli', 'maximum_milli', 'increment_milli'].every(key => integer(row.credit_policy[key]))
                    && Number(row.credit_policy.increment_milli) > 0 && Number(row.credit_policy.maximum_milli) <= 999999
                    && Number(row.credit_policy.minimum_milli) <= Number(row.credit_policy.maximum_milli) && integer(row.credits_milli)));
        function choose(source = view, focus = false) {
            if (!s.live() || !s.beforeLeave()) return;
            if (source.stack.length >= 50) { s.announce(L.page_limit, true); return; }
            const turn = s.next();
            view = { ...source, stack: [...source.stack] };
            const input = node('input', { id: `section-change-search-${from}`, type: 'search', class: 'form-control', maxlength: 80, value: source.search });
            const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, L.search);
            const form = node('form', { class: 'record-form-section mb-3' }, node('label', { for: input.id, class: 'form-label' }, L.search_label), input, submit);
            form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn)) choose({ search: input.value.trim(), after: null, stack: [] }); });
            const list = node('section', { class: 'd-grid gap-2', 'aria-label': L.choices });
            const retry = s.button(L.retry_choices, read);
            const summary = node('p');
            const paging = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
            retry.hidden = true;
            s.root.replaceChildren(summary, node('p', {}, L.intro), form, s.status, retry, list, paging,
                ...(onBack ? [s.button(L.back, () => { s.dispose(); return onBack(); })] : []));
            let reading = false;
            async function read() {
                if (!s.current(turn) || reading) return;
                reading = true; retry.hidden = true; list.replaceChildren(); paging.replaceChildren(); s.announce(L.choices_loading);
                try {
                    const page = await request(baseUrl + 'choices/', 'POST', { ...selection, search: source.search, after: source.after });
                    if (!s.current(turn)) return;
                    if (!validChoices(page, source)) { s.deny(); return; }
                    summary.textContent = L.current.replace('{section}', page.from_code).replace('{deadline}', page.grace_ends_on);
                    for (const row of page.items) {
                        const credit = window.createRegistrationCreditInput(ui, row, null, () => {});
                        const field = credit?.card.querySelector('input');
                        if (field) {
                            if (drafts.has(row.id)) field.value = drafts.get(row.id);
                            field.addEventListener('input', () => { if (s.current(turn)) drafts.set(row.id, field.value); });
                        }
                        list.append(node('div', { class: 'border rounded p-3' }, node('p', {}, L.choice.replace('{section}', row.code)
                            .replace('{capacity}', row.capacity).replace('{fee}', money(Number(row.fee_minor), row.currency))), credit?.card || null,
                        s.button(L.review_section.replace('{section}', row.code), () => {
                            if (s.current(turn)) return review(row.id, credit?.read() ?? null);
                        })));
                    }
                    if (!page.items.length) list.append(node('p', {}, L.choices_empty));
                    if (source.stack.length) paging.append(s.button(L.previous, () => choose({ ...source, after: source.stack.at(-1), stack: source.stack.slice(0, -1) }, true)));
                    if (page.next_after) paging.append(s.button(L.more, () => choose({ ...source, after: page.next_after, stack: [...source.stack, source.after] }, true)));
                    s.announce('');
                    if (focus) { s.status.textContent = L.choices; s.status.focus({ preventScroll: true }); }
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { retry.hidden = false; s.announce(L.choices_failed, true); }
                } finally { if (s.current(turn)) reading = false; }
            }
            void read();
        }
        const quantity = window.validSectionChangeQuantity;
        const proposed = data => data.target.students[0].credits_milli ?? data.target.section.credits_milli;
        function review(to, creditsMilli) {
            const command = { ...selection, to_section_id: to, credits_milli: creditsMilli };
            return s.review({
                label: L.change_confirm, conflict: L.drop_changed, returns: [[L.choose, () => choose(view, true)]],
                read: () => request(baseUrl + 'review/', 'POST', structuredClone(command)),
                valid: data => data && data.from?.section_id === from && data.from.enrollment_id === enrollment && text(data.from.code)
                    && date(data.from.effective_on) && date(data.from.grace_ends_on) && data.target?.section?.id === to
                    && ['code', 'course_code', 'course_title'].every(key => text(data.target.section[key]))
                    && date(data.target.section.term_starts_on) && date(data.target.section.term_ends_on)
                    && integer(data.target.section.credits_milli) && integer(data.target.section.seats_remaining)
                    && Array.isArray(data.target.students) && data.target.students.length === 1
                    && data.target.students[0]?.id === student && Array.isArray(data.target.students[0].issues)
                    && (data.from.registered_milli === null || quantity(data.from.registered_milli))
                    && quantity(proposed(data)) && (creditsMilli === null || data.target.students[0].credits_milli === creditsMilli)
                    && data.target.students[0].issues.length <= 100 && financial(data.financial) && typeof data.can_confirm === 'boolean'
                    && id(data.operation_id) && /^[a-f0-9]{64}$/.test(data.revision)
                    && typeof data.review_token === 'string' && data.review_token.length > 0 && data.review_token.length <= 20000,
                blocked: data => !data.can_confirm,
                command: data => ({ ...command, operation_id: data.operation_id, revision: data.revision, review_token: data.review_token }),
                binding: data => ({ enrollment: data.from.enrollment_id, from_milli: data.from.registered_milli,
                    to_milli: proposed(data) }),
                submit: proof => request(baseUrl + 'commit/', 'POST', proof),
                checkReceipt: readReceipt ? proof => readReceipt(proof.operation_id) : null,
                checkLabel: L.change_check,
                checkingLabel: L.owner_change_loading,
                checkFailed: L.change_check_uncertain,
                validReceipt: (data, proof, source) => data && data.change_id === proof.operation_id && data.student_id === student
                    && data.from_section_id === from && data.to_section_id === to && data.removed_enrollment_id === source.enrollment && id(data.enrollment_id)
                    && window.validSavedSectionChangeCredits(data, source)
                    && data.removed_enrollment_id !== data.enrollment_id && date(data.effective_on) && data.cash_refund_issued === false
                    && financial(data.financial) && data.financial.new_charge_minor !== null && data.financial.net_change_minor !== null,
                present: data => [
                    node('p', {}, L.change_summary.replace('{from}', data.from.code).replace('{to}', data.target.section.code).replace('{effective}', data.from.effective_on)),
                    node('p', { class: 'fw-semibold' }, (data.from.registered_milli === null
                        ? L.change_credits_unknown : L.change_credits.replace('{from}', data.from.registered_milli / 1000))
                        .replace('{to}', proposed(data) / 1000)),
                    presenter.registration(data.target, money),
                    node('div', { class: 'alert alert-info' },
                        node('p', {}, L.credit.replace('{amount}', money(data.financial.credit_minor, data.financial.currency))),
                        node('p', {}, L.charge.replace('{amount}', data.financial.new_charge_minor === null ? L.unknown : money(data.financial.new_charge_minor, data.financial.currency))),
                        node('p', {}, L.net.replace('{amount}', data.financial.net_change_minor === null ? L.unknown : money(data.financial.net_change_minor, data.financial.currency)))),
                    node('p', {}, L.change_effects),
                    ...(data.can_confirm && readReceipt ? [node('section', { 'aria-label': L.change_reference },
                        node('h3', { class: 'h6' }, L.change_reference),
                        node('p', { class: 'text-break' }, node('code', {}, data.operation_id)),
                        node('p', {}, L.change_reference_help))] : []),
                ], done: onComplete,
            });
        }
        s.begin(() => choose());
    };
};
