/* Application-only requests; exact confirmation recovery never retargets a newer request or policy. */
(() => {
    'use strict';
    let sequence = 0;
    const labels = () => JSON.parse(document.getElementById('admission-withdrawal-labels').textContent);
    window.createAdmissionWithdrawals = ({ node, request, task, notify }) => ({
        mount(container, application, { staff = false, canResolve = false, toggleTarget = null, label = '', onOutcome = async () => {}, beforeChange = () => true, initiallyOpen = false } = {}) {
            const L = labels(), base = `${staff ? '/sis' : '/portal/api'}/applications/${encodeURIComponent(application)}/withdrawal/`;
            const id = `withdrawal-${++sequence}`, content = node('section', { id, hidden: true,
                class: 'record-section admission-workbench mt-3', 'aria-label': L.title });
            const toggle = node('button', { type: 'button', class: 'btn btn-outline-secondary', 'aria-controls': id, 'aria-expanded': 'false',
                ...(label ? { 'aria-label': L.for_application.replace('{application}', label) } : {}) }, L.toggle);
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text' });
            const body = node('div'), refresh = node('button', { type: 'button', class: 'btn btn-outline-secondary mb-3' }, L.refresh);
            content.append(refresh, status, body); (toggleTarget || container).append(toggle); container.append(content);
            let expanded = false, busy = false, dirty = false, generation = 0, page = null, readCursor = null;
            let confirming = false, needsRefresh = false, protectedView = false, capture = () => null;
            const alive = ticket => expanded && ticket === generation && window.privateWorkflowActive(container);
            const decisions = window.createPrivateDecisionControls({ node, task, root: body, status, onDenied: () => {
                generation++; busy = false; dirty = false; confirming = false; needsRefresh = false;
                capture = () => null; body.removeAttribute('data-private-confirmation-pending'); toggle.disabled = false; refresh.disabled = false;
            } });
            const leave = () => !busy && !confirming && !decisions.pending && (!dirty || window.confirm(L.unsaved));
            const button = (text, action, style = 'btn-outline-secondary') => {
                const control = node('button', { type: 'button', class: `btn ${style}` }, text);
                control.addEventListener('click', () => {
                    if (control.isConnected && alive(generation) && !busy && !confirming) task(action);
                }); return control;
            };
            function message(text, error = false) {
                status.textContent = text; status.setAttribute('role', error ? 'alert' : 'status'); if (error) status.focus();
            }
            async function current(after = null) {
                const data = await request(base + (after ? `?after=${encodeURIComponent(after)}` : ''));
                if (!Array.isArray(data?.items) || typeof data.application_status !== 'string'
                    || typeof data.has_pending !== 'boolean' || !['request', 'direct', 'staff_only'].includes(data.policy?.mode)
                    || data.pending_id !== null && typeof data.pending_id !== 'string') throw new Error();
                return data;
            }
            const available = (data, draft) => {
                if (['request', 'direct'].includes(draft.action)) return !staff && !data.has_pending
                    && ['submitted', 'accepted'].includes(data.application_status) && data.policy.mode === draft.action;
                if (!data.has_pending || !draft.requestId || data.pending_id !== draft.requestId) return false;
                if (draft.action === 'cancel') return !staff;
                return staff && canResolve && (draft.action === 'decline'
                    || draft.action === 'approve' && ['submitted', 'accepted', 'rejected'].includes(data.application_status));
            };
            async function load(after = null) {
                if (!expanded || !window.privateWorkflowActive(container)) return;
                const ticket = ++generation; busy = true; dirty = false; capture = () => null; readCursor = after;
                toggle.disabled = true; refresh.disabled = true; body.replaceChildren(); message(L.loading);
                try {
                    const data = await decisions.guard(() => current(after)); if (!alive(ticket) || !data) return;
                    page = after; render(data); message(''); body.querySelector('h2')?.focus();
                } catch { if (alive(ticket)) message(L.load_error, true); }
                finally { if (alive(ticket)) { busy = false; toggle.disabled = false; refresh.disabled = false; } }
            }
            async function refreshContext() {
                if (!alive(generation) || busy || confirming || decisions.pending) return;
                const draft = capture(); if (!draft) { await load(readCursor); return; }
                const ticket = generation; busy = true; needsRefresh = true;
                const fields = [...body.querySelectorAll('input,select,textarea,button'), toggle, refresh].map(field => [field, field.disabled]);
                fields.forEach(([field]) => { field.disabled = true; }); message(L.loading);
                try {
                    const data = await decisions.guard(() => current(page)); if (!alive(ticket) || !data) return;
                    render(data, draft); message(available(data, draft) ? L.refreshed : L.unavailable); body.querySelector('h2')?.focus();
                } catch { if (alive(ticket)) message(L.refresh_error, true); }
                finally {
                    if (alive(ticket)) {
                        busy = false; fields.forEach(([field, disabled]) => { if (field.isConnected) field.disabled = disabled; });
                        if (needsRefresh) body.querySelectorAll('button[type="submit"], [data-withdrawal-confirm]').forEach(field => { field.disabled = true; });
                    }
                }
            }
            function render(data, retained = null) {
                dirty = false; needsRefresh = false; capture = () => null;
                body.replaceChildren(node('h2', { class: 'h5', tabindex: '-1' }, L.title), node('p', { class: 'form-text' }, L.scope),
                    node('p', { class: 'form-text' }, L.application_status.replace('{status}', data.application_status)));
                const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }), editor = node('div'); body.append(actions, editor);
                if (!staff && !data.has_pending && ['submitted', 'accepted'].includes(data.application_status)) {
                    if (data.policy.mode === 'staff_only') body.append(node('p', {}, L.staff_only));
                    else {
                        const action = data.policy.mode === 'direct' ? 'direct' : 'request';
                        actions.append(button(L[action], () => edit({ action, requestId: null, reason: '' }), action === 'direct' ? 'btn-outline-danger' : 'btn-outline-primary'));
                        body.append(node('p', { class: 'form-text' }, action === 'direct' ? L.direct_policy : L.request_policy));
                    }
                }
                if (data.has_pending) body.append(node('p', { class: 'alert alert-info' }, L.pending_help));
                for (const action of ['cancel', 'approve', 'decline']) {
                    const draft = { action, requestId: data.pending_id, reason: '' };
                    if (available(data, draft)) actions.append(button(L[action], () => edit(draft), action === 'approve' ? 'btn-primary' : 'btn-outline-secondary'));
                }
                for (const item of data.items) {
                    const details = node('details', { class: 'border rounded p-3 mb-3' },
                        node('summary', { class: 'fw-semibold text-break' }, `${L[item.status] || item.status} · ${item.requested_at}`),
                        node('p', { class: 'private-text text-break mt-3', style: 'white-space: pre-wrap' }, item.reason));
                    if (item.response) details.append(node('h3', { class: 'h6' }, L.response),
                        node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, item.response));
                    body.append(details);
                }
                if (!data.items.length) body.append(node('p', {}, L.empty));
                const pages = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': L.pages });
                if (page) pages.append(button(L.latest, () => leave() && load()));
                if (data.next) pages.append(button(L.earlier, () => leave() && load(data.next)));
                body.append(pages);
                function edit(draft, restore = false) {
                    if (needsRefresh || !available(data, draft) || !restore && (!beforeChange() || !leave())) return;
                    dirty = restore; editor.replaceChildren(); message('');
                    const form = node('form', { class: 'record-form' }), controls = node('fieldset', { class: 'record-form-section' }), preview = node('div');
                    controls.append(node('legend', { class: 'h6' }, L[draft.action]));
                    let reason = null;
                    if (draft.action !== 'cancel') {
                        const identity = `withdrawal-reason-${++sequence}`;
                        reason = node('textarea', { id: identity, class: 'form-control mb-3', rows: 4, required: true, maxlength: 2000 }); reason.value = draft.reason;
                        reason.addEventListener('input', () => { dirty = true; });
                        controls.append(node('label', { class: 'form-label', for: identity }, staff ? L.response_label : L.reason), reason);
                    }
                    capture = () => ({ action: draft.action, requestId: draft.requestId, reason: reason?.value || '' });
                    controls.append(node('p', { class: 'form-text' }, staff ? L.staff_help : L[draft.action + '_help']));
                    const review = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review); controls.append(review);
                    form.append(controls, preview); editor.append(form); reason?.focus();
                    form.addEventListener('submit', event => {
                        event.preventDefault();
                        if (!alive(generation) || !form.isConnected || busy || confirming || needsRefresh || controls.disabled || !form.reportValidity()) return;
                        const ticket = generation, values = capture(); busy = true; dirty = true; controls.disabled = true; message(L.reviewing);
                        task(async () => {
                            try {
                                const reviewed = await decisions.guard(async () => {
                                    const result = await request(`${base}review/`, 'POST', { action: values.action, request_id: values.requestId, reason: values.reason });
                                    if (result?.action !== values.action || typeof result.review_token !== 'string' || typeof result.reason !== 'string'
                                        || values.requestId && result.request?.id !== values.requestId) throw Object.assign(new Error(), { status: 403 });
                                    return result;
                                });
                                if (!alive(ticket) || !form.isConnected || !reviewed) return;
                                preview.replaceChildren(node('h3', { class: 'h6' }, L.comparison), node('p', {}, L[reviewed.action]),
                                    node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, reviewed.reason));
                                if (reviewed.request) preview.append(node('p', { class: 'private-text text-break' }, L.applicant_request.replace('{reason}', reviewed.request.reason)));
                                const revise = button(L.revise, refreshContext); preview.append(revise);
                                const confirm = decisions.mount(preview, { label: L.confirm,
                                    beforeConfirm: () => alive(ticket) && form.isConnected
                                        && (decisions.pending || !busy && !confirming && !needsRefresh && beforeChange()),
                                    revise: [revise, toggle, refresh, ...actions.querySelectorAll('button'), ...pages.querySelectorAll('button')],
                                    commit: () => decisions.guard(async () => {
                                        confirming = true; body.setAttribute('data-private-confirmation-pending', ''); message('');
                                        try {
                                            const result = await request(`${base}commit/`, 'POST', { review_token: reviewed.review_token });
                                            if (!alive(ticket) || !form.isConnected) return null;
                                            try { return { result, current: await current() }; }
                                            catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                                        } catch (error) {
                                            if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                                                confirming = false; needsRefresh = true; body.removeAttribute('data-private-confirmation-pending');
                                            }
                                            throw error;
                                        }
                                    }),
                                    saved: async saved => {
                                        if (!alive(ticket) || !form.isConnected || !saved) return;
                                        confirming = false; body.removeAttribute('data-private-confirmation-pending'); page = null; readCursor = null;
                                        render(saved.current); toggle.disabled = false; refresh.disabled = false; message(''); notify(L.updated); body.querySelector('h2')?.focus();
                                        try { await onOutcome(saved.result); } catch { if (alive(ticket)) notify(decisions.labels.saved_refresh); }
                                    },
                                });
                                confirm.setAttribute('data-withdrawal-confirm', '');
                                if (['direct', 'approve'].includes(values.action)) { confirm.classList.remove('btn-primary'); confirm.classList.add('btn-danger'); }
                                message(L.ready); confirm.focus();
                            } catch { if (alive(ticket) && form.isConnected) { controls.disabled = false; message(L.review_error, true); } }
                            finally { if (alive(ticket)) busy = false; }
                        });
                    });
                }
                if (retained && available(data, retained)) edit(retained, true);
            }
            const cleanup = () => { document.removeEventListener('click', navigating, true); window.removeEventListener('beforeunload', unloading); };
            const navigating = event => {
                if (!container.isConnected) { cleanup(); return; }
                if (alive(generation) && (confirming || decisions.pending) && event.target.closest?.('a[href]')) {
                    event.preventDefault(); event.stopImmediatePropagation(); (body.querySelector('[role="alert"], [role="status"]') || status).focus();
                }
            };
            const unloading = event => {
                if (!container.isConnected) { cleanup(); return; }
                if (alive(generation) && (confirming || decisions.pending)) { event.preventDefault(); event.returnValue = ''; }
            };
            document.addEventListener('click', navigating, true); window.addEventListener('beforeunload', unloading);
            const protect = () => { if (!protectedView) { decisions.protect(); protectedView = true; } };
            refresh.addEventListener('click', () => { if (refresh.isConnected) task(refreshContext); });
            toggle.addEventListener('click', () => {
                if (!leave()) return;
                if (expanded) { generation++; expanded = false; dirty = false; content.hidden = true; body.replaceChildren(); toggle.setAttribute('aria-expanded', 'false'); }
                else { expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); protect(); task(() => load()); }
            });
            if (initiallyOpen) { expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); protect(); task(() => load()); }
            return { beforeLeave: leave };
        },
        queue(container, openApplication) {
            const L = labels(), root = node('section'), list = node('div');
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
            const refresh = node('button', { type: 'button', class: 'btn btn-outline-primary mb-3' }, L.queue_refresh);
            root.append(refresh, status, list); container.append(root);
            let generation = 0, cursor = null, busy = false;
            const alive = ticket => ticket === generation && window.privateWorkflowActive(root);
            async function load(after = null) {
                if (!window.privateWorkflowActive(root) || busy) return;
                const ticket = ++generation; cursor = after; busy = true; refresh.disabled = true;
                list.replaceChildren(); status.setAttribute('role', 'status'); status.textContent = L.loading;
                try {
                    const data = await request('/sis/admissions/withdrawal-requests/' + (after ? `?after=${encodeURIComponent(after)}` : ''));
                    if (!alive(ticket)) return; if (!Array.isArray(data?.items)) throw new Error();
                    for (const item of data.items) {
                        const open = node('button', { type: 'button', class: 'btn btn-outline-primary' }, L.open);
                        open.addEventListener('click', () => {
                            if (alive(ticket) && open.isConnected && !busy) task(() => openApplication({ id: item.application_id, openWithdrawal: true }));
                        });
                        list.append(node('article', { class: 'record-section mb-3' }, node('h3', { class: 'h5 text-break' }, `${item.given_name} ${item.family_name}`),
                            node('p', {}, L.queue_status.replace('{status}', item.application_status)), open));
                    }
                    const pages = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': L.pages });
                    if (after) { const first = node('button', { type: 'button', class: 'btn btn-outline-secondary' }, L.first);
                        first.addEventListener('click', () => { if (first.isConnected && alive(ticket)) task(() => load()); }); pages.append(first); }
                    if (data.next) { const next = node('button', { type: 'button', class: 'btn btn-outline-secondary' }, L.next);
                        next.addEventListener('click', () => { if (next.isConnected && alive(ticket)) task(() => load(data.next)); }); pages.append(next); }
                    list.append(pages); status.textContent = data.items.length ? L.queue_count.replace('{count}', data.items.length) : L.queue_empty;
                } catch (error) {
                    if (!alive(ticket)) return; list.replaceChildren();
                    const recovery = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
                    status.textContent = [401, 403, 404].includes(error.status) ? recovery.denied : L.queue_error;
                    status.setAttribute('role', 'alert'); status.focus();
                } finally { if (alive(ticket)) { busy = false; refresh.disabled = false; } }
            }
            refresh.addEventListener('click', () => { if (refresh.isConnected) task(() => load(cursor)); }); task(() => load());
        },
    });
})();
