/* Private working follow-up retains one exact command through its required current read. */
(() => {
    'use strict';
    const calendarDate = value => typeof value === 'string' && /^[1-9]\d{3}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
    let sequence = 0;
    window.createAdvisingCheckIns = ({ node, request }) => ({
        mount(container, endpoint, { student, pursuit, owner = false, portal = false, selectedCheckIn = null, onDenied = null } = {}) {
            const L = JSON.parse(document.getElementById('advising-checkin-labels').textContent);
            const text = (key, values = {}) => L[key].replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
            const root = node('section', { class: 'advising-checkins', 'aria-label': L.title });
            const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text text-break', tabindex: '-1' });
            status.id = `checkins-status-${++sequence}`;
            const header = node('div', { class: 'd-flex gap-2 flex-wrap mb-3' }), editor = node('div'), content = node('div');
            const fields = node('fieldset', { class: 'border-0 p-0 m-0' }, node('legend', { class: 'visually-hidden' }, L.details), editor, content);
            let view = { finished: false, after: null, stack: [], selected: selectedCheckIn }, packet = null, next = null;
            let generation = 0, busy = false, pending = null, needsRefresh = false, refused = null, disposed = false, denied = false;
            let recording = null;
            const drafts = new Map();
            const live = () => !disposed && !denied && window.privateWorkflowActive(root);
            const current = ticket => live() && ticket === generation;
            function announce(key, alert = true) {
                status.textContent = L[key]; status.setAttribute('role', alert ? 'alert' : 'status'); status.focus({ preventScroll: true });
            }
            const button = (label, run) => {
                const control = node('button', { type: 'button', class: portal ? 'btn campus-button-outline mw-100 text-wrap' : 'btn btn-outline-primary mw-100 text-wrap' }, label);
                control.addEventListener('click', () => {
                    if (!control.isConnected || control.disabled || !live()) return;
                    Promise.resolve().then(run).catch(() => { if (live() && !pending) announce('failed'); });
                }); return control;
            };
            const refresh = button(L.refresh, () => load(view));
            let failedPage = null;
            const changePage = target => load(target, null, true);
            const switcher = button(L.finished, () => changePage({ finished: !view.finished, after: null, stack: [], selected: null }));
            const older = button(L.older, () => changePage({ ...view, after: next, stack: [...view.stack, view.after] }));
            const previous = button(L.previous, () => changePage({ ...view, after: view.stack.at(-1), stack: view.stack.slice(0, -1) }));
            const retryPage = button(L.retry_page, () => failedPage && changePage(failedPage));
            const add = button(L.record, () => {
                if (busy || pending || needsRefresh || !packet?.can_record) return;
                recording ||= { id: packet.new_id, held_on: packet.today, due_on: '', next_step: '', private_note: '', obsolete: false };
                draw(); editor.querySelector('input')?.focus();
            });
            const actionKeys = owner ? ['respond'] : ['record', 'close', 'cancel'];
            const receiptBox = node('div', { class: 'mb-3 text-break' });
            const comparison = node('div');
            const compare = button(L.compare, () => {
                if (live() && !pending && !busy && original) void compareReceipt(original);
            });
            let original = null;
            const check = button(L.receipt_check, () => {
                if (!pending) return;
                return pending.verified ? load(pending.target, pending)
                    : readReceipt(pending.body.checkin_id, pending.body.action ?? 'record', pending);
            });
            const find = node('details', { class: 'mb-3' }, node('summary', {}, L.receipt_find));
            const refId = `checkin-receipt-reference-${++sequence}`, actionId = `${refId}-action`;
            const ref = node('input', { id: refId, class: 'form-control', required: true,
                maxlength: 26, pattern: '[0-7][0-9A-HJKMNP-TV-Z]{25}', autocomplete: 'off', spellcheck: 'false' });
            const actionChoice = node('select', { id: actionId, class: 'form-select', required: true },
                ...actionKeys.map(action => node('option', { value: action }, L.receipt_actions[action])));
            const lookup = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, L.receipt_check);
            const finder = node('form', { class: 'mt-2' }, node('label', { for: refId, class: 'form-label' }, L.receipt_reference),
                ref, node('label', { for: actionId, class: 'form-label mt-2' }, L.receipt_action), actionChoice, lookup);
            finder.addEventListener('submit', event => {
                event.preventDefault();
                if (live() && !busy && !pending && finder.reportValidity()) void readReceipt(ref.value, actionChoice.value);
            });
            find.append(finder);
            const retry = button(L.retry, () => send());
            header.append(refresh, switcher, previous, older, retryPage, add);
            root.append(node('h3', {}, L.title), node('p', { class: 'form-text' }, L.help), header, find, status, check, retry, receiptBox, fields); container.append(root);
            function sync() {
                if (!live()) return;
                fields.disabled = busy || !!pending || needsRefresh;
                refresh.disabled = busy || !!pending; refresh.hidden = !!pending?.verified;
                switcher.disabled = busy || !!pending || needsRefresh;
                switcher.textContent = view.finished ? L.active : L.finished;
                previous.hidden = !view.stack.length; older.hidden = !next;
                previous.disabled = older.disabled = busy || !!pending || needsRefresh;
                retryPage.hidden = failedPage === null; retryPage.disabled = older.disabled;
                add.hidden = owner || !!recording || !packet?.can_record;
                add.disabled = busy || !!pending || needsRefresh;
                retry.hidden = !pending || !!pending.verified; retry.disabled = busy;
                check.hidden = !pending; check.disabled = busy;
                check.textContent = pending?.verified ? L.refresh : L.receipt_check;
                find.hidden = !!pending;
                compare.disabled = busy || !!pending;
                [ref, actionChoice, lookup].forEach(control => { control.disabled = busy; });
                if (pending) root.setAttribute('data-private-confirmation-pending', '');
                else root.removeAttribute('data-private-confirmation-pending');
            }
            function dirty() {
                return !!recording && (!!recording.next_step.trim() || !!recording.private_note.trim() || !!recording.due_on || recording.held_on !== packet?.today)
                    || [...drafts.values()].some(draft => draft.message.trim() || draft.action === 'cancel');
            }
            function beforeLeave() {
                if (!live()) return true;
                if (pending) { announce('pending'); return false; }
                return !dirty() || window.confirm(L.leave);
            }
            function deny(error) {
                denied = true; generation++; busy = false; pending = null; recording = null; packet = null; drafts.clear();
                root.removeAttribute('data-private-confirmation-pending'); root.replaceChildren(status); announce('denied');
                try { onDenied?.(Object.assign(new Error(L.denied), { status: error?.status || 403 })); } catch { /* The private panel is already cleared. */ }
            }
            function valid(data, target) {
                return data && typeof student === 'string' && typeof pursuit === 'string'
                    && data.student_id === student && data.pursuit_id === pursuit
                    && window.matchesAdvisingPage(data, target, target.selected, status => ['closed', 'cancelled'].includes(status)) && typeof data.new_id === 'string' &&
                    calendarDate(data.today) && typeof data.can_record === 'boolean' && (!owner || !data.can_record) &&
                    data.items.every(item => item && typeof item.id === 'string' && Number.isSafeInteger(item.version) && item.version >= 0 &&
                        ['open', 'responded', 'closed', 'cancelled'].includes(item.status) && calendarDate(item.held_on) &&
                        (item.due_on === null || calendarDate(item.due_on) && item.due_on >= item.held_on) && typeof item.next_step === 'string' &&
                        ['response', 'resolution', 'responded_at', 'resolved_at'].every(key => item[key] === null || typeof item[key] === 'string') &&
                        typeof item.created_at === 'string' && (owner ? !Object.hasOwn(item, 'private_note') :
                            typeof item.private_note === 'string' && typeof item.owner_changed === 'boolean'));
            }
            async function load(target = view, accepted = null, pageChange = false) {
                if (!live() || busy || (pending && pending !== accepted)) return;
                failedPage = null;
                const ticket = ++generation; busy = true; sync(); status.setAttribute('role', 'status'); status.textContent = L.loading;
                try {
                    comparison.replaceChildren();
                    const data = await request(endpoint + 'list/', 'POST', { finished: target.finished, after: target.after,
                        ...(target.selected ? { checkin_id: target.selected } : {}) });
                    if (!current(ticket)) return;
                    if (!valid(data, target)) { deny(); return; }
                    if (accepted) {
                        pending = null;
                        if (accepted.kind === 'record') recording = null;
                        else drafts.delete(accepted.body.checkin_id);
                        if (refused?.body.checkin_id === accepted.body.checkin_id) refused = null;
                    }
                    if (recording && refused?.kind === 'record') {
                        recording.obsolete = data.items.some(item => item.id === refused.body.checkin_id);
                        if (!recording.obsolete) recording.id = data.new_id;
                    }
                    packet = data; view = { ...target, stack: [...target.stack] }; next = data.next_after; needsRefresh = false; draw();
                    if (accepted) announce(accepted.kind === 'record' ? 'recorded' : owner ? 'responded' : 'resolved', false);
                    else if (refused) announce('retained');
                    else if (pageChange) announce('page_loaded', false);
                    else status.textContent = '';
                    return true;
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) deny(error);
                    else if (pageChange) {
                        failedPage = target;
                        announce('page_failed');
                    } else announce(accepted ? 'refresh_pending' : 'load_failed');
                } finally { busy = false; if (current(ticket)) sync(); }
            }
            const referenceText = (id, action) => node('p', {}, L.receipt_reference + ' ',
                node('code', { class: 'text-body' }, id), node('br'), L.receipt_action + ' ', L.receipt_actions[action]);
            const outcomes = { record: 'open', respond: 'responded', close: 'closed', cancel: 'cancelled' };
            function matchesResult(data, body) {
                const action = body.action ?? 'record';
                return data?.id === body.checkin_id && data.status === outcomes[action]
                    && data.version === (action === 'record' ? 0 : body.version + 1);
            }
            function matchesCurrent(data, saved) {
                if (!['id', 'action', 'status', 'version', 'recorded_at'].every(key => data?.[key] === saved[key])) return false;
                const item = data.current;
                if (item?.student_id !== student || item.pursuit_id !== pursuit || item.id !== saved.id ||
                    !Number.isInteger(item.version) || item.version < saved.version) return false;
                for (const time of [saved.recorded_at, item.updated_at]) {
                    if (typeof time !== 'string' || !/^[1-9]\d{3}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/.test(time) ||
                        !Number.isFinite(Date.parse(time)) || new Date(time).toISOString() !== time.replace('Z', '.000Z')) return false;
                }
                if (item.version === saved.version) return item.status === saved.status && item.updated_at === saved.recorded_at;
                if (item.updated_at < saved.recorded_at || !['open', 'responded'].includes(saved.status)) return false;
                return item.status === 'responded' && item.version === 1 ||
                    ['closed', 'cancelled'].includes(item.status) && [1, 2].includes(item.version);
            }
            async function compareReceipt(saved) {
                const ticket = ++generation;
                comparison.replaceChildren();
                busy = true; sync(); announce('receipt_loading', false);
                try {
                    const data = await request(endpoint + `${saved.id}/receipts/${saved.action}/?compare=1`, 'GET');
                    if (!current(ticket)) return;
                    if (!matchesCurrent(data, saved)) { deny(); return; }
                    const item = data.current;
                    comparison.append(node('section', { 'aria-label': L.current_title, class: 'mt-3' },
                        node('h5', { class: 'h6' }, L.current_title),
                        node('p', {}, L.receipt_status[item.status] + ' · ', node('time', { datetime: item.updated_at }, item.updated_at))));
                    announce('current_loaded', false);
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403, 404, 409].includes(error.status)) deny(error);
                    else announce('current_failed');
                } finally { busy = false; if (current(ticket)) sync(); }
            }
            async function readReceipt(id, action, command = null) {
                const ticket = ++generation;
                let found = false;
                busy = true; sync(); announce('receipt_loading', false);
                if (!command) receiptBox.replaceChildren();
                try {
                    const data = await request(endpoint + `${id}/receipts/${action}/`,
                        command ? 'POST' : 'GET', command?.body);
                    if (!current(ticket)) return;
                    if (data?.id !== id || data.action !== action || data.status !== outcomes[action] ||
                        !Number.isInteger(data.version) || data.version < 0 || data.version > 2 ||
                        (action === 'record') !== (data.version === 0) || (action === 'respond' && data.version !== 1) ||
                        (command && !matchesResult(data, command.body)) ||
                        typeof data.recorded_at !== 'string') {
                        deny(); return;
                    }
                    original = data;
                    comparison.replaceChildren();
                    receiptBox.replaceChildren(node('section', { class: 'border rounded p-3', 'aria-label': L.receipt_title },
                        node('h4', { class: 'h6' }, L.receipt_title), referenceText(id, action),
                        node('p', {}, L.receipt_status[data.status] + ' · ', node('time', { datetime: data.recorded_at }, data.recorded_at)),
                        node('p', { class: 'form-text' }, L.receipt_help), compare, comparison));
                    if (command) command.verified = true;
                    found = true; announce('receipt_verified', false);
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403].includes(error.status)) deny(error);
                    else announce(error.status === 404 ? 'receipt_missing' :
                        error.status === 409 ? 'receipt_conflict' : 'receipt_failed');
                } finally { busy = false; if (current(ticket)) sync(); }
                if (found && command && current(ticket)) await load(command.target, command);
            }
            async function send() {
                if (!live() || busy || !pending) return;
                const command = pending, ticket = generation; busy = true; sync(); status.setAttribute('role', 'status'); status.textContent = L.saving;
                let accepted = false;
                try {
                    const result = await request(endpoint + command.path, 'POST', command.body);
                    if (!current(ticket)) return;
                    if (!matchesResult(result, command.body)) { announce('uncertain'); return; }
                    accepted = true;
                } catch (error) {
                    if (!current(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) { deny(error); return; }
                    if ([400, 409, 410, 422].includes(error.status)) {
                        refused = command; pending = null; needsRefresh = true; announce('changed');
                        for (const field of Array.isArray(error.fields) ? error.fields : []) {
                            if (typeof field.field !== 'string') continue;
                            const host = command.kind === 'record' ? editor : content.querySelector(`[data-checkin-form="${CSS.escape(command.body.checkin_id)}"]`);
                            const input = host?.querySelector(`[name="${CSS.escape(field.field)}"]`);
                            if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', status.id); }
                        }
                    } else announce('uncertain');
                } finally { busy = false; if (current(ticket)) sync(); }
                if (accepted && current(ticket)) await load(command.target, command);
            }
            function capture(kind, body, source) {
                if (!live() || busy || pending || needsRefresh || source !== packet) return;
                pending = { kind, path: kind === 'record' ? 'record/' : 'act/', body: structuredClone(body),
                    target: kind === 'record' ? { finished: false, after: null, stack: [], selected: null } : { ...view, stack: [...view.stack] } };
                receiptBox.replaceChildren(referenceText(body.checkin_id, body.action ?? 'record'));
                sync(); void send();
            }
            function field(form, label, name, value = '', type = null, required = true) {
                const id = `checkins-field-${++sequence}`;
                const input = node(type ? 'input' : 'textarea', { id, name, class: 'form-control', required,
                    ...(type ? { type } : { rows: '3', maxlength: '1000' }) }); input.value = value;
                input.addEventListener('input', () => { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); });
                form.append(node('label', { for: id, class: 'form-label mt-2' }, label), input); return input;
            }
            function discard(id = null) {
                if (!live() || busy || pending || needsRefresh || !window.confirm(L.discard_help)) return;
                if (id === null) recording = null; else drafts.delete(id);
                if (refused?.body.checkin_id === id || (id === null && refused?.kind === 'record')) refused = null;
                draw(); announce('discarded', false);
            }
            function unsent(parent, id, message) {
                parent.append(node('p', { class: 'form-text' }, L.unavailable));
                const copy = field(parent, L.unsent, 'unsent', message, null, false); copy.readOnly = true;
                parent.append(button(L.discard, () => discard(id)));
            }
            function draw() {
                if (!live() || !packet) return;
                const source = packet; editor.replaceChildren(); content.replaceChildren();
                if (recording) {
                    const draft = recording;
                    const form = node('form', { class: 'border rounded p-3 mb-4' });
                    const controls = node('fieldset', { class: 'border-0 p-0 m-0', disabled: !packet.can_record || recording.obsolete });
                    const held = field(controls, L.held, 'held_on', recording.held_on, 'date'); held.max = packet.today;
                    const due = field(controls, L.due, 'due_on', recording.due_on, 'date', false); due.min = held.value;
                    const step = field(controls, L.next_step, 'next_step', recording.next_step);
                    const note = field(controls, L.private_note, 'private_note', recording.private_note, null, false);
                    for (const input of [held, due, step, note]) input.addEventListener('input', () => {
                        if (input.isConnected && live() && recording === draft) { recording[input.name] = input.value; due.min = held.value; }
                    });
                    controls.append(node('p', { class: 'form-text' }, L.privacy), node('button', { type: 'submit', class: portal ? 'btn campus-button mt-3' : 'btn btn-primary mt-3' }, L.save));
                    form.append(controls, button(L.discard, () => discard()));
                    if (!packet.can_record || recording.obsolete) form.append(node('p', { class: 'form-text' }, L.unavailable));
                    form.addEventListener('submit', event => {
                        event.preventDefault(); if (recording !== draft || !form.isConnected || controls.disabled || !form.reportValidity()) return;
                        capture('record', { checkin_id: recording.id, held_on: held.value, due_on: due.value || null,
                            next_step: step.value, private_note: note.value }, source);
                    }); editor.append(form);
                }
                const found = new Set();
                for (const item of packet.items) {
                    found.add(item.id);
                    const box = node('article', { class: 'border rounded p-3 mb-3 text-break' }, node('h4', { class: 'h6' }, text('checkin', { date: item.held_on })),
                        node('p', {}, L[`status_${item.status}`]), node('p', { class: 'form-text' }, text('created', { at: item.created_at })),
                        ...(item.due_on ? [node('p', { class: 'form-text' }, text('due_at', { date: item.due_on }))] : []));
                    if (owner && item.status === 'open' && item.due_on && item.due_on <= packet.today) {
                        box.append(node('p', { class: 'fw-semibold' }, text(item.due_on === packet.today
                            ? 'due_today' : 'due_passed', { today: packet.today })));
                    }
                    const detail = (label, value) => { if (value) box.append(node('h5', { class: 'h6' }, label), node('p', { class: 'private-text', style: 'white-space: pre-wrap; overflow-wrap: anywhere' }, value)); };
                    detail(L.step, item.next_step); if (!owner) detail(L.note, item.private_note);
                    detail(L.response, item.response); if (item.responded_at) box.append(node('p', { class: 'form-text' }, text('responded_at', { at: item.responded_at })));
                    detail(L.outcome, item.resolution); if (item.resolved_at) box.append(node('p', { class: 'form-text' }, text('resolved_at', { at: item.resolved_at })));
                    const allowed = owner ? item.status === 'open' ? ['respond'] : [] : ['open', 'responded'].includes(item.status) ? item.owner_changed ? ['cancel'] : ['close', 'cancel'] : [];
                    const draft = drafts.get(item.id) || { message: '', action: allowed[0] };
                    if (drafts.has(item.id) && !allowed.includes(draft.action)) unsent(box, item.id, draft.message);
                    else if (allowed.length && !view.finished) {
                        const form = node('form', { 'data-checkin-form': item.id }); let action = null;
                        if (!owner) {
                            const id = `checkins-outcome-${++sequence}`;
                            action = node('select', { id, class: 'form-select' }, ...allowed.map(value => node('option', { value }, L[`action_${value}`])));
                            action.value = draft.action; form.append(node('label', { for: id, class: 'form-label' }, L.outcome_type), action);
                            if (item.owner_changed) form.append(node('p', { class: 'form-text' }, L.owner_changed));
                        }
                        const input = field(form, owner ? L.your_response : L.outcome_visible, 'message', draft.message);
                        const remember = () => { if (form.isConnected && live()) drafts.set(item.id, { message: input.value, action: action?.value || 'respond' }); };
                        input.addEventListener('input', remember); action?.addEventListener('change', remember);
                        form.append(node('button', { type: 'submit', class: portal ? 'btn campus-button mt-3' : 'btn btn-primary mt-3' }, owner ? L.respond : L.resolve));
                        form.addEventListener('submit', event => {
                            event.preventDefault(); if (!form.isConnected || !form.reportValidity()) return;
                            capture('act', { checkin_id: item.id, action: action?.value || 'respond', version: item.version, message: input.value }, source);
                        }); box.append(form);
                    }
                    content.append(box);
                }
                if (refused?.kind === 'act' && !found.has(refused.body.checkin_id) && drafts.has(refused.body.checkin_id))
                    unsent(content, refused.body.checkin_id, drafts.get(refused.body.checkin_id).message);
                if (!packet.items.length) content.append(node('p', {}, view.finished ? L.empty_finished : L.empty_active));
                if (view.finished && packet.retention_removed === true) content.append(node('p', { class: 'form-text', 'data-retention-removed': '' }, L.retention_removed));
                sync();
            }
            const surface = root.closest('dialog, .offcanvas, .modal');
            const hiding = event => { if (live() && !beforeLeave()) event.preventDefault(); };
            const cancelling = event => { if (live() && pending) { event.preventDefault(); event.stopImmediatePropagation(); announce('pending'); } };
            const navigation = event => {
                if (pending && live() && event.target.closest?.('button, a[href], input, select') && !root.contains(event.target)) {
                    event.preventDefault(); event.stopImmediatePropagation(); announce('pending');
                }
            };
            const unloading = event => { if (live() && (pending || dirty())) { event.preventDefault(); event.returnValue = ''; } };
            const exiting = () => { disposed = true; generation++; pending = null; recording = null; packet = null; drafts.clear(); root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending'); cleanup(); };
            const cleanup = () => {
                observer.disconnect(); surface?.removeEventListener('cancel', cancelling, true); surface?.removeEventListener('hide.bs.offcanvas', hiding); surface?.removeEventListener('hide.bs.modal', hiding);
                document.removeEventListener('click', navigation, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exiting);
            };
            const observer = new MutationObserver(() => { if (!root.isConnected) exiting(); });
            observer.observe(document.body, { childList: true, subtree: true }); surface?.addEventListener('cancel', cancelling, true); surface?.addEventListener('hide.bs.offcanvas', hiding); surface?.addEventListener('hide.bs.modal', hiding);
            document.addEventListener('click', navigation, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exiting);
            void load(); return { beforeLeave };
        },
    });
})();
