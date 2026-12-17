window.createSapPolicies = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = '/sis/sap-assessments/';
    let serial = 0;
    const decimal = n => n === null ? L.unbounded : (n / 1000).toFixed(3).replace(/\.?0+$/, '');
    const text = s => node('p', { class: 'mb-2 text-break' }, String(s));
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const card = (title, ...items) => node('section', { class: 'card card-body bg-white border mb-3' }, node('h3', { class: 'h6' }, title), ...items);
    function categories(c) {
        if (!c) return node('div');
        return card(L.categories, text(`${L.cohort}: ${c.cohort?.code || L.any_cohort}`),
            text(`${L.load_code}: ${c.load_code || L.any_load}`));
    }
    function applicability(c) {
        if (!c) return node('div');
        return card(L.applied_categories, ...(c.cohort_code ? [text(`${L.cohort}: ${c.cohort_code}`)] : []),
            ...(c.load ? [text(`${L.load_code}: ${c.load.label} (${c.load.code})`),
                text(`${L.load_date}: ${c.load.as_of_date}`), text(`${L.load_credits}: ${decimal(c.load.credits_milli)}`)] : []));
    }
    function visible(s) {
        const d = s?.load?.definition, bands = d?.policy.definition.bands;
        const credits = d?.sources.reduce((total, row) => total + row.credits_milli, 0);
        const classification = bands?.filter(b => b.min_credits_milli <= credits).at(-1);
        return s ? { cohort_code: s.cohort?.catalog.year_code || null,
            load: d ? { ...classification, as_of_date: d.as_of_date, credits_milli: credits } : null } : null;
    }
    const check = (form, label, checked = false) => {
        const id = `sap-policy-${++serial}`, c = node('input', { id, type: 'checkbox', class: 'form-check-input', checked });
        form.append(node('div', { class: 'form-check mb-3' }, c, node('label', { class: 'form-check-label', for: id }, label))); return c;
    };
    async function call(body, path, method = 'GET', data) {
        try { return await request(base + path, method, data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status) && body.isConnected) {
                ui.invalidate(body);
                body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
            }
            throw e;
        }
    }
    const changed = form => form.dispatchEvent(new Event('input', { bubbles: true }));
    function milli(value) {
        if (!/^\d+(\.\d{1,3})?$/.test(value)) throw new Error(L.precision);
        const [whole, fraction = ''] = value.split('.'); return Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
    }
    function progression(p) {
        if (!p.progression) return node('div');
        return card(L.progression, text(`${L.basis}: ${L[p.progression.basis]}`), text(L.base_help),
            ...p.progression.bands.map(b => card(`${L.from_credits}: ${decimal(b.from_milli)}`,
                text(`${L.minimum_gpa}: ${decimal(b.minimum_gpa_milli)}`), text(`${L.pace}: ${b.pace_numerator}/${b.pace_denominator}`))));
    }
    function assessment(d) {
        const wrap = node('div'), b = d.result.progression;
        const y = d.result.academic_years;
        if (y) wrap.append(card(L.year_review, text(`${L.program_years}: ${L[y.program_length]}`),
            text(`${L.year_stage}: ${L[y.stage]}`),
            text(y.second_year_applies ? `${L.year_minimum}: ${decimal(y.minimum_gpa_milli)}` : L.year_not_due),
            ...(y.second_year_applies ? [text(`${L.year_result}: ${y.second_year_met === null ? L.unknown : y.second_year_met ? L.met : L.not_met}`)] : [])));
        if (b) wrap.append(card(L.applied_band, text(`${L[b.basis]}: ${decimal(b.credits_milli)}`),
            text(`${L.from_credits}: ${decimal(b.from_milli)}`), text(`${L.before_credits}: ${decimal(b.until_milli)}`),
            text(`${L.minimum_gpa}: ${decimal(b.minimum_gpa_milli)}`), text(`${L.pace}: ${b.pace_numerator}/${b.pace_denominator}`)));
        if (d.selection) {
            const window = d.selection.window || d.selection.schedule.definition.entries.find(e =>
                e.from <= d.term.ends_on && (e.through === null || e.through >= d.term.ends_on) &&
                (!e.categories?.cohort || e.categories.cohort.id === d.selection.applicability?.cohort?.catalog.year_id) &&
                (!e.categories?.load_code || e.categories.load_code === visible(d.selection.applicability)?.load?.code));
            wrap.append(card(L.selected, text(`${L.checked_on}: ${d.selection.checked_on}`),
                text(`${L.from_date}: ${window.from}`), text(`${L.through_date}: ${window.through || L.unbounded}`),
                applicability(d.selection.categories || visible(d.selection.applicability))));
        }
        return wrap;
    }
    function yearPolicy(p) {
        const y = p.academic_years;
        if (!y) return node('div');
        return card(L.year_policy, text(`${L.program_years}: ${L[y.program_length]}`),
            ...(y.second_year ? [text(`${L.year_basis}: ${L[y.second_year.basis]}`),
                text(`${L.year_minimum}: ${decimal(y.second_year.minimum_gpa_milli)}`)] : []), text(L.year_help));
    }
    function yearPolicyEditor(form, d, field, select, frequency) {
        const enabled = check(form, L.enable_years, !!d?.academic_years), section = card(L.year_policy, text(L.year_help));
        form.append(section);
        const length = select(section, L.program_years, ['one_or_less', 'over_one_through_two', 'over_two']
            .map(value => ({ value, label: L[value] })), d?.academic_years?.program_length || '');
        const basis = select(section, L.year_basis, ['c_equivalent', 'graduation_consistent']
            .map(value => ({ value, label: L[value] })), d?.academic_years?.second_year?.basis || '');
        const gpa = field(section, L.year_minimum, d?.academic_years?.second_year ? decimal(d.academic_years.second_year.minimum_gpa_milli) : '', 'number');
        gpa.min = '0.001'; gpa.max = '10'; gpa.step = '0.001';
        function sync() {
            section.hidden = !enabled.checked; length.disabled = !enabled.checked; length.required = enabled.checked;
            frequency.setCustomValidity(enabled.checked && length.value === 'one_or_less' && frequency.value !== 'payment_period' ? L.year_cadence : '');
            for (const c of [basis, gpa]) { c.disabled = !enabled.checked || length.value !== 'over_two'; c.required = !c.disabled; c.parentElement.hidden = c.disabled; }
        }
        enabled.addEventListener('change', sync); length.addEventListener('change', sync); frequency.addEventListener('change', sync); sync();
        return () => ({ academic_years_enabled: enabled.checked, ...(enabled.checked ? { program_years: length.value,
            ...(length.value === 'over_two' ? { second_year_basis: basis.value, second_year_gpa_milli: milli(gpa.value) } : {}) } : {}) });
    }
    function yearReviewEditor({ form, d, voided, controls, policies, field, select }) {
        const section = card(L.year_review, text(L.year_review_help)); form.append(section);
        const stage = select(section, L.year_stage, [], ''), reference = field(section, L.year_reference, d?.measures.academic_year_review?.reference || '');
        reference.maxLength = 100;
        const confirmed = check(section, L.year_attest, voided && !!d?.measures.academic_year_review);
        stage.addEventListener('change', () => { confirmed.checked = false; });
        reference.addEventListener('input', () => { confirmed.checked = false; });
        let configured = false;
        function sync(initial = false) {
            const y = policies.get(controls.policy.value)?.definition.academic_years;
            configured = !!y; section.hidden = !configured;
            const choices = y?.program_length === 'over_two' ? ['before_second_year_end', 'second_year_end_or_later'] : ['not_applicable'];
            stage.replaceChildren(node('option', { value: '' }, L.choose), ...choices.map(value => node('option', { value }, L[value])));
            stage.value = initial ? d?.measures.academic_year_review?.stage || '' : '';
            if (!initial) { reference.value = ''; confirmed.checked = false; }
            for (const c of [stage, reference, confirmed]) { c.disabled = !configured || voided; c.required = configured && !voided; }
        }
        for (const key of ['policy', 'pursuit_id', 'term_id']) controls[key].addEventListener?.('change', () => sync());
        sync(true);
        return () => {
            if (!configured) return {};
            if (!stage.value || !reference.value || !confirmed.checked) throw new Error(L.year_required);
            return { academic_year_review_enabled: true, academic_year_stage: stage.value,
                academic_year_reference: reference.value, academic_year_confirmed: confirmed.checked };
        };
    }
    function progressionEditor(form, d, field, select) {
        const enabled = check(form, L.enable_progression, !!d?.progression), section = node('div'); form.append(section);
        section.append(text(L.progression_help));
        const basis = select(section, L.basis, ['attempted_milli', 'completed_milli'].map(value => ({ value, label: L[value] })), d?.progression?.basis || '');
        const rows = [], container = node('div'); section.append(container);
        function add(b = {}) {
            if (rows.length >= 20) return;
            const box = node('fieldset', { class: 'border rounded p-3 mb-3 bg-white', style: 'min-width: 0' });
            const title = node('legend', { class: 'float-none w-auto h6' }); box.append(title);
            const from = field(box, L.from_credits, b.from_milli === undefined ? '' : decimal(b.from_milli), 'number');
            const gpa = field(box, L.band_gpa, b.minimum_gpa_milli === undefined ? '' : decimal(b.minimum_gpa_milli), 'number');
            for (const c of [from, gpa]) { c.min = 0; c.max = c === gpa ? 10 : 10000; c.step = '0.001'; }
            from.min = '0.001';
            const numerator = field(box, L.pace_numerator, b.pace_numerator ?? '', 'number');
            const denominator = field(box, L.pace_denominator, b.pace_denominator ?? '', 'number');
            for (const c of [numerator, denominator]) { c.min = 1; c.max = 1000; c.step = 1; }
            const row = { box, title, from, gpa, numerator, denominator };
            row.remove = button(L.remove_band, () => { rows.splice(rows.indexOf(row), 1); box.remove(); sync(); changed(form); }, 'trash');
            row.remove.className = 'btn btn-outline-danger'; box.append(row.remove); rows.push(row); container.append(box); sync();
        }
        const addButton = button(L.add_band, () => { add(); changed(form); }, 'plus-circle');
        const sort = button(L.sort_bands, () => { rows.sort((a, b) => Number(a.from.value) - Number(b.from.value));
            for (const row of rows) container.append(row.box); sync(); changed(form); }, 'sort-numeric-down');
        section.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, addButton, sort));
        function sync() {
            section.hidden = !enabled.checked; basis.disabled = !enabled.checked; basis.required = enabled.checked;
            rows.forEach((r, i) => { r.title.textContent = `${L.band} ${i + 1}`; r.remove.setAttribute('aria-label', `${L.remove_band} ${i + 1}`);
                for (const c of [r.from, r.gpa, r.numerator, r.denominator]) { c.required = enabled.checked; c.disabled = !enabled.checked; } });
            addButton.disabled = rows.length >= 20;
        }
        for (const b of d?.progression?.bands || []) add(b);
        enabled.addEventListener('change', () => { if (enabled.checked && !rows.length) add(); sync(); }); sync();
        return () => {
            if (!enabled.checked) return { progression_enabled: false };
            if (!rows.length) throw new Error(L.add_band);
            return { progression_enabled: true, progression_basis: basis.value, progression_bands: rows.map(r => ({
                from_milli: milli(r.from.value), minimum_gpa_milli: milli(r.gpa.value),
                pace_numerator: Number(r.numerator.value), pace_denominator: Number(r.denominator.value),
            })) };
        };
    }
    function selection({ form, body, student, d, voided, controls, policies, select }) {
        const mode = select(form, L.selection_mode, ['manual', 'automatic', ...(d?.selection ? ['retained'] : [])]
            .map(value => ({ value, label: L[value] })), d?.selection ? 'retained' : 'manual');
        let hash = null, generation = 0;
        const note = node('div', { 'aria-live': 'polite' });
        const loadBox = card(L.recorded_load, text(L.load_help));
        const useLoad = check(loadBox, L.use_load), loadControls = node('div'); loadBox.append(loadControls);
        const load = select(loadControls, L.recorded_load, [], '');
        let loadGeneration = 0, loadNext = null;
        const loadNote = node('p', { role: 'status', class: 'small text-body-secondary' });
        const loadMore = button(L.more_loads, () => fetchLoads(loadNext), 'chevron-right');
        async function fetchLoads(after = null) {
            if (!controls.pursuit_id.value || !controls.term_id.value) throw new Error(L.choose_scope);
            const n = ++loadGeneration;
            const query = new URLSearchParams({ student_id: student, pursuit_id: controls.pursuit_id.value, term_id: controls.term_id.value });
            if (after) query.set('after', after);
            const r = await call(body, `load-choices/?${query}`);
            if (!body.isConnected || n !== loadGeneration || mode.value !== 'automatic' || !useLoad.checked) return;
            if (!ui.verifyScope(body, r, student, controls)) return;
            if (!after) load.replaceChildren(node('option', { value: '' }, L.choose));
            for (const v of r.items) load.append(node('option', { value: v.id },
                `${v.as_of_date} · ${v.classification.label} (${v.classification.code}) · ${decimal(v.credits_milli)}`));
            loadNext = r.next_after; loadMore.hidden = !loadNext; loadNote.textContent = load.options.length < 2 ? L.no_loads : L.load_help;
            hash = null; note.replaceChildren(); changed(form);
        }
        loadControls.append(button(L.load_records, () => fetchLoads(), 'arrow-clockwise'), loadMore, loadNote); loadMore.hidden = true;
        const invalidateLoad = () => { ++loadGeneration; load.replaceChildren(node('option', { value: '' }, L.choose));
            loadNext = null; loadMore.hidden = true; loadNote.textContent = ''; };
        const match = button(L.match, async () => {
            const n = ++generation; hash = null; note.replaceChildren(); changed(form);
            if (!controls.pursuit_id.value || !controls.term_id.value) throw new Error(L.choose_scope);
            const r = await call(body, 'policy-match/', 'POST', { student_id: student,
                pursuit_id: controls.pursuit_id.value, term_id: controls.term_id.value,
                ...(useLoad.checked && load.value ? { load_id: load.value } : {}) });
            if (!body.isConnected || n !== generation || mode.value !== 'automatic') return;
            if (!ui.verifyScope(body, r, student, controls, { load_id: useLoad.checked && load.value ? load.value : null })) return;
            const p = r.policy, key = `${p.id}:${p.version}`; policies.set(key, p);
            if (![...controls.policy.options].some(o => o.value === key)) controls.policy.append(node('option', { value: key }, `${p.definition.program.code} · ${p.definition.name} · ${p.version}`));
            controls.policy.value = key; controls.policy.dispatchEvent(new Event('change', { bubbles: true })); hash = r.selection_hash;
            note.append(card(L.selected, text(p.definition.name), text(`${L.from_date}: ${r.window.from}`), text(`${L.through_date}: ${r.window.through || L.unbounded}`),
                applicability(visible(r.applicability))));
        }, 'calendar-check');
        function sync(reset = true) {
            if (reset) { ++generation; hash = null; note.replaceChildren(); }
            controls.policy.disabled = voided || mode.value !== 'manual'; match.hidden = voided || mode.value !== 'automatic'; mode.disabled = voided;
            loadBox.hidden = voided || mode.value !== 'automatic' || !ui.can('sis:load:determine');
            loadControls.hidden = !useLoad.checked; load.disabled = loadBox.hidden || !useLoad.checked;
            load.required = !load.disabled;
            if (mode.value === 'retained') { controls.policy.value = `${d.policy.id}:${d.policy.version}`;
                if (reset) controls.policy.dispatchEvent(new Event('change', { bubbles: true }));
                if (d.selection.applicability) note.replaceChildren(applicability(visible(d.selection.applicability))); }
        }
        for (const key of ['pursuit_id', 'term_id']) controls[key].addEventListener?.('change', () => {
            invalidateLoad();
            ++generation; hash = null; note.replaceChildren(); if (mode.value === 'automatic') controls.policy.value = '';
        });
        controls.policy.addEventListener('change', () => { hash = null; note.replaceChildren(); ++generation; });
        useLoad.addEventListener('change', () => { invalidateLoad(); sync(); changed(form); });
        load.addEventListener('change', () => { ++generation; hash = null; note.replaceChildren(); changed(form); });
        mode.addEventListener('change', () => { invalidateLoad(); sync(); });
        form.append(loadBox, match, note, text(L.selection_help)); sync(false);
        const values = () => {
            if (mode.value === 'manual') return {};
            if (mode.value === 'retained') return { selection_mode: 'retained', selection_hash: null };
            if (!hash) throw new Error(L.match_first);
            return { selection_mode: 'automatic', selection_hash: hash,
                ...(useLoad.checked && load.value ? { load_id: load.value } : {}) };
        };
        values.refresh = () => {
            if (mode.value === 'automatic') {
                invalidateLoad();
                sync();
            }
        };
        return values;
    }
    function scheduleDetails(d) {
        return card(d.name, text(d.active ? L.active : L.retired), ...d.entries.map(e => card(e.policy_name,
            text(`${L.publication}: ${e.policy.version}`), text(`${L.from_date}: ${e.from}`), text(`${L.through_date}: ${e.through || L.unbounded}`), categories(e.categories))));
    }
    const publicationId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const canonical = value => value && typeof value === 'object' ? Array.isArray(value) ? value.map(canonical)
        : Object.fromEntries(Object.keys(value).sort().map(key => [key, canonical(value[key])])) : value;
    const sameDefinition = (a, b) => JSON.stringify(canonical(a)) === JSON.stringify(canonical(b));
    async function readPublication(record, operation, expectedVersion = null) {
        const kind = record.definition.kind, program = record.definition.program.id;
        const valid = (entry, expected) => entry && entry.operation_id === expected
            && Number.isSafeInteger(entry.version) && entry.version > 0 && entry.version <= 64
            && typeof entry.recorded_at === 'string' && Number.isFinite(Date.parse(entry.recorded_at))
            && entry.definition?.kind === kind && entry.definition.program?.id === program
            && typeof entry.definition.name === 'string' && typeof entry.definition.active === 'boolean'
            && (kind !== 'schedule' || Array.isArray(entry.definition.entries)
                && entry.definition.entries.length <= 20 && entry.definition.entries.every(row =>
                    row && publicationId(row.policy?.id) && Number.isSafeInteger(row.policy.version)
                    && typeof row.policy_name === 'string' && typeof row.from === 'string'
                    && (row.through === null || typeof row.through === 'string')));
        const saved = await request(base + `${encodeURIComponent(record.id)}/publication-receipt/`, 'POST', {
            operation_id: operation,
        });
        const current = saved?.current;
        if (saved?.id !== record.id || !valid(saved, operation) || !publicationId(current?.operation_id)
            || !valid(current, current.operation_id) || current.version < saved.version
            || (current.version === saved.version) !== (current.operation_id === operation)
            || (current.version === saved.version && !sameDefinition(current.definition, saved.definition))
            || (expectedVersion !== null && (saved.version !== expectedVersion || !sameDefinition(saved.definition, record.definition)))) {
            throw Object.assign(new Error(L.denied), { status: 403 });
        }
        return saved;
    }
    function findPublication(record, back, details, reference = '') {
        const body = ui.open(L.publication_lookup);
        const title = node('h3', { class: 'h5', tabindex: '-1' }, L.publication_lookup);
        const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1' });
        const form = node('form', { class: 'mb-3' });
        const input = node('input', { id: `sap-publication-${++serial}`, class: 'form-control',
            autocomplete: 'off', required: true, maxlength: 26, value: reference });
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, L.publication_open);
        form.append(node('label', { for: input.id, class: 'form-label' }, L.publication_reference), input, submit);
        body.append(title, button(L.publication_back, back, 'arrow-left'), status, form);
        const active = () => window.privateWorkflowActive(body) && form.isConnected;
        const clear = () => {
            ui.invalidate(body);
            body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
        };
        input.addEventListener('input', () => input.setCustomValidity(''));
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!active() || submit.disabled) return;
            const operation = input.value.trim().toUpperCase();
            if (!publicationId(operation)) { input.setCustomValidity(L.publication_invalid); input.reportValidity(); return; }
            submit.disabled = input.readOnly = true;
            status.textContent = L.publication_loading;
            try {
                const saved = await readPublication(record, operation);
                if (!active()) return;
                const current = saved.current;
                title.textContent = L.publication_saved;
                body.replaceChildren(title, text(`${L.publication_reference} ${operation}`),
                    card(`${L.publication_original} ${saved.version}`, details(saved.definition)),
                    card(`${L.publication_current} ${current.version}`, details(current.definition)),
                    button(L.publication_lookup, () => findPublication(record, back, details, operation), 'search'),
                    button(L.publication_back, back, 'arrow-left'));
                title.focus({ preventScroll: true });
            } catch (error) {
                if (!active()) return;
                if ([401, 403].includes(error.status)) clear();
                else {
                    status.textContent = error.status === 404 ? L.publication_missing : L.publication_failed;
                    status.focus({ preventScroll: true });
                }
            } finally {
                if (active()) submit.disabled = input.readOnly = false;
            }
        });
        input.focus({ preventScroll: true });
    }
    async function programs(back, after = null) {
        const body = ui.open(L.schedules); body.append(button(L.back_policies, back, 'arrow-left'), text(L.schedule_help));
        const r = await call(body, `choices/?kind=programs${after ? `&after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        const again = () => programs(back, after);
        for (const p of r.items) body.append(card(p.code, button(L.view_schedule, () => schedule(p, again), 'calendar3')));
        if (r.next_after) body.append(button(L.next, () => programs(back, r.next_after), 'chevron-right'));
    }
    async function schedule(program, back, observed = null) {
        const body = ui.open(L.schedules); body.append(button(L.back_programs, back, 'arrow-left'), text(L.schedule_help));
        const r = observed ?? await call(body, `schedule/?program_id=${encodeURIComponent(program.id)}`); if (!body.isConnected) return;
        const again = (fresh = null) => schedule(program, back, fresh);
        body.append(text(`${r.program.code} · ${r.program.title}`));
        if (r.definition) body.append(scheduleDetails(r.definition)); else body.append(text(L.no_schedule));
        if (ui.can('sis:aid:sap:manage')) body.append(button(r.definition ? L.revise_schedule : L.publish_schedule, () => editSchedule(r, again), 'pencil-square'));
        if (r.definition && ui.can('sis:aid:sap:manage')) {
            body.append(button(L.publication_lookup, () => findPublication(r, again, scheduleDetails), 'search'));
        }
        const history = node('details', { class: 'card card-body bg-white border' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const h of [...r.history].reverse()) history.append(scheduleDetails(h.definition), text(`${h.version} · ${h.recorded_at}`), text(h.reason));
        body.append(history);
    }
    async function editSchedule(old, back) {
        const body = ui.open(L.publish_schedule); body.append(button(L.back_schedule, () => back(), 'arrow-left'), text(L.schedule_help));
        const form = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        function field(target, label, value = '', type = 'text', required = true) {
            const id = `sap-schedule-${++serial}`, c = node(type === 'textarea' ? 'textarea' : 'input', { id, class: 'form-control',
                required, ...(type === 'textarea' ? { rows: 3, maxLength: 1000 } : { type, maxLength: 120 }), value });
            target.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: id }, label), c)); return c;
        }
        const name = field(form, L.schedule_name, old.definition?.name || ''), active = check(form, L.active_schedule, old.definition?.active ?? true);
        const rows = [], available = new Map(), cohorts = new Map(), container = node('div');
        const policyChoices = node('div'), cohortChoices = node('div');
        form.append(policyChoices, cohortChoices);
        for (const e of old.definition?.entries || []) available.set(`${e.policy.id}:${e.policy.version}`, { name: e.policy_name });
        for (const e of old.definition?.entries || []) if (e.categories?.cohort) cohorts.set(e.categories.cohort.id, e.categories.cohort.code);
        function fillCohorts(c) {
            const value = c.value; c.replaceChildren(node('option', { value: '' }, L.any_cohort));
            for (const [id, code] of cohorts) c.append(node('option', { value: id }, code)); c.value = value;
        }
        async function loadCohorts(after = null) {
            const r = await call(body, `choices/?kind=cohorts${after ? `&after=${encodeURIComponent(after)}` : ''}`);
            if (!body.isConnected) return;
            for (const c of r.items) cohorts.set(c.id, c.code);
            for (const row of rows) fillCohorts(row.cohort);
            cohortChoices.replaceChildren(...(r.next_after ? [button(L.more_cohorts,
                () => loadChoices(loadCohorts, cohortChoices, r.next_after))] : []));
        }
        function fill(c) { const value = c.value; c.replaceChildren(node('option', { value: '' }, L.choose));
            for (const [key, p] of available) c.append(node('option', { value: key }, `${p.name} · ${key.split(':')[1]}`)); c.value = value; }
        async function load(after = null) {
            const r = await call(body, after ? `?after=${encodeURIComponent(after)}` : ''); if (!body.isConnected) return;
            for (const p of r.items) if (p.definition.active && p.definition.program.id === old.program.id) available.set(`${p.id}:${p.version}`, { name: p.definition.name });
            for (const row of rows) fill(row.policy);
            policyChoices.replaceChildren(...(r.next_after ? [button(L.more_policies,
                () => loadChoices(load, policyChoices, r.next_after))] : []));
        }
        form.append(container);
        function sync() { rows.forEach((r, i) => { r.title.textContent = `${L.period} ${i + 1}`; r.remove.setAttribute('aria-label', `${L.remove_period} ${i + 1}`); }); addButton.disabled = rows.length >= 20; }
        function add(e = {}) {
            if (rows.length >= 20) return;
            const box = node('fieldset', { class: 'border rounded bg-white p-3 mb-3', style: 'min-width: 0' }), title = node('legend', { class: 'float-none w-auto h6' }); box.append(title);
            const from = field(box, L.from_date, e.from || '', 'date'), through = field(box, L.through_date, e.through || '', 'date', false);
            const id = `sap-schedule-${++serial}`, policy = node('select', { id, class: 'form-select', required: true }); fill(policy); policy.value = e.policy ? `${e.policy.id}:${e.policy.version}` : '';
            box.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: id }, L.policy), policy));
            const enabled = check(box, L.enable_categories, !!e.categories), categoryBox = node('div'); box.append(categoryBox);
            categoryBox.append(text(L.category_help));
            const cohortId = `sap-schedule-${++serial}`, cohort = node('select', { id: cohortId, class: 'form-select' }); fillCohorts(cohort); cohort.value = e.categories?.cohort?.id || '';
            categoryBox.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: cohortId }, L.cohort), cohort));
            const code = field(categoryBox, L.load_code, e.categories?.load_code || '', 'text', false);
            code.maxLength = 32; code.pattern = '[A-Z0-9][A-Z0-9_.\\/\\-]{0,31}';
            const categorySync = () => { categoryBox.hidden = !enabled.checked; cohort.disabled = code.disabled = !enabled.checked; };
            enabled.addEventListener('change', categorySync); categorySync();
            const row = { box, title, from, through, policy, enabled, cohort, code }; row.remove = button(L.remove_period, () => { rows.splice(rows.indexOf(row), 1); box.remove(); sync(); changed(form); }, 'trash');
            row.remove.className = 'btn btn-outline-danger'; box.append(row.remove); rows.push(row); container.append(box); sync();
        }
        const addButton = button(L.add_period, () => { add(); changed(form); }, 'plus-circle');
        form.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, addButton, button(L.sort_periods, () => {
            rows.sort((a, b) => a.from.value.localeCompare(b.from.value)); for (const row of rows) container.append(row.box); sync(); changed(form);
        }, 'sort-down')));
        for (const e of old.definition?.entries || [{}]) add(e);
        const reason = field(form, L.reason, '', 'textarea');
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        body.append(status);
        const activeForm = () => window.privateWorkflowActive(body) && form.isConnected;
        const denied = () => Object.assign(new Error(L.schedule_denied), { status: 403 });
        const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const readPath = `schedule/?program_id=${encodeURIComponent(old.program.id)}`;
        const recovery = window.createPrivateDecisionControls({ node, task, root: body, status, deniedMessage: L.schedule_denied,
            onDenied: () => body.removeAttribute('data-private-confirmation-pending') });
        const handle = async run => {
            try { return await recovery.guard(run); }
            catch (error) {
                if (![401, 403, 404].includes(error.status)) throw error;
                return null;
            }
        };
        const alert = (message, error = true) => {
            if (!activeForm()) return;
            status.setAttribute('role', error ? 'alert' : 'status');
            status.textContent = message;
            status.focus();
        };
        const read = async () => {
            const r = await request(base + readPath);
            if (r?.id !== old.id || r.program?.id !== old.program.id || r.can_manage_policies !== true
                || !Array.isArray(r.history) || !Number.isInteger(r.version)
                || (r.version ? r.definition?.program?.id !== old.program.id || r.definition.kind !== 'schedule' : r.definition !== null)) {
                throw denied();
            }
            if (r.version < old.version) throw new Error(L.schedule_read_failed);
            return r;
        };
        const drafts = () => rows.map(r => {
            const [policy_id, version] = r.policy.value.split(':');
            if (r.enabled.checked && !r.cohort.value && !r.code.value) throw new Error(L.choose_category);
            return { categories_enabled: r.enabled.checked, ...(r.enabled.checked
                ? { cohort_year_id: r.cohort.value || null, load_code: r.code.value || null } : {}),
            from: r.from.value, through: r.through.value || null, policy_id, policy_version: Number(version) };
        });
        const bindsEntry = (e, input) => e?.from === input.from && e.through === input.through
            && e.policy?.id === input.policy_id && e.policy.version === input.policy_version
            && (input.categories_enabled ? !!e.categories && (e.categories.cohort?.id ?? null) === input.cohort_year_id
                && e.categories.load_code === input.load_code : e.categories === undefined);
        async function refreshSelections() {
            const retained = new Set((old.definition?.entries ?? []).map(e => `${e.policy.id}:${e.policy.version}`));
            const selected = [...new Set(rows.map(row => row.policy.value).filter(key => key && !retained.has(key)))];
            const latest = new Map();
            for (const key of selected) {
                const [policyId] = key.split(':');
                if (latest.has(policyId)) continue;
                const p = await request(base + `${policyId}/`);
                if (!activeForm()) return;
                if (p?.id !== policyId || p.definition?.kind !== 'policy' || p.definition.program?.id !== old.program.id
                    || !Number.isInteger(p.version)) throw denied();
                latest.set(policyId, p);
            }
            for (const key of selected) {
                const [policyId, version] = key.split(':');
                const p = latest.get(policyId);
                if (p.version === Number(version) && p.definition.active) continue;
                available.delete(key);
                if (p.definition.active) available.set(`${p.id}:${p.version}`, { name: p.definition.name });
            }
            for (const row of rows) fill(row.policy);
        }
        window.mountPrivateReviewForm({
            node, task, button, root: body, form, controls: recovery,
            labels: { review: L.review, confirm: L.confirm, refresh: L.schedule_refresh },
            send: () => handle(async () => {
                if (!rows.length) throw new Error(L.add_period);
                const input = { id: old.id, version: old.version, record_kind: 'schedule', student_id: null,
                    program_id: old.program.id, name: name.value, active: active.checked, reason: reason.value, entries: drafts() };
                const r = await request(base + 'review/', 'POST', input);
                const p = r?.proposal, d = p?.definition;
                if (p?.id !== old.id || p.version !== old.version || d?.kind !== 'schedule' || d.program?.id !== input.program_id
                    || d.name !== input.name.trim() || d.active !== input.active || !Array.isArray(d.entries)
                    || d.entries.length !== input.entries.length || !d.entries.every((e, i) => bindsEntry(e, input.entries[i]))
                    || !id(r.operation_id) || typeof r.review_token !== 'string' || !r.review_token.length || r.review_token.length > 131072) {
                    throw denied();
                }
                return { ...r, review_token: { ...input, operation_id: r.operation_id, review_token: r.review_token } };
            }),
            comparison: r => [scheduleDetails(r.proposal.definition),
                text(`${L.publication_reference} ${r.operation_id}`), text(r.proposal.reason ?? reason.value)],
            commit: async input => {
                const r = await request(base + 'confirm/', 'POST', input);
                if (r?.id !== old.id || r.version !== old.version + 1) throw new Error(L.schedule_read_failed);
                return r;
            },
            checkSaved: {
                label: L.publication_check, failed: L.publication_failed,
                read: reviewed => readPublication(reviewed.proposal, reviewed.operation_id, reviewed.proposal.version + 1),
            },
            readRecovery: { label: L.schedule_retry_current, message: L.schedule_current_failed },
            current: async receipt => {
                const r = await read();
                if (r.version < receipt.version) throw new Error(L.schedule_read_failed);
                return r;
            },
            saved: r => back(r),
            capture: () => null,
            refresh: async () => {
                try {
                    return await handle(async () => {
                        const r = await read();
                        if (!activeForm()) return;
                        if (r.version !== old.version) return back(r);
                        await refreshSelections();
                        alert(L.schedule_refreshed, false);
                    });
                } catch {
                    alert(L.schedule_read_failed);
                    return false;
                }
            },
        });
        async function loadChoices(readPage, host, after = null) {
            try { await readPage(after); }
            catch (error) {
                if (activeForm() && ![401, 403, 404].includes(error.status)) {
                    host.replaceChildren(button(L.schedule_retry_choices, () => loadChoices(readPage, host, after)));
                    alert(L.schedule_read_failed);
                }
            }
        }
        await loadChoices(load, policyChoices);
        if (activeForm()) await loadChoices(loadCohorts, cohortChoices);
    }
    return { progression, assessment, progressionEditor, selection, scheduleDetails, programs, schedule, findPublication, readPublication,
        yearPolicy, yearPolicyEditor, yearReviewEditor };
};
