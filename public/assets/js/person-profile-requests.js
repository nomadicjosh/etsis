/* Shared working requests; actual profile edits keep their existing authorizations and history. */
(() => {
    'use strict';
    let sequence = 0;
    const labels = JSON.parse(document.getElementById('profile-request-labels')?.textContent || '{}');
    window.profileRequestLabels = labels;
    const statuses = { requested: 'Update requested', responded: 'Ready for staff review', closed: 'Closed', cancelled: 'Cancelled' };
    const areas = { contact: 'Contact information', addresses: 'Dated addresses', emergency_contacts: 'Emergency contacts', education: 'Educational background', identity: labels.identity };
    window.createPersonProfileRequests = ({ node, request, task, notify }) => ({
        mount(container, endpoint, { staff = false, openEditor = () => {}, area = null, showHeading = true } = {}) {
            const live = () => window.privateWorkflowActive(container);
            const recoveryLabels = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
            let writing = false, pending = null, locks = null;
            const availableAreas = area ? { [area]: areas[area] } : areas;
            const identity = `profile-requests-${++sequence}`;
            const active = node('div');
            const controls = node('div', { class: 'd-flex gap-2 flex-wrap mb-3' });
            const status = node('p', { role: 'status', 'aria-live': 'polite', class: 'form-text', tabindex: '-1' });
            const formArea = node('div');
            let finished = false, next = null, generation = 0, currentNewId = null, createForm = null, createButton = null, accessGeneration = 0;
            const drafts = new Map();
            const identityEditors = new Set();
            const identityDraftPending = () => [...identityEditors].some(editor => !editor.beforeLeave());
            const button = (label, handler) => node('button', { type: 'button', class: 'btn btn-outline-primary',
                onclick: event => task(handler, event.currentTarget) }, label);
            const switcher = button('Finished requests', async () => {
                if (identityDraftPending()) return;
                finished = !finished;
                switcher.textContent = finished ? 'Active requests' : 'Finished requests';
                await load();
            });
            const refresh = button('Refresh requests', () => load());
            const more = button('Older requests', () => load(true));
            more.hidden = true;
            controls.append(refresh, switcher);
            container.append(...(showHeading ? [node('h3', {}, 'Profile update requests')] : []),
                node('p', { class: 'form-text' }, 'Use the existing editors to update details, then respond here. These requests do not change admissions, registration or account access.'),
                controls, formArea, active, more, status);
            function syncPending() {
                if (!live()) return;
                if (pending || writing) {
                    locks ||= new Map();
                    for (const control of container.querySelectorAll('button, input, textarea, select')) {
                        if (!locks.has(control)) locks.set(control, control.disabled);
                        control.disabled = true;
                    }
                    if (pending && !writing && pending.control.isConnected) pending.control.disabled = false;
                } else {
                    for (const [control, disabled] of locks || []) if (control.isConnected) control.disabled = disabled;
                    locks = null;
                }
            }
            function write(path, data, control, complete) {
                if (writing || !live()) return;
                pending ||= { path, data: structuredClone(data), control, label: control.textContent,
                    complete, scope: accessGeneration };
                const command = pending;
                writing = true; status.textContent = ''; status.setAttribute('role', 'status'); syncPending();
                return task(async () => {
                    try {
                        await request(command.path, 'POST', command.data);
                        if (!live() || command.scope !== accessGeneration) return;
                        await command.complete();
                        if (!live() || command.scope !== accessGeneration) return;
                        if (command.control.isConnected) command.control.textContent = command.label;
                        pending = null;
                    } catch (error) {
                        if (!live() || command.scope !== accessGeneration) return;
                        clearDenied(error);
                        if (command.scope !== accessGeneration) return;
                        if ([400, 409, 410, 422].includes(error.status)) {
                            pending = null; command.control.textContent = command.label;
                            status.textContent = error.message || recoveryLabels.profile_failed;
                        } else {
                            command.control.textContent = recoveryLabels.retry;
                            status.textContent = recoveryLabels.uncertain;
                        }
                        status.setAttribute('role', 'alert'); status.focus();
                    } finally {
                        if (command.scope === accessGeneration) { writing = false; syncPending(); }
                    }
                });
            }
            function messageField(form, label, suffix) {
                const id = `${identity}-${suffix}`;
                const input = node('textarea', { id, name: 'message', class: 'form-control', rows: 3,
                    maxlength: 1000, required: true });
                form.append(node('label', { for: id, class: 'form-label' }, label), input);
                return input;
            }
            function identityReview(box) {
                const content = node('section', { class: 'border-top pt-3 mt-3', hidden: true,
                    'aria-label': labels.current_identity });
                const review = button(labels.review_identity, loadIdentity);
                let serial = 0, editor = null;
                async function loadIdentity(observed = null) {
                    if (editor?.beforeLeave && !editor.beforeLeave()) return;
                    identityEditors.delete(editor); editor = null;
                    const token = ++serial, access = accessGeneration;
                    content.hidden = false;
                    content.replaceChildren(node('p', { role: 'status' }, labels.identity_loading));
                    let result;
                    try { result = observed || await request(`${endpoint}identity/`); }
                    catch (error) {
                        if (live() && box.isConnected && token === serial) {
                            clearDenied(error);
                            if (![401, 403].includes(error.status)) content.replaceChildren(
                                node('p', { role: 'status' }, labels.identity_failed),
                                button(labels.refresh_identity, loadIdentity),
                                button(labels.close_identity, () => {
                                    serial++; content.replaceChildren(); content.hidden = true; review.focus();
                                }));
                        }
                        throw error;
                    }
                    if (!live() || !box.isConnected || token !== serial || access !== accessGeneration) return;
                    const close = button(labels.close_identity, () => {
                        if (editor?.beforeLeave && !editor.beforeLeave()) return;
                        identityEditors.delete(editor); editor = null;
                        serial++; content.replaceChildren(); content.hidden = true; review.focus();
                    });
                    const details = node('dl', { class: 'row g-3 mb-3' },
                        ...['given_name', 'family_name', 'institutional_id'].map(key => node('div', { class: 'col-12 col-lg-6' },
                            node('dt', {}, labels[key]), node('dd', { class: 'text-break' }, result[key]))));
                    content.replaceChildren(node('h5', {}, labels.current_identity), details,
                        node('p', { class: 'form-text' }, labels.current_help));
                    const actions = node('div', { class: 'd-flex flex-wrap gap-2 mt-3' });
                    if (staff) {
                        const host = node('div');
                        actions.append(button(labels.edit_names, async () => {
                            try {
                                editor = await openEditor('identity', host, {
                                    current: () => request(`${endpoint}identity/`),
                                    saved: observed => {
                                        identityEditors.delete(editor); editor = null; return loadIdentity(observed);
                                    }, denied: clearDenied,
                                });
                            } catch (error) { clearDenied(error); throw error; }
                            if (editor) identityEditors.add(editor);
                        }));
                        content.append(actions, host);
                    } else content.append(actions);
                    actions.append(button(labels.refresh_identity, loadIdentity), close);
                    syncPending(); close.focus();
                }
                box.append(review, content);
            }
            function card(item) {
                const box = node('article', { class: `border rounded mb-3 ${item.area === 'identity' ? 'p-2 p-sm-3' : 'p-3'}`, 'aria-label': `${areas[item.area] || 'Profile'} request` });
                box.append(node('h4', {}, areas[item.area] || 'Profile update'),
                    node('p', {}, `${statuses[item.status] || 'Unavailable'} · Requested ${item.created_at || ''}`),
                    node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, item.instructions));
                if (item.response) box.append(node('p', { class: 'text-break' }, `Owner response: ${item.response}`));
                if (item.resolution) box.append(node('p', { class: 'text-break' }, `Staff resolution: ${item.resolution}`));
                const pending = ['requested', 'responded'].includes(item.status);
                if (pending && item.area === 'identity' && !item.owner_changed) identityReview(box);
                else if (pending && areas[item.area]) box.append(button(`Open ${areas[item.area].toLowerCase()}`, () => openEditor(item.area)));
                if (item.owner_changed) box.append(node('p', {}, 'The account link changed. Cancel this request before creating another.'));
                if (!pending || (item.owner_changed && !staff)) {
                    if (drafts.has(item.id)) box.append(node('p', { class: 'text-break' }, `Unsent draft: ${drafts.get(item.id).message}`));
                    return box;
                }
                if (!staff && item.status !== 'requested') {
                    if (drafts.has(item.id)) box.append(node('p', { class: 'text-break' }, `Unsent draft: ${drafts.get(item.id).message}`));
                    return box;
                }
                const form = node('form', { class: 'mt-3' });
                let action = null;
                if (staff) {
                    action = node('select', { class: 'form-select', id: `${identity}-${item.id}-action` },
                        ...(!item.owner_changed ? [node('option', { value: 'close' }, 'Close after reviewing details')] : []),
                        node('option', { value: 'cancel' }, 'Cancel this request'));
                    form.append(node('label', { for: action.id, class: 'form-label' }, 'Request outcome'), action);
                }
                const input = messageField(form, staff ? 'Resolution note visible to the owner' : 'Update for staff', item.id);
                const savedDraft = drafts.get(item.id);
                input.value = savedDraft?.message || '';
                if (action && savedDraft?.action && [...action.options].some(option => option.value === savedDraft.action)) action.value = savedDraft.action;
                const remember = () => drafts.set(item.id, { message: input.value, action: action?.value });
                input.addEventListener('input', remember);
                action?.addEventListener('change', remember);
                const save = node('button', { type: 'submit', class: 'btn btn-primary mt-2' },
                    staff ? 'Save request outcome' : 'Send update for review');
                form.append(node('p', { class: 'form-text' }, item.area === 'identity'
                    ? (staff ? labels.staff_help : labels.owner_help) : staff
                    ? 'Review the current details before closing. Closure records follow-up, not approval of a credential or academic decision.'
                    : 'Save any changed details in the editor first. You can also explain why the current information is already correct.'), save);
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (identityDraftPending() || !form.reportValidity()) return;
                    const scope = accessGeneration;
                    const data = { version: item.version, message: input.value, ...(staff ? { action: action.value } : {}) };
                    const path = `${endpoint}${encodeURIComponent(item.id)}/${staff ? 'resolve' : 'respond'}/`;
                    write(path, data, save, async () => {
                        drafts.delete(item.id);
                        await load(false, true);
                        if (!live() || scope !== accessGeneration) return;
                        notify(staff ? 'Request outcome saved.' : 'Your update is ready for staff review.');
                    });
                });
                box.append(form);
                return box;
            }
            function clearDenied(error) {
                if (![401, 403, 404].includes(error.status) || !live()) return;
                generation++; accessGeneration++; writing = false; pending = null;
                syncPending();
                drafts.clear(); currentNewId = null; next = null;
                identityEditors.clear();
                createForm = null; createButton?.remove(); createButton = null;
                formArea.replaceChildren(); active.replaceChildren(); more.hidden = true;
                status.textContent = 'Private request details cleared. Refresh after access is restored.';
                status.setAttribute('role', 'alert'); status.focus();
            }
            function createEditor() {
                if (!staff || createForm) return;
                const add = button('Request a profile update', () => {
                    createForm.hidden = false;
                    createForm.querySelector('select').focus();
                });
                controls.append(add); createButton = add;
                createForm = node('form', { class: 'mb-4', hidden: true });
                const area = node('select', { id: `${identity}-area`, name: 'area', class: 'form-select' },
                    ...Object.entries(availableAreas).map(([key, label]) => node('option', { value: key }, label)));
                createForm.append(node('label', { for: area.id, class: 'form-label' }, 'Information to update'), area);
                const message = messageField(createForm, 'Instructions visible to the owner', 'instructions');
                const save = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, 'Send profile update request');
                createForm.append(node('p', { class: 'form-text' }, 'Explain the next step. Keep confidential internal commentary out of this owner-visible message.'), save);
                createForm.addEventListener('submit', event => {
                    event.preventDefault();
                    if (identityDraftPending() || !createForm.reportValidity() || !currentNewId) return;
                    const scope = accessGeneration;
                    const data = { request_id: currentNewId, area: area.value, message: message.value };
                    write(endpoint, data, save, async () => {
                        finished = false; switcher.textContent = 'Finished requests';
                        const result = await load(false, true);
                        if (!live() || scope !== accessGeneration) return;
                        currentNewId = result.new_id;
                        message.value = ''; createForm.hidden = true;
                        notify('Profile update requested.');
                    });
                });
                formArea.append(createForm);
            }
            async function load(append = false, completing = false) {
                if (identityDraftPending() || ((pending || writing) && !completing)) return;
                const token = ++generation;
                const query = new URLSearchParams({ finished: finished ? '1' : '0' });
                if (area) query.set('area', area);
                if (append && next) query.set('after', next);
                let result;
                try { result = await request(`${endpoint}?${query}`); }
                catch (error) {
                    if (token === generation) clearDenied(error);
                    throw error;
                }
                if (!live() || token !== generation || ((pending || writing) && !completing)) return;
                if (!currentNewId) currentNewId = result.new_id;
                if (!append) { active.replaceChildren(); identityEditors.clear(); }
                const rows = result.items || [];
                active.append(...rows.map(card));
                next = result.next_after;
                more.hidden = !next;
                if (!append && !rows.length) active.append(node('p', {}, finished ? 'No finished requests.' : 'No active profile update requests.'));
                status.textContent = append ? 'Older requests loaded.' : 'Requests refreshed.';
                createEditor(); syncPending(); return result;
            }
            const beforeLeave = () => {
                if (identityDraftPending()) return false;
                const input = [...container.querySelectorAll('textarea')].find(field => field.value.trim());
                if (writing || pending || input || [...drafts.values()].some(draft => draft.message?.trim())) {
                    status.textContent = (writing || pending) ? 'Wait for the current request before leaving.'
                        : 'Your request draft is still here. Save or clear it before leaving.';
                    (input || refresh).focus();
                    return false;
                }
                return true;
            };
            task(load, refresh);
            return {
                beforeLeave,
                async compose(area = 'contact') {
                    if (!staff || !availableAreas[area] || !live()) return false;
                    if (pending || writing) return false;
                    if (!createForm) await load();
                    if (!createForm || !container.isConnected) return false;
                    const field = createForm.querySelector('select');
                    const message = createForm.querySelector('textarea');
                    if (writing || pending) {
                        status.textContent = 'Wait for the current request before starting another.';
                        return false;
                    }
                    if (field.value !== area && message.value.trim()) {
                        createForm.hidden = false;
                        status.textContent = 'Your current request instructions are still here. Save or clear them before choosing another area.';
                        message.focus();
                        return false;
                    }
                    field.value = area;
                    createForm.hidden = false;
                    message.focus();
                    return true;
                },
            };
        },
    });
})();
