/* Private working appointments retain one exact command through its required current read. */
(() => {
    'use strict';
    let sequence = 0;
    window.createAdvisingAppointments = ({ node, request, labels: t }) => ({
        mount(container, endpoint, { student, pursuit, owner = false, portal = false, selectedAppointment = null, onBack = null, onDenied = null } = {}) {
            const root = node('section', { class: 'advising-appointments', 'aria-label': t.title });
            const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }), editor = node('div'), content = node('div'), policyInfo = node('div');
            const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', id: `appointments-status-${++sequence}`, class: 'form-text text-break' });
            const fields = node('fieldset', { class: 'border-0 p-0 m-0' }, node('legend', { class: 'visually-hidden' }, t.title), editor, content);
            let view = { finished: false, after: null, stack: [] }, packet = null, draft = null, pending = null, child = null;
            let failedPage = null;
            let busy = false, needsRefresh = false, refused = false, disposed = false, denied = false, generation = 0;
            const live = () => !disposed && !denied && window.privateWorkflowActive(root);
            const current = ticket => live() && generation === ticket;
            const announce = (key, alert = true) => { status.textContent = t[key]; status.setAttribute('role', alert ? 'alert' : 'status'); status.focus({ preventScroll: true }); };
            const button = (label, run, icon = 'arrow-right', primary = false) => {
                const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${portal ? primary ? 'campus-button' : 'campus-button-outline' : primary ? 'btn-primary' : 'btn-outline-primary'}` },
                    node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
                control.addEventListener('click', () => {
                    if (!live() || !control.isConnected || control.disabled) return;
                    Promise.resolve().then(run).catch(() => { if (live()) announce('failure'); });
                }); return control;
            };
            function beforeLeave() {
                if (!live()) return true;
                if (pending) { announce('pending'); return false; }
                return (child?.beforeLeave?.() ?? true) && (!draft || window.confirm(t.leave));
            }
            function discard() {
                if (!live() || busy || pending || needsRefresh || !window.confirm(t.discard)) return;
                draft = null; refused = false; draw(); announce('discarded', false);
            }
            const refresh = button(t.refresh, () => load(view), 'arrow-clockwise');
            const retryPage = button(t.retry_page, () => failedPage && changePage(failedPage), 'arrow-clockwise');
            const switcher = button(t.finished, () => changePage({ finished: !view.finished, after: null, stack: [] }), 'archive');
            const previous = button(t.previous, () => changePage({ ...view, after: view.stack.at(-1), stack: view.stack.slice(0, -1) }), 'arrow-left');
            const more = button(t.more, () => changePage({ ...view, after: packet.next_after, stack: [...view.stack, view.after] }));
            const add = button(t.schedule, () => begin(null, 'schedule'), 'calendar2-plus', true);
            const receipt = node('div', { class: 'mb-3 text-break' });
            const comparison = node('div', { class: 'text-break' });
            const local = time => `${time.start.replace('T', ' ')} – ${time.end.slice(11)} · ${time.timezone}`;
            const check = button(t.receipt_check, () => readPending(), 'search');
            const finder = node('details', { class: 'mb-3' }, node('summary', {}, t.receipt_find));
            const references = body => [body.appointment_id, body.operation_id ?? body.appointment_id];
            const idPattern = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/;
            const findForm = node('form', { class: 'mt-2' });
            const lookup = [t.receipt_appointment, t.receipt_reference].map(label => {
                const id = `appointment-reference-${++sequence}`;
                const input = node('input', { id, class: 'form-control mb-2', required: true,
                    maxlength: 26, pattern: idPattern.source, autocomplete: 'off', spellcheck: 'false' });
                findForm.append(node('label', { for: id, class: 'form-label' }, label), input);
                return input;
            });
            const findSubmit = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, t.receipt_check);
            findForm.append(findSubmit); finder.append(findForm);
            findForm.addEventListener('submit', event => {
                event.preventDefault();
                if (live() && !busy && !pending && !child && findForm.reportValidity()) {
                    void readReceipt(...lookup.map(input => input.value));
                }
            });
            const retry = button(t.retry, () => send(), 'arrow-clockwise');
            if (onBack) controls.append(button(t.back_calendar, () => beforeLeave() && onBack(), 'arrow-left'));
            controls.append(refresh, ...(selectedAppointment ? [] : [switcher, previous, more, retryPage]), ...(owner ? [] : [add]));
            if (owner && !selectedAppointment) {
                const labels = JSON.parse(document.getElementById('advising-availability-labels').textContent);
                const book = button(labels.book, async () => {
                    if (!beforeLeave()) return;
                    draft = null; finder.open = false; finder.hidden = true; receipt.replaceChildren(); controls.hidden = true; editor.replaceChildren(); content.replaceChildren(); policyInfo.replaceChildren();
                    child = window.createAdvisingAvailability({ node, request, labels }).book(content, endpoint, {
                        back: () => { child = null; controls.hidden = false; void load(view); },
                    });
                }, 'calendar2-plus', true); book.dataset.ownerBooking = ''; controls.append(book);
                controls.append(button(labels.booking_receipt_find, () => {
                    if (!beforeLeave()) return;
                    draft = null; finder.open = false; finder.hidden = true; receipt.replaceChildren(); controls.hidden = true; editor.replaceChildren(); content.replaceChildren(); policyInfo.replaceChildren();
                    child = window.createAdvisingAvailability({node,request,labels}).book(content,endpoint,{
                        receiptOnly:true, back:() => {child = null; controls.hidden = false; void load(view);},
                    });
                }, 'search'));
            }
            if (!selectedAppointment) controls.append(button(t.calendar, () => {
                if (!beforeLeave()) return;
                draft = null; finder.open = false; finder.hidden = true; receipt.replaceChildren(); controls.hidden = true; editor.replaceChildren(); content.replaceChildren(); policyInfo.replaceChildren();
                child = window.createAdvisingAppointmentCalendar({ node, request, labels: t }).mount(content, endpoint + 'calendar/', {
                    owner, portal, detailEndpoint: () => endpoint,
                    onDenied: () => deny(),
                    onBack: () => { child = null; controls.hidden = false; void load(view); },
                });
            }, 'calendar3'));
            root.append(node('h3', { class: 'h5' }, t.title), node('p', { class: 'form-text' }, t.intro), controls, finder, status, check, retry, receipt, policyInfo, fields); container.append(root);
            function sync() {
                if (!live()) return;
                fields.disabled = busy || !!pending || needsRefresh;
                controls.querySelectorAll('button').forEach(control => { control.disabled = busy || !!pending || needsRefresh; });
                refresh.disabled = busy || !!pending;
                switcher.lastChild.textContent = view.finished ? t.active : t.finished;
                more.hidden = !packet?.next_after; previous.hidden = !view.stack.length;
                retryPage.hidden = failedPage === null;
                add.hidden = owner || !packet?.can_schedule || draft?.action === 'schedule';
                const book = controls.querySelector('[data-owner-booking]'); if (book) book.hidden = !packet?.can_book;
                retry.disabled = busy;
                check.hidden = !pending; check.disabled = busy;
                retry.hidden = !pending || !!pending.verified;
                check.lastChild.textContent = pending?.verified ? t.refresh : t.receipt_check;
                finder.hidden = !!pending || !!child;
                [...lookup, findSubmit].forEach(control => { control.disabled = busy; });
                const compare = receipt.querySelector('button');
                if (compare) compare.disabled = busy || !!pending;
                root.toggleAttribute('data-private-confirmation-pending', !!pending);
            }
            function deny() {
                denied = true; generation++; pending = null; draft = null; packet = null; child = null;
                root.replaceChildren(status); root.removeAttribute('data-private-confirmation-pending'); announce('denied');
                try { onDenied?.(); } catch { /* Private details have already been cleared. */ }
            }
            function valid(data, target) {
                const time = window.advisingTime;
                return data && typeof student === 'string' && typeof pursuit === 'string'
                    && data.student_id === student && data.pursuit_id === pursuit
                    && window.matchesAdvisingPage(data, target, selectedAppointment, status => status !== 'scheduled') &&
                    typeof data.new_id === 'string' && typeof data.timezone === 'string' && typeof data.can_schedule === 'boolean' &&
                    (!owner || !data.can_schedule) && Array.isArray(data.hosts) && data.hosts.length <= 50 &&
                    data.hosts.every(host => host && typeof host.advisor_person_id === 'string' && typeof host.name === 'string' && typeof host.starts_on === 'string' && (host.ends_on === null || typeof host.ends_on === 'string')) &&
                    data.items.every(item => item && typeof item.id === 'string' && Number.isSafeInteger(item.version) && item.version >= 0 &&
                        ['scheduled', 'cancelled', 'held', 'no_show'].includes(item.status) && time(item.time) && typeof item.message === 'string' && typeof item.host_name === 'string' &&
                        typeof item.new_operation === 'string' && ['can_act', 'can_reschedule', 'can_correct', 'cancel_only'].every(key => typeof item[key] === 'boolean') &&
                        window.advisingAppointmentHistory(item) && item.changes.every(change => change && typeof t.actions[change.action] === 'string' &&
                            window.advisingInstant(change.at) && typeof change.message === 'string' && (change.time === null || time(change.time))));
            }
            async function changePage(target) { if (beforeLeave()) await load(target, null, true); }
            async function load(target = view, accepted = null, discardDraft = false) {
                if (!live() || busy || pending && accepted !== pending) return;
                failedPage = null;
                comparison.replaceChildren();
                const ticket = ++generation; busy = true; sync(); status.textContent = t.loading; status.setAttribute('role', 'status');
                try {
                    const data = await request(endpoint + 'list/', 'POST', { finished: target.finished, after: target.after, ...(selectedAppointment ? { appointment_id: selectedAppointment } : {}) });
                    if (!current(ticket)) return;
                    if (!valid(data, target)) { deny(); return; }
                    if (accepted) { pending = null; draft = null; refused = false; }
                    else if (discardDraft) { draft = null; refused = false; }
                    if (draft) {
                        if (draft.action === 'schedule') {
                            if (refused) {
                                draft.obsolete = data.items.some(item => item.id === draft.id);
                                if (!draft.obsolete) draft.id = data.new_id;
                            }
                        } else {
                            const item = data.items.find(item => item.id === draft.id);
                            if (item) { draft.version = item.version; draft.operation = item.new_operation; }
                        }
                    }
                    packet = data; view = { ...target, stack: [...target.stack] }; needsRefresh = false; draw();
                    if (accepted) announce(accepted.body.action ? 'changed' : 'saved', false);
                    else if (discardDraft) announce('page_loaded', false);
                    else if (refused) announce('retained'); else status.textContent = '';
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else if (discardDraft) {
                        failedPage = target;
                        announce('page_failed');
                    } else announce(accepted ? 'refresh_pending' : 'load_failed');
                } finally { busy = false; if (current(ticket)) sync(); }
            }
            const receiptRefs = (id, reference) => node('p', {}, t.receipt_appointment + ' ',
                node('code', {}, id), node('br'), t.receipt_reference + ' ', node('code', {}, reference));
            const outcomes = { schedule: 'scheduled', reschedule: 'scheduled', cancel: 'cancelled',
                held: 'held', no_show: 'no_show', correct_held: 'held', correct_no_show: 'no_show' };
            function matchesResult(data, body) {
                const action = body.action ?? 'schedule';
                return data?.id === body.appointment_id && data.status === outcomes[action]
                    && data.version === (action === 'schedule' ? 0 : body.version + 1);
            }
            const sameTime = (a, b) => a === b || window.advisingTime(a) && window.advisingTime(b)
                && ['start', 'end', 'timezone', 'starts_at', 'ends_at'].every(key => a[key] === b[key]);
            function verifiedCurrent(original, result) {
                const item = result?.current;
                if (!item || !['student_id', 'pursuit_id', 'id', 'operation_id', 'action', 'version', 'status', 'recorded_at']
                    .every(key => original[key] === result[key]) || !sameTime(original.time, result.time)
                    || item.student_id !== student || item.pursuit_id !== pursuit || item.id !== original.id
                    || !Number.isSafeInteger(item.version) || item.version < original.version || item.version > 16
                    || !window.advisingInstant(item.updated_at) || item.updated_at < original.recorded_at
                    || !window.advisingTime(item.time) || !['scheduled', 'cancelled', 'held', 'no_show'].includes(item.status)) return false;
                if (item.version === original.version) return item.status === original.status
                    && item.updated_at === original.recorded_at && (!original.time || sameTime(item.time, original.time));
                return original.status === 'scheduled' || ['held', 'no_show'].includes(original.status)
                    && ['held', 'no_show'].includes(item.status);
            }
            async function compareReceipt(original) {
                if (!live() || busy || pending || child || !receipt.contains(comparison)) return;
                const ticket = ++generation;
                comparison.replaceChildren();
                busy = true; sync(); announce('receipt_loading', false);
                try {
                    const result = await request(endpoint + `${original.id}/receipts/${original.operation_id}/?compare=1`, 'GET');
                    if (!current(ticket)) return;
                    if (!verifiedCurrent(original, result)) return deny();
                    const item = result.current;
                    const heading = node('h4', { class: 'h6', tabindex: '-1' }, t.comparison);
                    comparison.append(node('section', { class: 'border rounded p-3 mt-2', 'aria-label': t.comparison },
                        heading, node('p', {}, item.version === original.version ? t.comparison_same : t.comparison_later),
                        node('p', {}, `${t.status[item.status]} · ${item.updated_at}`), node('p', {}, local(item.time))));
                    status.textContent = '';
                    heading.focus();
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) deny();
                    else announce('receipt_failed');
                } finally { busy = false; if (current(ticket)) sync(); }
            }
            async function readPending() {
                if (!pending || busy || !live()) return;
                const command = pending;
                if (command.verified) await load(command.target, command);
                else await readReceipt(...references(command.body), command);
            }
            async function readReceipt(id, reference, command = null) {
                const ticket = ++generation;
                let found = false;
                busy = true; sync(); announce('receipt_loading', false);
                if (!command) receipt.replaceChildren();
                try {
                    const data = await request(endpoint + `${id}/receipts/${reference}/`,
                        command ? 'POST' : 'GET', command?.body);
                    if (!current(ticket)) return;
                    const timed = ['schedule', 'reschedule'].includes(data?.action);
                    if (!data || data.id !== id || data.operation_id !== reference ||
                        data.student_id !== student || data.pursuit_id !== pursuit ||
                        !Object.hasOwn(outcomes, data.action) || data.status !== outcomes[data.action] ||
                        (command && (data.action !== (command.body.action ?? 'schedule')
                            || !matchesResult(data, command.body)
                            || timed && ['start', 'end', 'timezone'].some(key => data.time?.[key] !== command.body[key]))) ||
                        !Number.isSafeInteger(data.version) || data.version < 0 || data.version > 16 ||
                        (data.action === 'schedule') !== (data.version === 0) ||
                        !window.advisingInstant(data.recorded_at) ||
                        (timed ? !window.advisingTime(data.time) : data.time !== null)) {
                        deny(); return;
                    }
                    comparison.replaceChildren();
                    receipt.replaceChildren(node('section', { class: 'border rounded p-3', 'aria-label': t.receipt_title },
                        node('h4', { class: 'h6' }, t.receipt_title), receiptRefs(id, reference),
                        node('p', {}, `${t.actions[data.action]} · ${t.status[data.status]} · ${data.recorded_at}`),
                        ...(timed ? [node('p', {}, local(data.time))] : []),
                        node('p', { class: 'form-text' }, t.receipt_help),
                        button(t.compare, () => compareReceipt(data), 'arrow-clockwise')), comparison);
                    if (command) command.verified = true;
                    found = true; announce('receipt_verified', false);
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403].includes(error.status)) deny();
                    else announce(error.status === 404 ? 'receipt_missing'
                        : command && error.status === 409 ? 'receipt_conflict' : 'receipt_failed');
                } finally { busy = false; if (current(ticket)) sync(); }
                if (found && command && current(ticket)) await load(command.target, command);
            }
            async function send() {
                if (!live() || busy || !pending) return;
                const command = pending, ticket = generation; busy = true; sync(); status.textContent = t.saving; status.setAttribute('role', 'status');
                let accepted = false;
                try {
                    const result = await request(endpoint + command.path, 'POST', command.body);
                    if (!current(ticket)) return;
                    if (!matchesResult(result, command.body)) { announce('uncertain'); return; }
                    accepted = true;
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) { deny(); return; }
                    if ([400, 409, 410, 422].includes(error.status)) {
                        pending = null; refused = true; needsRefresh = true; announce('refused');
                        for (const field of Array.isArray(error.fields) ? error.fields : []) {
                            if (typeof field.field !== 'string') continue;
                            const input = root.querySelector(`form [name="${CSS.escape(field.field)}"]`);
                            if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', status.id); }
                        }
                    } else announce('uncertain');
                } finally { busy = false; if (current(ticket)) sync(); }
                if (accepted && current(ticket)) await load(command.target, command);
            }
            function allowed(item) {
                return [...(item.can_reschedule && !owner ? ['reschedule'] : []), ...(item.can_act ? ['cancel'] : []),
                    ...(item.can_act && !owner && !item.cancel_only ? ['held', 'no_show'] : []),
                    ...(item.can_correct && !owner ? [item.status === 'held' ? 'correct_no_show' : 'correct_held'] : [])];
            }
            function begin(item, action) {
                if (!live() || busy || pending || needsRefresh || draft && !beforeLeave()) return;
                draft = { action, id: item?.id || packet.new_id, message: '', start: item?.time.start || '', end: item?.time.end || '',
                    timezone: packet.timezone, host: packet.hosts[0]?.advisor_person_id || '', hostLabel: packet.hosts[0]?.name || '',
                    operation: item?.new_operation, version: item?.version, obsolete: false };
                refused = false; draw(); root.querySelector('form textarea')?.focus();
            }
            function formFor(parent, available) {
                const proposal = draft, source = packet;
                const form = node('form', { class: 'border rounded bg-white p-3 mb-3' });
                const inputs = node('fieldset', { class: 'border-0 p-0 m-0', disabled: !available }, node('legend', { class: 'h6' }, t[proposal.action]));
                if (!available) form.append(node('p', { class: 'form-text' }, t.unsent));
                if (proposal.action.startsWith('correct_')) inputs.append(node('p', { class: 'form-text' }, t.correction_help));
                const field = (key, label, type = 'textarea') => {
                    const id = `appointments-field-${++sequence}`;
                    const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name: key, class: 'form-control', required: true,
                        ...(type === 'textarea' ? { rows: '3', maxlength: '1000' } : { type }) }); input.value = proposal[key];
                    input.addEventListener('input', () => { if (form.isConnected && live() && draft === proposal) { proposal[key] = input.value; input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); } });
                    inputs.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input)); return input;
                };
                let host = null;
                if (proposal.action === 'schedule') {
                    const choices = [...packet.hosts];
                    if (!choices.some(item => item.advisor_person_id === proposal.host)) choices.push({ advisor_person_id: proposal.host, name: proposal.hostLabel });
                    host = node('select', { id: `appointments-host-${++sequence}`, name: 'host_person_id', class: 'form-select mb-3', required: true },
                        ...choices.map(item => node('option', { value: item.advisor_person_id }, item.starts_on ? `${item.name} · ${item.starts_on}${item.ends_on ? ` – ${item.ends_on}` : ''}` : item.name)));
                    host.value = proposal.host;
                    host.addEventListener('change', () => { if (form.isConnected && live() && draft === proposal) { proposal.host = host.value; proposal.hostLabel = host.selectedOptions[0]?.textContent || ''; } });
                    inputs.append(node('label', { for: host.id, class: 'form-label' }, t.host), host);
                }
                if (['schedule', 'reschedule'].includes(proposal.action)) {
                    inputs.append(node('p', { class: 'form-text' }, `${t.timezone}: ${proposal.timezone}`), node('p', { class: 'form-text' }, t.limits));
                    field('start', t.start, 'datetime-local'); field('end', t.end, 'datetime-local');
                }
                field('message', t.message);
                inputs.append(node('button', { type: 'submit', class: `btn ${portal ? 'campus-button' : 'btn-primary'}` }, proposal.action === 'schedule' ? t.save : t.confirm));
                form.append(inputs, button(t.keep, discard, 'arrow-left'));
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (!form.isConnected || !live() || busy || pending || needsRefresh || draft !== proposal || packet !== source || !available || !form.reportValidity()) return;
                    const body = { appointment_id: proposal.id, message: proposal.message };
                    if (['schedule', 'reschedule'].includes(proposal.action)) Object.assign(body, { start: proposal.start, end: proposal.end, timezone: proposal.timezone });
                    if (proposal.action === 'schedule') body.host_person_id = proposal.host;
                    else Object.assign(body, { operation_id: proposal.operation, version: proposal.version, action: proposal.action });
                    pending = { path: proposal.action === 'schedule' ? 'schedule/' : 'act/', body: structuredClone(body),
                        target: proposal.action === 'schedule' ? { finished: false, after: null, stack: [] } : { ...view, stack: [...view.stack] } };
                    receipt.replaceChildren(receiptRefs(...references(body)));
                    sync(); void send();
                }); parent.append(form);
            }
            function draw() {
                if (!live() || !packet) return;
                editor.replaceChildren(); content.replaceChildren();
                policyInfo.replaceChildren(window.advisingBookingPolicySummary(node, t, packet.booking_policy));
                if (packet.capacity_reached) policyInfo.append(node('p', { class: 'form-text', role: 'status' }, t.capacity_reached));
                if (!owner && !selectedAppointment && !packet.can_schedule) policyInfo.append(node('p', { class: 'form-text' }, t.unavailable));
                if (draft?.action === 'schedule') formFor(editor, packet.can_schedule && !draft.obsolete && packet.hosts.some(item => item.advisor_person_id === draft.host));
                let found = false;
                for (const item of packet.items) {
                    const box = node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' }, node('h4', { class: 'h6' }, item.host_name), node('p', { class: 'fw-semibold' }, local(item.time)),
                        node('p', {}, t.status[item.status]), node('p', { class: 'private-text', style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.message));
                    const changes = node('details', { class: 'mb-3' }, node('summary', { class: 'fw-semibold' }, t.history));
                    for (const change of item.changes) changes.append(node('div', { class: 'border-top pt-2 mt-2' }, node('p', { class: 'form-text' }, `${t.actions[change.action]} · ${change.at}`),
                        ...(change.time ? [node('p', {}, local(change.time))] : []), node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, change.message),
                        ...(change.booking_policy ? [window.advisingBookingPolicySummary(node, t, change.booking_policy, t.applied_policy)] : [])));
                    box.append(changes);
                    const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
                    for (const action of allowed(item)) actions.append(button(t[action], () => begin(item, action)));
                    if (item.cancel_only) box.append(node('p', { class: 'form-text' }, t.cancel_only));
                    if (!owner && item.version >= 10) box.append(node('p', { class: 'form-text' }, t.reschedule_limit));
                    box.append(actions);
                    if (draft?.id === item.id && draft.action !== 'schedule') { found = true; formFor(box, allowed(item).includes(draft.action)); }
                    content.append(box);
                }
                if (draft && draft.action !== 'schedule' && !found) formFor(editor, false);
                if (!packet.items.length) content.append(node('p', {}, t.empty)); sync();
            }
            const surface = root.closest('dialog, .offcanvas, .modal');
            const hiding = event => { if (live() && !beforeLeave()) event.preventDefault(); };
            const cancel = event => { if (pending && live()) { event.preventDefault(); event.stopImmediatePropagation(); announce('pending'); } };
            const navigation = event => { if (pending && live() && event.target.closest?.('button, a[href], input, select') && !root.contains(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); announce('pending'); } };
            const unloading = event => { if (live() && (pending || draft)) { event.preventDefault(); event.returnValue = ''; } };
            function exit() {
                disposed = true; generation++; pending = null; draft = null; packet = null; child = null; root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending');
                observer.disconnect(); surface?.removeEventListener('hide.bs.offcanvas', hiding); surface?.removeEventListener('hide.bs.modal', hiding); surface?.removeEventListener('cancel', cancel, true);
                document.removeEventListener('click', navigation, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exit);
            }
            const observer = new MutationObserver(() => { if (!root.isConnected) exit(); }); observer.observe(document.body, { childList: true, subtree: true });
            surface?.addEventListener('hide.bs.offcanvas', hiding); surface?.addEventListener('hide.bs.modal', hiding); surface?.addEventListener('cancel', cancel, true);
            document.addEventListener('click', navigation, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exit);
            void load(); return { beforeLeave };
        },
    });
})();
