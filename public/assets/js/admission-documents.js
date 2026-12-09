/* One private document editor for applicant and admissions routes. No file/body browser storage or inline previews. */
(() => {
    'use strict';
    let sequence = 0;
    window.createAdmissionDocuments = ({ node, request, task, notify, holdLabels = {}, retentionLabels = {}, uploadLabels = {}, evidenceLabels: E = {} }) => ({
        summary(container, evidence) {
            const section = node('section', { class: 'record-section' }, node('h4', { class: 'h6' }, 'Decision evidence'));
            if (evidence?.length) section.append(node('ul', {}, ...evidence.map(file => node('li', { class: 'text-break private-text' }, file.name))));
            else section.append(node('p', {}, evidence === null ? 'Earlier document evidence was not recorded.' : 'No uploaded files were selected for this decision.'));
            container.append(section);
        },
        evidence(container, application, selected = []) {
            const choices = new Map(selected.map(file => [file.id, { id: file.id, version: file.version }]));
            const content = node('div', { hidden: true, id: `decision-evidence-${++sequence}`, class: 'mt-2' });
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-atomic': 'true', class: 'form-text' });
            const toggle = node('button', { type: 'button', class: 'btn btn-outline-secondary',
                'aria-expanded': 'false', 'aria-controls': content.id }, 'Choose evidence');
            let loading = false, failed = false, files = null;
            const active = () => window.privateWorkflowActive(container);
            const idValid = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
            const versionValid = value => Number.isSafeInteger(value) && value >= 1;
            const valid = data => Array.isArray(data?.items) && data.items.length <= 20
                && new Set(data.items.map(file => file?.id)).size === data.items.length
                && data.items.every(file => idValid(file?.id) && versionValid(file.version)
                    && typeof file.name === 'string' && file.name.trim() && file.name.length <= 240
                    && typeof file.can_select_evidence === 'boolean' && typeof file.can_download === 'boolean');
            const block = (message, focus = true) => {
                status.setAttribute('role', 'alert'); status.textContent = message;
                if (focus) status.focus();
            };
            const count = () => {
                status.setAttribute('role', 'status');
                status.textContent = E.count.replace('{count}', choices.size);
            };
            const currentChoices = () => files && [...choices.values()].every(choice => files.some(file =>
                file.id === choice.id && file.version === choice.version && file.can_select_evidence));
            const button = (label, run) => node('button', { type: 'button', class: 'btn btn-outline-secondary btn-sm text-wrap',
                onclick: event => {
                    if (active() && !loading && !content.hidden && event.currentTarget.isConnected) return run(event.currentTarget);
                },
            }, label);
            const refresh = () => button(E.refresh, control => task(load, control));
            function paint(focusId = null) {
                const group = node('fieldset', {}, node('legend', { class: 'h6' }, 'Files used for this decision'));
                group.append(node('p', { class: 'form-text' }, 'Choose available files you relied on, up to ten. A safety scan does not verify a document’s authenticity.'));
                let target = null;
                const refreshButton = refresh();
                for (const file of files) {
                    const id = `evidence-choice-${++sequence}`, prior = choices.get(file.id);
                    const checkbox = node('input', { type: 'checkbox', id, class: 'form-check-input',
                        checked: !!prior, disabled: !file.can_select_evidence && !prior });
                    if (file.id === focusId) target = checkbox;
                    const row = node('div', { class: 'form-check mb-3' }, checkbox,
                        node('label', { for: id, class: 'form-check-label text-break' }, file.name));
                    if (!file.can_select_evidence) row.append(node('p', { class: 'form-text' }, E.unavailable));
                    if (prior && file.can_select_evidence && prior.version !== file.version) {
                        const update = button(E.use_current, () => {
                            choices.set(file.id, { id: file.id, version: file.version }); paint(file.id);
                        });
                        update.setAttribute('aria-label', E.use_named.replace('{file}', file.name));
                        row.append(node('p', { class: 'form-text' }, E.changed), update);
                    }
                    if (file.can_download) row.append(node('a', { href: `/sis/applications/${application}/documents/${file.id}/download/`,
                        class: 'btn btn-link btn-sm', download: '', 'aria-label': `Download ${file.name}` }, 'Download'));
                    checkbox.addEventListener('change', () => {
                        if (!active() || loading || !checkbox.isConnected) return;
                        if (!checkbox.checked) choices.delete(file.id);
                        else if (file.can_select_evidence && choices.size < 10) choices.set(file.id, { id: file.id, version: file.version });
                        else { checkbox.checked = false; block(E.limit, false); return; }
                        paint(file.id);
                    });
                    group.append(row);
                }
                if (!files.length) group.append(node('p', {}, 'No uploaded documents are available.'));
                const missing = [...choices.keys()].filter(key => !files.some(file => file.id === key));
                if (missing.length) group.append(node('p', { class: 'alert alert-warning' }, E.missing),
                    button(E.remove_missing, () => {
                        missing.forEach(key => choices.delete(key)); paint(); status.focus();
                    }));
                group.append(refreshButton, button('Clear selection', () => {
                    choices.clear(); paint(); status.focus();
                }));
                content.replaceChildren(group);
                count();
                if (!currentChoices()) block(E.review_changed, false);
                if (focusId) (target && !target.disabled ? target : refreshButton).focus();
            }
            async function load() {
                if (loading || !active()) return;
                loading = true; failed = false; files = null; toggle.disabled = true;
                content.replaceChildren(); status.setAttribute('role', 'status'); status.textContent = E.loading; status.focus();
                try {
                    const data = await request(`/sis/applications/${application}/documents/`);
                    if (!active()) return;
                    if (!valid(data)) throw new Error();
                    files = data.items; loading = false; paint(); status.focus();
                } catch (error) {
                    if (!active()) return;
                    failed = true;
                    if ([401, 403, 404].includes(error.status)) {
                        choices.clear(); block(E.denied);
                    } else {
                        content.replaceChildren(button(E.retry, control => task(load, control))); block(E.failed);
                    }
                } finally { loading = false; toggle.disabled = false; }
            }
            toggle.addEventListener('click', () => {
                if (loading || !active()) return;
                if (!content.hidden) { content.hidden = true; toggle.setAttribute('aria-expanded', 'false'); return; }
                content.hidden = false; toggle.setAttribute('aria-expanded', 'true');
                if (!files || failed) task(load, toggle);
            });
            container.append(toggle, content, status); count();
            return { beforeLeave: () => !loading, hasSelection: () => choices.size > 0, selection: () => {
                if (loading || failed || choices.size && !currentChoices()) {
                    content.hidden = false; toggle.setAttribute('aria-expanded', 'true');
                    block(failed || !files ? E.load_before_review : E.review_changed);
                    if (!loading && !failed && !files) void task(load, toggle);
                    return null;
                }
                return [...choices.values()].sort((a, b) => a.id < b.id ? -1 : a.id > b.id ? 1 : 0);
            } };
        },
        mount(container, application, { staff = false, toggleTarget = null, label = '' } = {}) {
            const base = `${staff ? '/sis' : '/portal/api'}/applications/${application}/documents/`;
            const content = node('section', { hidden: true, class: 'admission-workbench mt-3', 'aria-label': 'Application documents' });
            const toggle = node('button', { type: 'button', class: 'btn btn-outline-primary',
                'aria-expanded': 'false', 'aria-controls': `admission-documents-${++sequence}` }, 'Documents');
            content.id = toggle.getAttribute('aria-controls');
            if (label) toggle.setAttribute('aria-label', `Documents for ${label}`);
            let serial = 0, expanded = false, pending = false, opening = null, leave = () => true;
            const alive = ticket => ticket === serial && (window.privateWorkflowActive?.(container) ?? container.isConnected);
            async function load(uploaded = null, announce = true) {
                const ticket = serial;
                const loading = node('p', { role: 'status', class: 'form-text' }, 'Loading application documents…');
                if (announce) content.append(loading);
                try {
                    const data = await request(base);
                    if (!alive(ticket)) return;
                    if (!Array.isArray(data?.items) || typeof data.enabled !== 'boolean') {
                        throw new Error(holdLabels.documents_read_failed);
                    }
                    draw(data, ticket + 1, uploaded);
                    serial++;
                    return true;
                } catch (error) {
                    if (!alive(ticket)) return;
                    if ([401, 403, 404].includes(error.status)) {
                        const notice = node('p', { role: 'status', tabindex: '-1' }, 'Application documents are no longer available with your current access.');
                        serial++;
                        content.replaceChildren(notice); leave = () => true; notice.focus();
                        return;
                    }
                    throw error;
                } finally { loading.remove(); }
            }
            async function readPanel() {
                if (!expanded || opening === serial || !alive(serial)) return;
                const ticket = serial;
                opening = ticket;
                const activity = node('p', { role: 'status', tabindex: '-1', class: 'form-text' }, uploadLabels.loading_list);
                content.replaceChildren(activity); activity.focus();
                try { await load(null, false); }
                catch {
                    if (!alive(ticket)) return;
                    const retry = node('button', { type: 'button', class: 'btn btn-outline-primary text-wrap',
                        onclick: () => { if (alive(ticket)) return task(readPanel); },
                    }, uploadLabels.retry_inventory);
                    activity.setAttribute('role', 'alert'); activity.textContent = uploadLabels.list_failed;
                    content.replaceChildren(activity, retry); activity.focus();
                } finally { if (opening === ticket) opening = null; }
            }
            function draw(data, ticket, uploaded = null) {
                const status = node('p', { role: 'status', 'aria-atomic': 'true', class: 'form-text' });
                const controls = node('fieldset', { class: 'record-form-section admission-document-panel' }, node('legend', { class: 'h5', tabindex: '-1' }, label ? `Application documents · ${label}` : 'Application documents'));
                const helpId = `document-help-${++sequence}`;
                const introduction = node('p', { id: helpId, class: 'form-text' }, 'PDF, JPEG and PNG · up to 5 MiB each. Files stay private and need a background safety scan before download. Admissions reviews the checklist separately.');
                controls.append(introduction);
                let fileInput = null; const drafts = [];
                let uploadIntent = null, uploadRetry = null;
                let holdLeave = () => true, categoryLeave = () => true;
                let activeSettings = null, activeButton = null, controlEpoch = 0;
                const documentDraftsGuard = () => {
                    const changed = drafts.find(draft => draft.changed());
                    if (uploadIntent) {
                        uploadRetry?.focus();
                        return false;
                    }
                    if (pending || fileInput?.files?.length || changed) {
                        status.textContent = pending ? 'Wait for the current document request to finish.' : 'Save or clear document changes before starting another task.';
                        if (changed) changed.focus(); else fileInput?.focus(); return false;
                    }
                    return true;
                };
                async function write(run, recoverUpload = false) {
                    if (pending || uploadIntent && !recoverUpload) return;
                    pending = true; controls.disabled = true; toggle.disabled = true;
                    try { await run(); } catch (error) {
                        if (!alive(ticket)) return;
                        if (alive(ticket)) {
                            status.textContent = [401, 403, 404].includes(error.status)
                                ? 'Application documents are no longer available with your current access.'
                                : 'We couldn’t finish this request. Your selections are still here.';
                            if ([401, 403, 404].includes(error.status)) {
                                if (fileInput) fileInput.value = '';
                                fileInput = null; controls.replaceChildren(); holdLeave = categoryLeave = () => true;
                                drafts.splice(0); status.setAttribute('tabindex', '-1'); status.focus();
                                return;
                            }
                        }
                        throw error;
                    } finally { pending = false; controls.disabled = false; toggle.disabled = false; }
                }
                if (staff && data.can_retain && data.retention_holds) {
                    holdLeave = window.createAdmissionDocumentHolds({ node, request, task, notify, labels: holdLabels })(
                        controls, application, data.retention_holds,
                        { alive: () => alive(ticket), write, reload: load, beforeChange: leave,
                            beforeRequest: () => categoryLeave() && documentDraftsGuard(), status },
                    );
                }
                if (data.enabled) {
                    const form = node('form'), id = `admission-document-file-${++sequence}`;
                    fileInput = node('input', { type: 'file', name: 'document', id, class: 'form-control',
                        accept: '.pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg', required: true, 'aria-describedby': helpId });
                    const upload = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, 'Upload document');
                    let uploadId = data.upload_id, originalFile = null, originalVisibility = null;
                    const visibilityId = `document-upload-visibility-${++sequence}`;
                    const uploadVisibility = staff && data.can_retain ? node('input', { type: 'checkbox', id: visibilityId, class: 'form-check-input' }) : null;
                    const clear = node('button', { type: 'button', class: 'btn btn-link mt-2', onclick: () => {
                        if (uploadIntent) return;
                        fileInput.value = ''; fileInput.focus();
                    } }, 'Clear selection');
                    uploadRetry = node('button', { type: 'button', class: 'btn btn-outline-primary mt-2 text-wrap', hidden: true });
                    form.append(node('label', { for: id, class: 'form-label' }, 'Choose a document'), fileInput, upload, clear, uploadRetry);
                    if (uploadVisibility) form.append(node('div', { class: 'form-check mt-2' }, uploadVisibility,
                        node('label', { for: visibilityId, class: 'form-check-label' }, 'Show uploaded file to applicant')));
                    if (staff) form.append(node('p', { class: 'form-text' }, 'Staff uploads start as staff-only. Records staff control applicant access.'));
                    const lockSelection = lock => {
                        for (const control of [fileInput, upload, clear, uploadVisibility].filter(Boolean)) control.disabled = lock;
                    };
                    const offerRetry = (label, message) => {
                        uploadRetry.textContent = label; uploadRetry.hidden = false;
                        status.textContent = message; status.setAttribute('role', 'alert');
                        status.tabIndex = -1; status.focus();
                    };
                    const sendOriginal = async () => {
                        const intent = uploadIntent;
                        if (!intent || !alive(ticket)) return;
                        uploadRetry.hidden = true;
                        status.setAttribute('role', 'status');
                        if (!intent.accepted) {
                            status.textContent = 'Uploading document…';
                            const body = new FormData();
                            body.set('upload_id', intent.id); body.set('document', intent.file); body.set('visible', intent.visible ? '1' : '0');
                            try {
                                const receipt = await request(base, 'POST', body);
                                if (!alive(ticket)) return;
                                if (receipt?.id !== intent.id || !(Object.hasOwn(labels, receipt.status)
                                    || receipt.status === 'purged')) throw new Error();
                                intent.accepted = true;
                            } catch (error) {
                                if (!alive(ticket)) return;
                                if ([401, 403, 404].includes(error.status)) { uploadIntent = null; throw error; }
                                if ([400, 409, 410, 422].includes(error.status)) {
                                    uploadIntent = null; lockSelection(false);
                                    status.setAttribute('role', 'alert'); status.textContent = uploadLabels.refused;
                                    status.tabIndex = -1; status.focus();
                                } else offerRetry(uploadLabels.retry_upload, uploadLabels.uncertain);
                                return;
                            }
                        }
                        try {
                            const shown = await load(intent.id);
                            if (!shown && alive(ticket)) uploadIntent = null;
                        } catch (error) {
                            if (!alive(ticket)) return;
                            offerRetry(uploadLabels.retry_inventory, uploadLabels.inventory_failed);
                        }
                    };
                    uploadRetry.addEventListener('click', () => {
                        if (!alive(ticket) || pending || !uploadIntent) return;
                        task(() => write(sendOriginal, true), uploadRetry);
                    });
                    form.addEventListener('submit', event => {
                        event.preventDefault();
                        if (uploadIntent) return;
                        if (!holdLeave() || !categoryLeave()) return;
                        const changed = drafts.find(draft => draft.changed());
                        if (changed) { status.textContent = 'Finish or clear retention changes before uploading.'; changed.focus(); return; }
                        const file = fileInput.files[0];
                        if (!file || !form.reportValidity()) return;
                        if (file.size > data.max_bytes) { status.textContent = 'Choose a document of up to 5 MiB.'; fileInput.focus(); return; }
                        task(() => write(async () => {
                            const visible = staff ? !!uploadVisibility?.checked : true;
                            if (originalFile && (originalFile !== file || originalVisibility !== visible)) uploadId = (await request(base)).upload_id;
                            if (!alive(ticket)) return;
                            originalFile = file; originalVisibility = visible;
                            uploadIntent = { id: uploadId, file, visible, accepted: false };
                            lockSelection(true);
                            await sendOriginal();
                        }), upload);
                    });
                    controls.append(form);
                } else controls.append(node('p', { class: 'alert alert-info' }, 'New uploads are not enabled. Follow the admissions office’s document-delivery instructions.'));
                const labels = { quarantined: 'Waiting for safety scan', scanning: 'Safety scan in progress', ready: 'Available',
                    rejected: 'Not available — contact admissions or upload a replacement', purging: 'Removal pending' };
                for (const item of data.items) {
                    const card = node('article', { class: 'admission-document-card border rounded p-3 mb-3' }, node('h3', { class: 'h6 private-text text-break' }, item.name),
                        node('p', {}, item.status === 'ready' && !item.can_download ? 'No longer available — contact admissions' : labels[item.status] || 'Contact admissions'),
                        node('p', { class: 'form-text' }, `Uploaded ${new Date(item.created_at).toLocaleDateString()}${item.bytes ? ' · ' + Math.ceil(item.bytes / 1024) + ' KiB' : ''}`));
                    if (item.can_download) card.append(node('a', { href: `${base}${item.id}/download/`, class: 'btn btn-outline-primary', download: '' }, 'Download'));
                    if (staff && (['ready', 'rejected'].includes(item.status) || (data.enabled && item.status === 'quarantined'))) card.append(node('button', {
                        type: 'button', class: 'btn btn-outline-secondary ms-2', onclick: event => { if (!leave()) return; task(() => write(async () => {
                            await request(`${base}${item.id}/rescan/`, 'POST', { version: item.version });
                            if (alive(ticket)) { await load(); notify('File quarantined for a fresh scan.'); }
                        }), event.currentTarget); },
                    }, item.status === 'quarantined' ? 'Retry scan' : 'Quarantine for recheck'));
                    if (staff && item.status !== 'purging') card.append(node('p', { class: 'form-text' }, item.applicant_visible ? 'Shared with applicant' : 'Staff only'));
                    if (staff && item.retained_evidence) card.append(node('p', { class: 'form-text' }, 'Used in an admissions decision. Ordinary file removal is unavailable.'));
                    if (staff && item.scope_held) {
                        const label = 'A case or person hold protects this file from removal.';
                        card.append(node('p', { class: 'form-text' }, holdLabels.protected_file || label));
                    }
                    if (staff) card.append(node('p', { class: 'form-text' }, `Retention ends ${item.expires_at.slice(0, 10)} UTC${item.held ? ' · Hold in place' : ''}`));
                    if (staff && item.applicant_visible && item.applicant_expires_at) {
                        const label = 'Applicant access ends (UTC)';
                        card.append(node('p', { class: 'form-text' }, retentionLabels.applicant_access_ends || label, ': ',
                            new Date(item.applicant_expires_at).toLocaleString(undefined, { timeZone: 'UTC' })));
                    }
                    if (staff && item.retained_evidence) card.append(node('p', { class: 'form-text' }, 'Retained for an admissions decision. Ordinary file removal is unavailable.'));
                    if (data.can_retain && item.status !== 'purging') {
                        const settingsId = `document-controls-${++sequence}`;
                        const manage = node('button', { type: 'button', class: 'btn btn-outline-secondary ms-2',
                            'aria-expanded': 'false', 'aria-controls': settingsId, onclick: () => {
                            if (!leave()) return;
                            controlEpoch++; activeSettings?.remove(); activeButton?.setAttribute('aria-expanded', 'false');
                            drafts.splice(0); activeButton = manage; manage.setAttribute('aria-expanded', 'true');
                            const selection = controlEpoch;
                            const settings = node('details', { id: settingsId, class: 'mt-3', open: true }, node('summary', { class: 'fw-semibold' }, 'Access & retention'));
                            const form = node('form', { class: 'mt-2' });
                            const holdId = `document-hold-${++sequence}`, dateId = `document-date-${sequence}`;
                            const visibilityId = `document-share-${++sequence}`;
                            const visible = node('input', { type: 'checkbox', id: visibilityId, class: 'form-check-input', checked: item.applicant_visible });
                            const hold = node('input', { type: 'checkbox', id: holdId, class: 'form-check-input', checked: item.held });
                            const date = node('input', { type: 'date', id: dateId, class: 'form-control', min: item.expires_at.slice(0, 10) });
                            const save = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-2' }, 'Save controls');
                            form.append(node('div', { class: 'form-check mb-2' }, visible, node('label', { for: visibilityId, class: 'form-check-label' }, 'Show file to applicant')),
                                node('div', { class: 'form-check mb-2' }, hold, node('label', { for: holdId, class: 'form-check-label' }, 'Keep under hold')),
                                node('label', { for: dateId, class: 'form-label' }, 'Extend through (UTC, optional)'), date, save);
                            const help = 'Manual extensions also extend applicant access to a shared file.';
                            form.append(node('p', { class: 'form-text' }, retentionLabels.extension_help || help));
                            form.addEventListener('submit', event => { event.preventDefault();
                                if (!holdLeave() || !categoryLeave()) return;
                                if (fileInput?.files?.length) { status.textContent = 'Upload or clear the selected file first.'; fileInput.focus(); return; }
                                if (!form.reportValidity()) return;
                                task(() => write(async () => { await request(`${base}${item.id}/retain/`, 'POST', {
                                    version: item.version, hold: hold.checked, until: date.value || null, visible: visible.checked });
                                    if (alive(ticket)) { await load(); notify('Document controls saved.'); }
                                }), save);
                            });
                            drafts.push({ changed: () => hold.checked !== item.held || !!date.value || visible.checked !== item.applicant_visible, focus: () => { settings.open = true; save.focus(); } });
                            settings.append(form);
                            if (window.createAdmissionRetention) {
                                const retention = window.createAdmissionRetention({ node, request, task, notify, labels: retentionLabels });
                                const editor = retention.mountFile(settings, application, item, {
                                    alive: () => alive(ticket) && selection === controlEpoch,
                                    write, reload: load, beforeChange: leave,
                                    beforeRequest: () => holdLeave() && documentDraftsGuard(), status,
                                });
                                categoryLeave = editor.beforeLeave;
                            }
                            if (item.can_purge) {
                                const disposal = node('form', { class: 'border-top mt-3 pt-3' });
                                const reasonId = `document-disposal-${++sequence}`;
                                const reason = node('textarea', { id: reasonId, class: 'form-control', required: true, maxlength: 1000, rows: 2 });
                                const review = node('button', { type: 'submit', class: 'btn btn-outline-danger mt-2' }, 'Review file removal');
                                const preview = node('section', { class: 'mt-2', 'aria-label': 'File removal review' });
                                let epoch = 0;
                                const invalidate = () => { epoch++; preview.replaceChildren(); };
                                reason.addEventListener('input', invalidate); hold.addEventListener('change', invalidate);
                                date.addEventListener('input', invalidate); visible.addEventListener('change', invalidate);
                                disposal.append(node('label', { for: reasonId, class: 'form-label' }, 'Reason for removal'), reason, review, preview);
                                disposal.addEventListener('submit', event => { event.preventDefault();
                                    if (!holdLeave() || !categoryLeave()) return;
                                    if (hold.checked !== item.held || date.value || visible.checked !== item.applicant_visible || fileInput?.files?.length) {
                                        status.textContent = 'Save retention changes and upload or clear selected files before reviewing removal.'; return;
                                    }
                                    if (!disposal.reportValidity()) return;
                                    task(() => write(async () => {
                                        preview.replaceChildren();
                                        const captured = ++epoch;
                                        const reviewed = await request(`${base}${item.id}/purge-review/`, 'POST', { version: item.version, reason: reason.value });
                                        if (!alive(ticket) || captured !== epoch || selection !== controlEpoch) return;
                                        const feedback = node('p', { role: 'status', tabindex: '-1', class: 'text-break' });
                                        const confirm = node('button', { type: 'button', class: 'btn btn-danger', onclick: event => task(async () => {
                                            let focusReason = false;
                                            await write(async () => {
                                                if (captured !== epoch || selection !== controlEpoch || fileInput?.files?.length) return;
                                                feedback.textContent = '';
                                                try {
                                                    await request(`${base}${item.id}/purge/`, 'POST', { review_token: reviewed.review_token });
                                                } catch (error) {
                                                    if (!alive(ticket) || captured !== epoch || selection !== controlEpoch) return;
                                                    if ([403, 404, 401].includes(error.status)) throw error;
                                                    if ([409, 422].includes(error.status)) {
                                                        ++epoch; confirm.remove();
                                                        feedback.textContent = retentionLabels.stale_removal;
                                                        focusReason = true;
                                                    } else {
                                                        feedback.textContent = retentionLabels.uncertain_removal;
                                                        feedback.focus();
                                                    }
                                                    return;
                                                }
                                                if (alive(ticket)) { await load(); notify('File removal approved. Background cleanup will finish the removal.'); }
                                            });
                                            if (focusReason && alive(ticket) && selection === controlEpoch) reason.focus();
                                        }, event.currentTarget) }, 'Permanently remove file');
                                        preview.replaceChildren(
                                            node('p', { class: 'alert alert-warning' }, 'The expired file will become unavailable immediately. Background cleanup removes its encrypted contents. This cannot be undone.'),
                                            node('p', { class: 'text-break private-text' }, retentionLabels.reviewed_removal_reason, ': ', reviewed.reason),
                                            feedback, confirm);
                                    }), review);
                                });
                                drafts.push({ changed: () => !!reason.value.trim(), focus: () => { settings.open = true; reason.focus(); } });
                                settings.append(disposal);
                            }
                            settings.append(node('button', { type: 'button', class: 'btn btn-link mt-2', onclick: () => {
                                controlEpoch++; categoryLeave = () => true; drafts.splice(0); settings.remove(); activeSettings = null;
                                manage.setAttribute('aria-expanded', 'false'); manage.focus();
                            } }, 'Discard changes'));
                            card.append(settings); activeSettings = settings; visible.focus();
                        } }, 'File controls');
                        card.append(manage);
                    }
                    controls.append(card);
                }
                if (!data.items.length) controls.append(node('p', {}, 'No documents have been uploaded.'));
                const refresh = node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: event => {
                    if (!leave()) return;
                    task(() => write(async () => { status.textContent = 'Refreshing documents…'; await load(); }), event.currentTarget);
                } }, 'Refresh documents');
                leave = () => holdLeave() && categoryLeave() && documentDraftsGuard();
                content.replaceChildren(controls, status, refresh);
                if (uploaded !== null) {
                    status.textContent = data.items.some(item => item.id === uploaded) ? uploadLabels.uploaded : uploadLabels.absent;
                    status.tabIndex = -1; status.focus();
                } else controls.querySelector('legend')?.focus();
            }
            function open() {
                if (!alive(serial)) return;
                if (expanded) {
                    (content.querySelector('input[type="file"]:not(:disabled)') ||
                        content.querySelector('[role="alert"], legend, [tabindex="-1"]'))?.focus();
                    return;
                }
                expanded = true; serial++; content.hidden = false; toggle.setAttribute('aria-expanded', 'true');
                return task(readPanel, toggle);
            }
            toggle.addEventListener('click', () => {
                if (pending || (expanded && !leave())) return;
                if (!expanded) return open();
                expanded = false; serial++; content.hidden = true; toggle.setAttribute('aria-expanded', 'false'); content.replaceChildren();
            });
            if (toggleTarget) { toggleTarget.append(toggle); container.replaceChildren(content); }
            else container.replaceChildren(toggle, content);
            return { open, beforeLeave: () => !expanded || leave() };
        },
    });
})();
