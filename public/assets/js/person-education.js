/* Shared educational-background editor. Private values remain in this page's memory. */
(() => {
    'use strict';
    const keys = Object.freeze(['key', 'institution', 'institution_code', 'start_date', 'end_date',
        'major', 'degree', 'conferred_date', 'gpa', 'gpa_max']);
    const details = entries => entries.map(entry => Object.fromEntries(keys.map(key => [key, entry[key] || ''])));
    const equal = (a, b) => !a || !b ? a === b : keys.every(key => (a[key] || '') === (b[key] || ''));
    const valid = (value, version = 0) => Number.isSafeInteger(value?.version) && value.version >= version
        && Array.isArray(value.entries) && value.entries.length <= 20
        && new Set(value.entries.map(row => row?.key)).size === value.entries.length
        && value.entries.every(row => row && typeof row.key === 'string' && /^[a-z][a-z0-9_-]{0,39}$/.test(row.key)
            && typeof row.institution === 'string' && row.institution.trim()
            && keys.every(key => row[key] === undefined || typeof row[key] === 'string' && row[key].length <= 382)
            && (row.feedback === undefined || typeof row.feedback === 'string' && row.feedback.length <= 2000));
    function combine(baseline, draft, current) {
        const byKey = values => new Map(values.map(row => [row.key, row]));
        const before = byKey(baseline), local = byKey(draft), saved = byKey(current);
        const entries = [], clashes = [];
        for (const key of new Set([...saved.keys(), ...local.keys(), ...before.keys()])) {
            const old = before.get(key), edit = local.get(key), fresh = saved.get(key);
            if (equal(old, edit) || equal(edit, fresh)) {
                if (fresh) entries.push(fresh);
            } else if (equal(old, fresh) && (edit || (old?.review_status === fresh?.review_status
                && old?.feedback === fresh?.feedback))) {
                if (edit) entries.push({ ...fresh, ...details([edit])[0] });
            } else {
                clashes.push({ edit, fresh });
                if (fresh) entries.push(fresh);
            }
        }
        return { entries, clashes };
    }
    window.createPersonEducationDraft = record => {
        const baseline = JSON.stringify(details(record.entries));
        const version = record.version;
        return Object.freeze({
            changed: entries => JSON.stringify(details(entries)) !== baseline,
            command: (entries, reason) => ({ entries: details(entries), version, reason }),
        });
    };
    let sequence = 0;
    window.createPersonEducation = ({ node, request, task, notify, labels: L }) => ({
        mount(container, endpoint, { personId, canReview = false, open = false, requestUpdate = null } = {}) {
            const identity = `education-editor-${++sequence}`;
            const content = node('section', { id: identity, hidden: true, 'aria-label': 'Institutions attended editor' });
            const toggle = node('button', { type: 'button', class: 'btn btn-outline-primary',
                'aria-controls': identity, 'aria-expanded': 'false' }, 'Institutions attended');
            let serial = 0, expanded = false, pending = false, record = null, draft = null, leave = () => true;
            let recoveryPending = () => false;
            const current = ticket => ticket === serial && window.privateWorkflowActive(container);
            const verified = (result, version = 0) => {
                if (!personId || result?.person_id !== personId || !valid(result, version)) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                return result;
            };
            const show = () => {
                expanded = true; content.hidden = false;
                toggle.textContent = 'Close institutions'; toggle.setAttribute('aria-expanded', 'true');
            };
            const close = () => {
                serial++; expanded = false; content.replaceChildren(); content.hidden = true;
                record = null; draft = null; recoveryPending = () => false; leave = () => true;
                toggle.textContent = 'Institutions attended'; toggle.setAttribute('aria-expanded', 'false'); toggle.focus();
            };
            async function load() {
                const ticket = ++serial;
                const notice = node('p', { role: 'status', tabindex: '-1' }, L.loading);
                show(); content.replaceChildren(notice); notice.focus();
                try {
                    const result = await request(endpoint);
                    if (!current(ticket)) return;
                    record = verified(result); draw();
                    (content.querySelector('summary') || content.querySelector('button') || toggle).focus();
                } catch (error) {
                    if (!current(ticket)) return;
                    const denied = [401, 403, 404].includes(error.status);
                    notice.setAttribute('role', 'alert'); notice.textContent = denied ? L.denied : L.load_failed;
                    if (!denied) content.append(node('button', { type: 'button', class: 'btn btn-outline-primary',
                        onclick: () => { if (current(ticket)) return load(); },
                    }, L.retry));
                    notice.focus();
                }
            }
            async function receipt(version, original = null) {
                const action = original ? original.review_status || 'details_updated' : null;
                const response = await request(endpoint + 'receipt/', 'POST',
                    original ? { ...original, version, action } : { version });
                const saved = response?.receipt;
                if (!saved) return null;
                if (!personId || saved.person_id !== personId || saved.version !== version
                    || !Object.hasOwn(L.receipt_actions, saved.action) || (action && saved.action !== action)
                    || (saved.action !== 'details_updated' && !canReview)
                    || typeof saved.recorded_at !== 'string' || !Number.isFinite(Date.parse(saved.recorded_at))) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                return saved;
            }
            function finder() {
                const field = node('input', { type: 'number', id: identity + '-revision', required: true,
                    class: 'form-control', min: 1, max: 2000, step: 1, inputmode: 'numeric', autocomplete: 'off' });
                const result = node('p', { class: 'text-break', role: 'status', tabindex: '-1' });
                const search = node('form', {}, node('label', { for: field.id, class: 'form-label' }, L.receipt_version),
                    field, node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, L.receipt_find));
                const panel = node('details', { class: 'mt-3' }, node('summary', {}, L.receipt_find), search, result);
                let revision = 0;
                const clear = () => { revision++; result.textContent = ''; };
                panel.addEventListener('toggle', () => { if (!panel.open) clear(); });
                field.addEventListener('input', clear);
                search.addEventListener('submit', async event => {
                    event.preventDefault();
                    if (!panel.open || pending || recoveryPending() || !search.reportValidity()) return;
                    const ticket = serial, read = ++revision, number = field.valueAsNumber;
                    const live = () => current(ticket) && content.contains(panel) && panel.open && read === revision
                        && field.valueAsNumber === number && !pending && !recoveryPending();
                    if (!live()) return;
                    result.textContent = L.receipt_reading;
                    try {
                        const saved = await receipt(number);
                        if (!live()) return;
                        result.textContent = saved ? [L.receipt_version + ' ' + number, L.receipt_actions[saved.action],
                            new Date(saved.recorded_at).toLocaleString(), L.receipt_original].join(' · ') : L.receipt_missing;
                    } catch (error) {
                        if (!live()) return;
                        if ([401, 403, 404].includes(error.status)) {
                            serial++; record = null; draft = null; leave = () => true;
                            content.replaceChildren(result);
                            result.setAttribute('role', 'alert');
                            result.textContent = L.denied;
                        } else result.textContent = L.receipt_missing;
                    }
                    result.focus();
                });
                return { panel, clear };
            }
            function draw(focusKey = null, retained = null) {
                let entries = (retained?.entries || record.entries).map(entry => ({ ...entry }));
                const feedbackDrafts = retained?.messages || new Map();
                const openCards = retained?.openCards || new Set();
                const openReviews = retained?.openReviews || new Set();
                draft = window.createPersonEducationDraft(record);
                const form = node('form', { class: 'record-form mt-3' });
                const controls = node('fieldset');
                const list = node('div');
                const status = node('p', { class: 'form-text', role: 'status', 'aria-atomic': 'true' });
                const reasonId = `${identity}-reason`;
                const reason = node('textarea', { id: reasonId, name: 'reason', class: 'form-control',
                    rows: '2', maxlength: '1000', required: record.version > 0 });
                reason.value = retained?.reason || '';
                const save = node('button', { type: 'submit', class: 'btn btn-primary' }, 'Save background');
                const add = node('button', { type: 'button', class: 'btn btn-outline-primary' }, 'Add institution');
                const comparison = node('section', { hidden: true, class: 'mt-3 text-break' });
                let conflict = false, comparing = false;
                const lookup = finder();
                const check = node('button', { type: 'button', class: 'btn btn-outline-primary', hidden: true },
                    L.receipt_check);
                const expected = node('p', { hidden: true }, L.receipt_pending + ' · ' + (record.version + 1));
                const writer = window.createPrivateProfileAction({ root: form, request, task, status,
                    onDenied: () => { content.replaceChildren(form); record = null; draft = null; leave = () => true; },
                    onConflict: showConflict,
                });
                recoveryPending = () => writer.pending;
                function read() {
                    return entries.map(entry => ({ ...entry, ...Object.fromEntries(keys.filter(key => key !== 'key')
                        .map(key => [key, list.querySelector(`[data-entry="${entry.key}"] [data-field="${key}"]`).value])) }));
                }
                function showConflict() {
                    conflict = true; save.disabled = true; comparison.hidden = false;
                    list.querySelectorAll('[data-education-review]').forEach(button => { button.disabled = true; });
                    const ticket = serial;
                    const active = () => current(ticket) && form.isConnected;
                    const message = node('p', { role: 'status', tabindex: '-1' }, L.compare_help);
                    const control = (label, run) => node('button', { type: 'button', class: 'btn btn-outline-primary text-wrap',
                        onclick: event => { if (active() && event.currentTarget.isConnected) return run(); },
                    }, label);
                    const refresh = control(L.compare, async () => {
                        if (comparing || pending) return;
                        comparing = true; toggle.disabled = true; controls.disabled = true; refresh.disabled = true;
                        message.setAttribute('role', 'status'); message.textContent = L.loading; message.focus();
                        try {
                            const saved = await request(endpoint);
                            if (!active()) return;
                            verified(saved, record.version);
                            const reviewed = combine(record.entries, read(), saved.entries);
                            const describe = (entry, fields = keys.slice(1)) => entry
                                ? node('ul', { class: 'mb-2' }, ...fields.filter(key => entry[key])
                                    .map(key => node('li', {}, node('span', { class: 'fw-semibold' }, L[key]), ' · ', entry[key])))
                                : node('p', {}, L.removed);
                            const clashes = reviewed.clashes.map(({ edit, fresh }) => {
                                const changed = keys.slice(1).filter(key => (edit?.[key] || '') !== (fresh?.[key] || ''));
                                return node('li', {}, node('p', { class: 'fw-semibold' }, fresh?.institution || edit?.institution),
                                    node('p', {}, L.draft), describe(edit, changed),
                                    node('p', {}, L.saved_entry), describe(fresh, changed));
                            });
                            const adopt = keep => {
                                if (!active() || comparing) return;
                                const visible = [...list.querySelectorAll('details[data-entry]')];
                                const retained = keep ? {
                                    entries: reviewed.entries, reason: reason.value,
                                    messages: new Map(visible.map(card => [card.dataset.entry, card.querySelector('textarea')?.value])),
                                    openCards: new Set(visible.filter(card => card.open).map(card => card.dataset.entry)),
                                    openReviews: new Set(visible.filter(card => card.querySelector('details')?.open)
                                        .map(card => card.dataset.entry)),
                                } : null;
                                record = saved; draw(null, retained);
                                content.querySelector('button[type="submit"]')?.focus();
                            };
                            message.textContent = reviewed.clashes.length ? L.clashes_help : L.ready;
                            const names = saved.entries.length ? node('ul', { 'aria-label': L.saved },
                                ...saved.entries.map(entry => node('li', {}, entry.institution))) : node('p', {}, L.empty);
                            comparison.replaceChildren(message, names,
                                ...(clashes.length ? [node('ul', { 'aria-label': L.clashes }, ...clashes)] : []),
                                ...(reviewed.entries.length > 20 ? [node('p', {}, L.limit)] : []),
                                node('div', { class: 'd-flex flex-wrap gap-2' },
                                    ...(reviewed.entries.length <= 20 ? [control(L.keep, () => adopt(true))] : []),
                                    control(L.use_saved, () => adopt(false)), control(L.edit, () => {
                                        controls.disabled = false; showConflict(); (list.querySelector('summary') || add).focus();
                                    })));
                            message.focus();
                        } catch (error) {
                            if (!active()) return;
                            message.setAttribute('role', 'alert');
                            if ([401, 403, 404].includes(error.status)) {
                                record = null; draft = null; leave = () => true;
                                content.replaceChildren(message); message.textContent = L.denied;
                            } else {
                                controls.disabled = false; refresh.disabled = false; message.textContent = L.compare_failed;
                            }
                            message.focus();
                        } finally { comparing = false; if (current(ticket)) toggle.disabled = false; }
                    });
                    comparison.replaceChildren(message, refresh);
                }
                async function write(path, payload, control, checking = false) {
                    if (pending || conflict || !form.isConnected || (checking && !writer.pending)) return;
                    lookup.clear();
                    lookup.panel.hidden = true;
                    check.hidden = true;
                    expected.hidden = false;
                    const ticket = serial;
                    let refreshed = false;
                    pending = true; toggle.disabled = true;
                    try {
                        await writer.submit(payload, control, async original => {
                            let acceptedVersion = original.version + 1;
                            if (checking) {
                                try {
                                    const saved = await receipt(original.version + 1, original);
                                    if (!saved) throw new Error(L.receipt_missing);
                                } catch (error) {
                                    if ([401, 403, 404].includes(error.status)) throw error;
                                    throw new Error(L.receipt_missing);
                                }
                            } else {
                                const result = await request(path, 'POST', original);
                                if (result?.status !== 'saved' || ![original.version, acceptedVersion].includes(result.version)) {
                                    throw new Error(L.receipt_missing);
                                }
                                acceptedVersion = result.version;
                            }
                            if (!current(ticket)) return null;
                            try {
                                const result = verified(await request(endpoint));
                                if (result.version < acceptedVersion) throw new Error(L.receipt_missing);
                                return result;
                            } catch (error) {
                                if (![401, 403, 404].includes(error.status)) throw Object.assign(new Error(), { status: 503 });
                                throw error;
                            }
                        }, saved => {
                            if (!current(ticket)) return;
                            record = saved; draw(); refreshed = true;
                            notify('Educational background saved.');
                        });
                    } finally {
                        pending = false;
                        if (current(ticket)) {
                            toggle.disabled = recoveryPending();
                            if (writer.pending && form.isConnected) {
                                check.hidden = check.disabled = false;
                                check.onclick = () => write(path, payload, control, true);
                                if (checking) status.textContent = L.receipt_missing;
                            } else {
                                expected.hidden = true;
                                lookup.panel.hidden = false;
                            }
                            if (refreshed) toggle.focus();
                        }
                    }
                }
                function paint(focus = null) {
                    list.replaceChildren();
                    entries.forEach((entry, index) => {
                        const card = node('details', { class: 'border rounded p-3 mb-3',
                            open: focus === entry.key || !entry.institution || openCards.has(entry.key),
                            'data-entry': entry.key });
                        const summary = node('summary', { class: 'fw-semibold mb-3' }, entry.institution || `Institution ${index + 1}`);
                        card.append(summary);
                        const state = { unreviewed: 'Not yet reviewed', reviewed: 'Reviewed', changes_requested: 'Changes requested' }[entry.review_status] || 'Not yet reviewed';
                        card.append(node('p', { class: entry.review_status === 'changes_requested' ? 'alert alert-warning' : 'form-text' }, state));
                        if (entry.feedback) card.append(node('p', {}, entry.feedback));
                        const grid = node('div', { class: 'row g-3 mb-3' });
                        for (const [key, label, type, maximum] of [
                            ['institution', 'Institution name', 'text', 191], ['institution_code', 'School code', 'text', 40],
                            ['start_date', 'Attended from', 'date'], ['end_date', 'Attended through', 'date'],
                            ['major', 'Field of study', 'text', 191], ['degree', 'Qualification awarded', 'text', 191],
                            ['conferred_date', 'Awarded on', 'date'], ['gpa', 'Reported GPA', 'text', 191],
                            ['gpa_max', 'Original GPA maximum', 'text', 191],
                        ]) {
                            const id = `${identity}-${++sequence}`;
                            const input = node('input', { id, type, class: 'form-control', value: entry[key] || '',
                                name: `entries.${index}.${key}`, 'data-field': key, maxlength: maximum,
                                required: key === 'institution', autocomplete: 'off',
                                ...(['gpa', 'gpa_max'].includes(key) ? { inputmode: 'decimal' } : {}) });
                            if (key === 'institution') input.addEventListener('input', () => {
                                summary.textContent = input.value.trim() || `Institution ${index + 1}`;
                            });
                            grid.append(node('div', { class: 'col-12 col-md-6' },
                                node('label', { for: id, class: 'form-label' }, label), input));
                        }
                        card.append(grid);
                        const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
                        for (const [label, offset] of [['Move up', -1], ['Move down', 1]]) {
                            actions.append(node('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary',
                                disabled: index + offset < 0 || index + offset >= entries.length,
                                'aria-label': `${label}: ${entry.institution || 'institution ' + (index + 1)}`,
                                onclick: () => {
                                    if (pending) return;
                                    entries = read();
                                    [entries[index], entries[index + offset]] = [entries[index + offset], entries[index]];
                                    paint(entry.key);
                                } }, label));
                        }
                        actions.append(node('button', { type: 'button', class: 'btn btn-sm btn-outline-danger',
                            'aria-label': `Remove ${entry.institution || 'institution ' + (index + 1)}`, onclick: () => {
                                if (pending) return;
                                entries = read(); entries.splice(index, 1); paint(); add.focus();
                            } }, node('i', { class: 'bi bi-trash', 'aria-hidden': 'true' }), node('span', { class: 'visually-hidden' }, 'Remove institution')));
                        card.append(actions);
                        if (canReview) {
                            const review = node('details', { class: 'mt-3', open: openReviews.has(entry.key) }, node('summary', {}, 'Review entry'));
                            const messageId = `${identity}-${++sequence}`;
                            const message = node('textarea', { id: messageId, class: 'form-control mt-2', rows: '2', maxlength: '1000' });
                            message.value = feedbackDrafts.get(entry.key) || '';
                            message.addEventListener('input', () => {
                                message.setCustomValidity('');
                                feedbackDrafts.set(entry.key, message.value);
                            });
                            review.append(node('label', { for: messageId, class: 'form-label mt-2' }, 'Message to applicant'), message,
                                node('p', { class: 'form-text' }, 'This message is visible to the applicant. Reviewed does not verify a credential or award credit.'));
                            const reviewActions = node('div', { class: 'd-flex flex-wrap gap-2' });
                            for (const [label, outcome] of [['Mark reviewed', 'reviewed'], ['Request changes', 'changes_requested']]) {
                                const button = node('button', { type: 'button', class: 'btn btn-sm btn-outline-primary',
                                    disabled: conflict, 'data-education-review': '', onclick: () => {
                                    if (pending || conflict) return;
                                    if (draft.changed(read())) {
                                        status.textContent = 'Save background changes before reviewing an institution.';
                                        save.focus(); return;
                                    }
                                    if (!message.value.trim()) {
                                        message.setCustomValidity('Enter a message for the applicant.'); message.reportValidity(); return;
                                    }
                                    write(`${endpoint}review/`, { entry_key: entry.key, review_status: outcome,
                                        version: record.version, reason: message.value }, button);
                                } }, label);
                                reviewActions.append(button);
                            }
                            review.append(reviewActions); card.append(review);
                        }
                        list.append(card);
                    });
                    if (!entries.length) list.append(node('p', { class: 'form-text' }, 'No institutions have been provided.'));
                    add.disabled = entries.length >= 20;
                    if (!conflict) status.textContent = `${entries.length} of 20 institutions`;
                    if (focus) list.querySelector(`[data-entry="${focus}"] input`)?.focus();
                }
                add.addEventListener('click', () => {
                    if (pending || entries.length >= 20) return;
                    entries = read();
                    const key = `school_${crypto.randomUUID().replaceAll('-', '').slice(0, 26)}`;
                    entries.push({ key, review_status: 'unreviewed', feedback: '' }); paint(key);
                });
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (pending || conflict) return;
                    // Expand entries before native validation so every invalid control can receive focus.
                    list.querySelectorAll('details[data-entry]').forEach(card => { card.open = true; });
                    if (!form.reportValidity()) return;
                    const values = read();
                    if (!draft.changed(values)) { status.textContent = 'There are no background changes to save.'; return; }
                    write(endpoint, draft.command(values, reason.value), save);
                });
                controls.append(node('legend', { class: 'h5' }, 'Educational background'),
                    node('p', { class: 'form-text' }, 'List previous schools, colleges or universities. Dates, qualifications and GPA are optional. Leave unknown dates blank. GPA uses the original institution’s scale; no credits or grades are awarded here.'),
                    list, node('div', { class: 'mb-3' }, node('label', { for: reasonId, class: 'form-label' },
                        record.version > 0 ? 'Reason for update' : 'Reason for update (optional)'), reason),
                    status, node('div', { class: 'd-flex flex-wrap gap-2' }, add, save));
                if (requestUpdate) controls.append(node('button', { type: 'button', class: 'btn btn-outline-primary mt-3',
                    onclick: event => task(() => leave() && requestUpdate(), event.currentTarget),
                }, 'Request an education update'));
                leave = () => {
                    if (pending || recoveryPending()) { status.textContent = 'Wait for the current save before starting another task.'; return false; }
                    if (conflict) { comparison.querySelector('button:not(:disabled)')?.focus(); return false; }
                    const changed = draft.changed(read());
                    const unfinished = [...form.querySelectorAll('textarea')].find(input => input.value.trim());
                    if (changed || unfinished) {
                        form.querySelectorAll('details').forEach(card => { card.open = true; });
                        status.textContent = 'Save or clear background changes and finish review feedback before starting another task. Your draft is still here.';
                        (changed ? save : unfinished).focus(); return false;
                    }
                    return true;
                };
                form.append(controls, comparison, expected, check);
                content.replaceChildren(form, node('p', { class: 'form-text' }, L.receipt_version + ' · ' + record.version),
                    lookup.panel);
                paint(focusKey);
            }
            toggle.addEventListener('click', () => {
                if (pending || recoveryPending()) return;
                if (expanded) close(); else task(load, toggle);
            });
            container.replaceChildren(toggle, content);
            if (open) task(load, toggle);
            return {
                beforeLeave: () => !expanded || leave(),
                async open() {
                    if (!expanded) await load();
                    if (!expanded || !container.isConnected) return;
                    (content.querySelector('summary') || content.querySelector('button') || toggle).focus();
                },
            };
        },
    });
})();
