/* Shared retained-answer review and requested corrections. Private state stays in this page only. */
(() => {
    'use strict';
    const t = JSON.parse(document.getElementById('application-revision-labels').textContent);
    let sequence = 0;
    window.createApplicationRevisions = ({ node, request, task, notify }) => ({
        mount(container, application, { staff = false, canAmend = false, initiallyOpen = false, initialRecord = null, submissionId = null, onReadDenied = null,
            beforeChange = () => true, onSubmitted = async () => {} } = {}) {
            const submission = initialRecord?.submission_id ?? submissionId;
            const live = () => window.privateWorkflowActive(container);
            const recovery = window.createPrivateWorkflowAction({ root: container });
            const base = `${staff ? '/sis' : '/portal/api'}/applications/${application}/answers/`;
            const regionId = `answer-revisions-${++sequence}`;
            const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text', tabindex: '-1' });
            const panel = node('div', { id: regionId, hidden: !initiallyOpen });
            let busy = false, dirty = false, generation = 0, denied = false, needsRefresh = false, rejected = null;
            let checkSaved = null, reopenCorrections = '';
            let openingInitial = initiallyOpen && !initialRecord;
            const alive = ticket => !denied && live() && ticket === generation;
            const leave = (checking = false) => {
                if (busy) return false;
                if (recovery.pending) {
                    status.textContent = recovery.labels.uncertain;
                    status.focus();
                    return false;
                }
                return checking || !dirty || window.confirm(t.leave);
            };
            function sync() {
                if (!live() || denied) return;
                container.querySelectorAll('button').forEach(control => {
                    control.disabled = busy || control === rejected || (needsRefresh && panel.contains(control));
                });
                if (needsRefresh) panel.querySelectorAll('input, textarea, select').forEach(control => { control.disabled = true; });
                recovery.sync();
                if (checkSaved?.isConnected && !checkSaved.hidden && !busy && !needsRefresh) checkSaved.disabled = false;
            }
            function failure(error) {
                if (![401, 403, 404].includes(error.status)) return false;
                recovery.reset(); denied = true; generation++; busy = false; dirty = false; needsRefresh = false; rejected = null;
                panel.replaceChildren(); open.disabled = true;
                status.textContent = window.admissionChangeLabels.answers_denied; status.focus();
                return true;
            }
            const button = (label, action, primary = false) => {
                const b = node('button', { type: 'button', class: `btn ${primary ? 'btn-primary' : 'btn-outline-secondary'}` }, label);
                b.addEventListener('click', () => { if (!busy) task(action); }); return b;
            };
            const open = button(t.open, async () => {
                if (!leave() || !beforeChange()) return;
                panel.hidden = false; open.setAttribute('aria-expanded', 'true'); await load();
            });
            open.setAttribute('aria-controls', regionId); open.setAttribute('aria-expanded', String(initiallyOpen));
            container.append(open, status, panel);
            async function lookup(reference) {
                const { receipt } = await request(base + 'receipt/', 'POST', { reference });
                if (receipt?.application_id !== application || receipt.reference !== reference
                    || !['requested', 'cancelled', 'submitted'].includes(receipt.status)
                    || (!staff && receipt.status !== 'submitted') || !Number.isFinite(Date.parse(receipt.at))) return null;
                return receipt;
            }
            function receiptFinder() {
                const input = node('input', { class: 'form-control', type: 'text', autocomplete: 'off',
                    maxlength: 53, required: true, pattern: '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}[.][0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}' });
                const submit = node('button', { type: 'submit', class: 'btn btn-outline-secondary' }, t.find);
                const result = node('p', { role: 'status', tabindex: '-1', class: 'text-break' });
                const form = node('form', {}, node('label', { class: 'form-label' }, t.reference, input), submit, result);
                const details = node('details', { class: 'mt-3' }, node('summary', {}, t.find));
                let serial = 0;
                input.addEventListener('input', () => { serial++; result.textContent = ''; });
                details.addEventListener('toggle', () => {
                    if (details.open) {
                        details.append(form);
                        return;
                    }
                    form.remove();
                    serial++; result.textContent = ''; input.value = '';
                });
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (!live() || busy || denied || submit.disabled) return;
                    const current = ++serial, ticket = generation, reference = input.value.trim().toUpperCase();
                    const active = () => alive(ticket) && details.open && details.isConnected && current === serial;
                    busy = true; sync(); result.textContent = t.checking;
                    task(async () => {
                        try {
                            const receipt = await lookup(reference);
                            if (!active()) return;
                            result.textContent = receipt
                                ? t[receipt.status + '_receipt'] + ' · ' + new Date(receipt.at).toLocaleString() + ' · ' + reference
                                : t.missing;
                            result.focus();
                        } catch (error) {
                            if (!alive(ticket) || failure(error) || !active()) return;
                            result.textContent = t.missing; result.focus();
                        } finally {
                            if (alive(ticket)) { busy = false; sync(); }
                        }
                    });
                });
                return details;
            }
            async function load(query = '') {
                if (denied || !live()) return false;
                const ticket = ++generation; busy = true; sync(); status.textContent = t.loading;
                try {
                    const data = await request(`${base}${query}`);
                    if (!alive(ticket)) return false;
                    if (submission && (data.application_id !== application || data.submission_id !== submission)) {
                        failure({ status: 403 });
                        onReadDenied?.();
                        return false;
                    }
                    dirty = false; needsRefresh = false; rejected = null; render(data, query); status.textContent = ''; return true;
                } catch (error) {
                    if (!alive(ticket)) return false;
                    if (failure(error)) { onReadDenied?.(); return false; }
                    status.textContent = needsRefresh ? t.accepted_reload : t.load_failed; status.focus(); return false;
                } finally { if (alive(ticket)) { busy = false; sync(); } }
            }
            function render(data, query) {
                panel.replaceChildren(node('h3', { class: 'h5 mt-3' }, data.form.name),
                    node('p', { class: 'form-text' }, data.submitted_term_code
                        ? t.retained_form.replace('{term}', data.submitted_term_code) : t.unknown_submission));
                const selectorId = `answer-version-${++sequence}`;
                const selector = node('select', { id: selectorId, class: 'form-select mb-3' },
                    node('option', { value: '', selected: query === '' }, t.current),
                    node('option', { value: '?original=1', selected: query === '?original=1' }, t.original),
                    ...(data.versions || []).map((version, index) => node('option', { value: `?revision_id=${encodeURIComponent(version.id)}`,
                        selected: query === `?revision_id=${encodeURIComponent(version.id)}` },
                    t.revision.replace('{number}', String(index + 1)).replace('{date}', version.submitted_at))));
                selector.addEventListener('change', () => { if (leave() && beforeChange()) task(() => load(selector.value)); else selector.value = query; });
                panel.append(node('label', { for: selectorId, class: 'form-label' }, t.version), selector,
                    window.createApplicationAnswerReview({ fields: data.form.fields, layout: data.form.layout || [], answers: data.answers }));
                if (data.request) panel.append(node('div', { class: 'alert alert-info mt-3' },
                    node('h4', { class: 'h6' }, t.corrections),
                    node('p', { class: 'private-text text-break mb-0', style: 'white-space: pre-wrap' }, data.request.instructions)));
                if (data.request_blocked) panel.append(node('p', { class: 'alert alert-info' }, t.blocked));
                const editor = node('div'), actions = node('div', { class: 'd-flex flex-wrap gap-2 mt-3' });
                panel.append(actions, editor);
                if (!staff || canAmend) panel.append(receiptFinder());
                if (query === '' && data.can_revise && (!staff || canAmend)) actions.append(button(t.revise, () => edit('submit'), true));
                if (staff && canAmend && data.can_request && query === '') actions.append(button(t.request, () => edit('request')));
                if (staff && canAmend && data.request_pending && query === '') actions.append(button(t.close, () => edit('cancel')));
                if (!data.can_revise && data.application_status === 'submitted' && !data.request && query === '') panel.append(
                    node('p', { class: 'form-text' }, data.withdrawal_pending ? t.pending_withdrawal : data.revision_limit_reached ? t.limit : t.staff_required));
                if (query === '' && window.createApplicationAnswerCorrections) {
                    const corrections = node('section', { class: 'mt-3' });
                    panel.append(corrections);
                    const announce = reopenCorrections; reopenCorrections = '';
                    window.createApplicationAnswerCorrections({ node, request, task, notify }).mount(corrections, application, {
                        staff, initiallyOpen: Boolean(announce), announce,
                        onChanged: async message => { if (live() && !dirty) { reopenCorrections = message; await load(); } },
                    });
                }
                function edit(action) {
                    if (!leave() || !beforeChange()) return;
                    dirty = false; rejected = null; const ticket = ++generation; editor.replaceChildren();
                    const instance = action === 'submit' ? window.createApplicationForm({ fields: data.form.fields, layout: data.form.layout || [] }) : null;
                    if (instance) instance.fill(data.answers);
                    const form = instance?.form || node('form'), preview = node('div', { class: 'mt-3' });
                    const identity = `answer-reason-${++sequence}`;
                    const reason = node('textarea', { id: identity, rows: 3, maxlength: 2000, required: true, class: 'form-control mb-3' });
                    form.append(node('label', { for: identity, class: 'form-label' }, action === 'request' ? t.instructions : t.reason), reason,
                        node('p', { class: 'form-text' }, action === 'submit' ? t.submit_help : action === 'request' ? t.request_help : t.close_help),
                        node('button', { type: 'submit', class: 'btn btn-primary' }, t.review));
                    form.addEventListener('input', () => { dirty = true; });
                    form.addEventListener('change', () => { dirty = true; });
                    editor.append(form, preview);
                    const intent = () => action === 'request' ? { instructions: reason.value }
                        : { reason: reason.value, ...(instance ? { answers: instance.answers() } : {}) };
                    form.addEventListener('submit', event => {
                        event.preventDefault();
                        if (busy || form.hidden || !form.reportValidity() || (instance && !instance.reportValidity())) return;
                        dirty = true; busy = true; sync(); status.textContent = t.reviewing;
                        const submitted = intent();
                        task(async () => {
                            try {
                                const review = await request(`${base}review/`, 'POST', { action, ...submitted });
                                if (!alive(ticket)) return;
                                if (JSON.stringify(submitted) !== JSON.stringify(intent())) { status.textContent = t.changed; status.focus(); return; }
                                form.hidden = true; preview.replaceChildren(node('h4', { class: 'h6', tabindex: '-1' }, t.before_confirm));
                                if (review.answers) preview.append(window.createApplicationAnswerReview({ fields: data.form.fields,
                                    layout: data.form.layout || [], answers: review.answers }));
                                preview.append(node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' },
                                    action === 'request' ? review.instructions : review.reason));
                                if (review.reference) preview.append(node('p', { class: 'text-break' }, t.reference + ' · ',
                                    node('code', { class: 'text-body' }, review.reference), ' ', t.reference_help));
                                const revise = button(t.edit, () => { rejected = null; preview.replaceChildren(); form.hidden = false; reason.focus(); });
                                const confirm = button(action === 'submit' ? t.resubmit : action === 'request' ? t.send : t.close,
                                    () => finish(false), true);
                                const check = button(t.check, () => finish(true));
                                check.hidden = true; checkSaved = check;
                                async function finish(checking) {
                                    if (!alive(ticket)) return;
                                    busy = true; sync(); status.textContent = checking ? t.checking : t.saving;
                                    let accepted = false;
                                    try {
                                        const result = checking ? await lookup(review.reference) : await recovery.submit({ review_token: review.review_token },
                                            original => request(`${base}commit/`, 'POST', original), confirm);
                                        if (!alive(ticket)) return;
                                        if (checking && result?.status !== ({ request: 'requested', submit: 'submitted', cancel: 'cancelled' })[action]) {
                                            status.textContent = t.missing; status.focus(); return;
                                        }
                                        recovery.reset(); check.hidden = true;
                                        accepted = true; dirty = false; needsRefresh = true;
                                        notify(action === 'submit' ? t.submitted : t.request_updated);
                                        if (action === 'submit') await onSubmitted(result);
                                        if (alive(ticket) && await load() && review.reference && live()) {
                                            status.classList.add('text-break');
                                            status.textContent = t[result.status + '_receipt'] + ' · ' + review.reference;
                                            status.focus();
                                        }
                                    } catch (error) {
                                        if (!alive(ticket) || failure(error)) return;
                                        if (accepted) status.textContent = t.accepted_reload;
                                        else if (checking) status.textContent = t.missing;
                                        else if ([400, 409, 410, 422].includes(error.status)) { check.hidden = true; rejected = confirm; status.textContent = t.definite; }
                                        else {
                                            check.hidden = !review.reference;
                                            status.textContent = error.message;
                                        }
                                        status.focus();
                                    } finally { if (!denied && live()) { busy = false; sync(); } }
                                }
                                preview.append(node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, check, revise));
                                status.textContent = t.ready; confirm.focus();
                            } catch (error) {
                                if (!alive(ticket) || failure(error)) return;
                                form.hidden = false; status.textContent = t.review_failed; status.focus(); instance?.showErrors(error.fields);
                            } finally { if (alive(ticket)) { busy = false; sync(); } }
                        });
                    });
                    reason.focus();
                }
            }
            if (initiallyOpen && initialRecord) {
                render(initialRecord, '');
                initialRecord = null;
            } else if (initiallyOpen) task(async () => {
                try { await load(); }
                finally { openingInitial = false; }
            });
            return { beforeLeave: leave, beforeSiblingRead: () => openingInitial || leave(),
                focus: () => (denied ? status : open).focus() };
        },
    });
})();
