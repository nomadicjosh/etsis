/* Subject drafts use audited CRUD; only reviewed publication retains their academic meaning. */
window.createWorkspaceSubjects = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const L = JSON.parse(document.getElementById('course-subject-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, max) => typeof value === 'string' && value.trim() !== '' && [...value].length <= max && !/[\x00-\x1f\x7f]/.test(value);
    const revision = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
    const snapshot = row => row && id(row.id) && typeof row.code === 'string' && /^[A-Z0-9][A-Z0-9._/-]{0,39}$/.test(row.code) && text(row.title, 191);
    const valid = row => snapshot(row) && typeof row.active === 'boolean' && revision(row.revision);
    const selection = row => row === null ? null : { id: row.id, code: row.code, title: row.title };
    const sameChoice = (a, b) => (a?.id ?? null) === (b?.id ?? null);
    const normalized = raw => ({ code: raw.code.trim().toUpperCase(), title: raw.title.trim(), active: raw.active });
    const sameDraft = (row, raw) => row !== null && JSON.stringify(normalized(row)) === JSON.stringify(normalized(raw));
    const heading = label => node('h3', { class: 'h5 text-break', tabindex: '-1' }, label);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const label = row => row ? `${row.code} — ${row.title}` : L.none;
    let session = null;
    function start(course = null) {
        if (course !== null && !id(course) || session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, draft = null, editing = null, raw = null, needsRead = false, uncertain = false, saving = false, lookup = null, acknowledged = false;
        let query = '', after = null, stack = [];
        session = window.createRegistrationChangeSession({ node, request, task, open: () => openDrawer(course ? L.assignment : L.title, L.eyebrow),
            labels: { ...common, pending: L.saving }, clear: () => { source = draft = editing = raw = lookup = null; query = ''; stack = []; after = null; },
        }, course ? L.assignment : L.title);
        const s = session, base = course ? `/sis/courses/${course}/subject/` : null;
        const action = (turn, title, run) => s.button(title, () => { if (s.current(turn)) return run(); });
        const notice = () => acknowledged ? L.acknowledged : uncertain ? L.unknown : L.fresh;
        const fail = (turn, error, retry, returns) => {
            if (!s.current(turn)) return;
            if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
            s.root.replaceChildren(s.status, actions(action(turn, L.retry, retry), ...returns)); s.announce(L.read_failed, true);
        };
        function library(search = query, cursor = after, history = stack) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            query = search; after = cursor; stack = [...history];
            const input = node('input', { type: 'search', id: 'subject-search', class: 'form-control', maxlength: '100' }); input.value = query;
            const form = node('form', { class: 'mb-3', 'aria-label': L.search }, node('label', { for: input.id, class: 'form-label' }, L.find), input,
                node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, L.search));
            form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.reportValidity()) task(() => library(input.value, null, [])); });
            const listing = node('div');
            s.root.replaceChildren(s.status, heading(L.title), node('p', {}, L.help), form,
                actions(action(turn, L.add, () => editor(null)), ...(course ? [action(turn, L.back_assignment, () => readAssignment('compare'))] : [])), listing);
            s.announce(L.loading);
            task(async () => {
                try {
                    const data = await request('/sis/catalog/subjects/', 'POST', { search, ...(cursor ? { after: cursor } : {}) });
                    if (!s.current(turn)) return;
                    if (!data || !Array.isArray(data.items) || data.items.length > 50 || !data.items.every((row, i) => valid(row)
                        && row.id > (i ? data.items[i - 1].id : cursor || '')) || !(data.next_after === null
                        || data.items.length === 50 && data.next_after === data.items.at(-1).id)) { s.deny(); return; }
                    if (!data.items.length) listing.append(node('p', {}, L.empty));
                    for (const row of data.items) listing.append(node('article', { class: 'surface p-3 mb-2 text-break' }, heading(label(row)),
                        node('p', {}, row.active ? L.active : L.retired), actions(action(turn, L.edit.replace('{code}', row.code), () => editor(row)),
                            ...(course && row.active ? [action(turn, L.choose.replace('{code}', row.code), () => { draft = selection(row); return saveAssignment(); })] : []))));
                    listing.append(actions(...(stack.length ? [action(turn, L.previous, () => library(query, stack.at(-1), stack.slice(0, -1)))] : []),
                        ...(data.next_after && stack.length < 49 ? [action(turn, L.more, () => library(query, data.next_after, [...stack, cursor]))] : [])));
                    s.announce(data.next_after && stack.length >= 49 ? L.limit : '');
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
                    listing.replaceChildren(action(turn, L.retry, () => library(query, cursor, history))); s.announce(L.read_failed, true);
                }
            });
        }
        function editor(row) {
            editing = row; raw = row ? { code: row.code, title: row.title, active: row.active } : { code: '', title: '', active: true };
            needsRead = row !== null; uncertain = acknowledged = false; lookup = row ? { id: row.id } : null;
            if (row) readEditor('initial'); else editEditor();
        }
        function editEditor(message = '', alert = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const code = node('input', { id: 'subject-code', class: 'form-control', required: true, maxlength: '40' }); code.value = raw.code;
            const title = node('input', { id: 'subject-name', class: 'form-control', required: true, maxlength: '191' }); title.value = raw.title;
            const active = node('input', { id: 'subject-active', class: 'form-check-input', type: 'checkbox', checked: raw.active });
            const fields = node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h5' }, editing ? L.edit_title : L.add),
                node('label', { for: code.id, class: 'form-label' }, L.code), code, node('label', { for: title.id, class: 'form-label mt-3' }, L.name), title,
                node('div', { class: 'form-check mt-3' }, active, node('label', { for: active.id, class: 'form-check-label' }, L.active_field)));
            const save = node('button', { type: 'submit', class: 'btn btn-primary', disabled: needsRead || saving }, L.save);
            const form = node('form', { class: 'record-form', 'aria-label': L.edit_title }, fields, actions(save,
                action(turn, L.compare, () => readEditor('compare'))));
            for (const [field, input] of [['code', code], ['title', title], ['active', active]]) input.addEventListener('input', () => {
                if (s.current(turn) && !saving) { raw[field] = field === 'active' ? input.checked : input.value; s.announce(needsRead ? notice() : ''); }
            });
            form.addEventListener('submit', event => {
                event.preventDefault(); if (!s.current(turn) || saving || needsRead || !form.reportValidity()) return;
                const desired = normalized(raw); if (!/^[A-Z0-9][A-Z0-9._/-]{0,39}$/.test(desired.code) || !text(desired.title, 191)) { s.announce(L.invalid, true); return; }
                const original = { ...desired, id: editing?.id ?? null, revision: editing?.revision ?? null };
                lookup = editing ? { id: editing.id } : { code: desired.code };
                task(async () => {
                    if (!s.current(turn)) return; saving = true; fields.disabled = save.disabled = true; s.announce(L.saving);
                    try {
                        const result = await s.work(() => request('/sis/catalog/subjects/save/', 'POST', structuredClone(original)));
                        if (!s.current(turn)) return;
                        if (!valid(result) || original.id && result.id !== original.id || !sameDraft(result, desired)) { s.deny(); return; }
                        editing = result; lookup = { id: result.id }; needsRead = uncertain = acknowledged = saving = false; editEditor(L.saved);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else { needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; editEditor(notice(), true); }
                    }
                }, save);
            });
            s.root.replaceChildren(s.status, ...(editing ? [heading(label(editing))] : []), form, actions(action(turn, L.back, () => library()))); s.announce(message || (needsRead ? notice() : ''), alert);
        }
        async function readEditor(mode) {
            if (!lookup) { const code = normalized(raw).code; if (!/^[A-Z0-9][A-Z0-9._/-]{0,39}$/.test(code)) { s.announce(L.invalid, true); return; } lookup = { code }; }
            const turn = s.next(); if (turn === null || !s.live()) return;
            const original = structuredClone(lookup);
            s.root.replaceChildren(s.status, actions(action(turn, L.return_draft, () => editEditor()))); s.announce(L.loading);
            try {
                const data = await request('/sis/catalog/subjects/current/', 'POST', original);
                if (!s.current(turn)) return;
                const row = data?.subject;
                if (!data || !(row === null && !original.id || valid(row) && (original.id ? row.id === original.id : row.code === original.code))) { s.deny(); return; }
                if (mode === 'initial') { editing = row; raw = { code: row.code, title: row.title, active: row.active }; needsRead = false; editEditor(); }
                else compare(row, false);
            } catch (error) { fail(turn, error, () => readEditor(mode), [action(turn, L.return_draft, () => editEditor())]); }
        }
        function summary(row, title) {
            return node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': title }, heading(title),
                node('p', {}, row ? label(row) : course ? L.none : L.no_current), ...(row && typeof row.active === 'boolean' ? [node('p', {}, row.active ? L.active : L.retired)] : []));
        }
        function compare(current, assignment) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const value = assignment ? current.subject : current;
            const changed = assignment ? current.revision !== source.revision : current?.revision !== editing?.revision;
            needsRead ||= changed;
            const apply = replace => {
                if (assignment) { source = current; if (replace) draft = selection(value); }
                else { editing = value; lookup = value ? { id: value.id } : null; if (replace) raw = value ? { code: value.code, title: value.title, active: value.active } : { code: '', title: '', active: true }; }
                needsRead = uncertain = acknowledged = false;
                return assignment ? editAssignment(replace ? L.replaced : L.verified) : editEditor(replace ? L.replaced : L.verified);
            };
            s.root.replaceChildren(s.status, heading(L.compare), ...(acknowledged ? [node('p', { class: 'alert alert-info' }, L.acknowledged)] : uncertain ? [node('p', { class: 'alert alert-info' }, L.observed)] : []),
                summary(value, L.current), summary(assignment ? draft : raw, L.your_draft), actions(action(turn, L.keep, () => apply(false)),
                    action(turn, L.replace, () => apply(true)), action(turn, L.return_draft, () => assignment ? editAssignment() : editEditor()))); s.announce('');
        }
        function editAssignment(message = '', alert = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const matches = sameChoice(source.subject, draft);
            s.root.replaceChildren(s.status, heading(label(source.course)), node('p', {}, L.draft_help), summary(source.subject, L.current),
                ...(!matches ? [summary(draft, L.your_draft)] : []), actions(
                    action(turn, L.choose_subject, () => { if (!needsRead) library('', null, []); }),
                    ...(source.subject || draft ? [action(turn, L.clear, () => { if (!needsRead) { draft = null; return saveAssignment(); } })] : []),
                    ...(!matches ? [action(turn, L.save_assignment, () => { if (!needsRead) return saveAssignment(); })] : []),
                    action(turn, L.compare, () => readAssignment('compare')),
                    action(turn, L.publish, () => { if (!needsRead && matches) { s.dispose(); return ui.publish(course, () => start(course), L.back_assignment); } })));
            for (const control of s.root.querySelectorAll('button')) if ([L.choose_subject, L.clear, L.save_assignment, L.publish].includes(control.textContent)) control.disabled = needsRead || control.textContent === L.publish && !matches;
            s.announce(message || (needsRead ? notice() : ''), alert);
        }
        async function saveAssignment() {
            const turn = s.next(); if (turn === null || !s.live() || saving || needsRead) return;
            const original = { subject_id: draft?.id ?? null, revision: source.revision };
            saving = true; acknowledged = false; s.root.replaceChildren(s.status); s.announce(L.saving);
            try {
                const result = await s.work(() => request(base, 'POST', structuredClone(original)));
                if (!s.current(turn)) return;
                if (!result || result.status !== 'saved') { s.deny(); return; }
                acknowledged = needsRead = true; uncertain = saving = false; await readAssignment('acknowledged');
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else { needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; editAssignment(notice(), true); }
            }
        }
        async function readAssignment(mode = 'initial') {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const returns = source ? [action(turn, L.return_draft, () => editAssignment())] : [];
            s.root.replaceChildren(s.status, actions(...returns)); s.announce(L.loading);
            try {
                const current = await request(base);
                if (!s.current(turn)) return;
                if (!current || !current.course || current.course.id !== course || !text(current.course.code, 191) || !text(current.course.title, 191)
                    || !revision(current.revision) || !(current.subject === null || snapshot(current.subject))) { s.deny(); return; }
                if (mode === 'initial' || mode === 'acknowledged' && sameChoice(current.subject, draft)) {
                    source = current; draft = selection(current.subject); needsRead = uncertain = acknowledged = false; editAssignment(mode === 'acknowledged' ? L.saved : '');
                } else compare(current, true);
            } catch (error) { fail(turn, error, () => readAssignment(mode), returns); }
        }
        s.begin(() => course ? readAssignment() : library());
    }
    return { library: () => start(), course: id => start(id) };
};
