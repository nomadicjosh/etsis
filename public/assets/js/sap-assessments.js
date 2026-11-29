window.createSapAssessments = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = `${ui.staff ? '/sis' : '/portal/api'}/sap-assessments/`;
    const outcomeStudio = window.createSapOutcomes({ ...ui, labels: L.outcomes });
    const coursework = window.createSapCoursework({ ...ui, labels: L.coursework });
    const policyStudio = window.createSapPolicies({ ...ui, labels: L.policy_rules });
    let serial = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = s => node('p', { class: 'mb-2 text-break' }, String(s));
    const card = (title, ...items) => node('section', { class: 'card bg-white border mb-3' }, node('div', { class: 'card-body text-break' },
        node('h3', { class: 'h6' }, title), ...items));
    const allowed = p => ui.staff && ui.can(p);
    const decimal = n => n === null ? L.unavailable : (n / 1000).toFixed(3).replace(/\.?0+$/, '');
    async function call(body, path = '', method = 'GET', data) {
        try { return await request(base + path, method, data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status) && body.isConnected) body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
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
    async function list(student = null, back = () => {}, after = null) {
        const body = ui.open(student ? L.title : L.policies);
        body.append(button(student ? (ui.staff ? L.back_record : L.back_progress) : L.back_workspace, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const qs = new URLSearchParams();
        if (student) qs.set('student_id', student);
        if (after) qs.set('after', after);
        const r = await call(body, `?${qs}`);
        if (!body.isConnected) return;
        const again = () => list(student, back, after);
        if (!student && ui.staff) body.append(button(L.policy_rules.schedules, () => policyStudio.programs(again), 'calendar3'));
        if (student && outcomeStudio) body.append(button(L.outcomes.title, () => outcomeStudio.list(student, again), 'journal-check'));
        if (allowed(student ? 'sis:aid:sap:evaluate' : 'sis:aid:sap:manage')) body.append(button(student ? L.evaluate : L.publish, () => edit(student, null, again), 'plus-circle'));
        if (!r.items.length) body.append(text(L.empty));
        for (const item of r.items) body.append(details(ui.staff ? item.definition : item.current), button(L.view, () => show(item.id, again), 'eye'));
        if (r.next_after) body.append(button(L.next, () => list(student, back, r.next_after), 'chevron-right'));
    }
    async function show(id, back) {
        const body = ui.open(L.title); body.append(button(L.back_list, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const r = await call(body, `${encodeURIComponent(id)}/`);
        if (!body.isConnected) return;
        const d = ui.staff ? r.definition : r.current;
        if (d.kind === 'schedule') return policyStudio.schedule(d.program, back);
        const again = () => show(id, back);
        body.append(details(d));
        if (r.sources_current === false) body.append(node('p', { class: 'alert alert-warning', role: 'status' }, L.policy_rules.changed));
        if (outcomeStudio && d.kind === 'student') body.append(button(L.outcomes.title, () => outcomeStudio.list(d.student_id || ui.student, again), 'journal-check'));
        if (ui.staff) {
            if (allowed(d.kind === 'policy' ? 'sis:aid:sap:manage' : 'sis:aid:sap:evaluate')) body.append(button(
                d.kind === 'policy' ? L.revise : d.voided ? L.replace : L.correct, () => edit(d.student_id || null, r, () => show(id, back)), 'pencil-square'));
            if (d.kind === 'student' && !d.voided && allowed('sis:aid:sap:evaluate')) body.append(button(L.void, () => edit(d.student_id, r, () => show(id, back), true), 'x-circle'));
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
            for (const item of r.items) control.append(node('option', { value: item.id, 'data-program': item.program_id || '' },
                item.code || `${item.program.code} · ${item.status} · ${item.id.slice(-6)}`));
            if (r.next_after) {
                const more = button(L.next, async () => { await load(r.next_after); more.remove(); }, 'chevron-right'); form.append(more);
            }
        }
        await load(); return control;
    }
    async function edit(student, old, back, voided = false) {
        const d = old?.definition, body = ui.open(student ? L.evaluate : L.policies);
        body.append(button(d ? (student ? L.back_assessment : L.back_policy) : L.back_list, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const form = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        const controls = {}, scaled = new Set();
        let courseworkValues = () => ({});
        let policyValues = () => ({}), selectionValues = () => ({});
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
                controls.term_id = await choices(body, form, 'terms');
            }
            const policy = select(form, L.policy, []), policies = new Map();
            if (d) { policies.set(`${d.policy.id}:${d.policy.version}`, { id: d.policy.id, version: d.policy.version, definition: d.policy.definition }); }
            async function load(after = null) {
                const r = await call(body, after ? `?after=${encodeURIComponent(after)}` : '');
                if (!body.isConnected) return;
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
        const review = node('div', { 'aria-live': 'polite' }), submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
        form.append(submit); let generation = 0;
        function invalidate() { ++generation; review.replaceChildren(); }
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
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
        form.addEventListener('submit', e => {
            e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const draft = value(), current = ++generation; review.replaceChildren();
                const r = await call(body, 'review/', 'POST', draft);
                if (!body.isConnected || current !== generation) return;
                const accept = button(L.confirm, async () => {
                    if (current !== generation) return;
                    try {
                        const saved = await call(body, 'confirm/', 'POST', { ...draft, id: r.proposal.id,
                            operation_id: r.operation_id, review_token: r.review_token });
                        if (body.isConnected) { if (old) await back(); else await show(saved.id, back); }
                    } catch (error) { invalidate(); throw error; }
                }, 'check2-circle');
                review.replaceChildren(details(r.proposal.definition), ...(student ? [standards(r.proposal.definition.policy.definition), text(`${L.publication}: ${r.proposal.definition.policy.version}`)] : []), text(reason.value), accept);
            }, submit);
        });
        if (body.isConnected) body.append(form, review);
    }
    return { list, show };
};
