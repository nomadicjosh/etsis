/* Finite reviewed offers retain exact confirmations through their required current read. */
(() => {
    'use strict';
    let sequence = 0;
    window.mountAdvisingRecurringAvailability = ({ root: container, node, request, labels: t, endpoint, hostPerson, timezone, portal = false, back, onDenied = null }) => {
        const root = node('section', { class: 'advising-recurring', 'aria-label': t.recurring });
        const status = node('p', { id: `recurring-status-${++sequence}`, role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
        const output = node('div');
        let epoch = 0, busy = false, disposed = false, denied = false, draft = null, reviewed = null, pending = null, refused = false, detailPacket = null;
        let listing = { after: null, stack: [] }, listPacket = null, failedList = null;
        const reasons = new Map();
        const live = () => !disposed && !denied && window.privateWorkflowActive(root);
        const valid = ticket => live() && ticket === epoch;
        const announce = (key, alert = true) => { status.textContent = t[key]; status.setAttribute('role', alert ? 'alert' : 'status'); status.focus({ preventScroll: true }); };
        const button = (label, run, icon = 'arrow-right', primary = false) => {
            const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${portal ? primary ? 'campus-button' : 'campus-button-outline' : primary ? 'btn-primary' : 'btn-outline-primary'}` }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
            control.addEventListener('click', () => {
                if (!live() || !control.isConnected || control.disabled) return;
                Promise.resolve().then(() => { if (live() && control.isConnected && !control.disabled) return run(); }).catch(() => { if (live()) announce('recurring_failed'); });
            }); return control;
        };
        const retry = button(t.retry, () => send(), 'arrow-clockwise');
        const retryList = button(t.recurring_retry_list, () => {
            if (failedList) return list(failedList.target, failedList.editing, failedList.discard);
        }, 'arrow-clockwise');
        const returnToAvailability = button(t.back_availability, () => {
            if (beforeLeave()) { exit(); back(); }
        }, 'arrow-left');
        output.append(returnToAvailability);
        root.append(node('h4', { class: 'h5' }, t.recurring), status, retry, retryList, output); container.append(root);
        const dirty = () => !!draft || [...reasons.values()].some(reason => reason.trim());
        function beforeLeave() {
            if (!live()) return true;
            if (pending) { announce('recurring_pending'); return false; }
            return !dirty() || window.confirm(t.recurring_leave);
        }
        function sync() {
            if (!live()) return;
            root.querySelectorAll('button').forEach(control => { control.disabled = busy || !!pending || control.closest('[data-recurring-unavailable]') !== null; });
            root.querySelectorAll('input,textarea,select').forEach(control => { control.disabled = !!pending || control.closest('[data-recurring-unavailable]') !== null; });
            if (refused) output.querySelector('[data-recurring-confirm]')?.setAttribute('disabled', '');
            retry.hidden = !pending; retry.disabled = busy; root.toggleAttribute('data-private-confirmation-pending', !!pending);
            retryList.hidden = !failedList || !!pending;
        }
        function deny() {
            denied = true; epoch++; pending = null; reviewed = null; draft = null; reasons.clear(); detailPacket = null; listPacket = null; failedList = null;
            root.replaceChildren(status); root.removeAttribute('data-private-confirmation-pending'); announce('denied');
            try { onDenied?.(); } catch { /* Private details have already been cleared. */ }
        }
        const time = value => value && ['start', 'end', 'timezone'].every(key => typeof value[key] === 'string');
        const distinct = (values, limit = 20) => Array.isArray(values) && values.length <= limit && values.every(value => typeof value === 'string') && new Set(values).size === values.length;
        const windowsValid = windows => Array.isArray(windows) && windows.length > 0 && windows.length <= 20 && distinct(windows.map(window => window?.id)) && windows.every(window => window && time(window.time));
        const patternValid = pattern => pattern && ['from', 'through', 'start_time', 'end_time', 'timezone'].every(key => typeof pattern[key] === 'string') &&
            Number.isInteger(pattern.interval_weeks) && pattern.interval_weeks >= 1 && pattern.interval_weeks <= 12 && Array.isArray(pattern.weekdays) && pattern.weekdays.length >= 1 && pattern.weekdays.length <= 7 &&
            pattern.weekdays.every(day => Number.isInteger(day) && day >= 1 && day <= 7) && new Set(pattern.weekdays).size === pattern.weekdays.length && distinct(pattern.excluded_dates, 100);
        const patternBody = pattern => ({ from: pattern.from, through: pattern.through, start_time: pattern.start_time, end_time: pattern.end_time,
            weekdays: [...pattern.weekdays].sort((a, b) => a - b), interval_weeks: pattern.interval_weeks, excluded_dates: [...pattern.excluded_dates].sort(), timezone: pattern.timezone });
        const same = (left, right) => JSON.stringify(left) === JSON.stringify(right);
        const messageBody = value => value.replace(/^[ \t\r\n]+|[ \t\r\n]+$/g, '');
        const proofValid = data => typeof data.revision === 'string' && typeof data.review_token === 'string' && data.review_token.length > 0;
        function detailValid(data, id) {
            return data && data.series?.id === id && patternValid(data.series.pattern) && typeof data.series.message === 'string' &&
                ['open', 'closed'].includes(data.series.status) && Number.isSafeInteger(data.series.version) && data.series.version >= 0 && windowsValid(data.windows) &&
                distinct(data.remaining_ids) && data.remaining_ids.every(id => data.windows.some(window => window.id === id && window.status === 'open')) &&
                data.windows.every(window => ['open', 'closed'].includes(window.status) && (window.close_reason === null || typeof window.close_reason === 'string'));
        }
        async function read(path, body, accept, key = 'recurring_load_failed', onFailure = null) {
            if (!live() || busy || pending) return;
            const ticket = ++epoch; busy = true; sync(); status.textContent = t.recurring_loading; status.setAttribute('role', 'status');
            try {
                const data = await request(endpoint + path, 'POST', body);
                if (!valid(ticket)) return;
                if (accept(data) === false) { deny(); return; }
            } catch (error) {
                if (!valid(ticket)) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else { onFailure?.(); announce(key); }
            } finally { busy = false; if (live()) sync(); }
        }
        async function list(target = listing, editing = false, discard = false) {
            if (!live() || busy || pending) return;
            failedList = null;
            await read('series-list/', { after: target.after }, data => {
                if (!data || data.host_person_id !== hostPerson || data.after !== target.after
                    || !Array.isArray(data.items) || data.items.length > 10 || typeof data.can_create !== 'boolean' ||
                    !(data.next_after === null || typeof data.next_after === 'string') || new Set(data.items.map(item => item?.id)).size !== data.items.length ||
                    !data.items.every(item => item && typeof item.id === 'string' && typeof item.from === 'string' && typeof item.through === 'string' &&
                        Number.isInteger(item.count) && item.count >= 1 && item.count <= 20 && ['open', 'closed'].includes(item.status))) return false;
                listing = { ...target, stack: [...target.stack] }; listPacket = data; detailPacket = null; reviewed = null; refused = false;
                if (discard) { draft = null; reasons.clear(); }
                if (editing) edit(); else drawList(); return true;
            }, 'recurring_load_failed', () => { failedList = { target, editing, discard }; });
        }
        const actions = (...items) => node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, ...items);
        const timeList = windows => node('ol', { class: 'list-group list-group-numbered mb-3' }, ...windows.map(window => node('li', { class: 'list-group-item text-break bg-white' },
            node('span', { class: 'fw-semibold' }, window.time.start.slice(0, 10)), node('div', {}, `${window.time.start.slice(11)} – ${window.time.end.slice(11)}`), node('small', { class: 'form-text text-break d-block' }, window.time.timezone))));
        const summary = data => node('p', { class: 'form-text text-break' }, `${data.pattern.from} – ${data.pattern.through} · ${t.every_weeks}: ${data.pattern.interval_weeks} · ${data.pattern.weekdays.map(day => t.weekdays[day - 1]).join(', ')}`);
        function drawList() {
            output.replaceChildren(node('p', { class: 'form-text' }, t.recurring_intro), actions(
                ...(listPacket.can_create ? [button(t.add_recurring, () => edit(), 'calendar2-plus', true)] : []), button(t.refresh_recurring, () => list(), 'arrow-clockwise'),
                returnToAvailability));
            for (const item of listPacket.items) output.append(node('article', { class: 'border rounded bg-white p-3 mb-3 text-break' }, node('h5', { class: 'h6' }, `${item.from} – ${item.through}`),
                node('p', {}, `${t.window_count}: ${item.count} · ${t.series_status[item.status]}`), button(t.view_recurring, () => detail(item.id), 'calendar2-week')));
            if (!listPacket.items.length) output.append(node('p', {}, t.no_recurring));
            output.append(actions(...(listing.stack.length ? [button(t.previous, () => list({ after: listing.stack.at(-1), stack: listing.stack.slice(0, -1) }), 'arrow-left')] : []),
                ...(listPacket.next_after ? [button(t.more, () => list({ after: listPacket.next_after, stack: [...listing.stack, listing.after] }))] : [])));
            status.textContent = ''; sync();
        }
        function field(form, key, label, type, value) {
            const id = `recurring-field-${++sequence}`;
            const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name: key, class: 'form-control', required: true,
                ...(type === 'textarea' ? { rows: '3', maxlength: '1000' } : { type }) }); input.value = value;
            input.addEventListener('input', () => { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); });
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input)); return input;
        }
        function edit() {
            if (!live() || pending) return;
            ++epoch; reviewed = null; refused = false;
            draft ||= { from: '', through: '', start_time: '10:00', end_time: '12:00', weekdays: [], interval_weeks: 1, excluded_dates: [], slot_minutes: 30, message: '', timezone };
            const proposal = draft;
            const form = node('form', { class: 'border rounded bg-white p-3 mb-3' });
            const inputs = node('fieldset', { class: 'border-0 p-0 m-0', ...(!listPacket.can_create ? { 'data-recurring-unavailable': '' } : {}) }, node('legend', { class: 'visually-hidden' }, t.add_recurring));
            inputs.append(node('p', { class: 'form-text' }, `${t.timezone}: ${proposal.timezone}`), node('p', { class: 'form-text' }, t.pattern_help));
            const fields = {};
            for (const key of ['from', 'through', 'start_time', 'end_time']) fields[key] = field(inputs, key, t[key], key.endsWith('_time') ? 'time' : 'date', proposal[key]);
            const days = node('fieldset', { class: 'mb-3' }, node('legend', { class: 'form-label fs-6' }, t.choose_days));
            const weekdays = t.weekdays.map((label, index) => {
                const id = `availability-weekday-${++sequence}`;
                const input = node('input', { id, name: 'weekdays', type: 'checkbox', class: 'form-check-input', value: String(index + 1), checked: proposal.weekdays.includes(index + 1) });
                days.append(node('div', { class: 'form-check' }, input, node('label', { class: 'form-check-label', for: id }, label))); return input;
            }); inputs.append(days);
            fields.interval_weeks = field(inputs, 'interval_weeks', t.every_weeks, 'number', proposal.interval_weeks); fields.interval_weeks.min = '1'; fields.interval_weeks.max = '12';
            fields.excluded_dates = field(inputs, 'excluded_dates', t.excluded_dates, 'textarea', proposal.excluded_dates.join('\n')); fields.excluded_dates.required = false; fields.excluded_dates.maxLength = 1100;
            inputs.append(node('p', { class: 'form-text' }, t.excluded_help));
            fields.slot_minutes = field(inputs, 'slot_minutes', t.minutes, 'number', proposal.slot_minutes); fields.slot_minutes.min = '5'; fields.slot_minutes.max = '120';
            fields.message = field(inputs, 'message', t.instructions, 'textarea', proposal.message);
            const capture = () => Object.fromEntries([...Object.entries(fields).map(([key, input]) => [key, ['interval_weeks', 'slot_minutes'].includes(key) ? Number(input.value) : key === 'excluded_dates' ? input.value.split(/\s+/).filter(Boolean) : input.value]),
                ['weekdays', weekdays.filter(input => input.checked).map(input => Number(input.value))], ['timezone', proposal.timezone]]);
            form.addEventListener('input', () => { if (form.isConnected && live() && draft === proposal) Object.assign(proposal, capture()); });
            inputs.append(node('button', { type: 'submit', class: `btn ${portal ? 'campus-button' : 'btn-primary'}` }, t.review_pattern)); form.append(inputs);
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (form.isConnected && live() && draft === proposal && listPacket.can_create && form.reportValidity()) {
                    Object.assign(proposal, capture()); void reviewCreate(capture(), form);
                }
            });
            output.replaceChildren(form, ...(!listPacket.can_create ? [node('p', { class: 'form-text' }, t.recurring_unavailable)] : []), button(t.back_recurring, () => { if (beforeLeave()) void list(listing, false, true); }, 'arrow-left'));
            status.textContent = ''; sync(); fields.from.focus();
        }
        async function reviewCreate(body, form) {
            if (!live() || busy || pending) return;
            const original = structuredClone(body), proposal = draft, ticket = ++epoch; busy = true; sync();
            try {
                const data = await request(endpoint + 'review-series/', 'POST', original);
                if (!valid(ticket) || !form.isConnected || draft !== proposal) return;
                if (!same({ ...patternBody(draft), slot_minutes: draft.slot_minutes, message: draft.message },
                    { ...patternBody(original), slot_minutes: original.slot_minutes, message: original.message })) { announce('draft_changed'); return; }
                if (!data || !patternValid(data.pattern) || !same(patternBody(data.pattern), patternBody(original)) || data.message !== messageBody(original.message) || data.slot_minutes !== original.slot_minutes ||
                    typeof data.series_id !== 'string' || !proofValid(data) || !windowsValid(data.windows) || !distinct(data.window_ids) || !same(data.window_ids, data.windows.map(window => window.id))) { deny(); return; }
                reviewed = { kind: 'create', data: structuredClone(data) }; drawConfirmation();
            } catch (error) { if (valid(ticket)) { if ([401, 403, 404].includes(error.status)) deny(); else announce('recurring_review_failed'); } }
            finally { busy = false; if (live()) sync(); }
        }
        async function detail(id) {
            await read('series-view/', { series_id: id }, data => {
                if (!detailValid(data, id)) return false;
                detailPacket = data; reviewed = null; refused = false; drawDetail(); return true;
            });
        }
        function drawDetail() {
            const data = detailPacket, id = data.series.id;
            output.replaceChildren(summary(data.series), node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, data.series.message), node('p', { class: 'form-text' }, t.close_help), actions(
                button(t.refresh_recurring, () => detail(id), 'arrow-clockwise'), button(t.back_recurring, () => { if (beforeLeave()) void list(listing, false, true); }, 'arrow-left')));
            for (const window of data.windows) output.append(node('article', { 'data-recurring-window': window.id, class: 'border rounded bg-white p-3 mb-2 text-break' }, timeList([window]),
                node('p', {}, window.status === 'open' && window.expired ? t.expired : t.status[window.status]), ...(window.close_reason ? [node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, window.close_reason)] : [])));
            if (data.remaining_ids.length) {
                const form = node('form', { class: 'border rounded bg-white p-3 mt-3' });
                const reason = field(form, 'message', t.reason, 'textarea', reasons.get(id) || '');
                reason.addEventListener('input', () => { if (live() && form.isConnected) reasons.set(id, reason.value); });
                form.append(node('button', { type: 'submit', class: `btn ${portal ? 'campus-button' : 'btn-primary'}` }, t.review_remaining));
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (form.isConnected && detailPacket === data && form.reportValidity()) {
                        reasons.set(id, reason.value); void reviewClose(id, reason.value, form);
                    }
                }); output.append(form);
            } else {
                output.append(node('p', {}, t.no_remaining));
                if (reasons.has(id)) {
                    const copy = field(output, 'unsent', t.unsent_closure, 'textarea', reasons.get(id)); copy.readOnly = true;
                    output.append(button(t.discard_availability, () => { if (window.confirm(t.availability_discard)) { reasons.delete(id); drawDetail(); } }, 'x-circle'));
                }
            }
            status.textContent = ''; sync();
        }
        async function reviewClose(id, message, form) {
            if (!live() || busy || pending) return;
            const ticket = ++epoch, original = message; busy = true; sync();
            try {
                const data = await request(endpoint + 'review-series-close/', 'POST', { series_id: id, message: original });
                if (!valid(ticket) || !form.isConnected) return;
                if (reasons.get(id) !== original) { announce('draft_changed'); return; }
                if (!data || data.series_id !== id || !Number.isSafeInteger(data.version) || data.version < 0 || !proofValid(data) || data.reason !== messageBody(original) || !windowsValid(data.windows) ||
                    !distinct(data.window_ids) || !same(data.window_ids, data.windows.map(window => window.id)) || !data.window_ids.every(id => detailPacket.windows.some(window => window.id === id))) { deny(); return; }
                reviewed = { kind: 'close', data: structuredClone(data) }; drawConfirmation();
            } catch (error) { if (valid(ticket)) { if ([401, 403, 404].includes(error.status)) deny(); else announce('recurring_review_failed'); } }
            finally { busy = false; if (live()) sync(); }
        }
        function drawConfirmation() {
            const proposal = reviewed, data = proposal.data;
            const confirm = button(proposal.kind === 'create' ? t.confirm_offer : t.confirm_remaining, () => {
                if (busy || pending || refused || reviewed !== proposal) return;
                const body = proposal.kind === 'create' ? { ...patternBody(data.pattern), slot_minutes: data.slot_minutes, message: data.message, series_id: data.series_id, window_ids: data.window_ids, revision: data.revision, review_token: data.review_token }
                    : { series_id: data.series_id, version: data.version, window_ids: data.window_ids, message: data.reason, revision: data.revision, review_token: data.review_token };
                pending = { kind: proposal.kind, body: structuredClone(body) }; sync(); void send();
            }, 'check2-circle', true); confirm.dataset.recurringConfirm = '';
            output.replaceChildren(node('h5', { class: 'h6' }, proposal.kind === 'create' ? t.review_pattern : t.review_remaining),
                ...(proposal.kind === 'create' ? [summary(data), node('p', { class: 'form-text' }, `${t.minutes}: ${data.slot_minutes}`)] : []),
                node('p', { style: 'white-space:pre-wrap;overflow-wrap:anywhere' }, proposal.kind === 'create' ? data.message : data.reason), timeList(data.windows),
                node('p', { class: 'form-text' }, proposal.kind === 'create' ? t.confirm_help : t.close_help), actions(confirm,
                    button(t.keep_editing, () => proposal.kind === 'create' ? list(listing, true) : detail(data.series_id), 'arrow-left'))); sync();
        }
        async function send() {
            if (!live() || busy || !pending) return;
            const command = pending, ticket = epoch; busy = true; sync(); status.textContent = t.recurring_saving; status.setAttribute('role', 'status');
            let accepted = false;
            try { await request(endpoint + (command.kind === 'create' ? 'create-series/' : 'close-series/'), 'POST', command.body); if (valid(ticket)) accepted = true; }
            catch (error) {
                if (!valid(ticket)) return;
                if ([401, 403, 404].includes(error.status)) { deny(); return; }
                if ([400, 409, 410, 422].includes(error.status)) { pending = null; refused = true; announce('recurring_refused'); } else announce('recurring_uncertain');
            } finally { busy = false; if (valid(ticket)) sync(); }
            if (accepted && valid(ticket)) await acceptedDetail(command);
        }
        async function acceptedDetail(command) {
            const ticket = ++epoch; busy = true; sync();
            try {
                const data = await request(endpoint + 'series-view/', 'POST', { series_id: command.body.series_id });
                if (!valid(ticket)) return;
                if (!detailValid(data, command.body.series_id)) { deny(); return; }
                pending = null; reviewed = null; refused = false; if (command.kind === 'create') draft = null; else reasons.delete(command.body.series_id);
                detailPacket = data; drawDetail(); announce(command.kind === 'create' ? 'recurring_saved' : 'closed', false);
            } catch (error) { if (valid(ticket)) { if ([401, 403, 404].includes(error.status)) deny(); else announce('recurring_current_failed'); } }
            finally { busy = false; if (valid(ticket)) sync(); }
        }
        const navigation = event => { if (pending && live() && event.target.closest?.('button, a[href], input, select') && !root.contains(event.target)) { event.preventDefault(); event.stopImmediatePropagation(); announce('recurring_pending'); } };
        const unloading = event => { if (live() && (pending || dirty())) { event.preventDefault(); event.returnValue = ''; } };
        function exit() {
            disposed = true; epoch++; pending = null; reviewed = null; draft = null; reasons.clear(); detailPacket = null; listPacket = null; failedList = null; root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending');
            observer.disconnect(); document.removeEventListener('click', navigation, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exit);
        }
        const observer = new MutationObserver(() => { if (!root.isConnected) exit(); }); observer.observe(document.body, { childList: true, subtree: true });
        document.addEventListener('click', navigation, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exit);
        void list(); return { beforeLeave };
    };
})();
