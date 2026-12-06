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
        const setup = (container, portal) => {
            const root = node('section'), output = node('div');
            const live = () => window.privateWorkflowActive(root);
            const recovery = window.createPrivateWorkflowAction({ root });
            const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1', id: `availability-status-${++sequence}`, class: 'form-text text-break' });
            let busy = false;
            const work = async (run, form = null) => {
                if (busy || !live()) return;
                busy = true; root.querySelectorAll('button').forEach(b => { b.disabled = true; }); status.textContent = '';
                try { await run(); }
                catch (error) {
                    if (!live()) return;
                    if ([401, 403, 404].includes(error.status)) {
                        recovery.reset();
                        const returns = [...root.querySelectorAll('[data-availability-return]')];
                        root.dispatchEvent(new Event('availability-denied')); root.replaceChildren(...returns, status); status.textContent = t.denied;
                    }
                    else {
                        status.textContent = (error.fields || []).map(f => f.message).join(' ') || error.message || t.error;
                        for (const f of error.fields || []) {
                            const input = typeof f.field === 'string' ? (form || root).querySelector(`[name="${CSS.escape(f.field)}"]`) : null;
                            if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', status.id); }
                        }
                    }
                    status.focus();
                } finally {
                    busy = false;
                    if (live()) { root.querySelectorAll('button').forEach(b => { b.disabled = false; }); recovery.sync(); }
                }
            };
            const button = (label, run, icon = 'arrow-right', primary = false) => node('button', { type: 'button',
                class: `btn ${portal ? primary ? 'campus-button' : 'campus-button-outline' : primary ? 'btn-primary' : 'btn-outline-primary'}`,
                onclick: () => work(run) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
            const field = (form, key, label, type = 'textarea', value = '') => {
                const id = `availability-${++sequence}-${key}`;
                const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name: key, class: 'form-control', required: true,
                    ...(type === 'textarea' ? { maxlength: '1000', rows: '3' } : { type }) }); input.value = value;
                input.addEventListener('input', () => { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); });
                form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
                return input;
            };
            root.append(status, output); container.append(root);
            return { root, output, status, work, button, field, live, recovery };
        };
        return {
            manage(container, endpoint, { portal = false, back = null } = {}) {
                const { root, output, status, work, button, field, live, recovery } = setup(container, portal);
                const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }), editor = node('div');
                let finished = false, after = null, stack = [], current = null, createId = null;
                let creation = null;
                const reasons = new Map();
                root.addEventListener('availability-denied', () => { reasons.clear(); creation = null; createId = null; editor.replaceChildren(); });
                const refresh = button(t.refresh, () => load(), 'arrow-clockwise');
                const switcher = button(t.finished, async () => { finished = !finished; after = null; stack = []; switcher.lastChild.textContent = finished ? t.upcoming : t.finished; await load(); }, 'archive');
                const previous = button(t.previous, async () => { after = stack.pop(); await load(); }, 'arrow-left');
                const more = button(t.more, async () => { stack.push(after); after = current.next_after; await load(); });
                const add = button(t.add, () => { if (!creation) create(); creation.hidden = false; creation.querySelector('input').focus(); }, 'calendar2-plus', true);
                const recurring = button(t.recurring, () => {
                    controls.classList.add('d-none'); editor.hidden = true;
                    return window.mountAdvisingRecurringAvailability({ root: output, owner: root, node, request, labels: t,
                        button, field, work, status, endpoint, timezone: current.timezone, submitClass: portal ? 'campus-button' : 'btn-primary',
                        back: async () => { controls.classList.remove('d-none'); editor.hidden = false; await load(); recurring.focus(); } });
                }, 'calendar2-week');
                const returnControl = back ? button(t.back_advisors, back, 'arrow-left') : null;
                if (returnControl) returnControl.dataset.availabilityReturn = '';
                controls.append(...(returnControl ? [returnControl] : []), refresh, switcher, previous, more, add, recurring);
                root.prepend(node('h3', { class: 'h5' }, t.title), node('p', { class: 'form-text' }, t.intro), controls, editor);
                function create() {
                    createId ||= current.new_id;
                    const timezone = current.timezone;
                    creation = node('form', { class: 'border rounded bg-white p-3 mb-3' });
                    creation.append(node('p', { class: 'form-text' }, `${t.timezone}: ${timezone}`), node('p', { class: 'form-text' }, t.limits));
                    const times = node('div', { class: 'row g-3' }), left = node('div', { class: 'col-12 col-lg-6' }), right = node('div', { class: 'col-12 col-lg-6' });
                    const start = field(left, 'start', t.start, 'datetime-local'), end = field(right, 'end', t.end, 'datetime-local');
                    times.append(left, right); creation.append(times);
                    const minutes = field(creation, 'slot_minutes', t.minutes, 'number', '30'); minutes.min = '5'; minutes.max = '120'; minutes.step = '1';
                    const message = field(creation, 'message', t.instructions);
                    const save = node('button', { type: 'submit', class: `btn ${portal ? 'campus-button' : 'btn-primary'}` }, t.save);
                    creation.append(save);
                    creation.addEventListener('submit', event => { event.preventDefault(); work(async () => {
                        if (!creation.reportValidity()) return;
                        await recovery.submit({ window_id: createId, start: start.value, end: end.value, timezone, slot_minutes: Number(minutes.value), message: message.value },
                            original => request(endpoint + 'create/', 'POST', original), save);
                        if (!live()) return;
                        editor.replaceChildren(); creation = null; createId = null; after = null; stack = []; finished = false; switcher.lastChild.textContent = t.finished;
                        await load(); status.textContent = t.saved; status.focus();
                    }, creation); }); editor.append(creation);
                }
                function card(item) {
                    const card = node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' },
                        node('h4', { class: 'h6' }, `${item.time.start.replace('T', ' ')} – ${item.time.end.slice(11)}`),
                        node('p', { class: 'form-text' }, `${item.time.timezone} · ${t.minutes}: ${item.slot_minutes}`),
                        node('p', {}, item.status === 'open' && item.expired ? t.expired : t.status[item.status]), node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.message));
                    if (item.close_reason) card.append(node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.close_reason));
                    if (item.status === 'open') {
                        const form = node('form');
                        const reason = field(form, 'message', t.reason, 'textarea', reasons.get(item.id) || '');
                        reason.addEventListener('input', () => reasons.set(item.id, reason.value));
                        const save = node('button', { type: 'submit', class: `btn ${portal ? 'campus-button-outline' : 'btn-outline-primary'} mt-2` }, t.confirm_close);
                        const disclosure = node('details', { open: reasons.has(item.id) }, node('summary', { class: 'fw-semibold' }, t.close), node('p', { class: 'form-text' }, t.close_help), form);
                        form.append(save); form.addEventListener('submit', event => { event.preventDefault(); work(async () => {
                            if (!form.reportValidity()) return;
                            await recovery.submit({ window_id: item.id, version: item.version, message: reason.value },
                                original => request(endpoint + 'close/', 'POST', original), save);
                            if (!live()) return;
                            reasons.delete(item.id); await load(); status.textContent = t.closed; status.focus();
                        }, form); }); card.append(disclosure);
                    }
                    return card;
                }
                async function load() {
                    const data = await request(endpoint + 'list/', 'POST', { finished, after });
                    if (!live()) return;
                    current = data; add.hidden = !data.can_create; previous.hidden = !stack.length; more.hidden = !data.next_after;
                    if (!data.can_create) { editor.replaceChildren(); creation = null; createId = null; }
                    output.replaceChildren(node('h4', { class: 'h6' }, data.host_name), ...data.items.map(card));
                    if (!data.items.length) output.append(node('p', {}, t.empty));
                }
                return work(() => load());
            },
            book(container, endpoint, { back = null } = {}) {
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
                root.append(node('h3', { class: 'h5' }, t.book), node('p', { class: 'form-text' }, t.booking_intro),
                    ...(returnControl ? [returnControl] : []), policyInfo, controls, refresh, status, retry, output); container.append(root);
                function sync() {
                    if (!live()) return;
                    root.querySelectorAll('button').forEach(control => { control.disabled = busy || !!pending; });
                    host.disabled = date.disabled = !!pending;
                    controls.querySelector('button').disabled = busy || !!pending || !ready;
                    if (needsRefresh) output.querySelector('[data-booking-confirm]')?.setAttribute('disabled', '');
                    retry.hidden = !pending; retry.disabled = busy;
                    root.toggleAttribute('data-private-confirmation-pending', !!pending);
                }
                function deny() {
                    denied = true; generation++; selected = null; choice = null; pending = null; ready = false;
                    root.replaceChildren(...(returnControl ? [returnControl] : []), status); root.removeAttribute('data-private-confirmation-pending');
                    if (returnControl) returnControl.disabled = false;
                    announce('denied');
                }
                const time = value => value && ['start', 'end', 'timezone'].every(key => typeof value[key] === 'string');
                const windowValid = value => value && typeof value.id === 'string' && Number.isSafeInteger(value.version) && value.version >= 0 && time(value.time) && typeof value.message === 'string';
                function valid(data, query) {
                    return data && Array.isArray(data.hosts) && data.hosts.length <= 50 && data.hosts.every(item => item && typeof item.id === 'string' && typeof item.name === 'string') &&
                        new Set(data.hosts.map(item => item.id)).size === data.hosts.length && typeof data.today === 'string' && typeof data.timezone === 'string' && typeof data.new_id === 'string' &&
                        Array.isArray(data.windows) && data.windows.length <= 50 && new Set(data.windows.map(item => item?.id)).size === data.windows.length && data.windows.every(windowValid) &&
                        Array.isArray(data.slots) && data.slots.length <= 48 && data.slots.every(time) && new Set(data.slots.map(item => item.start)).size === data.slots.length &&
                        (!query.window_id || windowValid(data.window) && data.window.id === query.window_id);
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
                        node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, proposal.source.window.message), save,
                        button(t.keep, () => read({ window_id: proposal.source.window.id }), 'arrow-left'))); sync();
                }
                async function send() {
                    if (!live() || busy || !pending) return;
                    const original = pending, ticket = generation; busy = true; sync(); status.textContent = t.booking_saving; status.setAttribute('role', 'status');
                    let accepted = false;
                    try { await request(endpoint + 'book/', 'POST', original); if (current(ticket)) accepted = true; }
                    catch (error) {
                        if (!current(ticket)) return;
                        if ([401, 403, 404].includes(error.status)) { deny(); return; }
                        if ([400, 409, 410, 422].includes(error.status)) { pending = null; needsRefresh = true; announce('booking_refused'); }
                        else announce('booking_uncertain');
                    } finally { busy = false; if (current(ticket)) sync(); }
                    if (accepted && current(ticket)) await confirmCurrent(original);
                }
                async function confirmCurrent(original) {
                    const ticket = ++generation; busy = true; sync();
                    try {
                        const data = await request(endpoint + 'list/', 'POST', { appointment_id: original.appointment_id });
                        if (!current(ticket)) return;
                        const item = data?.items?.[0];
                        if (!Array.isArray(data?.items) || data.items.length !== 1 || item?.id !== original.appointment_id || !time(item.time) ||
                            !Object.hasOwn(t.appointment_status, item.status) || typeof item.message !== 'string' || typeof item.host_name !== 'string') { deny(); return; }
                        pending = null; choice = null; selected = null; needsRefresh = false; ready = false; controls.hidden = true; refresh.hidden = true; policyInfo.replaceChildren();
                        output.replaceChildren(node('section', { class: 'border rounded bg-white p-3 text-break', 'aria-label': t.current_appointment }, node('h4', { class: 'h6' }, t.current_appointment),
                            node('p', {}, item.host_name), node('p', {}, `${item.time.start.replace('T', ' ')} – ${item.time.end.slice(11)} · ${item.time.timezone}`),
                            node('p', {}, t.appointment_status[item.status]), node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, item.message)));
                        announce('booked', false);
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
                void read(); return { beforeLeave };
            },
        };
    };
})();
