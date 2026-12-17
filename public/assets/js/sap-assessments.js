window.createSapAssessments = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = `${ui.staff ? '/sis' : '/portal/api'}/sap-assessments/`;
    const outcomeStudio = window.createSapOutcomes({ ...ui, labels: L.outcomes });
    function verifyScope(body, response, student, controls, extra = {}) {
        const expected = { student_id: student, pursuit_id: controls.pursuit_id.value, term_id: controls.term_id.value, ...extra };
        if (Object.keys(expected).every(key => response?.scope?.[key] === expected[key])) return true;
        retire(body);
        return false;
    }
    const coursework = window.createSapCoursework({ ...ui, verifyScope, labels: L.coursework });
    const policyStudio = window.createSapPolicies({ ...ui, verifyScope, labels: L.policy_rules });
    let serial = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = s => node('p', { class: 'mb-2 text-break' }, String(s));
    const card = (title, ...items) => node('section', { class: 'card bg-white border mb-3' }, node('div', { class: 'card-body text-break' },
        node('h3', { class: 'h6' }, title), ...items));
    const allowed = p => ui.staff && ui.can(p);
    const decimal = n => n === null ? L.unavailable : (n / 1000).toFixed(3).replace(/\.?0+$/, '');
    function retire(body) {
        if (!window.privateWorkflowActive(body)) return;
        body.removeAttribute('data-private-confirmation-pending');
        ui.invalidate?.(body);
        const status = node('p', { class: 'alert alert-warning', role: 'alert', tabindex: '-1' }, L.denied);
        body.replaceChildren(status);
        status.focus();
    }
    async function call(body, path = '', method = 'GET', data) {
        try { return await request(base + path, method, data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status)) retire(body);
            throw e;
        }
    }
    function standards(p) {
        return card(p.name, text(`${L.program}: ${p.program?.code || ''}`), text(`${L.level}: ${L[p.level]}`),
            text(`${L.unit}: ${L[p.unit]}`), text(`${L.length}: ${decimal(p.program_length_milli)}`),
            text(`${L.minimum_gpa}: ${decimal(p.minimum_gpa_milli)}`), text(`${L.pace}: ${p.pace_numerator}/${p.pace_denominator}`),
            text(`${L.maximum}: ${p.maximum_numerator}/${p.maximum_denominator}`), text(`${L.frequency}: ${L[p.frequency]}`), policyStudio.yearPolicy(p));
    }
    function details(d) {
        if (d.kind === 'policy') return node('div', {}, standards(d), policyStudio.progression(d), coursework.policyDetails(d), text(d.active ? L.active : L.inactive),
            d.outcomes ? card(L.outcomes.title, text(d.outcomes.warnings_allowed ? L.outcomes.warning_allowed : L.outcomes.warning_not_allowed), text(d.outcomes.student_instructions),
                ...(d.outcomes.appeals ? [text(d.outcomes.appeals.enabled ? L.appeals_enabled : L.appeals_disabled),
                    text(d.outcomes.appeals.allow_plans ? L.allow_plans : L.plans_disabled),
                    text(d.outcomes.appeals.deadline_days === null ? L.no_appeal_deadline : `${L.appeal_days}: ${d.outcomes.appeals.deadline_days}`)] : [])) : text(L.outcomes.not_configured));
        const m = d.measures, r = d.result;
        return card(d.name, text(`${L.program}: ${d.program.code}`), text(`${L.term}: ${d.term.code}`),
            node('p', { class: 'fw-semibold' }, L[r.status]), text(`${L.evaluated}: ${m.evaluated_on}`),
            text(`${L.attempted}: ${decimal(m.attempted_milli)}`), text(`${L.completed}: ${decimal(m.completed_milli)}`),
            text(`${L.remaining}: ${decimal(m.remaining_milli)}`), text(`${L.gpa}: ${decimal(m.gpa_milli)}`),
            ...['gpa_met', 'pace_met', 'timeframe_met'].map(k => text(`${L[k]}: ${r[k] === null ? L.unavailable : r[k] ? L.met : L.not_met}`)),
            policyStudio.assessment(d), ...(d.coursework ? [coursework.details(d.coursework)] : []));
    }
    function ownerList(student, back) {
        const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
            node, request, task, labels: L, prefix: base,
        });
        const label = value => typeof value === 'string' && value.trim() !== '' && value.length <= 500;
        const amount = value => Number.isSafeInteger(value) && value >= 0;
        const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
        const resultKeys = ['gpa_met', 'pace_met', 'timeframe_met'];
        const statuses = ['standards_met', 'standards_not_met', 'not_evaluable', 'voided'];
        const measures = [['gpa_milli', L.gpa], ['attempted_milli', L.attempted], ['completed_milli', L.completed],
            ['remaining_milli', L.remaining]];
        const assessment = (d, version) => d?.version === version
            && typeof d.recorded_at === 'string' && d.recorded_at.length <= 40 && Number.isFinite(Date.parse(d.recorded_at))
            && label(d.name) && id(d.program?.id) && label(d.program.code) && id(d.term?.id) && label(d.term.code)
            && date(d.term.starts_on) && date(d.term.ends_on) && d.term.starts_on <= d.term.ends_on
            && typeof d.voided === 'boolean' && statuses.includes(d.result?.status) && d.voided === (d.result.status === 'voided')
            && resultKeys.every(key => d.result[key] === null || typeof d.result[key] === 'boolean')
            && date(d.measures?.evaluated_on) && measures.every(([key]) => d.measures[key] === null || amount(d.measures[key]))
            && Number.isInteger(d.policy_version) && d.policy_version >= 1 && d.policy_version <= 64
            && label(d.standards?.name) && ['undergraduate', 'graduate'].includes(d.standards.level)
            && ['semester', 'quarter'].includes(d.standards.unit) && ['payment_period', 'annual'].includes(d.standards.frequency)
            && ['program_length_milli', 'minimum_gpa_milli', 'pace_numerator', 'pace_denominator', 'maximum_numerator',
                'maximum_denominator'].every(key => amount(d.standards[key]))
            && (!d.selection || (date(d.selection.checked_on) && date(d.selection.window?.from)
                && (d.selection.window.through === null || date(d.selection.window.through))));
        const row = r => id(r?.id) && r.student_id === student && Number.isInteger(r.current?.version)
            && r.current.version >= 1 && r.current.version <= 64 && assessment(r.current, r.current.version);
        const facts = d => details({ ...d, kind: 'student',
            coursework: d.coursework ? { totals: d.coursework.totals } : null,
        });
        const policy = d => node('div', {}, text(`${L.publication}: ${d.policy_version}`),
            standards({ ...d.standards, program: d.program }));
        const openOutcomes = (v, resume) => {
            v.retire();
            return outcomeStudio.list(student, resume);
        };
        const directory = (body, source = first(), selected = null) => {
            const v = view(body, back, L.back_progress);
            const load = (target = source, focus = null) => {
                const query = new URLSearchParams({ student_id: student, ...(target.after ? { after: target.after } : {}) });
                return v.run(`?${query}`, r => r?.student_id === student && r.after === target.after
                    && page(r.items, r.next_after, target, row, true), r => {
                    v.content.replaceChildren(text(L.owner_help),
                        v.button(L.outcomes.title, () => openOutcomes(v, () => directory(ui.open(L.title), target))),
                        ...r.items.flatMap(item => [facts(item.current), v.button(L.view, () => record(body, item.id, target), false,
                            { 'data-owner-billing-row': item.id })]),
                        ...(r.items.length ? [] : [text(L.empty)]));
                    navigation(v, target, r.next_after, load, L.next);
                    focusRow(v, focus, L.owner_missing);
                }, () => load(target, focus));
            };
            v.start(() => load(source, selected));
        };
        function comparison(current, prior) {
            if (!prior) return text(L.owner_first);
            const changed = measures.filter(([key]) => current.measures[key] !== prior.measures[key]);
            return card(L.owner_comparison,
                ...(current.result.status === prior.result.status ? [] : [text(
                    `${L.owner_before} ${L[prior.result.status]} · ${L.owner_after} ${L[current.result.status]}`)]),
                ...(changed.length ? changed.map(([key, title]) => text(
                    `${title} · ${L.owner_before} ${decimal(prior.measures[key])} · ${L.owner_after} ${decimal(current.measures[key])}`))
                    : [text(L.owner_same_measures)]));
        }
        function record(body, selected, source) {
            const v = view(body, () => directory(body, source, selected), L.back_list);
            const load = () => v.run(`${selected}/`, r => row(r) && r.id === selected && Array.isArray(r.history)
                && r.history.length === r.current.version && r.history.every((d, i) => assessment(d, i + 1)
                    && d.term.id === r.current.term.id && d.program.id === r.current.program.id)
                && JSON.stringify(r.current) === JSON.stringify(r.history.at(-1))
                && (r.sources_current === undefined || typeof r.sources_current === 'boolean'), r => {
                const history = node('details', { class: 'card card-body bg-white border mt-3' },
                    node('summary', { class: 'fw-semibold' }, L.history));
                for (let i = r.history.length - 1; i >= 0; i--) {
                    const entry = r.history[i];
                    history.append(node('section', { class: 'mt-3' },
                        node('h3', { class: 'h6' }, `${L.owner_revision} ${entry.version} · ${entry.recorded_at.slice(0, 10)}`),
                        comparison(entry, r.history[i - 1]), facts(entry), policy(entry)));
                }
                v.content.replaceChildren(text(L.owner_help), facts(r.current), policy(r.current),
                    ...(r.sources_current === false ? [node('p', { class: 'alert alert-warning', role: 'status' }, L.policy_rules.changed)] : []),
                    v.button(L.outcomes.title, () => openOutcomes(v, () => record(ui.open(L.title), selected, source))), history);
                v.controls.replaceChildren(v.button(L.owner_refresh, load));
                v.say(L.owner_loaded);
                v.status.focus();
            }, load);
            v.start(load);
        }
        const body = ui.open(L.title);
        if (id(student)) directory(body);
        else view(body).deny(false);
    }
    const belongs = (d, student) => student ? d?.kind === 'student' && d.student_id === student : d?.kind === 'policy';
    async function list(student = null, back = () => {}, after = null) {
        if (!ui.staff) return ownerList(student, back);
        const body = ui.open(student ? L.title : L.policies);
        body.append(button(student ? (ui.staff ? L.back_record : L.back_progress) : L.back_workspace, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const qs = new URLSearchParams();
        if (student) qs.set('student_id', student);
        if (after) qs.set('after', after);
        const r = await call(body, `?${qs}`);
        if (!body.isConnected) return;
        if ((student && r?.student_id !== student) || !Array.isArray(r?.items)
            || !r.items.every(item => belongs(item?.definition, student))) return retire(body);
        if (student) ui.setStudentPrivacy(body, student);
        const again = () => list(student, back, after);
        if (!student && ui.staff) body.append(button(L.policy_rules.schedules, () => policyStudio.programs(again), 'calendar3'));
        if (student && outcomeStudio) body.append(button(L.outcomes.title, () => outcomeStudio.list(student, again), 'journal-check'));
        if (allowed(student ? 'sis:aid:sap:evaluate' : 'sis:aid:sap:manage')) body.append(button(student ? L.evaluate : L.publish, () => edit(student, null, again), 'plus-circle'));
        if (!r.items.length) body.append(text(L.empty));
        for (const item of r.items) body.append(details(ui.staff ? item.definition : item.current), button(L.view, () => show(item.id, again, null, student), 'eye'));
        if (r.next_after) body.append(button(L.next, () => list(student, back, r.next_after), 'chevron-right'));
    }
    async function show(id, back, observed = null, student = null) {
        const body = ui.open(L.title); body.append(button(L.back_list, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const r = observed ?? await call(body, `${encodeURIComponent(id)}/`);
        if (!body.isConnected) return;
        if (r?.id !== id || !belongs(r.definition, student) || !Array.isArray(r.history)
            || !r.history.every(row => belongs(row?.definition, student))) return retire(body);
        if (student) ui.setStudentPrivacy(body, student);
        const d = r.definition;
        const again = () => show(id, back, null, student);
        body.append(details(d));
        if (r.sources_current === false) body.append(node('p', { class: 'alert alert-warning', role: 'status' }, L.policy_rules.changed));
        if (outcomeStudio && d.kind === 'student') body.append(button(L.outcomes.title, () => outcomeStudio.list(d.student_id || ui.student, again), 'journal-check'));
        if (ui.staff) {
            if (d.kind === 'policy' && allowed('sis:aid:sap:manage')) body.append(button(L.policy_rules.publication_lookup,
                () => policyStudio.findPublication(r, again, details), 'search'));
            if (allowed(d.kind === 'policy' ? 'sis:aid:sap:manage' : 'sis:aid:sap:evaluate')) body.append(button(
                d.kind === 'policy' ? L.revise : d.voided ? L.replace : L.correct, () => edit(d.student_id || null, r, fresh => show(id, back, fresh, student)), 'pencil-square'));
            if (d.kind === 'student' && !d.voided && allowed('sis:aid:sap:evaluate')) body.append(button(L.void, () => edit(d.student_id, r, fresh => show(id, back, fresh, student), true), 'x-circle'));
            if (d.kind === 'student') body.append(standards(d.policy.definition), text(`${L.publication}: ${d.policy.version}`), text(d.measures.evidence_reference));
            else body.append(text(d.policy_reference));
        } else body.append(standards({ ...d.standards, program: d.program }));
        const history = node('details', { class: 'card card-body bg-white border mt-3' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const h of [...r.history].reverse()) {
            const hd = ui.staff ? h.definition : h;
            history.append(details(hd), text(`${h.version} · ${h.recorded_at}`));
            if (ui.staff) history.append(text(h.reason));
        }
        body.append(history);
    }
    function field(form, label, value = '', type = 'text', required = true) {
        const id = `sap-${++serial}`, input = node(type === 'textarea' ? 'textarea' : 'input', { id, class: 'form-control', required,
            ...(type === 'textarea' ? { rows: 3, maxLength: 1000 } : { type, maxLength: 120 }), value });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input)); return input;
    }
    function select(form, label, items, value = '') {
        const id = `sap-${++serial}`, input = node('select', { id, class: 'form-select', required: true },
            node('option', { value: '' }, L.choose), ...items.map(i => node('option', { value: i.value }, i.label)));
        input.value = value;
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input)); return input;
    }
    async function choices(body, form, kind, student = null) {
        const qs = new URLSearchParams({ kind }); if (student) qs.set('student_id', student);
        const control = select(form, L[kind], []);
        async function load(after = null) {
            if (after) qs.set('after', after);
            const r = await call(body, `choices/?${qs}`);
            if (!body.isConnected) return;
            if (student && r?.student_id !== student) {
                retire(body);
                return false;
            }
            for (const item of r.items) control.append(node('option', { value: item.id, 'data-program': item.program_id || '' },
                item.code || `${item.program.code} · ${item.status} · ${item.id.slice(-6)}`));
            if (r.next_after) {
                const more = button(L.next, async () => { await load(r.next_after); more.remove(); }, 'chevron-right'); form.append(more);
            }
        }
        return await load() === false ? null : control;
    }
    async function edit(student, old, back, voided = false) {
        const d = old?.definition, body = ui.open(student ? L.evaluate : L.policies, student);
        body.append(button(d ? (student ? L.back_assessment : L.back_policy) : L.back_list, () => back(), 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const form = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        const controls = {}, scaled = new Set();
        let courseworkValues = () => ({});
        let policyValues = () => ({}), selectionValues = () => ({}), refreshPolicy = null;
        const number = (key, label, value, scale = false, optional = false) => {
            const c = field(form, label, value === null || value === '' ? '' : scale ? decimal(value) : value, 'number', !optional);
            c.min = 0; c.max = scale ? (key.includes('gpa') ? 10 : 10000) : 1000; c.step = scale ? '0.001' : '1';
            controls[key] = c; if (scale) scaled.add(key); return c;
        };
        if (!student) {
            controls.name = field(form, L.name, d?.name || '');
            if (d) { controls.program_id = { value: d.program.id }; form.append(text(`${L.program}: ${d.program.code}`)); }
            else controls.program_id = await choices(body, form, 'programs');
            for (const [key, options] of Object.entries({ level: ['undergraduate', 'graduate'], unit: ['semester', 'quarter'], frequency: ['payment_period', 'annual'] })) {
                controls[key] = select(form, L[key], options.map(value => ({ value, label: L[value] })), d?.[key] || options[0]);
                if (d && key !== 'frequency') controls[key].disabled = true;
            }
            number('program_length_milli', L.length, d?.program_length_milli ?? '', true);
            number('minimum_gpa_milli', L.minimum_gpa, d?.minimum_gpa_milli ?? '', true);
            for (const key of ['pace_numerator', 'pace_denominator', 'maximum_numerator', 'maximum_denominator']) number(key, L[key], d?.[key] ?? '');
            const progressionValues = policyStudio.progressionEditor(form, d, field, select);
            const yearValues = policyStudio.yearPolicyEditor(form, d, field, select, controls.frequency);
            policyValues = () => ({ ...progressionValues(), ...yearValues() });
            const checkbox = (key, label, checked) => {
                const id = `sap-${++serial}`, c = node('input', { id, type: 'checkbox', class: 'form-check-input', checked });
                form.append(node('div', { class: 'form-check mb-3' }, c, node('label', { for: id, class: 'form-check-label' }, label))); controls[key] = c; return c;
            };
            const enabled = checkbox('outcomes_enabled', L.enable_outcomes, !!d?.outcomes);
            const warnings = checkbox('warnings_allowed', L.allow_warnings, d?.outcomes?.warnings_allowed || false);
            const instructions = field(form, L.instructions, d?.outcomes?.student_instructions || '', 'textarea');
            instructions.maxLength = 2000; controls.student_instructions = instructions;
            const appeals = checkbox('appeals_enabled', L.appeals_enabled, d?.outcomes?.appeals?.enabled || false);
            const plans = checkbox('allow_plans', L.allow_plans, d?.outcomes?.appeals?.allow_plans || false);
            const days = number('appeal_days', L.appeal_days, d?.outcomes?.appeals?.deadline_days ?? '', false, true);
            days.min = 1; days.max = 365;
            controls.appeals_configured = { type: 'checkbox', checked: true };
            const update = () => { warnings.disabled = !enabled.checked; appeals.disabled = !enabled.checked; plans.disabled = !enabled.checked; days.disabled = !enabled.checked; instructions.disabled = !enabled.checked; instructions.required = enabled.checked; };
            enabled.addEventListener('change', update); update();
            coursework.policy(form, d, controls, select);
            controls.policy_reference = field(form, L.policy_reference, d?.policy_reference || ''); controls.policy_reference.maxLength = 100;
            controls.active = select(form, L.availability, [{ value: 'true', label: L.active }, { value: 'false', label: L.inactive }], String(d?.active ?? true));
        } else {
            form.append(text(L.measure_help));
            if (d) {
                controls.pursuit_id = { value: d.pursuit_id }; controls.term_id = { value: d.term.id };
                form.append(text(`${L.program}: ${d.program.code}`), text(`${L.term}: ${d.term.code}`));
            } else {
                controls.pursuit_id = await choices(body, form, 'pursuits', student);
                if (!controls.pursuit_id || !window.privateWorkflowActive(body)) return;
                controls.term_id = await choices(body, form, 'terms');
            }
            const policy = select(form, L.policy, []), policies = new Map();
            if (d) { policies.set(`${d.policy.id}:${d.policy.version}`, { id: d.policy.id, version: d.policy.version, definition: d.policy.definition }); }
            async function load(after = null) {
                const r = await call(body, after ? `?after=${encodeURIComponent(after)}` : '');
                if (!body.isConnected) return;
                if (!Array.isArray(r?.items) || !r.items.every(row => belongs(row?.definition, null))) return retire(body);
                for (const p of r.items) if (p.definition.active) policies.set(`${p.id}:${p.version}`, p);
                const chosen = policy.value;
                policy.replaceChildren(node('option', { value: '' }, L.choose));
                for (const [value, p] of policies) policy.append(node('option', { value, 'data-program': p.definition.program.id },
                    `${p.definition.program.code} · ${p.definition.name} · ${p.version}`));
                policy.value = chosen || (d ? `${d.policy.id}:${d.policy.version}` : '');
                if (r.next_after) { const more = button(L.next, async () => { await load(r.next_after); more.remove(); }); form.append(more); }
            }
            await load(); controls.policy = policy;
            const matchedValues = policyStudio.selection({ form, body, student, d, voided, controls, policies, select });
            refreshPolicy = async () => {
                const selected = policy.value;
                if (voided || !selected || selected === `${d?.policy.id}:${d?.policy.version}`) {
                    matchedValues.refresh();
                    return;
                }
                const [policyId, version] = selected.split(':');
                const latest = await request(base + `${policyId}/`);
                if (!window.privateWorkflowActive(body) || !form.isConnected) return;
                if (latest?.id !== policyId || latest.definition?.kind !== 'policy'
                    || latest.definition.program?.id !== policies.get(selected)?.definition.program.id || !Number.isInteger(latest.version)) {
                    throw Object.assign(new Error(L.denied), { status: 403 });
                }
                if (latest.version !== Number(version) || !latest.definition.active) {
                    policies.delete(selected);
                    [...policy.options].find(option => option.value === selected)?.remove();
                    const key = `${latest.id}:${latest.version}`;
                    if (latest.definition.active && !policies.has(key)) {
                        policies.set(key, latest);
                        policy.append(node('option', { value: key, 'data-program': latest.definition.program.id },
                            `${latest.definition.program.code} · ${latest.definition.name} · ${latest.version}`));
                    }
                    policy.value = '';
                    policy.dispatchEvent(new Event('change', { bubbles: true }));
                }
                matchedValues.refresh();
            };
            const yearValues = policyStudio.yearReviewEditor({ form, d, voided, controls, policies, field, select });
            selectionValues = () => ({ ...matchedValues(), ...yearValues() });
            for (const key of ['attempted_milli', 'completed_milli', 'remaining_milli', 'gpa_milli']) number(key, L[key.replace('_milli', '')], d?.measures[key] ?? '', true, key === 'gpa_milli');
            controls.evaluated_on = field(form, L.evaluated, d?.measures.evaluated_on || '', 'date');
            courseworkValues = coursework.measurements({ form, body, student, d, voided, controls, policies, call, selectionValues });
            controls.evidence_reference = field(form, L.evidence_reference, voided ? d.measures.evidence_reference : '', 'text'); controls.evidence_reference.maxLength = 100;
            const id = `sap-${++serial}`;
            controls.complete_review = node('input', { id, type: 'checkbox', class: 'form-check-input', required: true });
            form.append(node('div', { class: 'form-check mb-3' }, controls.complete_review,
                node('label', { for: id, class: 'form-check-label' }, L.attest)));
        }
        if (voided) for (const c of Object.values(controls)) { c.readOnly = true; if (c.tagName === 'SELECT') c.disabled = true; }
        if (voided) { controls.complete_review.checked = true; controls.complete_review.disabled = true; }
        const reason = field(form, L.reason, '', 'textarea');
        function value() {
            const input = {};
            for (const [key, c] of Object.entries(controls)) {
                if (key === 'policy') continue;
                if (c.type === 'checkbox') input[key] = c.checked;
                else if (key === 'active') input[key] = c.value === 'true';
                else if (scaled.has(key)) {
                    if (key === 'gpa_milli' && c.value === '') input[key] = null;
                    else {
                        if (!/^\d+(\.\d{1,3})?$/.test(c.value)) throw new Error(L.precision);
                        const [whole, fraction = ''] = c.value.split('.'); input[key] = Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
                    }
                } else if (key === 'appeal_days') input[key] = c.value === '' ? null : Number(c.value);
                else if (['pace_numerator', 'pace_denominator', 'maximum_numerator', 'maximum_denominator'].includes(key)) input[key] = Number(c.value);
                else input[key] = c.value;
            }
            if (student) { input.voided = voided; const [id, version] = controls.policy.value.split(':'); input.policy_id = id; input.policy_version = Number(version); }
            return { ...input, ...policyValues(), ...selectionValues(), ...courseworkValues(), id: old?.id || null, version: old?.version || 0, student_id: student, reason: reason.value };
        }
        const messages = student ? {
            refresh: L.correction_refresh, failed: L.correction_read_failed, loaded: L.correction_refreshed,
            retry: L.correction_retry_current, accepted: L.correction_current_failed,
        } : {
            refresh: L.policy_refresh, failed: L.policy_read_failed, loaded: L.policy_refreshed,
            retry: L.policy_retry_current, accepted: L.policy_current_failed,
        };
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        if (!ui.active(body)) return;
        body.append(status);
        const active = () => window.privateWorkflowActive(body) && form.isConnected;
        const denied = () => Object.assign(new Error(L.denied), { status: 403 });
        const label = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const recovery = window.createPrivateDecisionControls({ node, task, root: body, status, deniedMessage: L.denied,
            onDenied: () => { body.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(body); } });
        const handle = async run => {
            try { return await recovery.guard(run); }
            catch (error) {
                if (![401, 403, 404].includes(error.status)) throw error;
                return null;
            }
        };
        let reviewed = null;
        const read = async (input, missing = false) => {
            let fresh;
            try { fresh = await request(base + `${input.id}/`); }
            catch (error) {
                if (missing && error.status === 404) return null;
                throw error;
            }
            const source = fresh?.definition;
            const bound = student ? source?.kind === 'student' && source.student_id === student
                && source.pursuit_id === input.pursuit_id && source.term?.id === input.term_id && fresh.can_evaluate === true
                : source?.kind === 'policy' && source.program?.id === input.program_id && fresh.can_manage_policies === true;
            if (fresh?.id !== input.id || !bound || !Number.isInteger(fresh.version) || !Array.isArray(fresh.history)) throw denied();
            if (fresh.version < input.version) throw new Error(messages.failed);
            return fresh;
        };
        const resume = fresh => old ? back(fresh) : show(fresh.id, back, fresh, student);
        window.mountPrivateReviewForm({
            node, task, button, root: body, form, controls: recovery,
            labels: { review: L.review, confirm: L.confirm, refresh: messages.refresh },
            send: () => handle(async () => {
                const input = value();
                const r = await request(base + 'review/', 'POST', input);
                const p = r?.proposal, source = p?.definition;
                const bound = student ? source?.kind === 'student' && source.student_id === student
                    && source.pursuit_id === input.pursuit_id && source.term?.id === input.term_id
                    && source.voided === input.voided && source.policy?.id === input.policy_id && source.policy.version === input.policy_version
                    && ['attempted_milli', 'completed_milli', 'remaining_milli', 'gpa_milli', 'evaluated_on']
                        .every(key => source.measures?.[key] === input[key])
                    : source?.kind === 'policy' && source.program?.id === input.program_id && source.name === input.name.trim()
                    && source.policy_reference === input.policy_reference.trim()
                    && ['active', 'level', 'unit', 'frequency', 'program_length_milli', 'minimum_gpa_milli', 'pace_numerator',
                        'pace_denominator', 'maximum_numerator', 'maximum_denominator'].every(key => source[key] === input[key]);
                if (!label(p?.id) || (old ? p.id !== old.id : !student && p.id !== r.operation_id)
                    || p.version !== input.version || !bound || !label(r.operation_id) || typeof r.review_token !== 'string'
                    || !r.review_token.length || r.review_token.length > 131072) throw denied();
                reviewed = { ...input, id: p.id, operation_id: r.operation_id, review_token: r.review_token };
                return { ...r, review_token: reviewed };
            }),
            comparison: r => {
                const source = r.proposal.definition;
                return [details(source), ...(student ? [standards(source.policy.definition), text(`${L.publication}: ${source.policy.version}`)]
                    : [text(`${L.policy_rules.publication_reference} ${r.operation_id}`)]),
                    text(r.proposal.reason ?? reason.value)];
            },
            commit: async input => {
                const receipt = await request(base + 'confirm/', 'POST', input);
                if (receipt?.id !== input.id || receipt.version !== input.version + 1) throw new Error(messages.failed);
                return receipt;
            },
            ...(student ? {} : { checkSaved: {
                label: L.policy_rules.publication_check, failed: L.policy_rules.publication_failed,
                read: reviewed => policyStudio.readPublication(
                    reviewed.proposal, reviewed.operation_id, reviewed.proposal.version + 1),
            } }),
            readRecovery: { label: messages.retry, message: messages.accepted },
            current: async receipt => {
                const fresh = await read(reviewed);
                if (fresh.version < receipt.version) throw new Error(messages.failed);
                return fresh;
            },
            saved: resume,
            capture: () => null,
            refresh: async () => {
                try {
                    return await handle(async () => {
                        if (!old) {
                            const scope = await request(base + (student ? `?student_id=${encodeURIComponent(student)}` : ''));
                            if (student ? scope?.student_id !== student || scope.can_evaluate !== true
                                : scope?.can_manage_policies !== true) throw denied();
                        }
                        const unchanged = student ? reviewed?.pursuit_id === controls.pursuit_id.value && reviewed?.term_id === controls.term_id.value
                            : reviewed?.program_id === controls.program_id.value;
                        const target = old ? { id: old.id, version: old.version,
                            ...(student ? { pursuit_id: d.pursuit_id, term_id: d.term.id } : { program_id: d.program.id }) }
                            : unchanged ? reviewed : null;
                        const fresh = target ? await read(target, !old) : null;
                        if (!active()) return;
                        if (fresh && (!old || fresh.version !== old.version)) return resume(fresh);
                        await refreshPolicy?.();
                        if (!active()) return;
                        courseworkValues.refresh?.();
                        if (student && !voided) controls.complete_review.checked = false;
                        status.setAttribute('role', 'status');
                        status.textContent = messages.loaded;
                        status.focus();
                    });
                } catch {
                    if (active()) {
                        status.setAttribute('role', 'alert');
                        status.textContent = messages.failed;
                        status.focus();
                    }
                    return false;
                }
            },
        });
    }
    return { list, show };
};
