/* Private admission letters and responses share original-proof recovery and current-state revision. */
(() => {
    'use strict';
    let sequence = 0;
    window.createAdmissionOffers = ({ node, request, task, notify }) => ({
        mount(container, application, { staff = false, canIssue = false, canPolicy = false, toggleTarget = null, label = '',
            beforeChange = () => true, onOutcome = () => {} } = {}) {
            const L = JSON.parse(document.getElementById('admission-offer-labels').textContent);
            const base = `${staff ? '/sis' : '/portal/api'}/applications/${encodeURIComponent(application)}/offer/`;
            const id = `admission-offer-${++sequence}`;
            const content = node('section', { id, hidden: true, class: 'record-section admission-workbench mt-3', 'aria-label': L.title });
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text mt-2' });
            const body = node('div'); content.append(status, body);
            const toggle = node('button', { type: 'button', class: 'btn btn-outline-secondary', 'aria-expanded': 'false', 'aria-controls': id,
                ...(label ? { 'aria-label': L.for_application.replace('{application}', label) } : {}) }, L.title);
            (toggleTarget || container).append(toggle); container.append(content);
            let expanded = false, busy = false, dirty = false, generation = 0, policyPanel = null;
            let confirming = false, needsRefresh = false, capture = () => null, protectedView = false;
            const decisions = window.createPrivateDecisionControls({ node, task, root: body, status, onDenied: () => {
                generation++; busy = false; dirty = false; confirming = false; needsRefresh = false; policyPanel = null;
                capture = () => null; body.removeAttribute('data-private-confirmation-pending'); toggle.disabled = false;
            } });
            const alive = ticket => expanded && ticket === generation && window.privateWorkflowActive(container);
            const leave = (checking = false) => !busy && !confirming && !decisions.pending
                && (checking || !dirty || window.confirm(L.unsaved)) && (policyPanel?.beforeLeave() ?? true);
            const button = (text, action, style = 'btn-outline-secondary') => {
                const control = node('button', { type: 'button', class: `btn ${style}` }, text);
                control.addEventListener('click', () => {
                    if (control.isConnected && alive(generation) && !busy && !confirming) task(action);
                }); return control;
            };
            function message(text, error = false) {
                status.textContent = text; status.setAttribute('role', error ? 'alert' : 'status');
                if (error) status.focus();
            }
            const field = (form, name, text, { textarea = false, value = '', ...attributes } = {}) => {
                const identity = `offer-field-${++sequence}`;
                const input = node(textarea ? 'textarea' : 'input', { id: identity, name, class: 'form-control', ...attributes });
                input.value = value; input.addEventListener('input', () => { dirty = true; });
                form.append(node('div', { class: 'mb-3' }, node('label', { for: identity, class: 'form-label' }, text), input)); return input;
            };
            // The response deadline in the institution's zone, named: a date-only deadline reads as the end of that
            // day there, with the viewer's own time added when their device is set to another zone (campus-time.js).
            const deadline = (at, timezone) => {
                const clock = window.campusTime;
                if (!clock) return [L.deadline.replace('{date}', () => at)];
                const where = typeof timezone === 'string' && timezone ? clock.zone(timezone) : clock.institution(), ended = clock.endOfDay(at, where, clock.labels.midnight_of ?? '{date}');
                const [before, after = ''] = L[ended === null ? 'deadline' : 'deadline_end'].split('{date}');
                const local = typeof clock.labels.your_time === 'string' ? clock.yourTime(at, where, clock.labels.your_time) : null;
                return [before, node('time', { datetime: at }, ended ?? clock.instant(at, where)), after,
                    ...(local === null ? [] : [node('span', { class: 'campus-local-time' }, ` ${local}`)])];
            };
            const summary = (target, offer, timezone = null) => {
                target.append(node('h3', { class: 'h5 text-break' }, offer.title),
                    node('p', { class: 'badge text-bg-light' }, L.offer_status.replace('{status}', offer.status)),
                    node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, offer.message),
                    node('p', { class: 'form-text' }, offer.require_acceptance ? L.required : L.optional));
                if (offer.respond_by) target.append(node('p', { class: 'form-text' }, ...deadline(offer.respond_by, timezone)));
            };
            const channel = staff ? 'staff' : 'owner';
            const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
            const outcome = action => ({ issue: 'pending', accept: 'accepted', decline: 'declined', cancel: 'cancelled' })[action];
            const invalid = () => { throw Object.assign(new Error(), { status: 403 }); };
            async function receipt(operation, compare = false) {
                const row = await request(`${base}receipts/${operation}/${compare ? '?compare=1' : ''}`);
                if (row?.application_id !== application || row.channel !== channel || row.operation_id !== operation
                    || !(staff ? ['issue', 'accept', 'decline', 'cancel'] : ['accept', 'decline']).includes(row.action)
                    || !validId(row.offer_id) || (row.action === 'issue') !== (row.offer_id === operation)
                    || row.status !== outcome(row.action) || !Number.isFinite(Date.parse(row.effective_at))) invalid();
                if (compare) {
                    const latest = row.current;
                    const statuses = ['pending', 'accepted', 'declined', 'cancelled'];
                    const later = { pending: statuses, accepted: ['accepted', 'cancelled'],
                        declined: ['declined'], cancelled: ['cancelled'] }[row.status];
                    if (latest?.application_id !== application
                        || !(latest.offer_id === null && latest.status === null
                            || validId(latest.offer_id) && statuses.includes(latest.status))
                        || (latest.offer_id === row.offer_id && !later.includes(latest.status))) invalid();
                }
                return row;
            }
            async function current() {
                const data = await request(base);
                if (data?.application_id !== application || data.channel !== (staff ? 'staff' : 'owner')) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                const letter = data.offer;
                if (!['submitted', 'accepted', 'rejected', 'withdrawn', 'matriculated'].includes(data.application_status)
                    || [data.response_open, data.entry_review_required, data.withdrawal_pending].some(flag => typeof flag !== 'boolean')
                    || (letter !== null && (!validId(letter?.id) || typeof letter.title !== 'string' || !letter.title.trim()
                        || typeof letter.message !== 'string' || !letter.message.trim() || typeof letter.require_acceptance !== 'boolean'
                        || !['pending', 'accepted', 'declined', 'cancelled'].includes(letter.status)
                        || (letter.respond_by !== null && !Number.isFinite(Date.parse(letter.respond_by)))))
                    || (data.timezone !== undefined && (typeof data.timezone !== 'string' || data.timezone.length > 64))
                    || (data.response_open && (data.application_status !== 'accepted' || letter?.status !== 'pending'
                        || data.entry_review_required || data.withdrawal_pending))) invalid();
                return data;
            }
            async function load() {
                const ticket = ++generation; busy = true; toggle.disabled = true;
                body.replaceChildren(); message(L.loading); status.focus();
                try {
                    const data = await decisions.guard(current); if (!alive(ticket) || !data) return;
                    render(data); message(''); body.querySelector('h2')?.focus();
                } catch {
                    if (alive(ticket)) {
                        body.replaceChildren(button(L.retry_read, load));
                        message(L.load_error, true);
                    }
                }
                finally { if (alive(ticket)) { busy = false; toggle.disabled = false; } }
            }
            const availableIn = (data, action) => data.application_status === 'accepted' && ({
                issue: staff && canIssue && !data.entry_review_required && !data.withdrawal_pending,
                accept: data.response_open && (!staff || canIssue), decline: data.response_open && (!staff || canIssue),
                cancel: staff && canIssue && ['pending', 'accepted'].includes(data.offer?.status),
            })[action];
            function render(data, retained = null) {
                dirty = false; needsRefresh = false; policyPanel = null; capture = () => null;
                body.replaceChildren(node('h2', { class: 'h5', tabindex: '-1' }, L.title));
                const present = node('div'); body.append(present);
                if (data.offer) summary(present, data.offer, data.timezone);
                else present.append(node('p', {}, data.application_status === 'accepted' ? L.no_offer : L.not_accepted));
                if (data.entry_review_required) present.append(node('p', { class: 'alert alert-info' }, L.entry_review));
                if (data.withdrawal_pending) present.append(node('p', { class: 'alert alert-info' }, L.withdrawal));
                if (!data.withdrawal_pending && !data.entry_review_required && data.offer) {
                    const guidance = data.offer.status === 'pending' && !data.response_open ? L.closed :
                        !staff && data.application_status === 'accepted' ?
                            { accepted: L.accepted_next, declined: L.declined_next, cancelled: L.cancelled_next }[data.offer.status] : null;
                    if (typeof guidance === 'string') present.append(node('p', { class: 'form-text' }, guidance));
                }
                const editor = node('div', { class: 'mt-3' }), actions = node('div', { class: 'd-flex flex-wrap gap-2 mt-3' });
                body.append(actions, editor);
                const lookup = !staff || canIssue ? decisions.finder({
                    labels: L, active: () => alive(generation) && !busy && !confirming,
                    read: operation => receipt(operation, true), describe: row => L['recorded_' + row.action] + ' · ' + row.offer_id,
                    comparison: ({ current }) => [
                        node('h3', { class: 'h6' }, L.current_offer),
                        node('p', {}, current.offer_id === null ? L.no_offer
                            : L.offer_status.replace('{status}', current.status) + ' · ' + current.offer_id),
                    ],
                }) : null;
                const available = action => availableIn(data, action);
                let confirm = null;
                async function refresh() {
                    if (busy || confirming || decisions.pending || policyPanel?.beforeLeave() === false) return;
                    const draft = capture(), ticket = generation; busy = true; needsRefresh = true;
                    const controls = [...body.querySelectorAll('input,select,textarea,button'), toggle]
                        .map(control => [control, control.disabled]);
                    controls.forEach(([control]) => { control.disabled = true; }); message(L.loading);
                    try {
                        const fresh = await decisions.guard(current); if (!alive(ticket) || !fresh) return;
                        const changedLetter = draft && draft.action !== 'issue' && data.offer?.id !== fresh.offer?.id;
                        const retire = draft && (changedLetter || !availableIn(fresh, draft.action));
                        render(fresh, retire ? null : draft);
                        message(changedLetter ? L.replaced_action : retire ? L.unavailable_action : L.refreshed);
                        body.querySelector('h2')?.focus();
                    } catch { if (alive(ticket)) message(L.refresh_error, true); }
                    finally {
                        if (alive(ticket)) {
                            busy = false; controls.forEach(([control, disabled]) => { if (control.isConnected) control.disabled = disabled; });
                            if (needsRefresh) { if (confirm?.isConnected) confirm.disabled = true;
                                const review = editor.querySelector('button[type="submit"]'); if (review) review.disabled = true;
                                actions.querySelectorAll('button').forEach(control => { control.disabled = control !== refreshButton; }); }
                        }
                    }
                }
                const start = (action, values = null) => {
                    if (!available(action) || needsRefresh || !values && (!beforeChange() || !leave())) return;
                    lookup?.remove();
                    dirty = !!values; editor.replaceChildren(); message('');
                    const form = node('form', { class: 'record-form' }), fields = {}, controls = node('fieldset', { class: 'record-form-section' });
                    const preview = node('div', { class: 'mt-3' });
                    controls.append(node('legend', { class: 'h6' }, L[action]));
                    if (action === 'issue') {
                        fields.title = field(controls, 'title', L.letter_title, { value: values?.title ?? data.offer?.title ?? L.title, required: true, maxlength: 120 });
                        fields.message = field(controls, 'message', L.letter, { textarea: true, value: values?.message ?? data.offer?.message ?? '', rows: 8, required: true, maxlength: 10000 });
                        fields.respond_by = field(controls, 'respond_by', L.response_deadline, { type: 'date', value: values?.respond_by ?? '' });
                        controls.append(node('p', { class: 'form-text' }, L.deadline_help), node('p', { class: 'form-text' }, L.policy_help));
                    }
                    if (staff) {
                        fields.reason = field(controls, 'reason', ['accept', 'decline'].includes(action) ? L.response_reason : L.reason,
                            { textarea: true, rows: 3, value: values?.reason ?? '', required: true, maxlength: 10000 });
                        if (['accept', 'decline'].includes(action)) controls.append(node('p', { class: 'form-text' }, L.staff_response));
                    } else controls.append(node('p', {}, L.owner_response));
                    capture = () => ({ action, values: Object.fromEntries(Object.entries(fields).map(([key, input]) => [key, input.value])) });
                    const review = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
                    controls.append(review); form.append(controls, preview); editor.append(form);
                    form.addEventListener('submit', event => {
                        event.preventDefault();
                        if (!alive(generation) || !form.isConnected || busy || confirming || needsRefresh || controls.disabled || !form.reportValidity()) return;
                        const ticket = generation, payload = { action, ...capture().values };
                        busy = true; dirty = true; controls.disabled = true; message(L.reviewing);
                        task(async () => {
                            try {
                                const reviewed = await decisions.guard(async () => {
                                    const result = await request(`${base}review/`, 'POST', payload);
                                    if (result?.application_id !== application || result.channel !== channel
                                        || !validId(result.operation_id) || result.action !== action
                                        || typeof result.review_token !== 'string' || !result.review_token
                                        || result.offer?.status !== outcome(action)) invalid();
                                    const letter = result.offer;
                                    if (action === 'issue') {
                                        if (letter.id !== result.operation_id || letter.title !== payload.title.trim()
                                            || letter.message !== payload.message.trim()
                                            || (letter.respond_by?.slice(0, 10) || '') !== payload.respond_by) invalid();
                                    } else if (['id', 'title', 'message', 'require_acceptance', 'respond_by']
                                        .some(key => letter[key] !== data.offer[key])) invalid();
                                    return result;
                                });
                                if (!alive(ticket) || !form.isConnected || !reviewed) return;
                                preview.replaceChildren(node('h3', { class: 'h6' }, L.comparison)); summary(preview, reviewed.offer);
                                preview.append(node('p', {}, L.action.replace('{action}', L[action])));
                                preview.append(node('p', { class: 'text-break' }, L.reference, ': ',
                                    node('code', { class: 'text-break' }, reviewed.operation_id)));
                                const revise = button(L.revise, refresh); preview.append(revise);
                                confirm = decisions.mount(preview, { label: L.confirm,
                                    beforeConfirm: () => alive(ticket) && form.isConnected
                                        && (decisions.pending || !busy && !confirming && !needsRefresh && beforeChange()),
                                    revise: [revise, toggle, ...actions.querySelectorAll('button')],
                                    checkSaved: {
                                        label: L.check, failed: L.not_found,
                                        className: 'btn btn-outline-primary mt-2 text-wrap mw-100',
                                        read: () => decisions.guard(async () => {
                                            let row;
                                            try { row = await receipt(reviewed.operation_id); }
                                            catch (error) { if (error.status === 404) error.status = 503; throw error; }
                                            if (!alive(ticket) || !form.isConnected) return null;
                                            if (row.offer_id !== reviewed.offer.id || row.action !== action) invalid();
                                            return current();
                                        }),
                                    },
                                    commit: () => decisions.guard(async () => {
                                        confirming = true; body.setAttribute('data-private-confirmation-pending', ''); message('');
                                        try {
                                            const result = await request(`${base}commit/`, 'POST', { review_token: reviewed.review_token });
                                            if (result?.application_id !== application || result.operation_id !== reviewed.operation_id
                                                || result.action !== action || result.offer?.id !== reviewed.offer.id
                                                || result.offer.status !== outcome(action)) invalid();
                                            if (!alive(ticket) || !form.isConnected) return null;
                                            try { return await current(); }
                                            catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                                        } catch (error) {
                                            if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                                                confirming = false; needsRefresh = true; body.removeAttribute('data-private-confirmation-pending');
                                            }
                                            throw error;
                                        }
                                    }),
                                    saved: saved => {
                                        if (!alive(ticket) || !form.isConnected || !saved) return;
                                        confirming = false; body.removeAttribute('data-private-confirmation-pending');
                                        render(saved); toggle.disabled = false; message(''); notify(L.saved); body.querySelector('h2')?.focus();
                                        onOutcome();
                                    },
                                });
                                message(L.ready); confirm.focus();
                            } catch { if (alive(ticket) && form.isConnected) { controls.disabled = false; message(L.review_error, true); } }
                            finally { if (alive(ticket)) busy = false; }
                        });
                    });
                };
                const refreshButton = button(L.refresh, refresh); actions.append(refreshButton);
                if (available('issue')) actions.append(button(data.offer ? L.replace : L.issue_button, () => start('issue'), 'btn-primary'));
                if (available('accept')) actions.append(button(staff ? L.staff_accept : L.accept, () => start('accept'), 'btn-primary'),
                    button(staff ? L.staff_decline : L.decline, () => start('decline')));
                if (available('cancel')) actions.append(button(L.cancel, () => start('cancel')));
                if (staff && canPolicy) actions.append(button(L.policy, () => {
                    if (needsRefresh || !beforeChange() || !leave()) return;
                    dirty = false; capture = () => null; editor.replaceChildren();
                    policyPanel = window.createAdmissionPolicy({ node, request, task, notify }).mount(editor);
                }));
                if (retained && available(retained.action)) start(retained.action, retained.values);
            }
            const cleanup = () => { document.removeEventListener('click', navigating, true); window.removeEventListener('beforeunload', unloading); };
            const navigating = event => {
                if (!container.isConnected) { cleanup(); return; }
                if (alive(generation) && (confirming || decisions.pending) && event.target.closest?.('a[href]')) {
                    event.preventDefault(); event.stopImmediatePropagation();
                    (body.querySelector('[role="alert"], [role="status"]') || status).focus();
                }
            };
            const unloading = event => {
                if (!container.isConnected) { cleanup(); return; }
                if (alive(generation) && (confirming || decisions.pending)) { event.preventDefault(); event.returnValue = ''; }
            };
            document.addEventListener('click', navigating, true); window.addEventListener('beforeunload', unloading);
            function open() {
                if (!window.privateWorkflowActive(container)) return;
                if (expanded) {
                    if (!staff && !busy && !dirty && !confirming && !decisions.pending && !policyPanel) return task(load);
                    const target = dirty || decisions.pending
                        ? body.querySelector('textarea:not(:disabled), input:not(:disabled)') || status
                        : body.querySelector('h2, button') || status;
                    target.focus(); return;
                }
                expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true');
                if (!protectedView) { decisions.protect(); protectedView = true; }
                return task(load);
            }
            toggle.addEventListener('click', () => {
                if (!leave()) return;
                if (expanded) { generation++; dirty = false; expanded = false; body.replaceChildren(); content.hidden = true; toggle.setAttribute('aria-expanded', 'false'); return; }
                return open();
            });
            return { open, beforeLeave: leave,
                refresh: () => expanded && !busy && !dirty && !confirming && !decisions.pending && !policyPanel ? load() : Promise.resolve() };
        },
    });
})();
