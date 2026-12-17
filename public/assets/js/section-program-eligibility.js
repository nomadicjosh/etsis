/* Working eligibility drafts require current-source comparison after uncertain saves. */
window.createSectionProgramEligibility = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const text = value => typeof value === 'string' && [...value].length <= 2000;
    const ids = values => Array.isArray(values) && values.length <= 20 && values.every((value, i) => id(value) && (!i || values[i - 1] < value));
    const program = value => value && id(value.id) && text(value.code) && text(value.title);
    const policy = value => value && ids(value.program_ids) && typeof value.require_program_campus === 'boolean'
        && typeof value.revision === 'string' && /^[a-f0-9]{64}$/.test(value.revision);
    const sourceValid = value => policy(value) && text(value.section_code) && Array.isArray(value.programs)
        && value.programs.length === value.program_ids.length && value.programs.every((p, i) => program(p) && p.id === value.program_ids[i]);
    const same = (a, b) => a.require_program_campus === b.require_program_campus && a.program_ids.length === b.program_ids.length
        && a.program_ids.every((value, i) => value === b.program_ids[i]);
    const trim = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const heading = label => node('h3', { class: 'h5 text-break', tabindex: '-1' }, label);
    let session = null;
    function open(section, back = null) {
        if (!id(section) || session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, draft = null, needsRead = false, uncertain = false, saving = false;
        let view = { raw: '', query: '', after: null, stack: [], rows: [], next: null, failed: null, loaded: false, serial: 0 };
        session = window.createRegistrationChangeSession({ node, request, task, open: () => openDrawer(L.title, L.eyebrow),
            labels: { ...common, pending: L.saving }, clear: () => {
                source = draft = null; needsRead = uncertain = saving = false; view.serial++; view.rows = []; view.stack = []; view.raw = view.query = ''; view.failed = null;
            }, onDenied: () => {
                if (!back) return;
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, L.back);
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back, exit); });
                session.root.append(exit);
            },
        }, L.title);
        const s = session, base = `/sis/sections/${section}/eligible-programs/`;
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back?.(); } };
        const from = data => ({ selected: new Map(data.programs.map(p => [p.id, structuredClone(p)])), campus: data.require_program_campus });
        const proposed = () => ({ program_ids: [...draft.selected.keys()].sort(), require_program_campus: draft.campus });
        const matches = () => same(proposed(), source);
        async function read(compare = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            view.serial++;
            const retry = action(turn, L.retry_read, () => read(compare)); retry.disabled = true;
            s.root.replaceChildren(s.status, actions(retry, ...(draft || back ? [action(turn, draft ? L.return_draft : L.back, draft ? () => edit() : leave)] : []))); s.announce(L.loading);
            try {
                const result = await request(base + 'current/', 'POST', {});
                if (!s.current(turn)) return;
                if (!sourceValid(result) || result.section_id !== section) { s.deny(); return; }
                if (compare && draft) {
                    for (const p of result.programs) if (draft.selected.has(p.id)) draft.selected.set(p.id, p);
                    comparison(result);
                } else { source = result; draft = from(result); needsRead = uncertain = false; edit(); }
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny(); else s.announce(L.read_failed, true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '', alert = false) {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft) return;
            view.serial++;
            const selected = node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': L.selected });
            const campus = node('input', { id: 'section-program-campus', type: 'checkbox', class: 'form-check-input', checked: draft.campus, 'aria-describedby': 'section-program-campus-help' });
            const results = node('section', { class: 'record-section border rounded p-3 text-break', 'aria-label': L.search });
            const search = node('input', { id: 'section-program-search', type: 'search', class: 'form-control', maxlength: '80', value: view.raw });
            const find = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, L.find);
            const lookupStatus = node('p', { role: 'status', tabindex: '-1', class: 'form-text text-break' });
            const searchForm = node('form', { class: 'record-form', 'aria-label': L.search },
                node('label', { for: search.id, class: 'form-label' }, L.search), search, actions(find));
            const save = node('button', { type: 'button', class: 'btn btn-primary' }, L.save);
            const publish = action(turn, L.publish, () => { if (!saving && !needsRead && matches()) { s.dispose(); return ui.publish(section, () => open(section, back)); } });
            const compare = action(turn, L.compare, () => read(true));
            const retry = action(turn, L.retry_choices, () => view.failed && choices(structuredClone(view.failed)));
            const active = () => s.current(turn) && !saving;
            let reading = false;
            const lookupAlert = message => { lookupStatus.textContent = message; lookupStatus.setAttribute('role', 'alert'); lookupStatus.focus({ preventScroll: true }); };
            const sync = () => { save.disabled = saving || needsRead || matches(); publish.disabled = saving || needsRead || !matches(); };
            const changed = () => { sync(); if (!needsRead) s.announce(''); };
            function selection() {
                selected.replaceChildren(heading(L.selected), node('p', { class: 'form-text' }, L.current_labels),
                    node('p', {}, L.selection_count.replace('{count}', draft.selected.size)));
                if (!draft.selected.size) selected.append(node('p', {}, L.all));
                for (const p of draft.selected.values()) {
                    const remove = action(turn, L.remove, () => { if (active()) { draft.selected.delete(p.id); selection(); render(); lookupStatus.textContent = ''; changed(); search.focus(); } });
                    remove.setAttribute('aria-label', L.remove_named.replace('{code}', p.code));
                    selected.append(node('div', { class: 'd-flex align-items-start justify-content-between gap-2 mb-2' }, node('span', {}, `${p.code} — ${p.title}`), remove));
                }
            }
            function render() {
                results.replaceChildren();
                for (const p of view.rows) {
                    const check = node('input', { type: 'checkbox', class: 'form-check-input mt-1 flex-shrink-0', checked: draft.selected.has(p.id), disabled: trim(view.raw) !== view.query });
                    check.addEventListener('change', () => {
                        if (!active() || !check.isConnected || trim(view.raw) !== view.query) return;
                        if (check.checked && !draft.selected.has(p.id) && draft.selected.size >= 20) { check.checked = false; lookupAlert(L.limit); return; }
                        check.checked ? draft.selected.set(p.id, p) : draft.selected.delete(p.id); lookupStatus.textContent = ''; selection(); changed();
                    });
                    results.append(node('label', { class: 'd-flex align-items-start gap-2 mb-3' }, check, node('span', {}, `${p.code} — ${p.title}`)));
                }
                if (view.loaded && !view.rows.length) results.append(node('p', {}, L.none));
                const nav = actions();
                if (view.stack.length) nav.append(action(turn, L.previous, () => choices({ query: view.query, after: view.stack.at(-1), stack: view.stack.slice(0, -1) }, true)));
                if (view.next) nav.append(action(turn, L.more, () => {
                    if (view.stack.length >= 49) { lookupAlert(L.page_limit); return; }
                    return choices({ query: view.query, after: view.next, stack: [...view.stack, view.after] }, true);
                }));
                for (const control of nav.querySelectorAll('button')) control.disabled = reading || trim(view.raw) !== view.query;
                retry.hidden = view.failed === null; retry.disabled = reading; results.append(nav);
            }
            async function choices(target, focus = false) {
                if (!active()) return;
                const ticket = ++view.serial, original = structuredClone(target);
                reading = true; view.failed = original; retry.hidden = true; lookupStatus.setAttribute('role', 'status'); lookupStatus.textContent = L.choices_loading; render();
                try {
                    const page = await request(base + 'choices/', 'POST', { search: original.query, ...(original.after ? { after: original.after } : {}) });
                    if (!active() || ticket !== view.serial) return;
                    if (!page || page.section_id !== section || page.search !== original.query || page.after !== original.after
                        || !Array.isArray(page.items) || page.items.length > 20 || !page.items.every((p, i, rows) => program(p)
                        && (!original.after || p.id > original.after) && (!i || rows[i - 1].id < p.id))
                        || !(page.next_after === null || id(page.next_after) && page.items.length > 0 && page.next_after === page.items.at(-1).id
                            && page.next_after !== original.after && !original.stack.includes(page.next_after))) { s.deny(); return; }
                    view = { ...view, query: original.query, after: original.after, stack: [...original.stack], rows: page.items, next: page.next_after, failed: null, loaded: true };
                    for (const p of page.items) if (draft.selected.has(p.id)) draft.selected.set(p.id, p);
                    selection(); lookupStatus.textContent = '';
                    if (focus) { lookupStatus.textContent = L.search; lookupStatus.focus({ preventScroll: true }); }
                } catch (error) {
                    if (!active() || ticket !== view.serial) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { lookupStatus.textContent = L.choices_failed; lookupStatus.setAttribute('role', 'alert'); lookupStatus.focus({ preventScroll: true }); }
                } finally { if (s.current(turn) && ticket === view.serial) { reading = false; render(); } }
            }
            campus.addEventListener('change', () => { if (active()) { draft.campus = campus.checked; changed(); } });
            search.addEventListener('input', () => { if (active()) { view.raw = search.value; view.serial++; reading = false; lookupStatus.textContent = ''; render(); } });
            searchForm.addEventListener('submit', event => {
                event.preventDefault(); if (!active()) return;
                task(() => choices({ query: trim(view.raw), after: null, stack: [] }));
            });
            save.addEventListener('click', () => {
                if (!active() || needsRead || matches()) return;
                const input = { ...proposed(), revision: source.revision };
                task(async () => {
                    if (!active()) return;
                    saving = true; view.serial++; reading = false; s.announce(L.saving);
                    for (const control of s.root.querySelectorAll('input,button')) control.disabled = true;
                    try {
                        const result = await s.work(() => request(base + 'save/', 'POST', structuredClone(input)));
                        if (!s.current(turn)) return;
                        if (!policy(result) || result.section_id !== section || !same(result, input)
                            || result.revision === input.revision) { s.deny(); return; }
                        source = { ...source, ...result, programs: result.program_ids.map(value => structuredClone(draft.selected.get(value))) };
                        needsRead = uncertain = saving = false; edit(L.saved);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else { needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; edit(uncertain ? L.uncertain : L.changed, true); }
                    }
                }, save);
            });
            s.root.replaceChildren(s.status, heading(source.section_code), node('p', {}, L.help),
                node('section', { class: 'record-section border rounded p-3 mb-3', 'aria-label': L.campus_heading }, heading(L.campus_heading),
                    node('div', { class: 'form-check' }, campus, node('label', { for: campus.id, class: 'form-check-label' }, L.campus_rule)),
                    node('p', { id: 'section-program-campus-help', class: 'form-text' }, L.campus_help)),
                selected, searchForm, lookupStatus, retry, results, actions(save, compare, publish, ...(back ? [action(turn, L.back, leave)] : [])));
            selection(); render(); sync(); s.announce(message || (needsRead ? uncertain ? L.uncertain : L.changed : ''), alert);
            if (!view.loaded && view.failed === null) void choices({ query: trim(view.raw), after: null, stack: [] });
        }
        function comparison(current) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            needsRead ||= current.revision !== source.revision;
            const summary = (label, values, campus) => node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': label },
                heading(label), node('p', {}, campus ? L.campus_enabled : L.campus_disabled),
                ...(values.length ? values.map(p => node('p', {}, `${p.code} — ${p.title}`)) : [node('p', {}, L.all)]));
            s.root.replaceChildren(s.status, heading(L.compare), ...(uncertain ? [node('p', { class: 'alert alert-info' }, L.observed)] : []),
                summary(L.current_rules, current.programs, current.require_program_campus), summary(L.your_draft, [...draft.selected.values()], draft.campus),
                actions(action(turn, L.adopt, () => { source = current; needsRead = uncertain = false; edit(L.verified); }),
                    action(turn, L.replace, () => { source = current; draft = from(current); needsRead = uncertain = false; edit(L.replaced); }),
                    action(turn, L.return_draft, () => edit())));
            s.announce('');
        }
        s.begin(() => read());
    }
    return { open };
};
