/* Private creation-request intake. No credentials, remote account writes or browser persistence. */
window.createWorkspaceMoodleRequests = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, openPerson, can, setStudentPrivacy } = ui;
    async function open(id, student = null) {
        if (!can('sis:moodle:create-person') || !can('sis:person:manage')) return;
        const body = openDrawer('Create a Moodle account', 'REVIEWED ACCOUNT REQUEST', { skipPrivacy: true });
        body.append(node('p', { role: 'status' }, 'Loading account request status…'));
        const live = () => body.isConnected && window.privateWorkflowActive(body);
        let busy = false, pending = null;
        const refresh = node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => { if (!busy) task(() => open(id, student)); } }, 'Refresh request status');
        function unavailable() {
            if (!live()) return;
            const message = node('p', { role: 'alert', tabindex: '-1' }, ui.unavailable);
            body.replaceChildren(message);
            ui.invalidate(body);
            message.focus();
        }
        let data;
        try {
            data = await request(`/sis/people/${id}/moodle/account-request/`);
        } catch (error) {
            if (!live()) return;
            if ([401, 403, 404].includes(error.status)) return unavailable();
            body.replaceChildren(node('p', { role: 'alert' }, ui.unavailable), refresh);
            refresh.focus();
            return;
        }
        if (!live()) return;
        if (data?.person?.id !== id) return unavailable();
        if (student && can('sis:student:read')) setStudentPrivacy(body, student, id);
        body.replaceChildren(node('h3', {}, data.person.name),
            node('p', { class: 'muted-text' }, `Institutional ID ${data.person.institutional_id}`),
            node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => task(() => openPerson(id)) }, 'Back to person'), refresh));
        const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1', 'data-account-request-status': '' });
        body.append(status);
        if (data.link && !data.request) {
            status.textContent = `A Moodle account is already linked (ID ${data.link.moodle_user_id}). Another account request is not needed.`;
            return;
        }
        function queued(value, processing = data.processing_available) {
            status.textContent = `Account creation request saved. Status: ${value.state}.`;
            if (data.link) body.append(node('p', {}, `Moodle account linked (ID ${data.link.moodle_user_id}).`));
            if (value.issue) body.append(node('p', { role: 'status', 'data-account-request-issue': '' }, value.issue));
            if (!processing) body.append(node('p', { class: 'muted-text' }, 'Automatic processing is disabled. Saving a request does not create an account or send an email.'));
            else if (value.state === 'queued' || value.state === 'processing') body.append(node('p', { class: 'muted-text' }, 'The background worker will verify and process this request. Refresh here to check progress.'));
        }
        if (data.request) {
            queued(data.request);
            if (data.link && data.request.state === 'review_required' && data.request.issue_code === 'email_delivery') {
                resolution();
            }
            if (!data.link && ((data.request.state === 'processing' && data.request.issue_code === 'connection_uncertain') ||
                (data.request.state === 'review_required' && ['attempt_limit', 'request_changed'].includes(data.request.issue_code)))) {
                receiptCheck();
            }
            return;
        }
        if (!data.enabled || !data.installation_approved) {
            status.textContent = !data.enabled ? 'Account request intake is disabled. Ask an administrator to review the institutional setup.'
                : 'Ask a Moodle administrator to approve the installation before requesting an account.';
            return;
        }
        status.textContent = data.processing_available ? 'Review this account request before the background worker creates the account and retains its Moodle link.' : 'You can save a reviewed creation request. Automatic processing is disabled; saving will not create an account or send an email.';
        const username = node('input', { id: 'moodle-create-username', name: 'username', class: 'form-control', type: 'text', maxlength: 100, required: true, autocomplete: 'off', value: data.defaults.username });
        const email = node('input', { id: 'moodle-create-email', name: 'email', class: 'form-control', type: 'email', maxlength: 100, required: true, autocomplete: 'off', value: data.defaults.email });
        const reason = node('input', { id: 'moodle-create-reason', name: 'reason', class: 'form-control', type: 'text', maxlength: 500, required: true, autocomplete: 'off' });
        const sso = node('input', { id: 'moodle-create-sso', name: 'sign_in', type: 'radio', class: 'form-check-input', value: 'sso', required: true });
        const password = node('input', { id: 'moodle-create-password-email', name: 'sign_in', type: 'radio', class: 'form-check-input', value: 'password_email', required: true });
        const review = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, 'Review account request');
        const form = node('form', {},
            node('label', { class: 'form-label', for: username.id }, 'Moodle username'), username,
            node('p', { class: 'form-text' }, 'Use 1–100 lowercase letters, digits or . _ @ - characters.'),
            node('label', { class: 'form-label', for: email.id }, 'Account email address'), email,
            node('fieldset', { class: 'my-3' }, node('legend', { class: 'h6' }, 'Sign-in workflow'),
                node('div', { class: 'form-check' }, sso, node('label', { for: sso.id, class: 'form-check-label' }, 'Institutional SSO')),
                node('div', { class: 'form-check' }, password, node('label', { for: password.id, class: 'form-check-label' }, 'Moodle password-setup email'))),
            node('label', { class: 'form-label', for: reason.id }, 'Reason for account creation'), reason,
            node('p', { class: 'form-text' }, 'Use an administrative reason without passwords or academic details.'), review);
        const preview = node('div', { class: 'mt-4', hidden: true });
        body.append(form, preview);
        const acknowledge = node('input', { type: 'checkbox', id: 'moodle-create-ack', class: 'form-check-input' });
        const confirm = node('button', { type: 'button', class: 'btn btn-primary', disabled: true }, 'Save reviewed creation request');
        const cancel = node('button', { type: 'button', class: 'btn btn-outline-secondary' }, 'Cancel account review');
        function controls() {
            refresh.disabled = busy;
            for (const field of [username, email, reason, sso, password]) field.disabled = busy || pending !== null;
            review.disabled = busy || pending !== null;
            acknowledge.disabled = busy;
            confirm.disabled = busy || pending === null || !acknowledge.checked;
            cancel.disabled = busy;
        }
        function clear() { pending = null; acknowledge.checked = false; preview.replaceChildren(); preview.hidden = true; controls(); }
        async function act(button, action) {
            if (busy || !body.isConnected) return;
            busy = true; controls(); button.setAttribute('aria-busy', 'true');
            try { await action(); }
            catch (error) {
                if (!body.isConnected) return;
                clear();
                status.textContent = 'The request could not be confirmed in this screen. Refresh request status before trying again.';
                throw error;
            } finally { busy = false; button.removeAttribute('aria-busy'); controls(); }
        }
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (pending !== null || !form.reportValidity()) return;
            task(() => act(review, async () => {
                status.textContent = 'Verifying the approved installation and preparing your review…';
                const result = await request(`/sis/people/${id}/moodle/account-request/review/`, 'POST', {
                    username: username.value, email: email.value, sign_in: sso.checked ? 'sso' : 'password_email', reason: reason.value,
                });
                if (!body.isConnected) return;
                pending = result;
                preview.replaceChildren(node('h4', { tabindex: '-1' }, 'Review account creation request'),
                    node('dl', { class: 'detail-list' },
                        node('div', {}, node('dt', {}, 'Person'), node('dd', {}, result.person_name)),
                        node('div', {}, node('dt', {}, 'Username'), node('dd', { class: 'text-break' }, result.username)),
                        node('div', {}, node('dt', {}, 'Email'), node('dd', { class: 'text-break' }, result.email)),
                        node('div', {}, node('dt', {}, 'Sign-in'), node('dd', {}, result.sign_in === 'sso' ? 'Institutional SSO' : 'Moodle password-setup email'))),
                    node('p', {}, data.processing_available ? 'This review expires after 20 minutes. Saving queues account creation and the selected sign-in setup for the background worker.' : 'This review expires after 20 minutes. Saving records a private request; processing is disabled, so no account or email is created.'),
                    node('div', { class: 'form-check mb-3' }, acknowledge, node('label', { for: acknowledge.id, class: 'form-check-label' }, 'I reviewed this person, destination address and sign-in choice and authorize this account request.')),
                    node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, cancel));
                preview.hidden = false;
                status.textContent = 'Review ready. Confirm to save the request and its processing reference.';
                preview.querySelector('h4').focus();
            }));
        });
        acknowledge.addEventListener('change', controls);
        cancel.addEventListener('click', () => { if (!busy) { clear(); status.textContent = 'Review canceled. No request was saved.'; username.focus(); } });
        confirm.addEventListener('click', () => {
            if (pending === null || !acknowledge.checked) return;
            const token = pending.review_token;
            task(() => act(confirm, async () => {
                status.textContent = 'Rechecking and saving the private account request…';
                const result = await request(`/sis/people/${id}/moodle/account-request/confirm/`, 'POST', { review_token: token });
                if (!body.isConnected) return;
                clear(); form.remove(); preview.remove(); queued(result.request, result.processing_available); status.focus();
            }));
        });

        function receiptCheck() {
            const check = node('button', { type: 'button', class: 'btn btn-outline-primary', disabled: data.receipt_inspection_available === false }, 'Check original Moodle operation');
            const result = node('div', { class: 'mt-3', 'aria-live': 'polite' });
            const section = node('section', { class: 'mt-4', 'aria-labelledby': 'moodle-receipt-heading' },
                node('h4', { id: 'moodle-receipt-heading' }, 'Check the original creation outcome'),
                node('p', {}, 'Read Moodle’s retained receipt for this exact request. This does not create an account, send email, change a link or restart processing.'),
                check,
                data.receipt_inspection_available === false ? node('p', { class: 'form-text' }, 'Enable the institutional Moodle connection to inspect its receipts. Account processing can remain disabled.') : node('span'),
                result);
            body.append(section);
            check.addEventListener('click', () => task(async () => {
                if (busy || !body.isConnected) return;
                busy = true; check.disabled = true; refresh.disabled = true; check.setAttribute('aria-busy', 'true');
                result.replaceChildren();
                status.textContent = 'Checking the original operation receipt without retrying creation…';
                try {
                    const observed = await request(`/sis/people/${id}/moodle/account-request/receipt/`, 'POST', {});
                    if (!body.isConnected) return;
                    result.append(node('h5', { tabindex: '-1' }, 'Original operation check'), node('p', {}, observed.message));
                    if (observed.status === 'recorded') {
                        result.append(node('p', {}, `Retained Moodle account ID: ${observed.moodle_user_id}`),
                            node('p', {}, observed.sign_in_status === 'sso_ready' ? 'Institutional SSO account setup was recorded.' :
                                observed.sign_in_status === 'email_sent' ? 'Moodle recorded accepting the setup email; this does not prove delivery.' :
                                    'Password-setup email needs separate review. No message was resent.'));
                    }
                    if (observed.profile_changed) result.append(node('p', { class: 'alert alert-warning' }, 'The person or account defaults changed after the original approval. This check does not approve those changes or transfer an account.'));
                    if (observed.status === 'recorded' && data.request.state === 'review_required' && can('sis:moodle:link-person')) {
                        recovery(result, section, check);
                    }
                    if (observed.status === 'recorded' && data.request.state === 'processing') {
                        result.append(node('p', { class: 'muted-text' }, 'Processing has not stopped for review. Wait for its outcome before recovering a link.'));
                    }
                    status.textContent = 'Original operation check finished. The saved request is unchanged.';
                    result.querySelector('h5').focus();
                } catch (error) {
                    if (!body.isConnected) return;
                    result.replaceChildren();
                    status.textContent = 'The original outcome could not be checked. Refresh request status; keep the original operation and do not create a replacement account.';
                    status.focus();
                    throw error;
                } finally { busy = false; check.disabled = false; refresh.disabled = false; check.removeAttribute('aria-busy'); }
            }));
        }

        function recovery(container, section, check) {
            let draft = null;
            const reason = node('input', { id: 'moodle-recovery-reason', type: 'text', class: 'form-control', required: true, maxlength: 500, autocomplete: 'off', 'aria-describedby': 'moodle-recovery-help' });
            const review = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-3' }, 'Review recovery link');
            const form = node('form', { class: 'mt-3' },
                node('h5', {}, 'Recover the missing account link'),
                node('label', { class: 'form-label', for: reason.id }, 'Reason for recovering this account link'), reason,
                node('p', { id: 'moodle-recovery-help', class: 'form-text' }, 'Independently verify that the original account still belongs to this person. Give an administrative reason without credentials or academic details. No new account or email will be created.'), review);
            const preview = node('div', { hidden: true, class: 'mt-3' });
            const acknowledge = node('input', { id: 'moodle-recovery-ack', type: 'checkbox', class: 'form-check-input' });
            const confirm = node('button', { type: 'button', class: 'btn btn-primary', disabled: true }, 'Save recovered account link');
            const cancel = node('button', { type: 'button', class: 'btn btn-outline-secondary' }, 'Cancel recovery review');
            container.append(form, preview);
            function controls() {
                check.disabled = busy || draft !== null;
                refresh.disabled = busy;
                reason.disabled = busy || draft !== null;
                review.disabled = busy || draft !== null;
                acknowledge.disabled = busy;
                confirm.disabled = busy || draft === null || !acknowledge.checked;
                cancel.disabled = busy;
            }
            function clear() {
                draft = null; acknowledge.checked = false;
                preview.replaceChildren(); preview.hidden = true; controls();
            }
            async function act(button, action) {
                if (busy || !body.isConnected) return;
                busy = true; controls(); button.setAttribute('aria-busy', 'true');
                try { await action(); }
                catch (error) {
                    if (!body.isConnected) return;
                    clear();
                    status.textContent = 'Recovery could not be confirmed here. Refresh request status before trying again.';
                    status.focus();
                    throw error;
                } finally { busy = false; button.removeAttribute('aria-busy'); controls(); }
            }
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (draft !== null || !form.reportValidity()) return;
                task(() => act(review, async () => {
                    const value = await request(`/sis/people/${id}/moodle/account-request/recovery/review/`, 'POST', { reason: reason.value });
                    if (!body.isConnected) return;
                    draft = value;
                    preview.replaceChildren(node('h5', { tabindex: '-1' }, 'Review recovered account link'),
                        node('dl', { class: 'detail-list' },
                            node('div', {}, node('dt', {}, 'Current person'), node('dd', {}, value.person_name)),
                            node('div', {}, node('dt', {}, 'Originally approved name'), node('dd', {}, value.original_person_name)),
                            node('div', {}, node('dt', {}, 'Original username'), node('dd', { class: 'text-break' }, value.original_username)),
                            node('div', {}, node('dt', {}, 'Original email'), node('dd', { class: 'text-break' }, value.original_email)),
                            node('div', {}, node('dt', {}, 'Retained Moodle ID'), node('dd', {}, value.moodle_user_id))),
                        node('p', { class: 'text-break' }, value.reason),
                        node('p', {}, value.profile_changed ? 'The person or account defaults changed since the original approval. Verify identity carefully. Recovery will retain this original account without applying those changes to Moodle.' : 'This is the account retained for the original creation request.'),
                        node('p', {}, value.sign_in_status === 'email_review_required' ? 'The link will be saved and setup-email review will remain open. No message is resent.' : 'The link will be saved and this stopped creation request will be completed.'),
                        node('p', {}, 'This review expires after 20 minutes. Confirmation checks the original receipt again.'),
                        node('div', { class: 'form-check mb-3' }, acknowledge, node('label', { for: acknowledge.id, class: 'form-check-label' }, 'I independently verified that this original Moodle account belongs to this person and approve retaining its link.')),
                        node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, cancel));
                    preview.hidden = false;
                    status.textContent = 'Recovery review ready. No link has been saved.';
                    preview.querySelector('h5').focus();
                }));
            });
            acknowledge.addEventListener('change', controls);
            cancel.addEventListener('click', () => {
                if (!busy) { clear(); status.textContent = 'Recovery review canceled. No link was saved.'; reason.focus(); }
            });
            confirm.addEventListener('click', () => {
                if (draft === null || !acknowledge.checked) return;
                const token = draft.review_token;
                task(() => act(confirm, async () => {
                    const saved = await request(`/sis/people/${id}/moodle/account-request/recovery/confirm/`, 'POST', { review_token: token });
                    if (!body.isConnected) return;
                    clear(); section.remove(); body.querySelector('[data-account-request-issue]')?.remove();
                    body.append(node('p', {}, `Moodle account linked (ID ${saved.link.moodle_user_id}).`));
                    status.textContent = saved.state === 'review_required' ? 'Recovered account link saved. Setup email still needs review; refresh request status to resolve it.' : 'Recovered account link saved. The original request is completed. No account or email was created.';
                    status.focus();
                }));
            });
        }

        function resolution() {
            const section = node('section', { class: 'mt-4', 'aria-labelledby': 'moodle-resolution-heading' });
            const reason = node('input', { id: 'moodle-resolution-reason', class: 'form-control', type: 'text', maxlength: 500, required: true, autocomplete: 'off', 'aria-describedby': 'moodle-resolution-help' });
            const review = node('button', { type: 'submit', class: 'btn btn-outline-primary mt-3' }, 'Review access resolution');
            const form = node('form', {},
                node('label', { for: reason.id, class: 'form-label' }, 'How was account access resolved?'), reason,
                node('p', { id: 'moodle-resolution-help', class: 'form-text' }, 'Record the administrative outcome only. Do not include passwords, reset links or academic details.'), review);
            const preview = node('div', { hidden: true, class: 'mt-3' });
            const acknowledge = node('input', { id: 'moodle-resolution-ack', type: 'checkbox', class: 'form-check-input' });
            const confirm = node('button', { type: 'button', class: 'btn btn-primary', disabled: true }, 'Save access resolution');
            const cancel = node('button', { type: 'button', class: 'btn btn-outline-secondary' }, 'Cancel resolution review');
            section.append(node('h4', { id: 'moodle-resolution-heading' }, 'Resolve setup-email review'),
                node('p', {}, 'First resolve access to this existing Moodle account through your institution’s verified support process or Moodle password recovery. Then record the outcome here. This does not verify email delivery, resend a message, change a password or create another account.'), form, preview);
            body.append(section);
            function controls() {
                refresh.disabled = busy;
                reason.disabled = busy || pending !== null;
                review.disabled = busy || pending !== null;
                acknowledge.disabled = busy;
                confirm.disabled = busy || pending === null || !acknowledge.checked;
                cancel.disabled = busy;
            }
            function clear() {
                pending = null; acknowledge.checked = false;
                preview.replaceChildren(); preview.hidden = true; controls();
            }
            async function act(button, action) {
                if (busy || !body.isConnected) return;
                busy = true; controls(); button.setAttribute('aria-busy', 'true');
                try { await action(); }
                catch (error) {
                    if (!body.isConnected) return;
                    clear();
                    status.textContent = 'The resolution could not be confirmed here. Refresh request status before trying again.';
                    status.focus();
                    throw error;
                } finally { busy = false; button.removeAttribute('aria-busy'); controls(); }
            }
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (pending !== null || !form.reportValidity()) return;
                task(() => act(review, async () => {
                    const result = await request(`/sis/people/${id}/moodle/account-request/resolution/review/`, 'POST', { reason: reason.value });
                    if (!body.isConnected) return;
                    pending = result;
                    preview.replaceChildren(node('h5', { tabindex: '-1' }, 'Review existing-account access resolution'),
                        node('p', {}, `${result.person_name} · Moodle account ${result.moodle_user_id}`),
                        node('p', { class: 'text-break' }, result.reason),
                        node('p', {}, 'This review expires after 20 minutes. Saving records your statement and closes this setup-email review. The original creation request and linked account are retained.'),
                        node('div', { class: 'form-check mb-3' }, acknowledge,
                            node('label', { for: acknowledge.id, class: 'form-check-label' }, 'I verified that access to this existing account was resolved and reviewed this outcome.')),
                        node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, cancel));
                    preview.hidden = false;
                    status.textContent = 'Resolution ready for your confirmation.';
                    preview.querySelector('h5').focus();
                }));
            });
            acknowledge.addEventListener('change', controls);
            cancel.addEventListener('click', () => {
                if (!busy) { clear(); status.textContent = 'Resolution review canceled. No change was saved.'; reason.focus(); }
            });
            confirm.addEventListener('click', () => {
                if (pending === null || !acknowledge.checked) return;
                const token = pending.review_token;
                task(() => act(confirm, async () => {
                    await request(`/sis/people/${id}/moodle/account-request/resolution/confirm/`, 'POST', { review_token: token });
                    if (!body.isConnected) return;
                    clear(); section.remove();
                    body.querySelector('[data-account-request-issue]')?.remove();
                    status.textContent = 'Access resolution saved. The existing Moodle account and original creation request were retained. No email was resent.';
                    status.focus();
                }));
            });
        }
    }
    return { open };
};
