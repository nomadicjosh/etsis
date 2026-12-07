/* Ordinary policy saves recover through explicit current-source comparison, without invented receipts. */
window.createAdmissionPolicy = function (ui) {
    'use strict';
    const { node, request, task, notify } = ui;
    const labels = JSON.parse(document.getElementById('admission-policy-recovery-labels').textContent);
    const T = (message, values = {}) => (labels[message] || message).replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const areas = {
        checklist: { title: T('Acceptance checklist'), label: T('Require checklist completion before acceptance'), key: 'required',
            help: T('Needed items must be Complete or Not needed. If no items are needed, save casework as Done to record that review. Earlier admissions decisions remain unchanged.'), save: T('Save checklist policy') },
        answers: { title: T('Application revisions'), label: T('When applicants may revise answers'), key: 'mode',
            help: T('Each resubmission retains earlier answers and uses the original form. Accepted, rejected, withdrawn and matriculated applications cannot be edited.'), save: T('Save revision policy'),
            choices: [['request', T('Only after staff request corrections')], ['before_decision', T('Anytime before an admissions decision')]] },
        offers: { title: T('Offer acceptance'), label: T('Require applicant acceptance before matriculation'), key: 'require_acceptance',
            help: T('New offers retain this policy. Issued letters and completed matriculations stay unchanged.'), save: T('Save offer policy') },
        withdrawals: { title: T('Applicant withdrawal'), label: T('How applicants may withdraw'), key: 'mode',
            help: T('Applies before matriculation. Pending requests pause matriculation and offer responses. Applicants may cancel an existing request even if the policy changes.'), save: T('Save withdrawal policy'),
            choices: [['request', T('Request staff approval')], ['direct', T('Withdraw immediately')], ['staff_only', T('Staff only')]] },
    };
    const revision = value => Number.isSafeInteger(value) && value >= 0 && value <= 2000000000;
    const valid = (area, value) => value && Object.keys(value).length === 2 && revision(value.revision)
        && (areas[area].choices ? areas[area].choices.some(([key]) => key === value.mode) : typeof value[areas[area].key] === 'boolean');
    const validAll = value => value && Object.keys(value).length === 4 && Object.keys(areas).every(area => valid(area, value[area]));
    const actions = (...controls) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...controls);
    return { mount(container) {
        const host = node('div', { class: 'admission-policy-stack' }); container.append(host);
        let source = null, busy = false, dismissed = false;
        const drafts = new Map(), needsRead = new Set(), tickets = new Map(), controls = new Map();
        const s = window.createRegistrationChangeSession({ node, request, task: run => task(run), open: () => host,
            clear: () => { source = null; drafts.clear(); needsRead.clear(); tickets.clear(); controls.clear(); busy = false;
                surface?.removeEventListener('hide.bs.offcanvas', leaving); },
            onDenied: () => host.append(node('p', {}, T('Admissions policies are no longer available with your current access.'))),
        }, T('Admissions policy'));
        const surface = host.closest('#record-drawer');
        const dirty = () => source && [...drafts].some(([area, value]) => value !== source[area][areas[area].key] || needsRead.has(area));
        function beforeLeave() {
            if (!s.live() || dismissed) return true;
            if (!s.beforeLeave() || busy) return false;
            if (dirty() && !window.confirm(T('Leave the unsaved policy changes?'))) return false;
            dismissed = true; return true;
        }
        const leaving = event => { if (!beforeLeave()) event.preventDefault(); };
        surface?.addEventListener('hide.bs.offcanvas', leaving);
        const button = (label, run) => s.button(label, run);
        function sync() {
            for (const [area, view] of controls) {
                view.save.disabled = busy || needsRead.has(area) || drafts.get(area) === source[area][areas[area].key];
                view.compare.disabled = busy;
                for (const control of view.comparison.querySelectorAll('button')) control.disabled = busy;
            }
        }
        const describe = (area, value) => areas[area].choices ? areas[area].choices.find(([key]) => key === value)[1] : value ? T('Required') : T('Not required');
        const announce = (area, message, alert = false) => {
            const status = controls.get(area)?.status; if (!status) return;
            status.textContent = message; status.setAttribute('role', alert ? 'alert' : 'status');
            if (alert && s.live()) status.focus({ preventScroll: true });
        };
        async function load() {
            const turn = s.next(); if (turn === null || !s.live()) return;
            const retry = button(T('Retry loading admissions policies'), load); retry.disabled = true;
            host.replaceChildren(s.status, retry); s.announce(T('Loading admissions policies…'));
            try {
                const data = await request('/sis/admission-policy/');
                if (!s.current(turn)) return;
                if (!validAll(data)) { s.deny(); return; }
                source = data; for (const area of Object.keys(areas)) drafts.set(area, data[area][areas[area].key]);
                render();
            } catch (error) {
                if (!s.current(turn)) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else s.announce(T('Admissions policies could not be read. Retry this read to continue.'), true);
            } finally { if (s.current(turn)) retry.disabled = false; }
        }
        function render() {
            const turn = s.next(); if (turn === null || !s.live() || !source) return;
            controls.clear(); host.replaceChildren(s.status, node('p', { class: 'form-text' },
                T('Set the institution’s rules for checklist completion, applicant answers, offer acceptance and withdrawal. Save each policy separately. Earlier decisions and issued offers keep their recorded policy.')));
            s.announce('');
            for (const [area, definition] of Object.entries(areas)) {
                const form = node('form', { class: 'record-form admission-policy-form' });
                const group = node('fieldset', { class: 'record-form-section' }, node('legend', {}, definition.title));
                const input = definition.choices ? node('select', { id: `admission-policy-${area}`, class: 'form-select' },
                    ...definition.choices.map(([value, label]) => node('option', { value }, label)))
                    : node('input', { id: `admission-policy-${area}`, type: 'checkbox', class: 'form-check-input' });
                if (definition.choices) input.value = drafts.get(area); else input.checked = drafts.get(area);
                input.setAttribute('aria-describedby', `${input.id}-help`);
                const label = node('label', { for: input.id, class: definition.choices ? 'form-label' : 'form-check-label' }, definition.label);
                if (definition.choices) group.append(label, input); else group.append(node('div', { class: 'form-check mb-3' }, input, label));
                group.append(node('p', { id: `${input.id}-help`, class: 'form-text' }, definition.help));
                const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1', class: 'form-text admission-policy-state text-break' });
                const comparison = node('section', { 'aria-label': T('Current policy comparison'), class: 'text-break' });
                const save = node('button', { type: 'submit', class: 'btn btn-primary' }, definition.save);
                const compare = button(T('Compare current policy'), () => compareCurrent(area));
                controls.set(area, { save, compare, status, comparison, input });
                input.addEventListener('change', () => {
                    if (!s.current(turn) || !input.isConnected || !source) return;
                    drafts.set(area, definition.choices ? input.value : input.checked);
                    announce(area, needsRead.has(area) ? T('Compare and adopt the current source before saving this retained choice.')
                        : drafts.get(area) === source[area][definition.key] ? T('The choice matches the last checked source.') : T('Unsaved changes.'));
                    // A displayed comparison cannot silently adopt a newly edited choice.
                    tickets.set(area, (tickets.get(area) || 0) + 1); comparison.replaceChildren(); sync();
                });
                group.append(actions(save, compare), status, comparison); form.append(group); host.append(form);
                form.addEventListener('submit', event => { event.preventDefault(); if (s.current(turn) && form.isConnected) task(() => saveArea(area)); });
            }
            sync();
        }
        async function saveArea(area) {
            const view = controls.get(area); if (!s.live() || !source || busy || view.save.disabled) return;
            const definition = areas[area], value = drafts.get(area), expected = source[area].revision;
            const command = { area, [definition.key]: value, revision: expected };
            tickets.set(area, (tickets.get(area) || 0) + 1); view.comparison.replaceChildren(); busy = true; sync(); announce(area, T('Saving policy…'));
            await s.work(async () => {
                try {
                    const result = await request('/sis/admission-policy/', 'POST', command);
                    if (!s.live()) return;
                    if (!valid(area, result) || result.revision !== expected + 1 || result[definition.key] !== value) { s.deny(); return; }
                    source[area] = result; needsRead.delete(area);
                    const newer = drafts.get(area) !== value;
                    const message = newer ? T('Policy saved. Your newer changes are still unsaved.') : T('{policy} policy saved.', { policy: definition.title });
                    announce(area, message);
                    try { notify?.(T('{policy} policy saved.', { policy: definition.title })); } catch { /* The acknowledgement remains accepted. */ }
                } catch (error) {
                    if (!s.live()) return;
                    if ([401, 403, 404].includes(error.status)) { s.deny(); return; }
                    needsRead.add(area);
                    announce(area, [400, 409, 410, 422].includes(error.status)
                        ? T('The save was refused. Compare current policy before saving again; your choice is retained.')
                        : T('The save result is unknown. Compare current policy before saving again; your choice is retained.'), true);
                } finally { if (s.live()) { busy = false; sync(); } }
            });
        }
        async function compareCurrent(area) {
            if (!s.live() || !source || busy) return;
            const view = controls.get(area), serial = (tickets.get(area) || 0) + 1;
            tickets.set(area, serial); view.compare.disabled = true;
            const current = () => s.live() && source && controls.get(area) === view && tickets.get(area) === serial;
            const cancel = button(T('Return to my policy choice'), () => { tickets.set(area, serial + 1); view.comparison.replaceChildren(); view.compare.disabled = false; });
            view.comparison.replaceChildren(node('p', { role: 'status' }, T('Reading current policy…')), cancel);
            try {
                const result = await request('/sis/admission-policy/');
                if (!current()) return;
                const row = result?.[area], key = areas[area].key;
                if (!validAll(result) || row.revision < source[area].revision || row.revision === source[area].revision && row[key] !== source[area][key]) { s.deny(); return; }
                needsRead.add(area);
                const use = button(T('Use current source and keep my choice'), () => {
                    if (!current() || busy) return;
                    source[area] = structuredClone(row); needsRead.delete(area); tickets.set(area, serial + 1);
                    view.comparison.replaceChildren(); announce(area, T('Current source adopted. Your choice is retained; no save was sent.')); sync();
                });
                const replace = button(T('Use current policy choice'), () => {
                    if (!current() || busy) return;
                    source[area] = structuredClone(row); drafts.set(area, row[key]); needsRead.delete(area); tickets.set(area, serial + 1);
                    if (areas[area].choices) view.input.value = row[key]; else view.input.checked = row[key];
                    view.comparison.replaceChildren(); announce(area, T('Current policy choice loaded. No save was sent.')); sync();
                });
                view.comparison.replaceChildren(node('h4', { class: 'h6' }, T('Current institutional choice')), node('p', {}, describe(area, row[key])),
                    node('h4', { class: 'h6' }, T('Your unsaved choice')), node('p', {}, describe(area, drafts.get(area))),
                    node('p', { class: 'form-text' }, T('This read cannot identify which request changed the policy. Adopting a source or choice does not save a policy.')),
                    actions(use, replace, cancel));
                announce(area, T('Compare the current policy with your choice before adopting this source.')); sync();
            } catch (error) {
                if (!current()) return;
                if ([401, 403, 404].includes(error.status)) s.deny();
                else { view.comparison.replaceChildren(cancel); announce(area, T('Current policy could not be read. Retry comparison; every policy draft is retained.'), true); }
            } finally { if (current()) view.compare.disabled = false; }
        }
        s.begin(load);
        return { beforeLeave };
    } };
};
