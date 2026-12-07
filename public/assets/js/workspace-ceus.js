/* CEUs are independent of academic credits and contact hours. Drafts stay in page memory. */
window.continuingEducationText = function (value, labels = {}) {
    if (!value) return labels.unrecorded || 'Not recorded in this publication';
    if (value.ceu_milli === null) return labels.none || 'No CEUs';
    return (labels.quantity || '{value} CEUs').replace('{value}',
        new Intl.NumberFormat(undefined, { maximumFractionDigits: 3 }).format(value.ceu_milli / 1000));
};
/* Working CEU declarations are compared after uncertain saves; earned awards remain separate. */
window.createWorkspaceCeus = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 999999;
    const declaration = value => value === null || value && Object.keys(value).length === 1 && (value.ceu_milli === null || integer(value.ceu_milli));
    const sameDeclaration = (first, second) => first === null || second === null ? first === second : first.ceu_milli === second.ceu_milli;
    const amount = value => value === null ? '' : String(value / 1000);
    const milli = value => {
        if (!/^\d{1,3}(?:\.\d{1,3})?$/.test(value.trim())) return null;
        const [whole, fraction = ''] = value.trim().split('.');
        return Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
    };
    const heading = label => node('h3', { class: 'h5 text-break', tabindex: '-1' }, label);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    let session = null;
    function open(kind, record, back, review) {
        if (!['courses', 'sections'].includes(kind) || !id(record) || session && !session.beforeLeave()) return;
        session?.dispose();
        const isCourse = kind === 'courses', title = isCourse ? L.course_title : L.section_title;
        let source = null, draft = null, needsRead = false, uncertain = false, saving = false, ready = false;
        session = window.createRegistrationChangeSession({ node, request, task, open: () => openDrawer(title),
            labels: { ...common, pending: L.draft_saving },
            clear: () => { source = draft = null; needsRead = uncertain = saving = ready = false; },
            onDenied: () => {
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, L.back);
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back, exit); });
                session.root.append(exit);
            },
        }, title);
        const s = session, base = `/sis/ui/catalog/${kind}/${record}/ceus/`;
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const valid = data => data && typeof data.revision === 'string' && /^[a-f0-9]{64}$/.test(data.revision)
            && (isCourse ? ['none', 'fixed'] : ['inherit', 'none', 'fixed']).includes(data.mode)
            && (data.mode === 'fixed' ? integer(data.ceu_milli) : data.ceu_milli === null)
            && (isCourse || declaration(data.course_continuing_education) && (data.course_version_id === null || id(data.course_version_id)));
        const from = data => ({ mode: data.mode, amount: amount(data.ceu_milli) });
        const proposed = () => ({ mode: draft.mode, ceu_milli: draft.mode === 'fixed' ? milli(draft.amount) : null });
        const matches = () => { const value = proposed(); return value.mode === source.mode && value.ceu_milli === source.ceu_milli; };
        const describe = (value, inheritedSource) => value.mode === 'fixed' ? L.quantity.replace('{value}', value.amount === '' ? L.draft_not_entered : value.amount)
            : value.mode === 'none' ? L.none : inheritedSource.course_version_id === null ? L.draft_inherit : L.inherit;
        const context = value => node('div', {}, node('p', { class: 'form-text' }, L.course_value
            .replace('{value}', window.continuingEducationText(value.course_continuing_education, L))),
        ...(value.course_version_id === null ? [node('p', { class: 'alert alert-warning' }, L.unbound)] : []));
        async function read(compare = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = action(turn, L.draft_retry_read, () => read(compare)); retry.disabled = true;
            s.root.replaceChildren(s.status, actions(retry, action(turn, draft ? L.draft_return : L.back, draft ? () => edit() : leave))); s.announce(L.loading);
            try {
                const result = await request(base);
                if (!s.current(turn)) return;
                if (!valid(result)) { s.deny(); return; }
                if (compare && draft) comparison(result);
                else { source = result; draft = from(result); needsRead = uncertain = ready = false; edit(); }
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny(); else s.announce(L.draft_read_failed, true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '', alert = false) {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft) return;
            const mode = node('select', { id: 'ceu-mode', class: 'form-select' },
                ...(!isCourse ? [node('option', { value: 'inherit' }, source.course_version_id === null ? L.draft_inherit : L.inherit)] : []),
                node('option', { value: 'none' }, L.none), node('option', { value: 'fixed' }, L.fixed)); mode.value = draft.mode;
            const value = node('input', { type: 'number', id: 'ceu-value', class: 'form-control', min: '0', max: '999.999', step: '0.001',
                inputmode: 'decimal', required: true, 'aria-describedby': 'ceu-help' }); value.value = draft.amount;
            const field = (label, input) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input);
            const fields = node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h5' }, title),
                ...(!isCourse ? [context(source)] : []), field(L.mode, mode), field(L.value, value), node('p', { class: 'form-text', id: 'ceu-help' }, L.help));
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, L.save);
            const publish = action(turn, L.review, () => { if (!needsRead && ready && matches()) { s.dispose(); return review(); } });
            const form = node('form', { class: 'record-form', 'aria-label': title }, fields, node('p', { class: 'form-text' }, L.publication_help),
                actions(save, publish, action(turn, L.draft_compare, () => read(true))));
            const sync = () => { value.disabled = draft.mode !== 'fixed'; save.disabled = saving || needsRead || matches(); publish.hidden = saving || needsRead || !ready || !matches(); };
            const capture = () => { if (s.current(turn) && !saving) { draft = { mode: mode.value, amount: value.value }; sync(); if (!needsRead) s.announce(''); } };
            form.addEventListener('input', capture); form.addEventListener('change', capture);
            form.addEventListener('submit', event => {
                event.preventDefault(); if (!s.current(turn) || saving || needsRead || matches() || !form.reportValidity()) return;
                const desired = proposed();
                if (!(isCourse ? ['none', 'fixed'] : ['inherit', 'none', 'fixed']).includes(desired.mode)
                    || desired.mode === 'fixed' && !integer(desired.ceu_milli)) { s.announce(L.invalid, true); return; }
                const input = { ...desired, revision: source.revision }, originalSource = structuredClone(source);
                task(async () => {
                    if (!s.current(turn)) return;
                    saving = true; fields.disabled = true; save.disabled = true; publish.hidden = true; s.announce(L.draft_saving);
                    try {
                        const result = await s.work(() => request(base, 'POST', structuredClone(input)));
                        if (!s.current(turn)) return;
                        if (!valid(result) || result.revision === input.revision || result.mode !== desired.mode || result.ceu_milli !== desired.ceu_milli
                            || !isCourse && (result.course_version_id !== originalSource.course_version_id
                                || !sameDeclaration(result.course_continuing_education, originalSource.course_continuing_education))) { s.deny(); return; }
                        source = result; needsRead = uncertain = saving = false; ready = true; edit(L.saved);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else { needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; edit(uncertain ? L.draft_uncertain : L.draft_changed, true); }
                    } finally { if (s.current(turn)) { saving = false; fields.disabled = false; sync(); } }
                }, save);
            });
            s.root.replaceChildren(s.status, node('p', { class: 'alert alert-info text-break' }, L.draft_scope), form, actions(action(turn, L.back, leave)));
            sync(); s.announce(message || (needsRead ? uncertain ? L.draft_uncertain : L.draft_changed : ''), alert);
        }
        function comparison(current) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            needsRead ||= current.revision !== source.revision;
            const summary = (label, value, inheritedSource) => node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': label },
                heading(label), node('p', {}, describe(value, inheritedSource)), node('p', { class: 'form-text' }, L.draft_raw.replace('{value}', value.amount === '' ? L.draft_not_entered : value.amount)));
            s.root.replaceChildren(s.status, heading(L.draft_compare), ...(uncertain ? [node('p', { class: 'alert alert-info' }, L.draft_observed)] : []),
                ...(!isCourse ? [context(current)] : []), summary(L.draft_current, from(current), current), summary(L.draft_yours, draft, source),
                actions(action(turn, L.draft_adopt, () => { source = current; needsRead = uncertain = false; ready = true; edit(L.draft_verified); }),
                    action(turn, L.draft_replace, () => { source = current; draft = from(current); needsRead = uncertain = false; ready = true; edit(L.draft_replaced); }),
                    action(turn, L.draft_return, () => edit())));
            s.announce('');
        }
        s.begin(() => read());
    }
    return { open };
};

window.earnedCeuText = function (value, labels = {}) {
    if (!value) return labels.earned_unknown || 'No earned CEU decision recorded';
    if (value.earned_milli === null) return labels.earned_none || 'No earned CEUs';
    return (labels.quantity || '{value} CEUs').replace('{value}',
        new Intl.NumberFormat(undefined, { maximumFractionDigits: 3 }).format(value.earned_milli / 1000));
};
