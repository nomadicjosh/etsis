/* Existing hold end/note writers accept an exact actor-bound operation; current facts are separate reads. */
window.createRestrictionDecisionEditor = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const labels = JSON.parse(document.getElementById('restriction-decision-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.trim() !== '' && [...value].length <= 2000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value))
        && new Date(value).toISOString().slice(0, 10) === value;
    const state = value => value.today < value.starts_on ? 'scheduled' : value.ends_on !== null && value.ends_on < value.today ? 'ended' : 'active';
    const valid = (value, hold) => value && value.id === hold && id(value.person_id) && text(value.code) && [...value.code].length <= 22
        && Number.isSafeInteger(value.severity) && value.severity >= 0 && value.severity <= 1000 && typeof value.blocks_staff === 'boolean'
        && date(value.starts_on) && (value.ends_on === null || date(value.ends_on) && value.ends_on >= value.starts_on)
        && /^[a-f0-9]{64}$/.test(value.revision) && date(value.today) && text(value.timezone) && value.state === state(value)
        && (value.office_id === null && value.office_name === null || id(value.office_id) && text(value.office_name));
    const content = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '') !== '' && [...value].length <= 10000
        && !/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
    const states = { scheduled: T('scheduled'), active: T('active'), ended: T('ended') };
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null;
    function open(kind, hold, person, back, studentId = null) {
        if (!['note', 'end'].includes(kind) || !id(hold) || !id(person) || session && !session.beforeLeave()) return;
        session?.dispose();
        const ending = kind === 'end', title = ending ? T('Save restriction end date') : T('Save staff note');
        let source = null, draft = null, sent = null, acknowledged = null, formControls = null, operation = null;
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run),
            labels: { ...JSON.parse(document.getElementById('registration-change-labels').textContent),
                pending: T('Resolve the original hold request before changing or leaving this task.'), refresh: T('Refresh hold source'),
                loading: T('Reading the current hold and preparing a private request…'),
                fresh: T('The hold source changed. Refresh it and check your retained draft before saving.'),
                read_failed: T('The hold source could not be read. Retry the read; your draft is retained.'),
                saved: T('The original hold request was accepted. Its acknowledgement is retained.'),
                return: T('Read current hold'), return_failed: T('The request was accepted. Read the current hold again.'),
            },
            open: () => openDrawer(title, T('HOLD DECISION'), { studentId }),
            clear: () => { source = draft = sent = acknowledged = formControls = operation = null; },
            onDenied: root => {
                ui.invalidate?.(root);
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, T('Back to restriction'));
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back); });
                session.root.append(exit);
            },
        }, title);
        const s = session, base = `/sis/restrictions/${hold}/`;
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        function summary(value) {
            return node('section', { 'aria-label': T('Current hold facts'), class: 'border rounded bg-white p-3 my-3 text-break' },
                node('h3', { class: 'h5' }, value.code),
                node('p', {}, T('Current hold state: {state}', { state: states[value.state] })),
                node('dl', { class: 'record-summary' }, ...[
                    [T('Owning office'), value.office_name || T('Not assigned')], [T('Severity'), String(value.severity)],
                    [T('Starts'), value.starts_on], [T('Ends'), value.ends_on || T('Open-ended')],
                    [T('Staff registration'), value.blocks_staff ? T('Blocked when active') : T('Not blocked by this hold')],
                ].map(([label, value]) => node('div', {}, node('dt', {}, label), node('dd', {}, value)))),
                node('p', { class: 'form-text' }, T('Dates follow {timezone}. An end date includes the whole day.', { timezone: value.timezone })));
        }
        function accepted() {
            return node('section', { 'aria-label': T('Acknowledged hold request'), class: 'border rounded bg-white p-3 my-3 text-break' },
                node('h3', { class: 'h5' }, ending ? T('Hold end date saved.') : T('Staff note saved.')),
                node('p', {}, T('Accepted request: {reference}', { reference: acknowledged.operation_id })),
                ...(ending ? [node('p', {}, T('Accepted end date: {date}', { date: acknowledged.ends_on }))] : []),
                node('p', { style: 'white-space: pre-wrap' }, ending ? acknowledged.reason : acknowledged.note),
                node('p', { class: 'form-text' }, T('This acknowledgement applies to the original request. Current hold facts are read separately.')));
        }
        async function readAccepted() {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = s.button(T('Retry current hold read'), () => { if (s.current(turn)) return readAccepted(); }); retry.disabled = true;
            s.root.replaceChildren(s.status, accepted(), actions(retry, s.button(T('Back to restriction'), leave)));
            s.announce(T('Reading the current hold…'));
            try {
                const value = await request(base);
                if (!s.current(turn)) return;
                if (!valid(value, hold) || value.person_id !== person) { s.deny(); return; }
                s.root.append(summary(value), node('p', {}, ending && value.ends_on !== acknowledged.ends_on
                    ? T('The current end date differs from the original accepted end date. The acknowledgement does not replace later decisions.')
                    : T('Current routing and hold facts may include later authorized decisions. Retrying the accepted request does not overwrite them.')));
                s.announce('');
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(T('The request was accepted, but current hold facts could not be read. Retry only this read; the acknowledgement is retained.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        async function read() {
            await s.review({ label: title, returns: [[T('Back to restriction'), leave]], refresh: read,
                read: async ({ current }) => {
                    const record = await request(base);
                    if (!current()) return null;
                    const operation = await request('/sis/ui/operation-id/');
                    return { record, operation };
                },
                valid: value => value && valid(value.record, hold) && id(value.operation?.id)
                    && value.record.person_id === person,
                blocked: value => ending && (value.record.state === 'ended' || value.record.office_id === null),
                present: (value, { current }) => {
                    source = value.record; operation = value.operation.id;
                    draft ??= { ends_on: source.ends_on || (source.today < source.starts_on ? source.starts_on : source.today), text: '' };
                    const fieldError = node('p', { id: 'restriction-text-error', class: 'text-danger text-break', role: 'alert' });
                    const dateError = node('p', { id: 'restriction-end-error', class: 'text-danger text-break', role: 'alert' });
                    const field = node('textarea', { 'aria-describedby': fieldError.id, id: 'restriction-decision-text', class: 'form-control', rows: 5, required: true,
                        maxLength: 10000, autocomplete: 'off', value: draft.text });
                    const on = node('input', { 'aria-describedby': dateError.id, id: 'restriction-decision-end', type: 'date', class: 'form-control', required: true,
                        min: source.starts_on, max: source.ends_on || '', value: draft.ends_on });
                    const form = node('form', { class: 'record-form' },
                        ...(ending ? [node('label', { for: on.id, class: 'form-label' }, T('Ends on')), on, dateError] : []),
                        node('label', { for: field.id, class: 'form-label' }, ending ? T('Reason for ending the hold') : T('Staff note')), field, fieldError);
                    const update = (input, key, error) => input.addEventListener('input', () => {
                        if (current() && input.isConnected && !input.disabled && draft) {
                            draft[key] = input.value; input.setCustomValidity(''); input.removeAttribute('aria-invalid'); error.textContent = '';
                        }
                    });
                    update(field, 'text', fieldError); update(on, 'ends_on', dateError);
                    form.addEventListener('submit', event => { event.preventDefault(); if (current() && form.isConnected)
                        form.parentElement.querySelector('.btn-primary')?.click(); });
                    formControls = { form, field, on, fieldError, dateError };
                    return [summary(source), node('p', { class: 'form-text' }, ending
                        ? T('Explain why the hold is ending. The date is inclusive and may only shorten the current period. Earlier decisions and notes remain in history.')
                        : T('Notes are private, append-only and attributed to your account. They do not clear a hold or change registration eligibility.')),
                    ...(ending && (source.state === 'ended' || source.office_id === null) ? [node('p', { role: 'alert' },
                        T('This hold cannot be ended from this source. The unfinished date and reason are retained for inspection.'))] : []), form];
                },
                validate: () => {
                    if (!formControls?.form.isConnected || !draft) return false;
                    const check = (input, error, valid, message) => {
                        error.textContent = valid ? '' : message;
                        input.setCustomValidity(error.textContent); input.setAttribute('aria-invalid', String(!valid));
                    };
                    check(formControls.field, formControls.fieldError, content(draft.text),
                        T('Enter up to ten thousand characters without control characters.'));
                    if (ending) check(formControls.on, formControls.dateError, date(draft.ends_on) && draft.ends_on >= source.starts_on
                        && (source.ends_on === null || draft.ends_on < source.ends_on),
                    T('Choose an end date on or after the start and earlier than any current end date.'));
                    return formControls.form.reportValidity();
                },
                capture: () => {
                    sent = { operation_id: operation, ...(ending ? { ends_on: draft.ends_on, reason: draft.text, revision: source.revision } : { note: draft.text }) };
                    return sent;
                },
                submit: command => request(base + (ending ? 'end/' : 'notes/append/'), 'POST', command),
                checkReceipt: command => request(base + (ending ? 'end/receipt/' : 'notes/receipt/'), 'POST', command),
                checkLabel: ending ? T('Check recorded end date') : T('Check recorded note'),
                checkingLabel: T('Checking the original hold request…'),
                checkFailed: T('The original hold request could not be verified. Check again or retry the original request.'),
                validReceipt: (value, command) => value?.status === 'saved' && value.id === hold
                    && value.operation_id === command.operation_id && value.action === kind,
                done: () => { acknowledged = structuredClone(sent); draft = null; formControls = null; return readAccepted(); },
            });
        }
        s.begin(read);
    }
    return { open };
};
