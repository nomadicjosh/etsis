'use strict';

window.createFinalGradeReceipts = function ({ node, button, request, recordSummary, section, student,
    enrollment, credit, labels: t, guard, root }) {
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const validUnits = value => value === null || value && Number.isInteger(value.previous_attempted_milli)
        && value.previous_attempted_milli >= 0 && value.previous_attempted_milli <= 2147483646
        && Number.isInteger(value.attempted_milli) && value.attempted_milli >= 0 && value.attempted_milli <= 999999
        && value.previous_attempted_milli !== value.attempted_milli;
    const gradeCode = value => typeof value === 'string' && value.trim() !== '' && value.length <= 64;
    const currentValid = data => data.current && Number.isSafeInteger(data.current.version)
        && data.current.version >= data.version && (data.current.grade_code === null || gradeCode(data.current.grade_code))
        && Number.isInteger(data.current.attempted_milli) && data.current.attempted_milli >= 0
        && data.current.attempted_milli <= 2147483646
        && (data.action === 'requested'
            ? ['pending', 'approved', 'rejected', 'cancelled'].includes(data.current.request_status)
                && (data.current.request_status === 'pending' || data.current.version > data.version)
            : data.current.request_status === null);
    const matches = (data, review) => data.action === (review.requires_approval ? 'requested'
        : review.amendment ? 'corrected' : 'posted') && data.grade_code === review.grade.code
        && data.version === review.expected_version + (review.baseline ? 2 : 1)
        && Date.parse(data.effective_at) === Date.parse(review.effective_at)
        && data.credit_unit_correction?.attempted_milli === review.credit_unit_correction?.attempted_milli
        && data.credit_unit_correction?.previous_attempted_milli === review.credit_unit_correction?.previous_attempted_milli;
    async function read(reference, review = null) {
        let data;
        try {
            data = await request('/sis/sections/' + section + '/students/' + student + '/final-grade-receipt/',
                'POST', { enrollment_id: enrollment, operation_id: reference });
        } catch (error) {
            // The selected enrollment no longer matches the protected grade history.
            if (error.status === 409) throw Object.assign(new Error(), { status: 403 });
            throw error;
        }
        if (!id(reference) || data?.operation_id !== reference || data.student_id !== student || data.section_id !== section
            || data.enrollment_id !== enrollment || !id(credit) || data.credit_id !== credit
            || !['posted', 'corrected', 'requested'].includes(data.action)
            || !Number.isSafeInteger(data.version) || data.version < 1
            || !gradeCode(data.grade_code) || !currentValid(data)
            || typeof data.effective_at !== 'string' || !Number.isFinite(Date.parse(data.effective_at))
            || !validUnits(data.credit_unit_correction) || data.action === 'posted' && data.credit_unit_correction !== null
            || review && !matches(data, review)) throw Object.assign(new Error(), { status: 403 });
        return data;
    }
    function show(target, data, done, label) {
        const title = node('h3', { class: 'h5', tabindex: '-1' }, t['posting_' + data.action]);
        const units = data.credit_unit_correction;
        const current = data.current;
        target.replaceChildren(title, node('p', {}, data.action === 'requested' ? t.posting_request_help : t.resolution_help),
            recordSummary([[t.posting_reference, data.operation_id], [t.posting_grade, data.grade_code],
                [t.posting_effective, data.effective_at],
                ...(units ? [[t.posting_units, units.previous_attempted_milli / 1000 + ' → ' + units.attempted_milli / 1000]] : [])]),
            node('section', { class: 'record-section', 'aria-label': t.posting_current },
                node('h4', { class: 'h6' }, t.posting_current),
                recordSummary([[t.posting_current_grade, current.grade_code ?? t.posting_no_current_grade],
                    [t.posting_current_units, current.attempted_milli / 1000],
                    ...(current.request_status ? [[t.posting_current_request, current.request_status === 'pending'
                        ? t.posting_pending : t['resolution_' + current.request_status]]] : [])])),
            button(label, done));
        title.focus();
    }
    function finder() {
        const panel = node('div', { class: 'my-2 text-break' });
        const open = button(t.posting_find, () => {
            const field = node('input', { id: 'final-grade-reference', type: 'text', class: 'form-control',
                required: true, maxlength: 26, autocomplete: 'off', spellcheck: 'false' });
            const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, t.posting_check);
            const status = node('p', { role: 'status', tabindex: '-1' });
            const close = () => { panel.replaceChildren(open); open.focus(); };
            const form = node('form', {}, node('label', { for: field.id, class: 'form-label' }, t.posting_reference),
                field, status, submit, button(t.posting_close, close));
            const active = () => form.isConnected && window.privateWorkflowActive(root);
            const fail = message => { status.setAttribute('role', 'alert'); status.textContent = message; status.focus(); };
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!active() || submit.disabled) return;
                const ref = field.value.trim().toUpperCase();
                if (!id(ref)) { fail(t.posting_invalid); return; }
                field.value = ref;
                field.disabled = submit.disabled = true;
                status.setAttribute('role', 'status');
                status.textContent = t.posting_loading;
                status.focus();
                try {
                    const receipt = await guard(async () => {
                        try { return await read(ref); }
                        catch (error) {
                            if (error.status === 404) throw new Error();
                            throw error;
                        }
                    });
                    if (active() && receipt) show(panel, receipt, close, t.posting_close);
                } catch {
                    if (active()) fail(t.posting_failed);
                } finally { field.disabled = submit.disabled = false; }
            });
            panel.replaceChildren(form);
            field.focus();
        });
        panel.append(open);
        return panel;
    }
    return { read, show, finder };
};
