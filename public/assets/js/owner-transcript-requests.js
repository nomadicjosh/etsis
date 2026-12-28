'use strict';

function validTranscriptReference(value) {
    return typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
}

window.sameTranscriptRequest = (record, previous) => {
    if (record.delivery !== previous.delivery || record.requested_at !== previous.requested_at) return false;
    const change = Number(record.version) - previous.version;
    if (record.status === previous.status) return change >= 0;
    if (previous.status === 'pending') {
        return record.status === 'fulfilled' ? change >= 2
            : ['ready', 'cancelled'].includes(record.status) && change >= 1;
    }
    return previous.status === 'ready' && record.status === 'fulfilled' && change >= 1;
};

/* Curated hold guidance only: which office to contact or that a balance is due. No codes, notes or amounts. */
window.validOwnerTranscriptHolds = (holds, status) => holds === undefined || Array.isArray(holds) && holds.length <= 30
    && (holds.length === 0 || ['pending', 'ready'].includes(status))
    && holds.every(hold => hold && Object.keys(hold).sort().join() === 'office,rule'
        && (hold.rule === 'hold' && (hold.office === null || typeof hold.office === 'string' && hold.office.trim() !== ''
            && hold.office.length <= 160) || hold.rule === 'balance' && hold.office === null));

window.ownerTranscriptHoldNotice = (node, labels, holds) => {
    if (!holds?.length) return null;
    const steps = holds.map(hold => hold.rule === 'balance' ? labels.on_hold_balance
        : hold.office ? labels.on_hold_office.replace('{office}', hold.office) : labels.on_hold_contact);
    return node('div', { class: 'alert alert-warning', role: 'status' },
        node('p', { class: 'fw-semibold mb-1' }, labels.on_hold_title),
        node('ul', { class: 'mb-1' }, ...[...new Set(steps)].map(step => node('li', {}, step))),
        node('p', { class: 'mb-0' }, labels.on_hold_help));
};

/* A mail request names where it goes, without the street lines; no other delivery carries an address. */
window.validOwnerTranscriptMailing = record => {
    if (record.delivery !== 'mail') return !Object.hasOwn(record, 'mailed_to');
    const place = record.mailed_to;
    return !!place && typeof place === 'object' && Object.keys(place).sort().join() === 'city,country,name,organization'
        && [['name', 120], ['organization', 120], ['city', 80], ['country', 60]].every(([key, max]) =>
            typeof place[key] === 'string' && place[key].length <= max && (key === 'organization' || place[key] !== ''));
};

window.validOwnerTranscriptStatus = (record, request, previous = null) => {
    if (!record || record.request_id !== request || Object.hasOwn(record, 'student_id')
        || !window.validOwnerTranscriptHolds(record.on_hold, record.status)
        || !['pending', 'ready', 'fulfilled', 'cancelled'].includes(record.status)
        || !Number.isSafeInteger(record.version) || record.version < 0
        || !['pickup', 'mail', 'electronic'].includes(record.delivery)
        || !window.validOwnerTranscriptMailing(record)
        || !window.validTranscriptRequestTime(record.requested_at)
        || (previous && !window.sameTranscriptRequest(record, previous))) return false;
    if (previous && record.version === previous.version) {
        const key = record.status === 'ready' ? 'prepared_at' : 'delivered_at';
        if (Object.hasOwn(record, key) && previous[key] !== undefined && record[key] !== previous[key]) return false;
    }
    const utcTime = value => window.validTranscriptRequestTime(value) && value.endsWith('+00:00');
    const requested = Date.parse(record.requested_at);
    const preparation = Object.hasOwn(record, 'prepared_at');
    const delivery = Object.hasOwn(record, 'delivered_at');
    if (preparation && (!['ready', 'fulfilled'].includes(record.status) || !utcTime(record.prepared_at)
        || Date.parse(record.prepared_at) < requested)) return false;
    return !delivery || (record.status === 'fulfilled' && utcTime(record.delivered_at)
        && Date.parse(record.delivered_at) >= requested);
};

window.validOwnerTranscriptContext = function (context) {
    return validTranscriptReference(context?.person?.id) && validTranscriptReference(context.request_id)
        && window.validOwnerTranscriptPage(context.transcript_requests, context.students, context.transcript_next_after);
};

