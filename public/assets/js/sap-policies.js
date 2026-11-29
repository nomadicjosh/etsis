window.createSapPolicies = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = '/sis/sap-assessments/';
    let serial = 0;
    const decimal = n => n === null ? L.unbounded : (n / 1000).toFixed(3).replace(/\.?0+$/, '');
    const text = s => node('p', { class: 'mb-2 text-break' }, String(s));
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const card = (title, ...items) => node('section', { class: 'card card-body bg-white border mb-3' }, node('h3', { class: 'h6' }, title), ...items);
    const check = (form, label, checked = false) => {
        const id = `sap-policy-${++serial}`, c = node('input', { id, type: 'checkbox', class: 'form-check-input', checked });
        form.append(node('div', { class: 'form-check mb-3' }, c, node('label', { class: 'form-check-label', for: id }, label))); return c;
    };
    async function call(body, path, method = 'GET', data) {
        try { return await request(base + path, method, data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status) && body.isConnected) body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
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
        if (b) wrap.append(card(L.applied_band, text(`${L[b.basis]}: ${decimal(b.credits_milli)}`),
            text(`${L.from_credits}: ${decimal(b.from_milli)}`), text(`${L.before_credits}: ${decimal(b.until_milli)}`),
            text(`${L.minimum_gpa}: ${decimal(b.minimum_gpa_milli)}`), text(`${L.pace}: ${b.pace_numerator}/${b.pace_denominator}`)));
        if (d.selection) {
            const window = d.selection.window || d.selection.schedule.definition.entries.find(e =>
                e.from <= d.term.ends_on && (e.through === null || e.through >= d.term.ends_on));
            wrap.append(card(L.selected, text(`${L.checked_on}: ${d.selection.checked_on}`),
                text(`${L.from_date}: ${window.from}`), text(`${L.through_date}: ${window.through || L.unbounded}`)));
        }
        return wrap;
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
        const match = button(L.match, async () => {
            const n = ++generation; hash = null; note.replaceChildren(); changed(form);
            if (!controls.pursuit_id.value || !controls.term_id.value) throw new Error(L.choose_scope);
            const r = await call(body, 'policy-match/', 'POST', { student_id: student,
                pursuit_id: controls.pursuit_id.value, term_id: controls.term_id.value });
            if (!body.isConnected || n !== generation || mode.value !== 'automatic') return;
            const p = r.policy, key = `${p.id}:${p.version}`; policies.set(key, p);
            if (![...controls.policy.options].some(o => o.value === key)) controls.policy.append(node('option', { value: key }, `${p.definition.program.code} · ${p.definition.name} · ${p.version}`));
            controls.policy.value = key; controls.policy.dispatchEvent(new Event('change', { bubbles: true })); hash = r.selection_hash;
            note.append(card(L.selected, text(p.definition.name), text(`${L.from_date}: ${r.window.from}`), text(`${L.through_date}: ${r.window.through || L.unbounded}`)));
        }, 'calendar-check');
        function sync(reset = true) {
            if (reset) { ++generation; hash = null; note.replaceChildren(); }
            controls.policy.disabled = voided || mode.value !== 'manual'; match.hidden = voided || mode.value !== 'automatic'; mode.disabled = voided;
            if (mode.value === 'retained') { controls.policy.value = `${d.policy.id}:${d.policy.version}`;
                if (reset) controls.policy.dispatchEvent(new Event('change', { bubbles: true })); }
        }
        for (const key of ['pursuit_id', 'term_id']) controls[key].addEventListener?.('change', () => {
            ++generation; hash = null; note.replaceChildren(); if (mode.value === 'automatic') controls.policy.value = '';
        });
        controls.policy.addEventListener('change', () => { hash = null; note.replaceChildren(); ++generation; });
        mode.addEventListener('change', () => sync());
        form.append(match, note, text(L.selection_help)); sync(false);
        return () => {
            if (mode.value === 'manual') return {};
            if (mode.value === 'retained') return { selection_mode: 'retained', selection_hash: null };
            if (!hash) throw new Error(L.match_first);
            return { selection_mode: 'automatic', selection_hash: hash };
        };
    }
    function scheduleDetails(d) {
        return card(d.name, text(d.active ? L.active : L.retired), ...d.entries.map(e => card(e.policy_name,
            text(`${L.publication}: ${e.policy.version}`), text(`${L.from_date}: ${e.from}`), text(`${L.through_date}: ${e.through || L.unbounded}`))));
    }
    async function programs(back, after = null) {
        const body = ui.open(L.schedules); body.append(button(L.back_policies, back, 'arrow-left'), text(L.schedule_help));
        const r = await call(body, `choices/?kind=programs${after ? `&after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        const again = () => programs(back, after);
        for (const p of r.items) body.append(card(p.code, button(L.view_schedule, () => schedule(p, again), 'calendar3')));
        if (r.next_after) body.append(button(L.next, () => programs(back, r.next_after), 'chevron-right'));
    }
    async function schedule(program, back) {
        const body = ui.open(L.schedules); body.append(button(L.back_programs, back, 'arrow-left'), text(L.schedule_help));
        const r = await call(body, `schedule/?program_id=${encodeURIComponent(program.id)}`); if (!body.isConnected) return;
        const again = () => schedule(program, back);
        body.append(text(`${r.program.code} · ${r.program.title}`));
        if (r.definition) body.append(scheduleDetails(r.definition)); else body.append(text(L.no_schedule));
        if (ui.can('sis:aid:sap:manage')) body.append(button(r.definition ? L.revise_schedule : L.publish_schedule, () => editSchedule(r, again), 'pencil-square'));
        const history = node('details', { class: 'card card-body bg-white border' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const h of [...r.history].reverse()) history.append(scheduleDetails(h.definition), text(`${h.version} · ${h.recorded_at}`), text(h.reason));
        body.append(history);
    }
    async function editSchedule(old, back) {
        const body = ui.open(L.publish_schedule); body.append(button(L.back_schedule, back, 'arrow-left'), text(L.schedule_help));
        const form = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        function field(target, label, value = '', type = 'text', required = true) {
            const id = `sap-schedule-${++serial}`, c = node(type === 'textarea' ? 'textarea' : 'input', { id, class: 'form-control',
                required, ...(type === 'textarea' ? { rows: 3, maxLength: 1000 } : { type, maxLength: 120 }), value });
            target.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: id }, label), c)); return c;
        }
        const name = field(form, L.schedule_name, old.definition?.name || ''), active = check(form, L.active_schedule, old.definition?.active ?? true);
        const rows = [], available = new Map(), container = node('div');
        for (const e of old.definition?.entries || []) available.set(`${e.policy.id}:${e.policy.version}`, { name: e.policy_name });
        function fill(c) { const value = c.value; c.replaceChildren(node('option', { value: '' }, L.choose));
            for (const [key, p] of available) c.append(node('option', { value: key }, `${p.name} · ${key.split(':')[1]}`)); c.value = value; }
        async function load(after = null) {
            const r = await call(body, after ? `?after=${encodeURIComponent(after)}` : ''); if (!body.isConnected) return;
            for (const p of r.items) if (p.definition.active && p.definition.program.id === old.program.id) available.set(`${p.id}:${p.version}`, { name: p.definition.name });
            for (const row of rows) fill(row.policy);
            if (r.next_after) { const more = button(L.more_policies, async () => { await load(r.next_after); more.remove(); }); form.append(more); }
        }
        await load(); form.append(container);
        function sync() { rows.forEach((r, i) => { r.title.textContent = `${L.period} ${i + 1}`; r.remove.setAttribute('aria-label', `${L.remove_period} ${i + 1}`); }); addButton.disabled = rows.length >= 20; }
        function add(e = {}) {
            if (rows.length >= 20) return;
            const box = node('fieldset', { class: 'border rounded bg-white p-3 mb-3', style: 'min-width: 0' }), title = node('legend', { class: 'float-none w-auto h6' }); box.append(title);
            const from = field(box, L.from_date, e.from || '', 'date'), through = field(box, L.through_date, e.through || '', 'date', false);
            const id = `sap-schedule-${++serial}`, policy = node('select', { id, class: 'form-select', required: true }); fill(policy); policy.value = e.policy ? `${e.policy.id}:${e.policy.version}` : '';
            box.append(node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: id }, L.policy), policy));
            const row = { box, title, from, through, policy }; row.remove = button(L.remove_period, () => { rows.splice(rows.indexOf(row), 1); box.remove(); sync(); changed(form); }, 'trash');
            row.remove.className = 'btn btn-outline-danger'; box.append(row.remove); rows.push(row); container.append(box); sync();
        }
        const addButton = button(L.add_period, () => { add(); changed(form); }, 'plus-circle');
        form.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, addButton, button(L.sort_periods, () => {
            rows.sort((a, b) => a.from.value.localeCompare(b.from.value)); for (const row of rows) container.append(row.box); sync(); changed(form);
        }, 'sort-down')));
        for (const e of old.definition?.entries || [{}]) add(e);
        const reason = field(form, L.reason, '', 'textarea'), review = node('div', { 'aria-live': 'polite' });
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
        let generation = 0; const invalidate = () => { ++generation; review.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.append(submit);
        form.addEventListener('submit', e => { e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                if (!rows.length) throw new Error(L.add_period);
                const data = { id: old.id, version: old.version, record_kind: 'schedule', student_id: null,
                    program_id: old.program.id, name: name.value, active: active.checked, reason: reason.value,
                    entries: rows.map(r => { const [policy_id, version] = r.policy.value.split(':'); return {
                        from: r.from.value, through: r.through.value || null, policy_id, policy_version: Number(version) }; }) };
                const n = ++generation; review.replaceChildren(); const result = await call(body, 'review/', 'POST', data);
                if (!body.isConnected || n !== generation) return;
                review.replaceChildren(scheduleDetails(result.proposal.definition), text(reason.value), button(L.confirm, async () => {
                    if (n !== generation) return;
                    try { await call(body, 'confirm/', 'POST', { ...data, id: result.proposal.id, operation_id: result.operation_id,
                        review_token: result.review_token }); if (body.isConnected) await back(); }
                    catch (error) { invalidate(); throw error; }
                }, 'check2-circle'));
            }, submit);
        });
        if (body.isConnected) body.append(form, review);
    }
    return { progression, assessment, progressionEditor, selection, scheduleDetails, programs, schedule };
};
