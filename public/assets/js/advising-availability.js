/* Working availability and private owner self-booking. Drafts and retries stay in page memory. */
(() => {
    'use strict';
    let sequence = 0;
    window.advisingBookingPolicySummary = (node, t, policy, title = t.policy) => policy
        ? node('aside', { class: 'border rounded bg-white p-3 mb-3 text-break' }, node('h4', { class: 'h6' }, title),
            node('dl', { class: 'mb-0' }, ...[['maximum_active', 'policy_maximum'], ['notice_minutes', 'policy_notice'], ['horizon_days', 'policy_horizon']]
                .flatMap(([key, label]) => [node('dt', { class: 'form-text' }, t[label]), node('dd', {}, String(policy.rules[key]))]),
                ...[['student_class_mode', t.policy_classes], ['advisor_teaching_mode', t.policy_teaching]]
                    .flatMap(([key, label]) => title === t.policy || policy.rules[key] ? [node('dt', { class: 'form-text' }, label),
                        node('dd', {}, policy.rules[key] === 'block' ? t.class_block : t.class_allow)] : [])),
            ...(title === t.policy && [policy.rules.student_class_mode, policy.rules.advisor_teaching_mode].includes('block')
                ? [node('p', { class: 'form-text mb-0' }, t.class_help)] : []))
        : node('div');
    window.createAdvisingAvailability = ({ node, request, labels: t }) => {
        return {
            manage(container, endpoint, { portal = false, back = null, hostPerson = null } = {}) {
                const root = node('section', { class: 'advising-availability', 'aria-label': t.title });
                const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }), editor = node('div'), output = node('div'), recurringHost = node('div');
                const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', id: `availability-status-${++sequence}`, class: 'form-text text-break' });
                const fields = node('fieldset', { class: 'border-0 p-0 m-0' }, node('legend', { class: 'visually-hidden' }, t.title), editor, output);
                let view = { finished: false, after: null, stack: [] }, packet = null, creation = null, pending = null, refused = null;
                let failedPage = null;
                let busy = false, needsRefresh = false, disposed = false, denied = false, generation = 0, recurringEditor = null;
                const reasons = new Map();
                const active = () => !disposed && window.privateWorkflowActive(root);
                const live = () => active() && !denied;
                const current = ticket => live() && generation === ticket;
                const announce = (key, alert = true) => { status.textContent = t[key]; status.setAttribute('role', alert ? 'alert' : 'status'); status.focus({ preventScroll: true }); };
                const button = (label, run, icon = 'arrow-right', primary = false) => {
                    const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${portal ? primary ? 'campus-button' : 'campus-button-outline' : primary ? 'btn-primary' : 'btn-outline-primary'}` }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
                    control.addEventListener('click', () => {
                        if (!active() || !control.isConnected || control.disabled) return;
                        Promise.resolve().then(() => { if (active() && control.isConnected && !control.disabled) return run(); }).catch(() => { if (live()) announce('availability_failed'); });
                    }); return control;
                };
                const dirty = () => !!creation || [...reasons.values()].some(value => value.trim());
                function beforeLeave() {
                    if (!live()) return true;
                    if (pending) { announce('availability_pending'); return false; }
                    return (recurringEditor?.beforeLeave() ?? true) && (!dirty() || window.confirm(t.availability_leave));
                }
                const returnControl = back ? button(t.back_advisors, () => { if (beforeLeave()) { exit(); back(); } }, 'arrow-left') : null;
                const refresh = button(t.refresh, () => failedPage
                    ? load(failedPage.target, null, failedPage.discardDrafts) : load(view), 'arrow-clockwise');
                const switcher = button(t.finished, () => changePage({ finished: !view.finished, after: null, stack: [] }), 'archive');
                const previous = button(t.previous, () => changePage({ ...view, after: view.stack.at(-1), stack: view.stack.slice(0, -1) }), 'arrow-left');
                const more = button(t.more, () => changePage({ ...view, after: packet.next_after, stack: [...view.stack, view.after] }));
                const add = button(t.add, () => {
                    if (!live() || busy || pending || needsRefresh || !packet?.can_create) return;
                    creation ||= { id: packet.new_id, start: '', end: '', slot_minutes: 30, message: '', timezone: packet.timezone, obsolete: false };
                    draw(); editor.querySelector('input')?.focus();
                }, 'calendar2-plus', true);
                const recurring = button(t.recurring, () => {
                    if (!beforeLeave()) return;
                    creation = null; reasons.clear(); refused = null; controls.hidden = fields.hidden = true; status.textContent = '';
                    editor.replaceChildren(); output.replaceChildren();
                    recurringEditor = window.mountAdvisingRecurringAvailability({ root: recurringHost, node, request, labels: t,
                        endpoint, hostPerson: packet.host_person_id, timezone: packet.timezone, portal, onDenied: deny,
                        back: async () => { recurringEditor = null; recurringHost.replaceChildren(); controls.hidden = fields.hidden = false; await load(view); recurring.focus(); } });
                }, 'calendar2-week');
                const retry = button(t.retry, () => send(), 'arrow-clockwise');
                controls.append(...(returnControl ? [returnControl] : []), refresh, switcher, previous, more, add, recurring);
                root.append(node('h3', { class: 'h5' }, t.title), node('p', { class: 'form-text' }, t.intro), controls, status, retry, fields, recurringHost); container.append(root);
                function sync() {
                    if (!live()) return;
                    fields.disabled = busy || !!pending || needsRefresh || !!failedPage;
                    controls.querySelectorAll('button').forEach(control => {
                        control.disabled = busy || !!pending || needsRefresh || (!!failedPage && control !== returnControl);
                    });
                    refresh.disabled = busy || !!pending; switcher.lastChild.textContent = view.finished ? t.upcoming : t.finished;
                    previous.hidden = !view.stack.length; more.hidden = !packet?.next_after; add.hidden = !packet?.can_create || !!creation;
                    retry.hidden = !pending; retry.disabled = busy; root.toggleAttribute('data-private-confirmation-pending', !!pending);
                }
                function deny() {
                    denied = true; generation++; creation = null; reasons.clear(); pending = null; packet = null; refused = null; failedPage = null;
                    root.replaceChildren(...(returnControl ? [returnControl] : []), status); root.removeAttribute('data-private-confirmation-pending');
                    if (returnControl) returnControl.disabled = false;
                    announce('denied');
                }
                function valid(data, target) {
                    const time = window.advisingTime;
                    return data && data.finished === target.finished && data.after === target.after &&
                        /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(data.host_person_id ?? '') &&
                        data.host_person_id === (hostPerson ?? packet?.host_person_id ?? data.host_person_id) &&
                        Array.isArray(data.items) && data.items.length <= 10 && new Set(data.items.map(item => item?.id)).size === data.items.length &&
                        typeof data.host_name === 'string' && typeof data.new_id === 'string' && typeof data.timezone === 'string' && typeof data.can_create === 'boolean' &&
                        (data.next_after === null || typeof data.next_after === 'string') && data.items.every(item => item && typeof item.id === 'string' &&
                            ['open', 'closed'].includes(item.status) && Number.isSafeInteger(item.version) && item.version >= 0 && time(item.time) &&
                            Number.isSafeInteger(item.slot_minutes) && item.slot_minutes >= 5 && item.slot_minutes <= 120 && typeof item.message === 'string' &&
                            (item.close_reason === null || typeof item.close_reason === 'string'));
                }
                async function changePage(target) { if (beforeLeave()) await load(target, null, true); }
                async function load(target = view, accepted = null, discardDrafts = false) {
                    if (!live() || busy || pending && pending !== accepted) return;
                    const ticket = ++generation; busy = true; sync(); status.textContent = t.availability_loading; status.setAttribute('role', 'status');
                    try {
                        const data = await request(endpoint + 'list/', 'POST', { finished: target.finished, after: target.after });
                        if (!current(ticket)) return;
                        if (!valid(data, target)) { deny(); return; }
                        failedPage = null;
                        if (accepted) {
                            pending = null; refused = null;
                            if (accepted.kind === 'create') creation = null; else reasons.delete(accepted.body.window_id);
                        } else if (discardDrafts) { creation = null; reasons.clear(); refused = null; }
                        if (creation && refused?.kind === 'create') {
                            creation.obsolete = data.items.some(item => item.id === creation.id);
                            if (!creation.obsolete) creation.id = data.new_id;
                        }
                        packet = data; view = { ...target, stack: [...target.stack] }; needsRefresh = false; draw();
                        if (accepted) announce(accepted.kind === 'create' ? 'saved' : 'closed', false);
                        else if (refused) announce('availability_retained'); else status.textContent = '';
                    } catch (error) {
                        if (!current(ticket)) return;
                        if ([401, 403, 404].includes(error.status)) deny();
                        else {
                            if (!accepted) failedPage = { target, discardDrafts };
                            announce(accepted ? 'availability_current_failed' : 'availability_load_failed');
                        }
                    } finally { busy = false; if (current(ticket)) sync(); }
                }
                function capture(kind, body, source) {
                    if (!live() || busy || pending || needsRefresh || failedPage || packet !== source) return;
                    pending = { kind, path: kind === 'create' ? 'create/' : 'close/', body: structuredClone(body),
                        target: kind === 'create' ? { finished: false, after: null, stack: [] } : { ...view, stack: [...view.stack] } };
                    sync(); void send();
                }
                async function send() {
                    if (!live() || busy || !pending) return;
                    const command = pending, ticket = generation; busy = true; sync(); status.textContent = t.availability_saving; status.setAttribute('role', 'status');
                    let accepted = false;
                    try { await request(endpoint + command.path, 'POST', command.body); if (current(ticket)) accepted = true; }
                    catch (error) {
                        if (!current(ticket)) return;
                        if ([401, 403, 404].includes(error.status)) { deny(); return; }
                        if ([400, 409, 410, 422].includes(error.status)) {
                            pending = null; refused = command; needsRefresh = true; announce('availability_refused');
                            for (const field of Array.isArray(error.fields) ? error.fields : []) {
                                if (typeof field.field !== 'string') continue;
                                const form = command.kind === 'create' ? editor : output.querySelector(`[data-availability-form="${CSS.escape(command.body.window_id)}"]`);
                                const input = form?.querySelector(`[name="${CSS.escape(field.field)}"]`);
                                if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', status.id); }
                            }
                        } else announce('availability_uncertain');
                    } finally { busy = false; if (current(ticket)) sync(); }
                    if (accepted && current(ticket)) await load(command.target, command);
                }
                function field(form, key, label, value = '', type = 'textarea') {
                    const id = `availability-field-${++sequence}`;
                    const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name: key, class: 'form-control', required: true,
                        ...(type === 'textarea' ? { rows: '3', maxlength: '1000' } : { type }) }); input.value = value;
                    input.addEventListener('input', () => { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); });
                    form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input)); return input;
                }
                function discard(id = null) {
                    if (!live() || busy || pending || needsRefresh || !window.confirm(t.availability_discard)) return;
                    if (id === null) creation = null; else reasons.delete(id);
                    if (refused?.body.window_id === id || id === null && refused?.kind === 'create') refused = null;
                    draw(); announce('availability_discarded', false);
                }
                function draw() {
                    if (!live() || !packet) return;
                    const source = packet; editor.replaceChildren(); output.replaceChildren(node('h4', { class: 'h6' }, packet.host_name));
                    if (creation) {
                        const proposal = creation;
                        const form = node('form', { class: 'border rounded bg-white p-3 mb-3' });
                        const inputs = node('fieldset', { class: 'border-0 p-0 m-0', disabled: !packet.can_create || proposal.obsolete }, node('legend', { class: 'visually-hidden' }, t.add));
                        inputs.append(node('p', { class: 'form-text' }, `${t.timezone}: ${proposal.timezone}`), node('p', { class: 'form-text' }, t.limits));
                        const start = field(inputs, 'start', t.start, proposal.start, 'datetime-local'), end = field(inputs, 'end', t.end, proposal.end, 'datetime-local');
                        const minutes = field(inputs, 'slot_minutes', t.minutes, proposal.slot_minutes, 'number'); minutes.min = '5'; minutes.max = '120'; minutes.step = '1';
                        const message = field(inputs, 'message', t.instructions, proposal.message);
                        for (const input of [start, end, minutes, message]) input.addEventListener('input', () => {
                            if (live() && input.isConnected && creation === proposal) proposal[input.name] = input.name === 'slot_minutes' ? Number(input.value) : input.value;
                        });
                        inputs.append(node('button', { type: 'submit', class: `btn ${portal ? 'campus-button' : 'btn-primary'}` }, t.save));
                        form.append(inputs, button(t.discard_availability, () => discard(), 'x-circle'));
                        if (!packet.can_create || proposal.obsolete) form.append(node('p', { class: 'form-text' }, t.availability_unsent));
                        form.addEventListener('submit', event => {
                            event.preventDefault(); if (!form.isConnected || creation !== proposal || inputs.disabled || !form.reportValidity()) return;
                            capture('create', { window_id: proposal.id, start: proposal.start, end: proposal.end, timezone: proposal.timezone, slot_minutes: proposal.slot_minutes, message: proposal.message }, source);
                        }); editor.append(form);
                    }
                    const found = new Set();
                    const unsent = (parent, id) => {
                        parent.append(node('p', { class: 'form-text' }, t.availability_unsent));
                        const copy = field(parent, 'unsent', t.unsent_closure, reasons.get(id)); copy.readOnly = true;
                        parent.append(button(t.discard_availability, () => discard(id), 'x-circle'));
                    };
                    for (const item of packet.items) {
                        found.add(item.id);
                        const card = node('article', { 'data-availability-id': item.id, class: 'border rounded bg-white p-3 mb-3 text-break' },
                            node('h4', { class: 'h6' }, `${item.time.start.replace('T', ' ')} – ${item.time.end.slice(11)}`),
                            node('p', { class: 'form-text' }, `${item.time.timezone} · ${t.minutes}: ${item.slot_minutes}`),
                            node('p', {}, item.status === 'open' && item.expired ? t.expired : t.status[item.status]), node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.message));
                        if (item.close_reason) card.append(node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.close_reason));
                        if (item.status === 'open') {
                            const form = node('form', { 'data-availability-form': item.id });
                            const reason = field(form, 'message', t.reason, reasons.get(item.id) || '');
                            reason.addEventListener('input', () => { if (live() && form.isConnected) reasons.set(item.id, reason.value); });
                            form.append(node('button', { type: 'submit', class: `btn ${portal ? 'campus-button-outline' : 'btn-outline-primary'} mt-2` }, t.confirm_close));
                            form.addEventListener('submit', event => { event.preventDefault(); if (form.isConnected && form.reportValidity()) capture('close', { window_id: item.id, version: item.version, message: reason.value }, source); });
                            card.append(node('details', { open: reasons.has(item.id) }, node('summary', { class: 'fw-semibold' }, t.close), node('p', { class: 'form-text' }, t.close_help), form));
                        } else if (reasons.has(item.id)) unsent(card, item.id);
                        output.append(card);
                    }
                    for (const [id, reason] of reasons) if (!found.has(id) && reason.trim()) unsent(output, id);
                    if (!packet.items.length) output.append(node('p', {}, t.empty)); sync();
                }
                const surface = root.closest('dialog, .offcanvas, .modal');
                const hiding = event => { if (live() && !beforeLeave()) event.preventDefault(); };
                const cancelling = event => { if (live() && !beforeLeave()) { event.preventDefault(); event.stopImmediatePropagation(); } };
                const navigation = event => { if (live() && pending && event.target.closest?.('button, a[href], input, select') && !root.contains(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); announce('availability_pending'); } };
                const unloading = event => { if (live() && (pending || dirty())) { event.preventDefault(); event.returnValue = ''; } };
                function exit() {
                    disposed = true; generation++; creation = null; reasons.clear(); pending = null; packet = null; refused = null; failedPage = null; root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending');
                    observer.disconnect(); surface?.removeEventListener('hide.bs.offcanvas', hiding); surface?.removeEventListener('hide.bs.modal', hiding); surface?.removeEventListener('cancel', cancelling, true);
                    document.removeEventListener('click', navigation, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exit);
                }
                const observer = new MutationObserver(() => { if (!root.isConnected) exit(); }); observer.observe(document.body, { childList: true, subtree: true });
                surface?.addEventListener('hide.bs.offcanvas', hiding); surface?.addEventListener('hide.bs.modal', hiding); surface?.addEventListener('cancel', cancelling, true);
                document.addEventListener('click', navigation, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exit);
                void load(); return { beforeLeave };
            },
            book(container, endpoint, { back = null, receiptOnly = false } = {}) {
                const root = node('section', { class: 'advising-booking', 'aria-label': t.book });
                const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', id: `booking-status-${++sequence}`, class: 'form-text text-break' });
                const policyInfo = node('div'), output = node('div');
                const controls = node('form', { class: 'row g-3 mb-3' });
                const host = node('select', { id: `booking-host-${++sequence}`, class: 'form-select', required: true });
                const date = node('input', { id: `booking-date-${sequence}`, class: 'form-control', type: 'date', required: true });
                controls.append(node('div', { class: 'col-12 col-sm-6' }, node('label', { for: host.id, class: 'form-label' }, t.choose_host), host),
                    node('div', { class: 'col-12 col-sm-6' }, node('label', { for: date.id, class: 'form-label' }, t.date), date),
                    node('div', { class: 'col-12' }, node('button', { type: 'submit', class: 'btn campus-button' }, t.find_windows)));
                let generation = 0, busy = false, disposed = false, denied = false, selected = null, choice = null, pending = null, needsRefresh = false, ready = false;
                const active = () => !disposed && window.privateWorkflowActive(root);
                const live = () => active() && !denied;
                const current = ticket => live() && generation === ticket;
                const announce = (key, alert = true) => { status.textContent = t[key]; status.setAttribute('role', alert ? 'alert' : 'status'); status.focus({ preventScroll: true }); };
                const button = (label, run, icon = 'arrow-right', primary = false) => {
                    const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${primary ? 'campus-button' : 'campus-button-outline'}` }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
                    control.addEventListener('click', () => {
                        if (!active() || !control.isConnected || control.disabled) return;
                        Promise.resolve().then(() => {
                            if (active() && control.isConnected && !control.disabled) return run();
                        }).catch(() => { if (live()) announce('booking_failed'); });
                    }); return control;
                };
                function beforeLeave() {
                    if (!live()) return true;
                    if (pending) { announce('booking_pending'); return false; }
                    return !choice || window.confirm(t.booking_leave);
                }
                const returnControl = back ? button(t.back, () => { if (beforeLeave()) { exit(); back(); } }, 'arrow-left') : null;
                const refresh = button(t.refresh_choices, () => read(selected ? { window_id: selected.window.id } : ready && host.value && date.value ? { host_person_id: host.value, date: date.value } : {}), 'arrow-clockwise');
                const retry = button(t.retry, () => send(), 'arrow-clockwise');
                const check = button(t.booking_receipt_check, () => checkReceipt(), 'search');
                root.append(node('h3', { class: 'h5' }, receiptOnly ? t.booking_receipt_find : t.book),
                    node('p', { class: 'form-text' }, receiptOnly ? t.booking_receipt_help : t.booking_intro),
                    ...(returnControl ? [returnControl] : []), policyInfo, controls, refresh, status, retry, check, output); container.append(root);
                function sync() {
                    if (!live()) return;
                    root.querySelectorAll('button').forEach(control => { control.disabled = busy || !!pending; });
                    host.disabled = date.disabled = !!pending;
                    controls.querySelector('button').disabled = busy || !!pending || !ready;
                    if (needsRefresh) output.querySelector('[data-booking-confirm]')?.setAttribute('disabled', '');
                    retry.hidden = check.hidden = !pending; retry.disabled = check.disabled = busy;
                    if (receiptOnly) {controls.hidden = true; refresh.hidden = true;}
                    root.toggleAttribute('data-private-confirmation-pending', !!pending);
                }
                function deny() {
                    denied = true; generation++; selected = null; choice = null; pending = null; ready = false;
                    root.replaceChildren(...(returnControl ? [returnControl] : []), status); root.removeAttribute('data-private-confirmation-pending');
                    if (returnControl) returnControl.disabled = false;
                    announce('denied');
                }
                const time = window.advisingTime;
                const subject = endpoint.match(/^\/portal\/api\/students\/([^/]+)\/programs\/([^/]+)\/appointments\/$/);
                const matchesSubject = data => subject && data?.student_id === subject[1] && data.pursuit_id === subject[2];
                const minutes = value => Number(value.slice(11, 13)) * 60 + Number(value.slice(14));
                function valid(data, query) {
                    if (!matchesSubject(data) || data.host_person_id !== (query.window_id ? host.value : query.host_person_id ?? null)
                        || data.date !== (query.window_id ? date.value : query.date ?? null)
                        || !Array.isArray(data.hosts) || data.hosts.length > 50
                        || !data.hosts.every(item => item && typeof item.id === 'string' && typeof item.name === 'string')
                        || new Set(data.hosts.map(item => item.id)).size !== data.hosts.length
                        || !window.advisingInstant(data.today + 'T00:00:00Z') || typeof data.timezone !== 'string'
                        || !referenceValid(data.new_id) || !Array.isArray(data.windows) || data.windows.length > 20
                        || !Array.isArray(data.slots) || data.slots.length > 48) return false;
                    const windowValid = item => item && referenceValid(item.id) && item.version === 0
                        && time(item.time) && item.time.timezone === data.timezone && item.time.start.slice(0, 10) === data.date
                        && Number.isSafeInteger(item.slot_minutes) && item.slot_minutes >= 5 && item.slot_minutes <= 120
                        && (minutes(item.time.end) - minutes(item.time.start)) % item.slot_minutes === 0
                        && typeof item.message === 'string';
                    if (!query.window_id) return !data.window && !data.slots.length && data.windows.every(windowValid)
                        && new Set(data.windows.map(item => item.id)).size === data.windows.length;
                    const offer = data.window;
                    return !data.windows.length && windowValid(offer) && offer.id === query.window_id
                        && data.slots.every((slot, index) => time(slot) && slot.timezone === data.timezone
                            && slot.start >= offer.time.start && slot.end <= offer.time.end
                            && (!index || slot.start >= data.slots[index - 1].end)
                            && minutes(slot.end) - minutes(slot.start) === offer.slot_minutes
                            && (minutes(slot.start) - minutes(offer.time.start)) % offer.slot_minutes === 0);
                }
                function policy(data) {
                    policyInfo.replaceChildren(window.advisingBookingPolicySummary(node, t, data.booking_policy));
                    if (data.capacity_reached) { choice = null; selected = null; controls.hidden = true; output.replaceChildren(node('p', { role: 'status' }, t.capacity_reached)); return false; }
                    return true;
                }
                const clear = () => {
                    if (!live() || pending) return;
                    if (ready) generation++;
                    selected = null; choice = null; needsRefresh = false; output.replaceChildren(); status.textContent = '';
                };
                host.addEventListener('change', clear); date.addEventListener('input', clear);
                controls.addEventListener('submit', event => { event.preventDefault(); if (controls.reportValidity()) void read({ host_person_id: host.value, date: date.value }); });
                async function read(query = {}) {
                    if (!live() || busy || pending) return;
                    const ticket = ++generation, requested = structuredClone(query); busy = true; sync(); status.textContent = t.booking_loading; status.setAttribute('role', 'status');
                    if (!choice) output.replaceChildren();
                    try {
                        const data = await request(endpoint + 'available-times/', 'POST', requested);
                        if (!current(ticket)) return;
                        if (!valid(data, requested)) { deny(); return; }
                        const previousHost = host.value;
                        host.replaceChildren(...data.hosts.map(item => node('option', { value: item.id }, item.name)));
                        if (data.hosts.some(item => item.id === previousHost)) host.value = previousHost;
                        date.value ||= data.today; date.min = data.today; ready = true; controls.hidden = false;
                        if (!policy(data)) return;
                        const hostChanged = requested.host_person_id && !data.hosts.some(item => item.id === requested.host_person_id);
                        if (hostChanged) { selected = null; choice = null; output.replaceChildren(); announce('booking_sources_changed'); return; }
                        if (!data.hosts.length) { selected = null; choice = null; controls.hidden = true; output.replaceChildren(node('p', {}, t.no_hosts)); return; }
                        selected = null; choice = null; needsRefresh = false; output.replaceChildren();
                        if (requested.window_id) {
                            selected = { window: structuredClone(data.window), intent: data.new_id };
                            const source = selected;
                            output.append(node('p', { class: 'private-text', style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, source.window.message));
                            const grid = node('div', { class: 'row g-2 mt-2' });
                            for (const slot of data.slots) {
                                const choose = button(`${t.choose_slot} · ${slot.start.slice(11)} – ${slot.end.slice(11)}`, () => {
                                    if (selected !== source || busy || pending) return;
                                    choice = { source, slot: structuredClone(slot) }; confirm();
                                }, 'clock');
                                choose.classList.add('w-100'); grid.append(node('div', { class: 'col-12 col-sm-6' }, choose));
                            }
                            output.append(grid); if (!data.slots.length) output.append(node('p', {}, t.no_slots));
                        } else if (requested.date) {
                            for (const offered of data.windows) output.append(node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' },
                                node('h4', { class: 'h6' }, `${offered.time.start.replace('T', ' ')} – ${offered.time.end.slice(11)} · ${offered.time.timezone}`),
                                node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, offered.message), button(t.choose_window, () => read({ window_id: offered.id }), 'calendar2-check')));
                            if (!data.windows.length) output.append(node('p', {}, t.no_windows));
                        }
                        status.textContent = '';
                    } catch (error) {
                        if (!current(ticket)) return;
                        if ([401, 403, 404].includes(error.status)) deny(); else { needsRefresh = !!choice; announce('booking_load_failed'); }
                    } finally { busy = false; if (live()) sync(); }
                }
                function confirm() {
                    const proposal = choice;
                    const save = button(t.confirm_book, () => {
                        if (!live() || busy || pending || needsRefresh || choice !== proposal || selected !== proposal.source) return;
                        const source = proposal.source;
                        pending = { appointment_id: source.intent, window_id: source.window.id, window_version: source.window.version, start: proposal.slot.start };
                        pending = structuredClone(pending); sync(); void send();
                    }, 'check2-circle', true); save.dataset.bookingConfirm = '';
                    output.replaceChildren(node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' },
                        node('h4', { class: 'h6' }, `${proposal.slot.start.replace('T', ' ')} – ${proposal.slot.end.slice(11)} · ${proposal.slot.timezone}`),
                        node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, proposal.source.window.message),
                        node('p', {class:'text-break'},t.booking_receipt_reference + ' ',node('code',{},proposal.source.intent)), save,
                        button(t.keep, () => read({ window_id: proposal.source.window.id }), 'arrow-left'))); sync();
                }
                async function send() {
                    if (!live() || busy || !pending) return;
                    const original = pending, ticket = generation; busy = true; sync(); status.textContent = t.booking_saving; status.setAttribute('role', 'status');
                    let accepted = false;
                    try {
                        const result = await request(endpoint + 'book/', 'POST', original);
                        if (!current(ticket)) return;
                        accepted = result?.id === original.appointment_id && result.status === 'scheduled' && result.version === 0;
                        if (!accepted) announce('booking_uncertain');
                    }
                    catch (error) {
                        if (!current(ticket)) return;
                        if ([401, 403, 404].includes(error.status)) { deny(); return; }
                        if ([400, 409, 410, 422].includes(error.status)) { pending = null; needsRefresh = true; announce('booking_refused'); }
                        else announce('booking_uncertain');
                    } finally { busy = false; if (current(ticket)) sync(); }
                    if (accepted && current(ticket)) await confirmCurrent(original);
                }
                const referenceValid = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
                async function receipt(reference, original = null) {
                    const data = await request(endpoint + `booking-receipts/${reference}/`);
                    if (!matchesSubject(data) || data.id !== reference
                        || data.status !== 'scheduled' || data.version !== 0 || !time(data.time)
                        || !referenceValid(data.window_id) || data.window_version !== 0
                        || !window.advisingInstant(data.recorded_at)
                        || original && (data.window_id !== original.window_id || data.window_version !== original.window_version
                            || data.time.start !== original.start || data.time.end !== choice?.slot.end
                            || data.time.timezone !== choice?.slot.timezone))
                        throw Object.assign(new Error(), {status:403});
                    return data;
                }
                function receiptCard(data) {
                    const title = node('h4', {class:'h6',tabindex:'-1','data-booking-receipt-title':''},t.booking_receipt_title);
                    return node('section', {class:'border rounded p-3 mb-3 text-break','aria-label':t.booking_receipt_title},title,
                        node('p',{},t.booking_receipt_reference + ' ',node('code',{},data.id)),
                        node('p',{},`${data.time.start.replace('T',' ')} – ${data.time.end.slice(11)} · ${data.time.timezone}`),
                        node('p',{},t.booking_receipt_help));
                }
                async function checkReceipt() {
                    if (!live() || busy || !pending) return;
                    const original = pending, ticket = generation; busy = true;sync();announce('booking_loading',false);
                    let saved;
                    try {saved = await receipt(original.appointment_id,original);}
                    catch (error) {
                        if (!current(ticket)) return;
                        if ([401,403].includes(error.status)) deny(); else announce('booking_receipt_failed');
                    } finally {busy = false;if (current(ticket)) sync();}
                    if (saved && current(ticket)) await confirmCurrent(original,saved);
                }
                function finder() {
                    const input = node('input',{id:`booking-receipt-${sequence}`,type:'text',class:'form-control',
                        required:true,maxlength:26,pattern:'[0-7][0-9A-HJKMNP-TV-Z]{25}',autocomplete:'off',spellcheck:'false'});
                    const submit = node('button',{type:'submit',class:'btn campus-button mt-2'},t.booking_receipt_check);
                    const form = node('form',{},node('label',{for:input.id,class:'form-label'},t.booking_receipt_reference),input,submit);
                    output.replaceChildren(form);input.focus();
                    form.addEventListener('submit',async event => {
                        event.preventDefault();
                        if (!live() || busy || !form.isConnected || !form.reportValidity() || !referenceValid(input.value)) return;
                        const ticket = ++generation, reference = input.value;busy = true;input.readOnly = true;sync();
                        announce('booking_loading',false);
                        try {
                            const saved = await receipt(reference);
                            if (!current(ticket)) return;
                            output.replaceChildren(receiptCard(saved),button(t.booking_receipt_current,
                                () => confirmCurrent({appointment_id:saved.id},saved)));
                            status.textContent = '';output.querySelector('[data-booking-receipt-title]')?.focus();
                        } catch (error) {
                            if (!current(ticket)) return;
                            if ([401,403].includes(error.status)) deny();else announce('booking_receipt_failed');
                        } finally {busy = false;input.readOnly = false;if (current(ticket)) sync();}
                    });
                }
                async function confirmCurrent(original, saved = null) {
                    const ticket = ++generation; busy = true; sync();
                    try {
                        const data = await request(endpoint + 'list/', 'POST', { appointment_id: original.appointment_id });
                        if (!current(ticket)) return;
                        const item = data?.items?.[0];
                        if (!matchesSubject(data) || data.selected_id !== original.appointment_id || data.next_after !== null
                            || data.after !== null || data.finished !== false || !Array.isArray(data.items)
                            || data.items.length !== 1 || item?.id !== original.appointment_id || !time(item.time) ||
                            !(saved?.time ?? choice?.slot)
                            || !window.advisingAppointmentHistory(item, saved?.time ?? choice.slot, saved?.recorded_at) || typeof item.message !== 'string' || typeof item.host_name !== 'string') { deny(); return; }
                        pending = null; choice = null; selected = null; needsRefresh = false; ready = false; controls.hidden = true; refresh.hidden = true; policyInfo.replaceChildren();
                        output.replaceChildren(...(saved ? [receiptCard(saved)] : []), node('section', { class: 'border rounded bg-white p-3 text-break', 'aria-label': t.current_appointment }, node('h4', { class: 'h6' }, t.current_appointment),
                            node('p', {}, item.host_name), node('p', {}, `${item.time.start.replace('T', ' ')} – ${item.time.end.slice(11)} · ${item.time.timezone}`),
                            node('p', {}, t.appointment_status[item.status]), node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.message)));
                        announce(saved ? 'booking_receipt_verified' : 'booked', false);
                    } catch (error) {
                        if (!current(ticket)) return;
                        if ([401, 403, 404].includes(error.status)) deny(); else announce('booking_current_failed');
                    } finally { busy = false; if (current(ticket)) sync(); }
                }
                const surface = root.closest('dialog, .offcanvas, .modal');
                const hiding = event => { if (live() && !beforeLeave()) event.preventDefault(); };
                const cancelling = event => { if (live() && pending) { event.preventDefault(); event.stopImmediatePropagation(); announce('booking_pending'); } };
                const navigation = event => { if (live() && pending && event.target.closest?.('button, a[href], input, select') && !root.contains(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); announce('booking_pending'); } };
                const unloading = event => { if (live() && (pending || choice)) { event.preventDefault(); event.returnValue = ''; } };
                function exit() {
                    disposed = true; generation++; selected = null; choice = null; pending = null; root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending');
                    observer.disconnect(); surface?.removeEventListener('hide.bs.offcanvas', hiding); surface?.removeEventListener('hide.bs.modal', hiding); surface?.removeEventListener('cancel', cancelling, true);
                    document.removeEventListener('click', navigation, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exit);
                }
                const observer = new MutationObserver(() => { if (!root.isConnected) exit(); }); observer.observe(document.body, { childList: true, subtree: true });
                surface?.addEventListener('hide.bs.offcanvas', hiding); surface?.addEventListener('hide.bs.modal', hiding); surface?.addEventListener('cancel', cancelling, true);
                document.addEventListener('click', navigation, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exit);
                if (receiptOnly) {sync();finder();} else void read();
                return { beforeLeave };
            },
        };
    };
})();