window.validOwnerTranscriptPage = function (items, students, next = null, cursor = null) {
    if (!Array.isArray(students) || !Array.isArray(items) || items.length > 50) return false;
    const owned = new Set(students.map(student => student?.id));
    if (owned.size !== students.length || !students.every(student => validTranscriptReference(student?.id))) return false;
    return items.every((row, i) => validTranscriptReference(row?.id)
        && (i ? row.id < items[i - 1].id : !cursor || row.id < cursor)
        && validTranscriptReference(row.student_id) && owned.has(row.student_id) && ['pickup', 'mail', 'electronic'].includes(row.delivery)
        && ['pending', 'cancelled', 'ready', 'fulfilled'].includes(row.status)
        && window.validOwnerTranscriptHolds(row.on_hold, row.status)
        && window.validTranscriptRequestTime(row.requested_at)
        && ['string', 'number'].includes(typeof row.version) && /^\d+$/.test(String(row.version))
        && Number.isSafeInteger(Number(row.version)))
        && (next === null || (items.length === 50 && next === items.at(-1).id));
};

window.reviewOwnerTranscriptCancellation = function ({ node, labels, opener, requestId, active, confirm }) {
    const save = node('button', { type: 'button', class: 'btn campus-button', 'data-transcript-cancel': '' },
        labels.cancel_confirm);
    const keep = node('button', { type: 'button', class: 'btn campus-button-outline' }, labels.cancel_keep);
    const review = node('section', { class: 'mt-2', 'aria-label': labels.cancel_review },
        node('p', { class: 'text-break' }, labels.reference + ' · ', node('code', { class: 'text-body' }, requestId)),
        node('p', { class: 'form-text' }, labels.cancel_help),
        node('div', { class: 'd-flex flex-wrap gap-2' }, save, keep));
    const close = (focus = false) => {
        review.remove();
        opener.hidden = false;
        if (focus && opener.isConnected) opener.focus();
    };
    const current = () => review.isConnected && active();
    keep.addEventListener('click', () => { if (current() && !keep.disabled) close(true); });
    save.addEventListener('click', () => { if (current() && !save.disabled) void confirm(save); });
    opener.after(review);
    opener.hidden = true;
    keep.focus();
    return close;
};

