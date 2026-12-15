/* Office work is audited CRUD; a source comparison never invents an original save receipt. */
window.createRestrictionFollowUp = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const labels = JSON.parse(document.getElementById('restriction-follow-up-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.trim() !== '' && [...value].length <= 2000;
    const revision = value => (Number.isSafeInteger(value) || typeof value === 'string' && /^(?:0|[1-9]\d*)$/.test(value))
        && Number.isSafeInteger(Number(value)) && Number(value) >= 0 && Number(value) <= 2000000000;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value))
        && new Date(value).toISOString().slice(0, 10) === value;
    const valid = (value, hold) => value && value.id === hold && id(value.office_id) && revision(value.work_revision)
        && (value.assigned_user_id === null || id(value.assigned_user_id)) && (value.assignee_name === null || text(value.assignee_name))
        && (value.assigned_user_id !== null || value.assignee_name === null) && (value.follow_up_on === null || date(value.follow_up_on))
        && ['assignee_eligible', 'can_assign_self'].every(key => typeof value[key] === 'boolean') && id(value.self_user_id) && date(value.today);
    const same = (a, b) => a.assigned_user_id === b.assigned_user_id && a.follow_up_on === b.follow_up_on;
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null;
    function open(hold, back, studentId = null) {
        if (!id(hold) || session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, draft = null, needsRead = false, acknowledged = null, saving = false, lookupSerial = 0;
        let lookup = { raw: '', search: '', after: null, trail: [], page: null };
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run), open: () => openDrawer(T('Follow-up & assignment'), T('OFFICE WORK'), { studentId }),
            clear: () => { source = draft = acknowledged = lookup = null; lookupSerial++; needsRead = saving = false; },
            onDenied: root => {
                ui.invalidate?.(root);
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, T('Back to restriction'));
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back); });
                session.root.append(exit);
            },
        }, T('Follow-up & assignment'));
        const s = session, base = `/sis/restrictions/${hold}/follow-up/`;
        const button = (turn, label, run) => s.button(label, () => { if (s.current(turn) && !saving) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const from = value => ({ assigned_user_id: value.assigned_user_id, assignee_name: value.assignee_name, date: value.follow_up_on || '' });
        const facts = () => ({ assigned_user_id: draft.assigned_user_id, follow_up_on: draft.date || null });
        const description = value => node('dl', { class: 'record-summary' },
            node('div', {}, node('dt', {}, T('Responsible colleague')), node('dd', { class: 'text-break' }, value.assigned_user_id === null ? T('Unassigned') : value.assignee_name || T('Selected colleague unavailable'))),
            node('div', {}, node('dt', {}, T('Follow-up date')), node('dd', {}, value.follow_up_on || T('No date set'))));
        const acknowledgement = () => acknowledged ? [node('section', { class: 'border rounded bg-white p-3 my-3', 'aria-label': T('Acknowledged follow-up choice') },
            node('h3', { class: 'h5' }, T('Office follow-up saved.')), description(acknowledged),
            node('p', { class: 'form-text' }, T('This acknowledgement applies to the submitted choice. Current office work is read separately.')))] : [];
        async function read(compare = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            lookupSerial++;
            const retry = button(turn, T('Retry follow-up read'), () => read(compare)); retry.disabled = true;
            s.root.replaceChildren(s.status, ...acknowledgement(), actions(retry,
                ...(draft && source ? [button(turn, T('Return to follow-up draft'), () => edit())] : []), button(turn, T('Back to restriction'), leave)));
            s.announce(T('Loading office follow-up…'));
            try {
                const value = await request(base);
                if (!s.current(turn)) return;
                if (!valid(value, hold) || source && (source.office_id !== value.office_id || source.self_user_id !== value.self_user_id
                    || Number(value.work_revision) < Number(source.work_revision)
                    || Number(value.work_revision) === Number(source.work_revision) && !same(source, value))) { s.deny(); return; }
                if (compare && draft && (acknowledged ? !same(acknowledged, value) : !same(source, value) || Number(source.work_revision) !== Number(value.work_revision))) comparison(value);
                else { source = value; draft ??= from(value); needsRead = false; edit(compare ? T('Current follow-up checked. Your colleague and date are retained.') : ''); }
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(T('Office follow-up could not be read. Retry this read; the draft and any acknowledgement are retained.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function comparison(current) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            needsRead = true;
            s.root.replaceChildren(s.status, ...acknowledgement(),
                node('section', { class: 'border rounded p-3 my-3', 'aria-label': T('Current office follow-up') }, node('h3', { class: 'h5' }, T('Current office follow-up')), description(current)),
                node('section', { class: 'border rounded p-3 my-3', 'aria-label': T('Your unfinished follow-up') }, node('h3', { class: 'h5' }, T('Your unfinished follow-up')),
                    description({ ...facts(), assignee_name: draft.assignee_name })),
                node('p', { class: 'form-text' }, T('A current read cannot identify which request changed this work. Adopting a source or choice does not save follow-up.')),
                actions(button(turn, T('Use current source and keep my follow-up draft'), () => { source = current; needsRead = false; edit(T('Current source adopted. Review the colleague and date before saving.')); }),
                    button(turn, T('Use current follow-up choice'), () => { source = current; draft = from(current); needsRead = false; edit(T('Current follow-up loaded. No save was sent.')); }),
                    button(turn, T('Return to follow-up draft'), () => edit()), button(turn, T('Compare current follow-up'), () => read(true))));
            s.announce(T('Current office work differs from your source or acknowledged choice. Your draft is retained.'), true);
        }
        function edit(message = '') {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft) return;
            lookupSerial++;
            const selected = node('p', { role: 'status', class: 'fw-semibold text-break' });
            const show = () => { selected.textContent = T('Responsible colleague: {name}', { name: draft.assigned_user_id === null ? T('Unassigned') : draft.assignee_name || T('Selected colleague unavailable') }); };
            const choose = (user, name) => { if (!s.current(turn) || saving) return; draft.assigned_user_id = user; draft.assignee_name = name; acknowledged = null; show(); sync(); };
            const input = node('input', { id: 'restriction-follow-up-date', type: 'date', class: 'form-control', value: draft.date });
            input.addEventListener('input', () => { if (s.current(turn) && input.isConnected && !saving && draft) { draft.date = input.value; acknowledged = null; sync(); } });
            const form = node('form', { class: 'record-form' }, node('label', { for: input.id, class: 'form-label' }, T('Follow-up date')), input,
                node('p', { class: 'form-text' }, T('Dates follow the institution calendar. Today is {date}.', { date: source.today })));
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, T('Save follow-up'));
            const compare = button(turn, T('Compare current follow-up'), () => read(true));
            const clear = button(turn, T('Clear follow-up'), () => { choose(null, null); draft.date = ''; input.value = ''; sync(); });
            const backButton = button(turn, T('Back to restriction'), leave);
            const selectActions = actions(button(turn, T('Leave unassigned'), () => choose(null, null)),
                ...(source.can_assign_self ? [button(turn, T('Assign to me'), () => choose(source.self_user_id, T('You')))] : []));
            const search = node('input', { id: 'restriction-colleague-search', type: 'search', class: 'form-control', maxLength: 80, value: lookup.raw });
            const find = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, T('Find colleagues'));
            const searchForm = node('form', { class: 'record-form' }, node('label', { for: search.id, class: 'form-label' }, T('Find a responsible colleague')), search, actions(find));
            const results = node('section', { 'aria-label': T('Responsible colleague choices'), class: 'text-break' });
            const status = node('p', { role: 'status', 'aria-live': 'polite', class: 'form-text text-break' });
            let reading = false, failed = null;
            const previous = button(turn, T('Previous colleague page'), () => people(lookup.search, lookup.trail.at(-1), lookup.trail.slice(0, -1)));
            const next = button(turn, T('Next colleague page'), () => people(lookup.search, lookup.page.next_after, [...lookup.trail, lookup.after]));
            const retry = button(turn, T('Retry colleague page'), () => people(...failed)); retry.hidden = true;
            function sync() {
                if (!s.current(turn) || !draft || !source) return;
                save.disabled = saving || needsRead || same(source, facts()); compare.disabled = clear.disabled = backButton.disabled = saving;
                input.disabled = search.disabled = saving;
                for (const control of selectActions.querySelectorAll('button')) control.disabled = saving;
                find.disabled = saving || reading;
                previous.disabled = saving || reading || lookup.raw !== lookup.search || lookup.trail.length === 0;
                next.disabled = saving || reading || lookup.raw !== lookup.search || !lookup.page?.next_after || lookup.trail.length >= 49;
                retry.disabled = saving || reading;
                for (const control of results.querySelectorAll('button')) control.disabled = saving || reading;
            }
            function draw() {
                results.replaceChildren(...(lookup.page?.items || []).map(row => button(turn, T('Choose {name}', { name: row.name }), () => choose(row.id, row.name))));
                if (!lookup.page?.items.length) results.append(node('p', {}, T('No eligible colleague appears on this page. Check another page or refine the search.')));
            }
            async function people(query, after = null, trail = []) {
                if (!s.current(turn) || saving || reading || trail.length > 49 || [...query].length > 80) return;
                const serial = ++lookupSerial; reading = true; failed = null; retry.hidden = true; sync(); status.textContent = T('Loading current office colleagues…');
                try {
                    const page = await request(base + 'people/', 'POST', { search: query.trim(), after });
                    if (!s.current(turn) || serial !== lookupSerial) return;
                    if (!page || !Array.isArray(page.items) || page.items.length > 25 || !page.items.every(row => row && id(row.id) && text(row.name))
                        || new Set(page.items.map(row => row.id)).size !== page.items.length
                        || !(page.next_after === null || id(page.next_after) && (!after || page.next_after > after) && !trail.includes(page.next_after))) { s.deny(); return; }
                    lookup.search = query; lookup.after = after; lookup.trail = [...trail]; lookup.page = page; draw();
                    status.textContent = T('Only current office delegates with hold-management permission are listed. Assignment grants no access.');
                } catch (error) {
                    if (!s.current(turn) || serial !== lookupSerial) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { failed = [query, after, [...trail]]; retry.hidden = false; status.textContent = T('Colleagues could not be read. Retry the same search or page; your colleague and date are retained.'); }
                } finally { if (s.current(turn) && serial === lookupSerial) { reading = false; sync(); } }
            }
            search.addEventListener('input', () => { if (!s.current(turn) || !search.isConnected || !lookup || saving) return;
                lookup.raw = search.value; lookupSerial++; reading = false; failed = null; retry.hidden = true; results.replaceChildren(); sync(); status.textContent = T('Search changed. Find colleagues to read a new page.'); });
            searchForm.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn)) task(() => people(lookup.raw)); });
            form.addEventListener('submit', event => { event.preventDefault(); if (!s.current(turn) || save.disabled || !form.reportValidity()) return; task(async () => {
                if (draft.date !== '' && !date(draft.date)) { s.announce(T('Choose a valid date or leave it blank.'), true); return; }
                const frozen = { ...facts(), assignee_name: draft.assignee_name }, command = { office_id: source.office_id, work_revision: Number(source.work_revision), ...facts() };
                lookupSerial++; reading = false; saving = true; sync(); s.announce(T('Saving office follow-up…'));
                let accepted = false;
                await s.work(async () => {
                    try {
                        const result = await request(base + 'save/', 'POST', command);
                        if (!s.current(turn)) return;
                        if (!result || result.status !== 'saved') { s.deny(); return; }
                        acknowledged = frozen; needsRead = true; accepted = true;
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else { needsRead = true; s.announce([400, 409, 410, 422].includes(error.status)
                            ? T('The follow-up save was refused. Compare current follow-up before saving again; your draft is retained.')
                            : T('The follow-up save result is unknown. Compare current follow-up before saving again; your draft is retained.'), true); }
                    } finally { if (s.current(turn)) { saving = false; sync(); } }
                });
                if (s.current(turn) && accepted) return read(true);
            }); });
            form.append(actions(save, clear, compare, backButton));
            s.root.replaceChildren(s.status, ...acknowledgement(), node('p', { class: 'form-text' },
                T('Choose a current office colleague and an optional follow-up date. Assignments never grant access or change registration effects. Clear the date when follow-up is finished.')),
                ...(!source.assignee_eligible ? [node('p', { role: 'status', class: 'alert alert-warning' }, T('The assigned colleague no longer has current office access. Choose another colleague or leave this work unassigned.'))] : []),
                selected, selectActions, searchForm, status, results, actions(previous, next, retry), form);
            show(); sync(); s.announce(message);
            if (lookup.page && lookup.raw === lookup.search) draw(); else people(lookup.raw);
        }
        s.begin(() => read());
    }
    return { open };
};
