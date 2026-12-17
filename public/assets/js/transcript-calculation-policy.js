/* Publication recovery keeps the original receipt separate from today's calculation policies. */
window.createTranscriptCalculationPolicies = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const options = {
        repeat_credit: [['highest_earned', L.credit_highest], ['all_eligible', L.credit_all]],
        repeat_gpa: [['all_eligible', L.gpa_all], ['highest_grade', L.gpa_highest], ['latest_eligible', L.gpa_latest]],
        transfer_gpa: [['exclude', L.transfer_exclude], ['include_eligible', L.transfer_include]],
        attempt_order: [['academic_period', L.order_period], ['completion_date', L.order_completion]],
    };
    const keys = ['id', 'code', 'label', 'active', 'levels', ...Object.keys(options)];
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, length = 2000) => typeof value === 'string' && [...value].length <= length;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2000;
    const trim = value => value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '');
    const definition = profiles => Array.isArray(profiles) && profiles.length <= 20 && new TextEncoder().encode(JSON.stringify(profiles)).length <= 32768
        && profiles.every(p => p && Object.keys(p).length === keys.length && id(p.id) && typeof p.code === 'string' && /^[A-Z][A-Z0-9._-]{0,31}$/.test(p.code)
            && text(p.label, 120) && trim(p.label) === p.label && p.label.length > 0 && !/[\x00-\x1f\x7f]/.test(p.label)
            && typeof p.active === 'boolean' && Array.isArray(p.levels) && p.levels.length <= 20 && p.levels.every(id) && new Set(p.levels).size === p.levels.length
            && Object.keys(options).every(key => options[key].some(([value]) => value === p[key])))
        && new Set(profiles.map(p => p.id)).size === profiles.length && new Set(profiles.map(p => p.code)).size === profiles.length;
    const same = (first, second) => first.length === second.length && first.every((p, n) => keys.every(key => key === 'levels'
        ? p.levels.length === second[n].levels.length && p.levels.every((value, i) => value === second[n].levels[i]) : p[key] === second[n][key]));
    const publication = data => data && id(data.publication_id) && integer(data.version) && data.version > 0
        && definition(data.definition);
    const level = row => row && id(row.id) && typeof row.active === 'boolean' && text(row.code) && text(row.title);
    const editor = data => data && integer(data.version) && (data.version === 0 ? data.publication_id === null && data.definition?.length === 0 : id(data.publication_id))
        && definition(data.definition) && Array.isArray(data.level_labels) && data.level_labels.length <= 400
        && data.level_labels.every(row => level(row) || row && id(row.id) && row.active === false && Object.keys(row).length === 2)
        && new Set(data.level_labels.map(row => row.id)).size === data.level_labels.length
        && data.definition.every(p => p.levels.every(value => data.level_labels.some(row => row.id === value)));
    const title = value => node('h3', { class: 'h5 text-break', tabindex: '-1' }, value);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const field = (name, label, control) => { control.id = name; return node('div', { class: 'mb-3' }, node('label', { for: name, class: 'form-label' }, label), control); };
    let session = null;
    function open() {
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, models = null, reason = '', accepted = null;
        const labels = new Map();
        session = window.createRegistrationChangeSession({ node, request, task, open: () => openDrawer(L.title, 'REGISTRAR'),
            clear: () => { source = models = accepted = null; reason = ''; labels.clear(); },
            labels: { ...common, refresh: L.retry_review, loading: L.loading, read_failed: L.review_failed, fresh: L.rejected,
                pending: L.pending, saved: L.published, return: L.show_receipt, return_failed: L.current_failed },
        }, L.title);
        const s = session, base = '/sis/transcript-calculations/';
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const levelLabel = value => {
            const row = labels.get(value);
            return row?.code ? `${row.code} · ${row.title}` : `${row ? L.unknown_level : L.level_reference} · ${value}`;
        };
        const labelFor = (key, value) => options[key].find(row => row[0] === value)?.[1] || L.choose;
        const describe = profiles => node('div', {}, ...profiles.map(p => node('section', { class: 'record-section text-break' },
            node('h4', { class: 'h6' }, `${p.code} · ${p.label}`), node('p', {}, Object.keys(options).map(key => labelFor(key, p[key])).join(' · ')),
            node('p', { class: 'form-text' }, p.levels.length ? `${L.levels}: ${p.levels.map(levelLabel).join(', ')}` : L.all_levels), node('p', {}, p.active ? L.active : L.inactive))),
        ...(!profiles.length ? [node('p', {}, L.empty)] : []));
        const model = p => ({ ...structuredClone(p), lookup: { raw: '', query: '', rows: [], cursor: null, seen: [], failed: null, serial: 0 } });
        const readDraft = () => models.map(p => Object.fromEntries(keys.map(key => [key, ['code', 'label'].includes(key) ? trim(p[key])
            : key === 'levels' ? [...p.levels].sort() : p[key]])));
        async function load(keep = true) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = action(turn, L.retry_read, () => load(keep)); retry.disabled = true;
            s.root.replaceChildren(s.status, actions(retry, ...(accepted ? [action(turn, L.show_receipt, receipt)] : []))); s.announce(L.loading);
            try {
                const result = await request(base + 'editor/');
                if (!s.current(turn)) return;
                if (!editor(result) || accepted && (result.version < accepted.receipt.version || result.version === accepted.receipt.version
                    && (result.publication_id !== accepted.receipt.publication_id || !same(result.definition, accepted.definition)))) { s.deny(); return; }
                source = result; result.level_labels.forEach(row => labels.set(row.id, row));
                if (!keep || models === null) { models = result.definition.map(model); reason = ''; }
                edit(keep ? L.reloaded : '');
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else { s.announce(L.read_failed, true); s.status.scrollIntoView({ block: 'nearest' }); }
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '') {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const heading = title(L.title), profiles = node('div');
            s.root.replaceChildren(s.status, heading, node('p', {}, L.intro), node('p', { class: 'alert alert-info' }, L.setup_notice),
                accepted ? node('p', { role: 'status', class: 'alert alert-success text-break' }, L.original.replace('{version}', accepted.receipt.version)) : null,
                node('p', { class: 'form-text' }, `${L.version}: ${source.version}`));
            s.announce(message);
            const form = node('form'), reasonField = node('textarea', { class: 'form-control', required: true, maxlength: '10000', rows: '4' }); reasonField.value = reason;
            reasonField.addEventListener('input', () => { if (s.current(turn)) { reason = reasonField.value; reasonField.setCustomValidity(''); } });
            const add = action(turn, L.add, addProfile);
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
            const local = node('section', { 'aria-label': L.identity_status });
            let adding = false;
            async function addProfile() {
                if (!s.current(turn) || adding) return;
                if (models.length >= 20) { s.announce(L.maximum, true); return; }
                adding = true; local.replaceChildren();
                try {
                    const result = await request(base + 'profile-id/');
                    if (!s.current(turn)) return;
                    if (!result || !id(result.id) || models.some(p => p.id === result.id)) { s.deny(); return; }
                    const p = model({ id: result.id, code: '', label: '', active: true, levels: [], ...Object.fromEntries(Object.keys(options).map(key => [key, ''])) });
                    models.push(p); const card = profile(p, turn, remove => { remove.remove(); models.splice(models.indexOf(p), 1); add.focus(); }); profiles.append(card); card.querySelector('input').focus();
                } catch (error) {
                    if (!s.current(turn)) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { local.replaceChildren(action(turn, L.retry_id, addProfile)); s.announce(L.id_failed, true); }
                } finally { if (s.current(turn)) adding = false; }
            }
            for (const p of models) profiles.append(profile(p, turn, remove => { remove.remove(); models.splice(models.indexOf(p), 1); add.focus(); }));
            form.append(node('fieldset', {}, node('legend', { class: 'visually-hidden' }, L.title), profiles, add, local,
                field('transcript-calculation-reason', L.reason, reasonField)), actions(submit, action(turn, L.reload, () => load(true)), action(turn, L.replace, () => load(false)),
                    action(turn, L.find_receipt, finder), ...(accepted ? [action(turn, L.show_receipt, receipt)] : [])));
            form.addEventListener('submit', event => {
                event.preventDefault(); if (!s.current(turn) || !form.reportValidity()) return;
                if (trim(reason) === '') { reasonField.setCustomValidity(L.reason_required); reasonField.reportValidity(); return; }
                const draft = readDraft(), codes = new Set();
                for (const p of draft) {
                    if (codes.has(p.code)) {
                        const input = form.querySelector(`#${CSS.escape(p.id + '-code')}`); input.setCustomValidity(L.duplicate_code); input.reportValidity(); return;
                    }
                    codes.add(p.code);
                }
                if (!definition(draft)) { s.announce(L.invalid_profiles, true); return; }
                task(() => { if (s.current(turn)) return review(draft, reason, structuredClone(source)); }, submit);
            });
            s.root.append(form); heading.focus();
        }
        function profile(p, turn, remove) {
            const card = node('section', { class: 'record-section', 'aria-label': L.profile });
            const active = () => s.current(turn) && card.isConnected && models.includes(p);
            const code = node('input', { class: 'form-control', required: true, maxlength: '32', pattern: '[A-Z][A-Z0-9._\\-]{0,31}', value: p.code,
                readonly: source.definition.some(item => item.id === p.id) });
            const name = node('input', { class: 'form-control', required: true, maxlength: '120', value: p.label });
            const enabled = node('input', { type: 'checkbox', class: 'form-check-input', checked: p.active });
            for (const [control, key, value] of [[code, 'code', () => code.value], [name, 'label', () => name.value], [enabled, 'active', () => enabled.checked]]) {
                control.addEventListener('input', () => { if (active()) { p[key] = value(); code.setCustomValidity(''); } });
                control.addEventListener('change', () => { if (active()) p[key] = value(); });
            }
            card.append(node('h3', { class: 'h5' }, L.profile), field(`${p.id}-code`, L.code, code), field(`${p.id}-label`, L.label, name), field(`${p.id}-active`, L.active, enabled));
            for (const key of Object.keys(options)) {
                const select = node('select', { class: 'form-select', required: true }, node('option', { value: '' }, L.choose), ...options[key].map(([value, label]) => node('option', { value }, label)));
                select.value = p[key]; select.addEventListener('change', () => { if (active()) p[key] = select.value; });
                card.append(field(`${p.id}-${key}`, L[{ repeat_credit: 'credit', repeat_gpa: 'gpa', transfer_gpa: 'transfer', attempt_order: 'order' }[key]], select));
            }
            const lookup = p.lookup, selected = node('div', { role: 'group', 'aria-label': L.level_selected }), results = node('div'), info = node('p', { role: 'status', tabindex: '-1', class: 'form-text text-break' });
            const search = node('input', { type: 'search', class: 'form-control', maxlength: '80', value: lookup.raw });
            const find = action(turn, L.find, () => levels(trim(search.value), null));
            const more = action(turn, L.more, () => levels(lookup.query, lookup.cursor));
            const retry = action(turn, L.retry_levels, () => lookup.failed && levels(lookup.failed.query, lookup.failed.after));
            const render = () => {
                selected.replaceChildren(...p.levels.map(value => node('div', { class: 'mb-2 text-break' }, node('span', {}, levelLabel(value)),
                    action(turn, L.remove_level, () => { if (active()) { p.levels = p.levels.filter(item => item !== value); render(); search.focus(); } }))));
                results.replaceChildren(...lookup.rows.map(row => {
                    const checkbox = node('input', { type: 'checkbox', class: 'form-check-input', checked: p.levels.includes(row.id), disabled: !row.active && !p.levels.includes(row.id) });
                    checkbox.dataset.levelId = row.id;
                    checkbox.addEventListener('change', () => {
                        if (!active()) return;
                        if (checkbox.checked && !p.levels.includes(row.id)) {
                            if (!row.active || p.levels.length >= 20) { checkbox.checked = false; s.announce(L.level_maximum, true); return; }
                            p.levels.push(row.id);
                        } else if (!checkbox.checked) p.levels = p.levels.filter(value => value !== row.id);
                        render(); card.querySelector(`[data-level-id="${CSS.escape(row.id)}"]`)?.focus();
                    });
                    return node('div', { class: 'form-check text-break' }, node('label', { class: 'form-check-label' }, checkbox,
                        `${levelLabel(row.id)}${row.active ? '' : ' · ' + L.inactive}`));
                }));
                more.hidden = !lookup.cursor || lookup.rows.length >= 200; more.disabled = trim(search.value) !== lookup.query;
                retry.hidden = lookup.failed === null;
                info.textContent = lookup.rows.length >= 200 && lookup.cursor ? L.levels_limit : L.levels_help;
            };
            async function levels(query, after) {
                if (!active()) return;
                if (after && (lookup.seen.length >= 50 || lookup.rows.length >= 200)) { s.announce(L.page_limit, true); return; }
                const ticket = ++lookup.serial, previous = after ? [...lookup.seen] : [];
                lookup.failed = { query, after }; retry.hidden = true; more.disabled = true; info.textContent = L.levels_loading;
                try {
                    const page = await request(base + `levels/?search=${encodeURIComponent(query)}${after ? '&after=' + encodeURIComponent(after) : ''}`);
                    if (!active() || ticket !== lookup.serial) return;
                    if (!page || page.search !== query || page.after !== after || !Array.isArray(page.items)
                        || page.items.length > 20 || !page.items.every((row, n, rows) => level(row)
                        && (after === null || row.id > after) && (n === 0 || row.id > rows[n - 1].id))
                        || !(page.next_after === null || id(page.next_after) && page.items.length > 0 && page.next_after === page.items.at(-1).id
                            && page.next_after !== after && !previous.includes(page.next_after))
                        || after && page.items.some(row => lookup.rows.some(old => old.id === row.id))) { s.deny(); return; }
                    lookup.rows = after ? [...lookup.rows, ...page.items].slice(0, 200) : page.items;
                    lookup.query = query; lookup.cursor = page.next_after; lookup.seen = [...previous, after]; lookup.failed = null;
                    page.items.forEach(row => labels.set(row.id, row)); render(); s.announce(''); if (after) info.focus();
                } catch (error) {
                    if (!active() || ticket !== lookup.serial) return;
                    if ([401, 403, 404].includes(error.status)) s.deny();
                    else { retry.hidden = false; info.textContent = L.levels_failed; s.announce(L.levels_failed, true); s.status.scrollIntoView({ block: 'nearest' }); }
                }
            }
            search.addEventListener('input', () => { if (active()) { lookup.raw = search.value; lookup.serial++; more.disabled = trim(search.value) !== lookup.query; } });
            search.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); if (active()) task(() => levels(trim(search.value), null), find); } });
            card.append(node('fieldset', {}, node('legend', { class: 'h5' }, L.levels), node('p', { class: 'form-text' }, L.levels_help), selected,
                field(`${p.id}-search`, L.level_search, search), actions(find, more, retry), info, results), action(turn, L.remove, () => { if (active()) { lookup.serial++; remove(card); } }));
            render(); return card;
        }
        function review(draft, rawReason, originalSource) {
            const input = { version: originalSource.version, definition: draft, reason: trim(rawReason) };
            return s.review({
                read: () => request(base + 'review/', 'POST', structuredClone(input)),
                valid: plan => plan && plan.version === input.version && definition(plan.before) && same(plan.before, originalSource.definition)
                    && definition(plan.definition) && same(plan.definition, input.definition) && plan.reason === input.reason && id(plan.operation_id)
                    && typeof plan.revision === 'string' && /^[a-f0-9]{64}$/.test(plan.revision) && text(plan.review_token, 8192) && plan.review_token.length > 0,
                present: plan => [title(L.review), node('h3', { class: 'h5' }, L.before), describe(plan.before), node('h3', { class: 'h5' }, L.after), describe(plan.definition),
                    node('p', { class: 'text-break' }, L.reference + ' ', node('code', {}, plan.operation_id)),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, plan.reason), node('p', { class: 'form-text' }, L.setup_notice)],
                command: plan => Object.fromEntries(['operation_id', 'version', 'definition', 'reason', 'revision', 'review_token'].map(key => [key, plan[key]])),
                label: L.confirm, consent: L.consent, returns: [[L.reload, () => load(true)]],
                submit: original => request(base + 'confirm/', 'POST', original),
                checkReceipt: async original => {
                    const saved = await fetchReceipt(original.operation_id);
                    if (!same(saved.definition, original.definition)) throw Object.assign(new Error(), { status: 403 });
                    return saved;
                },
                checkLabel: L.check_receipt, checkFailed: L.receipt_unconfirmed,
                validReceipt: (result, original) => result && result.publication_id === original.operation_id && result.version === original.version + 1,
                done: result => {
                    accepted = { receipt: structuredClone(result), definition: structuredClone(draft) };
                    models = source = null; reason = '';
                    return result.current ? savedPublication(result, () => load(false)) : load(false);
                },
            });
        }
        async function fetchReceipt(reference) {
            const result = await request(base + 'receipt/', 'POST', { publication_id: reference });
            if (!publication(result) || result.publication_id !== reference || typeof result.recorded_at !== 'string'
                || !Number.isFinite(Date.parse(result.recorded_at)) || !publication(result.current)
                || result.current.version < result.version
                || (result.current.version === result.version
                    ? result.current.publication_id !== reference || !same(result.definition, result.current.definition)
                    : result.current.publication_id === reference)) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return result;
        }
        function finder() {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const input = node('input', { class: 'form-control', required: true, maxlength: '26',
                pattern: '[0-7][0-9A-HJKMNP-TV-Z]{25}', autocomplete: 'off', spellcheck: 'false' });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.check_receipt);
            const form = node('form', {}, field('calculation-publication-reference', L.reference, input), actions(submit,
                action(turn, L.back_draft, () => edit())));
            s.root.replaceChildren(s.status, title(L.find_receipt), form);
            s.announce(''); input.focus();
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!s.current(turn) || submit.disabled || !form.reportValidity() || !id(input.value)) return;
                const reference = input.value;
                submit.disabled = true; input.readOnly = true; s.announce(L.loading);
                void task(async () => {
                    try {
                        const result = await fetchReceipt(reference);
                        if (s.current(turn)) savedPublication(result, () => edit());
                    } catch (error) {
                        if (!s.current(turn)) return;
                        if ([401, 403].includes(error.status)) s.deny();
                        else { s.announce(L.receipt_unconfirmed, true); input.focus(); }
                    } finally {
                        if (s.current(turn)) { submit.disabled = false; input.readOnly = false; }
                    }
                });
            });
        }
        function savedPublication(result, back) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const heading = title(L.saved_publication);
            s.root.replaceChildren(s.status, heading, node('p', { class: 'text-break' }, L.reference + ' ',
                node('code', {}, result.publication_id)), node('p', {}, result.recorded_at),
                title(L.original_profiles.replace('{version}', result.version)), describe(result.definition),
                title(L.current_profiles.replace('{version}', result.current.version)), describe(result.current.definition),
                actions(action(turn, L.back_draft, back)));
            s.announce(''); heading.focus();
        }
        function receipt() {
            const turn = s.next(); if (turn === null || !s.live() || !accepted) return;
            const heading = title(L.published);
            s.root.replaceChildren(s.status, heading, node('p', { class: 'text-break' }, L.original.replace('{version}', accepted.receipt.version)),
                node('p', { class: 'text-break' }, `${L.reference}: ${accepted.receipt.publication_id}`), actions(action(turn, L.read_current, () => load(false)))); s.announce(''); heading.focus();
        }
        s.begin(() => load(false));
    }
    return { open };
};
