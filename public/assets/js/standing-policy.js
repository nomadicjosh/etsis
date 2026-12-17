/* Standing rules retain their own drafts and original publication, separately from student decisions. */
window.createStandingPolicy = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const t = key => ui.labels[key];
    const R = JSON.parse(document.getElementById('standing-policy-recovery-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = (value, max = 999999) => Number.isSafeInteger(value) && value >= 0 && value <= max;
    const target = value => value && id(value.id) && text(value.code) && text(value.title);
    const validRules = (value, nested = false) => value && typeof value.enabled === 'boolean' && integer(value.minimum_gpa_credits_milli)
        && (value.gpa_basis === undefined || ['cumulative', 'term'].includes(value.gpa_basis))
        && Array.isArray(value.bands) && value.bands.length <= 20 && (!value.enabled || value.bands.length > 0 && value.bands[0]?.minimum_gpa_milli === 0)
        && value.bands.every((band, index, all) => band && id(band.definition_id) && text(band.code) && text(band.title)
            && integer(band.minimum_gpa_milli, 10000) && (index === 0 || band.minimum_gpa_milli > all[index - 1].minimum_gpa_milli))
        && (value.load_requirement === undefined || value.load_requirement && integer(value.load_requirement.minimum_credits_milli)
            && (value.load_requirement.maximum_credits_milli === null || integer(value.load_requirement.maximum_credits_milli)
                && value.load_requirement.maximum_credits_milli >= value.load_requirement.minimum_credits_milli)
            && (value.load_requirement.classification_code === null || typeof value.load_requirement.classification_code === 'string'
                && /^[A-Z0-9][A-Z0-9_.\/-]{0,31}$/.test(value.load_requirement.classification_code)))
        && (value.overrides === undefined || !nested && Array.isArray(value.overrides) && value.overrides.length <= 20
            && value.overrides.every(scope => scope && ['program', 'academic_level'].includes(scope.kind) && target(scope.target) && validRules(scope.rules, true))
            && new Set(value.overrides.map(scope => `${scope.kind}:${scope.target.id}`)).size === value.overrides.length);
    const canonical = value => value && typeof value === 'object' ? Array.isArray(value) ? value.map(canonical)
        : Object.fromEntries(Object.keys(value).sort().map(key => [key, canonical(value[key])])) : value;
    const equal = (a, b) => JSON.stringify(canonical(a)) === JSON.stringify(canonical(b));
    const receiptMatches = (data, reference) => data && data.publication_id === reference
        && integer(data.version, 2000) && data.version > 0 && validRules(data.rules)
        && data.current && integer(data.current.version, 2000) && data.current.version >= data.version
        && id(data.current.publication_id) && validRules(data.current.rules)
        && (data.current.version === data.version
            ? data.current.publication_id === reference && equal(data.current.rules, data.rules)
            : data.current.publication_id !== reference);
    const number = value => (value / 1000).toFixed(3);
    const milli = value => {
        if (!/^\d{1,3}(\.\d{1,3})?$/.test(value)) throw new Error(t('values_error'));
        const [whole, fraction = ''] = value.split('.');
        return Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
    };
    const field = (label, input, help = null) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input,
        help ? node('p', { id: `${input.id}-help`, class: 'form-text mb-0' }, help) : null);
    const fact = (label, value) => node('div', { class: 'mb-2 text-break' }, node('span', { class: 'fw-semibold' }, `${label}: `), String(value));
    const card = (...children) => node('section', { class: 'record-section bg-white border rounded p-3 mb-3' }, ...children);
    const scopeName = scope => `${t(scope.kind)} · ${scope.code} · ${scope.title}`;
    let session = null;
    return function policy(back = null) {
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        let published = null, draft = null, viewTurn = null;
        const choices = new Map();
        session = window.createRegistrationChangeSession({ node, request, task,
            open: title => openDrawer(title, t('setup')),
            clear: () => { published = draft = null; choices.clear(); },
            labels: { ...common, refresh: R.retry_review, loading: R.review_loading, read_failed: R.review_failed,
                fresh: R.fresh, pending: R.pending, saved: t('published'), return: R.current, return_failed: R.return_failed },
        }, t('policy'));
        const s = session, base = '/sis/academic-standing/proposal-policy/';
        const action = (key, icon, run, style = 'btn-outline-primary') => {
            const turn = viewTurn;
            const control = s.button(t(key), () => { if (s.current(turn)) return run(); }, style === 'btn-primary');
            control.prepend(node('i', { class: `bi bi-${icon} me-1`, 'aria-hidden': 'true' })); return control;
        };
        const recovery = (label, run) => {
            const turn = viewTurn; return s.button(label, () => { if (s.current(turn)) return run(); });
        };
        const heading = value => node('h3', { class: 'h5', tabindex: '-1' }, value);
        function start() { const turn = s.next(); if (turn === null || !s.live()) return null; viewTurn = turn; return turn; }
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back?.(); } };
        async function read(path, body, valid, present, retry, returns, setup = () => [], missing = null) {
            const turn = start(); if (turn === null) return;
            const again = recovery(R.retry_read, retry);
            s.root.replaceChildren(s.status, ...setup(turn), node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, again,
                ...returns.map(([label, run]) => recovery(label, run))));
            s.announce(R.loading); again.disabled = true;
            try {
                const data = await request(path, 'POST', structuredClone(body));
                if (!s.current(turn)) return;
                if (!valid(data)) { s.deny(); return; }
                present(data, turn);
            } catch (error) {
                if (!s.current(turn)) return;
                if (error.status === 404 && missing) missing();
                else if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce([400, 409, 410, 422].includes(error.status) ? R.fresh : R.read_failed, true);
            } finally { if (s.current(turn)) again.disabled = false; }
        }
        const draftSet = rules => ({ enabled: rules.enabled, gpa_basis: rules.gpa_basis || 'cumulative', minimumText: number(rules.minimum_gpa_credits_milli),
            loadEnabled: !!rules.load_requirement, loadMin: number(rules.load_requirement?.minimum_credits_milli || 0),
            loadMax: rules.load_requirement?.maximum_credits_milli == null ? '' : number(rules.load_requirement.maximum_credits_milli),
            loadCode: rules.load_requirement?.classification_code || '', bands: rules.bands.map(band => ({ ...band, floorText: number(band.minimum_gpa_milli) })) });
        function load() {
            return read(base, {}, data => data && integer(data.version, 2000) && validRules(data.rules)
                && (data.version === 0 ? data.publication_id === null : id(data.publication_id)), data => {
                    published = data;
                    if (!draft) draft = { rules: draftSet(data.rules), overrides: (data.rules.overrides || []).map(scope =>
                        ({ kind: scope.kind, target: { ...scope.target }, rules: draftSet(scope.rules) })), reason: '', version: data.version };
                    else draft.version = data.version;
                    render();
                }, load, [...(draft ? [[t('edit'), () => render()]] : []), ...(back ? [[t('back'), leave]] : [])]);
        }
        const setFacts = set => ({ enabled: set.enabled, gpa_basis: set.gpa_basis, minimum_gpa_credits_milli: milli(set.minimumText),
            ...(set.loadEnabled ? { load_requirement: { minimum_credits_milli: milli(set.loadMin), maximum_credits_milli: set.loadMax === '' ? null : milli(set.loadMax),
                classification_code: set.loadCode.trim() || null } } : {}),
            bands: set.bands.map(band => ({ definition_id: band.definition_id, code: band.code, title: band.title,
                minimum_gpa_milli: milli(band.floorText) })).sort((a, b) => a.minimum_gpa_milli - b.minimum_gpa_milli) });
        const facts = () => ({ ...setFacts(draft.rules), overrides: draft.overrides.map(scope => ({ kind: scope.kind, target: { ...scope.target }, rules: setFacts(scope.rules) })) });
        function picker(kind, returnTo, use, source = null, key = kind) {
            if (!draft || !s.live()) return;
            source ??= choices.get(key) || { search: '', draft: '', after: null, stack: [] };
            if (source.stack.length >= 50) { s.announce(R.page_limit, true); return; }
            const snapshot = { ...source, stack: [...source.stack] }; choices.set(key, snapshot);
            let input, form;
            const path = kind === 'definition' ? '/sis/academic-standing/definitions/' : base + 'targets/';
            return read(path, { search: snapshot.search, after: snapshot.after, ...(kind === 'definition' ? {} : { kind }) }, data => data && Array.isArray(data.items) && data.items.length <= 20
                && (kind === 'definition' || (data.kind === kind && data.search === snapshot.search && data.after === snapshot.after))
                && data.items.every(item => target(item) && typeof item.active === 'boolean') && new Set(data.items.map(item => item.id)).size === data.items.length
                && (data.next_after === null || id(data.next_after) && data.next_after !== snapshot.after && !snapshot.stack.includes(data.next_after)), data => {
                    const title = heading(t(kind === 'definition' ? 'choose' : kind === 'program' ? 'choose_program' : 'choose_level'));
                    s.root.replaceChildren(s.status, title, action('back', 'arrow-left', returnTo), form); s.announce('');
                    const active = data.items.filter(item => item.active);
                    if (!active.length) s.root.append(node('p', {}, t(kind === 'definition' ? 'none' : 'target_none')));
                    for (const item of active) s.root.append(card(node('h4', { class: 'h6 text-break' }, `${item.code} · ${item.title}`),
                        action(kind === 'definition' ? 'choose' : 'use_target', 'check2', () => use(item))));
                    const navigation = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
                    if (snapshot.stack.length) navigation.append(action(kind === 'definition' ? 'previous' : 'previous_targets', 'arrow-left',
                        () => picker(kind, returnTo, use, { ...snapshot, after: snapshot.stack.at(-1), stack: snapshot.stack.slice(0, -1) }, key)));
                    if (data.next_after) navigation.append(action(kind === 'definition' ? 'more' : 'more_targets', 'arrow-right',
                        () => picker(kind, returnTo, use, { ...snapshot, after: data.next_after, stack: [...snapshot.stack, snapshot.after] }, key)));
                    s.root.append(navigation); input.focus({ preventScroll: true });
                }, () => picker(kind, returnTo, use, snapshot, key), [[t('back'), returnTo]], turn => {
                    input = node('input', { id: 'standing-policy-search', type: 'search', class: 'form-control', maxlength: '80', value: snapshot.draft });
                    input.addEventListener('input', () => { if (s.current(turn)) snapshot.draft = input.value; });
                    form = node('form', {}, field(t(kind === 'definition' ? 'find' : 'find_target'), input),
                        node('button', { type: 'submit', class: 'btn btn-primary' }, t(kind === 'definition' ? 'search' : 'search_targets')));
                    form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.reportValidity()) task(() => {
                        if (s.current(turn)) return picker(kind, returnTo, use, { search: input.value.trim(), draft: input.value, after: null, stack: [] }, key);
                    }); }); return [form];
                });
        }
        function controls(set, prefix, returnTo, isDefault) {
            const turn = viewTurn;
            const enabled = node('input', { id: `${prefix}-enabled`, type: 'checkbox', class: 'form-check-input', checked: set.enabled });
            enabled.addEventListener('change', () => { if (s.current(turn)) set.enabled = enabled.checked; });
            const minimum = node('input', { id: `${prefix}-credits`, type: 'number', class: 'form-control',
                min: '0', max: '999.999', step: '0.001', required: true, value: set.minimumText,
                'aria-describedby': `${prefix}-credits-help` });
            minimum.addEventListener('input', () => { if (s.current(turn)) set.minimumText = minimum.value; });
            const basis = node('select', { id: `${prefix}-basis`, class: 'form-select',
                'aria-describedby': `${prefix}-basis-help` },
                node('option', { value: 'cumulative' }, t('basis_cumulative')), node('option', { value: 'term' }, t('basis_term')));
            basis.value = set.gpa_basis;
            basis.addEventListener('change', () => { if (s.current(turn)) set.gpa_basis = basis.value; });
            const container = node('div', {}, card(node('div', { class: 'form-check mb-3' }, enabled,
                node('label', { for: enabled.id, class: 'form-check-label' }, t(isDefault ? 'enabled' : 'override_enabled'))),
                field(t('gpa_basis'), basis, t('basis_help')), field(t('minimum_credits'), minimum, t('minimum_help'))));
            const requireLoad = node('input', { id: `${prefix}-require-load`, type: 'checkbox', class: 'form-check-input', checked: set.loadEnabled });
            const loadFields = node('fieldset', { class: 'border-0 p-0 m-0', disabled: !set.loadEnabled, hidden: !set.loadEnabled });
            for (const [key, label] of [['loadMin', 'load_min'], ['loadMax', 'load_max'], ['loadCode', 'load_code']]) {
                const input = node('input', { id: `${prefix}-${key}`, class: 'form-control', type: key === 'loadCode' ? 'text' : 'number',
                    ...(key === 'loadCode' ? { maxlength: 32 } : { min: '0', max: '999.999', step: '0.001', required: key === 'loadMin' }), value: set[key] });
                input.addEventListener('input', () => { if (s.current(turn)) set[key] = input.value; });
                loadFields.append(field(t(label), input));
            }
            requireLoad.addEventListener('change', () => {
                if (!s.current(turn)) return;
                set.loadEnabled = requireLoad.checked; loadFields.disabled = !set.loadEnabled; loadFields.hidden = !set.loadEnabled;
            });
            container.append(card(node('h3', { class: 'h6' }, t('load_rules')), node('div', { class: 'form-check mb-3' }, requireLoad,
                node('label', { for: requireLoad.id, class: 'form-check-label' }, t('load_required'))),
                node('p', { class: 'form-text' }, t('load_policy_help')), loadFields));
            if (!set.bands.length) container.append(node('p', { role: 'status' }, t('empty')));
            set.bands.forEach((band, index) => {
                const floor = node('input', { id: `${prefix}-floor-${index}`, type: 'number', class: 'form-control',
                    min: '0', max: '10', step: '0.001', required: true, value: band.floorText });
                floor.addEventListener('input', () => { if (s.current(turn)) band.floorText = floor.value; });
                container.append(card(node('h3', { class: 'h6' }, `${t('band')} ${index + 1}`),
                    field(t('floor'), floor), node('p', { class: 'fw-semibold text-break' }, band.title ? `${band.code} · ${band.title}` : t('choose')),
                    node('p', { class: 'form-text' }, t('choose_help')),
                    node('div', { class: 'inline-actions' }, action('choose', 'list-check', () => picker('definition', returnTo, item => {
                        Object.assign(band, { definition_id: item.id, code: item.code, title: item.title }); returnTo();
                    }, null, `${prefix}:definition:${index}`)), action('remove', 'trash', () => { set.bands.splice(index, 1); returnTo(); }, 'btn-outline-danger'))));
            });
            if (set.bands.length < 20) container.append(node('div', { class: 'inline-actions mb-3' }, action('add', 'plus-lg', () => {
                set.bands.push({ floorText: '0.000', definition_id: '', code: '', title: '' }); returnTo();
            })));
            return container;
        }

        function editOverride(index) {
            if (!draft || start() === null) return;
            const scope = draft.overrides[index];
            const body = s.root, token = viewTurn; body.replaceChildren(s.status); s.announce('');
            const again = () => editOverride(index);
            body.append(action('back_policy', 'arrow-left', render), card(node('h3', { class: 'h6 text-break' },
                scopeName({ kind: scope.kind, ...scope.target })), node('p', { class: 'form-text' }, t('override_help')),
                action('choose_target', 'arrow-repeat', () => picker(scope.kind, again, item => {
                    if (draft.overrides.some((other, position) => position !== index && other.kind === scope.kind && other.target.id === item.id)) {
                        s.announce(t('duplicate_target'), true); return;
                    }
                    scope.target = { id: item.id, code: item.code, title: item.title }; again();
                }, null, `target:${index}`))));
            const form = node('form', {}, controls(scope.rules, `standing-override-${index}`, again, false));
            const done = node('button', { type: 'submit', class: 'btn btn-primary' },
                node('i', { class: 'bi bi-check2', 'aria-hidden': 'true' }), ` ${t('back_policy')}`);
            form.append(done);
            form.addEventListener('submit', event => { event.preventDefault(); if (s.current(token) && form.reportValidity()) render(); });
            body.append(form); body.querySelector('input, select')?.focus({ preventScroll: true });
        }

        function addOverride(kind) {
            return picker(kind, render, item => {
                const existing = draft.overrides.findIndex(scope => scope.kind === kind && scope.target.id === item.id);
                if (existing >= 0) {
                    draft.overrides[existing].target = { id: item.id, code: item.code, title: item.title };
                    editOverride(existing); return;
                }
                const set = structuredClone(draft.rules);
                set.enabled = true;
                draft.overrides.push({ kind, target: { id: item.id, code: item.code, title: item.title }, rules: set });
                editOverride(draft.overrides.length - 1);
            });
        }

        function render() {
            if (!draft || start() === null) return;
            const body = s.root, token = viewTurn; body.replaceChildren(s.status); s.announce('');
            if (back) body.append(action('back', 'arrow-left', leave));
            body.append(node('p', {}, t('intro')), node('p', { class: 'alert alert-info' }, t('precedence')), published.publication_id
                ? fact(t('current_version'), draft.version) : node('p', { role: 'status' }, t('unconfigured')));
            const form = node('form', {}, node('h3', { class: 'h6' }, t('institution')),
                controls(draft.rules, 'standing-policy', render, true), node('h3', { class: 'h6' }, t('overrides')),
                node('p', { class: 'form-text' }, t('override_help')));
            for (const [index, scope] of draft.overrides.entries()) form.append(card(node('h3', { class: 'h6 text-break' },
                scopeName({ kind: scope.kind, ...scope.target })), node('p', {}, t(scope.rules.enabled ? 'on' : 'off')),
                node('div', { class: 'inline-actions' }, action('edit_override', 'pencil', () => editOverride(index)),
                    action('remove_override', 'trash', () => { draft.overrides.splice(index, 1); render(); }, 'btn-outline-danger'))));
            if (draft.overrides.length < 20) form.append(node('div', { class: 'inline-actions mb-3' },
                action('add_program', 'plus-lg', () => addOverride('program')), action('add_level', 'plus-lg', () => addOverride('academic_level'))));
            const reason = node('textarea', { id: 'standing-policy-reason', class: 'form-control', rows: 3, required: true, maxlength: 1000 });
            reason.value = draft.reason;
            reason.addEventListener('input', () => { if (s.current(token)) draft.reason = reason.value; });
            const review = node('button', { type: 'submit', class: 'btn btn-primary' },
                node('i', { class: 'bi bi-check2-square', 'aria-hidden': 'true' }), ` ${t('review')}`);
            form.append(field(t('reason'), reason), node('div', { class: 'inline-actions' }, review,
                action('refresh', 'arrow-clockwise', load), recovery(R.find_receipt, () => findReceipt())),
                node('p', { class: 'form-text' }, t('refresh_help')));
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(token) || !form.reportValidity()) return;
                let command;
                try { command = { rules: facts(), version: draft.version, reason: draft.reason }; }
                catch { s.announce(t('values_error'), true); return; }
                if (!validRules(command.rules)) { s.announce(R.invalid, true); return; }
                task(() => { if (s.current(token)) return confirm(command); }, review);
            });
            body.append(form); reason.focus({ preventScroll: true });
        }

        function policyDescription(rules) {
            const contents = node('div', {}, node('p', {}, t(rules.enabled ? 'on' : 'off')),
                fact(t('gpa_basis'), t(rules.gpa_basis || 'cumulative')),
                fact(t('minimum_credits'), number(rules.minimum_gpa_credits_milli)));
            if (rules.load_requirement) contents.append(fact(t('load_required'), t('load_yes')),
                fact(t('load_min'), number(rules.load_requirement.minimum_credits_milli)),
                fact(t('load_max'), rules.load_requirement.maximum_credits_milli == null ? t('load_no_max') : number(rules.load_requirement.maximum_credits_milli)),
                fact(t('load_code'), rules.load_requirement.classification_code || t('load_any_classification')));
            for (const band of rules.bands) contents.append(fact(`${band.code} · ${band.title}`, `${t('floor')} ${number(band.minimum_gpa_milli)}`));
            return contents;
        }
        function overrideDescriptions(rules) {
            return (rules.overrides || []).map(scope => node('details', { class: 'record-section bg-white border rounded p-3 mb-3' },
                node('summary', { class: 'fw-semibold text-break' }, scopeName({ kind: scope.kind, ...scope.target })),
                policyDescription(scope.rules)));
        }
        function findReceipt(reference = '', missing = false) {
            if (start() === null) return;
            const turn = viewTurn;
            const input = node('input', { id: 'standing-policy-reference', class: 'form-control', autocomplete: 'off',
                required: true, maxlength: '26', value: reference });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, R.open_receipt);
            const form = node('form', {}, field(R.reference, input), node('div', { class: 'inline-actions' },
                submit, recovery(t('edit'), () => draft ? render() : load())));
            input.addEventListener('input', () => input.setCustomValidity(''));
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected) return;
                const publication = input.value.trim().toUpperCase();
                if (!id(publication)) {
                    input.setCustomValidity(R.invalid_reference);
                    input.reportValidity();
                    return;
                }
                return publicationReceipt(publication);
            });
            s.root.replaceChildren(s.status, heading(R.find_receipt), form);
            s.announce(missing ? R.missing_receipt : '', missing);
            input.focus({ preventScroll: true });
        }
        function publicationReceipt(reference) {
            const returns = [[R.find_receipt, () => findReceipt(reference)], [t('edit'), () => draft ? render() : load()]];
            return read(base + 'receipt/', { publication_id: reference }, data => receiptMatches(data, reference), data => {
                const title = heading(R.receipt_title);
                s.root.replaceChildren(s.status, title, fact(R.reference, reference),
                    node('h4', { class: 'h6' }, R.original_version.replace('{version}', data.version)),
                    policyDescription(data.rules), ...overrideDescriptions(data.rules),
                    node('h4', { class: 'h6' }, R.current_version.replace('{version}', data.current.version)),
                    policyDescription(data.current.rules), ...overrideDescriptions(data.current.rules),
                    node('div', { class: 'inline-actions' }, ...returns.map(([label, run]) => recovery(label, run))));
                s.announce(''); title.focus({ preventScroll: true });
            }, () => publicationReceipt(reference), returns, () => [fact(R.reference, reference)],
            () => findReceipt(reference, true));
        }
        function confirm(input) {
            const source = structuredClone(published);
            return s.review({
                read: () => request(base + 'review/', 'POST', structuredClone(input)),
                valid: data => data && id(data.publication_id) && data.version === input.version && validRules(data.rules) && equal(data.rules, input.rules)
                    && data.reason === input.reason.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '')
                    && typeof data.review_token === 'string' && data.review_token.length > 0 && data.review_token.length <= 8192,
                command: data => Object.fromEntries(['publication_id', 'rules', 'version', 'reason', 'review_token'].map(key => [key, data[key]])),
                submit: command => request(base + 'publish/', 'POST', command),
                checkLabel: R.check_receipt,
                checkReceipt: async command => {
                    const saved = await request(base + 'receipt/', 'POST', { publication_id: command.publication_id });
                    if (!receiptMatches(saved, command.publication_id) || !equal(saved.rules, command.rules)) return null;
                    return { publication_id: saved.publication_id, version: saved.version, status: 'published' };
                },
                validReceipt: (receipt, command) => receipt && receipt.status === 'published' && receipt.publication_id === command.publication_id && receipt.version === command.version + 1,
                label: t('publish'),
                present: data => [heading(t('review_title')), node('h4', { class: 'h6' }, t('before')),
                    source.publication_id ? node('div', {}, fact(t('current_version'), source.version), policyDescription(source.rules), ...overrideDescriptions(source.rules)) : node('p', {}, t('unconfigured')),
                    node('h4', { class: 'h6' }, t('after')), node('p', { class: 'alert alert-info' }, t('precedence')), policyDescription(data.rules), ...overrideDescriptions(data.rules),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, data.reason),
                    fact(R.reference, data.publication_id), node('p', { class: 'form-text' }, R.effects)],
                returns: [[t('edit'), render], [t('refresh'), load], ...(back ? [[t('back'), leave]] : [])],
                done: receipt => {
                    if (start() === null) return;
                    draft = published = null; choices.clear();
                    s.root.replaceChildren(s.status, node('p', {}, R.original.replace('{version}', receipt.version)),
                        fact(R.reference, receipt.publication_id), recovery(R.current, load),
                        recovery(R.find_receipt, () => publicationReceipt(receipt.publication_id)),
                        ...(back ? [action('back', 'arrow-left', leave)] : []));
                    s.announce(t('published')); s.status.focus({ preventScroll: true });
                },
            });
        }
        s.begin(load);
    };
};
