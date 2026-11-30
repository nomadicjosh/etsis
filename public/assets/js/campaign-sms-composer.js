/* Shared SMS composition policy and complete transmitted-text preview. */
'use strict';
window.configureCampaignSmsComposer = (form, { node, request, labels, can, channel = null }) => {
    const method = node('select', { id: 'campaign-delivery-method', name: 'channel', class: 'form-select', disabled: channel !== null },
        node('option', { value: 'email' }, labels.sms_email));
    if (can('sis:communications:sms:send') || channel === 'sms') method.append(node('option', { value: 'sms' }, labels.sms_channel));
    method.value = channel || 'email';
    const preview = node('div', { hidden: true, class: 'mt-3' });
    const help = node('p', { class: 'form-text', role: 'status' });
    const privacy = node('p', { class: 'form-text', hidden: true }, labels.sms_content_privacy);
    form.prepend(node('fieldset', { class: 'record-form-section' }, node('legend', {}, labels.sms_method),
        node('label', { for: method.id, class: 'form-label' }, labels.sms_method), method, help, privacy, preview));
    let policy = null, turn = 0;
    const render = () => {
        if (method.value !== 'sms' || !policy) return;
        const text = `${policy.sender_label}: ${form.elements.body.value.trim()} ${policy.suffix}`;
        form.elements.body.setCustomValidity(text.length > policy.maximum_units ? labels.sms_over_limit : '');
        preview.replaceChildren(node('p', { class: 'fw-semibold' }, labels.sms_preview),
            node('p', { class: 'message-preview' }, text),
            node('p', { class: 'form-text' }, labels.sms_units.replace('{used}', String(text.length))
                .replace('{maximum}', String(policy.maximum_units))));
    };
    const change = async () => {
        const serial = ++turn; policy = null; preview.hidden = true;
        form.elements.body.setCustomValidity('');
        help.textContent = method.value === 'sms' ? labels.sms_maximum : '';
        privacy.hidden = method.value !== 'sms';
        if (method.value !== 'sms') return;
        form.elements.body.setCustomValidity(labels.sms_policy_failed);
        try {
            const result = await request('/sis/communications/sms/composer/');
            if (!form.isConnected || serial !== turn) return;
            policy = result; preview.hidden = false; render();
        } catch {
            if (form.isConnected && serial === turn) help.textContent = labels.sms_policy_failed;
        }
    };
    method.addEventListener('change', change);
    form.elements.body.addEventListener('input', render);
    if (channel === 'sms') change();
};
