/* Preserve one exact profile instruction through its write and private refresh. */
(() => {
    'use strict';
    let sequence = 0;
    window.createPrivateProfileAction = ({ root, request, task, status = null, onDenied = () => {}, onConflict = () => {} }) => {
        const recovery = window.createPrivateWorkflowAction({ root });
        const live = () => window.privateWorkflowActive(root);
        const notice = status || document.createElement('p');
        notice.id ||= `profile-action-status-${++sequence}`;
        notice.classList.add('form-text'); notice.setAttribute('role', 'status'); notice.setAttribute('aria-live', 'polite');
        notice.tabIndex = -1;
        if (!status) root.append(notice);
        let busy = false, buttons = null;
        const restore = () => {
            if (!live()) return;
            for (const [control, disabled] of buttons || []) if (control.isConnected) control.disabled = disabled;
        };
        let receipts = null;
        function attachReceipts({ node, person, staff }, area, revision) {
            const L = recovery.labels.contact_receipts;
            const next = data => {
                if (area === 'institutional_id') return data.identity_version + 1;
                if (area === 'profile') return Math.max(1, revision()) + 1;
                return data.version + 1;
            };
            const endpoint = area === 'institutional_id' ? `/sis/persons/${person}/institutional-id/receipt/`
                : area === 'profile' ? `/sis/ui/people/${person}/profile/receipt/`
                : staff ? `/sis/ui/people/${person}/contact-receipts/` : '/portal/api/contact-receipts/';
            const label = node('p', { class: 'form-text' });
            const input = node('input', { id: notice.id + '-receipt', inputmode: 'numeric',
                class: 'form-control', autocomplete: 'off', maxlength: 4 });
            const search = node('button', { type: 'button', class: 'btn btn-outline-primary mt-2' }, L.find);
            const result = node('p', { role: 'status', tabindex: '-1', class: 'text-break' });
            const finder = node('details', { class: 'my-3' }, node('summary', {}, L.find),
                node('label', { class: 'form-label', for: input.id }, L[area]), input, search, result);
            const check = node('button', { type: 'button', class: 'btn btn-outline-primary', hidden: true }, L.check);
            root.append(label, check, finder);
            let generation = 0;
            const clear = () => { generation++; result.textContent = ''; };
            const refresh = () => { label.textContent = L[area] + ' · ' + revision(); };
            refresh();
            const read = async (version, submission = null) => {
                const response = await request(endpoint, 'POST', { person_id: person, area, version,
                    ...(submission ? { submission } : {}) });
                const saved = response?.receipt;
                if (!saved) throw new Error(L.missing);
                if (saved.person_id !== person || saved.area !== area || saved.version !== version
                    || typeof saved.recorded_at !== 'string' || !Number.isFinite(Date.parse(saved.recorded_at))) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                return saved;
            };
            input.addEventListener('input', clear);
            input.addEventListener('keydown', event => {
                if (event.key === 'Enter') { event.preventDefault(); search.click(); }
            });
            finder.addEventListener('toggle', () => { if (!finder.open) clear(); });
            search.addEventListener('click', async () => {
                if (!live() || !root.contains(search) || busy || buttons || !finder.open) return;
                const ticket = ++generation, version = Number(input.value);
                const current = () => live() && root.contains(search) && finder.open && ticket === generation;
                if (!/^[1-9]\d{0,3}$/.test(input.value) || version > 2000) {
                    result.textContent = L.invalid; result.focus(); return;
                }
                result.textContent = L.loading;
                try {
                    const saved = await read(version);
                    if (!current()) return;
                    result.textContent = [L[area] + ' ' + version, new Date(saved.recorded_at).toLocaleString(),
                        L.help].join(' · ');
                } catch (error) {
                    if (!current()) return;
                    if ([401, 403, 404].includes(error.status)) {
                        onDenied(error); root.replaceChildren(notice);
                        notice.textContent = recovery.labels.denied;
                        notice.setAttribute('role', 'alert'); notice.focus(); return;
                    }
                    result.textContent = L.missing;
                }
                result.focus();
            });
            receipts = { read, next, clear, check, label, refresh, finder, labels: L };
        }
        return {
            attachReceipts,
            refreshRevision() {
                if (!busy && !buttons && live()) receipts?.refresh();
            },
            get pending() { return busy || buttons !== null; },
            submit(data, control, send, apply = () => {}, checking = false) {
                if (busy || !live()) return;
                if (receipts) {
                    receipts.clear();
                    receipts.finder.hidden = true;
                    receipts.check.hidden = true;
                    receipts.label.textContent = receipts.labels.revision + ' · ' + receipts.next(data);
                }
                buttons ||= new Map([...root.querySelectorAll('button')].map(button => [button, button.disabled]));
                busy = true; notice.textContent = ''; notice.setAttribute('role', 'status');
                return task(async () => {
                    let settled = false, conflicted = false;
                    try {
                        const result = await recovery.submit(data, async original => {
                            if (checking) {
                                try {
                                    await receipts.read(receipts.next(original), original);
                                } catch (error) {
                                    if ([401, 403, 404].includes(error.status)) throw error;
                                    throw new Error(receipts.labels.missing);
                                }
                                if (!live()) return;
                            }
                            return send(original, checking);
                        }, control);
                        if (!live()) return;
                        settled = true; restore(); buttons = null;
                        await apply(result);
                    } catch (error) {
                        if (!live()) return;
                        settled = [400, 401, 403, 404, 409, 410, 422].includes(error.status);
                        if ([401, 403, 404].includes(error.status)) {
                            onDenied(error);
                            root.replaceChildren(notice); notice.textContent = recovery.labels.denied;
                        } else {
                            const fields = Array.isArray(error.fields) ? error.fields : [];
                            notice.textContent = fields.map(field => field.message).filter(value => typeof value === 'string').join(' ')
                                || error.message || recovery.labels.profile_failed;
                            for (const field of fields) {
                                if (typeof field.field !== 'string') continue;
                                const input = root.querySelector(`[name="${CSS.escape(field.field)}"]`);
                                if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', notice.id); }
                            }
                        }
                        notice.setAttribute('role', 'alert'); notice.focus();
                        conflicted = error.status === 409;
                    } finally {
                        busy = false; restore(); if (settled) buttons = null; recovery.sync();
                        if (receipts && live() && root.contains(receipts.check)) {
                            if (settled) {
                                receipts.refresh();
                                receipts.finder.hidden = false;
                                receipts.check.onclick = null;
                            } else {
                                if (checking) notice.textContent = receipts.labels.missing;
                                receipts.check.hidden = receipts.check.disabled = false;
                                receipts.check.onclick = () => {
                                    if (!busy && buttons && root.contains(receipts.check)) {
                                        return this.submit(data, control, send, apply, true);
                                    }
                                };
                            }
                        }
                        if (conflicted) onConflict();
                    }
                });
            },
        };
    };
})();
