/* Routing decisions retain their original protected proof; current routing is a separate read. */
window.createHoldHandoff = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const labels = JSON.parse(document.getElementById('hold-handoff-recovery-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.trim() !== '' && [...value].length <= 2000;
    const integer = (value, max = 2000000000) => Number.isSafeInteger(value) && value >= 0 && value <= max;
    const active = value => value === true || value === 1 || value === '1';
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value))
        && new Date(value).toISOString().slice(0, 10) === value;
    const facts = ['id', 'person_id', 'code', 'severity', 'starts_on', 'ends_on', 'blocks_staff'];
    const validFacts = value => value && id(value.id) && id(value.person_id) && text(value.code) && [...value.code].length <= 22
        && integer(value.severity, 1000) && date(value.starts_on) && (value.ends_on === null || date(value.ends_on) && value.ends_on >= value.starts_on)
        && typeof value.blocks_staff === 'boolean';
    const sameFacts = (a, b) => facts.every(key => a[key] === b[key]);
    const work = value => value && (value.assigned_user_id === null || id(value.assigned_user_id)) && (value.assignee_name === null || text(value.assignee_name))
        && (value.assigned_user_id !== null || value.assignee_name === null) && (value.follow_up_on === null || date(value.follow_up_on));
    const validSource = (value, hold) => validFacts(value) && value.id === hold && id(value.office_id) && text(value.office_name)
        && /^[a-f0-9]{64}$/.test(value.revision) && (value.follow_up === null || work(value.follow_up));
    const validOffices = value => value && Array.isArray(value.items) && value.items.length <= 100 && typeof value.can_administer === 'boolean'
        && value.items.every(row => id(row.id) && text(row.name) && [true, false, 0, 1, '0', '1'].includes(row.active))
        && new Set(value.items.map(row => row.id)).size === value.items.length;
    const validReason = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '') !== '' && [...value].length <= 10000
        && !/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null;
    function open(hold, back, studentId = null) {
        if (!id(hold) || session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, offices = null, draft = { to: '', reason: '' }, acknowledgement = null;
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run),
            labels: { ...JSON.parse(document.getElementById('registration-change-labels').textContent),
                pending: T('Resolve the original office handoff before changing or leaving this workflow.'),
                refresh: T('Refresh handoff review'), loading: T('Checking the hold, office access and protected handoff details…'),
                fresh: T('The handoff details changed. Refresh the source and review the current office access.'),
                read_failed: T('The office handoff review could not be read. Refresh the source to try again; your draft is retained.'),
                saved: T('The original office handoff was saved. Its acknowledgement is retained.'),
                return: T('Read current hold routing'), return_failed: T('The handoff was accepted. Read current routing again.'),
            },
            open: () => openDrawer(T('Hand off this hold'), T('OFFICE RESPONSIBILITY'), { studentId }),
            clear: () => { source = offices = draft = acknowledgement = null; },
            onDenied: root => {
                ui.invalidate?.(root);
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, T('Back to restriction'));
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back); });
                session.root.append(exit);
            },
        }, T('Hand off this hold'));
        const s = session, base = `/sis/restrictions/${hold}/`;
        const button = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const accepted = () => acknowledgement ? [node('section', { class: 'border rounded bg-white p-3 my-3 text-break', 'aria-label': T('Acknowledged office handoff') },
            node('h3', { class: 'h5' }, T('Office handoff recorded.')),
            node('p', {}, T('{from} → {to}', { from: acknowledgement.from, to: acknowledgement.to })),
            node('p', {}, T('Acknowledged decision: {reference}', { reference: acknowledgement.operation_id })),
            node('p', { class: 'form-text' }, T('This is the original accepted handoff result. Current office routing is read separately.')))] : [];
        const summary = value => node('dl', { class: 'record-summary text-break' },
            ...[[T('Restriction'), value.code], [T('Severity'), String(value.severity)], [T('Starts'), value.starts_on],
                [T('Ends'), value.ends_on || T('Open-ended')], [T('Staff registration'), value.blocks_staff ? T('Blocked when active') : T('Not blocked by this hold')]]
                .map(([label, value]) => node('div', {}, node('dt', {}, label), node('dd', {}, value))));
        async function read() {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = button(turn, T('Retry handoff source read'), read); retry.disabled = true;
            s.root.replaceChildren(s.status, ...accepted(), actions(retry,
                ...(source && draft && !acknowledgement ? [button(turn, T('Resume handoff draft'), () => edit())] : []), button(turn, T('Back to restriction'), leave)));
            s.announce(T('Reading current hold routing and eligible offices…'));
            try {
                const value = await request(base);
                if (!s.current(turn)) return;
                if (!validSource(value, hold) || source && value.person_id !== source.person_id) { s.deny(); return; }
                if (acknowledgement) {
                    source = value;
                    s.root.append(node('h3', { class: 'h5 text-break' }, T('Current owning office: {name}', { name: value.office_name })), summary(value),
                        node('p', {}, value.office_id === acknowledgement.to_office_id ? T('Current routing is to the acknowledged receiving office.')
                            : T('Routing has changed since this handoff was accepted. The acknowledgement remains the original result.')),
                        button(turn, T('Start another handoff'), () => { acknowledgement = null; draft = { to: '', reason: '' }; return read(); }));
                    s.announce(''); return;
                }
                const choices = await request('/sis/offices/', 'POST', {});
                if (!s.current(turn)) return;
                if (!validOffices(choices)) { s.deny(); return; }
                source = value; offices = choices.items; edit(T('Current routing checked. Your receiving office and reason are retained.'));
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(T('The handoff source could not be read. Retry this read; your draft and any acknowledgement are retained.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '') {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft || !offices) return;
            const choices = offices.filter(row => active(row.active) && row.id !== source.office_id);
            const select = node('select', { id: 'hold-handoff-office', class: 'form-select', required: true },
                node('option', { value: '' }, T('Choose a receiving office')), ...choices.map(row => node('option', { value: row.id }, row.name)));
            if (draft.to && !choices.some(row => row.id === draft.to)) select.append(node('option', { value: draft.to, disabled: true }, T('Earlier receiving office is no longer available')));
            select.value = draft.to;
            const reason = node('textarea', { id: 'hold-handoff-reason', class: 'form-control', rows: 4, required: true, maxLength: 10000, autocomplete: 'off', value: draft.reason });
            select.addEventListener('change', () => { if (s.current(turn) && select.isConnected && draft) draft.to = select.value; });
            reason.addEventListener('input', () => { if (s.current(turn) && reason.isConnected && draft) draft.reason = reason.value; });
            const review = node('button', { type: 'submit', class: 'btn btn-primary' }, T('Review office handoff'));
            const form = node('form', { class: 'record-form' }, node('label', { for: select.id, class: 'form-label' }, T('Receiving office')), select,
                node('label', { for: reason.id, class: 'form-label' }, T('Reason for the handoff')), reason,
                actions(review, button(turn, T('Refresh handoff source'), read), button(turn, T('Back to restriction'), leave)));
            form.addEventListener('submit', event => { event.preventDefault(); if (!s.current(turn) || !form.isConnected) return;
                if (!choices.some(row => row.id === draft.to)) { s.announce(T('Choose a different active office available under your current authority. Your reason is retained.'), true); return; }
                if (!form.reportValidity()) return;
                if (!validReason(draft.reason)) { s.announce(T('Enter a reason of up to ten thousand characters without control characters.'), true); return; }
                task(reviewDraft);
            });
            s.root.replaceChildren(s.status, node('h3', { class: 'h5 text-break' }, T('Current office: {name}', { name: source.office_name })), summary(source),
                node('p', { class: 'form-text' }, T('Choose a receiving office you are authorized to work with and explain the handoff. Hold dates and registration effects remain in force.')),
                ...(!choices.length ? [node('p', { role: 'status' }, T('No other active office is available within your current access.'))] : []), form);
            s.announce(message);
        }
        async function reviewDraft() {
            const intent = structuredClone(draft), from = source.office_id, to = intent.to, fromName = source.office_name;
            const target = offices.find(row => row.id === to), original = structuredClone(source);
            await s.review({ label: T('Confirm office handoff'), returns: [[T('Change handoff'), () => edit()]], refresh: read,
                read: () => request(base + 'handoff/review/', 'POST', { to_office_id: to, reason: intent.reason }),
                valid: value => value && id(value.operation_id) && typeof value.review_token === 'string' && value.review_token.length > 0 && value.review_token.length <= 100000
                    && value.from_office === fromName && value.to_office === target.name && validFacts(value.hold) && sameFacts(value.hold, original)
                    && value.person?.id === original.person_id && text(value.person.name) && text(value.person.institutional_id)
                    && integer(value.notes_count) && value.review_minutes === 20 && work(value.follow_up) && integer(value.follow_up.work_revision),
                command: value => ({ review_token: value.review_token, acknowledge_access: true }),
                binding: value => ({ operation_id: value.operation_id, from_office_id: from, to_office_id: to, from: value.from_office, to: value.to_office }),
                submit: command => request(base + 'handoff/confirm/', 'POST', command),
                checkReceipt: command => request(base + 'handoff/receipt/', 'POST', { review_token: command.review_token }),
                checkLabel: T('Check recorded handoff'),
                checkingLabel: T('Checking the original office handoff…'),
                checkFailed: T('Could not verify this handoff. Check again or retry the original request.'),
                validReceipt: (value, command, binding) => value && value.id === hold && value.operation_id === binding.operation_id
                    && value.from_office_id === from && value.to_office_id === to,
                consent: T('I approve the receiving office’s access to this hold, its notes and its history.'),
                present: value => [node('h3', { class: 'h5 text-break' }, value.person.name), node('p', { class: 'text-break' }, `${value.person.institutional_id} · ${value.hold.code}`),
                    node('section', { role: 'region', 'aria-label': T('Office handoff comparison'), class: 'border rounded bg-white p-3 my-3' },
                        node('h4', { class: 'h6' }, T('Current office')), node('p', { class: 'text-break' }, value.from_office),
                        node('h4', { class: 'h6' }, T('Receiving office')), node('p', { class: 'text-break' }, value.to_office)), summary(value.hold),
                    node('p', { class: 'text-break' }, T(
                        'Decision reference: {reference}. Use it in hold history to check whether this handoff was recorded.',
                        { reference: value.operation_id },
                    )),
                    node('h4', { class: 'h6' }, T('Reason')), node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, intent.reason),
                    node('p', {}, T('This review includes {count} internal staff notes and expires in {minutes} minutes.', { count: value.notes_count, minutes: value.review_minutes })),
                    node('p', {}, T('The receiving office’s authorized delegates will be able to read this hold, its existing notes and its history. Earlier offices and decisions remain in history.')),
                    node('p', { class: 'form-text' }, T('Current follow-up: {name} · {date}. Confirming clears the individual assignment and date for the receiving office to plan its work.',
                        { name: value.follow_up.assignee_name || T('Unassigned'), date: value.follow_up.follow_up_on || T('No date set') }))],
                done: receipt => { acknowledgement = { ...receipt, from: fromName, to: target.name }; draft = null; return read(); },
            });
        }
        s.begin(read);
    }
    return { open };
};
