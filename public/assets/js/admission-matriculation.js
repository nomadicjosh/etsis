/* Initial student creation and its retained record share private, source-bound recovery. */
window.createAdmissionMatriculation = function (ui) {
    'use strict';
    const { node, request, task, notify, openDrawer, buildForm, formData, labels: L, onReturn, onComplete } = ui;
    const recovery = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    const active = element => window.privateWorkflowActive(element);
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const label = value => typeof value === 'string' && value.length > 0;
    const receiptFields = ['application_id', 'student_id', 'assignment_id', 'program_id', 'entry_term_id'];
    const validReceipt = record => receiptFields.every(key => reference(record?.[key]))
        && typeof record.effective_at === 'string' && Number.isFinite(Date.parse(record.effective_at));
    const validSource = source => ['program_code', 'program_title', 'entry_term_code'].every(key => label(source?.[key]));
    const text = (key, values = {}) => L[key].replace(/\{([a-z_]+)\}/g, (_, name) => String(values[name] ?? ''));
    const button = (label, run, style = 'btn-outline-primary') => {
        const control = node('button', { type: 'button', class: `btn ${style} mw-100 text-wrap` }, label);
        control.addEventListener('click', () => { if (active(control) && !control.disabled) task(run); }); return control;
    };
    function protect(root, leave, pending = () => false) {
        const drawer = root.closest('.offcanvas');
        const cleanup = () => {
            drawer?.removeEventListener('hide.bs.offcanvas', hiding); document.removeEventListener('click', navigating, true);
            window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exiting); observer.disconnect();
        };
        const hiding = event => { if (!root.isConnected) { cleanup(); return; } if (!leave()) event.preventDefault(); };
        const navigating = event => {
            if (active(root) && pending() && event.target.closest?.('a[href]')) { event.preventDefault(); event.stopImmediatePropagation(); }
        };
        const unloading = event => { if (active(root) && pending()) { event.preventDefault(); event.returnValue = ''; } };
        const exiting = () => { root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending'); root.remove(); cleanup(); };
        const observer = new MutationObserver(() => { if (!root.isConnected) cleanup(); });
        observer.observe(document.body, { childList: true, subtree: true });
        drawer?.addEventListener('hide.bs.offcanvas', hiding); document.addEventListener('click', navigating, true);
        window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exiting);
    }
    function decisions(root, denied = () => {}) {
        return window.createAcademicDecisionControls({ node, task: run => active(root) && task(run), active,
            labels: { decision_denied: L.denied, decision_saving: recovery.confirmation_saving,
                decision_changed: L.changed, decision_uncertain: recovery.uncertain, decision_retry: recovery.retry },
            onDenied: () => { root.removeAttribute('data-private-confirmation-pending'); denied(); },
        });
    }
    function validCurrent(data, application, person) {
        return data?.application?.id?.value === application && data.person?.id?.value === person
            && reference(data.application.programId?.value) && reference(data.application.entryTermId?.value)
            && Number.isSafeInteger(data.application.version) && data.application.version >= 0
            && ['submitted', 'accepted', 'rejected', 'withdrawn', 'matriculated'].includes(data.application.status);
    }
    async function open(application, person, preset = {}) {
        const body = openDrawer(L.title, L.context), content = node('div', { class: 'matriculation-workflow' });
        const back = button(L.back, () => leave() && onReturn());
        body.append(back, content);
        let form = null, reading = false, reviewing = false, current = null, generation = 0;
        const leave = () => !form?.isConnected || !form.elements.reason.value.trim() || window.confirm(L.leave);
        protect(content, leave);
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' }); content.append(status);
        const guard = decisions(content, () => { preset = null; current = null; });
        const fields = [['reason', L.reason, 'textarea']];
        try {
            form = await buildForm(fields, preset, { layout: 'decision_reason' });
            if (!active(content)) return;
            form.elements.reason.required = true; form.elements.reason.maxLength = 10000;
            const controls = node('fieldset', {}, node('legend', { class: 'visually-hidden' }, L.reason));
            controls.append(...form.childNodes); form.append(controls);
            const review = node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, L.review);
            controls.append(review);
            const refresh = button(L.refresh, () => readCurrent());
            content.append(node('p', {}, L.help), form, refresh);
            async function readCurrent() {
                if (!active(form) || reading || reviewing) return;
                const ticket = ++generation; reading = true; current = null; controls.disabled = true; refresh.disabled = true;
                status.setAttribute('role', 'status'); status.textContent = L.loading;
                try {
                    const observed = await guard.guard(content, async () => {
                        const result = await request(`/sis/applications/${application}/review/`);
                        if (active(content) && !validCurrent(result, application, person)) throw Object.assign(new Error(), { status: 403 });
                        return result;
                    });
                    if (!active(form) || ticket !== generation) return;
                    current = observed.application.status === 'accepted' ? observed.application : null;
                    status.textContent = current ? '' : L.unavailable;
                } catch (error) {
                    if (!active(form) || ticket !== generation || [401, 403, 404].includes(error.status)) return;
                    status.textContent = L.load_failed; status.setAttribute('role', 'alert'); status.focus();
                } finally {
                    reading = false;
                    if (active(form) && ticket === generation) { controls.disabled = !current; refresh.disabled = false; }
                }
            }
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!active(form) || controls.disabled || reading || reviewing || !current || !form.reportValidity()) return;
                task(async () => {
                    const data = formData(form, fields); reviewing = true; controls.disabled = true; refresh.disabled = true;
                    try {
                        const preview = await guard.guard(content, () => request(`/sis/applications/${application}/matriculate/review/`, 'POST', data));
                        if (!active(form)) return;
                        if (preview?.application_id !== application || preview.person_id !== person
                            || !Number.isSafeInteger(preview.version) || preview.version < current.version
                            || !reference(preview.student_id) || !reference(preview.assignment_id)
                            || !reference(preview.program_id) || !reference(preview.entry_term_id)
                            || !label(preview.review_token) || !validSource(preview.source)
                            || !['given_name', 'family_name', 'institutional_id'].every(key => label(preview.person?.[key]))
                            || !label(preview.reason) || preview.reason.trim() !== data.reason.trim()) {
                            await guard.guard(content, () => { throw Object.assign(new Error(), { status: 403 }); }); return;
                        }
                        if (preview.version > current.version) throw Object.assign(new Error(), { status: 409 });
                        if (preview.program_id !== current.programId.value || preview.entry_term_id !== current.entryTermId.value) {
                            await guard.guard(content, () => { throw Object.assign(new Error(), { status: 403 }); }); return;
                        }
                        confirm(application, person, data, preview);
                    } catch (error) {
                        if (!active(form) || [401, 403, 404].includes(error.status)) return;
                        if ([400, 409, 410, 422].includes(error.status)) current = null;
                        status.textContent = current ? L.review_failed : L.changed;
                        status.setAttribute('role', 'alert'); status.focus();
                    } finally {
                        reviewing = false;
                        if (active(form)) { controls.disabled = !current; refresh.disabled = false; }
                    }
                });
            });
            await readCurrent();
        } catch (error) {
            if (active(content)) { status.textContent = L.load_failed; status.setAttribute('role', 'alert'); }
        }
    }
    function confirm(application, person, draft, preview) {
        const body = openDrawer(L.confirm, L.reviewed), content = node('div', { class: 'matriculation-workflow' });
        let pending = false, denied = false, done = false;
        const leave = () => !pending && (denied || done || window.confirm(L.leave));
        const back = button(L.back, () => leave() && onReturn());
        const revise = button(L.revise, () => !pending && !denied && !done && open(application, person, draft));
        body.append(back, content); protect(content, leave, () => pending);
        const controls = decisions(content, () => { pending = false; denied = true; draft = null; preview = null; back.disabled = false; });
        const source = preview.source, heading = node('h3', { tabindex: '-1' }, `${preview.person.given_name} ${preview.person.family_name}`);
        content.append(revise, heading, node('p', {}, text('institutional_id', { id: preview.person.institutional_id })),
            node('p', { class: 'text-break' }, `${source.program_code} · ${source.program_title} · ${source.entry_term_code}`),
            node('p', { class: 'text-break' }, source.cohort ? text(source.cohort.catalog_id ? 'cohort_available' : 'cohort_create', {
                year: source.cohort.year_code, revision: source.cohort.revision,
            }) : L.no_cohort), node('p', {}, text('active_on', { date: preview.effective_on })),
            node('section', { class: 'record-section' }, node('h4', { class: 'h6' }, L.reason_review),
                node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, preview.reason)));
        controls.mount(content, { label: L.confirm, revise: [back, revise], beforeConfirm: () => !denied && !done && preview !== null,
            commit: async () => {
                pending = true; content.setAttribute('data-private-confirmation-pending', '');
                try {
                    const receipt = await request(`/sis/applications/${application}/matriculate/commit/`, 'POST', { review_token: preview.review_token });
                    if (!active(content)) return null;
                    if (!validReceipt(receipt) || !receiptFields.every(key => receipt[key] === preview[key])) {
                        throw Object.assign(new Error(), { status: 403 });
                    }
                    try {
                        const observed = await request(`/sis/applications/${application}/review/`);
                        if (active(content) && (!validCurrent(observed, application, person)
                            || observed.linked_student_id !== undefined && observed.linked_student_id !== null
                                && observed.linked_student_id !== receipt.student_id)) throw Object.assign(new Error(), { status: 403 });
                        if (active(content) && observed.application.status !== 'matriculated') throw Object.assign(new Error(), { status: 503 });
                        return observed;
                    } catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                } catch (error) {
                    if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                        pending = false; content.removeAttribute('data-private-confirmation-pending');
                    }
                    throw error;
                }
            }, saved: async observed => {
                if (!active(content)) return;
                pending = false; done = true; draft = null; preview = null; content.removeAttribute('data-private-confirmation-pending');
                content.replaceChildren(node('p', { role: 'status', tabindex: '-1' }, L.saved)); back.disabled = false; notify(L.saved);
                try { await onComplete(observed); } catch (error) { notify(recovery.saved_refresh); }
            },
        });
        heading.focus();
    }
    async function history(application, person) {
        const body = openDrawer(L.history, L.history_context), content = node('div', { class: 'matriculation-workflow' });
        body.append(button(L.back, onReturn), content);
        let busy = false;
        const guard = decisions(content), status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        const retry = button(L.reload_history, () => load());
        content.append(status, retry);
        async function load() {
            if (busy || !active(content)) return;
            busy = true; retry.disabled = true; status.textContent = L.history_loading; status.setAttribute('role', 'status');
            try {
                const record = await guard.guard(content, async () => {
                    const result = await request(`/sis/applications/${application}/matriculate/history/`);
                    if (active(content) && (result?.application_id !== application || result.person_id !== person
                        || typeof result.history_recorded !== 'boolean' || (result.history_recorded
                            && (!validReceipt(result.matriculation) || result.matriculation.application_id !== application
                                || !validSource(result.source)))))
                        throw Object.assign(new Error(), { status: 403 });
                    return result;
                });
                if (!active(content)) return;
                content.replaceChildren(status); status.textContent = '';
                if (!record.history_recorded) { content.append(node('p', {}, L.unknown)); return; }
                const source = record.source;
                content.append(node('h3', { tabindex: '-1' }, L.initial), node('p', { class: 'text-break' },
                    `${source.program_code} · ${source.program_title} · ${source.entry_term_code}`),
                node('p', { class: 'text-break' }, source.cohort ? text('original_cohort', { year: source.cohort.year_code,
                    revision: source.cohort.revision }) : L.no_original_cohort),
                node('p', { class: 'text-break' }, text('confirmed', { date: record.matriculation.effective_at })),
                node('p', { class: 'form-text' }, record.acceptance_history_unknown === false ? L.history_known : L.history_unknown));
                content.querySelector('h3').focus();
            } catch (error) {
                if (!active(status) || [401, 403, 404].includes(error.status)) return;
                content.replaceChildren(status, retry); status.textContent = L.history_failed; status.setAttribute('role', 'alert'); status.focus();
            } finally { busy = false; if (active(retry)) retry.disabled = false; }
        }
        protect(content, () => true); await load();
    }
    return { open, history };
};
