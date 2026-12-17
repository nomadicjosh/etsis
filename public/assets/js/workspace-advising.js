/* Registrar advising uses one pursuit-scoped, reviewed assignment list. Drafts remain in memory. */
window.createWorkspaceAdvising = function (ui) {
    "use strict";
    const { node, request, task, openDrawer } = ui;
    const button = (label, run, style = "btn-outline-primary") => node("button", {
        type: "button", class: `btn ${style}`, onclick: event => task(run, event.currentTarget),
    }, label);
    function open(student, pursuit, back, retained = null) {
        const t = ui.assignmentLabels, body = openDrawer(t.title, t.context, { studentId: student });
        const root = node('section', { class: 'advising-assignments', 'aria-label': t.title }), content = node('div');
        const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', tabindex: '-1', class: 'form-text text-break' });
        const base = `/sis/students/${student}/programs/${pursuit}/advisors/`;
        let saved = null, draft = { rows: [], reason: '' }, proposal = null, pending = null, form = null;
        let mode = 'edit', busy = null, readRetry = null, needsRefresh = false, compare = false, refused = false, denied = false, disposed = false, generation = 0;
        let receipt = null, lookupReference = '', receiptAfterConfirmation = false;
        let candidatePage = null, candidateTarget = { search: '', after: null, stack: [] }, historyPage = null, historyTarget = { cursor: null, stack: [] };
        const live = () => !disposed && !denied && ui.active(body) && window.privateWorkflowActive(root);
        const active = job => live() && busy === job && generation === job.ticket;
        const facts = rows => rows.map(row => ({ id: row.id, advisor_person_id: row.advisor_person_id, role: row.role, starts_on: row.starts_on, ends_on: row.ends_on || null }))
            .sort((a, b) => a.id < b.id ? -1 : a.id > b.id ? 1 : 0);
        const same = (a, b) => JSON.stringify(facts(a)) === JSON.stringify(facts(b));
        const trim = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '');
        const dirty = () => !!draft.reason || !!saved && !same(draft.rows, saved.rows);
        const describe = row => `${row.name || t.advisor} · ${row.role === 'primary' ? t.primary : t.additional} · ${row.starts_on} ${t.through} ${row.ends_on || t.open}`;
        const announce = (text, alert = false) => { status.textContent = text; status.setAttribute('role', alert ? 'alert' : 'status'); if (alert) status.focus({ preventScroll: true }); };
        function capture() {
            if (!form?.isConnected) return;
            draft.reason = form.elements.reason.value;
            for (const row of draft.rows) {
                row.role = form.elements[`role-${row.id}`].value;
                row.starts_on = form.elements[`start-${row.id}`].value;
                row.ends_on = form.elements[`end-${row.id}`].value || null;
            }
        }
        function beforeLeave() {
            if (!live()) return true;
            capture();
            if (pending) { announce(t.pending, true); return false; }
            return !dirty() || window.confirm(t.leave);
        }
        function action(label, run, enabled = () => true, style = 'btn-outline-primary', whileReading = false) {
            const control = node('button', { type: 'button', class: `btn mw-100 text-wrap ${style}` }, label);
            control.assignmentEnabled = enabled; control.assignmentWhileReading = whileReading;
            control.addEventListener('click', () => {
                if (!live() || !control.isConnected || control.disabled) return;
                Promise.resolve().then(run).catch(() => { if (live()) announce(t.read_failed, true); });
            }); return control;
        }
        const refresh = action(t.refresh, () => currentRead(true), () => !pending, 'btn-outline-primary');
        const retryRead = action(t.retry_read, () => readRetry?.());
        const retry = action(t.retry, () => send()); retry.assignmentRetry = true;
        const checkReceipt = action(t.receipt_check, () => readReceipt(pending?.operation_id), () => !!pending);
        checkReceipt.assignmentRetry = true;
        const discard = action(t.discard, () => {
            capture(); if (!saved || pending || !window.confirm(t.discard_question)) return;
            draft = { rows: structuredClone(saved.rows), reason: '' }; proposal = null; refused = false; mode = 'edit'; compare = false; render(); announce(t.discarded);
        }, () => !!saved && dirty() && !pending);
        const navigation = node('div', { class: 'd-flex gap-2 flex-wrap mb-3' }, refresh, discard,
            ...(back ? [action(t.back_programs, () => { if (beforeLeave()) back(); }, () => true, 'btn-link', true)] : []));
        root.append(navigation, status, retry, checkReceipt, retryRead, content); body.append(root);
        function sync() {
            if (!live()) return;
            for (const control of root.querySelectorAll('button')) {
                if (!control.assignmentEnabled) continue;
                control.disabled = !control.assignmentEnabled() || !!busy && !control.assignmentWhileReading || !!pending && !control.assignmentRetry && !control.assignmentWhileReading;
            }
            retry.hidden = !pending; checkReceipt.hidden = !pending; retryRead.hidden = !readRetry || !!pending;
            refresh.hidden = ['choose', 'history', 'lookup', 'receipt'].includes(mode);
            discard.hidden = !saved || !dirty() || !!pending || mode === 'lookup' || mode === 'receipt';
            for (const fieldset of content.querySelectorAll('fieldset')) fieldset.disabled = !saved?.editable || !!pending || !!busy && busy.kind !== 'review';
            root.toggleAttribute('data-private-confirmation-pending', !!pending);
            const reference = content.querySelector('#advisor-assignment-reference');
            if (reference) reference.readOnly = !!busy;
            content.setAttribute('aria-busy', busy ? 'true' : 'false');
        }
        function deny() {
            retained = null; receipt = null; lookupReference = '';
            denied = true; generation++; busy = null; saved = null; proposal = null; pending = null; draft = { rows: [], reason: '' }; readRetry = null; candidatePage = null; historyPage = null; form = null;
            root.replaceChildren(status); root.removeAttribute('data-private-confirmation-pending'); announce(t.denied, true); ui.invalidate?.(body, { retiredTitle: t.title });
        }
        const id = value => typeof value === 'string' && /^[0-9A-HJKMNP-TV-Z]{26}$/i.test(value);
        const text = value => typeof value === 'string' && value.length <= 12000;
        const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(`${value}T12:00:00Z`)) && new Date(`${value}T12:00:00Z`).toISOString().slice(0, 10) === value;
        const cursor = value => value === null || typeof value === 'string' && value.length > 0 && value.length <= 4000;
        function validRows(rows, labels = true) {
            return Array.isArray(rows) && rows.length <= 50 && new Set(rows.map(row => row?.id)).size === rows.length && rows.every(row => row && id(row.id) && id(row.advisor_person_id)
                && ['primary', 'additional'].includes(row.role) && date(row.starts_on) && (row.ends_on === null || date(row.ends_on) && row.ends_on >= row.starts_on) && (!labels || text(row.name)));
        }
        function validCurrent(data) {
            return data && validRows(data.rows) && text(data.revision) && !!data.revision && typeof data.editable === 'boolean' && typeof data.known_history === 'boolean'
                && text(data.status) && data.program && id(data.program.id) && text(data.program.code) && text(data.program.title) && (!saved || data.program.id === saved.program.id);
        }
        function validReview(data, submitted) {
            return data && id(data.operation_id) && typeof data.review_token === 'string' && data.review_token.length > 0 && data.review_token.length <= 16000
                && data.revision === saved.revision && data.reason === trim(submitted.reason) && validRows(data.rows, false) && validRows(data.before) && validRows(data.after)
                && same(data.rows, submitted.rows) && same(data.after, data.rows) && same(data.before, saved.rows);
        }
        function start(kind) {
            if (!live() || busy) return null;
            readRetry = null; const job = { kind, ticket: ++generation }; busy = job; sync(); return job;
        }
        function finish(job) { if (busy === job) { busy = null; sync(); } }
        async function currentRead(retain = true) {
            if (!live() || pending || busy) return;
            capture(); const job = start('current'); if (!job) return;
            announce(t.loading);
            try {
                const data = await request(base);
                if (!active(job)) return;
                if (!validCurrent(data) || retained && data.program.id !== retained.program) { deny(); return; }
                const returning = retained; retained = null;
                const existed = !!saved; saved = data;
                if (returning) draft = structuredClone(returning.draft);
                else if (!retain || !existed) draft = { rows: structuredClone(data.rows), reason: '' };
                compare = (existed && retain || !!returning) && dirty(); proposal = null; refused = false; needsRefresh = false; mode = 'edit';
                render(); announce(compare && same(draft.rows, saved.rows) ? t.matched : '');
            } catch (error) {
                if (!active(job)) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else { needsRefresh = true; readRetry = () => currentRead(retain); announce(saved ? t.refresh_failed : t.read_failed, true); }
            } finally { finish(job); }
        }
        async function review() {
            if (!live() || pending || busy || needsRefresh || !saved?.editable) return;
            capture(); if (!form.reportValidity() || same(draft.rows, saved.rows)) return;
            const submitted = structuredClone(draft), snapshot = JSON.stringify(submitted), job = start('review');
            announce(t.reviewing);
            try {
                const data = await request(base + 'review/', 'POST', { rows: facts(submitted.rows), reason: submitted.reason, revision: saved.revision });
                if (!active(job)) return;
                capture(); if (snapshot !== JSON.stringify(draft)) { announce(t.changed, true); return; }
                if (!validReview(data, submitted)) { deny(); return; }
                proposal = structuredClone(data); refused = false; mode = 'review'; render(); announce('');
            } catch (error) {
                if (!active(job)) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else { needsRefresh = true; announce(t.review_failed, true); }
            } finally { finish(job); }
        }
        async function send() {
            if (!live() || busy || !proposal || refused && !pending) return;
            if (!pending) pending = Object.freeze({ rows: structuredClone(proposal.rows), reason: proposal.reason, revision: proposal.revision,
                operation_id: proposal.operation_id, review_token: proposal.review_token });
            const original = pending, job = start('commit'); if (!job) return;
            announce(t.saving); let accepted = false;
            try {
                await request(base + 'commit/', 'POST', original); accepted = true;
                if (!active(job)) return;
                const data = await request(base);
                if (!active(job)) return;
                if (!validCurrent(data)) { deny(); return; }
                saved = data; pending = null; proposal = null; draft = { rows: structuredClone(data.rows), reason: '' }; needsRefresh = false; compare = false; refused = false; mode = 'edit';
                render(); announce(t.saved);
            } catch (error) {
                if (!active(job)) return;
                if ([401, 403, 404].includes(error.status)) deny();
                else if (!accepted && [400, 409, 410, 422].includes(error.status)) { pending = null; refused = true; needsRefresh = true; announce(t.refused, true); }
                else announce(accepted ? t.accepted_read_failed : t.uncertain, true);
            } finally { finish(job); }
        }
        async function readReceipt(reference) {
            if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(reference || '')) return;
            const original = pending, job = start('receipt'); if (!job) return;
            announce(t.reading);
            try {
                const result = await request(base + `receipts/${reference}/`);
                if (!active(job)) return;
                if (result?.student_id !== student || result.pursuit_id !== pursuit || result.operation_id !== reference
                    || result.status !== 'updated' || !Number.isSafeInteger(result.version) || result.version < 1
                    || !validRows(result.rows) || original && !same(original.rows, result.rows)) { deny(); return; }
                if (original) {
                    pending = null; proposal = null; refused = false; needsRefresh = false; compare = false;
                    draft = { rows: structuredClone(saved.rows), reason: '' };
                }
                receipt = result; receiptAfterConfirmation = !!original; lookupReference = reference; mode = 'receipt'; render(); announce('');
                content.querySelector('[data-assignment-receipt-title]')?.focus();
            } catch (error) {
                if (!active(job)) return;
                if ([401, 403].includes(error.status)) deny();
                else announce(t.receipt_failed, true);
            } finally { finish(job); }
        }
        function findReceipt() {
            capture(); receipt = null; mode = 'lookup'; readRetry = null; render(); announce('');
            content.querySelector('input')?.focus();
        }
        async function candidates(target = { search: '', after: null, stack: [] }) {
            if (!live() || pending || busy || !saved?.editable) return;
            capture(); const query = { ...target, stack: [...target.stack] }, job = start('candidates'); announce(t.reading);
            try {
                const data = await request('/sis/advisors/candidates/', 'POST', { search: query.search, ...(query.after ? { after: query.after } : {}) });
                if (!active(job)) return;
                if (!data || !Array.isArray(data.items) || data.items.length > 20 || !cursor(data.next_after) || new Set(data.items.map(item => item?.id)).size !== data.items.length
                    || data.items.some(item => !item || !id(item.id) || !text(item.given_name) || !text(item.family_name))) { deny(); return; }
                candidatePage = data; candidateTarget = query; mode = 'choose'; render(); announce('');
            } catch (error) {
                if (!active(job)) return;
                if ([401, 403, 404].includes(error.status)) deny(); else { readRetry = () => candidates(query); announce(t.read_failed, true); }
            } finally { finish(job); }
        }
        async function choose(person) {
            if (!live() || busy || pending || mode !== 'choose' || !candidatePage.items.includes(person) || draft.rows.length >= 50) return;
            const job = start('identity');
            try {
                const generated = await request('/sis/ui/operation-id/');
                if (!active(job)) return;
                if (!id(generated?.id) || [...draft.rows, ...saved.rows].some(row => row.id === generated.id)) { deny(); return; }
                draft.rows.push({ id: generated.id, advisor_person_id: person.id, name: `${person.given_name} ${person.family_name}`,
                    role: draft.rows.some(row => row.role === 'primary' && !row.ends_on) ? 'additional' : 'primary', starts_on: '', ends_on: null });
                mode = 'edit'; render(); announce('');
            } catch (error) {
                if (!active(job)) return;
                if ([401, 403, 404].includes(error.status)) deny(); else { readRetry = () => choose(person); announce(t.read_failed, true); }
            } finally { finish(job); }
        }
        async function history(target = { cursor: null, stack: [] }) {
            if (!live() || pending || busy) return;
            capture(); const query = { ...target, stack: [...target.stack] }, job = start('history'); announce(t.reading);
            try {
                const data = await request(base + 'history/', 'POST', { ...(query.cursor ? { cursor: query.cursor } : {}) });
                if (!active(job)) return;
                if (!data || !Array.isArray(data.items) || data.items.length > 20 || !cursor(data.next_cursor)
                    || new Set(data.items.map(item => item?.version)).size !== data.items.length || data.items.some(item => !item || !Number.isSafeInteger(item.version) || item.version < 1
                        || !text(item.recorded_at) || !Number.isFinite(Date.parse(item.recorded_at)) || !text(item.reason) || !validRows(item.rows))) { deny(); return; }
                historyPage = data; historyTarget = query; mode = 'history'; render(); announce('');
            } catch (error) {
                if (!active(job)) return;
                if ([401, 403, 404].includes(error.status)) deny(); else { readRetry = () => history(query); announce(t.read_failed, true); }
            } finally { finish(job); }
        }
        const list = rows => rows.length ? node('ul', {}, ...rows.map(row => node('li', { class: 'text-break' }, describe(row)))) : node('p', {}, t.empty);
        function render() {
            if (!live()) return;
            content.replaceChildren(); form = null;
            if (saved) content.append(node('h3', { class: 'h5' }, `${saved.program.code} · ${saved.program.title}`));
            if (mode === 'receipt') {
                content.append(node('h4', { class: 'h5', tabindex: '-1', 'data-assignment-receipt-title': '' }, t.receipt_title),
                    node('p', { class: 'text-break' }, t.receipt_reference + ' ', node('code', {}, receipt.operation_id)),
                    node('p', {}, `${t.decision} ${receipt.version}`), node('p', {}, t.receipt_help), list(receipt.rows),
                    action(t.receipt_current, () => currentRead(!receiptAfterConfirmation && dirty())),
                    action(t.receipt_find, findReceipt));
            } else if (mode === 'lookup') {
                const input = node('input', { id: 'advisor-assignment-reference', type: 'text', class: 'form-control',
                    value: lookupReference, required: true, maxlength: 26, pattern: '[0-7][0-9A-HJKMNP-TV-Z]{25}', autocomplete: 'off' });
                const lookup = node('form', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, t.receipt_reference), input,
                    action(t.receipt_check, () => { if (lookup.reportValidity()) return readReceipt(input.value); }));
                input.addEventListener('input', () => { lookupReference = input.value; });
                lookup.addEventListener('submit', event => {
                    event.preventDefault(); if (lookup.reportValidity()) void readReceipt(input.value);
                });
                content.append(lookup, action(t.back, () => { mode = 'edit'; render(); announce(''); }));
            } else if (mode === 'choose') {
                const input = node('input', { type: 'search', id: `advisor-search-${pursuit}`, class: 'form-control', maxlength: '80', value: candidateTarget.search });
                const searchForm = node('form', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, t.find), input,
                    action(t.search, () => candidates({ search: input.value, after: null, stack: [] })));
                searchForm.addEventListener('submit', event => { event.preventDefault(); void candidates({ search: input.value, after: null, stack: [] }); }); content.append(searchForm);
                for (const person of candidatePage.items) content.append(node('article', { class: 'border rounded bg-white p-3 mb-2' },
                    node('h4', { class: 'h6' }, `${person.given_name} ${person.family_name}`), action(t.choose, () => choose(person), () => draft.rows.length < 50)));
                if (!candidatePage.items.length) content.append(node('p', { role: 'status' }, t.no_candidates));
                content.append(node('div', { class: 'd-flex gap-2 flex-wrap' },
                    ...(candidateTarget.stack.length ? [action(t.previous_candidates, () => candidates({ search: candidateTarget.search, after: candidateTarget.stack.at(-1), stack: candidateTarget.stack.slice(0, -1) }))] : []),
                    ...(candidatePage.next_after ? [action(t.more_candidates, () => candidates({ search: candidateTarget.search, after: candidatePage.next_after, stack: [...candidateTarget.stack, candidateTarget.after] }))] : []),
                    action(t.back, () => { mode = 'edit'; readRetry = null; render(); announce(''); }, () => true, 'btn-link')));
            } else if (mode === 'history') {
                for (const item of historyPage.items) content.append(node('article', { class: 'border rounded bg-white p-3 mb-3' },
                    node('h4', { class: 'h6' }, `${t.decision} ${item.version} · ${item.recorded_at}`), node('p', { class: 'text-break', style: 'white-space:pre-wrap' }, item.reason), list(item.rows)));
                if (!historyPage.items.length) content.append(node('p', {}, t.no_history));
                content.append(node('div', { class: 'd-flex gap-2 flex-wrap' },
                    ...(historyTarget.stack.length ? [action(t.previous_history, () => history({ cursor: historyTarget.stack.at(-1), stack: historyTarget.stack.slice(0, -1) }))] : []),
                    ...(historyPage.next_cursor ? [action(t.more_history, () => history({ cursor: historyPage.next_cursor, stack: [...historyTarget.stack, historyTarget.cursor] }))] : []),
                    action(t.back, () => currentRead(true), () => true, 'btn-link')));
            } else if (mode === 'review') {
                content.append(node('h4', { class: 'h6' }, t.before), proposal.before.length ? list(proposal.before) : node('p', {}, t.no_before),
                    node('h4', { class: 'h6' }, t.after), proposal.after.length ? list(proposal.after) : node('p', {}, t.clear),
                    node('p', { class: 'text-break', style: 'white-space:pre-wrap' }, proposal.reason), node('p', { class: 'form-text' }, t.scope),
                    node('p', { class: 'text-break' }, t.receipt_reference + ' ', node('code', {}, proposal.operation_id)),
                    node('div', { class: 'd-flex gap-2 flex-wrap' }, action(t.keep, () => currentRead(true), () => !pending, 'btn-link'),
                        action(t.confirm, () => send(), () => !pending && !refused, 'btn-primary')));
            } else if (saved) {
                content.append(node('p', {}, t.intro), node('p', { class: 'form-text' }, saved.editable ? t.help : t.historical));
                if (compare) content.append(node('h4', { class: 'h6' }, t.current), list(saved.rows), node('h4', { class: 'h6' }, t.proposed));
                form = node('form'); const fields = node('fieldset', { class: 'border-0 p-0 m-0' }, node('legend', { class: 'visually-hidden' }, t.proposed));
                for (const row of draft.rows) {
                    const summary = node('summary', { class: 'fw-semibold text-break' }, describe(row));
                    const role = node('select', { id: `advisor-${row.id}-role`, name: `role-${row.id}`, class: 'form-select' }, node('option', { value: 'primary' }, t.primary_option), node('option', { value: 'additional' }, t.additional_option)); role.value = row.role;
                    const start = node('input', { id: `advisor-${row.id}-start`, name: `start-${row.id}`, type: 'date', class: 'form-control', required: true, value: row.starts_on });
                    const end = node('input', { id: `advisor-${row.id}-end`, name: `end-${row.id}`, type: 'date', class: 'form-control', value: row.ends_on || '', min: row.starts_on });
                    const changed = () => { capture(); end.min = start.value; summary.textContent = describe(row); sync(); };
                    [role, start, end].forEach(input => { input.addEventListener('input', changed); input.addEventListener('change', changed); });
                    const field = (label, input) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input);
                    fields.append(node('details', { class: 'border rounded bg-white p-3 mb-3', open: !saved.rows.some(item => item.id === row.id) }, summary,
                        field(t.type, role), field(t.start, start), field(t.end, end),
                        ...(saved.editable ? [action(t.remove, () => { capture(); draft.rows = draft.rows.filter(item => item !== row); proposal = null; render(); })] : [])));
                }
                if (!draft.rows.length) fields.append(node('p', { class: 'alert alert-info', role: 'status' }, t.empty));
                const reason = node('textarea', { id: `advisor-reason-${pursuit}`, name: 'reason', class: 'form-control', rows: '3', required: true, maxlength: '10000' }); reason.value = draft.reason;
                reason.addEventListener('input', () => { capture(); sync(); }); fields.append(node('label', { for: reason.id, class: 'form-label' }, t.reason), reason);
                const reviewButton = node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, t.review);
                reviewButton.assignmentEnabled = () => !!saved.editable && !needsRefresh && !same(draft.rows, saved.rows);
                form.append(fields, node('div', { class: 'd-flex gap-2 flex-wrap mt-3' },
                    ...(saved.editable && draft.rows.length < 50 ? [action(t.add, () => candidates())] : []), reviewButton,
                    action(t.receipt_find, findReceipt),
                    ...(ui.can('sis:audit:read') ? [action(t.history, () => history())] : []),
                    ...(['sis:history:verify', 'sis:audit:read', 'sis:student:read', 'sis:advising:manage'].every(ui.can) ? [action(ui.historyCheckLabels.check_advisors, () => {
                        checkHistory();
                    })] : [])));
                form.addEventListener('submit', event => { event.preventDefault(); void review(); }); content.append(form);
            }
            sync();
        }
        function checkHistory() {
            if (!live() || busy || pending || !saved) return;
            capture(); let handoff = { program: saved.program.id, draft: structuredClone(draft) }, child = null, watcher = null, returningAllowed = true;
            const cleanup = () => { returningAllowed = false; handoff = null; watcher?.disconnect(); window.removeEventListener('pagehide', cleanup); };
            try {
                child = ui.historyChecks().open('advisors', pursuit, () => {
                    if (!returningAllowed || !child || !window.privateWorkflowActive(child)) return;
                    const returning = handoff; cleanup(); open(student, pursuit, back, returning);
                }, { studentId: student, onDenied: () => { handoff = null; } });
                watcher = new MutationObserver(() => { if (!child.isConnected || !window.privateWorkflowActive(child)) cleanup(); });
                watcher.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'open'] });
                window.addEventListener('pagehide', cleanup);
            } catch { cleanup(); if (live()) announce(t.read_failed, true); }
        }
        const surface = root.closest('dialog, #record-drawer, .modal');
        const hiding = event => { if (live() && !beforeLeave()) event.preventDefault(); };
        const cancel = event => { if (pending && live()) { event.preventDefault(); event.stopImmediatePropagation(); announce(t.pending, true); } };
        const navigationGuard = event => {
            if (event.target.closest?.('[data-bs-dismiss], .btn-close, [data-directory-privacy-refresh]')) return;
            if (live() && event.target.closest?.('button, a[href], input, select') && !root.contains(event.target) && !beforeLeave()) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        };
        const unloading = event => { if (live() && (pending || dirty())) { event.preventDefault(); event.returnValue = ''; } };
        function exit() {
            if (disposed) return;
            disposed = true; retained = null; receipt = null; lookupReference = ''; generation++; busy = null; saved = null; proposal = null; pending = null; draft = { rows: [], reason: '' }; readRetry = null; candidatePage = null; historyPage = null; form = null;
            root.replaceChildren(); root.removeAttribute('data-private-confirmation-pending'); observer.disconnect();
            surface?.removeEventListener('hide.bs.offcanvas', hiding); surface?.removeEventListener('hide.bs.modal', hiding); surface?.removeEventListener('cancel', cancel, true);
            document.removeEventListener('click', navigationGuard, true); window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exit);
        }
        const observer = new MutationObserver(() => { if (!root.isConnected || !window.privateWorkflowActive(root)) exit(); });
        observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'open'] });
        surface?.addEventListener('hide.bs.offcanvas', hiding); surface?.addEventListener('hide.bs.modal', hiding); surface?.addEventListener('cancel', cancel, true);
        document.addEventListener('click', navigationGuard, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exit);
        sync(); void currentRead(false); return { beforeLeave };
    }
    function followUp(student, pursuit, back, labels, editor, path) {
        const body = openDrawer(labels.title, labels.context, { studentId: student });
        const host = node('section');
        let mounted = null;
        const leave = button(labels.back_programs ?? labels.back, () => {
            if (ui.active(body) && mounted?.beforeLeave()) return back();
        }, 'btn-link');
        if (back) body.append(leave);
        body.append(host);
        mounted = editor.mount(host, `/sis/students/${student}/programs/${pursuit}/${path}/`, {
            student, pursuit,
            onDenied() {
                leave.remove();
                ui.invalidate?.(body, { retiredTitle: labels.title });
            },
        });
    }
    function checkins(student, pursuit, back) {
        const labels = JSON.parse(document.getElementById('advising-checkin-labels').textContent);
        followUp(student, pursuit, back, labels, window.createAdvisingCheckIns({ node, request }), 'checkins');
    }
    function appointments(student, pursuit, back) {
        const labels = JSON.parse(document.getElementById('advising-appointment-labels').textContent);
        followUp(student, pursuit, back, labels, window.createAdvisingAppointments({ node, request, labels }), 'appointments');
    }
    async function availability(search = '', after = null, stack = []) {
        const t = JSON.parse(document.getElementById('advising-availability-labels').textContent);
        const body = openDrawer(t.title);
        const data = await request('/sis/advising-availability/candidates/', 'POST', { search, after });
        if (!body.isConnected) return;
        const input = node('input', { id: 'availability-search', type: 'search', maxlength: '80', class: 'form-control', value: search });
        const form = node('form', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, t.find), input,
            node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, t.search));
        form.addEventListener('submit', event => { event.preventDefault(); task(() => availability(input.value)); });
        body.append(form);
        for (const person of data.items) body.append(node('article', { class: 'surface bg-white p-3 mb-3' },
            node('h3', { class: 'h6' }, `${person.given_name} ${person.family_name}`), button(t.choose, () => {
                const host = openDrawer(t.title);
                const section = node('section'); host.append(section);
                return window.createAdvisingAvailability({ node, request, labels: t }).manage(section,
                    `/sis/advising-availability/${person.id}/`, { hostPerson: person.id, back: () => availability(search, after, stack) });
            })));
        if (!data.items.length) body.append(node('p', { role: 'status' }, t.no_hosts));
        body.append(node('div', { class: 'inline-actions' },
            ...(stack.length ? [button(t.previous_advisors, () => availability(search, stack.at(-1), stack.slice(0, -1)))] : []),
            ...(data.next_after ? [button(t.more_advisors, () => availability(search, data.next_after, [...stack, after]))] : [])));
    }
    return { open, checkins, appointments, availability };

};
