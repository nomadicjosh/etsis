/* Private working follow-ups. Actual program/intake corrections use their own reviewed writers. */
(() => {
    'use strict';
    const config = document.getElementById('admission-change-labels');
    const labels = config ? JSON.parse(config.textContent) : {};
    window.admissionChangeLabels = labels;
    let sequence = 0;
    window.createAdmissionChangeRequests = ({ node, request, task }) => ({
        mount(container, applicationId, { staff = false, toggleTarget = null, label = '', state = {},
            beforeOpen = () => true, correctProgram = null, correctEntry = null, reviewAnswers = null, initiallyOpen = false } = {}) {
            state.replies ||= {}; state.message ||= ''; state.area ||= 'program';
            let generation = 0, expanded = false, busy = false, denied = false, retaining = false, disposed = false;
            let packet = null, finished = false, after = '', stack = [], needsRefresh = false, refused = null;
            const base = `${staff ? '/sis' : '/portal/api'}/applications/${applicationId}/change-requests/`;
            const identity = `admission-changes-${++sequence}`;
            const button = (key, run, style = 'btn-outline-primary', icon = '') => {
                const control = node('button', {
                    type: 'button', class: `btn ${style} mw-100 text-wrap`,
                }, icon ? node('i', { class: `bi ${icon} me-2`, 'aria-hidden': 'true' }) : null, labels[key]);
                control.addEventListener('click', () => {
                    if (control.isConnected && !control.disabled && surfaceActive()) task(run);
                });
                return control;
            };
            const toggle = button('title', async () => {
                if (!beforeOpen() || !beforeLeave()) return;
                if (expanded) {
                    generation++; expanded = false; packet = null; list.replaceChildren(); composer.replaceChildren();
                    content.hidden = true; toggle.setAttribute('aria-expanded', 'false'); return;
                }
                expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); await load();
            }, 'btn-outline-primary', 'bi-chat-left-text');
            toggle.setAttribute('aria-controls', identity); toggle.setAttribute('aria-expanded', 'false');
            if (label) toggle.setAttribute('aria-label', `${labels.title}: ${label}`);
            const status = node('p', { role: 'status', class: 'form-text', 'aria-atomic': 'true', tabindex: '-1' });
            const controls = node('fieldset', { class: 'border-0 p-0 m-0' });
            const retry = button('retry', () => sendCaptured());
            const pendingArea = node('div', { class: 'inline-actions mb-3', hidden: true }, retry);
            const list = node('div'), composer = node('div');
            const refresh = button('refresh', () => load());
            const active = button('active', () => switchView(false));
            const completed = button('finished', () => switchView(true));
            const previous = button('previous', () => load({ after: stack.at(-1), stack: stack.slice(0, -1) }));
            const next = button('next', () => load({ after: packet?.next_after, stack: [...stack, after] }));
            const content = node('section', { id: identity, class: 'record-form-section admission-change-panel mt-3', hidden: true,
                'aria-label': labels.title }, node('h3', { class: 'h5' }, labels.title),
            node('p', {}, staff ? labels.staff_help : labels.help),
            node('div', { class: 'inline-actions mb-3' }, active, completed, refresh), status, pendingArea, controls);
            controls.append(list, node('nav', { class: 'inline-actions mb-3', 'aria-label': labels.pages }, previous, next), composer);
            (toggleTarget || container).append(toggle); container.append(content);
            function surfaceActive() {
                return !disposed && !denied && container.isConnected && content.isConnected && toggle.isConnected &&
                    !container.closest('[hidden]') &&
                    (!window.privateWorkflowActive || window.privateWorkflowActive(container));
            }
            const alive = ticket => surfaceActive() && expanded && !content.hidden && ticket === generation;
            function announce(key, alert = false) {
                status.textContent = labels[key]; status.setAttribute('role', alert ? 'alert' : 'status');
                status.focus({ preventScroll: true });
            }
            function reset() { state.message = ''; state.replies = {}; state.pending = null; refused = null; }
            function privateFailure() {
                denied = true; generation++; reset(); packet = null; controls.replaceChildren(); pendingArea.replaceChildren();
                content.removeAttribute('data-private-confirmation-pending');
                content.querySelectorAll('button').forEach(item => { item.disabled = true; });
                toggle.disabled = true; announce('denied', true);
            }
            function sync() {
                controls.disabled = busy || !!state.pending || needsRefresh;
                retry.disabled = busy; pendingArea.hidden = !state.pending;
                refresh.disabled = busy || !!state.pending; active.disabled = refresh.disabled; completed.disabled = refresh.disabled;
                toggle.disabled = refresh.disabled;
                if (state.pending) content.setAttribute('data-private-confirmation-pending', 'true');
                else content.removeAttribute('data-private-confirmation-pending');
                active.setAttribute('aria-pressed', String(!finished)); completed.setAttribute('aria-pressed', String(finished));
                previous.disabled = busy || !stack.length; next.disabled = busy || !packet?.next_after;
            }
            function dirty() { return !!state.message.trim() || Object.values(state.replies).some(value => value.trim()) || !!state.pending; }
            function beforeLeave() {
                if (busy || state.pending) { announce(state.pending ? 'pending' : 'busy', true); return false; }
                if (dirty() && !window.confirm(labels.leave)) return false;
                if (dirty()) reset();
                return true;
            }
            async function switchView(value) {
                if (busy || state.pending) return;
                await load({ finished: value, after: '', stack: [] });
            }
            function valid(data) {
                return data && Array.isArray(data.items) && data.items.length <= 10 &&
                    Number.isSafeInteger(data.application_revision) && data.application_revision >= 0 &&
                    ['submitted', 'accepted', 'rejected', 'withdrawn', 'matriculated'].includes(data.application_status) && typeof data.new_id === 'string' &&
                    Array.isArray(data.areas) && data.areas.length > 0 &&
                    data.areas.every(area => ['program', 'entry_term', 'answers'].includes(area)) &&
                    (data.next_after === null || typeof data.next_after === 'string') &&
                    data.items.every(item => item && typeof item.id === 'string' &&
                        ['program', 'entry_term', 'answers'].includes(item.area) &&
                        ['requested', 'closed', 'cancelled'].includes(item.status) &&
                        Number.isSafeInteger(item.version) && item.version >= 0 && typeof item.message === 'string' &&
                        (item.resolution === null || typeof item.resolution === 'string') &&
                        typeof item.created_at === 'string' && (item.resolved_at === null || typeof item.resolved_at === 'string') &&
                        typeof item.application_changed === 'boolean' && typeof item.owner_changed === 'boolean');
            }
            async function load(candidate = { finished, after, stack }, captured = null) {
                if (busy || !surfaceActive() || !expanded || (state.pending && captured !== state.pending)) return;
                const ticket = ++generation; busy = true; sync(); status.textContent = labels.loading;
                const target = { finished, ...candidate };
                try {
                    const query = new URLSearchParams({ finished: target.finished ? '1' : '0' });
                    if (target.after) query.set('after', target.after);
                    const data = await request(`${base}?${query}`);
                    if (!alive(ticket)) return;
                    if (!valid(data)) { privateFailure(); return; }
                    packet = data; finished = target.finished; after = target.after || ''; stack = [...(target.stack || [])];
                    if (captured) {
                        state.pending = null;
                        if (captured.path === 'request/') state.message = '';
                        else delete state.replies[captured.body.request_id];
                    }
                    needsRefresh = false; render();
                    if (captured) announce('saved');
                    else if (refused) announce('unavailable', true);
                    else status.textContent = '';
                    return true;
                } catch (error) {
                    if (!alive(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) privateFailure();
                    else announce(captured ? 'refresh_pending' : 'load_failed', true);
                } finally { busy = false; if (alive(ticket)) sync(); }
            }
            async function sendCaptured() {
                if (busy || !state.pending || !surfaceActive() || !expanded) return;
                const captured = state.pending, ticket = generation; busy = true; sync(); status.textContent = labels.saving;
                let accepted = false;
                try {
                    await request(base + captured.path, 'POST', captured.body);
                    if (!alive(ticket)) return;
                    accepted = true; needsRefresh = true;
                } catch (error) {
                    if (!alive(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) privateFailure();
                    else if ([400, 409, 410, 422].includes(error.status)) {
                        refused = captured; state.pending = null; needsRefresh = true; announce('refused', true);
                    } else announce('failed', true);
                } finally { busy = false; if (alive(ticket)) sync(); }
                if (accepted && alive(ticket)) await load({ finished, after, stack }, captured);
            }
            function capture(path, body, source) {
                if (busy || state.pending || needsRefresh || !surfaceActive() || !expanded || packet !== source) return;
                refused = null; state.pending = { path, body: { ...body } }; return sendCaptured();
            }
            function textField(form, key, value, update) {
                const id = `admission-change-field-${++sequence}`;
                const input = node('textarea', { id, class: 'form-control', rows: '3', maxlength: '1000', required: true, value });
                const help = node('p', { id: `${id}-help`, class: 'form-text' }, labels[staff ? 'reply_help' : 'privacy']);
                input.setAttribute('aria-describedby', help.id);
                input.addEventListener('input', () => { if (input.isConnected && surfaceActive()) update(input.value); });
                form.append(node('label', { for: id, class: 'form-label' }, labels[key]), input, help); return input;
            }
            function render() {
                list.replaceChildren(); composer.replaceChildren();
                const source = packet;
                if (refused) {
                    const available = refused.path === 'request/' ? packet.application_status === 'submitted' &&
                        packet.areas.includes(refused.body.area) :
                        packet.items.some(item => item.id === refused.body.request_id && item.status === 'requested');
                    if (available) refused = null;
                    else if (refused.path !== 'cancel/') {
                        const draft = node('textarea', { class: 'form-control mb-3', readonly: true, rows: '3',
                            'aria-label': labels.unsent, value: refused.body.message });
                        composer.append(node('p', { class: 'form-text' }, labels.unavailable), draft);
                    }
                }
                if (!packet.items.length) list.append(node('p', {}, labels.empty));
                packet.items.forEach(item => {
                    const card = node('article', { class: 'admission-change-card bg-white border rounded mb-3' },
                        node('h4', { class: 'h6' }, labels[item.area]), node('p', { class: 'fw-semibold' }, labels[item.status]),
                        node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, item.message),
                        node('p', { class: 'form-text text-break' }, `${labels.created}: ${item.created_at}`));
                    if (item.application_changed) card.append(node('p', { class: 'alert alert-info' }, labels.changed));
                    if (staff && item.owner_changed) card.append(node('p', { class: 'alert alert-info' }, labels.owner_changed));
                    if (item.area === 'answers') card.append(node('p', { class: 'form-text' }, labels.answers_help));
                    if (item.resolution) card.append(node('p', { class: 'fw-semibold' }, labels.reply),
                        node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, item.resolution),
                        node('p', { class: 'form-text text-break' }, `${labels.resolved}: ${item.resolved_at}`));
                    if (item.status === 'requested') {
                        if (staff) {
                            const form = node('form', { class: 'record-form' });
                            const input = textField(form, 'reply', state.replies[item.id] || '', value => { state.replies[item.id] = value; });
                            form.append(node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, labels.close));
                            form.addEventListener('submit', event => { event.preventDefault();
                                if (form.isConnected && surfaceActive() && !controls.disabled && form.reportValidity()) task(() => capture('close/', { request_id: item.id, version: item.version,
                                    application_revision: source.application_revision, message: input.value }, source)); });
                            if (packet.application_status === 'submitted') {
                                const correct = { program: correctProgram, entry_term: correctEntry, answers: reviewAnswers }[item.area];
                                if (correct) {
                                    card.append(button({ program: 'correct_program', entry_term: 'correct_entry', answers: 'review_answers' }[item.area], async () => {
                                        if (busy || state.pending || needsRefresh || packet !== source || !beforeOpen()) return;
                                        retaining = true;
                                        try { await correct(); } finally { if (container.isConnected) retaining = false; }
                                    }), node('p', { class: 'form-text mt-2' }, labels.retained));
                                }
                            }
                            card.append(form);
                        } else card.append(button('cancel', () => capture('cancel/', { request_id: item.id, version: item.version,
                            application_revision: source.application_revision, message: labels.cancel_reason }, source), 'btn-outline-secondary'));
                    }
                    list.append(card);
                });
                if (!staff && !finished) {
                    if (packet.application_status !== 'submitted') { composer.append(node('p', {}, labels.closed_application)); return; }
                    const form = node('form', { class: 'record-form admission-change-card bg-white border rounded' }, node('h4', { class: 'h6' }, labels.new));
                    const id = `admission-change-area-${++sequence}`;
                    if (!packet.areas.includes(state.area)) {
                        composer.append(node('p', { class: 'form-text' }, labels.unavailable)); return;
                    }
                    const area = node('select', { id, class: 'form-select mb-3' },
                        packet.areas.map(value => node('option', { value }, labels[value])));
                    area.value = state.area; area.addEventListener('change', () => { state.area = area.value; });
                    form.append(node('label', { for: id, class: 'form-label' }, labels.area), area);
                    if (packet.areas.includes('answers')) form.append(node('p', { class: 'form-text' }, labels.answers_help));
                    const input = textField(form, 'message', state.message, value => { state.message = value; });
                    form.append(node('button', { type: 'submit', class: 'btn btn-primary' }, labels.send));
                    form.addEventListener('submit', event => { event.preventDefault();
                        if (form.isConnected && surfaceActive() && !controls.disabled && form.reportValidity()) task(() => capture('request/', { request_id: source.new_id, area: area.value,
                            application_revision: source.application_revision, message: input.value }, source)); });
                    composer.append(form);
                }
            }
            const drawer = container.closest('.offcanvas');
            const guard = event => { if (!retaining && !beforeLeave()) event.preventDefault(); };
            drawer?.addEventListener('hide.bs.offcanvas', guard);
            drawer?.addEventListener('hidden.bs.offcanvas', dispose);
            const navigation = event => {
                if ((busy || state.pending) && event.target.closest?.('a[href]') && surfaceActive()) {
                    event.preventDefault(); event.stopImmediatePropagation(); beforeLeave();
                }
            };
            document.addEventListener('click', navigation, true);
            function dispose() {
                if (disposed) return;
                disposed = true; generation++; packet = null; observer.disconnect();
                content.removeAttribute('data-private-confirmation-pending'); document.removeEventListener('click', navigation, true);
                drawer?.removeEventListener('hide.bs.offcanvas', guard); drawer?.removeEventListener('hidden.bs.offcanvas', dispose); window.removeEventListener('pagehide', pageHide);
                window.removeEventListener('beforeunload', beforeUnload);
                if (!retaining) reset();
            }
            const pageHide = () => { reset(); controls.replaceChildren(); pendingArea.replaceChildren(); dispose(); };
            const beforeUnload = event => { if (busy || dirty()) { event.preventDefault(); event.returnValue = ''; } };
            window.addEventListener('pagehide', pageHide);
            window.addEventListener('beforeunload', beforeUnload);
            const observer = new MutationObserver(() => { if (!container.isConnected) dispose(); });
            observer.observe(document.body, { childList: true, subtree: true });
            if (initiallyOpen) { expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); task(() => load()); }
            return { beforeLeave, refresh: load, open: async () => {
                if (!surfaceActive()) return;
                if (!expanded) { expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); await load(); }
                toggle.focus();
            } };
        },
    });
})();
