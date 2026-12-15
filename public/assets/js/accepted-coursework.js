/* Frozen score inputs for a selected final-grade decision. Never query current assignment settings. */
window.createAcceptedScoreReview = function (ui) {
    'use strict';
    const { node, button, root, labels, request, guard, student, enrollment, credit, section } = ui;
    const panel = node('section', { hidden: true, class: 'border rounded p-3 my-3 text-break' });
    const format = (key, values) => labels[key].replace(/\{(\w+)\}/g, (_, key) => String(values[key]));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const points = n => (n / 100).toFixed(2);
    const amount = n => Number.isInteger(n) && n >= 0 && n <= 1000000;
    const valid = (value, decision, page, assignment) => value?.student_id === student && value.section_id === section
        && value.enrollment_id === enrollment && value.credit_id === credit && value.decision === decision
        && value.assignment_id === assignment && Number.isInteger(value.total) && value.total > 0 && value.total <= 500
        && Array.isArray(value.items)
        && (assignment ? value.page === null && value.items.length <= 1
            && value.items.every(row => row?.assignment_id === assignment)
            : value.page === page && value.items.length > 0
                && value.items.length === Math.min(25, value.total - (page - 1) * 25))
        && value.items.every(row => id(row?.assignment_id) && amount(row.possible_hundredths)
            && amount(row.bonus_hundredths) && amount(row.possible_hundredths + row.bonus_hundredths)
            && row.possible_hundredths + row.bonus_hundredths > 0
            && (row.earned_hundredths === null || amount(row.earned_hundredths)
                && row.earned_hundredths <= row.possible_hundredths + row.bonus_hundredths)
            && typeof row.excused === 'boolean' && Number.isInteger(row.version) && row.version >= 0 && row.version <= 2147483646)
        && new Set(value.items.map(row => row.assignment_id)).size === value.items.length;
    let serial = 0, opener = null;
    function close() {
        serial++;
        panel.hidden = true;
        panel.replaceChildren();
        opener.setAttribute('aria-expanded', 'false');
        opener.focus();
        opener = null;
    }
    function line(row) {
        const facts = [
            format('accepted_assignment', { id: row.assignment_id }),
            row.earned_hundredths === null ? labels.accepted_ungraded
                : format('accepted_earned', { value: points(row.earned_hundredths) }),
            row.possible_hundredths === 0 ? labels.accepted_bonus_only
                : format('accepted_possible', { value: points(row.possible_hundredths) }),
            format('accepted_bonus', { value: points(row.bonus_hundredths) }),
            ...(row.excused ? [labels.accepted_excused] : []),
            format('accepted_version', { version: row.version }),
        ];
        return node('li', { class: 'mb-2' }, facts.join(' · '));
    }
    function lookup(decision, page, current, assignment) {
        const field = node('input', { type: 'text', class: 'form-control', autocomplete: 'off', spellcheck: 'false',
            maxlength: 26, id: 'saved-assignment-' + credit + '-' + decision });
        field.value = assignment || '';
        const error = node('p', { role: 'alert', hidden: true, class: 'text-danger', id: field.id + '-error' });
        const form = node('form', { class: 'mb-3' },
            node('label', { for: field.id, class: 'form-label' }, labels.accepted_reference), field, error,
            node('button', { type: 'submit', class: 'btn btn-outline-primary' }, labels.accepted_find));
        field.addEventListener('input', () => {
            field.removeAttribute('aria-invalid');
            field.removeAttribute('aria-describedby');
            error.textContent = '';
            error.hidden = true;
        });
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!current() || !panel.contains(form)) return;
            const reference = field.value.trim().toUpperCase();
            if (!id(reference)) {
                field.setAttribute('aria-invalid', 'true');
                field.setAttribute('aria-describedby', error.id);
                error.hidden = false;
                error.textContent = labels.accepted_invalid;
                field.focus();
                return;
            }
            void load(decision, page, reference);
        });
        return form;
    }
    async function load(decision, page, assignment) {
        const turn = ++serial;
        const current = () => turn === serial && panel.isConnected && window.privateWorkflowActive(root);
        const action = (label, run) => button(label, () => current() && run());
        const title = format('accepted_title', { decision });
        const status = node('p', { role: 'status', tabindex: '-1' }, labels.accepted_loading);
        panel.hidden = false;
        panel.setAttribute('aria-label', title);
        panel.replaceChildren(node('h3', { class: 'h5' }, title), node('p', {}, labels.accepted_help),
            status, action(labels.accepted_close, close));
        status.focus();
        try {
            const result = await guard(async () => {
                const data = await request(`/sis/sections/${section}/students/${student}/accepted-scores/`, 'POST', {
                    enrollment_id: enrollment, credit_id: credit, decision, ...(assignment ? { assignment_id: assignment } : { page }),
                });
                if (current() && !valid(data, decision, page, assignment)) throw Object.assign(new Error(), { status: 403 });
                return data;
            });
            if (!current() || !result) return;
            panel.append(lookup(decision, page, current, assignment));
            if (assignment) {
                status.textContent = result.items.length ? format('accepted_found', { decision }) : labels.accepted_missing;
                if (result.items.length) panel.append(node('ul', {}, line(result.items[0])));
                panel.append(action(format('accepted_back', { page }), () => load(decision, page)));
                return;
            }
            status.textContent = format('accepted_page', { page, pages: Math.ceil(result.total / 25), total: result.total });
            panel.append(node('ol', { start: (page - 1) * 25 + 1 }, ...result.items.map(line)));
            if (page > 1) panel.append(action(labels.accepted_previous, () => load(decision, page - 1)));
            if (page * 25 < result.total) panel.append(action(labels.accepted_next, () => load(decision, page + 1)));
        } catch (error) {
            if (!current()) return;
            if (error.status === 409) return ui.changed();
            status.setAttribute('role', 'alert');
            status.textContent = labels.accepted_failed;
            panel.append(action(labels.accepted_retry, () => load(decision, page, assignment)));
        }
    }
    function toggle(decision) {
        if (![student, enrollment, credit, section].every(id) || !Number.isInteger(decision) || decision < 1) return null;
        const control = button(format('accepted_open', { decision }), () => {
            if (!control.isConnected || !window.privateWorkflowActive(root)) return;
            if (opener === control) return close();
            opener?.setAttribute('aria-expanded', 'false');
            opener = control;
            opener.setAttribute('aria-expanded', 'true');
            return load(decision, 1);
        });
        control.setAttribute('aria-expanded', 'false');
        return control;
    }
    return { panel, toggle };
};
