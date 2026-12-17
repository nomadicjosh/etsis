/* Exact reviewed drops share recovery; the server retains each academic and financial decision. */
window.createRegistrationDrops = function (ui) {
    'use strict';
    const { node, request, task, open, prefix } = ui;
    const t = ui.labels || JSON.parse(document.getElementById('registration-drop-labels').textContent);
    const R = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
    const credit = value => value && Number.isSafeInteger(value.minor) && value.minor >= 0 && value.minor <= 2000000000
        && (value.minor === 0 || typeof value.currency === 'string' && /^[A-Z]{3}$/.test(value.currency));
    let session = null;
    async function start(student, back, seed = [], recover = false, saved = null) {
        if (!id(student) || seed.length > 10 || seed.some(row => !id(row.id) || !id(row.enrollment_id))) {
            throw new Error(t.limit);
        }
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        const root = open(recover ? ui.recoverTitle || t.saved_find : t.title, student); root.classList.add('registration-drops');
        const parentActive = ui.context?.() || (() => true);
        const seeded = row => ({ ...row, code: t.seed_section, course_code: t.seed_course });
        const selected = new Map(seed.map(row => [row.id, seeded(row)]));
        const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
        let disposed = false, started = false, phase = 'choices', generation = 0, busy = false, reading = false, ready = false, reviewing = false;
        let view = { search: '', after: null, stack: [] }, page = [], failed = null, plan = null, controls = null, receiptPending = false;
        let search, selection, results, review, retry, previous, more, refresh, check, confirmationControl;
        let blockedReview = false, refused = false, releaseProof = null;
        const live = () => !disposed && root.isConnected && parentActive() && window.privateWorkflowActive(root)
            && !root.closest('[hidden], [inert]') && (!ui.active || ui.active(root));
        const current = turn => live() && generation === turn;
        const references = () => Object.fromEntries([...selected].map(([section, row]) => [section, row.enrollment_id]));
        const fingerprint = () => JSON.stringify(Object.entries(references()).sort());
        const pending = () => busy || receiptPending || !!controls?.pending;
        function announce(message, alert = false) { status.textContent = message; status.setAttribute('role', alert ? 'alert' : 'status'); if (alert && live()) status.focus({ preventScroll: true }); }
        function button(label, run, style = 'btn-outline-primary') {
            const control = node('button', { type: 'button', class: `btn ${style} mw-100 text-wrap` }, label);
            control.addEventListener('click', () => {
                if (!live() || !control.isConnected || control.disabled || control.hidden) return;
                Promise.resolve().then(run).catch(() => { if (live()) announce(t.failed, true); });
            }); return control;
        }
        function sync() {
            if (!live()) return;
            root.toggleAttribute('data-private-confirmation-pending', pending());
            if (review) review.disabled = !ready || reviewing || !selected.size || pending();
            if (check) { check.hidden = !receiptPending; check.disabled = busy; }
            if (confirmationControl) confirmationControl.disabled = busy || refused || blockedReview;
        }
        function deny() {
            if (disposed) return;
            generation++; plan = null; failed = null; page = []; selected.clear(); controls = null; receiptPending = busy = false;
            root.removeAttribute('data-private-confirmation-pending'); root.replaceChildren(status); announce(R.denied, true);
            ui.onDenied?.(root); dispose(false);
        }
        function beforeLeave() {
            if (!live()) return true;
            if (pending()) { announce(t.pending, true); return false; }
            return !selected.size || window.confirm(t.leave);
        }
        function leave() { if (beforeLeave()) { dispose(); ui.close?.(); back?.(); } }
        function update() {
            if (!live() || phase !== 'choices') return;
            selection.replaceChildren(...[...selected.values()].map(row => node('div', { class: 'd-flex flex-wrap gap-2 align-items-center mb-2' },
                node('span', { class: 'text-break' }, `${row.course_code} · ${row.code}`), button(t.remove, () => { if (pending()) return; selected.delete(row.id); draw(); }, 'btn-link btn-sm'))));
            if (!reading && !reviewing && !failed && ready) announce(t.count.replace('{count}', selected.size));
            sync();
        }
        function draw() {
            if (!live()) return;
            update(); results.replaceChildren(...page.map(row => {
                const input = node('input', { type: 'checkbox', class: 'form-check-input', id: `drop-course-${row.id}`,
                    checked: selected.has(row.id), disabled: selected.size >= 10 && !selected.has(row.id) });
                input.addEventListener('change', () => {
                    if (!live() || !input.isConnected || pending()) return;
                    if (input.checked && selected.size < 10) selected.set(row.id, row); else selected.delete(row.id);
                    draw(); results.querySelector(`#drop-course-${row.id}`)?.focus({ preventScroll: true });
                });
                return node('div', { class: 'form-check border rounded p-3 mb-2' }, input,
                    node('label', { for: input.id, class: 'form-check-label text-break' }, `${row.course_code} · ${row.course_title} · ${row.code} · ${row.term_code}`));
            }));
            if (!page.length && ready) results.append(node('p', {}, t.empty));
        }
        function validChoices(data, source) {
            const next = data?.next_after;
            return data?.student_id === student && data.search === source.search && data.after === source.after
                && Array.isArray(data.items) && data.items.length <= 20
                && (next === null || data.items.length === 20 && next === data.items.at(-1)?.enrollment_id)
                && new Set(data.items.map(row => row?.id)).size === data.items.length
                && new Set(data.items.map(row => row?.enrollment_id)).size === data.items.length
                && data.items.every((row, index) => row && id(row.id) && id(row.enrollment_id)
                    && (index ? row.enrollment_id < data.items[index - 1].enrollment_id
                        : !source.after || row.enrollment_id < source.after)
                    && ['code', 'course_code', 'course_title', 'term_code'].every(key => text(row[key])));
        }
        async function readChoices(source, turn) {
            if (!current(turn) || phase !== 'choices' || reading || pending()) return;
            reading = true; ready = false; failed = null; retry.hidden = true; previous.disabled = more.disabled = true; announce(t.loading); sync();
            try {
                const data = await request(prefix + 'choices/', 'POST', { student_id: student, search: source.search, ...(source.after ? { after: source.after } : {}) });
                if (!current(turn) || phase !== 'choices') return;
                if (!validChoices(data, source)) { deny(); return; }
                page = data.items; view = source; ready = true;
                let changed = false;
                for (const row of page) {
                    const previousChoice = selected.get(row.id);
                    if (!previousChoice) continue;
                    if (previousChoice.enrollment_id === row.enrollment_id) selected.set(row.id, row);
                    else {
                        selected.delete(row.id);
                        changed = true;
                    }
                }
                previous.hidden = !source.stack.length; more.hidden = !data.next_after; more.dataset.after = data.next_after || '';
                draw();
                announce(changed ? t.replaced : t.count.replace('{count}', selected.size), changed);
            } catch (error) {
                if (!current(turn)) return;
                if ([401, 403, 404].includes(error.status)) deny(); else { failed = source; retry.hidden = false; announce(t.failed, true); }
            } finally { if (current(turn)) { reading = false; previous.disabled = more.disabled = false; sync(); } }
        }
        function choose(source = view) {
            if (!live() || pending()) return;
            if (source.stack.length >= 50) { announce(t.page_limit, true); return; }
            view = { ...source, stack: [...source.stack] };
            releaseProof?.(); releaseProof = null;
            const turn = ++generation; phase = 'choices'; plan = null; controls = null; confirmationControl = null; failed = null; ready = false; reading = reviewing = false; page = [];
            blockedReview = refused = false;
            search = node('input', { type: 'search', id: 'drop-plan-search', maxlength: 80, class: 'form-control', value: source.search });
            const form = node('form', { class: 'mb-3' }, node('label', { for: search.id, class: 'form-label' }, t.search_label), search,
                node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, t.search));
            form.addEventListener('submit', event => { event.preventDefault(); if (live() && !pending()) choose({ search: search.value.trim(), after: null, stack: [] }); });
            selection = node('section', { class: 'mb-3', 'aria-label': t.selection }); results = node('div');
            review = button(t.review, reviewSelection, 'btn-primary'); refresh = button(t.refresh, () => choose(view));
            retry = button(t.retry_read, () => { if (failed) return readChoices(failed, generation); }); retry.hidden = true;
            previous = button(t.previous, () => choose({ ...view, after: view.stack.at(-1), stack: view.stack.slice(0, -1) }));
            more = button(t.more, () => choose({ ...view, after: more.dataset.after, stack: [...view.stack, view.after] }));
            previous.hidden = more.hidden = true;
            root.replaceChildren(node('p', {}, t.intro), form, selection, status, retry, results,
                node('div', { class: 'd-flex flex-wrap gap-2' }, review, refresh, button(t.back, leave), previous, more));
            update(); void readChoices({ ...source, stack: [...source.stack] }, turn);
        }
        function validPlan(data, submitted) {
            return data && data.student_id === student && id(data.operation_id) && /^[a-f0-9]{64}$/.test(data.revision)
                && typeof data.review_token === 'string' && data.review_token.length > 0 && data.review_token.length <= 20000
                && data.student && ['given_name', 'family_name', 'institutional_id'].every(key => text(data.student[key]))
                && Array.isArray(data.courses) && data.courses.length === selected.size && data.courses.length <= 10
                && data.courses.every(row => row && id(row.section_id) && text(row.section_code) && selected.has(row.section_id)
                    && row.enrollment_id === selected.get(row.section_id).enrollment_id && date(row.effective_on)
                    && ['standard', 'audit'].includes(row.basis ?? 'standard')
                    && row.outcome && typeof row.outcome.delete_records === 'boolean' && text(row.outcome.term_code) && date(row.outcome.grace_ends_on)
                    && (row.outcome.grade_code === null || text(row.outcome.grade_code)) && typeof row.outcome.counts_gpa === 'boolean'
                    && (row.outcome.delete_records || text(row.outcome.grade_code) && row.outcome.grade_code.length > 0)
                    && (row.withdrawal_credit == null || credit(row.withdrawal_credit))
                    && (row.has_earned_ceus === undefined || typeof row.has_earned_ceus === 'boolean')
                    && (!row.corequisites || Array.isArray(row.corequisites.required_sections) && row.corequisites.required_sections.length <= 1000 && row.corequisites.required_sections.every(id)))
                && new Set(data.courses.map(row => row.section_id)).size === data.courses.length && fingerprint() === submitted;
        }
        async function reviewSelection() {
            if (!live() || !ready || reviewing || pending() || !selected.size) return;
            const turn = generation, submitted = fingerprint(); reviewing = true; announce(t.reviewing); sync();
            try {
                const data = await request(prefix + 'review/', 'POST', {
                    student_id: student, section_ids: [...selected.keys()], enrollment_ids: references(),
                });
                if (!current(turn)) return;
                if (fingerprint() !== submitted) { announce(t.changed, true); return; }
                if (!validPlan(data, submitted)) { deny(); return; }
                try { confirm(data); } catch { if (live()) deny(); }
            } catch (error) {
                if (!current(turn)) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else if ([400, 409, 410, 422].includes(error.status)) { ready = false; announce(t.fresh, true); }
                else announce(t.review_failed, true);
            } finally { if (current(turn)) { reviewing = false; sync(); } }
        }
        const validReceipt = (data, operation, sections = null) =>
            window.validRegistrationDropPlanReceipt(data, student, operation, sections);
        function findReceipt() {
            const turn = ++generation;
            const field = node('input', { id: 'grouped-drop-reference', class: 'form-control',
                maxlength: 26, required: true, autocomplete: 'off', spellcheck: 'false' });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t.check);
            const form = node('form', { class: 'my-2' },
                node('label', { for: field.id, class: 'form-label' }, t.saved_reference), field, submit);
            root.replaceChildren(status, form, button(t.return, leave));
            field.focus({ preventScroll: true });
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!current(turn) || submit.disabled) return;
                const reference = field.value.trim().toUpperCase();
                if (!id(reference)) { announce(t.saved_invalid_reference, true); return; }
                field.value = reference;
                submit.disabled = field.disabled = true;
                announce(t.checking);
                try {
                    const data = await request(ui.recoverPath ? ui.recoverPath(student, reference) : prefix + `receipts/${reference}/`);
                    if (!current(turn)) return;
                    if (!validReceipt(data, reference)) { deny(); return; }
                    receipt(data);
                } catch (error) {
                    if (!current(turn)) return;
                    if ([401, 403].includes(error.status)) deny();
                    else announce(error.status === 404 ? t.saved_missing : t.saved_read_failed, true);
                } finally { submit.disabled = field.disabled = false; }
            });
        }
        function receipt(data) {
            if (!live()) return;
            const reviewed = references();
            const labels = new Map(data.drops.map((row, index) => [row.section_id,
                t.saved_section_number.replace('{number}', index + 1)]));
            for (const course of plan?.courses ?? []) labels.set(course.section_id, course.section_code);
            phase = 'done'; receiptPending = busy = false; controls = null; selected.clear(); plan = null;
            releaseProof?.(); releaseProof = null; confirmationControl = check = refresh = null;
            root.removeAttribute('data-private-confirmation-pending');
            function showReceipt(focusSection = null) {
                const turn = ++generation;
                let restore = status;
                const rows = ui.readDrop && ui.dropChargeEvidence ? data.drops.map(row => {
                    const label = ui.enrollmentOutcome ? t.view_enrollment : t.view_drop_charge;
                    const action = button(label.replace('{section}', labels.get(row.section_id)), () => {
                        if (current(turn)) showEnrollment(row);
                    });
                    if (row.section_id === focusSection) restore = action;
                    return node('li', { class: 'mb-2' }, action);
                }) : [];
                root.replaceChildren(node('h3', { class: 'h5' }, t.done), status,
                    node('p', {}, t.reference, node('code', {}, data.drop_plan_id)),
                    ...(rows.length ? [node('ul', {}, ...rows)] : []), button(saved?.returnLabel ?? t.return, leave, 'btn-primary'));
                announce(t.result.replace('{removed}', data.removed).replace('{withdrawn}', data.withdrawn));
                restore.focus({ preventScroll: true });
            }
            function showEnrollment(row) {
                const turn = ++generation, host = node('div');
                const retry = button(t.retry_enrollment, read);
                const backToReceipt = button(t.back_to_receipt, () => {
                    if (current(turn)) showReceipt(row.section_id);
                });
                let loading = false;
                root.replaceChildren(host, backToReceipt);
                async function read() {
                    if (!current(turn) || loading) return;
                    loading = true; host.replaceChildren(status); announce(t.reading_enrollment);
                    status.focus({ preventScroll: true });
                    try {
                        const child = await ui.readDrop(row.operation_id);
                        if (!current(turn)) return;
                        if (child?.operation_id !== row.operation_id || child.student_id !== student
                            || child.section_id !== row.section_id || !id(child.enrollment_id)
                            || (reviewed[row.section_id] && child.enrollment_id !== reviewed[row.section_id])
                            || child.enrollment_id !== child.enrollment_id.toUpperCase()
                            || !window.validRegistrationDropCharge(child)) {
                            deny(); return;
                        }
                        if (!ui.enrollmentOutcome) {
                            const retainFocus = document.activeElement === status;
                            const heading = node('h3', { class: 'h5 text-break', tabindex: '-1' }, labels.get(row.section_id));
                            const openHistory = ui.openDropHistory ? button(ui.dropHistoryLabel, () => {
                                if (!current(turn)) return;
                                const historyTurn = ++generation, historyHost = node('div');
                                root.replaceChildren(historyHost);
                                return ui.openDropHistory(student, child.enrollment_id, () => {
                                    if (current(historyTurn)) showReceipt(row.section_id);
                                }, {
                                    host: historyHost, active: () => current(historyTurn), denied: deny,
                                    backLabel: t.back_to_receipt,
                                });
                            }) : null;
                            host.replaceChildren(heading, ui.dropChargeEvidence(child), ...(openHistory ? [openHistory] : []));
                            if (retainFocus) heading.focus();
                            return;
                        }
                        await ui.enrollmentOutcome(host, { student_id: student, enrollment_id: child.enrollment_id },
                            { navigation: false, focus: document.activeElement === status, active: () => current(turn),
                                originalDecision: () => ui.dropChargeEvidence(child) });
                    } catch (error) {
                        if (!current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) deny();
                        else { host.append(retry); announce(t.enrollment_read_failed, true); }
                    } finally { loading = false; }
                }
                void read();
            }
            showReceipt();
        }
        function confirm(data) {
            if (!live()) return;
            const turn = ++generation; phase = 'review'; plan = data; review = null;
            let command = structuredClone({ student_id: student, section_ids: data.courses.map(row => row.section_id),
                operation_id: data.operation_id, revision: data.revision, review_token: data.review_token });
            releaseProof = () => { command = null; };
            const blocked = data.courses.some(row => row.corequisites?.blocked), required = [...new Set(data.courses.flatMap(row => row.corequisites?.required_sections || []))];
            blockedReview = blocked; refused = false;
            const revise = button(t.change, () => { if (!pending()) choose(view); });
            refresh = button(t.refresh, () => { if (!pending()) choose(view); });
            const include = button(t.include, () => {
                if (pending()) return;
                const linked = new Map();
                for (const row of data.courses) {
                    for (const section of row.corequisites?.required_sections || []) {
                        const enrollment = row.corequisites.required_enrollments?.[section];
                        if (!id(enrollment) || (linked.has(section) && linked.get(section) !== enrollment)) return deny();
                        linked.set(section, enrollment);
                    }
                }
                for (const [section, enrollment] of linked) {
                    if (!selected.has(section)) selected.set(section, seeded({ id: section, enrollment_id: enrollment }));
                }
                choose(view);
            }, 'btn-primary');
            include.disabled = new Set([...selected.keys(), ...required]).size > 10;
            const creditNotice = summary => node('p', { class: 'alert alert-info' }, summary.minor > 0
                ? (ui.creditLabels?.review || t.credit_review).replace('{amount}', ui.money(summary.minor, summary.currency)) : (ui.creditLabels?.none || t.credit_none));
            const preview = node('div');
            check = button(t.check, async () => {
                if (!current(turn) || busy || !receiptPending) return;
                busy = true; announce(t.checking); sync();
                try {
                    const saved = await request(prefix + `receipts/${command.operation_id}/`);
                    if (!current(turn)) return;
                    if (!validReceipt(saved, command.operation_id, command.section_ids)) { deny(); return; } receipt(saved);
                } catch (error) {
                    if (!current(turn)) return;
                    if ([401, 403].includes(error.status)) deny();
                    else if (error.status === 404) {
                        try { const access = await request(prefix + 'choices/', 'POST', { student_id: student, search: '', after: null });
                            if (current(turn)) { if (!validChoices(access, { search: '', after: null })) deny(); else announce(t.check_failed, true); }
                        } catch (failure) { if (current(turn)) { if ([401, 403, 404].includes(failure.status)) deny(); else announce(t.check_failed, true); } }
                    } else announce(t.check_failed, true);
                } finally { if (current(turn)) { busy = false; sync(); } }
            }); check.hidden = true;
            root.replaceChildren(node('h3', { class: 'h5' }, t.preview), status);
            if (data.student) root.append(node('p', {}, `${data.student.given_name} ${data.student.family_name} · ${data.student.institutional_id}`));
            root.append(node('p', { class: 'alert alert-info' }, t.all_or_none));
            if (data.courses.some(row => row.corequisites?.warning)) root.append(node('div', { role: 'status', class: blocked ? 'alert alert-danger' : 'alert alert-warning' },
                node('p', {}, blocked ? t.blocked : t.warning), ...(blocked ? [include, ...(include.disabled ? [node('p', {}, t.linked_limit)] : [])] : [])));
            for (const row of data.courses) root.append(node('section', { class: 'border rounded p-3 mb-3', 'aria-label': row.section_code },
                node('h3', { class: 'h5' }, `${row.section_code} · ${row.outcome.term_code}`),
                node('p', {}, t.dates.replace('{effective}', row.effective_on).replace('{deadline}', row.outcome.grace_ends_on)),
                node('p', {}, window.describeRegistrationDropReview(row, t)),
                ...(row.tuition_refund ? [window.tuitionRefundNotice(node, row.tuition_refund, ui.refundLabels, ui.money)] : []),
                ...(row.withdrawal_credit ? [creditNotice(row.withdrawal_credit)] : []),
                ...(row.has_earned_ceus ? [node('p', { class: 'alert alert-info' }, ui.ceuLabels?.withdrawal_preserves || t.ceu_preserved)] : [])));
            if (!blocked && ui.recoverByReference) root.append(node('section', { 'aria-label': t.saved_reference },
                node('h3', { class: 'h6' }, t.saved_reference),
                node('p', { class: 'text-break' }, node('code', {}, data.operation_id)), node('p', {}, t.saved_reference_help)));
            root.append(node('p', { class: 'form-text' }, t.expiry), revise, refresh, check, preview);
            controls = window.createPrivateDecisionControls({ node, task, root, status, onDenied: deny });
            const confirmation = controls.mount(preview, { label: t.confirm, revise: [revise, refresh, include], beforeConfirm: () => current(turn) && !blocked && !busy,
                commit: async () => {
                    if (!current(turn)) return null;
                    busy = true; receiptPending = true; sync();
                    try {
                        const accepted = await controls.guard(() => request(prefix + 'commit/', 'POST', structuredClone(command)));
                        if (!current(turn)) return null;
                        if (!validReceipt(accepted, command.operation_id, command.section_ids)) { deny(); return null; }
                        try {
                            const saved = await request(prefix + `receipts/${command.operation_id}/`);
                            if (!current(turn)) return null;
                            if (!validReceipt(saved, command.operation_id, command.section_ids)) { deny(); return null; }
                            return saved;
                        } catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                    } catch (error) {
                        if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) { receiptPending = false; refused = true; }
                        throw error;
                    } finally { busy = false; if (current(turn)) sync(); }
                }, saved: saved => { if (saved && current(turn)) receipt(saved); },
            });
            confirmationControl = confirmation;
            confirmation.disabled = blocked; announce(''); confirmation.focus({ preventScroll: true }); sync();
        }
        const surface = root.closest('dialog, #record-drawer, .modal');
        const leaving = event => { if (live() && !beforeLeave()) event.preventDefault(); };
        const navigating = event => { if (live() && event.target.closest?.('a[href]') && !beforeLeave()) { event.preventDefault(); event.stopImmediatePropagation(); } };
        const unloading = event => { if (live() && (pending() || selected.size)) { event.preventDefault(); event.returnValue = ''; } };
        function dispose(clear = true) {
            if (disposed) return;
            disposed = true; generation++; selected.clear(); page = []; plan = failed = controls = null; busy = receiptPending = false;
            if (search) search.value = '';
            view = { search: '', after: null, stack: [] };
            releaseProof?.(); releaseProof = null;
            search = selection = results = review = retry = previous = more = refresh = check = confirmationControl = null;
            root.removeAttribute('data-private-confirmation-pending'); if (clear) root.replaceChildren(); observer.disconnect();
            surface?.removeEventListener('hide.bs.modal', leaving); surface?.removeEventListener('hide.bs.offcanvas', leaving);
            surface?.removeEventListener('shown.bs.modal', begin); surface?.removeEventListener('shown.bs.offcanvas', begin);
            document.removeEventListener('click', navigating, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exited);
        }
        const exited = () => dispose();
        const observer = new MutationObserver(() => { if (started && !live()) dispose(); });
        function begin() {
            if (started || !live()) return;
            started = true;
            if (saved) {
                if (!validReceipt(saved.data, saved.data.drop_plan_id)) return deny();
                receipt(saved.data);
            } else if (recover) findReceipt();
            else choose();
        }
        session = { beforeLeave, dispose };
        surface?.addEventListener('hide.bs.modal', leaving); surface?.addEventListener('hide.bs.offcanvas', leaving);
        surface?.addEventListener('shown.bs.modal', begin); surface?.addEventListener('shown.bs.offcanvas', begin);
        document.addEventListener('click', navigating, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exited);
        observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert', 'open'] });
        if (!surface || surface.tagName === 'DIALOG' || surface.classList.contains('show') && !surface.classList.contains('showing')) requestAnimationFrame(begin);
    }
    return {
        start,
        recover: (student, back) => start(student, back, [], true),
        showSaved: (data, back, returnLabel) => start(data.student_id, back, [], true, { data, returnLabel }),
    };
};

window.validRegistrationDropPlanReceipt = function (data, student, operation, sectionIds = null) {
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    return id(student) && id(operation) && data && data.drop_plan_id === operation && data.student_id === student
        && Number.isInteger(data.removed) && data.removed >= 0 && Number.isInteger(data.withdrawn) && data.withdrawn >= 0
        && Array.isArray(data.drops) && data.drops.length >= 1 && data.drops.length <= 10
        && data.removed + data.withdrawn === data.drops.length
        && (sectionIds === null || sectionIds.length === data.drops.length)
        && new Set(data.drops.map(row => row?.section_id)).size === data.drops.length
        && new Set(data.drops.map(row => row?.operation_id)).size === data.drops.length
        && data.drops.every(row => row && id(row.section_id) && id(row.operation_id)
            && (sectionIds === null || sectionIds.includes(row.section_id)));
};
