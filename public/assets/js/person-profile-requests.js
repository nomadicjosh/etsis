/* Shared working requests; actual profile edits keep their existing authorizations and history. */
(() => {
    'use strict';
    let sequence = 0;
    const labels = JSON.parse(document.getElementById('profile-request-labels')?.textContent || '{}');
    window.profileRequestLabels = labels;
    const statuses = { requested: 'Update requested', responded: 'Ready for staff review', closed: 'Closed', cancelled: 'Cancelled' };
    // Facts an owner cannot change in their own editors, so they may raise a request about them.
    const ownerAreas = ['identity', 'photo', 'email'];
    const areas = { contact: 'Contact information', addresses: 'Dated addresses', emergency_contacts: 'Emergency contacts', education: 'Educational background', identity: labels.identity, photo: labels.photo, email: labels.email };
    // The proposed sign-in address on an owner's email request, as the server normalizes it.
    const proposedEmail = value => typeof value === 'string' && value.length <= 191 && value === value.trim().toLowerCase()
        && /^[^\s@]+@[^\s@]+$/.test(value);
    window.createPersonProfileRequests = ({ node, request, task, notify }) => ({
        mount(container, endpoint, { personId, staff = false, openEditor = () => {}, area = null, showHeading = true, onDenied = null } = {}) {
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
            let cursors = [];
            const drafts = new Map();
            const unsent = node('section', { hidden: true, 'aria-label': labels.unsent_updates });
            const identityEditors = new Set();
            const identityDraftPending = () => [...identityEditors].some(editor => !editor.beforeLeave());
            const button = (label, handler) => node('button', { type: 'button', class: 'btn btn-outline-primary',
                onclick: event => task(handler, event.currentTarget) }, label);
            const switcher = button('Finished requests', async () => {
                if (identityDraftPending()) return;
                await load({ target: !finished, trail: [] });
            });
            const refresh = button('Refresh requests', () => load());
            const more = button(labels.older_requests, () => {
                if (next) return load({ trail: [...cursors, next], focus: true });
            });
            const newer = button(labels.newer_requests, () => {
                if (cursors.length) return load({ trail: cursors.slice(0, -1), focus: true });
            });
            const heading = node('h4', { tabindex: '-1', hidden: true });
            const pages = node('nav', { 'aria-label': labels.profile_pages, hidden: true },
                node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }, newer, more));
            controls.append(refresh, switcher);
            container.append(...(showHeading ? [node('h3', {}, 'Profile update requests')] : []),
                node('p', { class: 'form-text' }, 'Use the existing editors to update details, then respond here. These requests do not change admissions, registration or account access.'),
                controls, formArea, heading, active, pages, unsent, status);
            const check = node('button', { type: 'button', class: 'btn btn-outline-primary', hidden: true },
                labels.receipt_check);
            const reference = node('p', { class: 'text-break', hidden: true });
            const output = node('div', { class: 'text-break', role: 'status', tabindex: '-1' });
            const input = node('input', { class: 'form-control', id: identity + '-lookup', required: true,
                autocomplete: 'off', spellcheck: 'false', pattern: '[0-7][0-9A-Ha-hJ-Kj-kM-Nm-nP-Tp-tV-Zv-z]{25}' });
            const lookup = node('form', {}, node('label', { for: input.id, class: 'form-label' }, labels.reference),
                input, node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, labels.receipt_find));
            const finder = node('details', { class: 'my-3' }, node('summary', {}, labels.receipt_find), lookup, output);
            controls.after(finder);
            status.after(reference, check);
            let reading = 0;
            const clearLookup = () => { reading++; output.replaceChildren(); };
            input.addEventListener('input', clearLookup);
            finder.addEventListener('toggle', () => { if (!finder.open) clearLookup(); });
            const expected = { request: 'requested', ask: 'responded', respond: 'responded', close: 'closed', cancel: 'cancelled' };
            const opening = action => action === 'request' || action === 'ask';
            function inScope(row) {
                return validId(personId) && row?.person_id === personId && row.channel === (staff ? 'staff' : 'owner')
                    && Object.hasOwn(availableAreas, row.area);
            }
            function matches(row, proof) {
                return inScope(row) && row.area === proof.area && row.action === proof.action
                    && row.id === proof.request_id && row.status === expected[proof.action]
                    && row.version === (opening(proof.action) ? 0 : proof.version + 1);
            }
            function matchesCurrent(row, current) {
                if (!current || !Object.hasOwn(statuses, current.status) || !Number.isSafeInteger(current.version)
                    || current.version < row.version || current.version > 2) return false;
                if (current.version === row.version) return current.status === row.status;
                if (row.status === 'closed' || row.status === 'cancelled' || current.status === 'requested') return false;
                return current.status !== 'responded' || current.version === 1;
            }
            async function readReceipt(body) {
                const { items } = await request(endpoint + 'receipts/', 'POST', body);
                if (!Array.isArray(items) || !items.length) throw new Error(labels.receipt_missing);
                if (items.length > (body.action || !staff ? 1 : 2) || items.some((row, index) =>
                    !inScope(row) || row.id !== body.request_id
                    || (body.area && row.area !== body.area) || !Object.hasOwn(expected, row.action)
                    || (staff ? ['respond', 'ask'].includes(row.action) : !['respond', 'ask'].includes(row.action))
                    || row.status !== expected[row.action] || !Number.isSafeInteger(row.version)
                    || (opening(row.action) ? row.version !== 0 : row.action === 'respond'
                        ? row.version !== 1 : ![1, 2].includes(row.version))
                    || (index && (items[0].action !== 'request' || row.version === 0 || items[0].area !== row.area))
                    || (body.action && (body.action !== row.action || !matches(row, body)))
                    || (!body.action && (!matchesCurrent(row, row.current) || row.current.status !== items[0].current.status
                        || row.current.version !== items[0].current.version))
                    || !Number.isFinite(Date.parse(row.at)))) throw Object.assign(new Error(), { status: 403 });
                return items;
            }
            lookup.addEventListener('submit', async event => {
                event.preventDefault();
                if (writing || pending || !live() || !finder.open || !lookup.reportValidity()) return;
                const ticket = ++reading, id = input.value.toUpperCase();
                const current = () => live() && ticket === reading && finder.open && id === input.value.toUpperCase();
                output.textContent = labels.receipt_loading;
                try {
                    const items = await readReceipt({ request_id: id, ...(area ? { area } : {}) });
                    if (!current()) return;
                    output.replaceChildren(node('p', {}, labels.receipt_help), node('code', { class: 'text-body' }, id),
                        ...items.map(item => node('p', {}, [areas[item.area], labels.receipt_actions[item.action],
                            new Date(item.at).toLocaleString()].join(' · '))),
                        node('p', {}, labels.receipt_current + ' · ' + labels.receipt_statuses[items[0].current.status]));
                } catch (error) {
                    if (!current()) return;
                    clearDenied(error);
                    if (!current()) return;
                    output.textContent = labels.receipt_missing;
                }
                output.focus();
            });
            check.addEventListener('click', () => {
                if (!writing && pending && !check.disabled && !check.hidden) void execute(pending, true);
            });
            function syncPending() {
                if (!live()) return;
                reference.hidden = !pending;
                check.hidden = !pending || writing;
                if (pending || writing) {
                    locks ||= new Map();
                    for (const control of container.querySelectorAll('button, input, textarea, select')) {
                        if (!locks.has(control)) locks.set(control, control.disabled);
                        control.disabled = true;
                    }
                    if (pending && !writing && pending.control.isConnected) {
                        pending.control.disabled = pending.accepted;
                        check.disabled = false;
                    }
                } else {
                    for (const [control, disabled] of locks || []) if (control.isConnected) control.disabled = disabled;
                    locks = null;
                }
            }
            function write(path, data, control, proof, complete) {
                if (writing || !live() || !container.contains(control)) return;
                if (pending && (pending.control !== control || pending.accepted)) return;
                pending ||= { path, data: structuredClone(data), control, label: control.textContent, proof,
                    complete, scope: accessGeneration, accepted: false };
                return execute(pending, false);
            }
            function execute(command, checking) {
                if (writing || !live() || command !== pending) return;
                clearLookup();
                reference.replaceChildren(labels.reference + ' · ', node('code', { class: 'text-body' },
                    command.proof.request_id), ' ', labels.receipt_keep);
                writing = true;
                status.textContent = checking ? labels.receipt_loading : '';
                status.setAttribute('role', 'status');
                syncPending();
                return task(async () => {
                    try {
                        if (checking) {
                            await readReceipt({ ...command.proof, message: command.data.message });
                        } else {
                            const saved = await request(command.path, 'POST', command.data);
                            if (!matches(saved, command.proof)) throw Object.assign(new Error(), { status: 403 });
                        }
                        if (!live() || command.scope !== accessGeneration) return;
                        command.accepted = true;
                        await command.complete();
                        if (!live() || command.scope !== accessGeneration) return;
                        if (command.control.isConnected) command.control.textContent = command.label;
                        pending = null;
                        status.replaceChildren(labels.receipt_actions[command.proof.action] + ' · ',
                            node('code', { class: 'text-body text-break' }, command.proof.request_id));
                        status.focus();
                    } catch (error) {
                        if (!live() || command.scope !== accessGeneration) return;
                        clearDenied(error);
                        if (command.scope !== accessGeneration) return;
                        if (command.accepted) {
                            command.control.textContent = command.label;
                            status.textContent = labels.receipt_refresh;
                        } else if (checking) {
                            status.textContent = labels.receipt_missing;
                        } else if ([400, 409, 410, 422].includes(error.status)) {
                            pending = null; command.control.textContent = command.label;
                            const emailField = error.status === 422 && command.proof.action === 'ask'
                                && Array.isArray(error.fields) && error.fields.some(field => field?.field === 'requested_email');
                            status.textContent = error.status === 409
                                ? (command.proof.action === 'ask' ? labels.ask_exists : labels.request_changed)
                                : emailField ? labels.email_own : recoveryLabels.profile_failed;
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
            async function currentIdentity() {
                const result = await request(`${endpoint}identity/`);
                const name = value => typeof value === 'string' && value.trim() && [...value].length <= 191
                    && !/[\x00-\x1F\x7F]/.test(value);
                if (!validId(personId) || result?.person_id !== personId || result.channel !== (staff ? 'staff' : 'owner')
                    || !name(result.given_name) || !name(result.family_name) || typeof result.institutional_id !== 'string'
                    || !/^[A-Z0-9][A-Z0-9._-]{0,31}$/.test(result.institutional_id)) {
                    throw Object.assign(new Error(labels.private_cleared), { status: 403 });
                }
                return result;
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
                    try { result = observed || await currentIdentity(); }
                    catch (error) {
                        if (live() && box.isConnected && token === serial && access === accessGeneration) {
                            if ([401, 403, 404].includes(error.status)) { clearDenied(error); return; }
                            content.replaceChildren(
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
                                    current: currentIdentity,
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
            function showUnsent() {
                unsent.replaceChildren();
                unsent.hidden = true;
                for (const [id, draft] of drafts) {
                    if (!draft.message.trim() || active.querySelector('#' + identity + '-' + id)) continue;
                    if (unsent.hidden) {
                        unsent.hidden = false;
                        unsent.append(node('h4', {}, labels.unsent_updates), node('p', {}, labels.unsent_help));
                    }
                    const discard = button(labels.discard_draft, () => {
                        if (!live() || writing || pending || !unsent.contains(discard) || drafts.get(id) !== draft) return;
                        if (!window.confirm(labels.discard_confirm)) return;
                        drafts.delete(id);
                        showUnsent();
                        status.setAttribute('role', 'status');
                        status.textContent = labels.discarded;
                        status.focus();
                    });
                    unsent.append(node('div', { class: 'border rounded mb-3 p-3 text-break' },
                        node('h5', {}, areas[draft.area]),
                        node('p', {}, labels.reference + ' · ', node('code', { class: 'text-body' }, id)),
                        node('p', { style: 'white-space: pre-wrap' }, draft.message), discard));
                }
            }
            function card(item) {
                const box = node('article', { class: `border rounded mb-3 ${item.area === 'identity' ? 'p-2 p-sm-3' : 'p-3'}`, 'aria-label': `${areas[item.area] || 'Profile'} request` });
                box.append(node('h4', {}, areas[item.area] || 'Profile update'),
                    node('p', {}, item.origin === 'owner'
                        ? `${statuses[item.status] || 'Unavailable'} · ${labels.asked_on} ${item.created_at || ''}`
                        : `${statuses[item.status] || 'Unavailable'} · Requested ${item.created_at || ''}`),
                    node('p', { class: 'text-break' }, labels.reference + ' · ', node('code', { class: 'text-body' }, item.id)));
                if (item.origin === 'owner') {
                    box.append(node('p', { class: 'text-break', style: 'white-space: pre-wrap' },
                        `${staff ? labels.owner_asked : labels.you_asked}: ${item.response}`));
                    if (item.area === 'email' && item.requested_email) {
                        box.append(node('p', { class: 'text-break' }, `${labels.requested_email}: `,
                            node('span', { class: 'fw-semibold' }, item.requested_email)));
                        if (staff && ['requested', 'responded'].includes(item.status)) {
                            box.append(node('p', { class: 'alert alert-warning py-2 mb-2' }, labels.email_warning));
                            if (item.requested_email_in_use === true) {
                                box.append(node('p', { class: 'alert alert-danger py-2 mb-2' }, labels.email_in_use));
                            }
                        }
                    }
                } else {
                    box.append(node('p', { class: 'text-break', style: 'white-space: pre-wrap' }, item.instructions));
                    if (item.response) box.append(node('p', { class: 'text-break' }, `Owner response: ${item.response}`));
                }
                if (item.resolution) box.append(node('p', { class: 'text-break' }, `Staff resolution: ${item.resolution}`));
                const editable = ['requested', 'responded'].includes(item.status);
                if (editable && item.area === 'identity' && !item.owner_changed) identityReview(box);
                else if (editable && !item.owner_changed && areas[item.area] && (staff || item.area !== 'email')) {
                    const action = item.area === 'photo' ? labels.open_photo : item.area === 'email' ? labels.open_account
                        : `Open ${areas[item.area].toLowerCase()}`;
                    box.append(button(action, () => openEditor(item.area)));
                }
                if (item.owner_changed) box.append(node('p', {}, 'The account link changed. Cancel this request before creating another.'));
                if (!editable || (!staff && item.status !== 'requested')) return box;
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
                if (action && item.owner_changed && savedDraft && savedDraft.action !== 'cancel') {
                    action.prepend(node('option', { value: '' }, labels.choose_outcome));
                    action.value = '';
                    action.required = true;
                }
                const remember = () => {
                    if (live() && active.contains(input) && !writing && !pending) {
                        drafts.set(item.id, { message: input.value, action: action?.value, area: item.area });
                    }
                };
                input.addEventListener('input', remember);
                action?.addEventListener('change', remember);
                const save = node('button', { type: 'submit', class: 'btn btn-primary mt-2' },
                    staff ? 'Save request outcome' : 'Send update for review');
                form.append(node('p', { class: 'form-text' }, item.area === 'photo'
                    ? (staff ? labels.staff_photo_help : labels.photo_help) : item.area === 'identity'
                    ? (staff ? labels.staff_help : labels.owner_help) : staff
                    ? 'Review the current details before closing. Closure records follow-up, not approval of a credential or academic decision.'
                    : 'Save any changed details in the editor first. You can also explain why the current information is already correct.'), save);
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (identityDraftPending() || !form.reportValidity()) return;
                    const scope = accessGeneration;
                    const data = { version: item.version, message: input.value, ...(staff ? { action: action.value } : {}) };
                    const path = `${endpoint}${encodeURIComponent(item.id)}/${staff ? 'resolve' : 'respond'}/`;
                    const proof = { request_id: item.id, area: item.area, action: data.action || 'respond', version: item.version };
                    write(path, data, save, proof, async () => {
                        drafts.delete(item.id);
                        await load({ completing: true });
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
                clearLookup(); finder.open = false; input.value = ''; reference.replaceChildren();
                drafts.clear(); showUnsent(); currentNewId = null; next = null;
                identityEditors.clear();
                createForm = null; createButton?.remove(); createButton = null;
                formArea.replaceChildren(); active.replaceChildren(); pages.hidden = true;
                cursors = []; heading.hidden = true; heading.textContent = '';
                status.textContent = labels.private_cleared;
                status.setAttribute('role', 'alert'); status.focus();
                onDenied?.();
            }
            function createEditor() {
                if (createForm) return;
                if (!staff) return askEditor();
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
                    const proof = { request_id: currentNewId, area: area.value, action: 'request', version: 0 };
                    write(endpoint, data, save, proof, async () => {
                        const result = await load({ completing: true, target: false, trail: [] });
                        if (!live() || scope !== accessGeneration) return;
                        currentNewId = result.new_id;
                        message.value = ''; createForm.hidden = true;
                        notify('Profile update requested.');
                    });
                });
                formArea.append(createForm);
            }
            // The owner raises a request about a fact they cannot change themselves; staff reply and close it.
            function askEditor() {
                const choices = Object.entries(availableAreas).filter(([key]) => ownerAreas.includes(key));
                if (!choices.length) return;
                const add = button(labels.ask_open, () => {
                    createForm.hidden = false;
                    (createForm.querySelector('select') || createForm.querySelector('textarea')).focus();
                });
                controls.append(add); createButton = add;
                createForm = node('form', { class: 'mb-4', hidden: true, 'aria-label': labels.ask_open });
                const area = node('select', { id: `${identity}-ask-area`, name: 'area', class: 'form-select' },
                    ...choices.map(([key, label]) => node('option', { value: key }, label)));
                if (choices.length > 1) createForm.append(node('label', { for: area.id, class: 'form-label' }, labels.ask_area), area);
                // A sign-in email request also names the address to move to; other records need only a message.
                const emailBox = node('div', { class: 'mb-2', hidden: true });
                const email = node('input', { id: `${identity}-ask-email`, name: 'requested_email', type: 'email',
                    class: 'form-control', maxlength: 191, autocomplete: 'email', spellcheck: 'false' });
                const emailHelp = node('p', { class: 'form-text', id: `${identity}-ask-email-help` }, labels.ask_email_help);
                email.setAttribute('aria-describedby', emailHelp.id);
                emailBox.append(node('label', { for: email.id, class: 'form-label' }, labels.ask_email), email, emailHelp);
                createForm.append(emailBox);
                const chosenArea = () => choices.length > 1 ? area.value : choices[0][0];
                const syncEmail = () => {
                    const wanted = chosenArea() === 'email';
                    emailBox.hidden = !wanted; email.required = wanted;
                    if (!wanted) email.value = '';
                };
                area.addEventListener('change', syncEmail);
                syncEmail();
                const message = messageField(createForm, labels.ask_message, 'ask');
                const help = node('p', { class: 'form-text', id: `${identity}-ask-help` }, labels.ask_help);
                message.setAttribute('aria-describedby', help.id);
                const save = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, labels.ask_send);
                const clear = node('button', { type: 'button', class: 'btn btn-outline-secondary mt-2 ms-2' }, labels.ask_close);
                clear.addEventListener('click', () => {
                    if (writing || pending) return;
                    if ((message.value.trim() || email.value.trim()) && !window.confirm(labels.discard_confirm)) return;
                    message.value = ''; email.value = ''; createForm.hidden = true; add.focus();
                });
                createForm.append(help, save, clear);
                createForm.addEventListener('submit', event => {
                    event.preventDefault();
                    if (identityDraftPending() || !createForm.reportValidity() || !currentNewId) return;
                    const scope = accessGeneration;
                    const chosen = chosenArea();
                    const data = { request_id: currentNewId, area: chosen, message: message.value };
                    if (chosen === 'email') data.requested_email = email.value;
                    const proof = { request_id: currentNewId, area: chosen, action: 'ask', version: 0 };
                    write(endpoint, data, save, proof, async () => {
                        const result = await load({ completing: true, target: false, trail: [] });
                        if (!live() || scope !== accessGeneration) return;
                        currentNewId = result.new_id;
                        message.value = ''; email.value = ''; createForm.hidden = true;
                        notify(labels.ask_sent);
                    });
                });
                formArea.append(createForm);
            }
            const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
            function validPage(result, target, after) {
                if (!validId(personId) || result?.person_id !== personId || result.channel !== (staff ? 'staff' : 'owner')
                    || result.finished !== target || result.after !== after || result.area !== area || !validId(result.new_id)
                    || !Array.isArray(result.items) || result.items.length > 10) return false;
                const rows = result.items;
                return (result.next_after === null || rows.length === 10 && rows.at(-1)?.id === result.next_after)
                    && rows.every((item, index) => validId(item?.id) && (!after || item.id < after)
                        && (!index || item.id < rows[index - 1].id) && Object.hasOwn(availableAreas, item.area)
                        && (!drafts.has(item.id) || drafts.get(item.id).area === item.area)
                        && (staff || item.owner_changed === false) && typeof item.owner_changed === 'boolean'
                        && Object.hasOwn(statuses, item.status) && ['closed', 'cancelled'].includes(item.status) === target
                        && [undefined, 'staff', 'owner'].includes(item.origin)
                        && (item.origin !== 'owner' || (ownerAreas.includes(item.area) && item.instructions === null))
                        && (item.origin === 'owner' && item.area === 'email'
                            ? proposedEmail(item.requested_email) : [undefined, null].includes(item.requested_email))
                        && (item.requested_email_in_use === undefined
                            || (staff && typeof item.requested_email_in_use === 'boolean'))
                        && (target ? [1, 2].includes(item.version)
                            : item.version === (item.status === 'requested' || item.origin === 'owner' ? 0 : 1)));
            }
            async function load({ completing = false, target = finished, trail = cursors, focus = false } = {}) {
                if (identityDraftPending() || ((pending || writing) && !completing)) return;
                const token = ++generation;
                const query = new URLSearchParams({ finished: target ? '1' : '0' });
                if (area) query.set('area', area);
                const after = trail.at(-1) ?? null;
                if (after) query.set('after', after);
                let result;
                try { result = await request(`${endpoint}?${query}`); }
                catch (error) {
                    if (!live() || token !== generation) return;
                    clearDenied(error);
                    if (token !== generation) return;
                    if (completing) throw error;
                    status.setAttribute('role', 'alert');
                    status.textContent = labels.list_failed;
                    status.focus();
                    return;
                }
                if (!live() || token !== generation || ((pending || writing) && !completing)) return;
                if (!validPage(result, target, after)) {
                    clearDenied({ status: 403 });
                    return;
                }
                finished = target;
                switcher.textContent = finished ? 'Active requests' : 'Finished requests';
                status.setAttribute('role', 'status');
                if (!currentNewId) currentNewId = result.new_id;
                cursors = trail;
                heading.hidden = !finished;
                heading.textContent = finished ? labels.finished_page.replace('{page}', () => cursors.length + 1) : '';
                active.replaceChildren();
                identityEditors.clear();
                const rows = result.items || [];
                active.append(...rows.map(card));
                showUnsent();
                next = result.next_after;
                more.hidden = !next;
                newer.hidden = cursors.length === 0;
                pages.hidden = newer.hidden && more.hidden;
                if (!rows.length) active.append(node('p', {}, finished ? 'No finished requests.' : 'No active profile update requests.'));
                status.textContent = labels.refreshed;
                createEditor();
                syncPending();
                if (focus) (finished ? heading : status).focus();
                return result;
            }
            const beforeLeave = () => {
                if (identityDraftPending()) return false;
                const input = [...container.querySelectorAll('textarea')].find(field => field.value.trim());
                if (writing || pending || input || [...drafts.values()].some(draft => draft.message?.trim())) {
                    status.textContent = (writing || pending) ? 'Wait for the current request before leaving.'
                        : 'Your request draft is still here. Save or clear it before leaving.';
                    (input || unsent.querySelector('button') || refresh).focus();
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
