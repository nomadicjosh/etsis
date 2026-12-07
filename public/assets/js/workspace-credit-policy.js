/* Working credit drafts require current-source comparison after an uncertain save. */
window.createWorkspaceCreditPolicy = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 999999;
    const policy = value => value && Object.keys(value).length === 3 && Object.values(value).every(integer)
        && value.minimum_milli <= value.maximum_milli && (value.minimum_milli === value.maximum_milli
            ? value.increment_milli === 0 : value.increment_milli > 0 && (value.maximum_milli - value.minimum_milli) % value.increment_milli === 0);
    const permits = (value, rules) => integer(value) && value >= rules.minimum_milli && value <= rules.maximum_milli
        && (rules.increment_milli === 0 || (value - rules.minimum_milli) % rules.increment_milli === 0);
    const samePolicy = (a, b) => ['minimum_milli', 'maximum_milli', 'increment_milli'].every(key => a[key] === b[key]);
    const amount = value => String(value / 1000);
    const milli = value => {
        if (!/^\d{1,6}(?:\.\d{1,3})?$/.test(value.trim())) return null;
        const [whole, fraction = ''] = value.trim().split('.');
        const result = Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
        return integer(result) ? result : null;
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
            labels: { ...common, pending: L.saving },
            clear: () => { source = draft = null; needsRead = uncertain = saving = ready = false; },
            onDenied: () => {
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, L.back);
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) back(); });
                session.root.append(exit);
            },
        }, title);
        const s = session, base = `/sis/ui/catalog/${kind}/${record}/credits/`;
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const valid = data => data && /^[a-f0-9]{64}$/.test(data.revision) && policy(data.credit_policy) && permits(data.credits_milli, data.credit_policy)
            && (isCourse || (data.course_version_id === null || id(data.course_version_id))
                && (data.offering_credits_milli === null || integer(data.offering_credits_milli)) && typeof data.student_selectable === 'boolean');
        const from = data => isCourse ? { default: amount(data.credits_milli), mode: data.credit_policy.minimum_milli === data.credit_policy.maximum_milli ? 'fixed' : 'range',
            minimum: amount(data.credit_policy.minimum_milli), maximum: amount(data.credit_policy.maximum_milli), increment: amount(data.credit_policy.increment_milli) }
            : { inherit: data.offering_credits_milli === null, choice: amount(data.offering_credits_milli ?? data.credits_milli), selectable: data.student_selectable };
        function proposed() {
            if (!isCourse) return { use_default: draft.inherit, offering_credits_milli: draft.inherit ? null : milli(draft.choice), student_selectable: draft.selectable };
            const value = milli(draft.default);
            return { credits_milli: value, minimum_milli: draft.mode === 'fixed' ? value : milli(draft.minimum),
                maximum_milli: draft.mode === 'fixed' ? value : milli(draft.maximum), increment_milli: draft.mode === 'fixed' ? 0 : milli(draft.increment) };
        }
        const matches = () => {
            const value = proposed();
            return isCourse ? value.credits_milli === source.credits_milli && ['minimum_milli', 'maximum_milli', 'increment_milli'].every(key => value[key] === source.credit_policy[key])
                : value.offering_credits_milli === source.offering_credits_milli && value.student_selectable === source.student_selectable;
        };
        const eligible = data => data.course_version_id !== null && data.credit_policy.minimum_milli !== data.credit_policy.maximum_milli;
        const validInput = value => isCourse ? policy({ minimum_milli: value.minimum_milli, maximum_milli: value.maximum_milli, increment_milli: value.increment_milli })
            && permits(value.credits_milli, { minimum_milli: value.minimum_milli, maximum_milli: value.maximum_milli, increment_milli: value.increment_milli })
            : permits(value.use_default ? source.credits_milli : value.offering_credits_milli, source.credit_policy) && (!value.student_selectable || eligible(source));
        async function read(compare = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = action(turn, L.retry_read, () => read(compare)); retry.disabled = true;
            s.root.replaceChildren(s.status, actions(retry, action(turn, draft ? L.return_draft : L.back, draft ? () => edit() : leave))); s.announce(L.loading);
            try {
                const result = await request(base);
                if (!s.current(turn)) return;
                if (!valid(result)) { s.deny(); return; }
                if (compare && draft) comparison(result);
                else { source = result; draft = from(result); needsRead = uncertain = ready = false; edit(); }
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny(); else s.announce(L.read_failed, true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '', alert = false) {
            const turn = s.next(); if (turn === null || !s.live() || !draft || !source) return;
            const fields = node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h5' }, title));
            const inputs = {};
            const field = (key, label) => {
                const input = node('input', { type: 'number', id: `credit-policy-${key}`, class: 'form-control', min: '0', max: '999.999',
                    step: '0.001', required: true, inputmode: 'decimal' }); input.value = draft[key]; inputs[key] = input;
                fields.append(node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input)); return input;
            };
            const check = (key, label) => {
                const input = node('input', { type: 'checkbox', id: `credit-policy-${key}`, class: 'form-check-input', checked: draft[key] }); inputs[key] = input;
                fields.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: input.id, class: 'form-check-label' }, label))); return input;
            };
            if (isCourse) {
                field('default', L.default);
                inputs.mode = node('select', { id: 'credit-policy-mode', class: 'form-select' }, node('option', { value: 'fixed' }, L.fixed), node('option', { value: 'range' }, L.range));
                inputs.mode.value = draft.mode;
                fields.append(node('div', { class: 'mb-3' }, node('label', { for: inputs.mode.id, class: 'form-label' }, L.mode), inputs.mode));
                field('minimum', L.minimum); field('maximum', L.maximum); field('increment', L.increment);
            } else {
                fields.append(context(source));
                check('inherit', source.course_version_id === null ? L.draft_inherit : L.inherit);
                check('selectable', L.allow_choice); field('choice', L.section_value);
            }
            fields.append(node('p', { class: 'form-text' }, L.precision));
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, L.save);
            const publish = action(turn, L.review, () => { if (!needsRead && ready && matches()) { s.dispose(); return review(); } });
            const form = node('form', { class: 'record-form', 'aria-label': title }, fields,
                node('p', { class: 'form-text' }, isCourse ? L.course_help : L.section_help), actions(save, publish, action(turn, L.compare, () => read(true))));
            const sync = () => {
                if (isCourse) for (const key of ['minimum', 'maximum', 'increment']) inputs[key].disabled = draft.mode === 'fixed';
                else { inputs.choice.disabled = draft.inherit; inputs.selectable.disabled = !draft.selectable && !eligible(source); }
                save.disabled = saving || needsRead || matches(); publish.hidden = saving || needsRead || !ready || !matches();
            };
            const capture = () => {
                if (!s.current(turn) || saving) return;
                for (const [key, input] of Object.entries(inputs)) draft[key] = input.type === 'checkbox' ? input.checked : input.value;
                sync(); s.announce('');
            };
            form.addEventListener('input', capture); form.addEventListener('change', capture);
            form.addEventListener('submit', event => {
                event.preventDefault(); if (!s.current(turn) || saving || needsRead || matches() || !form.reportValidity()) return;
                const value = proposed(); if (!validInput(value)) { s.announce(L.invalid_policy, true); return; }
                const input = { ...value, revision: source.revision }, originalSource = structuredClone(source);
                task(async () => {
                    if (!s.current(turn)) return;
                    saving = true; fields.disabled = true; save.disabled = true; publish.hidden = true; s.announce(L.saving);
                    try {
                        const result = await s.work(() => request(base, 'POST', structuredClone(input)));
                        if (!s.current(turn)) return;
                        const bound = valid(result) && result.revision !== input.revision && (isCourse
                            ? result.credits_milli === value.credits_milli && ['minimum_milli', 'maximum_milli', 'increment_milli'].every(key => result.credit_policy[key] === value[key])
                            : result.offering_credits_milli === value.offering_credits_milli && result.student_selectable === value.student_selectable
                                && result.course_version_id === originalSource.course_version_id && result.credits_milli === originalSource.credits_milli
                                && samePolicy(result.credit_policy, originalSource.credit_policy));
                        if (!bound) { s.deny(); return; }
                        source = result; needsRead = uncertain = saving = false; ready = true; ui.saved?.(result); edit(L.saved);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else { needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; edit(uncertain ? L.uncertain : L.changed, true); }
                    } finally { if (s.current(turn)) { saving = false; fields.disabled = false; sync(); } }
                }, save);
            });
            s.root.replaceChildren(s.status, node('p', { class: 'alert alert-info text-break' }, L.draft_scope), form, actions(action(turn, L.back, leave)));
            sync(); s.announce(message, alert);
        }
        function context(data) {
            const rules = data.credit_policy;
            return node('div', {}, ...(data.course_version_id === null ? [node('p', { class: 'alert alert-warning' }, L.unbound)] : []),
                node('p', { class: 'form-text' }, rules.minimum_milli === rules.maximum_milli
                    ? (data.course_version_id === null ? L.draft_fixed_help : L.fixed_help).replace('{value}', amount(data.credits_milli))
                    : L.range_help.replace('{min}', amount(rules.minimum_milli)).replace('{max}', amount(rules.maximum_milli)).replace('{step}', amount(rules.increment_milli))));
        }
        function comparison(current) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            needsRead ||= current.revision !== source.revision;
            const summary = (label, value, raw = false) => node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': label },
                heading(label), ...(isCourse ? Object.entries({ default: L.default, mode: L.mode, minimum: L.minimum, maximum: L.maximum, increment: L.increment })
                    .map(([key, label]) => node('p', {}, `${label}: ${key === 'mode' ? L[value[key]] : value[key] === '' ? L.not_entered : value[key]}`))
                    : [node('p', {}, value.inherit ? L.inherit : `${L.section_value}: ${value.choice === '' ? L.not_entered : value.choice}`),
                        node('p', {}, value.selectable ? L.allow_choice : L.no_choice)]), ...(raw ? [node('p', { class: 'form-text' }, L.raw_values)] : []));
            s.root.replaceChildren(s.status, heading(L.compare), ...(uncertain ? [node('p', { class: 'alert alert-info' }, L.observed)] : []),
                ...(!isCourse ? [context(current)] : []), summary(L.current_rules, from(current)), summary(L.your_draft, draft, true),
                actions(action(turn, L.adopt, () => { source = current; needsRead = uncertain = false; ready = true; ui.saved?.(current); edit(L.verified); }),
                    action(turn, L.replace, () => { source = current; draft = from(current); needsRead = uncertain = false; ready = true; ui.saved?.(current); edit(L.replaced); }),
                    action(turn, L.return_draft, () => edit())));
            s.announce('');
        }
        s.begin(() => read());
    }
    return { open };
};
