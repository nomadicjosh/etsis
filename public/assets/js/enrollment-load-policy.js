/* Current policy setup and accepted publications keep separate sources and original receipts. */
window.createEnrollmentLoadPolicy = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, can } = ui;
    const labels = JSON.parse(document.getElementById('enrollment-load-policy-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const t = (key, values = {}) => labels[key].replace(/\{([a-z_]+)\}/g, (_, name) => String(values[name] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = value => typeof value === 'string' && value.length <= 2000;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const trim = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const equal = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    const definition = value => value === null || value && Array.isArray(value.bands) && value.bands.length > 0 && value.bands.length <= 12
        && value.bands.every((band, index, all) => band && typeof band.code === 'string' && /^[A-Z0-9][A-Z0-9_.\/-]{0,31}$/.test(band.code)
            && text(band.label) && band.label.length > 0 && integer(band.min_credits_milli) && band.min_credits_milli <= 1000000
            && (index === 0 ? band.min_credits_milli === 0 : band.min_credits_milli > all[index - 1].min_credits_milli))
        && new Set(value.bands.map(band => band.code)).size === value.bands.length;
    const state = value => value && integer(value.position) && definition(value.definition)
        && (value.position === 0 ? value.operation_id === null && value.definition === null : id(value.operation_id));
    const sameState = (a, b) => a && b && a.position === b.position && a.operation_id === b.operation_id && equal(a.definition, b.definition);
    const scope = (value, program) => program === null ? value === null : value && value.id === program && text(value.code) && text(value.title);
    const receiptMatches = (data, program, operation) => data && data.program_id === program
        && data.operation_id === operation && integer(data.version) && data.version > 0
        && definition(data.definition) && text(data.published_at) && Number.isFinite(Date.parse(data.published_at))
        && state(data.current) && data.current.position >= data.version
        && (data.current.position === data.version
            ? data.current.operation_id === operation && equal(data.current.definition, data.definition)
            : data.current.operation_id !== operation);
    const bands = value => node('p', { class: 'text-break' }, value === null ? t('no_bands') : value.bands.map((band, index, all) =>
        t(all[index + 1] ? 'bounded_band' : 'last_band', { label: band.label, min: band.min_credits_milli / 1000, max: all[index + 1]?.min_credits_milli / 1000 })).join('; '));
    let session = null;
    return function open(program = null) {
        if (program !== null && !id(program) || session && !session.beforeLeave()) return;
        session?.dispose();
        const drafts = new Map(), contexts = new Map(), pages = new Map(), names = new Map([[null, t('institution')]]);
        let selection = { search: '', draft: '', after: null, stack: [] };
        session = window.createRegistrationChangeSession({ node, request, task,
            open: title => openDrawer(title, t('setup')),
            clear: () => { drafts.clear(); contexts.clear(); pages.clear(); names.clear(); selection = null; },
            labels: { ...common, refresh: t('retry_review'), loading: t('review_loading'), read_failed: t('review_failed'), fresh: t('fresh'),
                pending: t('pending'), saved: t('saved'), return: t('current'), return_failed: t('return_failed') },
        }, t('title'));
        const s = session, base = '/sis/enrollment-load/policy/';
        const action = (turn, key, run, primary = false) => s.button(t(key), () => { if (s.current(turn)) return run(); }, primary);
        const heading = value => node('h3', { class: 'h5', tabindex: '-1' }, value);
        const actions = (...children) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...children);
        const field = (label, input) => node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, label), input);
        const scopeName = data => data.program ? `${data.program.code} · ${data.program.title}` : t('institution');
        const returns = program => [['institution_policy', () => edit(null)], ['programs', () => programs()],
            ...(contexts.has(program) ? [['revise', () => edit(program)]] : [])];
        async function read(path, command, valid, present, retry, back, setup = () => [], missing = null) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const again = action(turn, 'retry_read', retry);
            s.root.replaceChildren(s.status, ...setup(turn), actions(again, ...back.map(([key, run]) => action(turn, key, run))));
            s.announce(t('loading')); again.disabled = true;
            try {
                const data = await request(base + path, 'POST', structuredClone(command));
                if (!s.current(turn)) return;
                if (!valid(data)) { s.deny(); return; }
                present(data, turn);
            } catch (error) {
                if (!s.current(turn)) return;
                if (error.status === 404 && missing) missing();
                else if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(t([400, 409, 410, 422].includes(error.status) ? 'fresh' : 'read_failed'), true);
            } finally { if (s.current(turn)) again.disabled = false; }
        }
        function load(program) {
            return read('view/', { program_id: program }, data => data && data.program_id === program && scope(data.program, program)
                && state(data.state) && state(data.global) && (program !== null || sameState(data.state, data.global))
                && typeof data.revision === 'string' && /^[a-f0-9]{64}$/.test(data.revision), data => {
                    contexts.set(program, data); names.set(program, scopeName(data));
                    if (!drafts.has(program)) drafts.set(program, { enabled: data.state.definition !== null, reason: '',
                        rows: (data.state.definition?.bands || data.global.definition?.bands || [{ code: '', label: '', min_credits_milli: 0 }])
                            .map(band => ({ code: band.code, label: band.label, minimum: String(band.min_credits_milli / 1000) })) });
                    edit(program);
                }, () => load(program), [['programs', () => programs()]]);
        }
        function edit(program, focus = null) {
            if (!contexts.has(program)) return load(program);
            const turn = s.next(); if (turn === null || !s.live()) return;
            const data = contexts.get(program), draft = drafts.get(program), title = heading(scopeName(data));
            const checkbox = node('input', { id: 'load-enabled', type: 'checkbox', class: 'form-check-input' }); checkbox.checked = draft.enabled;
            const reason = node('textarea', { id: 'load-reason', class: 'form-control', rows: '3', required: true, maxlength: '1000' }); reason.value = draft.reason;
            const submit = node('button', { type: 'submit', class: 'btn btn-primary mw-100 text-wrap' }, t('review'));
            const form = node('form', {}, node('p', { class: 'form-text' }, t('intro')),
                node('div', { class: 'form-check mb-3' }, checkbox, node('label', { for: checkbox.id, class: 'form-check-label' }, t(program === null ? 'enabled' : 'override'))));
            if (program !== null) form.append(node('p', {}, t('fallback')), bands(data.global.definition));
            checkbox.addEventListener('change', () => { if (s.current(turn)) { draft.enabled = checkbox.checked; edit(program, 'load-enabled'); } });
            if (draft.enabled) draft.rows.forEach((row, index) => {
                const code = node('input', { id: `load-code-${index}`, class: 'form-control', required: true, maxlength: '32', value: row.code });
                const label = node('input', { id: `load-label-${index}`, class: 'form-control', required: true, maxlength: '120', value: row.label });
                const minimum = node('input', { id: `load-min-${index}`, class: 'form-control', inputmode: 'decimal', required: true, value: row.minimum });
                for (const [input, key] of [[code, 'code'], [label, 'label'], [minimum, 'minimum']]) input.addEventListener('input', () => {
                    if (s.current(turn)) { row[key] = input.value; input.setCustomValidity(''); }
                });
                form.append(node('fieldset', { class: 'surface border rounded p-3 mb-3' }, node('legend', { class: 'h6' }, t('band', { number: index + 1 })),
                    field(t('code'), code), field(t('name'), label), field(t('minimum'), minimum), action(turn, 'remove', () => {
                        draft.rows.splice(index, 1); edit(program, 'load-enabled');
                    })));
            });
            if (draft.enabled && draft.rows.length < 12) form.append(action(turn, 'add', () => {
                draft.rows.push({ code: '', label: '', minimum: '' }); edit(program, `load-code-${draft.rows.length - 1}`);
            }));
            reason.addEventListener('input', () => { if (s.current(turn)) draft.reason = reason.value; });
            form.append(field(t('reason'), reason), actions(submit, action(turn, 'reload', () => load(program)),
                action(turn, 'find_receipt', () => findReceipt(program)),
                action(turn, 'programs', () => programs()), ...(program !== null ? [action(turn, 'institution_policy', () => edit(null))] : []),
                ...(can('sis:audit:read') ? [action(turn, 'history', () => history(program))] : [])));
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected || !form.reportValidity()) return;
                const proposed = draft.enabled ? { bands: [] } : null;
                if (draft.enabled) for (const [index, row] of draft.rows.entries()) {
                    const input = form.querySelector(`#load-min-${index}`);
                    if (!/^(?:0|[1-9]\d{0,3})(?:\.\d{1,3})?$/.test(row.minimum)) { input.setCustomValidity(t('invalid')); input.reportValidity(); return; }
                    const [whole, fraction = ''] = row.minimum.split('.');
                    proposed.bands.push({ code: row.code.toUpperCase().trim(), label: row.label.trim(), min_credits_milli: Number(whole) * 1000 + Number(fraction.padEnd(3, '0')) });
                }
                if (!definition(proposed)) { s.announce(t('invalid_bands'), true); return; }
                const input = { program_id: program, definition: proposed, revision: data.revision, reason: draft.reason };
                task(() => { if (s.current(turn)) return review(program, data, input); }, submit);
            });
            s.root.replaceChildren(s.status, title, node('p', {}, data.state.position === 0 ? t('unpublished') : t('version', { version: data.state.position })), form); s.announce('');
            if (focus) form.querySelector(`#${focus}`)?.focus({ preventScroll: true }); else title.focus({ preventScroll: true });
        }
        function review(program, source, input) {
            return s.review({
                read: () => request(base + 'review/', 'POST', structuredClone(input)),
                valid: plan => plan && plan.program_id === program && scope(plan.program, program) && id(plan.operation_id)
                    && plan.revision === input.revision && equal(plan.before, source.state.definition)
                    && equal(plan.after, input.definition) && equal(plan.definition, input.definition) && sameState(plan.fallback, source.global)
                    && plan.reason === trim(input.reason) && typeof plan.review_token === 'string' && plan.review_token.length > 0 && plan.review_token.length <= 8192,
                command: plan => Object.fromEntries(['program_id', 'operation_id', 'definition', 'revision', 'reason', 'review_token'].map(key => [key, plan[key]])),
                binding: () => ({ version: source.state.position + 1 }),
                submit: command => request(base + 'publish/', 'POST', command),
                checkLabel: t('check_receipt'),
                checkReceipt: async command => {
                    const saved = await request(base + 'receipt/', 'POST', {
                        program_id: program, operation_id: command.operation_id,
                    });
                    if (!receiptMatches(saved, program, command.operation_id) || !equal(saved.definition, command.definition)) {
                        return null;
                    }
                    return { operation_id: saved.operation_id, version: saved.version, status: 'published' };
                },
                validReceipt: (receipt, command, binding) => receipt && receipt.status === 'published'
                    && receipt.operation_id === command.operation_id && receipt.version === binding.version,
                label: t('publish'),
                present: plan => [heading(t('review_title')), node('p', {}, scopeName(plan)), node('h4', { class: 'h6' }, t('before')), bands(plan.before),
                    node('h4', { class: 'h6' }, t('after')), bands(plan.after),
                    ...(program !== null ? [node('h4', { class: 'h6' }, t('fallback')), bands(plan.fallback.definition)] : []),
                    node('p', {}, t(plan.after === null ? program === null ? 'clear' : 'inherit' : 'effect')),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, plan.reason),
                    node('p', { class: 'text-break' }, t('reference_value', { reference: plan.operation_id })),
                    node('p', { class: 'form-text' }, t('review_help'))],
                returns: [['revise', () => edit(program, 'load-reason')], ['reload', () => load(program)], ['programs', () => programs()]].map(([key, run]) => [t(key), run]),
                done: receipt => {
                    const turn = s.next(); if (turn === null || !s.live()) return;
                    drafts.delete(program); contexts.delete(program); pages.delete(program);
                    s.root.replaceChildren(s.status, node('p', {}, t('original', { version: receipt.version })),
                        node('p', { class: 'text-break' }, t('reference_value', { reference: receipt.operation_id })),
                        actions(action(turn, 'current', () => load(program)),
                        action(turn, 'find_receipt', () => publicationReceipt(program, receipt.operation_id)),
                        action(turn, 'programs', () => programs()), ...(can('sis:audit:read') ? [action(turn, 'history', () => history(program))] : [])));
                    s.announce(t('saved')); s.status.focus({ preventScroll: true });
                },
            });
        }
        function findReceipt(program, reference = '', missing = false) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const input = node('input', { id: 'load-publication-reference', class: 'form-control', autocomplete: 'off',
                required: true, maxlength: '26', value: reference });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, t('open_receipt'));
            const form = node('form', {}, field(t('reference'), input),
                actions(submit, action(turn, 'revise', () => edit(program, 'load-reason'))));
            input.addEventListener('input', () => input.setCustomValidity(''));
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || !form.isConnected) return;
                const operation = input.value.trim().toUpperCase();
                if (!id(operation)) {
                    input.setCustomValidity(t('invalid_reference'));
                    input.reportValidity();
                    return;
                }
                return publicationReceipt(program, operation);
            });
            s.root.replaceChildren(s.status, heading(t('find_receipt')), node('p', {}, names.get(program)), form);
            s.announce(missing ? t('missing_receipt') : '', missing);
            input.focus({ preventScroll: true });
        }
        function publicationReceipt(program, operation) {
            const back = [['find_receipt', () => findReceipt(program, operation)], ['revise', () => edit(program, 'load-reason')]];
            const reference = () => node('p', { class: 'text-break' }, t('reference_value', { reference: operation }));
            const savedBands = value => value === null
                ? node('p', {}, t(program === null ? 'unclassified' : 'inherited'))
                : bands(value);
            return read('receipt/', { program_id: program, operation_id: operation },
                data => receiptMatches(data, program, operation), (data, turn) => {
                const title = heading(t('receipt_title'));
                s.root.replaceChildren(s.status, title, node('p', {}, names.get(program)), reference(),
                    node('h4', { class: 'h6' }, t('original_version', { version: data.version })),
                    node('p', {}, data.published_at), savedBands(data.definition),
                    node('h4', { class: 'h6' }, t('current_version', { version: data.current.position })),
                    savedBands(data.current.definition), actions(...back.map(([key, run]) => action(turn, key, run))));
                s.announce(''); title.focus({ preventScroll: true });
            }, () => publicationReceipt(program, operation), back, () => [reference()],
            () => findReceipt(program, operation, true));
        }
        function programs(source = selection) {
            if (!s.live()) return;
            if (source.stack.length >= 50) { s.announce(t('page_limit'), true); return; }
            const snapshot = { ...source, stack: [...source.stack] }; selection = snapshot;
            let input, form;
            return read('programs/', { search: snapshot.search, after: snapshot.after }, data => data && Array.isArray(data.items) && data.items.length <= 20
                && data.items.every(item => item && id(item.id) && text(item.code) && text(item.title))
                && new Set(data.items.map(item => item.id)).size === data.items.length
                && (data.next_after === null || id(data.next_after) && data.next_after !== snapshot.after && !snapshot.stack.includes(data.next_after)), (data, turn) => {
                    const title = heading(t('programs_title')); s.root.replaceChildren(s.status, title, form); s.announce('');
                    for (const item of data.items) s.root.append(actions(s.button(`${item.code} · ${item.title}`, () => { if (s.current(turn)) return edit(item.id); })));
                    if (!data.items.length) s.root.append(node('p', {}, t('programs_empty')));
                    const navigation = actions();
                    if (snapshot.stack.length) navigation.append(action(turn, 'previous_programs', () => programs({ ...snapshot, after: snapshot.stack.at(-1), stack: snapshot.stack.slice(0, -1) })));
                    if (data.next_after) navigation.append(action(turn, 'more_programs', () => programs({ ...snapshot, after: data.next_after, stack: [...snapshot.stack, snapshot.after] })));
                    navigation.append(action(turn, 'institution_policy', () => edit(null))); s.root.append(navigation); input.focus({ preventScroll: true });
                }, () => programs(snapshot), [['institution_policy', () => edit(null)]], turn => {
                    input = node('input', { id: 'load-program-search', type: 'search', class: 'form-control', maxlength: '80', value: snapshot.draft });
                    input.addEventListener('input', () => { if (s.current(turn)) snapshot.draft = input.value; });
                    form = node('form', {}, field(t('find_program'), input), node('button', { type: 'submit', class: 'btn btn-primary' }, t('search')));
                    form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.reportValidity()) task(() => {
                        if (s.current(turn)) return programs({ search: input.value.trim(), draft: input.value, after: null, stack: [] });
                    }); }); return [form];
                });
        }
        function history(program, source = pages.get(program) || { cursor: null, stack: [] }) {
            if (!s.live()) return;
            if (source.stack.length >= 50) { s.announce(t('page_limit'), true); return; }
            const snapshot = { cursor: source.cursor, stack: [...source.stack] }; pages.set(program, snapshot);
            return read('history/', { program_id: program, cursor: snapshot.cursor }, data => data && Array.isArray(data.items) && data.items.length <= 20
                && data.items.every(item => item && integer(item.version) && item.version > 0 && definition(item.definition)
                    && text(item.published_at) && Number.isFinite(Date.parse(item.published_at)) && text(item.reason))
                && new Set(data.items.map(item => item.version)).size === data.items.length
                && (data.next_cursor === null || typeof data.next_cursor === 'string' && data.next_cursor.length > 0 && data.next_cursor.length <= 8192
                    && data.next_cursor !== snapshot.cursor && !snapshot.stack.includes(data.next_cursor)), (data, turn) => {
                    const title = heading(t('history_title')); s.root.replaceChildren(s.status, title, node('p', {}, names.get(program)), node('p', {}, t('history_help'))); s.announce('');
                    for (const item of data.items) s.root.append(node('article', { class: 'surface border rounded p-3 my-2' },
                        node('h4', { class: 'h6' }, t('version', { version: item.version })), node('p', {}, item.published_at), bands(item.definition),
                        node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, item.reason)));
                    if (!data.items.length) s.root.append(node('p', {}, t('history_empty')));
                    const navigation = actions();
                    if (snapshot.stack.length) navigation.append(action(turn, 'previous_history', () => history(program, { cursor: snapshot.stack.at(-1), stack: snapshot.stack.slice(0, -1) })));
                    if (data.next_cursor) navigation.append(action(turn, 'more_history', () => history(program, { cursor: data.next_cursor, stack: [...snapshot.stack, snapshot.cursor] })));
                    navigation.append(action(turn, 'refresh_history', () => history(program, snapshot)), action(turn, 'back', () => edit(program)), action(turn, 'programs', () => programs()));
                    s.root.append(navigation); title.focus({ preventScroll: true });
                }, () => history(program, snapshot), returns(program));
        }
        s.begin(() => load(program));
    };
};
