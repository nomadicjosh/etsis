/* Admissions working data: private notes never enter portal DTOs or browser storage. */
(() => {
    'use strict';
    const definitionKeys = ['key', 'label', 'instructions', 'needed', 'visible'];
    window.admissionChecklistDefinition = items => items.map(item => Object.fromEntries(definitionKeys.map(key => [key, item[key]])));
    window.mergeAdmissionChecklist = async (current, definitions, presetId) => {
        const result = current.map(item => ({ ...item }));
        const seen = new Set(result.map(item => item.key));
        for (const item of definitions) {
            const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(`${presetId}:${item.key}`));
            const key = 'tpl_' + [...new Uint8Array(digest)].map(byte => byte.toString(16).padStart(2, '0')).join('').slice(0, 32);
            if (!seen.has(key)) {
                result.push({ ...item, key, status: 'pending', due_on: '' }); seen.add(key);
            }
        }
        if (result.length > 30) throw new Error('This preset would exceed thirty checklist items. Remove unused items first.');
        return result;
    };
    if (typeof document !== 'undefined') window.admissionCaseworkLabels = JSON.parse(document.getElementById('admission-casework-labels')?.textContent || '{}');
    let sequence = 0;
    window.createAdmissionCasework = ({ node, request, task, notify, labels = {}, uploadLabels = {}, changed = () => {} }) => {
        const L = window.admissionCaseworkLabels || {};
        const live = element => element.isConnected && (!window.privateWorkflowActive || window.privateWorkflowActive(element));
        const button = (text, run, style = 'btn-outline-primary', glyph = null) => {
            const control = node('button', { type: 'button', class: `btn ${style} mw-100 text-wrap` },
                ...(glyph ? [node('i', { class: `bi bi-${glyph}`, 'aria-hidden': 'true' }), ` ${text}`] : [text]));
            control.addEventListener('click', () => { if (live(control) && !control.disabled) return task(run, control); }); return control;
        };
        function retireOnExit(root, clear) {
            const cleanup = () => { observer.disconnect(); window.removeEventListener('pagehide', exiting); };
            const exiting = () => { clear(); cleanup(); };
            const observer = new MutationObserver(() => { if (!root.isConnected) cleanup(); });
            observer.observe(document.body, { childList: true, subtree: true }); window.addEventListener('pagehide', exiting);
        }
        function snapshot(values, name = '') {
            const current = node('details', { class: 'casework-current border rounded p-3 mt-3' }, node('summary', {}, L.current));
            if (name) current.append(node('p', {}, name));
            for (const [label, value] of [[L.current_office, values.office], [L.current_status, L[values.work_status]],
                [L.current_due, values.follow_up_on], [L.current_next, values.next_step], [L.current_notes, values.private_notes]])
                if (value) current.append(node('h4', { class: 'h6' }, label),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, value));
            for (const item of values.items) current.append(node('article', { class: 'border-top pt-2' },
                node('h4', { class: 'h6' }, item.label), node('p', {}, L[`progress_${item.status}`] || ''),
                node('p', { class: 'text-break' }, item.instructions), node('p', {}, item.due_on || ''),
                node('p', {}, item.needed ? L.needed : L.additional), node('p', {}, item.visible ? L.visible : L.private)));
            return current;
        }

        const field = (form, name, label, value = '', type = 'text', maximum = 191) => {
            const id = `casework-${++sequence}`;
            const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name, type: type === 'textarea' ? null : type,
                class: 'form-control', value, maxlength: maximum, ...(type === 'textarea' ? { rows: '3' } : {}) });
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
            return input;
        };
        const check = (form, name, label, checked) => {
            const id = `casework-${++sequence}`;
            const input = node('input', { id, name, type: 'checkbox', class: 'form-check-input', checked });
            form.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' }, label)));
            return input;
        };
        const select = (form, name, label, selected, choices) => {
            const id = `casework-${++sequence}`;
            const input = node('select', { id, name, class: 'form-select' }, choices.map(([value, text]) => node('option', { value }, text)));
            input.value = selected;
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
            return input;
        };
        function itemEditor(target, initial, definition = false, prefix = '') {
            let items = initial.map(item => ({ ...item }));
            let controls = [];
            const list = node('div');
            const status = node('p', { class: 'form-text', role: 'status' });
            const add = node('button', { type: 'button', class: 'btn btn-outline-primary', onclick: () => {
                if (!live(add) || add.disabled) return;
                items = read();
                if (items.length >= 30) return;
                const key = 'item_' + crypto.randomUUID().replaceAll('-', '');
                items.push({ key, label: '', instructions: '', needed: true, visible: true, status: 'pending', due_on: '' });
                draw(key);
            } }, 'Add item');
            const read = () => controls.map(row => ({ key: row.key, label: row.label.value, instructions: row.instructions.value,
                needed: row.needed.checked, visible: row.visible.checked,
                ...(!definition ? { status: row.status.value, due_on: row.due_on.value } : {}) }));
            function draw(focus = null) {
                list.replaceChildren(); controls = [];
                items.forEach((item, index) => {
                    const card = node('details', { class: 'border rounded p-3 mb-3', open: !item.label || focus === item.key });
                    const summary = node('summary', { class: 'fw-semibold mb-3' }, item.label || `Checklist item ${index + 1}`);
                    card.append(summary);
                    const base = `${prefix}items.${index}.`;
                    const row = { key: item.key };
                    row.label = field(card, base + 'label', 'Item', item.label); row.label.required = true;
                    row.label.addEventListener('input', () => { summary.textContent = row.label.value.trim() || `Checklist item ${index + 1}`; });
                    row.instructions = field(card, base + 'instructions', 'Instructions', item.instructions, 'textarea', 1000);
                    row.needed = check(card, base + 'needed', 'Needed to finish casework', item.needed);
                    row.visible = check(card, base + 'visible', 'Show item and instructions to applicant', item.visible);
                    if (!definition) {
                        row.status = select(card, base + 'status', 'Progress', item.status,
                            [['pending', 'Pending'], ['received', 'Received'], ['complete', 'Complete'], ['not_needed', 'Not needed']]);
                        row.due_on = field(card, base + 'due_on', 'Due on', item.due_on, 'date');
                    }
                    const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
                    for (const [text, delta] of [['Move up', -1], ['Move down', 1]]) {
                        const move = button(text, () => {
                            items = read(); [items[index], items[index + delta]] = [items[index + delta], items[index]]; draw(item.key);
                        }, 'btn-sm btn-outline-secondary');
                        move.disabled = index + delta < 0 || index + delta >= items.length;
                        move.setAttribute('aria-label', `${text}: ${item.label || 'checklist item ' + (index + 1)}`); actions.append(move);
                    }
                    const remove = button('Remove', () => { items = read(); items.splice(index, 1); draw(); add.focus(); }, 'btn-sm btn-outline-danger');
                    remove.setAttribute('aria-label', `Remove ${item.label || 'checklist item ' + (index + 1)}`);
                    actions.append(remove); card.append(actions); list.append(card); controls.push(row);
                });
                if (!items.length) list.append(node('p', { class: 'form-text' }, 'No checklist items or follow-up tasks yet.'));
                add.disabled = items.length >= 30; status.textContent = `${items.length} of 30 items`;
                if (focus) controls.find(row => row.key === focus)?.label.focus();
            }
            target.append(list, status, add); draw();
            return { read, replace(values) { items = values.map(item => ({ ...item })); draw(); },
                expand() { list.querySelectorAll('details').forEach(card => { card.open = true; }); } };
        }
        function mount(container, applicationId, { managePresets = false } = {}) {
            const identity = `casework-${++sequence}`;
            const content = node('section', { id: identity, hidden: true, class: 'admission-workbench casework-recovery', 'aria-label': 'Application checklist and follow-up' });
            let generation = 0, expanded = false, leave = () => true, denied = false;
            const active = () => !denied && expanded && live(content) && content.isConnected;
            function deny() {
                denied = true; generation++; content.removeAttribute('data-private-confirmation-pending'); toggle.disabled = true;
                const status = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' }, L.denied);
                content.replaceChildren(status); leave = () => true; status.focus();
            }
            async function read(path) {
                try {
                    const result = await request(path), preset = path.match(/\/checklists\/([^/?]+)\/$/);
                    if (active() && preset && result?.id !== preset[1]) throw Object.assign(new Error(), { status: 403 });
                    return result;
                } catch (error) {
                    if (active() && [401, 403, 404].includes(error.status)) deny();
                    throw Object.assign(new Error(L.read_failed), { status: error.status });
                }
            }
            const endpoint = `/sis/applications/${applicationId}/casework/`;
            async function open(focus = true) {
                if (denied || !live(container) || !container.isConnected) return;
                if (focus) {
                    content.tabIndex = -1;
                    content.hidden = false;
                    content.focus();
                }
                if (expanded) return;
                const ticket = ++generation; expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true');
                content.replaceChildren(node('p', { role: 'status' }, 'Loading application casework…'));
                try {
                    const packet = await read(endpoint);
                    if (ticket === generation && active()) render(packet, ticket);
                } catch (error) {
                    if (ticket !== generation || !active()) return;
                    content.replaceChildren(node('p', { role: 'alert', class: 'alert alert-danger' },
                        L.load_failed));
                }
            }
            const toggle = button('Checklist & follow-up', async () => {
                if (!expanded) return open(false);
                if (!leave()) return;
                generation++;
                expanded = false;
                content.replaceChildren();
                content.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
            });
            toggle.setAttribute('aria-controls', identity); toggle.setAttribute('aria-expanded', 'false');
            container.replaceChildren(toggle, content);
            function render(packet, ticket, retained = null) {
                if (packet?.case?.application_id !== applicationId) { deny(); return; }
                const alive = () => ticket === generation && active() && wrapper.isConnected;

                const wrapper = node('fieldset', { class: 'record-form-section mt-3' }, node('legend', {}, 'Checklist & follow-up'));
                const status = node('p', { role: 'status', class: 'form-text', 'aria-atomic': 'true' });
                const form = node('form', { class: 'record-form' });
                if (packet.readiness) wrapper.append(window.createAdmissionReadiness({ node }).staff(packet.readiness));
                const value = retained?.values ? { ...retained.values, version: packet.case.version } : packet.case;
                const editor = itemEditor(form, value.items);
                const details = node('details', { class: 'border-top pt-3 mt-3' }, node('summary', { class: 'fw-semibold mb-3' }, 'Routing & next steps'));
                const office = field(details, 'office', 'Office shown to applicant', value.office);
                const nextStep = field(details, 'next_step', 'Next step shown to applicant', value.next_step, 'textarea', 2000);
                const privateNotes = field(details, 'private_notes', 'Private staff notes', value.private_notes, 'textarea', 5000);
                const workStatus = select(form, 'work_status', 'Casework status', value.work_status,
                    [['open', 'Open'], ['waiting', 'Waiting'], ['done', 'Done']]);
                const due = field(details, 'follow_up_on', 'Follow up on', value.follow_up_on, 'date');
                details.append(node('p', { class: 'form-text' }, `Assigned to: ${packet.assignee_name}`));
                const claim = select(details, 'claim', 'Assignment', 'keep',
                    [['keep', 'Keep current assignment'], ['me', 'Assign to me'], ['selected', 'Assign a colleague'], ['unassigned', 'Leave unassigned']]);
                const picker = node('section', { hidden: true, 'aria-label': 'Choose an admissions colleague' });
                const colleagueSearch = field(picker, 'assignee_search', 'Colleague name or institutional ID', '', 'search', 80);
                const candidates = node('div'), chosen = node('p', { role: 'status', class: 'form-text' }, 'No colleague selected.');
                let selectedAssignee = null, candidateRequest = 0, candidateSearch = '';
                async function findColleague(after = '') {
                    const queryText = colleagueSearch.value.trim();
                    if (after && queryText !== candidateSearch) return findColleague();
                    const serial = ++candidateRequest;
                    const query = new URLSearchParams({ search: queryText }); if (after) query.set('after', after);
                    const result = await read(`/sis/admissions/assignees/?${query}`);
                    if (!alive() || pending || captured || needsRefresh || serial !== candidateRequest || queryText !== colleagueSearch.value.trim() || claim.value !== 'selected') return;
                    candidateSearch = queryText;
                    const group = node('fieldset', { class: 'mt-3' }, node('legend', { class: 'h6' }, 'Eligible colleagues'));
                    result.items.forEach(item => {
                        const id = `casework-colleague-${++sequence}`;
                        const label = `${item.given_name} ${item.family_name} · ${item.institutional_id}`;
                        const radio = node('input', { id, type: 'radio', name: 'assignee_id', value: item.id,
                            class: 'form-check-input', checked: selectedAssignee?.id === item.id });
                        radio.addEventListener('change', () => {
                            selectedAssignee = { id: item.id, label }; colleagueSearch.setCustomValidity('');
                            chosen.textContent = `Selected: ${label}`;
                        });
                        group.append(node('div', { class: 'form-check mb-2' }, radio,
                            node('label', { for: id, class: 'form-check-label' }, label)));
                    });
                    if (!after) candidates.replaceChildren(); candidates.querySelector('[data-more-colleagues]')?.remove();
                    if (result.items.length) candidates.append(group);
                    else if (!after) candidates.append(node('p', { role: 'status', class: 'form-text' }, result.search_required
                        ? 'Enter at least two characters to find a colleague.' : 'No eligible colleagues match this search.'));
                    if (result.next_after) {
                        const more = button('More colleagues', () => findColleague(result.next_after));
                        more.dataset.moreColleagues = ''; candidates.append(more);
                    }
                }
                const findColleagueButton = button('Find colleague', () => findColleague());
                colleagueSearch.addEventListener('keydown', event => {
                    if (event.key === 'Enter') { event.preventDefault(); findColleagueButton.click(); }
                });
                picker.append(findColleagueButton, chosen, candidates);
                claim.addEventListener('change', () => {
                    candidateRequest++; picker.hidden = claim.value !== 'selected'; colleagueSearch.setCustomValidity('');
                });
                details.append(picker);
                form.append(details);
                const save = node('button', { type: 'submit', class: 'btn btn-primary mt-3' }, 'Save casework'); form.append(save);
                const values = () => ({ office: office.value, work_status: workStatus.value, follow_up_on: due.value,
                    private_notes: privateNotes.value, next_step: nextStep.value, items: editor.read() });
                let pending = false;
                const initialValues = JSON.stringify({ office: packet.case.office, work_status: packet.case.work_status,
                    follow_up_on: packet.case.follow_up_on, private_notes: packet.case.private_notes,
                    next_step: packet.case.next_step, items: packet.case.items });
                let captured = null, needsRefresh = false, fresh = null, presetDraft = () => null, presetDirty = () => false;
                if (retained?.values) {
                    claim.value = retained.claim; selectedAssignee = retained.selected; picker.hidden = claim.value !== 'selected';
                    if (selectedAssignee) chosen.textContent = `${L.selected}: ${selectedAssignee.label}`;
                }
                leave = () => {
                    if (pending || captured) { status.textContent = captured ? L.pending : L.busy; status.focus(); return false; }
                    if (presetDirty()) { status.textContent = L.draft_pending; status.focus(); return false; }
                    if (JSON.stringify(values()) !== initialValues || claim.value !== 'keep') {
                        status.textContent = 'Save casework before starting another task. Your draft is still here.';
                        save.focus(); return false;
                    }
                    return true;
                };
                const retry = button(L.retry, () => write());
                const refresh = button(L.refresh, async () => {
                    if (pending || captured || !alive()) return;
                    pending = true; sync();
                    try { await (fresh || reloadCase)(); }
                    catch { if (alive()) { status.textContent = L.refresh_failed; status.setAttribute('role', 'alert'); status.focus(); } }
                    finally { pending = false; if (alive()) sync(); }
                });
                const discard = button(L.discard, async () => {
                    if (pending || captured || !alive() || !window.confirm(L.discard_help)) return;
                    pending = true; sync();
                    try { const current = await read(endpoint); if (alive()) render(current, ticket); }
                    catch { if (alive()) { status.textContent = L.refresh_failed; status.setAttribute('role', 'alert'); } }
                    finally { pending = false; if (alive()) sync(); }
                }, 'btn-outline-secondary');
                function sync() {
                    wrapper.disabled = pending || !!captured || needsRefresh;
                    toggle.disabled = pending || !!captured;
                    retry.hidden = !captured; retry.disabled = pending;
                    refresh.disabled = pending || !!captured; discard.disabled = refresh.disabled;
                    if (captured) content.setAttribute('data-private-confirmation-pending', '');
                    else content.removeAttribute('data-private-confirmation-pending');
                }
                async function reloadCase() {
                    const draft = { values: values(), claim: claim.value, selected: selectedAssignee, preset: presetDraft() };
                    const current = await read(endpoint); if (alive()) render(current, ticket, draft);
                }
                async function write(path, body, complete, kind = 'casework', reload = reloadCase) {
                    if (pending || !alive() || (!captured && needsRefresh)) return;
                    if (!captured) captured = { path, body: structuredClone(body), complete, kind, reload };
                    const original = captured;
                    pending = true; sync(); status.textContent = L.saving; status.setAttribute('role', 'status');
                    let accepted = false;
                    try {
                        const result = await request(original.path, 'POST', original.body); accepted = true;
                        if (!alive()) return;
                        try { await original.complete(result); }
                        catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                        captured = null; content.removeAttribute('data-private-confirmation-pending');
                    } catch (error) {
                        if (!alive()) return;
                        if ([401, 403, 404].includes(error.status)) { captured = null; deny(); return; }
                        if (!accepted && [400, 409, 410, 422].includes(error.status)) {
                            captured = null; needsRefresh = true; fresh = original.reload;
                            if (original.kind === 'casework' && error.fields?.some(field => field.field === 'assignee_id')) {
                                selectedAssignee = null; chosen.textContent = L.assignee_changed;
                                candidates.querySelectorAll('input[name="assignee_id"]').forEach(input => { input.checked = false; });
                            }
                            status.textContent = L.refused;
                        } else status.textContent = accepted ? L.refresh_pending : L.uncertain;
                        status.setAttribute('role', 'alert'); status.focus();
                    } finally { pending = false; if (alive()) sync(); }
                }
                form.addEventListener('submit', event => {
                    event.preventDefault(); if (pending || captured || needsRefresh || !alive() || !form.isConnected) return;
                    editor.expand(); details.open = true;
                    if (claim.value === 'selected' && !selectedAssignee) {
                        colleagueSearch.setCustomValidity('Find and choose an eligible colleague.');
                        colleagueSearch.reportValidity(); return;
                    }
                    if (!form.reportValidity()) return;
                    task(() => write(endpoint, { version: value.version, values: values(), claim: claim.value,
                        assignee_id: claim.value === 'selected' ? selectedAssignee.id : null }, async () => {
                        const saved = await read(endpoint); if (!alive()) return;
                        const preset = presetDirty() ? presetDraft() : null; render(saved, ticket, preset ? { preset } : null); notify('Application casework saved.');
                    }), save);
                });
                const library = node('details', { class: 'border-top mt-4 pt-3' }, node('summary', { class: 'fw-semibold mb-3' }, 'Reusable checklists'));
                const searchForm = node('form');
                const search = field(searchForm, 'preset_search', 'Find a checklist preset', '', 'search', 80);
                const find = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, 'Find presets'); searchForm.append(find);
                const results = node('div', { class: 'mt-3' }), presetEditor = node('section', { class: 'mt-3', 'aria-label': 'Checklist preset editor' });
                let presetRequest = 0, presetEditRequest = 0, presetSearch = '';
                async function listPresets(after = '') {
                    const searchText = search.value.trim();
                    if (after && searchText !== presetSearch) return listPresets();
                    const serial = ++presetRequest, query = new URLSearchParams({ application_id: applicationId, search: searchText });
                    if (after) query.set('after', after);
                    const data = await read(`/sis/admissions/checklists/?${query}`);
                    if (!alive() || serial !== presetRequest || searchText !== search.value.trim()) return;
                    presetSearch = searchText;
                    const cards = data.items.map(item => {
                        const card = node('div', { class: 'surface admission-preset-card' }, node('h3', { class: 'h6' }, item.name),
                            node('p', { class: 'form-text' }, `${item.program_id ? 'This program' : 'All programs'} · ${Number(item.enabled) ? 'Enabled' : 'Disabled'}`));
                        if (Number(item.enabled)) card.append(button('Use checklist', async () => {
                            if (pending || captured || needsRefresh || !alive()) return;
                            pending = true; wrapper.disabled = true; toggle.disabled = true;
                            status.textContent = 'Loading checklist…';
                            try {
                                const preset = await read(`/sis/admissions/checklists/${item.id}/`);
                                if (!alive()) return;
                                if (!preset.values.enabled || (preset.values.program_id !== null && preset.values.program_id !== packet.program_id))
                                    throw new Error('This preset changed availability. Find presets again before using it.');
                                const merged = await window.mergeAdmissionChecklist(editor.read(), preset.values.items, preset.id);
                                if (!alive()) return;
                                editor.replace(merged); status.textContent = 'Checklist added to your draft. Save casework to keep it.';
                            } catch (error) {
                                if (alive()) status.textContent = 'Checklist could not be added. Your draft is unchanged.';
                                if (alive()) throw error;
                            } finally { pending = false; wrapper.disabled = false; toggle.disabled = false; }
                        }));
                        if (managePresets) card.append(button('Edit preset', async () => {
                            const editing = ++presetEditRequest;
                            const preset = await read(`/sis/admissions/checklists/${item.id}/`);
                            if (alive() && editing === presetEditRequest && !pending) editPreset(preset);
                        }, 'btn-outline-secondary'));
                        return card;
                    });
                    if (!after) results.replaceChildren(); results.append(...cards);
                    results.querySelector('[data-more-presets]')?.remove();
                    if (!data.items.length && !after) results.append(node('p', { role: 'status' }, 'No compatible checklist presets found.'));
                    if (data.next_after) { const more = button('More presets', () => listPresets(data.next_after)); more.dataset.morePresets = ''; results.append(more); }
                }
                function editPreset(preset, currentValues = null) {
                    const f = node('form', { class: 'record-form admission-preset-form' });
                    const name = field(f, 'preset.name', 'Preset name', preset.values.name); name.required = true;
                    const global = check(f, 'preset.program_id', 'Available to all programs', preset.values.program_id === null);
                    f.append(node('p', { class: 'form-text' }, 'When unchecked, use this preset only for this application’s program.'));
                    const enabled = check(f, 'preset.enabled', 'Enabled for new casework', preset.values.enabled);
                    const items = itemEditor(f, preset.values.items, true, 'preset.');
                    const submit = node('button', { type: 'submit', class: 'btn btn-primary mt-3' }, 'Save preset');
                    f.append(node('p', { class: 'form-text' }, 'Use generic labels and instructions. Progress, dates, assignments and private case notes are not copied. Existing applications keep their own working copies.'), submit,
                        button('Back to checklist draft', () => { if (pending || captured || needsRefresh || (presetDirty() && !window.confirm(L.discard_preset))) return; presetEditRequest++; presetEditor.replaceChildren(); }, 'btn-link'));
                    const definition = () => ({ name: name.value, program_id: global.checked ? null : packet.program_id,
                        enabled: enabled.checked, items: window.admissionChecklistDefinition(items.read()) });
                    const baseline = currentValues || preset.baseline || preset.values;
                    presetDraft = () => f.isConnected ? { id: preset.id, version: preset.version, values: definition(), baseline } : null;
                    presetDirty = () => f.isConnected && JSON.stringify(definition()) !== JSON.stringify(baseline);
                    f.addEventListener('submit', event => {
                        event.preventDefault(); if (pending || captured || needsRefresh || !alive() || !f.isConnected) return;
                        items.expand(); if (!f.reportValidity()) return;
                        const submitted = definition();
                        task(async () => {
                            try {
                                await write(`/sis/admissions/checklists/${preset.id}/`, { values: submitted, version: preset.version }, async result => {
                                    packet.new_preset_id = result.new_id;
                                    const fresh = await read(`/sis/admissions/checklists/${preset.id}/`);
                                    if (!alive()) return; editPreset(fresh); status.textContent = 'Checklist preset saved.'; notify('Checklist preset saved.');
                                    try { await listPresets(); } catch { if (alive()) status.textContent = L.preset_saved; }
                                }, 'preset', async () => {
                                    const current = await read(`/sis/admissions/checklists/${preset.id}/`);
                                    if (!alive()) return;
                                    editPreset({ ...current, values: submitted }, current.values); needsRefresh = false; fresh = null;
                                    status.textContent = L.retained; sync();
                                });
                            } catch (error) {
                                if (error.fields) error.fields = error.fields.map(field => ({ ...field, field: 'preset.' + field.field }));
                                throw error;
                            }
                        }, submit);
                    });
                    presetEditor.replaceChildren(node('h3', { class: 'h5' }, 'Checklist preset'), f,
                        ...(currentValues ? [snapshot(currentValues)] : [])); name.focus();
                }
                searchForm.addEventListener('submit', event => { event.preventDefault(); task(() => listPresets(), find); });
                library.append(searchForm, results);
                if (managePresets) library.append(button('Create preset from draft', () => { presetEditRequest++; editPreset({ id: packet.new_preset_id,
                    version: 0, values: { name: '', program_id: packet.program_id, enabled: true,
                        items: window.admissionChecklistDefinition(editor.read()) } }); }));
                library.append(presetEditor);
                wrapper.append(node('p', { class: 'form-text' }, 'Save checklist progress before reviewing acceptance. Institutional policy may require completion of needed items. Working edits never rewrite an earlier admissions decision. Keep confidential notes in the staff-only field.'), form, library);
                status.tabIndex = -1;
                if (retained?.values) { wrapper.prepend(snapshot(packet.case, packet.assignee_name)); status.textContent = L.retained; }
                content.replaceChildren(wrapper, status, node('div', { class: 'inline-actions mt-3' }, retry, refresh, discard));
                if (retained?.preset) { editPreset(retained.preset); if (!retained.values) status.textContent = L.preset_retained; }
                sync();
            }
            const drawer = container.closest?.('.offcanvas');
            const hiding = event => { if (active() && !leave()) event.preventDefault(); };
            const navigation = event => {
                if (active() && content.hasAttribute('data-private-confirmation-pending') && event.target.closest?.('a[href]')) {
                    event.preventDefault(); event.stopImmediatePropagation();
                }
            };
            const unloading = event => { if (active() && content.hasAttribute('data-private-confirmation-pending')) { event.preventDefault(); event.returnValue = ''; } };
            const exiting = () => { generation++; content.replaceChildren(); content.removeAttribute('data-private-confirmation-pending'); cleanup(); };
            const cleanup = () => {
                drawer?.removeEventListener('hide.bs.offcanvas', hiding); document.removeEventListener('click', navigation, true);
                window.removeEventListener('beforeunload', unloading); window.removeEventListener('pagehide', exiting); observer.disconnect();
            };
            const observer = new MutationObserver(() => { if (!container.isConnected || !content.isConnected) cleanup(); });
            observer.observe(document.body, { childList: true, subtree: true }); drawer?.addEventListener('hide.bs.offcanvas', hiding);
            document.addEventListener('click', navigation, true); window.addEventListener('beforeunload', unloading); window.addEventListener('pagehide', exiting);
            return { open, beforeLeave: () => !expanded || leave() };
        }
        function guidance(content, data, application) {
            if (data?.application_id !== application || typeof data.office !== 'string' || typeof data.next_step !== 'string'
                || !['submitted', 'accepted', 'rejected', 'withdrawn', 'matriculated', 'unverified'].includes(data.application_status)
                || (data.offer_status !== undefined && (data.application_status !== 'accepted'
                    || !['pending', 'accepted', 'declined', 'cancelled', 'expired'].includes(data.offer_status)))
                || (data.withdrawal_pending !== undefined && (data.withdrawal_pending !== true
                    || !['submitted', 'accepted'].includes(data.application_status)))
                || (data.correction_pending !== undefined && data.correction_pending !== true)
                || (data.answer_revision_pending !== undefined && (data.answer_revision_pending !== true
                    || data.application_status !== 'submitted'))
                || (data.fee_id !== undefined && (typeof data.fee_id !== 'string'
                    || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(data.fee_id)))
                || !Array.isArray(data.items) || data.items.length > 30
                || data.items.some(item => typeof item?.label !== 'string' || typeof item.instructions !== 'string'
                    || !['pending', 'received', 'complete', 'not_needed'].includes(item.status)
                    || typeof item.needed !== 'boolean' || typeof item.due_on !== 'string')
                || (data.readiness != null && typeof data.readiness.message !== 'string')) {
                throw Object.assign(new Error(L.guidance_denied), { status: 403 });
            }
            const text = (key, value) => L[key].replace('{value}', value);
            const state = data.application_status;
            const advice = data.withdrawal_pending ? L.guidance_withdrawal_pending
                : data.answer_revision_pending ? L.guidance_answer_revision_pending
                : state === 'accepted' ? (data.offer_status ? L[`guidance_offer_${data.offer_status}`] : L.guidance_accepted)
                : state === 'matriculated'
                ? L.guidance_matriculated : ['rejected', 'withdrawn', 'unverified'].includes(state) ? L.guidance_closed : null;
            content.replaceChildren(node('h3', { class: 'h5' }, L.guidance_title),
                node('section', { 'aria-label': L.guidance_stage_title, class: 'mb-3' },
                    node('h4', { class: 'h6' }, L.guidance_stage_title),
                    node('p', { class: 'fw-semibold' }, L[`guidance_stage_${state}`]),
                    advice ? node('p', {}, advice) : null,
                    state === 'matriculated' ? node('a', { href: '/portal/student/registration/',
                        class: 'btn btn-outline-primary', referrerpolicy: 'no-referrer' }, L.guidance_registration) : null),
                data.correction_pending ? node('p', {}, L.guidance_correction_pending) : null,
                data.fee_id ? node('p', {}, node('a', {
                    href: '/portal/apply/?' + new URLSearchParams({ fee: data.fee_id }),
                    target: '_blank', rel: 'noopener noreferrer',
                }, L.guidance_fee)) : null,
                data.next_step ? node('h4', { class: 'h6' }, L.guidance_office_instructions) : null,
                node('p', {}, data.next_step || L.no_steps), data.office ? node('p', { class: 'form-text' }, text('office', data.office)) : null,
                ...data.items.map(item => node('div', { class: 'surface admission-preset-card' },
                    node('h4', { class: 'h6' }, item.label), node('p', {}, L[`progress_${item.status}`]),
                    node('p', { class: 'form-text' }, item.needed ? L.needed : L.additional),
                    item.instructions ? node('p', {}, item.instructions) : null,
                    item.due_on ? node('p', { class: 'form-text' }, text('due', item.due_on)) : null)),
                data.readiness ? node('p', { class: 'alert alert-info', role: 'status' }, data.readiness.message) : null,
                node('p', { class: 'form-text' }, L.guidance_help));
        }
        function applicant(container, applicationId, label = '', documentTarget = null, onOutcome = () => {}, reviewAnswers = null) {
            let pendingCorrection = false, correctionAvailable = true, correctionShortcut = null;
            const identity = `casework-applicant-${++sequence}`;
            const content = node('section', { id: identity, class: 'admission-guidance mt-3', hidden: true, 'aria-label': L.guidance });
            let generation = 0, expanded = false, denied = false;
            const active = () => !denied && expanded && live(content);
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
            const reload = button(L.guidance_reload, () => load());
            async function load(focus = true) {
                if (!active()) return;
                const ticket = ++generation; content.replaceChildren(status); status.textContent = L.guidance_loading;
                status.setAttribute('role', 'status');
                if (focus) status.focus({ preventScroll: true });
                try {
                    const data = await request(`/portal/api/applications/${applicationId}/next-steps/`);
                    if (ticket !== generation || !active()) return;
                    guidance(content, data, applicationId);
                    pendingCorrection = !!data.correction_pending;
                    correctionShortcut = pendingCorrection
                        ? button(L.guidance_open_corrections, () => active() && correctionEditor.openActive()) : null;
                    if (correctionShortcut) correctionShortcut.disabled = !correctionAvailable;
                    content.append(node('div', { class: 'd-flex flex-wrap gap-2' },
                        data.withdrawal_pending ? button(L.guidance_open_withdrawal, () => active() && withdrawalEditor.open()) : null,
                        data.answer_revision_pending && !data.withdrawal_pending && reviewAnswers
                            ? node('button', { type: 'button', class: 'btn btn-outline-primary',
                                onclick: event => active() && reviewAnswers(event.currentTarget) },
                            L.guidance_open_requested_answers)
                            : null,
                        correctionShortcut,
                        button(L.guidance_documents, () => active() && documentEditor.open()),
                        button(L.guidance_offer, () => active() && offerEditor.open()), reload));
                    reload.disabled = false;
                    const heading = content.querySelector('h3'); heading.tabIndex = -1;
                    if (focus) heading.focus({ preventScroll: true });
                } catch (error) {
                    if (ticket !== generation || !active()) return;
                    status.setAttribute('role', 'alert');
                    if ([401, 403, 404].includes(error.status)) { denied = true; toggle.disabled = true; content.replaceChildren(status); status.textContent = L.guidance_denied; }
                    else { content.replaceChildren(status, reload); status.textContent = L.guidance_failed; reload.disabled = false; }
                    if (focus) status.focus({ preventScroll: true });
                }
            }
            const showNextSteps = async () => {
                if (expanded) { generation++; expanded = false; content.replaceChildren(); content.hidden = true; toggle.setAttribute('aria-expanded', 'false'); return; }
                expanded = true; content.hidden = false; toggle.setAttribute('aria-expanded', 'true'); await load();
            };
            const toggle = button(L.next_steps, showNextSteps);
            toggle.setAttribute('aria-controls', identity); toggle.setAttribute('aria-expanded', 'false');
            if (label) toggle.setAttribute('aria-label', L.next_steps_for.replace('{label}', label));
            container.replaceChildren(toggle, content);
            const documents = node('div'); (documentTarget || container).append(documents);
            const documentEditor = window.createAdmissionDocuments({ node, request, task, notify, uploadLabels }).mount(documents, applicationId,
                { toggleTarget: documentTarget ? container : null, label });
            const offerArea = node('div'); (documentTarget || container).append(offerArea);
            let withdrawalEditor = null, correctionEditor = null;
            const offerEditor = window.createAdmissionOffers({ node, request, task, notify }).mount(offerArea, applicationId,
                { toggleTarget: container, label,
                    beforeChange: () => documentEditor.beforeLeave() && (withdrawalEditor?.beforeLeave() ?? true)
                        && (correctionEditor?.beforeLeave(true) ?? true),
                    onOutcome: () => {
                        void correctionEditor?.refresh();
                        if (expanded) void load(false);
                    } });
            const withdrawalArea = node('div'); (documentTarget || container).append(withdrawalArea);
            withdrawalEditor = window.createAdmissionWithdrawals({ node, request, task, notify }).mount(withdrawalArea, applicationId,
                { toggleTarget: container, label, beforeChange: () => documentEditor.beforeLeave() && offerEditor.beforeLeave(),
                    onOutcome: async result => {
                        onOutcome(result);
                        try { await offerEditor.refresh(); } catch { notify('Request saved. Reopen the offer to refresh its status.'); }
                        if (expanded) await load();
                    } });
            const correctionArea = node('div'); (documentTarget || container).append(correctionArea);
            correctionEditor = window.createAdmissionChangeRequests({ node, request, task }).mount(correctionArea, applicationId,
                { toggleTarget: container, label,
                    onAvailability: available => {
                        correctionAvailable = available;
                        if (correctionShortcut) correctionShortcut.disabled = !available;
                    },
                    onActiveChange: pending => {
                        if (active() && (pending !== pendingCorrection || content.contains(status))) void load(false);
                    },
                    reviewAnswers, reviewDocuments: () => documentEditor.open(), reviewOffer: () => offerEditor.open(),
                    reviewChecklist: async () => {
                        if (denied) return status.focus();
                        if (!expanded) await showNextSteps();
                        if (active()) (content.querySelector('h3') || status).focus();
                    },
                    beforeOpen: () => documentEditor.beforeLeave() && offerEditor.beforeLeave() && withdrawalEditor.beforeLeave() });
            retireOnExit(content, () => {
                generation++; expanded = false; denied = true; toggle.disabled = true; content.replaceChildren(); content.hidden = true;
            });
            return { beforeLeave: (checking = false) => documentEditor.beforeLeave() && offerEditor.beforeLeave(checking)
                    && withdrawalEditor.beforeLeave(checking) && correctionEditor.beforeLeave(checking),
                openNextSteps: async () => { if (!expanded) await showNextSteps(); toggle.focus(); },
                refreshNextSteps: () => load(false) };
        }
        function queue(container, openApplication, initial = null, privacy = {}) {
            return window.createAdmissionOfficeQueue({ ...privacy, node, request, task, container, openApplication, initial });
        }
        function updates(target) {
            const text = (key, fallback) => labels[key] || fallback;
            const container = node('div'); target.append(container);
            const filters = node('div', { class: 'd-flex flex-wrap gap-3 align-items-center mb-3' });
            const includeRead = check(filters, 'admission_updates_read', text('admissions_include', 'Include read updates'), false);
            const status = node('p', { class: 'form-text', role: 'status', 'aria-atomic': 'true', tabindex: '-1' });
            const list = node('section', { 'aria-label': text('admissions_list', 'Admissions update list') });
            const detail = node('section', { class: 'mt-4', hidden: true, 'aria-label': text('admissions_details', 'Admissions update details') });
            let pageRequest = 0, detailRequest = 0, cursor = null, stack = [], loadedFilter = false, correctionDetail = null;
            const refresh = button(text('admissions_refresh', 'Refresh updates'), () => load()); filters.append(refresh);
            function clearDetail() {
                detailRequest++; detail.hidden = true; detail.replaceChildren(); correctionDetail = null;
            }
            function closeDetail() {
                if (!(correctionDetail?.beforeLeave() ?? true)) return;
                clearDetail(); refresh.focus();
            }
            function denied(error) {
                if (![401, 403].includes(error.status)) return false;
                clearDetail(); list.replaceChildren();
                status.textContent = text('admissions_denied', 'Admissions updates are unavailable for this account.');
                status.focus(); return true;
            }
            async function open(item) {
                if (!(correctionDetail?.beforeLeave() ?? true)) return;
                correctionDetail = null;
                const ticket = ++detailRequest;
                const heading = node('h2', { class: 'h4 text-break', tabindex: '-1' }, `${item.program_code} · ${item.program_title} · ${item.term_code}`);
                const progress = node('p', { role: 'status', class: 'form-text' }, text('admissions_guidance_loading', 'Loading your next steps…'));
                const body = node('div');
                detail.hidden = false; detail.replaceChildren(heading, button(text('admissions_close', 'Close update'), closeDetail, 'btn-link'), progress, body); heading.focus();
                let loaded = false, acknowledged = false;
                try {
                    const data = await request(`/portal/api/applications/${encodeURIComponent(item.application_id)}/next-steps/`);
                    if (ticket !== detailRequest || !container.isConnected) return;
                    guidance(body, data, item.application_id);
                    if (/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(item.application_id)) {
                        body.append(node('a', { href: '/portal/apply/#application-' + item.application_id,
                            class: 'btn btn-outline-primary mt-3', referrerpolicy: 'no-referrer' },
                        text('admissions_application', 'View application')));
                    }
                    const historyArea = node('div'); body.append(historyArea);
                    const history = window.createApplicantApplicationHistory({ node, request, task }).mount(historyArea);
                    body.append(history.trigger(item.application_id, `${item.program_code} · ${item.term_code}`, () => heading.focus()));
                    const correctionArea = node('div'); body.append(correctionArea);
                    correctionDetail = window.createAdmissionChangeRequests({ node, request, task }).mount(correctionArea,
                        item.application_id, { label: `${item.program_code} · ${item.term_code}` });
                    loaded = true; progress.textContent = text('admissions_guidance_ready', 'Your current next steps are ready.');
                    const result = await request(`/portal/api/admissions-updates/${encodeURIComponent(item.id)}/read/`, 'POST', { revision: item.revision });
                    if (ticket !== detailRequest || !container.isConnected) return;
                    acknowledged = true; changed();
                    await load(cursor, stack, true);
                    if (ticket !== detailRequest || !container.isConnected) return;
                    progress.textContent = result.unread ? text('admissions_newer', 'A newer update arrived. Refresh updates to review it.')
                        : text('admissions_marked', 'Update marked read.');
                } catch (error) {
                    if (ticket !== detailRequest || !container.isConnected) return;
                    if (denied(error)) throw error;
                    progress.textContent = acknowledged ? text('admissions_read_saved', 'Your read status was saved. Refresh updates to see the latest list.')
                        : loaded ? text('admissions_read_failed', 'Your next steps are ready, but we couldn’t confirm the read status. Try again.')
                        : text('admissions_guidance_failed', 'We couldn’t load your next steps. Try again.');
                    body.append(button(text('admissions_retry', 'Try again'), () => open(item)));
                    throw error;
                }
            }
            async function remove(item) {
                if (!(correctionDetail?.beforeLeave() ?? true)) return;
                const turn = ++pageRequest; detailRequest++;
                let deleted = false;
                container.querySelectorAll('button, input').forEach(control => { control.disabled = true; });
                try {
                    await request(`/portal/api/admissions-updates/${encodeURIComponent(item.id)}/delete/`, 'POST', { revision: item.revision });
                    if (turn !== pageRequest || !container.isConnected) return;
                    deleted = true; clearDetail(); list.replaceChildren(); changed();
                    await load(cursor, stack);
                    if (!container.isConnected) return;
                    status.textContent = text('admissions_deleted', 'Admission update deleted.'); status.focus();
                } catch (error) {
                    if (!container.isConnected) return;
                    if (!denied(error)) {
                        status.textContent = deleted
                            ? text('admissions_deleted_reload', 'Admission update deleted. Refresh updates to reload the remaining list.')
                            : text('admissions_changed', 'This update changed or is unavailable. Refresh the list.');
                        status.focus();
                    }
                    throw error;
                } finally {
                    if (container.isConnected) container.querySelectorAll('button, input').forEach(control => { control.disabled = false; });
                }
            }
            async function load(after = null, previous = [], keepDetail = false) {
                if (!keepDetail && !(correctionDetail?.beforeLeave() ?? true)) return;
                if (after && includeRead.checked !== loadedFilter) return load();
                const showRead = includeRead.checked, ticket = ++pageRequest;
                if (!keepDetail) clearDetail();
                status.textContent = text('admissions_loading', 'Loading admissions updates…');
                try {
                    const query = new URLSearchParams({ include_read: showRead ? '1' : '0' });
                    if (after) { query.set('after_at', after.at); query.set('after', after.id); }
                    const data = await request(`/portal/api/admissions-updates/?${query}`);
                    if (ticket !== pageRequest || !container.isConnected) return;
                    if (!Array.isArray(data.items) || data.items.length > 20) throw new Error('Invalid admissions update page.');
                    if (showRead !== includeRead.checked) { status.textContent = text('admissions_filters_changed', 'Filters changed. Choose Refresh updates.'); return; }
                    cursor = after; stack = previous; loadedFilter = showRead;
                    list.replaceChildren(...data.items.map(item => node('article', { class: 'border rounded p-3 mb-3 text-start' },
                        node('h2', { class: 'h5 text-break' }, `${item.program_code} · ${item.program_title}`),
                        node('p', { class: 'form-text' }, `${item.term_code} · ${item.unread ? text('announcement_unread', 'Unread') : text('announcement_read', 'Read')}`),
                        node('p', {}, text('admissions_updated', 'Admissions updated your application.')),
                        node('p', { class: 'form-text' }, `${text('admissions_updated_on', 'Updated')}: ${new Date(item.updated_at).toLocaleString()}`),
                        node('div', { class: 'd-flex flex-wrap gap-2' },
                            button(text('admissions_open', 'Read update'), () => open(item)),
                            button(text('admissions_delete', 'Delete update'), () => remove(item), 'btn-outline-danger', 'trash')))));
                    if (!data.items.length) list.append(node('p', {}, showRead ? text('admissions_empty', 'No admissions updates are available.')
                        : text('admissions_unread_empty', 'You have no unread admissions updates.')));
                    const pages = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': text('admissions_pages', 'Admissions update pages') });
                    if (stack.length) pages.append(button(text('admissions_previous', 'Previous updates'), () => { const earlier = [...stack]; return load(earlier.pop(), earlier); }));
                    if (data.next) pages.append(button(text('admissions_more', 'Next updates'), () => load(data.next, [...stack, cursor])));
                    list.append(pages); status.textContent = text('admissions_unread_total', '{count} unread admissions updates').replace('{count}', String(data.unread_count));
                } catch (error) {
                    if (ticket !== pageRequest || !container.isConnected) return;
                    if (!denied(error)) status.textContent = text('admissions_failed', 'Could not refresh admissions updates. Previous results are still shown.');
                    throw error;
                }
            }
            async function start() {
                const selected = new URLSearchParams(window.location?.search || '').get('update');
                if (!selected || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(selected)) return load();

                const initialPage = load();
                const pageTicket = pageRequest, detailTicket = detailRequest;
                try {
                    await initialPage;
                } catch (error) {
                    if ([401, 403].includes(error.status)) return;
                }
                if (pageTicket !== pageRequest || detailTicket !== detailRequest || !container.isConnected) return;
                const turn = ++detailRequest;
                let item;
                try {
                    item = await request(`/portal/api/admissions-updates/${encodeURIComponent(selected)}/`);
                    if (turn !== detailRequest || !container.isConnected) return;
                    if (!item || item.id !== selected) throw new Error('Invalid selected admission update.');
                } catch (error) {
                    if (turn !== detailRequest || !container.isConnected) return;
                    if (!denied(error)) status.textContent = text('admissions_changed', 'This update changed or is unavailable. Refresh the list.');
                    status.focus(); throw error;
                }
                await open(item);
            }
            container.append(node('p', { class: 'form-text' }, text('admissions_help', 'Find updates from admissions and open an application to review your current next steps and offer.')),
                filters, status, list, detail);
            task(start);
        }
        return { mount, applicant, queue, updates };
    };
})();
