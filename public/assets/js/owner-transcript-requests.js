/* In-memory owner intent; request retries and cancellation status have distinct server contracts. */
window.createOwnerTranscriptRequests = function (ui) {
    'use strict';
    const { node, root, form, student, delivery, recipient, feeHost, submit, request, labels: L } = ui;
    const recovery = window.createPrivateWorkflowAction({ root }), R = recovery.labels;
    const live = () => root.isConnected && ui.active();
    const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
    const refresh = node('button', { type: 'button', class: 'btn campus-button-outline' }, L.refresh);
    form.append(refresh, status);
    let intent = null, busy = false, preparing = false, needsRefresh = false, revision = 0, frozen = null, cancelTried = false, retryControl = null;
    const draft = () => ({ student_id: student.value, delivery: delivery.value, recipient: recipient.disabled ? '' : recipient.value });
    const denied = () => {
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
    function verified(snapshot, instruction = null) {
        if (snapshot?.person?.id !== ui.person || !Array.isArray(snapshot.students) || !Array.isArray(snapshot.transcript_requests)) {
            throw Object.assign(new Error(R.denied), { status: 403 });
        }
        if (!instruction) return snapshot;
        const row = snapshot.transcript_requests.find(item => item.id === instruction.id);
        if (!snapshot.students.some(item => item.id === instruction.student_id)
            || !row || row.student_id !== instruction.student_id || !['pending', 'ready', 'fulfilled', 'cancelled'].includes(row.status)
            || !['number', 'string'].includes(typeof row.version) || !/^\d+$/.test(String(row.version))
            || !Number.isSafeInteger(Number(row.version)) || row.delivery !== instruction.delivery) {
            throw Object.assign(new Error(R.denied), { status: 403 });
        }
        row.version = Number(row.version); return snapshot;
    }
    const read = async instruction => {
        try { return verified(await request('/portal/api/me/'), instruction); }
        catch (error) { if (instruction && ![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
    };
    async function send(instruction) {
        if (instruction.kind === 'request') {
            await request('/portal/api/transcripts/', 'POST', { request_id: instruction.id, student_id: instruction.student_id,
                delivery: instruction.delivery, recipient: instruction.recipient });
        } else {
            if (cancelTried) {
                const snapshot = await read(instruction); if (!live()) return null;
                const row = snapshot.transcript_requests.find(item => item.id === instruction.id);
                if (row.status !== 'pending' || row.version !== instruction.version) return { snapshot, instruction };
            }
            cancelTried = true;
            try { await request(`/portal/api/transcripts/${encodeURIComponent(instruction.id)}/status/`, 'POST', { status: 'cancelled', version: instruction.version }); }
            catch (error) {
                if (![400, 409, 410, 422].includes(error.status) || !live()) throw error;
                const snapshot = await read(instruction), row = snapshot.transcript_requests.find(item => item.id === instruction.id);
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
        status.setAttribute('role', 'status'); status.textContent = L.saving;
        try {
            const result = await recovery.submit(intent, send, control); if (!live()) return;
            intent = null; cancelTried = false; root.removeAttribute('data-private-confirmation-pending'); lock(false);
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
            if (live()) { if (!intent) lock(false); recovery.sync(); if (intent?.kind === 'cancel') control.lastChild.textContent = L.cancel_retry; }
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
                if (typeof fee?.required !== 'boolean' || fee.required && fee.target?.student_id !== instruction.student_id) {
                    throw Object.assign(new Error(R.denied), { status: 403 });
                }
                const host = node('div'); feeHost.replaceChildren(host); lock(false);
                await ui.ownerGate(host, fee, currentFee => {
                    if (!live() || !host.isConnected || at !== revision) return;
                    if (currentFee.required && (currentFee.fee_id !== fee.fee_id || currentFee.target?.student_id !== instruction.student_id)) {
                        denied(); return;
                    }
                    return save({ kind: 'request', ...instruction, id: currentFee.required ? currentFee.fee_id : ui.requestId }, submit);
                });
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
            if ((field !== retryControl || busy) && !field.disabled) field.disabled = true;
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
    return { cancel: (item, control) => {
        if (!live() || busy || preparing || needsRefresh || intent && intent.kind !== 'cancel') return;
        return save({ kind: 'cancel', id: item.id, student_id: item.student_id, delivery: item.delivery, version: Number(item.version) }, control);
    } };
};
