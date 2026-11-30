/* Current mobile consent. All number/code inputs stay in transient controls; no browser persistence. */
'use strict';
window.createPersonSmsPreferences = ({ node, request, labels }) => {
    const text = key => labels[key] || key;
    const icon = name => node('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    async function mount(host, endpoint, active, deny) {
        let state, busy = false;
        const content = node('div');
        const status = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        host.replaceChildren(content, status);
        async function run(data = null) {
            if (busy || !active()) return;
            busy = true;
            const controls = [...content.querySelectorAll('button,input')].map(control => [control, control.disabled]);
            controls.forEach(([control]) => { control.disabled = true; });
            status.setAttribute('role', 'status'); status.textContent = text(data ? 'sms_saving' : 'sms_loading');
            try {
                const result = await request(endpoint, data ? 'POST' : 'GET', data);
                if (!active()) return;
                state = result; render();
                const uncertain = ['starting', 'checking'].includes(result.state);
                const message = uncertain ? 'sms_uncertain' : data?.action === 'start' ? 'sms_requested'
                    : data?.action === 'confirm' && !result.enabled ? 'sms_code_failed' : 'sms_saved';
                status.textContent = data ? text(message) : '';
                if (data) status.focus();
            } catch (error) {
                if (!active()) return;
                status.setAttribute('role', 'alert');
                status.textContent = text(error.status === 409 ? 'sms_changed' : 'sms_failed');
                if ([401, 403].includes(error.status)) deny();
                status.focus();
            } finally {
                busy = false;
                if (active()) controls.forEach(([control, disabled]) => { if (control.isConnected) control.disabled = disabled; });
            }
        }
        function startForm() {
            const phone = node('input', { type: 'tel', id: 'sms-mobile-number', class: 'form-control', maxlength: 16,
                autocomplete: 'off', inputmode: 'tel', required: true, pattern: '\\+[1-9][0-9]{7,14}',
                'aria-describedby': 'sms-mobile-format' });
            const ack = node('input', { type: 'checkbox', id: 'sms-verification-requested', class: 'form-check-input', required: true });
            const form = node('form', {},
                node('div', { class: 'mb-3' }, node('label', { for: phone.id, class: 'form-label' }, text('sms_phone')), phone,
                    node('p', { id: 'sms-mobile-format', class: 'form-text' }, text('sms_format'))),
                node('div', { class: 'form-check mb-3' }, ack, node('label', { for: ack.id, class: 'form-check-label' }, text('sms_request_ack'))),
                node('button', { type: 'submit', class: 'btn btn-outline-primary d-inline-flex align-items-center gap-2' }, icon('phone'), text('sms_request')));
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (form.reportValidity()) run({ action: 'start', version: state.version, phone: phone.value.trim(), requested: ack.checked });
            });
            return form;
        }
        function render() {
            const section = node('fieldset', { class: 'record-form-section mt-4' },
                node('legend', {}, text('sms_title')), node('p', { class: 'form-text' }, text('sms_help')),
                node('p', { class: state.enabled ? 'text-success fw-semibold' : 'fw-semibold' }, text(state.enabled ? 'sms_on' : 'sms_off')));
            if (state.phone_mask) section.append(node('p', { class: 'private-text' }, state.phone_mask));
            if (!state.available) section.append(node('p', { class: 'form-text' }, text('sms_unavailable')));
            if (state.blocked) section.append(node('p', { class: 'alert alert-info' }, text('sms_provider_stop')));
            if (state.own && state.available) {
                section.append(node('p', { class: 'form-text' }, text('sms_expiry').replace('{days}', String(state.consent_days))));
                if (state.state === 'pending') {
                    const code = node('input', { type: 'text', id: 'sms-verification-code', class: 'form-control',
                        autocomplete: 'one-time-code', inputmode: 'numeric', pattern: '[0-9]{4,10}', minlength: 4, maxlength: 10, required: true });
                    const consent = node('input', { type: 'checkbox', id: 'sms-institutional-consent', class: 'form-check-input', required: true });
                    const form = node('form', {},
                        node('div', { class: 'mb-3' }, node('label', { for: code.id, class: 'form-label' }, text('sms_code')), code),
                        node('div', { class: 'form-check mb-3' }, consent, node('label', { for: consent.id, class: 'form-check-label' }, text('sms_consent'))),
                        node('button', { type: 'submit', class: 'btn btn-primary d-inline-flex align-items-center gap-2' }, icon('check2-shield'), text('sms_confirm')));
                    form.addEventListener('submit', event => {
                        event.preventDefault();
                        if (!form.reportValidity()) return;
                        const entered = code.value; code.value = '';
                        run({ action: 'confirm', version: state.version, code: entered, consent: consent.checked });
                    });
                    section.append(form);
                }
                if (['pending', 'verified', 'starting', 'checking'].includes(state.state)) {
                    section.append(node('details', { class: 'mt-3' }, node('summary', {}, text('sms_more')), node('div', { class: 'mt-3' }, startForm())));
                } else section.append(startForm());
            } else if (!state.own) section.append(node('p', { class: 'form-text' }, text('sms_owner_only')));
            const actions = node('div', { class: 'd-flex flex-wrap gap-2 mt-3' }, node('button', {
                type: 'button', class: 'btn btn-outline-secondary d-inline-flex align-items-center gap-2', onclick: () => run(),
            }, icon('arrow-clockwise'), text('sms_refresh')));
            if (state.state !== 'off') actions.prepend(node('button', {
                type: 'button', class: 'btn btn-outline-danger d-inline-flex align-items-center gap-2', onclick: () => run({ action: 'stop', version: state.version }),
            }, icon('phone-x'), text('sms_stop')));
            section.append(actions); content.replaceChildren(section);
        }
        await run();
    }
    return { mount };
};
