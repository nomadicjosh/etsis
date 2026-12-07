/* Working minutes are separate from retained offering calculations and student facts. */
window.createSectionContactHours = function (ui) {
    'use strict';
    const { node, request, task, openDrawer } = ui;
    const L = JSON.parse(document.getElementById('section-contact-labels').textContent);
    const common = JSON.parse(document.getElementById('registration-change-labels').textContent);
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const integer = (value, maximum) => Number.isSafeInteger(value) && value >= 0 && value <= maximum;
    const version = value => integer(value, 2147483646);
    const policy = (unit, rounding, reference, number) => integer(unit, 120) && unit > 0 && ['nearest', 'down', 'up'].includes(rounding)
        && version(number) && (number === 0 ? reference === null && unit === 50 && rounding === 'nearest' : id(reference));
    const calculate = (minutes, unit, rounding) => rounding === 'down' ? Math.floor(minutes * 1000 / unit)
        : rounding === 'up' ? Math.floor((minutes * 1000 + unit - 1) / unit) : Math.floor((minutes * 2000 + unit) / (unit * 2));
    const snapshot = value => value && Object.keys(value).length === 6 && integer(value.weekly_instruction_minutes, 10080)
        && policy(value.unit_minutes, value.rounding, value.policy_publication_id, value.policy_version)
        && value.weekly_contact_milli === calculate(value.weekly_instruction_minutes, value.unit_minutes, value.rounding);
    const sourceValid = data => data && typeof data.section_code === 'string' && [...data.section_code].length <= 2000 && version(data.version)
        && (data.weekly_minutes === null || integer(data.weekly_minutes, 10080)) && (data.version > 0 || data.weekly_minutes === null)
        && data.policy && policy(data.policy.unit_minutes, data.policy.rounding, data.policy.publication_id, data.policy.version)
        && (data.weekly_minutes === null ? data.calculation === null : snapshot(data.calculation) && data.calculation.weekly_instruction_minutes === data.weekly_minutes
            && data.calculation.unit_minutes === data.policy.unit_minutes && data.calculation.rounding === data.policy.rounding
            && data.calculation.policy_publication_id === data.policy.publication_id && data.calculation.policy_version === data.policy.version)
        && typeof data.selected_recorded === 'boolean' && (data.selected_recorded ? data.selected === null || snapshot(data.selected) : data.selected === null);
    const heading = label => node('h3', { class: 'h5 text-break', tabindex: '-1' }, label);
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    function details(value, recorded = true) {
        if (!recorded) return node('p', {}, L.not_recorded);
        if (value === null) return node('p', {}, L.unknown);
        if (!snapshot(value)) return node('p', {}, L.unavailable);
        return node('div', {}, node('p', {}, L.calculation.replace('{hours}', (value.weekly_contact_milli / 1000).toFixed(3))
            .replace('{minutes}', value.weekly_instruction_minutes)), node('p', { class: 'form-text' }, L.applied
            .replace('{unit}', value.unit_minutes).replace('{rounding}', L[value.rounding])), node('p', { class: 'form-text' },
            value.policy_version ? L.policy_version.replace('{version}', value.policy_version) : L.default_policy));
    }
    let session = null;
    function open(section, back, editable = true) {
        if (!id(section.id) || session && !session.beforeLeave()) return;
        session?.dispose();
        let source = null, raw = null, needsRead = false, uncertain = false, saving = false, acknowledged = null;
        session = window.createRegistrationChangeSession({ node, request, task, open: () => openDrawer(L.title, L.eyebrow),
            labels: { ...common, pending: L.saving }, clear: () => { source = null; raw = null; acknowledged = null; needsRead = uncertain = saving = false; },
            onDenied: () => {
                if (!back) return;
                const exit = node('button', { type: 'button', class: 'btn btn-outline-primary' }, L.back);
                exit.addEventListener('click', () => { if (exit.isConnected && window.privateWorkflowActive(exit)) task(back, exit); }); session.root.append(exit);
            },
        }, L.title);
        const s = session, base = `/sis/sections/${section.id}/contact-hours/`;
        const action = (turn, label, run) => s.button(label, () => { if (s.current(turn)) return run(); });
        const leave = () => { if (s.beforeLeave()) { s.dispose(); return back?.(); } };
        const desired = () => raw === '' ? null : /^\d{1,5}$/.test(raw) && Number(raw) <= 10080 ? Number(raw) : undefined;
        const matches = () => desired() === source.weekly_minutes;
        const notice = () => acknowledged ? L.acknowledged : uncertain ? L.uncertain : L.changed;
        async function read(mode = 'open') {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = action(turn, L.retry_read, () => read(mode)); retry.disabled = true;
            s.root.replaceChildren(s.status, ...(acknowledged ? [node('p', { class: 'alert alert-info text-break' }, L.acknowledged)] : []),
                actions(retry, ...(source || back ? [action(turn, source && editable ? L.return_draft : L.back, source && editable ? () => edit() : leave)] : []))); s.announce(L.loading);
            try {
                const result = await request(base);
                if (!s.current(turn)) return;
                if (!sourceValid(result) || acknowledged && (result.version < acknowledged.version + 1
                    || result.version === acknowledged.version + 1 && result.weekly_minutes !== acknowledged.weekly_minutes)) { s.deny(); return; }
                if (!editable) { source = result; edit(); }
                else if (mode === 'open') { source = result; raw = result.weekly_minutes === null ? '' : String(result.weekly_minutes); needsRead = uncertain = false; edit(); }
                else if (mode === 'acknowledged' && result.weekly_minutes === acknowledged.weekly_minutes) { source = result; needsRead = uncertain = false; edit(L.saved); }
                else comparison(result);
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny(); else s.announce(L.read_failed, true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function edit(message = '', alert = false) {
            const turn = s.next(); if (turn === null || !s.live() || !source) return;
            const content = [s.status, heading(source.section_code), node('p', {}, L.help), heading(L.working), details(source.calculation),
                heading(L.selected), details(source.selected, source.selected_recorded)];
            if (editable) {
                const input = node('input', { id: 'section-contact-minutes', type: 'number', class: 'form-control', min: '0', max: '10080', step: '1',
                    inputmode: 'numeric', 'aria-describedby': 'section-contact-help' }); input.value = raw;
                const save = node('button', { type: 'submit', class: 'btn btn-primary' }, L.save);
                const publish = ui.publish ? action(turn, L.publish, () => { if (!needsRead && matches()) { s.dispose(); return ui.publish(section, () => open(section, back, editable)); } }) : null;
                const fields = node('fieldset', { class: 'record-form-section' }, node('legend', { class: 'h5' }, L.form),
                    node('label', { for: input.id, class: 'form-label' }, L.minutes), input, node('p', { id: 'section-contact-help', class: 'form-text' }, L.input_help));
                const form = node('form', { class: 'record-form', 'aria-label': L.form }, fields, node('p', { class: 'form-text' }, L.current_policy
                    .replace('{unit}', source.policy.unit_minutes).replace('{rounding}', L[source.policy.rounding])),
                actions(save, ...(publish ? [publish] : []), action(turn, L.compare, () => read('compare'))));
                const sync = () => { save.disabled = saving || needsRead || matches(); if (publish) publish.disabled = saving || needsRead || !matches(); };
                input.addEventListener('input', () => { if (s.current(turn) && !saving) { raw = input.value; sync(); if (!needsRead) s.announce(''); } });
                form.addEventListener('submit', event => {
                    event.preventDefault(); if (!s.current(turn) || saving || needsRead || matches() || !form.reportValidity()) return;
                    const minutes = desired(); if (minutes === undefined) { s.announce(L.invalid, true); return; }
                    const original = { weekly_minutes: minutes, version: source.version };
                    task(async () => {
                        if (!s.current(turn)) return;
                        acknowledged = null; saving = true; fields.disabled = true; save.disabled = true; if (publish) publish.disabled = true; s.announce(L.saving);
                        try {
                            const result = await s.work(() => request(base, 'POST', structuredClone(original)));
                            if (!s.current(turn)) return;
                            if (!result || result.status !== 'saved') { s.deny(); return; }
                            acknowledged = original; needsRead = true; uncertain = saving = false;
                            await read('acknowledged');
                        } catch (error) {
                            if (!s.current(turn)) return;
                            if ([401, 403, 404].includes(error.status)) s.deny();
                            else { needsRead = true; uncertain = ![400, 409, 410, 422].includes(error.status); saving = false; edit(notice(), true); }
                        }
                    }, save);
                });
                content.push(form);
                sync();
            } else content.push(node('p', { class: 'form-text' }, L.read_only), actions(action(turn, L.refresh, () => read())));
            if (back) content.push(actions(action(turn, L.back, leave)));
            s.root.replaceChildren(...content); s.announce(message || (needsRead ? notice() : ''), alert);
        }
        function comparison(current) {
            const turn = s.next(); if (turn === null || !s.live()) return;
            needsRead ||= current.version !== source.version;
            const summary = node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': L.your_draft }, heading(L.your_draft),
                node('p', {}, raw === '' ? L.unknown : L.raw.replace('{minutes}', raw)));
            s.root.replaceChildren(s.status, heading(L.compare), ...(acknowledged ? [node('p', { class: 'alert alert-info' }, L.acknowledged)]
                : uncertain ? [node('p', { class: 'alert alert-info' }, L.observed)] : []),
                node('section', { class: 'record-section border rounded p-3 mb-3 text-break', 'aria-label': L.current }, heading(L.current), details(current.calculation)), summary,
                heading(L.selected), details(current.selected, current.selected_recorded), actions(
                    action(turn, L.adopt, () => { source = current; needsRead = uncertain = false; edit(L.verified); }),
                    action(turn, L.replace, () => { source = current; raw = current.weekly_minutes === null ? '' : String(current.weekly_minutes); needsRead = uncertain = false; edit(L.replaced); }),
                    action(turn, L.return_draft, () => edit())));
            s.announce('');
        }
        s.begin(() => read());
    }
    return { open, details };
};