/* In-memory owner intent; request retries and cancellation status have distinct server contracts. */
window.createOwnerTranscriptRequests = function (ui) {
    'use strict';
    const { node, root, form, student, delivery, recipient, feeHost, submit, request, labels: L } = ui;
    const recovery = window.createPrivateWorkflowAction({ root }), R = recovery.labels;
    let retired = false;
    const live = () => !retired && root.isConnected && ui.active();
    const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
    const refresh = node('button', { type: 'button', class: 'btn campus-button-outline' }, L.refresh);
    const check = node('button', { type: 'button', hidden: true, class: 'btn campus-button-outline' }, L.check_request);
    const reference = node('p', { hidden: true, class: 'text-break' });
    form.append(refresh, reference, status, check);
    const statusPath = id => `/portal/student/transcripts/requests/${id}/`;
    const finder = node('form', { class: 'mt-3', role: 'search', 'aria-label': L.find });
    const input = node('input', { id: 'transcript-request-reference', type: 'text', required: true,
        autocomplete: 'off', spellcheck: 'false', class: 'form-control' });
    finder.append(node('label', { for: input.id, class: 'form-label' }, L.reference), input,
        node('button', { type: 'submit', class: 'btn campus-button-outline mt-2' }, L.open));
    input.addEventListener('input', () => input.setCustomValidity(''));
    finder.addEventListener('submit', event => {
        event.preventDefault();
        if (!live() || busy || intent || preparing) return;
        const id = input.value.trim().toUpperCase();
        if (!validTranscriptReference(id)) { input.setCustomValidity(L.invalid); input.reportValidity(); return; }
        window.location.assign(statusPath(id));
    });
    root.append(node('details', { class: 'mt-4' }, node('summary', {}, L.find), finder));
    let intent = null, busy = false, preparing = false, needsRefresh = false, revision = 0, frozen = null, cancelTried = false, retryControl = null;
    const draft = () => ({ student_id: student.value, delivery: delivery.value, recipient: recipient.disabled ? '' : recipient.value });
    const denied = () => {
        if (!live()) return;
        retired = true;
        recipient.value = '';
        input.value = '';
        intent = null; frozen = null; root.removeAttribute('data-private-confirmation-pending'); recovery.reset();
        root.replaceChildren(status); ui.denied(); status.textContent = R.denied; status.setAttribute('role', 'alert'); status.focus();
    };
    function fail(error) {
        if (!live()) return;
        if ([401, 403, 404].includes(error.status)) { denied(); return; }
        status.textContent = intent ? R.uncertain : needsRefresh ? L.refresh_required : L.failed;
        status.setAttribute('role', 'alert'); status.focus();
    }
    function lock(value) {
        if (!live()) return;
        if (value && !frozen) frozen = [...root.querySelectorAll('input,select,textarea,button')].map(field => [field, field.disabled]);
        if (value) frozen.forEach(([field]) => { field.disabled = true; });
        else if (frozen) { frozen.forEach(([field, disabled]) => { if (field.isConnected) field.disabled = disabled; }); frozen = null; }
        if (!value) {
            submit.disabled = needsRefresh;
            root.querySelectorAll('[data-transcript-cancel]').forEach(control => { control.disabled = needsRefresh; });
        }
        recovery.sync();
    }
    if (validTranscriptReference(ui.next)) {
        const message = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const controls = node('div', { class: 'd-flex gap-2 flex-wrap' });
        ui.list.after(message, controls);
        const navigate = (after, next, stack, failed = null) => {
            const action = (text, cursor, prior) => {
                const control = node('button', { type: 'button', class: 'btn campus-button-outline' }, text);
                control.addEventListener('click', async () => {
                    if (!live() || !controls.contains(control) || preparing || busy || intent) return;
                    preparing = true;
                    lock(true);
                    message.setAttribute('role', 'status');
                    message.textContent = L.history_loading;
                    try {
                        const page = await request('/portal/api/transcripts/' + (cursor ? '?after=' + cursor : ''));
                        if (!live()) return;
                        const items = page?.items;
                        if (page?.person_id !== ui.person || page.after !== cursor
                            || !window.validOwnerTranscriptPage(items, ui.students, page.next_after, cursor)) {
                            return denied();
                        }
                        ui.list.replaceChildren(...(items.length ? [ui.listPage(items, !cursor)] : []));
                        navigate(cursor, page.next_after, prior);
                        message.textContent = items.length ? L.history_loaded : L.history_empty;
                        message.focus();
                    } catch (error) {
                        if (!live()) return;
                        if ([401, 403, 404].includes(error.status)) return denied();
                        message.setAttribute('role', 'alert');
                        message.textContent = L.history_failed;
                        navigate(after, next, stack, { cursor, prior });
                        message.focus();
                    } finally {
                        preparing = false;
                        if (live()) lock(false);
                    }
                });
                return control;
            };
            controls.replaceChildren(
                ...(failed ? [action(L.history_retry, failed.cursor, failed.prior)] : []),
                ...(stack.length ? [action(L.newer, stack.at(-1), stack.slice(0, -1))] : []),
                ...(next ? [action(L.older, next, [...stack, after])] : []),
            );
        };
        navigate(null, ui.next, []);
    }
    function verified(snapshot, instruction = null) {
        if (snapshot?.person?.id !== ui.person
            || !window.validOwnerTranscriptContext(snapshot)) {
            throw Object.assign(new Error(R.denied), { status: 403 });
        }
        if (!instruction) return snapshot;
        const row = snapshot.transcript_requests.find(item => item.id === instruction.id);
        if (!row || row.student_id !== instruction.student_id || row.delivery !== instruction.delivery
            || (instruction.kind === 'cancel' && !window.sameTranscriptRequest(row, instruction))) {
            throw Object.assign(new Error(R.denied), { status: 403 });
        }
        row.version = Number(row.version); return snapshot;
    }
    const read = async instruction => {
        try {
            const snapshot = verified(await request('/portal/api/transcript-context/'));
            const rows = snapshot.transcript_requests;
            const cursor = snapshot.transcript_next_after;
            if (!instruction || !validTranscriptReference(cursor) || rows.length !== 50 || rows.at(-1)?.id !== cursor
                || !validTranscriptReference(instruction.id) || instruction.id >= cursor || rows.some(item => item?.id === instruction.id)) {
                return verified(snapshot, instruction);
            }
            if (!live()) return null;
            if (!snapshot.students.some(item => item.id === instruction.student_id)) {
                throw Object.assign(new Error(R.denied), { status: 403 });
            }
            // A request may have moved beyond the first page. Never replay a decision just to locate it.
            if (instruction.kind === 'request') {
                const result = await request('/portal/api/transcripts/receipt/', 'POST', submission(instruction));
                if (!result?.receipt) throw new Error(R.uncertain);
                if (result.receipt.request_id !== instruction.id || result.receipt.student_id !== instruction.student_id
                    || result.receipt.delivery !== instruction.delivery) throw Object.assign(new Error(R.denied), { status: 403 });
            } else {
                const current = await request(`/portal/api/transcripts/${instruction.id}/owner-status/`);
                if (!window.validOwnerTranscriptStatus(current, instruction.id, instruction)) {
                    throw Object.assign(new Error(R.denied), { status: 403 });
                }
            }
            return null;
        } catch (error) {
            if (instruction && ![401, 403, 404].includes(error.status)) error.status = 503;
            throw error;
        }
    };
    const submission = instruction => ({ request_id: instruction.id, student_id: instruction.student_id,
        delivery: instruction.delivery, recipient: instruction.recipient });
    check.addEventListener('click', async () => {
        if (!live() || busy || check.hidden || check.disabled || intent?.kind !== 'request') return;
        busy = true;
        check.disabled = retryControl.disabled = true;
        status.setAttribute('role', 'status');
        status.textContent = L.checking;
        try {
            const response = await request('/portal/api/transcripts/receipt/', 'POST', submission(intent));
            if (!live()) return;
            const saved = response?.receipt;
            if (!saved) throw new Error();
            if (!validTranscriptReference(saved.request_id) || saved.request_id !== intent.id || saved.student_id !== intent.student_id
                || saved.delivery !== intent.delivery) return denied();
            intent = null;
            recovery.reset();
            root.removeAttribute('data-private-confirmation-pending');
            window.location.assign(statusPath(saved.request_id));
        } catch (error) {
            if (!live()) return;
            if ([401, 403, 404].includes(error.status)) return denied();
            busy = false;
            recovery.sync();
            check.disabled = false;
            status.textContent = L.missing;
            status.setAttribute('role', 'alert');
            status.focus();
        }
    });
    async function send(instruction) {
        if (instruction.kind === 'request') {
            await request('/portal/api/transcripts/', 'POST', submission(instruction));
        } else {
            if (cancelTried) {
                const snapshot = await read(instruction); if (!live()) return null;
                if (!snapshot) return { snapshot, instruction };
                const row = snapshot.transcript_requests.find(item => item.id === instruction.id);
                if (row.status !== 'pending' || row.version !== instruction.version) return { snapshot, instruction };
            }
            cancelTried = true;
            try { await request(`/portal/api/transcripts/${encodeURIComponent(instruction.id)}/status/`, 'POST', { status: 'cancelled', version: instruction.version }); }
            catch (error) {
                if (![400, 409, 410, 422].includes(error.status) || !live()) throw error;
                const snapshot = await read(instruction);
                if (!snapshot) return { snapshot, instruction };
                const row = snapshot.transcript_requests.find(item => item.id === instruction.id);
                if (row.status !== 'pending' || row.version !== instruction.version) return { snapshot, instruction };
                throw error;
            }
        }
        if (!live()) return null;
        try { return { snapshot: await read(instruction), instruction }; }
        catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
    }
    async function save(instruction, control) {
        if (!live() || busy) return;
        if (!intent) retryControl = control;
        intent ??= structuredClone(instruction); busy = true; lock(true); root.setAttribute('data-private-confirmation-pending', '');
        if (intent.kind === 'request') {
            reference.replaceChildren(L.reference + ' · ', node('code', { class: 'text-body' }, intent.id), ' ', L.reference_help);
            reference.hidden = false;
        }
        status.setAttribute('role', 'status'); status.textContent = L.saving;
        try {
            const result = await recovery.submit(intent, send, control); if (!live()) return;
            intent = null; cancelTried = false; root.removeAttribute('data-private-confirmation-pending'); lock(false);
            if (!result.snapshot) {
                window.location.assign(statusPath(result.instruction.id));
                return;
            }
            const row = result.snapshot.transcript_requests.find(item => item.id === result.instruction.id);
            ui.saved(result.instruction.kind, row.status); await ui.render(result.snapshot);
        } catch (error) {
            if (!live()) return;
            if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                intent = null; cancelTried = false; root.removeAttribute('data-private-confirmation-pending'); needsRefresh = true; lock(false);
            }
            fail(error);
        } finally {
            busy = false;
            if (live()) {
                if (!intent) lock(false);
                recovery.sync();
                if (intent?.kind === 'cancel') control.lastChild.textContent = L.cancel_retry;
                check.hidden = reference.hidden = intent?.kind !== 'request';
                check.disabled = check.hidden;
            }
        }
    }
    form.addEventListener('submit', event => {
        if (event.target !== form) return;
        event.preventDefault(); if (!live() || busy || preparing || needsRefresh) return;
        if (intent) { void save(intent, submit); return; }
        if (!form.reportValidity()) return;
        const instruction = draft(), at = revision; preparing = true; lock(true);
        void (async () => {
            try {
                const fee = await request('/portal/api/service-fees/prepare/', 'POST', { purpose: 'transcript', student_id: instruction.student_id });
                if (!live() || at !== revision) return;
                const matches = current => fee?.required === false
                    ? current?.required === false && current.fee_id === null && current.cleared === true
                    : fee?.required === true && validTranscriptReference(fee.fee_id) && current?.required === true
                        && current.fee_id === fee.fee_id && current.purpose === 'transcript'
                        && current.target?.student_id === instruction.student_id && current.applied_to === null
                        && typeof current.cleared === 'boolean';
                if (!matches(fee)) return denied();
                const host = node('div'); feeHost.replaceChildren(host); lock(false);
                const current = () => live() && host.isConnected && at === revision;
                await ui.ownerGate(host, fee, currentFee => {
                    if (!current()) return;
                    return save({ kind: 'request', ...instruction, id: currentFee.required ? currentFee.fee_id : ui.requestId }, submit);
                }, matches, () => { if (current()) denied(); });
            } catch (error) { fail(error); }
            finally { preparing = false; if (live() && !intent) lock(false); }
        })();
    });
    const changed = () => { if (!intent && !busy) { revision++; feeHost.replaceChildren(); } };
    for (const field of [student, delivery, recipient]) { field.addEventListener('input', changed); field.addEventListener('change', changed); }
    refresh.addEventListener('click', () => {
        if (!live() || intent || busy || preparing) return;
        const retained = draft(); preparing = true; revision++; lock(true);
        void (async () => {
            try { const snapshot = await read(); if (live()) await ui.render(snapshot, retained); }
            catch (error) { fail(error); }
            finally { preparing = false; if (live()) lock(false); }
        })();
    });
    const observer = new MutationObserver(() => {
        if (!live()) { observer.disconnect(); return; }
        if (intent) for (const field of root.querySelectorAll('input,select,textarea,button')) {
            if ((busy || (field !== retryControl && (field !== check || check.hidden))) && !field.disabled) field.disabled = true;
        }
    });
    observer.observe(root, { subtree: true, childList: true, attributes: true, attributeFilter: ['disabled'] });
    const cleanup = () => { observer.disconnect(); document.removeEventListener('click', navigating, true); window.removeEventListener('beforeunload', leaving); };
    const navigating = event => {
        if (!live()) { cleanup(); return; }
        if (intent && event.target.closest?.('a[href]')) { event.preventDefault(); event.stopImmediatePropagation(); status.focus(); }
    };
    const leaving = event => {
        if (!live()) { cleanup(); return; }
        if (intent) { event.preventDefault(); event.returnValue = ''; }
    };
    document.addEventListener('click', navigating, true); window.addEventListener('beforeunload', leaving);
    let closeReview = null;
    return { cancel: (item, opener) => {
        const active = () => live() && root.contains(opener) && !busy && !preparing && !needsRefresh;
        if (!active() || intent || opener.hidden) return;
        closeReview?.();
        const instruction = { kind: 'cancel', status: item.status, id: item.id, student_id: item.student_id,
            requested_at: item.requested_at, delivery: item.delivery, version: Number(item.version) };
        closeReview = window.reviewOwnerTranscriptCancellation({
            node, labels: L, opener, requestId: item.id, active,
            confirm: control => {
                if (!intent || intent.kind === 'cancel' && control === retryControl) return save(instruction, control);
            },
        });
    } };
};
