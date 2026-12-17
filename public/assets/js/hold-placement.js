/* Placement retains one protected operation. Directory choices never grant student-record access. */
window.createHoldPlacement = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const labels = JSON.parse(document.getElementById('hold-placement-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const trim = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '');
    const text = (value, max = 2000) => typeof value === 'string' && trim(value) !== '' && [...value].length <= max;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value))
        && new Date(value).toISOString().slice(0, 10) === value;
    const active = value => value === true || value === 1 || value === '1';
    const content = value => trim(value) !== '' && [...value].length <= 10000 && !/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
    const severity = value => /^\d+$/.test(value) && Number.isSafeInteger(Number(value)) && Number(value) <= 1000;
    const offices = value => value && Array.isArray(value.items) && value.items.length <= 100 && typeof value.can_administer === 'boolean'
        && date(value.today) && value.items.every(row => row && id(row.id) && text(row.name) && [true, false, 0, 1, '0', '1'].includes(row.active))
        && new Set(value.items.map(row => row.id)).size === value.items.length;
    const facts = (value, hold, person) => value && value.id === hold && value.person_id === person && text(value.code, 22)
        && Number.isSafeInteger(value.severity) && value.severity >= 0 && value.severity <= 1000 && typeof value.blocks_staff === 'boolean'
        && date(value.starts_on) && (value.ends_on === null || date(value.ends_on) && value.ends_on >= value.starts_on)
        && /^[a-f0-9]{64}$/.test(value.revision) && date(value.today) && text(value.timezone) && id(value.office_id) && text(value.office_name)
        && value.state === (value.today < value.starts_on ? 'scheduled' : value.ends_on !== null && value.ends_on < value.today ? 'ended' : 'active');
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const states = { active: T('active'), scheduled: T('scheduled'), ended: T('ended') };
    let session = null;
    function begin(title, back, clear, extra = {}) {
        if (session && !session.beforeLeave()) return null;
        session?.dispose();
        const { backLabel = T('Back to holds'), fromStudent = false, ...settings } = extra;
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run),
            open: () => openDrawer(title, T('PLACE A HOLD'), { skipPrivacy: !fromStudent }), clear,
            onDenied: root => {
                ui.invalidate?.(root, { retiredTitle: title });
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, backLabel);
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back); });
                session.root.append(exit);
            }, ...settings,
        }, title);
        return session;
    }
    function open(person, context, back, show) {
        if (!id(person)) return;
        let source = null, draft = null, operation = null, controls = null, sent = null, acknowledgement = null, officeName = null;
        const backLabel = context.backLabel === 'student' ? T('Back to student') : T('Back to holds');
        const s = begin(T('Place restriction'), back, () => { source = draft = operation = controls = sent = acknowledgement = officeName = context = person = null; }, {
            backLabel, fromStudent: context.backLabel === 'student', labels: { ...JSON.parse(document.getElementById('registration-change-labels').textContent),
                pending: T('Resolve the original placement before changing or leaving this task.'), refresh: T('Refresh placement offices'),
                loading: T('Reading current office access and preparing the placement…'),
                fresh: T('The placement was refused. Refresh office access and check your retained fields before saving.'),
                read_failed: T('Placement setup could not be read. Retry this read; all unfinished fields are retained.'),
                saved: T('The original placement was accepted. Its acknowledgement is retained.'),
                return: T('Read current hold'), return_failed: T('The placement was accepted. Read the current hold again.'),
            },
        });
        if (!s) return;
        if (context.backLabel !== 'student') ui.holdSubjectPrivacy?.(s.root, person);
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const personContext = () => node('p', { class: 'fw-semibold text-break' },
            context.name ? T('Selected person: {name}', { name: context.name }) : T('The person selected in the current record.'),
            ...(context.reference ? [node('span', { class: 'd-block' }, context.reference)] : []));
        function description(value, owner) {
            return node('dl', { class: 'record-summary text-break' }, ...[
                [T('Restriction code'), value.code], [T('Owning office'), owner], [T('Severity'), String(value.severity)],
                [T('Starts'), value.starts_on], [T('Ends'), value.ends_on || T('Open-ended')],
                [T('Staff registration'), value.blocks_staff ? T('Blocked when active') : T('Not blocked by this hold')],
            ].map(([label, value]) => node('div', {}, node('dt', {}, label), node('dd', {}, value))));
        }
        function accepted() {
            return node('section', { 'aria-label': T('Acknowledged hold placement'), class: 'border rounded bg-white p-3 my-3 text-break' },
                node('h3', { class: 'h5' }, T('Hold placed.')), personContext(),
                node('p', {}, T('Accepted placement: {reference}', { reference: acknowledgement.operation_id })),
                description(acknowledgement, officeName), node('p', { style: 'white-space: pre-wrap' }, acknowledgement.note),
                node('p', { class: 'form-text' }, T('This is the original submitted placement. Current routing and dates are read separately.')));
        }
        async function readAccepted() {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = s.button(T('Retry current hold read'), () => { if (s.current(turn)) return readAccepted(); }); retry.disabled = true;
            s.root.replaceChildren(s.status, accepted(), actions(retry, s.button(backLabel, leave)));
            s.announce(T('Reading current hold facts…'));
            try {
                const value = await request(`/sis/restrictions/${acknowledgement.operation_id}/`);
                if (!s.current(turn)) return;
                if (!facts(value, acknowledgement.operation_id, person)) { s.deny(); return; }
                s.root.append(node('section', { 'aria-label': T('Current hold facts'), class: 'border rounded bg-white p-3 my-3 text-break' },
                    node('h3', { class: 'h5' }, T('Current hold state: {state}', { state: states[value.state] })), description(value, value.office_name),
                    node('p', {}, T('Current details may include later office or end-date decisions. The original placement will not be applied again.'))),
                s.button(T('Review current hold'), () => { if (s.current(turn)) { const hold = acknowledgement.operation_id; s.dispose(); return show(hold); } }));
                s.announce('');
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(T('The placement was accepted, but current facts could not be read. Retry only the read; the acknowledgement is retained.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        async function read() {
            await s.review({ label: T('Place restriction'), returns: [[backLabel, leave]], refresh: read,
                read: async ({ current }) => { const setup = await request('/sis/offices/', 'POST', {});
                    return current() ? { setup, operation: await request('/sis/ui/operation-id/') } : null; },
                valid: value => value && offices(value.setup) && id(value.operation?.id),
                blocked: value => !value.setup.items.some(row => active(row.active)),
                present: (value, { current }) => {
                    source = value.setup; operation = value.operation.id;
                    const choices = source.items.filter(row => active(row.active));
                    draft ??= { office_id: choices.length === 1 ? choices[0].id : '', code: '', severity: '99', starts_on: '', ends_on: '', blocks_staff: false, note: '' };
                    const form = node('form', { class: 'record-form' }), fields = {}, errors = {};
                    const add = (key, label, input) => {
                        const error = node('p', { id: `placement-${key}-error`, class: 'text-danger text-break', role: 'alert' });
                        input.id = `placement-${key}`; input.setAttribute('aria-describedby', error.id); fields[key] = input; errors[key] = error;
                        const check = key === 'blocks_staff';
                        form.append(node('label', { for: input.id, class: check ? 'd-flex align-items-start gap-2 my-3' : 'form-label' },
                            ...(check ? [input, node('span', {}, label)] : [label])), ...(!check ? [input] : []), error);
                        input.addEventListener(check ? 'change' : 'input', () => {
                            if (!current() || !input.isConnected || input.disabled || !draft) return;
                            draft[key] = check ? input.checked : input.value; input.setCustomValidity(''); input.removeAttribute('aria-invalid'); error.textContent = '';
                            if (key === 'starts_on') fields.ends_on.min = draft.starts_on;
                        });
                    };
                    const office = node('select', { class: 'form-select', required: true }, node('option', { value: '' }, T('Choose an owning office')),
                        ...choices.map(row => node('option', { value: row.id }, row.name)));
                    if (draft.office_id && !choices.some(row => row.id === draft.office_id)) office.append(node('option', { value: draft.office_id, disabled: true }, T('Earlier office is no longer available')));
                    office.value = draft.office_id;
                    add('office_id', T('Owning office'), office);
                    add('code', T('Restriction code'), node('input', { class: 'form-control', required: true, maxLength: 22, value: draft.code }));
                    add('severity', T('Severity (99+ blocks student registration)'), node('input', { type: 'number', class: 'form-control', required: true, min: 0, max: 1000, step: 1, value: draft.severity }));
                    add('starts_on', T('Starts on'), node('input', { type: 'date', class: 'form-control', required: true, value: draft.starts_on }));
                    add('ends_on', T('Ends on (optional)'), node('input', { type: 'date', class: 'form-control', min: draft.starts_on, value: draft.ends_on }));
                    add('blocks_staff', T('Also block staff registration'), node('input', { type: 'checkbox', class: 'form-check-input flex-shrink-0 mt-1', checked: draft.blocks_staff }));
                    add('note', T('Initial staff note'), node('textarea', { class: 'form-control', rows: 5, required: true, maxLength: 10000, autocomplete: 'off', value: draft.note }));
                    form.addEventListener('submit', event => { event.preventDefault(); if (current() && form.isConnected) form.parentElement.querySelector('.btn-primary')?.click(); });
                    controls = { form, fields, errors, choices };
                    return [personContext(), node('p', { class: 'form-text' },
                        T('Explain the hold in the private staff note. Dates include the entire end day. Fields stay in this task until it is closed.')),
                    ...(!choices.length ? [node('p', { role: 'alert' }, T('No active owning office is available under your current authority.')),
                        ...(source.can_administer ? [s.button(T('Set up offices'), () => { s.dispose(); return ui.officeSetup(); })] : [])] : []), form];
                },
                validate: () => {
                    if (!controls?.form.isConnected || !draft) return false;
                    const check = (key, valid, message) => { controls.errors[key].textContent = valid ? '' : message;
                        controls.fields[key].setCustomValidity(controls.errors[key].textContent); controls.fields[key].setAttribute('aria-invalid', String(!valid)); };
                    check('office_id', controls.choices.some(row => row.id === draft.office_id), T('Choose an active office available under your current authority.'));
                    check('code', text(trim(draft.code), 22) && !/[\x00-\x1f\x7f]/.test(draft.code), T('Enter a restriction code of up to twenty-two characters without control characters.'));
                    check('severity', severity(draft.severity), T('Enter a whole-number severity from zero to one thousand.'));
                    check('starts_on', date(draft.starts_on), T('Enter a valid start date.'));
                    check('ends_on', draft.ends_on === '' || date(draft.ends_on) && draft.ends_on >= draft.starts_on, T('Use an end date on or after the start, or leave it blank.'));
                    check('note', content(draft.note), T('Enter up to ten thousand characters without control characters.'));
                    return controls.form.reportValidity();
                },
                capture: () => { officeName = controls.choices.find(row => row.id === draft.office_id).name;
                    sent = { operation_id: operation, person_id: person, office_id: draft.office_id, code: trim(draft.code), severity: Number(draft.severity),
                        starts_on: draft.starts_on, ends_on: draft.ends_on || null, blocks_staff: draft.blocks_staff, note: draft.note }; return sent; },
                submit: command => request('/sis/restrictions/', 'POST', command),
                checkReceipt: command => request('/sis/restrictions/placement/receipt/', 'POST', command),
                checkLabel: T('Check recorded placement'),
                checkingLabel: T('Checking the original hold placement…'),
                checkFailed: T('The placement could not be verified. Check again or retry the original request.'),
                validReceipt: (value, command) => value && value.id === command.operation_id,
                done: () => { acknowledgement = structuredClone(sent); draft = null; controls = null; return readAccepted(); },
            });
        }
        s.begin(read);
    }
    function find(back, show) {
        let raw = '', serial = 0;
        const s = begin(T('Find a person for this hold'), back, () => { raw = null; serial++; }); if (!s) return;
        s.begin(() => {
            const turn = s.next();
            const error = node('p', { id: 'hold-subject-search-error', class: 'text-danger text-break', role: 'alert' });
            const input = node('input', { 'aria-describedby': error.id, type: 'search', class: 'form-control', minLength: 2, maxLength: 80, required: true, 'aria-label': T('Find a person for a hold') });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, T('Search people'));
            const form = node('form', { class: 'record-form' }, input, error, actions(submit));
            const results = node('section', { 'aria-label': T('Hold subject matches'), class: 'text-break' });
            const retry = s.button(T('Retry person search'), () => search()); retry.hidden = true;
            input.addEventListener('input', () => { if (!s.current(turn) || !input.isConnected) return;
                raw = input.value; input.setCustomValidity(''); input.removeAttribute('aria-invalid'); error.textContent = ''; serial++; results.replaceChildren(); retry.hidden = true; submit.disabled = false; s.announce(''); });
            async function search() {
                if (!s.current(turn) || !form.isConnected) return;
                const valid = [...trim(input.value)].length >= 2 && [...input.value].length <= 80 && !/[\x00-\x1f\x7f]/.test(input.value);
                error.textContent = valid ? '' : T('Enter two to eighty characters without control characters.');
                input.setCustomValidity(error.textContent); input.setAttribute('aria-invalid', String(!valid));
                if (!form.reportValidity()) return;
                raw = input.value; const query = raw, token = ++serial; submit.disabled = true; retry.hidden = true; results.replaceChildren();
                s.announce(T('Finding people within current hold-management authority…'));
                try {
                    const value = await request('/sis/offices/people/', 'POST', { search: trim(query) });
                    if (!s.current(turn) || token !== serial) return;
                    if (!value || !Array.isArray(value.items) || value.items.length > 25 || new Set(value.items.map(row => row?.id)).size !== value.items.length
                        || !value.items.every(row => row && id(row.id) && typeof row.given_name === 'string' && typeof row.family_name === 'string'
                            && text(`${row.given_name} ${row.family_name}`) && (row.institutional_id === null || text(row.institutional_id)))) { s.deny(); return; }
                    for (const person of value.items) {
                        const name = `${person.given_name} ${person.family_name}`.trim();
                        results.append(s.button(person.institutional_id ? T('{name} · {reference}', { name, reference: person.institutional_id }) : name,
                            () => { if (s.current(turn) && token === serial) open(person.id, { name, reference: person.institutional_id, backLabel: 'holds' }, back, hold => show(hold, person)); }));
                    }
                    s.announce(T('Matches: {count}. Up to twenty-five are shown; narrow the search to find another person.', { count: value.items.length }));
                } catch (error) {
                    if (!s.current(turn) || token !== serial) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { retry.hidden = false; s.announce(T('People could not be read. Retry this exact search; your search text is retained.'), true); }
                } finally { if (s.current(turn) && token === serial) submit.disabled = false; }
            }
            form.addEventListener('submit', event => { event.preventDefault(); task(search); });
            s.root.replaceChildren(s.status, s.button(T('Back to holds'), () => { if (s.current(turn)) { s.dispose(); return back(); } }), form, results, retry);
            s.announce(T('Enter at least two characters of a name or institutional ID.')); input.focus();
        });
    }
    return { open, find };
};
