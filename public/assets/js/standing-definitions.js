/* Audited reference labels have original save receipts, separate from accepted student decisions. */
window.createStandingDefinitions = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const L = JSON.parse(document.getElementById('standing-definition-labels').textContent);
    const C = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const valid = row => row && id(row.id) && typeof row.code === 'string' && /^[A-Z0-9][A-Z0-9_.\/-]{0,31}$/.test(row.code)
        && typeof row.title === 'string' && row.title.trim() === row.title && row.title.length > 0 && [...row.title].length <= 120
        && !/[\x00-\x1f\x7f]/.test(row.title) && typeof row.active === 'boolean'
        && Number.isSafeInteger(row.version) && row.version > 0 && row.version <= 2147483646;
    const tr = (key, values = {}) => L[key].replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const field = (label, input) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input);
    const actions = (...items) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...items);
    const heading = title => node('h3', { class: 'h5', tabindex: '-1' }, title);
    const present = row => node('section', { class: 'surface border rounded p-3 mb-3 text-break' },
        heading(`${row.code} · ${row.title}`), node('p', {}, row.active ? L.active : L.retired), node('p', {}, tr('version', { version: row.version })));
    let session = null, mayLeave = () => true;
    return { open(options = {}) {
        if (session && (!mayLeave() || !session.beforeLeave())) { session.announce(L.pending, true); return; }
        session?.dispose();
        const { choose = null, back = null, denied = () => {}, retire = () => {} } = options;
        let returned = false, draft = null, saved = null, frozen = null, decisions = null, busy = false;
        mayLeave = () => !busy && !decisions?.pending;
        const state = options.state || { search: '', raw: '', after: null, trail: [] };
        session = window.createRegistrationChangeSession({ node, request, task, isCurrent: options.isCurrent,
            open: title => openDrawer(title, L.context), labels: { ...C, pending: L.pending },
            clear: () => { draft = saved = frozen = null; if (!returned) retire(); },
            onDenied: () => { returned = true; denied(); },
        }, choose ? L.choose : L.library);
        const s = session;
        const finish = run => { if (!busy && !decisions?.pending && s.beforeLeave()) { returned = true; s.dispose(false); return run(); } };
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn) && !busy && !decisions?.pending) return run(); });
        function start() { if (busy || decisions?.pending) { s.announce(L.pending, true); return null; } return s.next(); }
        async function read(path, data, validResult, show, retry, returns, setup = () => []) {
            const turn = start(); if (turn === null || !s.live()) return;
            const again = action(turn, L.retry_read, retry);
            s.root.replaceChildren(s.status, ...setup(turn), actions(again, ...returns.map(([label, run]) => action(turn, label, run))));
            s.announce(L.loading); again.disabled = true;
            try {
                const result = await request(path, 'POST', structuredClone(data));
                if (!s.current(turn)) return;
                if (!validResult(result)) { s.deny(); return; }
                show(result, turn);
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce([400, 409, 410, 422].includes(error.status) ? L.changed : L.read_failed, true);
            } finally { if (s.current(turn)) again.disabled = false; }
        }
        function library(next = state) {
            if (!s.live()) return;
            if (next.trail.length >= 50) { s.announce(L.limit, true); return; }
            Object.assign(state, next, { trail: [...next.trail] });
            const query = { search: state.search, after: state.after }, snapshot = { ...state, trail: [...state.trail] };
            let form, input;
            return read(`/sis/academic-standing/${choose ? 'choices' : 'definitions'}/`, query, data => data && Array.isArray(data.items)
                && data.items.length <= 20 && data.items.every(row => valid(row) && (!choose || row.active))
                && new Set(data.items.map(row => row.id)).size === data.items.length
                && (data.next_after === null || id(data.next_after) && data.next_after !== snapshot.after && !snapshot.trail.includes(data.next_after)), (data, turn) => {
                    s.root.replaceChildren(s.status, node('p', { class: 'form-text' }, L.explain), form);
                    for (const row of data.items) {
                        const card = present(row);
                        card.append(action(turn, choose ? L.use : L.edit, () => choose ? finish(() => choose(row)) : edit(row)));
                        s.root.append(card);
                    }
                    if (!data.items.length) s.root.append(node('p', {}, L.empty));
                    s.root.append(actions(
                        ...(!choose && ui.can('sis:standing:configure') ? [action(turn, L.policy, () => finish(() => ui.policy(() => openAgain()))), action(turn, L.add, () => edit(null))] : []),
                        ...(snapshot.trail.length ? [action(turn, L.previous, () => library({ ...snapshot, raw: state.raw, after: snapshot.trail.at(-1), trail: snapshot.trail.slice(0, -1) }))] : []),
                        ...(data.next_after ? [action(turn, L.more, () => library({ ...snapshot, raw: state.raw, after: data.next_after, trail: [...snapshot.trail, snapshot.after] }))] : []),
                        action(turn, L.refresh_list, () => library({ ...snapshot, raw: state.raw })), ...(back ? [action(turn, L.back, () => finish(back))] : [])));
                    s.announce(''); input.focus({ preventScroll: true });
                }, () => library({ ...snapshot, raw: state.raw }), back ? [[L.back, () => finish(back)]] : [], turn => {
                    input = node('input', { id: 'standing-search', type: 'search', class: 'form-control', maxlength: '80', value: state.raw });
                    input.addEventListener('input', () => { if (s.current(turn)) state.raw = input.value; });
                    form = node('form', {}, field(L.find, input), node('button', { type: 'submit', class: 'btn btn-primary' }, L.search));
                    form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.reportValidity()) task(() => {
                        if (s.current(turn)) return library({ search: input.value.trim(), raw: input.value, after: null, trail: [] });
                    }); }); return [form];
                });
        }
        function openAgain() { return ui.reopen({ ...options, state }); }
        function edit(row) {
            saved = row; draft = { code: row?.code || '', title: row?.title || '', active: row?.active ?? true }; frozen = null;
            return editor();
        }
        function editor(message = '') {
            const turn = start(); if (turn === null || !s.live()) return;
            const code = node('input', { id: 'standing-code', class: 'form-control', required: true, maxlength: '32', value: draft.code });
            const title = node('input', { id: 'standing-title', class: 'form-control', required: true, maxlength: '120', value: draft.title });
            const available = node('input', { id: 'standing-active', type: 'checkbox', class: 'form-check-input', checked: draft.active });
            const form = node('form', {}, field(L.code, code), field(L.name, title), node('div', { class: 'form-check mb-3' }, available,
                node('label', { for: available.id, class: 'form-check-label' }, L.available)), node('p', { class: 'form-text' }, L.retire_help));
            const capture = () => { if (s.current(turn) && !busy && !decisions?.pending) draft = { code: code.value, title: title.value, active: available.checked }; };
            form.addEventListener('input', capture); form.addEventListener('change', capture); form.addEventListener('submit', event => event.preventDefault());
            const cancel = action(turn, L.cancel, () => { draft = saved = null; return library(); });
            const compare = saved ? action(turn, L.compare, () => comparison()) : null;
            const revise = action(turn, L.revise, () => { frozen = null; decisions = null; return editor(); }); revise.hidden = true;
            s.root.replaceChildren(s.status, heading(saved ? L.edit_title : L.add_title),
                ...(saved ? [node('p', {}, tr('version', { version: saved.version }))] : []), form, actions(compare, revise, cancel));
            s.announce(message, !!message);
            const feedback = node('p', { role: 'status', 'aria-live': 'polite' }); form.append(feedback);
            decisions = window.createPrivateDecisionControls({ node, request, task, root: s.root, status: feedback, onDenied: () => s.deny() });
            decisions.protect();
            const lock = value => [code, title, available].forEach(control => { control.disabled = value; });
            const save = decisions.mount(form, { label: L.save, revise: [cancel, revise, ...(compare ? [compare] : [])],
                beforeConfirm: () => s.current(turn) && form.reportValidity(),
                commit: async () => {
                    if (!frozen) frozen = { id: saved?.id || null, version: saved?.version ?? null, ...structuredClone(draft) };
                    busy = true; lock(true); s.root.setAttribute('data-private-confirmation-pending', '');
                    try {
                        if (!frozen.operation_id) {
                            const operation = await request('/sis/ui/operation-id/');
                            if (!s.current(turn)) return null;
                            if (!id(operation?.id)) throw Object.assign(new Error(), { status: 403 });
                            frozen.operation_id = operation.id;
                        }
                        const result = await request('/sis/academic-standing/save/', 'POST', structuredClone(frozen));
                        if (!s.current(turn)) return null;
                        const record = result?.definition;
                        if (result?.operation_id !== frozen.operation_id || !valid(record) || record.code !== frozen.code.trim().toUpperCase()
                            || record.title !== frozen.title.trim() || record.active !== frozen.active || record.version !== (frozen.version || 0) + 1
                            || frozen.id && record.id !== frozen.id) throw Object.assign(new Error(), { status: 403 });
                        return record;
                    } catch (error) {
                        if (s.current(turn) && [400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                            frozen = null; s.root.removeAttribute('data-private-confirmation-pending'); lock(false);
                            if (![401, 403, 404].includes(error.status)) {
                                revise.hidden = false; s.announce([400, 422].includes(error.status) ? L.invalid : L.changed, true);
                            }
                        }
                        throw error;
                    } finally { busy = false; }
                }, saved: record => {
                    if (!record || !s.current(turn)) return;
                    s.root.removeAttribute('data-private-confirmation-pending'); draft = saved = frozen = null; decisions = null;
                    const next = start(); if (next === null) return;
                    s.root.replaceChildren(s.status, heading(L.accepted), present(record), node('p', { class: 'form-text' }, L.original),
                        actions(action(next, L.current, () => current(record.id)), action(next, L.return_list, () => library())));
                    s.announce(''); s.root.querySelector('h3').focus({ preventScroll: true });
                },
            });
            save.type = 'submit'; code.focus({ preventScroll: true });
        }
        function current(identity) {
            return read(`/sis/academic-standing/definitions/${identity}/`, {}, row => valid(row) && row.id === identity, (row, turn) => {
                s.root.replaceChildren(s.status, heading(L.current), present(row), actions(action(turn, L.edit_current, () => edit(row)), action(turn, L.return_list, () => library())));
                s.announce(''); s.root.querySelector('h3').focus({ preventScroll: true });
            }, () => current(identity), [[L.return_list, () => library()]]);
        }
        function comparison() {
            return read(`/sis/academic-standing/definitions/${saved.id}/`, {}, row => valid(row) && row.id === saved.id, (row, turn) => {
                s.root.replaceChildren(s.status, heading(L.compare), present(row), node('h4', { class: 'h6' }, L.draft),
                    node('p', { class: 'text-break' }, `${draft.code} · ${draft.title}`), node('p', {}, draft.active ? L.active : L.retired),
                    actions(action(turn, L.use_version, () => { saved = row; frozen = null; decisions = null; return editor(); }),
                        action(turn, L.replace_draft, () => { decisions = null; return edit(row); }), action(turn, L.back_draft, () => { decisions = null; return editor(); })));
                s.announce(''); s.root.querySelector('h3').focus({ preventScroll: true });
            }, () => comparison(), [[L.back_draft, () => { decisions = null; return editor(); }]]);
        }
        s.begin(() => library());
    } };
};
