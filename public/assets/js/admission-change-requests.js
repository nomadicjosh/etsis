/* Private working follow-ups. Actual program/intake corrections use their own reviewed writers. */
(() => {
    'use strict';
    const config = document.getElementById('admission-change-labels');
    const labels = config ? JSON.parse(config.textContent) : {};
    window.admissionChangeLabels = labels;
    const areas = ['program', 'entry_term', 'checklist', 'documents', 'answers', 'offer', 'fee', 'decision', 'withdrawal', 'matriculation'];
    const referenceId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const recorded = value => typeof value === 'string' && /^[1-9]\d{3}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString() === value.slice(0, -1) + '.000Z';
    const outcome = { 'request/': 'requested', 'cancel/': 'cancelled', 'close/': 'closed' };
    let sequence = 0;
    window.createAdmissionChangeRequests = ({ node, request, task }) => ({
        mount(container, applicationId, { staff = false, toggleTarget = null, label = '', state = {},
            beforeOpen = () => true, beforeRead = beforeOpen, correctProgram = null, correctEntry = null, deferEntry = null, reviewAnswers = null,
            reviewOffer = null, reviewFee = null, reviewHistory = null, reviewMatriculation = null, onActiveChange = null, onAvailability = null,
            reviewChecklist = null, reviewDocuments = null, initiallyOpen = false } = {}) {
            state.replies ||= {}; state.message ||= ''; state.area ||= 'program';
            let generation = 0, expanded = false, busy = false, denied = false, retaining = false, disposed = false;
            let packet = null, repliesOnly = false, finished = false, after = '', stack = [], needsRefresh = false, refused = null;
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
                if (!beforeRead() || !beforeLeave()) return;
                if (expanded) {
                    generation++; expanded = false; packet = null; clearReceipt(); list.replaceChildren(); composer.replaceChildren();
                    content.hidden = true; toggle.setAttribute('aria-expanded', 'false'); return;
                }
                expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); await load();
            }, 'btn-outline-primary', 'bi-chat-left-text');
            toggle.setAttribute('aria-controls', identity); toggle.setAttribute('aria-expanded', 'false');
            if (label) toggle.setAttribute('aria-label', `${labels.title}: ${label}`);
            const status = node('p', { role: 'status', class: 'form-text', 'aria-atomic': 'true', tabindex: '-1' });
            const controls = node('fieldset', { class: 'border-0 p-0 m-0' });
            const retry = button('retry', () => sendCaptured());
            const check = button('check_receipt', checkCaptured);
            const pendingReference = node('p', { class: 'text-break' });
            const pendingArea = node('div', { class: 'inline-actions mb-3', hidden: true }, pendingReference, check, retry);
            const finder = node('details', { class: 'mb-3' }, node('summary', {}, labels.find_receipts));
            const result = node('div', { role: 'status', tabindex: '-1', class: 'text-break' });
            const input = node('input', { type: 'text', autocomplete: 'off', required: true, class: 'form-control',
                maxlength: 26, pattern: '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}' });
            const lookup = node('form', {}, node('label', { class: 'form-label' }, labels.reference, input),
                node('button', { type: 'submit', class: 'btn btn-outline-primary' }, labels.find_receipts), result);
            finder.addEventListener('toggle', () => {
                if (finder.open) finder.append(lookup);
                else clearReceipt();
            });
            function clearReceipt() {
                finder.open = false; lookup.remove(); input.value = ''; result.replaceChildren();
            }
            input.addEventListener('input', () => result.replaceChildren());
            lookup.addEventListener('submit', event => {
                event.preventDefault();
                if (!surfaceActive() || !expanded || controls.disabled || !finder.open) return;
                task(() => readReceipts(input.value.toUpperCase()));
            });
            const list = node('div'), composer = node('div');
            const refresh = button('refresh', () => load());
            const active = button('active', () => switchView(false));
            const completed = button('finished', () => switchView(true));
            const replies = staff ? null : button('replies', () => switchView(true, true));
            const previous = button('previous', () => movePage({ after: stack.at(-1), stack: stack.slice(0, -1) }));
            const next = button('next', () => movePage({ after: packet?.next_after, stack: [...stack, after] }));
            const content = node('section', { id: identity, class: 'record-form-section admission-change-panel mt-3', hidden: true,
                'aria-label': labels.title }, node('h3', { class: 'h5' }, labels.title),
            node('p', {}, staff ? labels.staff_help : labels.help),
            node('div', { class: 'inline-actions mb-3' }, active, completed, ...(replies ? [replies] : []), refresh), status, pendingArea, controls);
            controls.append(finder, list, node('nav', { class: 'inline-actions mb-3', 'aria-label': labels.pages }, previous, next), composer);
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
            function reset() { delete state.returnRequest; state.message = ''; state.replies = {}; state.pending = null; refused = null; }
            function privateFailure() {
                denied = true; generation++; reset(); packet = null; controls.replaceChildren(); pendingArea.replaceChildren();
                content.removeAttribute('data-private-confirmation-pending');
                content.querySelectorAll('button').forEach(item => { item.disabled = true; });
                toggle.disabled = true; onAvailability?.(false); announce('denied', true);
            }
            function sync() {
                controls.disabled = busy || !!state.pending || needsRefresh;
                retry.disabled = check.disabled = busy; pendingArea.hidden = !state.pending;
                pendingReference.textContent = state.pending ? labels.reference + ' · ' + state.pending.body.request_id : '';
                refresh.disabled = busy || !!state.pending; active.disabled = refresh.disabled; completed.disabled = refresh.disabled;
                toggle.disabled = refresh.disabled;
                onAvailability?.(!toggle.disabled);
                if (state.pending) content.setAttribute('data-private-confirmation-pending', 'true');
                else content.removeAttribute('data-private-confirmation-pending');
                active.setAttribute('aria-pressed', String(!finished)); completed.setAttribute('aria-pressed', String(finished && !repliesOnly));
                if (replies) {
                    replies.disabled = refresh.disabled;
                    replies.setAttribute('aria-pressed', String(repliesOnly));
                }
                previous.disabled = busy || !stack.length; next.disabled = busy || !packet?.next_after;
            }
            function dirty() { return !!state.message.trim() || Object.values(state.replies).some(value => value.trim()) || !!state.pending; }
            function beforeLeave(checking = false) {
                if (busy || state.pending) { announce(state.pending ? 'pending' : 'busy', true); return false; }
                if (checking) return true;
                if (dirty() && !window.confirm(labels.leave)) return false;
                if (dirty()) reset();
                return true;
            }
            async function movePage(target) {
                if (!await load(target) || !surfaceActive() || !expanded) return;
                const first = list.querySelector('[data-request-topic]');
                if (first) first.focus();
                else {
                    announce('empty');
                    status.focus();
                }
            }
            async function switchView(value, only = false) {
                if (busy || state.pending) return;
                await load({ finished: value, repliesOnly: only, after: '', stack: [] });
            }
            const eligibleAreas = data => data.application_status === 'submitted' ? data.areas.filter(area => !['offer', 'decision', 'withdrawal', 'matriculation'].includes(area))
                : data.application_status === 'accepted' ? data.areas.filter(area => ['entry_term', 'offer', 'fee'].includes(area))
                    : data.areas.filter(area => area === 'fee' || data.application_status === 'rejected' && area === 'decision'
                        || data.application_status === 'withdrawn' && area === 'withdrawal'
                        || data.application_status === 'matriculated' && area === 'matriculation');
            function valid(data, target) {
                return data?.application_id === applicationId && data.channel === (staff ? 'staff' : 'owner') &&
                    data.finished === target.finished && (data.replies_only ?? false) === target.repliesOnly && data.after === (target.after || null) &&
                    Array.isArray(data.items) && data.items.length <= 10 &&
                    Number.isSafeInteger(data.application_revision) && data.application_revision >= 0 &&
                    ['submitted', 'accepted', 'rejected', 'withdrawn', 'matriculated'].includes(data.application_status) && referenceId(data.new_id) &&
                    Array.isArray(data.areas) && data.areas.length > 0 &&
                    data.areas.every(area => areas.includes(area)) &&
                    Array.isArray(data.requestable_areas) &&
                    data.requestable_areas.every(area => !staff && eligibleAreas(data).includes(area)) &&
                    (data.next_after === null || data.items.length === 10 && data.next_after === data.items.at(-1)?.id) &&
                    data.items.every((item, index) => validItem(item, target.finished) &&
                        (!target.repliesOnly || item.status === 'closed') &&
                        (index ? item.id < data.items[index - 1].id : !target.after || item.id < target.after));
            }
            function validItem(item, resolved) {
                return item && referenceId(item.id) && areas.includes(item.area) &&
                    ['requested', 'closed', 'cancelled'].includes(item.status) && (item.status !== 'requested') === resolved &&
                    typeof item.message === 'string' && recorded(item.created_at) &&
                    (resolved ? item.version === 1 && typeof item.resolution === 'string' && recorded(item.resolved_at)
                        : item.version === 0 && item.resolution === null && item.resolved_at === null) &&
                    typeof item.application_changed === 'boolean' && typeof item.owner_changed === 'boolean'
                    && (staff || !item.owner_changed);
            }
            async function load(candidate = { finished, after, stack }, captured = null) {
                if (busy || !surfaceActive() || !expanded || (state.pending && captured !== state.pending)) return;
                clearReceipt();
                const ticket = ++generation; busy = true; sync(); status.textContent = labels.loading;
                const target = { finished, repliesOnly, ...candidate };
                let returnFocus = null;
                try {
                    const query = new URLSearchParams({ finished: target.finished ? '1' : '0' });
                    if (target.repliesOnly) query.set('replies_only', '1');
                    if (target.after) query.set('after', target.after);
                    const data = await request(`${base}?${query}`);
                    if (!alive(ticket)) return;
                    if (!valid(data, target)) { privateFailure(); return; }
                    packet = data; finished = target.finished; repliesOnly = target.repliesOnly; after = target.after || ''; stack = [...(target.stack || [])];
                    if (captured) {
                        state.pending = null;
                        if (captured.path === 'request/') state.message = '';
                        else delete state.replies[captured.body.request_id];
                    }
                    const returning = staff && state.returnRequest;
                    const returnIndex = returning ? packet.items.findIndex(item => item.id === returning.id
                        && item.area === returning.area && item.status === 'requested'
                        && item.owner_changed === returning.ownerChanged) : -1;
                    if (returning && returnIndex < 0) delete state.replies[returning.id];
                    needsRefresh = false; render();
                    if (!finished && !after) onActiveChange?.(packet.items.length > 0);
                    if (captured) {
                        status.classList.add('text-break');
                        status.textContent = labels.saved + ' ' + labels.reference + ' · ' + captured.body.request_id;
                        status.setAttribute('role', 'status'); status.focus();
                    }
                    else if (returning) {
                        delete state.returnRequest;
                        const reply = list.children[returnIndex]?.querySelector('textarea');
                        if (reply) {
                            status.textContent = '';
                            returnFocus = reply;
                        } else {
                            announce('request_changed', true);
                            returnFocus = status;
                        }
                    }
                    else if (refused) announce('unavailable', true);
                    else {
                        status.setAttribute('role', 'status');
                        status.textContent = '';
                    }
                    return true;
                } catch (error) {
                    if (!alive(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) privateFailure();
                    else announce(captured ? 'refresh_pending' : 'load_failed', true);
                } finally {
                    busy = false;
                    if (alive(ticket)) {
                        sync();
                        returnFocus?.focus();
                    }
                }
            }
            function threadCard(item) {
                const card = node('article', { class: 'admission-change-card bg-white border rounded mb-3' },
                    node('h4', { class: 'h6', tabindex: '-1', 'data-request-topic': item.area }, labels[item.area]),
                    node('p', { class: 'text-break' }, labels.reference + ' · ' + item.id), node('p', { class: 'fw-semibold' }, labels[item.status]),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, item.message),
                    node('p', { class: 'form-text text-break' }, `${labels.created}: ${item.created_at}`));
                if (item.application_changed) card.append(node('p', { class: 'alert alert-info' }, labels.changed));
                if (staff && item.owner_changed) card.append(node('p', { class: 'alert alert-info' }, labels.owner_changed));
                if (item.resolution) card.append(node('p', { class: 'fw-semibold' }, labels.reply),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, item.resolution),
                    node('p', { class: 'form-text text-break' }, `${labels.resolved}: ${item.resolved_at}`));
                return card;
            }
            async function readThread(reference, receipts, current, output) {
                if (busy || state.pending || !finder.open || !output.isConnected) return;
                const ticket = generation;
                busy = true; sync(); output.textContent = labels.loading;
                try {
                    const data = await request(base + 'thread/', 'POST', { request_id: reference });
                    if (!alive(ticket) || !finder.open || !output.isConnected || input.value.toUpperCase() !== reference) return;
                    const item = data?.item;
                    if (data?.application_id !== applicationId || data.channel !== (staff ? 'staff' : 'owner')
                        || !validItem(item, item?.status !== 'requested') || item.id !== reference || item.area !== receipts[0].area
                        || item.version < current.version || (item.version === current.version && item.status !== current.status)
                        || (staff ? item.status !== 'closed' || item.resolved_at !== receipts[0].at
                            : item.created_at !== receipts[0].at || (receipts.length === 2
                                && (item.status !== 'cancelled' || item.resolved_at !== receipts[1].at)))) {
                        privateFailure();
                        return;
                    }
                    const card = threadCard(item);
                    card.querySelector('h4').removeAttribute('data-request-topic');
                    output.replaceChildren(card);
                    card.querySelector('h4').focus();
                } catch (error) {
                    if (!alive(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) privateFailure();
                    else if (finder.open && output.isConnected) {
                        output.textContent = labels.retry_thread;
                        output.focus();
                    }
                } finally { busy = false; if (alive(ticket)) sync(); }
            }
            async function checkCaptured() {
                if (state.pending) await readReceipts(state.pending.body.request_id, state.pending);
            }
            async function readReceipts(reference, captured = null) {
                if (busy || !surfaceActive() || !expanded || state.pending && state.pending !== captured) return;
                const ticket = generation;
                const action = captured?.path.slice(0, -1);
                const expected = outcome[captured?.path];
                const output = captured ? status : result;
                busy = true; sync(); output.textContent = labels.checking;
                let confirmed = false;
                try {
                    const data = await request(base + 'receipts/', 'POST',
                        captured ? { ...captured.body, action } : { request_id: reference });
                    if (!alive(ticket) || (!captured && (!finder.open || input.value.toUpperCase() !== reference))) return;
                    const valid = Array.isArray(data?.items) && data.items.length > 0
                        && data.items.length <= (captured || staff ? 1 : 2)
                        && data.items.every((item, index) => item?.application_id === applicationId && item.request_id === reference
                            && item.status === (captured ? expected : staff ? 'closed' : index === 0 ? 'requested' : 'cancelled')
                            && item.area === data.items[0].area
                            && areas.includes(item.area)
                            && (!captured || item.area === captured.area)
                            && recorded(item.at));
                    if (!valid) { output.textContent = labels.no_receipt; output.focus(); return; }
                    const current = data.current;
                    if (!captured && (!current || !['requested', 'closed', 'cancelled'].includes(current.status)
                        || current.version !== (current.status === 'requested' ? 0 : 1)
                        || (data.items.at(-1).status !== 'requested' && current.status !== data.items.at(-1).status))) {
                        privateFailure();
                        return;
                    }
                    if (captured) {
                        confirmed = true; needsRefresh = true;
                    } else {
                        result.replaceChildren(...data.items.map(item => node('p', {},
                            [item.status === 'requested' ? labels.sent : labels[item.status], labels[item.area],
                                (window.campusTime ? window.campusTime.recordText(item.at) : new Date(item.at).toLocaleString()), reference].join(' · '))),
                            node('p', {}, labels.current_follow_up_status + ' · ' + labels[current.status]));
                        const thread = node('div', { tabindex: '-1', class: 'mt-2' });
                        result.append(button('read_thread', () => readThread(reference, data.items, current, thread)), thread);
                        result.focus();
                    }
                } catch (error) {
                    if (!alive(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) privateFailure();
                    else if (captured || finder.open) { output.textContent = labels.no_receipt; output.focus(); }
                } finally { busy = false; if (alive(ticket)) sync(); }
                if (confirmed && alive(ticket)) await load({ finished, after, stack }, captured);
            }
            async function sendCaptured() {
                if (busy || !state.pending || !surfaceActive() || !expanded) return;
                const captured = state.pending, ticket = generation; busy = true; sync(); status.textContent = labels.saving;
                let accepted = false;
                try {
                    const saved = await request(base + captured.path, 'POST', captured.body);
                    if (!alive(ticket)) return;
                    if (saved?.application_id !== applicationId || saved.area !== captured.area
                        || saved.application_revision !== captured.body.application_revision
                        || saved.id !== captured.body.request_id || saved.status !== outcome[captured.path]
                        || saved.version !== (captured.path === 'request/' ? 0 : captured.body.version + 1)) {
                        announce('failed', true);
                        return;
                    }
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
                const area = body.area ?? source.items.find(item => item.id === body.request_id)?.area;
                if (!areas.includes(area)) return;
                clearReceipt(); refused = null; state.pending = { path, area, body: { ...body } }; return sendCaptured();
            }
            function textField(form, key, value, update) {
                const id = `admission-change-field-${++sequence}`;
                const input = node('textarea', { id, class: 'form-control', rows: '3', maxlength: '1000', required: true, value });
                const help = node('p', { id: `${id}-help`, class: 'form-text' }, labels[staff ? 'reply_help' : 'privacy']);
                input.setAttribute('aria-describedby', help.id);
                input.addEventListener('input', () => { if (input.isConnected && surfaceActive()) update(input.value); });
                form.append(node('label', { for: id, class: 'form-label' }, labels[key]), input, help); return input;
            }
            function applicantReview(host, topic) {
                const open = { documents: reviewDocuments, checklist: reviewChecklist, answers: reviewAnswers, offer: reviewOffer, fee: reviewFee }[topic];
                if (staff || !open || topic === 'fee' && !packet.areas.includes(topic)) return;
                const shortcut = button('open_' + topic, async () => {
                    if (!busy && !state.pending && !needsRefresh && expanded && host.contains(shortcut)) await open(shortcut);
                }, 'btn-outline-secondary mb-2');
                host.append(shortcut);
            }
            function render() {
                list.replaceChildren(); composer.replaceChildren();
                const source = packet;
                const eligible = eligibleAreas(packet);
                if (refused) {
                    const available = refused.path === 'request/' ? packet.requestable_areas.includes(refused.body.area) :
                        packet.items.some(item => item.id === refused.body.request_id && item.status === 'requested');
                    if (available) refused = null;
                    else if (refused.path !== 'cancel/' && !(refused.path === 'request/' && !finished &&
                        eligible.length && packet.areas.includes(refused.body.area))) {
                        const draft = node('textarea', { class: 'form-control mb-3', readonly: true, rows: '3',
                            'aria-label': labels.unsent, value: refused.body.message });
                        composer.append(node('p', { class: 'form-text' }, labels.unavailable), draft);
                    }
                }
                if (!packet.items.length) list.append(node('p', {}, labels.empty));
                packet.items.forEach(item => {
                    const card = threadCard(item);
                    if (['answers', 'checklist', 'documents', 'offer', 'fee', 'decision', 'withdrawal', 'matriculation'].includes(item.area)) {
                        card.append(node('p', { class: 'form-text' }, labels[item.area + '_help']));
                    }
                    applicantReview(card, item.area);
                    if (item.status === 'requested') {
                        if (staff) {
                            const form = node('form', { class: 'record-form' });
                            const input = textField(form, 'reply', state.replies[item.id] || '', value => { state.replies[item.id] = value; });
                            form.append(node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, labels.close));
                            form.addEventListener('submit', event => { event.preventDefault();
                                if (form.isConnected && surfaceActive() && !controls.disabled && form.reportValidity()) task(() => capture('close/', { request_id: item.id, version: item.version,
                                    application_revision: source.application_revision, message: input.value }, source)); });
                            const history = ['decision', 'withdrawal', 'matriculation'].includes(item.area);
                            if (history || packet.application_status === 'submitted'
                                || packet.application_status === 'accepted' && ['entry_term', 'offer'].includes(item.area)) {
                                const [correct, label, inline] = {
                                    program: [correctProgram, 'correct_program'],
                                    entry_term: packet.application_status === 'accepted'
                                        ? [deferEntry, 'defer_entry'] : [correctEntry, 'correct_entry'],
                                    answers: [reviewAnswers, 'review_answers', true],
                                    checklist: [reviewChecklist, 'review_checklist', true],
                                    documents: [reviewDocuments, 'review_documents', true],
                                    fee: [null],
                                    decision: [reviewHistory, 'review_history'],
                                    withdrawal: [reviewHistory, 'review_history'],
                                    matriculation: [reviewMatriculation, 'review_matriculation'],
                                    offer: [reviewOffer, 'review_offer', true],
                                }[item.area];
                                if (correct) {
                                    card.append(button(label, async () => {
                                        if (busy || state.pending || needsRefresh || packet !== source || (!inline && !beforeOpen())) return;
                                        if (history) state.returnRequest = {
                                            id: item.id, area: item.area, ownerChanged: item.owner_changed, after, stack: [...stack],
                                        };
                                        retaining = true;
                                        try {
                                            await correct();
                                        } finally {
                                            if (container.isConnected) {
                                                retaining = false;
                                                delete state.returnRequest;
                                            }
                                        }
                                    }), node('p', { class: 'form-text mt-2' }, history ? labels.history_return : inline ? labels.review_help : labels.retained));
                                }
                            }
                            card.append(form);
                        } else card.append(button('cancel', () => capture('cancel/', { request_id: item.id, version: item.version,
                            application_revision: source.application_revision, message: labels.cancel_reason }, source), 'btn-outline-secondary'));
                    }
                    list.append(card);
                });
                if (!staff && !finished) {
                    if (refused?.path === 'request/' && !packet.areas.includes(refused.body.area)) {
                        const discard = button('discard_unavailable', () => {
                            if (controls.disabled || packet !== source || !composer.contains(discard)
                                || !window.confirm(labels.confirm_discard)) return;
                            state.message = '';
                            refused = null;
                            status.textContent = '';
                            render();
                            (composer.querySelector('select') || active).focus();
                        });
                        composer.append(discard);
                        return;
                    }
                    if (!eligible.length) {
                        composer.append(node('p', {}, labels.closed_application));
                        if (state.message && !refused) composer.append(node('textarea', {
                            class: 'form-control mb-3', readonly: true, rows: '3',
                            'aria-label': labels.unsent, value: state.message,
                        }));
                        return;
                    }
                    const form = node('form', { class: 'record-form admission-change-card bg-white border rounded' }, node('h4', { class: 'h6' }, labels.new));
                    const id = `admission-change-area-${++sequence}`;
                    if (!eligible.includes(state.area) && !state.message) state.area = eligible[0];
                    if (eligible.length === 1 && eligible[0] === 'fee') {
                        composer.append(node('p', { class: 'form-text' }, labels.fee_only));
                    }
                    const topics = eligible.includes(state.area) ? eligible : [state.area, ...eligible];
                    const area = node('select', { id, class: 'form-select mb-3' },
                        topics.map(value => node('option', { value }, labels[value])));
                    area.value = state.area; area.addEventListener('change', () => { state.area = area.value; });
                    form.append(node('label', { for: id, class: 'form-label' }, labels.area), area);
                    const hint = node('p', { id: id + '-hint', class: 'form-text', role: 'status' });
                    const review = node('div');
                    const send = node('button', { type: 'submit', class: 'btn btn-primary' }, labels.send);
                    const explain = () => {
                        review.replaceChildren();
                        applicantReview(review, area.value);
                        send.disabled = !packet.requestable_areas.includes(area.value);
                        hint.textContent = send.disabled ? labels.topic_unavailable
                            : packet.application_status === 'accepted' && area.value === 'entry_term'
                                ? labels.defer_help : labels[area.value + '_help'] || '';
                        hint.hidden = !hint.textContent;
                    };
                    area.setAttribute('aria-describedby', hint.id);
                    area.addEventListener('change', explain);
                    explain();
                    form.append(hint, review);
                    const input = textField(form, 'message', state.message, value => { state.message = value; });
                    form.append(send);
                    form.addEventListener('submit', event => { event.preventDefault();
                        if (form.isConnected && surfaceActive() && !controls.disabled && !send.disabled && form.reportValidity()) task(() => capture('request/', { request_id: source.new_id, area: area.value,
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
            if (staff && initiallyOpen && state.returnRequest) {
                after = state.returnRequest.after;
                stack = state.returnRequest.stack;
            }
            if (initiallyOpen) { expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); task(() => load()); }
            async function openList(only, topic = null) {
                if (!surfaceActive() || busy || state.pending || !beforeRead()) return;
                expanded = true;
                content.hidden = false;
                toggle.setAttribute('aria-expanded', 'true');
                if (await load({ finished: only, repliesOnly: only, after: '', stack: [] }) && surfaceActive() && expanded) {
                    if (topic && !staff) {
                        const area = composer.querySelector('select');
                        if (state.message || refused) {
                            if (state.message && !refused && state.area !== topic) announce('topic_draft');
                            (area || status).focus();
                            return;
                        }
                        const existing = Array.from(list.querySelectorAll('[data-request-topic]'))
                            .find(heading => heading.dataset.requestTopic === topic);
                        if (existing) {
                            existing.focus();
                            return;
                        }
                        if (!area || !eligibleAreas(packet).includes(topic)) {
                            announce('topic_changed', true);
                            status.focus();
                            return;
                        }
                        area.value = topic;
                        area.dispatchEvent(new Event('change'));
                        area.focus();
                    } else (only ? replies : active).focus();
                }
            }
            return { beforeLeave, refresh: load, openTopic: topic => openList(false, topic),
                openActive: () => openList(false), openReplies: () => openList(true), open: async () => {
                if (!surfaceActive()) return;
                if (!expanded) { expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); await load(); }
                toggle.focus();
            } };
        },
    });
})();
