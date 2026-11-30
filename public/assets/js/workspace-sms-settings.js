/* Reviewed provider settings. Credentials stay in transient controls and encrypted server reviews. */
'use strict';
window.createWorkspaceSmsSettings = ui => {
    const { node, request, openDrawer, task, can } = ui;
    const text = key => ui.notificationLabels[key] || key;
    const icon = name => node('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    async function open() {
        if (!can('sis:communications:sms:manage')) return;
        const body = openDrawer(text('sms_settings'), text('sms_title'));
        const state = await request('/sis/communications/sms/settings/');
        if (!body.isConnected) return;
        let generation = 0, review = null, busy = false;
        const status = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const enabled = node('input', { type: 'checkbox', id: 'sms-settings-enabled', class: 'form-check-input', checked: state.enabled });
        const controls = {};
        const group = (title, ...children) => node('fieldset', { class: 'record-form-section' }, node('legend', {}, text(title)), ...children);
        function field(name, label, type = 'text', value = '') {
            const input = node('input', { type, id: `sms-settings-${name}`, name, class: 'form-control', value,
                autocomplete: 'off', maxlength: name === 'sender_label' ? 50 : name === 'allowed_prefixes' ? 100 : 34 });
            controls[name] = input;
            return node('div', { class: 'mb-3' }, node('label', { for: input.id, class: 'form-label' }, text(label)), input);
        }
        const tokenField = field('auth_token', 'sms_auth_token', 'password');
        controls.auth_token.maxLength = 32;
        tokenField.append(node('p', { class: 'form-text' }, text('sms_token_help')));
        const prefixes = field('allowed_prefixes', 'sms_prefixes', 'text', state.allowed_prefixes.join(', '));
        prefixes.append(node('p', { class: 'form-text' }, text('sms_prefixes_help')));
        const daysField = field('consent_days', 'sms_consent_days', 'number', state.consent_days);
        Object.assign(controls.consent_days, { min: 30, max: 365, step: 1, required: true });
        const qualified = node('input', { type: 'checkbox', id: 'sms-settings-qualified', class: 'form-check-input' });
        const reviewButton = node('button', { type: 'submit', class: 'btn btn-primary d-inline-flex align-items-center gap-2' }, icon('eye'), text('sms_review_settings'));
        const form = node('form', { class: 'record-form record-form-structured' },
            group('sms_title', node('div', { class: 'form-check' }, enabled,
                node('label', { for: enabled.id, class: 'form-check-label' }, text('sms_enabled')))),
            group('sms_services', field('account_sid', 'sms_account_sid', 'text', state.account_sid),
                field('verify_service_sid', 'sms_verify_sid', 'text', state.verify_service_sid),
                field('messaging_service_sid', 'sms_messaging_sid', 'text', state.messaging_service_sid), tokenField),
            group('sms_safeguards', field('sender_label', 'sms_sender_label', 'text', state.sender_label), prefixes, daysField,
                node('p', { class: 'fw-semibold' }, text('sms_inbound_url')),
                node('p', { class: 'private-text text-break' }, state.inbound_url),
                node('p', { class: 'form-text' }, text('sms_webhook_help')),
                node('div', { class: 'form-check' }, qualified,
                    node('label', { for: qualified.id, class: 'form-check-label' }, text('sms_qualified')))), reviewButton);
        const preview = node('section', { hidden: true, class: 'record-form-section', 'aria-label': text('sms_review_settings') });
        const confirm = node('button', { type: 'button', class: 'btn btn-primary d-inline-flex align-items-center gap-2', disabled: true },
            icon('check2'), text('sms_confirm_settings'));
        function changed() {
            generation++; review = null; preview.hidden = true; confirm.disabled = true;
            qualified.required = enabled.checked;
        }
        form.addEventListener('input', changed); form.addEventListener('change', changed);
        changed();
        function fail(error) {
            if (!body.isConnected) return;
            status.setAttribute('role', 'alert'); status.textContent = text(error.status === 409 ? 'sms_settings_changed' : 'sms_settings_failed');
            if (error.status === 409) { review = null; confirm.disabled = true; }
            if ([401, 403].includes(error.status)) {
                controls.auth_token.value = ''; form.remove(); preview.replaceChildren();
            }
            status.focus();
        }
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (busy || !form.reportValidity()) return;
            task(async () => {
                const serial = ++generation;
                busy = true; reviewButton.disabled = true; confirm.disabled = true;
                try {
                    const values = Object.fromEntries(Object.entries(controls).map(([key, input]) => [key, input.value]));
                    const result = await request('/sis/communications/sms/settings/review/', 'POST', {
                        ...values, version: state.version, enabled: enabled.checked, qualified: qualified.checked,
                        consent_days: Number(values.consent_days),
                        allowed_prefixes: values.allowed_prefixes.split(',').map(value => value.trim()).filter(Boolean),
                    });
                    if (!body.isConnected || serial !== generation) return;
                    controls.auth_token.value = ''; review = result;
                    const summary = [];
                    for (const [key, value] of Object.entries(result.settings)) {
                        if (['inbound_url', 'token_configured'].includes(key)) continue;
                        const label = ({ account_sid: 'sms_account_sid', verify_service_sid: 'sms_verify_sid',
                            messaging_service_sid: 'sms_messaging_sid', sender_label: 'sms_sender_label',
                            allowed_prefixes: 'sms_prefixes', consent_days: 'sms_consent_days', enabled: 'sms_enabled' })[key];
                        summary.push([text(label), Array.isArray(value) ? value.join(', ')
                            : typeof value === 'boolean' ? text(value ? 'sms_on' : 'sms_off') : String(value)]);
                    }
                    const back = node('button', { type: 'button', class: 'btn btn-outline-secondary d-inline-flex align-items-center gap-2', onclick: () => {
                        changed(); form.hidden = false; reviewButton.focus();
                    } }, icon('arrow-left'), text('sms_back_settings'));
                    preview.replaceChildren(node('h2', { class: 'h5' }, text('sms_review_settings')), ui.recordSummary(summary),
                        node('div', { class: 'd-flex flex-wrap gap-2' }, back, confirm));
                    form.hidden = true; preview.hidden = false; confirm.disabled = false; confirm.focus();
                } catch (error) { fail(error); }
                finally { busy = false; if (body.isConnected) reviewButton.disabled = false; }
            });
        });
        confirm.addEventListener('click', () => task(async () => {
            if (!review || busy) return;
            busy = true; confirm.disabled = true;
            preview.querySelectorAll('button').forEach(button => { button.disabled = true; });
            try {
                await request('/sis/communications/sms/settings/confirm/', 'POST', { review_token: review.review_token });
                if (!body.isConnected) return;
                ui.notify(text('sms_settings_saved'), { tone: 'success' });
                await open();
            } catch (error) { fail(error); }
            finally {
                busy = false;
                if (body.isConnected) {
                    preview.querySelectorAll('button').forEach(button => { button.disabled = false; });
                    confirm.disabled = !review;
                }
            }
        }));
        body.append(node('button', { type: 'button', class: 'btn btn-link mb-3',
            onclick: () => task(() => ui.navigate('campaigns')) }, icon('arrow-left'), text('sms_back')),
            node('button', { type: 'button', class: 'btn btn-outline-secondary d-inline-flex align-items-center gap-2 mb-3 ms-2',
                onclick: () => task(open) }, icon('arrow-clockwise'), text('sms_refresh_settings')),
            node('p', { class: 'form-text' }, text('sms_settings_help')), form, preview, status);
    }
    return { open };
};
