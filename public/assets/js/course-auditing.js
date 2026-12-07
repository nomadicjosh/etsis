/* Working audit rules require a fresh comparison after an unknown save; publication remains separate. */
window.createCourseAuditing = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const hash = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
    const text = value => typeof value === 'string' && [...value].length <= 2000;
    const policy = value => value === null || value && Object.keys(value).length === 2 && typeof value.self_service === 'boolean'
        && Number.isSafeInteger(value.fee_minor) && value.fee_minor >= 0 && value.fee_minor <= 2000000000;
    const valid = value => value && text(value.section_code) && typeof value.currency === 'string' && /^[A-Z]{3}$/.test(value.currency)
        && hash(value.revision) && policy(value.policy);
    const same = (first, second) => first === null || second === null ? first === second
        : first.fee_minor === second.fee_minor && first.self_service === second.self_service;
    const digits = currency => new Intl.NumberFormat('en', { style: 'currency', currency }).resolvedOptions().maximumFractionDigits;
    const amount = (minor, currency) => (minor / 10 ** digits(currency)).toFixed(digits(currency));
    const heading = label => node('h3', { class: 'h5 text-break', tabindex: '-1' }, label);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const field = (label, input) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input);
    let session = null;
    function open(section, back) {
        if (!id(section) || session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, draft = null, needsRead = false, saving = false, uncertain = false;
        session = window.createRegistrationChangeSession({ node, request, task, open: () => openDrawer(L.title, L.basis),
            labels: { ...common, pending: L.saving }, clear: () => { source = draft = null; needsRead = uncertain = saving = false; },
        }, L.title);
        const s = session, base = `/sis/sections/${section}/auditing/`;
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back(); } };
        const from = data => ({ allowed: data.policy !== null, self_service: data.policy?.self_service === true,
            fee: amount(data.policy?.fee_minor ?? 0, data.currency), currency: data.currency });
        const proposed = () => draft.allowed ? { self_service: draft.self_service, fee_minor: ui.moneyInput(draft.fee, draft.currency) } : null;
        const matches = () => { try { return draft.currency === source.currency && same(proposed(), source.policy); } catch { return false; } };
        async function read(compare = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = action(turn, L.retry_read, () => read(compare)); retry.disabled = true;
            s.root.replaceChildren(s.status, actions(retry, action(turn, draft ? L.return_draft : L.back, draft ? () => edit() : leave))); s.announce(L.loading);
            try {
                const result = await request(base + 'current/', 'POST', {});
                if (!s.current(turn)) return;
                if (!valid(result)) { s.deny(); return; }
                if (compare && draft) comparison(result);
                else { source = result; draft = from(result); needsRead = uncertain = false; edit(); }
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else { s.announce(L.read_failed, true); s.status.scrollIntoView({ block: 'nearest' }); }
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '', alert = false) {
            const turn = s.next(); if (turn === null || !s.live() || !draft || !source) return;
            const title = heading(source.section_code);
            const allowed = node('input', { id: 'audit-allowed', type: 'checkbox', class: 'form-check-input', checked: draft.allowed });
            const self = node('input', { id: 'audit-self', type: 'checkbox', class: 'form-check-input', checked: draft.self_service });
            const fee = node('input', { id: 'audit-fee', type: 'number', class: 'form-control', min: '0', max: amount(2000000000, draft.currency),
                step: String(1 / 10 ** digits(draft.currency)), required: true, value: draft.fee, inputmode: 'decimal', 'aria-describedby': 'audit-price-help' });
            const save = node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, L.save);
            const publish = action(turn, L.publish, () => {
                if (needsRead || !matches() || !s.beforeLeave()) return;
                s.dispose(); return ui.publish(section, () => open(section, back));
            });
            const check = (control, label) => node('div', { class: 'form-check mb-3' }, control, node('label', { for: control.id, class: 'form-check-label' }, label));
            const fields = node('fieldset', { class: 'record-section bg-white border rounded p-3' }, node('legend', { class: 'visually-hidden' }, L.title),
                node('p', {}, L.policy_help), check(allowed, L.allowed), check(self, L.self_service), field(`${L.fee} (${draft.currency})`, fee),
                node('p', { id: 'audit-price-help', class: 'form-text' }, L.pricing_help));
            const form = node('form', { class: 'record-form', 'aria-label': L.title }, fields, node('p', { class: 'form-text' }, L.publication_help),
                node('p', { class: 'alert alert-info text-break' }, L.draft_scope), actions(save, publish, action(turn, L.compare, () => read(true))));
            const sync = () => { self.disabled = fee.disabled = saving || !allowed.checked; save.disabled = saving || needsRead || matches(); publish.disabled = saving || needsRead || !matches(); };
            const capture = () => { if (s.current(turn) && !saving) { draft = { allowed: allowed.checked, self_service: self.checked, fee: fee.value, currency: draft.currency }; fee.setCustomValidity(''); sync(); } };
            form.addEventListener('input', capture); form.addEventListener('change', capture);
            form.addEventListener('submit', event => {
                event.preventDefault(); if (!s.current(turn) || saving || needsRead || !form.reportValidity() || matches()) return;
                let expected;
                try { expected = proposed(); } catch { fee.setCustomValidity(L.invalid_fee); fee.reportValidity(); return; }
                const input = { allowed: draft.allowed, self_service: draft.self_service, fee_minor: expected?.fee_minor ?? 0, revision: source.revision };
                const currency = draft.currency;
                task(async () => {
                    if (!s.current(turn)) return;
                    saving = true; fields.disabled = true; save.disabled = publish.disabled = true; s.announce(L.saving);
                    try {
                        const result = await s.work(() => request(base + 'save/', 'POST', structuredClone(input)));
                        if (!s.current(turn)) return;
                        if (!valid(result) || result.currency !== currency || !same(result.policy, expected) || result.revision === input.revision) { s.deny(); return; }
                        source = result; needsRead = uncertain = false; saving = false; edit(L.saved);
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403, 404].includes(error.status)) s.deny();
                        else { needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; edit(uncertain ? L.uncertain : L.changed, true); }
                    } finally { if (s.current(turn)) { saving = false; fields.disabled = false; sync(); } }
                }, save);
            });
            s.root.replaceChildren(s.status, title, ...(needsRead ? [node('p', { class: 'alert alert-info text-break' }, uncertain ? L.uncertain : L.changed)] : []),
                form, actions(action(turn, L.back, leave)));
            sync(); s.announce(message, alert); if (alert) s.status.scrollIntoView({ block: 'nearest' }); else title.focus();
        }
        function comparison(current) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            needsRead ||= current.revision !== source.revision;
            const title = heading(L.compare);
            const summary = (label, enabled, self, fee, currency) => node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': label },
                node('h4', { class: 'h6' }, label), node('p', {}, enabled ? L.allowed : L.not_allowed),
                ...(enabled ? [node('p', {}, self ? L.self_service : L.staff_only), node('p', {}, `${L.fee}: ${fee || L.not_entered} ${currency}`)] : []));
            const adopt = action(turn, L.adopt, () => { if (current.currency !== draft.currency) return; source = current; needsRead = uncertain = false; return edit(L.verified); });
            adopt.disabled = current.currency !== draft.currency;
            s.root.replaceChildren(s.status, title,
                ...(uncertain ? [node('p', { class: 'alert alert-info' }, L.observed)] : []),
                summary(L.current_rules, current.policy !== null, current.policy?.self_service, amount(current.policy?.fee_minor ?? 0, current.currency), current.currency),
                summary(L.your_draft, draft.allowed, draft.self_service, draft.fee, draft.currency),
                ...(current.currency !== draft.currency ? [node('p', { class: 'alert alert-warning' }, L.currency_changed)] : []),
                actions(adopt, action(turn, L.replace, () => { source = current; draft = from(current); needsRead = uncertain = false; return edit(L.verified); }),
                    action(turn, L.return_draft, () => edit())));
            s.announce(''); title.focus();
        }
        s.begin(() => read());
    }
    return { open };
};
