/* Initial office routing is operational CRUD. A source comparison is not an original request receipt. */
window.createHoldInitialRouting = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const labels = JSON.parse(document.getElementById('hold-initial-routing-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.trim() !== '' && [...value].length <= 2000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value))
        && new Date(value).toISOString().slice(0, 10) === value;
    const active = value => value === true || value === 1 || value === '1';
    const content = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '') !== '' && [...value].length <= 10000
        && !/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
    const valid = (value, hold, person) => value && value.id === hold && value.person_id === person && text(value.code) && [...value.code].length <= 22
        && Number.isSafeInteger(value.severity) && value.severity >= 0 && value.severity <= 1000 && typeof value.blocks_staff === 'boolean'
        && date(value.starts_on) && (value.ends_on === null || date(value.ends_on) && value.ends_on >= value.starts_on)
        && /^[a-f0-9]{64}$/.test(value.revision) && date(value.today) && text(value.timezone)
        && value.state === (value.today < value.starts_on ? 'scheduled' : value.ends_on !== null && value.ends_on < value.today ? 'ended' : 'active')
        && (value.office_id === null && value.office_name === null || id(value.office_id) && text(value.office_name));
    const offices = value => value && Array.isArray(value.items) && value.items.length <= 100 && typeof value.can_administer === 'boolean'
        && date(value.today) && value.items.every(row => row && id(row.id) && text(row.name) && [true, false, 0, 1, '0', '1'].includes(row.active))
        && new Set(value.items.map(row => row.id)).size === value.items.length;
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const states = { active: T('active'), scheduled: T('scheduled'), ended: T('ended') };
    let session = null;
    function open(hold, person, back, studentId = null) {
        if (!id(hold) || !id(person) || session && !session.beforeLeave()) return;
        session?.dispose();
        let unresolved = null, source = null, draft = null, acknowledged = null, needsRead = false, saving = false;
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run),
            labels: { ...JSON.parse(document.getElementById('registration-change-labels').textContent), pending: T('Wait for the routing request before changing or leaving this task.') },
            open: () => openDrawer(T('Assign owning office'), T('EARLIER UNASSIGNED HOLD'), { studentId }),
            clear: () => { unresolved = source = draft = acknowledged = null; needsRead = saving = false; },
            onDenied: root => {
                ui.invalidate?.(root);
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, T('Back to restriction'));
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back); });
                session.root.append(exit);
            },
        }, T('Assign owning office'));
        const s = session, base = `/sis/restrictions/${hold}/`;
        const button = (turn, label, run) => s.button(label, () => { if (s.current(turn) && !saving) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const summary = value => node('section', { 'aria-label': T('Current hold routing'), class: 'border rounded bg-white p-3 my-3 text-break' },
            node('h3', { class: 'h5' }, value.code), node('dl', { class: 'record-summary' }, ...[
                [T('Current owning office'), value.office_name || T('Not assigned')], [T('Current state'), states[value.state]],
                [T('Starts'), value.starts_on], [T('Ends'), value.ends_on || T('Open-ended')], [T('Severity'), String(value.severity)],
                [T('Staff registration'), value.blocks_staff ? T('Blocked when active') : T('Not blocked by this hold')],
            ].map(([label, value]) => node('div', {}, node('dt', {}, label), node('dd', {}, value)))));
        const accepted = () => acknowledged ? [node('section', { 'aria-label': T('Acknowledged initial routing'), class: 'border rounded bg-white p-3 my-3 text-break' },
            node('h3', { class: 'h5' }, T('Office assigned.')), node('p', {}, T('Submitted office: {name}', { name: acknowledged.name })),
            node('p', { style: 'white-space: pre-wrap' }, acknowledged.reason),
            node('p', { class: 'form-text' }, T('This acknowledgement applies to the received routing save. Current routing is read separately.')))] : [];
        const validReceipt = (value, command) => value?.status === 'saved' && value.id === hold
            && value.office_id === command.office_id && value.operation_id === command.operation_id;
        function checkButton(turn) {
            return button(turn, T('Check recorded assignment'), async () => {
                if (!unresolved) return;
                const { command, frozen } = unresolved;
                const verified = await s.work(async () => {
                    s.announce(T('Checking the original office assignment…'));
                    try {
                        const value = await request(base + 'office/receipt/', 'POST', command);
                        if (!s.current(turn)) return false;
                        if (!validReceipt(value, command)) { s.deny(); return false; }
                        return true;
                    } catch (error) {
                        if (!s.current(turn)) return false;
                        if ([401, 403].includes(error.status)) s.deny();
                        else s.announce(T('The original assignment could not be verified. Check again or compare current routing.'), true);
                        return false;
                    }
                });
                if (!verified || !s.current(turn)) return;
                acknowledged = frozen;
                draft = unresolved = null;
                return read();
            });
        }
        async function read(compare = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = button(turn, T('Retry routing read'), () => read(compare)); retry.disabled = true;
            s.root.replaceChildren(s.status, ...accepted(), actions(retry,
                ...(source && draft ? [button(turn, T('Resume routing draft'), () => edit())] : []), button(turn, T('Back to restriction'), leave)));
            s.announce(T('Reading current hold routing and administrative office choices…'));
            try {
                const record = await request(base);
                if (!s.current(turn)) return;
                if (!valid(record, hold, person)) { s.deny(); return; }
                const choices = await request('/sis/offices/', 'POST', {});
                if (!s.current(turn)) return;
                if (!offices(choices) || !choices.can_administer) { s.deny(); return; }
                const operation = await request('/sis/ui/operation-id/');
                if (!s.current(turn)) return;
                if (!id(operation?.id)) { s.deny(); return; }
                const value = { record, choices: choices.items, operation: operation.id };
                if (acknowledged) {
                    source = value;
                    s.root.append(summary(record), node('p', {}, T('Later office or hold decisions remain intact. This read submits no routing request.')));
                    s.announce(''); return;
                }
                if (compare && draft) comparison(value);
                else { source = value; draft ??= { office_id: choices.items.filter(row => active(row.active)).length === 1
                    ? choices.items.find(row => active(row.active)).id : '', reason: '' }; needsRead = false; edit(); }
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(T('Routing could not be read. Retry only the read; your draft and any acknowledgement are retained.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function comparison(value) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            needsRead = true;
            const assigned = value.record.office_id !== null;
            const proposedOffice = source.choices.find(row => row.id === draft.office_id)?.name || T('Earlier office unavailable');
            if (assigned) source = value;
            s.root.replaceChildren(s.status, summary(value.record),
                node('section', { 'aria-label': T('Your unfinished routing'), class: 'border rounded p-3 my-3 text-break' },
                    node('h3', { class: 'h5' }, T('Your unfinished routing')), node('p', {}, T('Proposed office: {name}',
                        { name: proposedOffice })),
                    node('p', { style: 'white-space: pre-wrap' }, draft.reason)),
                node('p', { role: 'status', class: 'text-break' }, assigned
                    ? T('This hold already has an owning office. Initial routing is unavailable; review current details for a separately reviewed handoff.')
                    : T('The hold is still unassigned. Adopting this source does not submit a routing request.')),
                node('p', { class: 'form-text' }, T('A current read cannot identify which request assigned an office or establish whether your reason was recorded. No original-request receipt is inferred.')),
                actions(...(unresolved ? [checkButton(turn)] : []), ...(!assigned ? [button(turn, T('Use current unassigned source and keep my draft'), () => { unresolved = null; source = value; needsRead = false; edit(); })] : []),
                    button(turn, T('Resume routing draft'), () => edit()), button(turn, T('Compare current routing'), () => read(true)), button(turn, T('Back to restriction'), leave)));
            s.announce(T('Current routing checked. Your proposed office and reason are retained.'), true);
        }
        function edit() {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft) return;
            const choices = source.choices.filter(row => active(row.active)), assigned = source.record.office_id !== null;
            const office = node('select', { id: 'initial-routing-office', class: 'form-select', required: true },
                node('option', { value: '' }, T('Choose an owning office')), ...choices.map(row => node('option', { value: row.id }, row.name)));
            if (draft.office_id && !choices.some(row => row.id === draft.office_id)) office.append(node('option', { value: draft.office_id, disabled: true }, T('Earlier office is no longer available')));
            office.value = draft.office_id;
            const officeError = node('p', { id: 'initial-routing-office-error', role: 'alert', class: 'text-danger text-break' });
            office.setAttribute('aria-describedby', officeError.id);
            const error = node('p', { id: 'initial-routing-reason-error', role: 'alert', class: 'text-danger text-break' });
            const reason = node('textarea', { id: 'initial-routing-reason', class: 'form-control', rows: 5, required: true, maxLength: 10000,
                autocomplete: 'off', 'aria-describedby': error.id, value: draft.reason });
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, T('Assign owning office'));
            const compare = button(turn, T('Compare current routing'), () => read(true)), backButton = button(turn, T('Back to restriction'), leave);
            const check = checkButton(turn);
            const sync = () => { if (!s.current(turn)) return; check.hidden = !unresolved; save.disabled = saving || needsRead || assigned || !choices.length;
                office.disabled = reason.disabled = compare.disabled = backButton.disabled = saving; };
            office.addEventListener('change', () => { if (s.current(turn) && office.isConnected && !saving && draft) { draft.office_id = office.value; office.setCustomValidity(''); office.removeAttribute('aria-invalid'); officeError.textContent = ''; } });
            reason.addEventListener('input', () => { if (s.current(turn) && reason.isConnected && !saving && draft) { draft.reason = reason.value; reason.setCustomValidity(''); reason.removeAttribute('aria-invalid'); error.textContent = ''; } });
            const form = node('form', { class: 'record-form', noValidate: true }, node('label', { for: office.id, class: 'form-label' }, T('Owning office')), office, officeError,
                node('label', { for: reason.id, class: 'form-label' }, T('Routing reason')), reason, error, actions(save, check, compare, backButton));
            form.addEventListener('submit', event => { event.preventDefault(); if (!s.current(turn) || !form.isConnected || save.disabled || !draft || !source) return;
                officeError.textContent = choices.some(row => row.id === draft.office_id) ? '' : T('Choose a current active office.');
                office.setCustomValidity(officeError.textContent); office.setAttribute('aria-invalid', String(officeError.textContent !== ''));
                error.textContent = content(draft.reason) ? '' : T('Enter up to ten thousand characters without control characters.');
                reason.setCustomValidity(error.textContent); reason.setAttribute('aria-invalid', String(error.textContent !== ''));
                if (!form.reportValidity()) return;
                task(async () => {
                    const frozen = { office_id: draft.office_id, reason: draft.reason, name: choices.find(row => row.id === draft.office_id).name };
                    const command = { operation_id: source.operation, revision: source.record.revision, office_id: frozen.office_id, reason: frozen.reason };
                    saving = true; sync(); s.announce(T('Assigning the current responsible office…')); let received = false;
                    await s.work(async () => {
                        try {
                            const value = await request(base + 'office/', 'POST', command);
                            if (!s.current(turn)) return;
                            if (!validReceipt(value, command)) { s.deny(); return; }
                            acknowledged = frozen; draft = null; received = true;
                        } catch (failure) {
                            if (!s.current(turn)) return;
                            if ([401, 403, 404].includes(failure.status)) s.deny();
                            else {
                                needsRead = true;
                                const refused = [400, 409, 410, 422].includes(failure.status);
                                unresolved = refused ? null : { command, frozen };
                                s.announce(refused
                                ? T('The routing save was refused. Compare current routing before another save; your draft is retained.')
                                : T('The routing result is unknown. Compare current routing before another save; your draft is retained.'), true); }
                        } finally { if (s.current(turn)) { saving = false; sync(); } }
                    });
                    if (s.current(turn) && received) return read();
                });
            });
            s.root.replaceChildren(s.status, summary(source.record), node('p', { class: 'form-text' },
                T('Assign only the current responsible office for this earlier unassigned hold. Its original office remains unknown. Dates, registration effects and earlier history stay intact.')),
                ...(assigned ? [node('p', { role: 'status' }, T('An owning office is already assigned. Use the separate reviewed handoff to move this hold.'))] : []),
                ...(!choices.length ? [node('p', { role: 'status' }, T('No active office is available for initial routing. Your draft is retained.'))] : []), form);
            sync(); s.announce(needsRead ? T('Compare current routing before submitting another request.') : '');
        }
        s.begin(() => read());
    }
    return { open };
};
