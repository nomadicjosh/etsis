/* Policy drafts remain private; an uncertain publication retains its original reviewed command. */
window.createGraduatePolicyEditor = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, labels: L } = ui;
    const labels = JSON.parse(document.getElementById('graduate-policy-editor-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value, max) => Number.isSafeInteger(value) && value >= 0 && value <= max;
    const text = value => typeof value === 'string' && value.trim() !== '' && [...value].length <= 2000;
    const active = value => value === true || value === 1 || value === '1';
    const level = row => row && id(row.id) && text(row.code) && text(row.title) && [true, false, 0, 1, '0', '1'].includes(row.active);
    const keys = ['enabled', 'undergraduate_level_id', 'graduate_level_id', 'minimum_gpa_milli', 'minimum_graduate_grade_milli'];
    const rules = data => data && Object.keys(data).length === keys.length && keys.every(key => Object.hasOwn(data, key))
        && typeof data.enabled === 'boolean' && [data.undergraduate_level_id, data.graduate_level_id].every(value => value === null || id(value))
        && (!data.enabled || data.undergraduate_level_id !== null && data.graduate_level_id !== null)
        && (data.undergraduate_level_id === null || data.undergraduate_level_id !== data.graduate_level_id)
        && integer(data.minimum_gpa_milli, 10000) && (data.minimum_graduate_grade_milli === null || integer(data.minimum_graduate_grade_milli, 10000));
    const same = (a, b) => keys.every(key => a[key] === b[key]);
    const validSource = data => {
        if (!data || !id(data.policy_reference) || !integer(data.version, 2000) || !rules(data.rules)
            || (data.version === 0 ? data.publication_id !== null : !id(data.publication_id)) || !Array.isArray(data.levels)) return false;
        const selected = new Set([data.rules.undergraduate_level_id, data.rules.graduate_level_id].filter(Boolean));
        return data.levels.length === selected.size && data.levels.every(row => level(row) && selected.has(row.id))
            && new Set(data.levels.map(row => row.id)).size === selected.size;
    };
    const trimReason = value => value.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, '');
    const reasonValid = value => trimReason(value) !== '' && [...value].length <= 1000 && !/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
    const parse = value => {
        if (value === '') return null;
        if (!/^(?:\d+|\d*\.\d{1,3})$/.test(value)) return NaN;
        const [whole, fraction = ''] = value.split('.');
        return Number(whole || '0') * 1000 + Number(fraction.padEnd(3, '0'));
    };
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    const heading = title => node('h3', { class: 'h5 text-break' }, title);
    let session = null;
    function open(back = null, restore = null) {
        if (session && !session.beforeLeave()) return;
        session?.dispose();
        let source = restore?.source || null, draft = restore?.draft || null, names = new Map(restore?.names || []), compareNeeded = false;
        let choiceSerial = 0;
        session = window.createRegistrationChangeSession({ node, request, task: run => task(run),
            open: () => openDrawer(L.policy, L.eyebrow),
            clear: () => { source = draft = null; names.clear(); choiceSerial++; },
            onDenied: () => { session.root.append(node('p', {}, L.denied)); },
        }, L.policy);
        const s = session, base = '/sis/graduate-registration-policy/';
        const button = (turn, title, run, primary = false) => s.button(title, () => { if (s.current(turn)) return run(); }, primary);
        const leave = () => { if (s.beforeLeave()) { s.dispose(); back?.(); } };
        const proposed = () => ({ enabled: draft.enabled, undergraduate_level_id: draft.undergraduate || null,
            graduate_level_id: draft.graduate || null, minimum_gpa_milli: parse(draft.gpa), minimum_graduate_grade_milli: parse(draft.grade) });
        const from = data => ({ enabled: data.rules.enabled, undergraduate: data.rules.undergraduate_level_id || '',
            graduate: data.rules.graduate_level_id || '', gpa: (data.rules.minimum_gpa_milli / 1000).toFixed(3),
            grade: data.rules.minimum_graduate_grade_milli === null ? '' : (data.rules.minimum_graduate_grade_milli / 1000).toFixed(3), reason: '', search: '' });
        function summary(value, rows, title) {
            const map = new Map(rows.map(row => [row.id, `${row.code} — ${row.title}`]));
            const entries = [[L.enabled, value.enabled ? L.active : L.disabled], [L.undergraduate, map.get(value.undergraduate_level_id) || value.undergraduate_level_id || L.choose],
                [L.graduate, map.get(value.graduate_level_id) || value.graduate_level_id || L.choose], [L.gpa, (value.minimum_gpa_milli / 1000).toFixed(3)],
                [L.grade, value.minimum_graduate_grade_milli === null ? L.none : (value.minimum_graduate_grade_milli / 1000).toFixed(3)]];
            return node('section', { class: 'border rounded p-3 my-3 text-break', 'aria-label': title }, heading(title),
                node('dl', { class: 'record-summary' }, ...entries.map(([key, value]) => node('div', {}, node('dt', {}, key), node('dd', {}, value)))));
        }
        async function receipt(publication, current, command = null) {
            try {
                const result = await request(base + 'receipt/', 'POST', { publication_id: publication });
                if (!current()) return;
                const saved = result?.receipt;
                if (saved === null) throw new Error(labels.receipt_missing);
                if (saved?.status !== 'published' || saved.publication_id !== publication || !rules(saved.rules)
                    || !integer(saved.version, 2000) || saved.version < 1
                    || !saved.current || !id(saved.current.publication_id) || !rules(saved.current.rules)
                    || !integer(saved.current.version, 2000) || saved.current.version < saved.version
                    || (saved.current.version === saved.version
                        ? saved.current.publication_id !== publication || !same(saved.current.rules, saved.rules)
                        : saved.current.publication_id === publication)
                    || (command && (saved.version !== command.version + 1 || !same(command.rules, saved.rules)))) {
                    s.deny(); return;
                }
                return saved;
            } catch (error) {
                if (current() && [401, 403, 404].includes(error.status)) s.deny();
                throw error;
            }
        }
        function showReceipt(saved) {
            const turn = s.next();
            if (!saved || turn === null || !s.current(turn)) return;
            choiceSerial++;
            const title = node('h3', { class: 'h5', tabindex: '-1' }, labels.receipt_title);
            s.root.replaceChildren(s.status, title, node('p', { class: 'text-break' }, saved.publication_id),
                node('p', {}, labels.receipt_history), summary(saved.rules, [], L.policy),
                summary(saved.current.rules, [...names.values()], T('Current institutional policy') + ' · ' + saved.current.version),
                button(turn, labels.receipt_back, () => edit()));
            s.announce(''); title.focus();
        }
        function draftSummary() {
            return node('section', { class: 'border rounded p-3 my-3 text-break', 'aria-label': T('Your unfinished policy') }, heading(T('Your unfinished policy')),
                node('p', {}, `${L.enabled}: ${draft.enabled ? L.active : L.disabled}`),
                node('p', {}, `${L.undergraduate}: ${names.get(draft.undergraduate)?.code || L.choose} — ${names.get(draft.undergraduate)?.title || ''}`),
                node('p', {}, `${L.graduate}: ${names.get(draft.graduate)?.code || L.choose} — ${names.get(draft.graduate)?.title || ''}`),
                node('p', {}, `${L.gpa}: ${draft.gpa}`), node('p', {}, `${L.grade}: ${draft.grade || L.none}`), node('p', { class: 'text-break' }, draft.reason));
        }
        async function read(compare = false, acknowledgement = null) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = button(turn, T('Retry current policy read'), () => read(compare, acknowledgement)); retry.disabled = true;
            s.root.replaceChildren(s.status, ...(acknowledgement ? [node('p', { role: 'status' }, L.published),
                node('p', { class: 'text-break' }, T('Acknowledged publication: {reference}', { reference: acknowledgement.publication_id }))] : []),
                actions(retry, ...(draft ? [button(turn, T('Return to policy draft'), () => edit())] : []), ...(back ? [button(turn, L.back, leave)] : [])));
            s.announce(T('Reading current graduate-course policy…'));
            try {
                const result = await request(base);
                if (!s.current(turn)) return;
                if (!validSource(result) || source && result.policy_reference !== source.policy_reference) { s.deny(); return; }
                if (acknowledgement) {
                    source = result; draft = from(result); names = new Map(result.levels.map(row => [row.id, row]));
                    s.root.append(summary(result.rules, result.levels, T('Current institutional policy')),
                        node('p', {}, result.publication_id === acknowledgement.publication_id ? T('The current policy is this acknowledged publication.')
                            : T('The current policy has changed since this publication was accepted. The acknowledgement remains the original result.')),
                        button(turn, T('Start another policy draft'), () => edit())); s.announce('');
                } else if (compare && draft) {
                    if (source.version === result.version && source.publication_id === result.publication_id && same(source.rules, result.rules)) {
                        source = result; for (const row of result.levels) names.set(row.id, row); compareNeeded = false; edit(T('Current policy checked; your draft is unchanged.'));
                    } else comparison(result);
                } else { source = result; draft = from(result); names = new Map(result.levels.map(row => [row.id, row])); edit(); }
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny(); else s.announce(T('Current policy could not be read. Retry this read; your draft and any publication acknowledgement are retained.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function comparison(current) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            compareNeeded = true;
            s.root.replaceChildren(s.status, summary(current.rules, current.levels, T('Current institutional policy')), draftSummary(),
                node('p', {}, T('Compare the current policy with your draft before adopting its version. This does not publish your draft.')),
                actions(button(turn, T('Use current source and keep my policy draft'), () => {
                    source = current; for (const row of current.levels) names.set(row.id, row); compareNeeded = false; edit(T('Current source adopted. Review the complete draft before publishing.'));
                }), button(turn, T('Return to policy draft'), () => edit()), button(turn, T('Compare current policy'), () => read(true))));
            s.announce(T('The institutional policy changed. Your original draft is retained.'), true);
        }
        function edit(message = '') {
            const turn = s.next(); if (turn === null || !s.live() || !source || !draft) return;
            choiceSerial++;
            const form = node('form', { class: 'record-form' }), fields = node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h5' }, L.policy));
            const controls = {}, choiceStatus = node('p', { role: 'status', 'aria-live': 'polite', class: 'form-text text-break' });
            const field = (key, label, control, help = null) => {
                control.id = `graduate-policy-${key}`; controls[key] = control;
                if (help) control.setAttribute('aria-describedby', `${control.id}-help`);
                fields.append(node('div', { class: 'mb-3' }, node('label', { for: control.id, class: 'form-label' }, label), control,
                    ...(help ? [node('p', { id: `${control.id}-help`, class: 'form-text' }, help)] : []))); return control;
            };
            const enabled = field('enabled', L.enabled, node('input', { type: 'checkbox', class: 'form-check-input', checked: draft.enabled }));
            const search = field('search', L.level_search, node('input', { type: 'search', class: 'form-control', maxLength: 80, value: draft.search }));
            let cursor = null, loaded = new Map(), loading = false, query = null;
            const find = button(turn, L.find, () => choices(true)), more = button(turn, L.more, () => choices(false)); more.hidden = true;
            fields.append(actions(find, more), choiceStatus);
            const undergraduate = field('undergraduate', L.undergraduate, node('select', { class: 'form-select' }), L.levels_help);
            const graduate = field('graduate', L.graduate, node('select', { class: 'form-select' }));
            const drawLevels = () => {
                const selected = [draft.undergraduate, draft.graduate];
                const available = new Map([...names].filter(([key]) => selected.includes(key)));
                for (const [key, row] of loaded) available.set(key, row);
                for (const [key, control] of [['undergraduate', undergraduate], ['graduate', graduate]]) {
                    control.replaceChildren(node('option', { value: '' }, L.choose), ...[...available.values()].map(row =>
                        node('option', { value: row.id, disabled: !active(row.active) && ![source.rules.undergraduate_level_id, source.rules.graduate_level_id].includes(row.id) },
                            `${row.code} — ${row.title}${active(row.active) ? '' : T(' (retired)')}`)));
                    control.value = draft[key];
                }
            };
            drawLevels();
            field('gpa', L.gpa, node('input', { type: 'text', inputmode: 'decimal', class: 'form-control', required: true, maxLength: 40, value: draft.gpa }), L.gpa_help);
            field('grade', L.grade, node('input', { type: 'text', inputmode: 'decimal', class: 'form-control', maxLength: 40, value: draft.grade }), L.grade_help);
            field('reason', L.reason, node('textarea', { class: 'form-control', rows: 3, required: true, maxLength: 1000, value: draft.reason }));
            for (const [key, control] of Object.entries(controls)) control.addEventListener(key === 'enabled' || ['undergraduate', 'graduate'].includes(key) ? 'change' : 'input', () => {
                if (!s.current(turn) || !control.isConnected || !draft) return;
                draft[key] = key === 'enabled' ? control.checked : control.value;
                if (key === 'search') { choiceSerial++; loading = false; cursor = null; more.hidden = true; find.disabled = false;
                    choiceStatus.textContent = T('Search changed. Find levels to start a new result page.'); }
            });
            async function choices(reset) {
                if (!s.current(turn) || loading || !reset && (!cursor || draft.search !== query)) return;
                if ([...draft.search].length > 80) { choiceStatus.textContent = T('Use at most eighty search characters.'); return; }
                const serial = ++choiceSerial, raw = draft.search, after = reset ? null : cursor;
                loading = true; find.disabled = more.disabled = true; choiceStatus.textContent = T('Reading academic levels…');
                try {
                    const page = await request(`${base}levels/`, 'POST', { search: raw.trim(), ...(after ? { after } : {}) });
                    if (!s.current(turn) || serial !== choiceSerial || raw !== draft.search) return;
                    if (!page || page.search !== raw.trim() || page.after !== after || !Array.isArray(page.items)
                        || page.items.length > 20 || !page.items.every((row, index, rows) => level(row)
                        && (!after || row.id > after) && (index === 0 || row.id > rows[index - 1].id))
                        || !(page.next_after === null || page.items.length === 20 && page.next_after === page.items[19].id)) {
                        s.deny(); return;
                    }
                    if (reset) loaded.clear();
                    if (loaded.size + page.items.length > 200) { cursor = null; more.hidden = true; choiceStatus.textContent = T('Two hundred levels are loaded. Refine the search to continue.'); return; }
                    for (const row of page.items) { loaded.set(row.id, row); names.set(row.id, row); }
                    for (const key of [...names.keys()]) if (!loaded.has(key) && ![draft.undergraduate, draft.graduate].includes(key)
                        && ![source.rules.undergraduate_level_id, source.rules.graduate_level_id].includes(key)) names.delete(key);
                    query = raw; cursor = page.next_after; more.hidden = !cursor; drawLevels();
                    choiceStatus.textContent = page.items.length ? T('Academic levels loaded. Your policy selections are retained.') : T('No academic levels match. Your policy selections are retained.');
                } catch (error) {
                    if (!s.current(turn) || serial !== choiceSerial) return;
                    if ([401, 403, 404].includes(error.status)) s.deny(); else choiceStatus.textContent = T('Academic levels could not be read. Retry the same search or page; your draft is retained.');
                } finally { if (s.current(turn) && serial === choiceSerial) { loading = false; find.disabled = more.disabled = false; } }
            }
            const review = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
            form.append(fields, actions(review, button(turn, T('Compare current policy'), () => read(true)), ...(back ? [button(turn, L.back, leave)] : [])));
            if (ui.historyChecks && ui.can && ['sis:history:verify', 'sis:audit:read', 'sis:registration:manage', 'sis:registration:graduate-policy:publish'].every(ui.can)) {
                form.lastChild.append(button(turn, L.check_policy, () => {
                    const snapshot = { source: structuredClone(source), draft: structuredClone(draft), names: [...names] };
                    s.dispose(); let retained = snapshot, panel;
                    const observer = new MutationObserver(() => { if (!panel?.isConnected || !window.privateWorkflowActive(panel)) { retained = null; observer.disconnect(); } });
                    panel = ui.historyChecks().open('gradpolicy', snapshot.source.policy_reference, () => {
                        if (!retained || !panel?.isConnected || !window.privateWorkflowActive(panel)) return;
                        const copy = retained; retained = null; observer.disconnect(); open(back, copy);
                    });
                    observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden', 'inert'] });
                }));
            }
            form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn)) task(async () => {
                if (!form.reportValidity()) return;
                if (compareNeeded) { s.announce(T('Compare and adopt the current policy source before reviewing this retained draft.'), true); return; }
                const value = proposed();
                if (!rules(value) || !reasonValid(draft.reason)) { s.announce(T('Choose distinct required levels and enter GPA and grade points from 0 through 10 with at most three decimal places, plus a reason.'), true); return; }
                await reviewDraft();
            }); });
            const finder = window.privateReceiptFinder({
                node, task, labels, body: s.root, read: publication => receipt(publication, () => s.current(turn)),
                show: saved => { if (s.current(turn)) showReceipt(saved); },
            });
            s.root.replaceChildren(s.status, node('p', { class: 'form-text' }, L.help), form, finder);
            s.announce(message);
            if (restore) { form.querySelectorAll('button').forEach(control => { if (control.textContent === L.check_policy) control.focus({ preventScroll: true }); }); restore = null; }
            choices(true);
        }
        async function reviewDraft() {
            const value = structuredClone(proposed()), reason = draft.reason, version = source.version;
            const chosen = [value.undergraduate_level_id, value.graduate_level_id].filter(Boolean).map(key => names.get(key));
            await s.review({ label: L.publish, returns: [[L.edit, () => edit()]], refresh: () => read(true),
                read: () => request(base + 'review/', 'POST', { rules: value, version, reason }),
                checkReceipt: command => receipt(command.publication_id, s.live, command),
                checkLabel: labels.receipt_check, checkingLabel: labels.receipt_reading, checkFailed: labels.receipt_missing,
                valid: result => result && id(result.publication_id) && result.version === version && rules(result.rules) && same(result.rules, value)
                    && result.reason === trimReason(reason) && typeof result.review_token === 'string' && result.review_token.length > 0 && result.review_token.length <= 8192
                    && chosen.every(level),
                command: result => ({ publication_id: result.publication_id, version: result.version, rules: result.rules, reason: result.reason, review_token: result.review_token }),
                submit: command => request(`${base}publish/`, 'POST', command),
                validReceipt: (receipt, command) => receipt && receipt.status === 'published' && receipt.publication_id === command.publication_id && receipt.version === command.version + 1,
                present: result => [heading(L.review_title), node('p', { class: 'form-text' }, L.help), summary(result.rules, chosen, T('Proposed graduate-course policy')),
                    node('p', { class: 'text-break' }, labels.receipt_reference + ' · ', node('code', { class: 'text-body' }, result.publication_id)),
                    node('p', { class: 'form-text' }, labels.receipt_help), node('p', { class: 'text-break' }, result.reason)],
                done: receipt => { draft = null; compareNeeded = false; return read(false, receipt); },
            });
        }
        s.begin(() => read(Boolean(restore)));
    }
    return { open };
};
