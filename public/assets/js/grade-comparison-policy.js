/* Institutional publication recovery retains the reviewed instruction and its original receipt. */
window.createGradeComparisonPolicy = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const L = JSON.parse(document.getElementById('grade-comparison-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const base = '/sis/grade-comparison-policy/';
    const choices = ['none', 'half_up', 'half_even', 'floor', 'ceiling'];
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const version = value => Number.isSafeInteger(value) && value >= 0 && value <= 2000;
    const trim = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const rules = value => value && Object.keys(value).length === 3 && choices.includes(value.rounding)
        && typeof value.cap_at_hundred === 'boolean' && (value.rounding === 'none' ? value.decimal_places === null
            : Number.isInteger(value.decimal_places) && value.decimal_places >= 0 && value.decimal_places <= 3);
    const same = (a, b) => ['rounding', 'decimal_places', 'cap_at_hundred'].every(key => a[key] === b[key]);
    const sourceValid = data => data && version(data.version) && rules(data.rules) && (data.version === 0
        ? data.publication_id === null && same(data.rules, { rounding: 'none', decimal_places: null, cap_at_hundred: false }) : id(data.publication_id));
    const heading = label => node('h3', { class: 'h5 text-break', tabindex: '-1' }, label);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const describe = value => node('p', { class: 'text-break' }, [L[value.rounding],
        ...(value.rounding === 'none' ? [] : [`${L.places}: ${value.decimal_places}`]), value.cap_at_hundred ? L.cap : L.uncapped].join(' · '));
    let session = null;
    function open() {
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, draft = null, reason = '', accepted = null;
        session = window.createRegistrationChangeSession({ node, request, task,
            open: () => openDrawer(L.title, L.role),
            onDenied: () => {
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, L.back);
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) ui.closeDrawer?.(); });
                session.root.append(exit);
            }, clear: () => { source = draft = accepted = null; reason = ''; },
            labels: { ...common, refresh: L.retry_review, loading: L.loading, read_failed: L.review_failed,
                fresh: L.changed, pending: L.pending, saved: L.published, return: L.show_receipt, return_failed: L.read_failed },
        }, L.title);
        const s = session;
        const action = (turn, label, run, primary = false) => s.button(label, () => { if (s.current(turn)) return run(); }, primary);
        const back = () => { s.dispose(); ui.closeDrawer?.(); };
        const guidance = () => node('p', { class: 'form-text' }, L.guidance);
        const sourceLabel = () => L.source.replace('{version}', source.version ? L.version.replace('{version}', source.version) : L.default);
        async function load(keep = true) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = action(turn, L.retry_read, () => load(keep)); retry.disabled = true;
            s.root.replaceChildren(s.status, actions(retry, ...(accepted ? [action(turn, L.show_receipt, receipt)] : []), action(turn, L.back, back)));
            s.announce(L.loading);
            try {
                const result = await request(base);
                if (!s.current(turn)) return;
                if (!sourceValid(result) || accepted && (result.version < accepted.receipt.version || result.version === accepted.receipt.version
                    && (result.publication_id !== accepted.receipt.publication_id || !same(result.rules, accepted.rules)))) { s.deny(); return; }
                source = result;
                if (!keep || draft === null) {
                    draft = { rounding: result.rules.rounding, places: String(result.rules.decimal_places ?? 2), cap: result.rules.cap_at_hundred }; reason = '';
                }
                edit(keep ? L.reloaded : '');
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(L.read_failed, true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        const reference = value => node('p', { class: 'text-break' }, L.reference + ' · ' + value);
        const readReceipt = publication_id => request(base + 'receipt/', 'POST', { publication_id });
        const validReceipt = (data, ref) => data?.status === 'published' && data.publication_id === ref
            && sourceValid(data) && data.version > 0 && sourceValid(data.current) && data.current.version >= data.version
            && (data.current.version === data.version
                ? data.current.publication_id === ref && same(data.current.rules, data.rules)
                : data.current.publication_id !== ref);
        const comparison = current => [heading(L.source.replace('{version}', L.version.replace('{version}', current.version))),
            describe(current.rules)];
        function resume() {
            edit();
            document.getElementById('find-comparison-policy')?.focus();
        }
        function lookup() {
            const turn = s.next();
            if (turn === null || !s.live()) return;
            const input = node('input', { id: 'comparison-publication', type: 'text', class: 'form-control',
                maxlength: 26, autocomplete: 'off', spellcheck: 'false', required: true });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, L.check);
            const form = node('form', { class: 'record-form-section' },
                node('label', { class: 'form-label', for: input.id }, L.reference), input, submit);
            const leave = () => actions(action(turn, L.resume, resume), action(turn, L.back, back));
            s.root.replaceChildren(heading(L.find), s.status, form, leave());
            s.announce('');
            input.focus();
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled || input.disabled) return;
                const ref = input.value.trim().toUpperCase();
                if (!id(ref)) { s.announce(L.reference_invalid, true); return; }
                input.value = ref;
                input.disabled = true;
                s.announce(L.checking);
                task(async () => {
                    try {
                        const result = await readReceipt(ref);
                        if (!s.current(turn)) return;
                        if (!validReceipt(result, ref)) { s.deny(); return; }
                        const title = heading(L.published);
                        s.root.replaceChildren(title, s.status, reference(ref),
                            node('p', {}, L.receipt.replace('{version}', result.version)), describe(result.rules),
                            ...comparison(result.current), action(turn, L.find, lookup), leave());
                        s.announce('');
                        title.focus();
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403].includes(error.status)) s.deny();
                        else s.announce(L.missing, true);
                    } finally { input.disabled = false; }
                }, submit);
            });
        }
        function edit(message = '') {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft) return;
            const form = node('form', { class: 'record-form-section' });
            const field = (name, label, control) => {
                control.id = `comparison-policy-${name}`;
                form.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: control.id }, label), control));
            };
            const rounding = node('select', { class: 'form-select' }, ...choices.map(value => node('option', { value }, L[value])));
            rounding.value = draft.rounding;
            const places = node('select', { class: 'form-select' }, ...[0, 1, 2, 3].map(value => node('option', { value }, String(value))));
            places.value = draft.places; places.disabled = draft.rounding === 'none';
            const cap = node('input', { type: 'checkbox', class: 'form-check-input', checked: draft.cap });
            const input = node('textarea', { class: 'form-control', rows: '4', maxlength: '1000', required: true }); input.value = reason;
            rounding.addEventListener('change', () => { if (s.current(turn)) { draft.rounding = rounding.value; places.disabled = draft.rounding === 'none'; } });
            places.addEventListener('change', () => { if (s.current(turn)) draft.places = places.value; });
            cap.addEventListener('change', () => { if (s.current(turn)) draft.cap = cap.checked; });
            input.addEventListener('input', () => { if (s.current(turn)) reason = input.value; });
            field('rounding', L.rounding, rounding); field('places', L.places, places);
            cap.id = 'comparison-policy-cap';
            form.append(node('div', { class: 'form-check mb-3' }, cap, node('label', { class: 'form-check-label', for: cap.id }, L.cap)));
            field('reason', L.reason, input);
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
            form.append(actions(submit, action(turn, L.refresh_source, () => load(true)), action(turn, L.replace, () => load(false))));
            form.addEventListener('submit', event => {
                event.preventDefault(); if (!s.current(turn)) return;
                const desired = { rounding: draft.rounding, decimal_places: draft.rounding === 'none' ? null : Number(draft.places), cap_at_hundred: draft.cap };
                const normalized = trim(reason);
                if (!rules(desired) || !normalized || [...normalized].length > 1000 || /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(normalized)) { s.announce(L.invalid, true); return; }
                task(() => review({ rules: desired, version: source.version, reason: normalized }), submit);
            });
            const find = action(turn, L.find, lookup);
            find.id = 'find-comparison-policy';
            s.root.replaceChildren(heading(L.title), s.status, node('p', {}, sourceLabel()), describe(source.rules), guidance(), form,
                actions(find, ...(accepted ? [action(turn, L.show_receipt, receipt)] : []), action(turn, L.back, back)));
            s.announce(message);
        }
        function review(input) {
            const before = structuredClone(source);
            return s.review({ read: () => request(base + 'review/', 'POST', structuredClone(input)),
                valid: plan => plan && plan.version === input.version && rules(plan.rules) && same(plan.rules, input.rules)
                    && plan.reason === input.reason && id(plan.publication_id) && typeof plan.review_token === 'string'
                    && plan.review_token.length > 0 && plan.review_token.length <= 8192,
                present: plan => [heading(L.review), node('p', {}, sourceLabel()), describe(before.rules), heading(L.proposed), describe(plan.rules),
                    reference(plan.publication_id), node('p', { class: 'form-text' }, L.reference_help),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, plan.reason), guidance(), node('p', { class: 'form-text' }, L.expiry)],
                command: plan => Object.fromEntries(['publication_id', 'version', 'rules', 'reason', 'review_token'].map(key => [key, plan[key]])),
                label: L.publish, returns: [[L.revise, () => edit()], [L.refresh_source, () => load(true)]],
                submit: original => request(base + 'publish/', 'POST', original),
                checkLabel: L.check, checkingLabel: L.checking, checkFailed: L.missing,
                checkReceipt: async original => {
                    const result = await readReceipt(original.publication_id);
                    return validReceipt(result, original.publication_id) && same(result.rules, original.rules) ? result : null;
                },
                validReceipt: (result, original) => result && result.status === 'published' && result.publication_id === original.publication_id && result.version === original.version + 1,
                done: result => { accepted = { receipt: structuredClone(result), rules: structuredClone(input.rules) }; draft = null; reason = ''; receipt(); },
            });
        }
        function receipt() {
            const turn = s.next(); if (turn === null || !s.live() || !accepted) return;
            const title = heading(L.published);
            s.root.replaceChildren(title, s.status, reference(accepted.receipt.publication_id), node('p', {}, L.receipt.replace('{version}', accepted.receipt.version)),
                describe(accepted.rules), ...(accepted.receipt.current ? comparison(accepted.receipt.current) : []),
                guidance(), actions(action(turn, L.current, () => load(false)), action(turn, L.back, back)));
            s.announce('');
            title.focus();
        }
        s.begin(() => load(false));
    }
    return { open };
};
