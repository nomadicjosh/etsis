window.createSapCoursework = function (ui) {
    'use strict';
    const { node, task, labels: L } = ui;
    let serial = 0;
    const decimal = n => n === null ? L.unavailable : (n / 1000).toFixed(3).replace(/\.?0+$/, '');
    const text = s => node('p', { class: 'mb-2 text-break' }, String(s));
    function check(form, label, checked = false) {
        const id = `sap-work-${++serial}`, input = node('input', { id, type: 'checkbox', class: 'form-check-input', checked });
        form.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' }, label)));
        return input;
    }
    function details(e) {
        const section = node('section', { class: 'card card-body bg-white border mb-3' }, node('h3', { class: 'h6' }, L.title));
        const totals = e.totals;
        section.append(text(`${L.attempted}: ${decimal(totals.attempted_milli)}`), text(`${L.completed}: ${decimal(totals.completed_milli)}`),
            text(`${L.gpa}: ${decimal(totals.gpa_milli)}`), text(`${L.gpa_credits}: ${decimal(totals.gpa_credits_milli)}`),
            text(`${L.transfers}: ${decimal(totals.transfer_milli)}`));
        if (e.calculated_on) section.append(text(`${L.calculated_on}: ${e.calculated_on}`));
        if (e.rows) {
            const history = node('details', {}, node('summary', { class: 'fw-semibold mb-3' }, `${L.review_records} (${e.rows.length})`));
            for (const row of e.rows) history.append(node('section', { class: 'border rounded p-3 mb-2 text-break' },
                node('h4', { class: 'h6' }, `${row.course_code} · ${row.course_title}`), text(`${row.period.code} · ${L[row.origin]}`),
                text(L[row.disposition]), text(`${L.recorded_attempted}: ${decimal(row.attempted_milli)}`),
                text(`${L.recorded_completed}: ${decimal(row.completed_milli)}`), text(`${L.grade}: ${row.grade?.code || L.unavailable}`),
                text(`${L.gpa_treatment}: ${L['gpa_' + (totals.gpa_treatment?.[row.id] || 'not_included')]}`)));
            section.append(history, text(`${L.removed}: ${e.references.filter(r => r.removed).length}`));
        }
        return section;
    }
    function policy(form, d, controls, select) {
        controls.coursework_enabled = check(form, L.enable, !!d?.coursework);
        const fields = { repeat_completed: ['all_eligible', 'highest_earned'],
            repeat_gpa: ['all_eligible', 'highest_grade', 'latest_eligible'], withdrawal_gpa: ['exclude', 'published'] };
        const children = [];
        for (const [key, choices] of Object.entries(fields)) {
            const control = select(form, L[key], choices.map(value => ({ value, label: L[value] })), d?.coursework?.[key] || '');
            controls[key] = control; children.push(control);
        }
        form.append(text(L.policy_help));
        function sync() {
            for (const control of children) {
                control.disabled = !controls.coursework_enabled.checked; control.required = !control.disabled;
                control.parentElement.hidden = control.disabled;
            }
        }
        controls.coursework_enabled.addEventListener('change', sync); sync();
    }
    function policyDetails(p) {
        const rules = p.coursework;
        if (!rules) return text(L.not_enabled);
        return node('section', { class: 'card card-body bg-white border mb-3' }, node('h3', { class: 'h6' }, L.title),
            ...['repeat_completed', 'repeat_gpa', 'withdrawal_gpa'].map(key => text(`${L[key]}: ${L[rules[key]]}`)),
            text(L.policy_help));
    }
    function measurements({ form, body, student, d, voided, controls, policies, call, selectionValues }) {
        const enabled = check(form, L.use, !!d?.coursework), qualified = check(form, L.qualify);
        let hash = voided ? d?.coursework?.source_hash : null, revision = 0;
        const preview = node('div', { 'aria-live': 'polite' });
        const calculate = node('button', { type: 'button', class: 'btn btn-outline-primary mb-3' },
            node('i', { class: 'bi bi-calculator me-2', 'aria-hidden': 'true' }), L.calculate);
        const help = text(L.measure_help); form.append(help, calculate, preview);
        function reset(clear = false) {
            ++revision; hash = null; qualified.checked = false; preview.replaceChildren();
            if (clear && enabled.checked) for (const key of ['attempted_milli', 'completed_milli', 'gpa_milli']) controls[key].value = '';
        }
        function sync() {
            const available = !!policies.get(controls.policy.value)?.definition.coursework;
            enabled.disabled = voided || !available;
            if (!available) enabled.checked = false;
            for (const key of ['attempted_milli', 'completed_milli', 'gpa_milli']) controls[key].readOnly = voided || enabled.checked;
            controls.evaluated_on.readOnly = voided || enabled.checked;
            qualified.required = enabled.checked; qualified.disabled = voided || !enabled.checked;
            qualified.parentElement.hidden = !enabled.checked;
            calculate.hidden = voided || !enabled.checked; help.hidden = !enabled.checked;
        }
        for (const key of ['pursuit_id', 'term_id', 'policy']) controls[key].addEventListener?.('change', () => { reset(true); sync(); });
        enabled.addEventListener('change', () => { reset(); sync(); });
        calculate.addEventListener('click', () => task(async () => {
            reset(); form.dispatchEvent(new Event('input', { bubbles: true }));
            const n = revision, [policy_id, version] = controls.policy.value.split(':');
            if (!policy_id || !controls.pursuit_id.value || !controls.term_id.value) throw new Error(L.choose_scope);
            const evidence = await call(body, 'coursework/', 'POST', { ...selectionValues(), student_id: student,
                pursuit_id: controls.pursuit_id.value, term_id: controls.term_id.value, policy_id, policy_version: Number(version) });
            if (!body.isConnected || n !== revision || !enabled.checked) return;
            if (!ui.verifyScope(body, evidence, student, controls, { policy_id, policy_version: Number(version) })) return;
            hash = evidence.source_hash;
            controls.evaluated_on.value = evidence.calculated_on;
            for (const key of ['attempted_milli', 'completed_milli', 'gpa_milli']) {
                controls[key].value = evidence.totals[key] === null ? '' : decimal(evidence.totals[key]);
            }
            preview.replaceChildren(details(evidence)); form.dispatchEvent(new Event('input', { bubbles: true }));
        }, calculate));
        if (voided && d.coursework) { qualified.checked = true; preview.append(details(d.coursework)); }
        sync();
        const values = () => {
            if (!enabled.checked) return {};
            if (!hash) throw new Error(L.calculate_first);
            return { coursework_hash: hash, source_qualified: qualified.checked };
        };
        values.refresh = () => { if (!voided) reset(); };
        return values;
    }
    return { details, policy, policyDetails, measurements };
};
