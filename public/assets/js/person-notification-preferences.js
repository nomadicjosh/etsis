/* Private person preferences, shared by workspace and portal. No browser persistence. */
'use strict';
window.createPersonNotificationPreferences = ({ node, request, labels, player }) => {
    const text = key => labels[key] || key;
    const icon = name => node('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    const sounds = { tone: 'sound_tone', message: 'sound_message', warm: 'sound_warm', bird: 'sound_bird', piano: 'sound_piano' };
    let generation = 0;
    async function emailSettings(host, endpoint, active, deny) {
        let state, busy = false;
        const status = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const content = node('div');
        host.replaceChildren(content, status);
        function failure(error) {
            if (!active()) return;
            status.setAttribute('role', 'alert');
            status.textContent = text(error.status === 409 ? 'email_changed' : 'email_failed');
            if ([401, 403].includes(error.status)) deny();
            status.focus();
        }
        async function action(data) {
            if (busy || !active()) return;
            busy = true;
            const controls = [...content.querySelectorAll('button,input')].map(control => [control, control.disabled]);
            controls.forEach(([control]) => { control.disabled = true; });
            status.setAttribute('role', 'status'); status.textContent = text('preferences_saving');
            try {
                const result = await request(endpoint, 'POST', data);
                if (!active()) return;
                state = result; render(); status.textContent = text('email_saved'); status.focus();
            } catch (error) { failure(error); }
            finally {
                busy = false;
                if (active()) controls.forEach(([control, disabled]) => { if (control.isConnected) control.disabled = disabled; });
            }
        }
        async function load(after = null) {
            if (busy) return;
            busy = true; status.textContent = text('preferences_loading');
            try {
                const result = await request(endpoint + (after ? `?after=${encodeURIComponent(after)}` : ''));
                if (!active()) return;
                state = result; render(); status.setAttribute('role', 'status'); status.textContent = '';
            } catch (error) { failure(error); }
            finally { busy = false; }
        }
        function render() {
            const section = node('fieldset', { class: 'record-form-section mt-4' },
                node('legend', {}, text('email_title')), node('p', { class: 'form-text' }, text('email_help')));
            const refresh = node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => load() },
                icon('arrow-clockwise'), text('email_refresh'));
            if (state.own) {
                const enabled = node('input', { type: 'checkbox', class: 'form-check-input', id: 'notification-email-enabled',
                    checked: state.current, disabled: !state.verified || !state.available });
                const save = node('button', { type: 'submit', class: 'btn btn-primary' }, icon('envelope'), text('email_save'));
                const form = node('form', {}, node('div', { class: 'form-check mb-3' }, enabled,
                    node('label', { for: enabled.id, class: 'form-check-label' }, text('email_enable'))), save);
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    // Disabling remains possible if a former consent lost its email proof or mail admission.
                    action({ action: 'save', version: state.version, enabled: enabled.disabled ? false : enabled.checked });
                });
                section.append(form);
                if (!state.available) section.append(node('p', { class: 'form-text' }, text('email_unavailable')));
                if (!state.verified) section.append(node('p', { class: 'form-text' }, text('email_verify_help')));
                if (state.enabled && !state.current) section.append(node('p', { class: 'form-text' }, text('email_reconfirm')));
                if (!state.verified && state.verification_url) section.append(node('a', {
                    href: state.verification_url, target: '_blank', rel: 'noopener', class: 'btn btn-outline-primary mb-3',
                }, icon('box-arrow-up-right'), text('email_verify')));
            } else {
                section.append(node('p', {}, text(state.enabled ? 'email_on' : 'email_off')),
                    node('p', { class: 'form-text' }, text('email_owner_only')));
                if (state.enabled) section.append(node('button', {
                    type: 'button', class: 'btn btn-outline-danger',
                    onclick: () => action({ action: 'save', version: state.version, enabled: false }),
                }, icon('envelope-slash'), text('email_disable')));
            }
            section.append(node('div', { class: 'mt-3' }, refresh));
            if (state.own) {
                section.append(node('h3', { class: 'h6 mt-4' }, text('email_pending')),
                    node('p', { class: 'form-text' }, text('email_cancel_help')));
                if (!state.jobs.length) section.append(node('p', {}, text('email_empty')));
                for (const job of state.jobs) {
                    const card = node('div', { class: 'border rounded bg-white p-3 mb-3' },
                        node('p', { class: 'fw-semibold' }, text(`email_state_${job.state}`)));
                    const cancel = node('button', { type: 'button', class: 'btn btn-outline-secondary',
                        onclick: () => action({ action: 'cancel', job: job.id, version: job.version }),
                    }, icon('x-circle'), text('email_cancel'));
                    if (job.state === 'uncertain') {
                        const ack = node('input', { type: 'checkbox', class: 'form-check-input', id: `email-retry-${job.id}` });
                        const retry = node('button', { type: 'button', class: 'btn btn-outline-primary', disabled: true,
                            onclick: () => action({ action: 'retry', job: job.id, version: job.version, acknowledge_duplicate: ack.checked }),
                        }, icon('arrow-repeat'), text('email_retry'));
                        ack.addEventListener('change', () => { retry.disabled = !ack.checked; });
                        card.append(node('p', { class: 'form-text' }, text('email_uncertain_help')),
                            node('div', { class: 'form-check mb-3' }, ack,
                                node('label', { for: ack.id, class: 'form-check-label' }, text('email_ack'))),
                            node('div', { class: 'd-flex flex-wrap gap-2' }, retry, cancel));
                    } else card.append(cancel);
                    section.append(card);
                }
                if (state.next) section.append(node('button', { type: 'button', class: 'btn btn-outline-secondary',
                    onclick: () => load(state.next),
                }, text('email_more')));
            }
            content.replaceChildren(section);
        }
        content.append(node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => load() }, text('email_refresh')));
        await load();
    }
    async function mount(host, endpoint, { person, ownerOnly = false, expanded = true } = {}) {
        const verify = state => {
            const values = state?.preferences;
            if (!person || state?.person_id !== person || typeof state.own !== 'boolean'
                || ownerOnly && !state.own || !Number.isSafeInteger(state.revision) || state.revision < 0
                || typeof values?.sound !== 'boolean' || typeof values?.keep_visible !== 'boolean'
                || !Object.hasOwn(sounds, values.sound_id)) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return state;
        };
        const open = node('button', { type: 'button', class: 'btn btn-outline-primary' }, icon('sliders'), text('preferences_edit'));
        open.addEventListener('click', () => show());
        const collapse = () => { generation++; player?.stopPreview(); host.replaceChildren(open); open.focus(); };
        async function show() {
            const turn = ++generation;
            const status = node('p', { class: 'form-text', role: 'status', tabindex: '-1' }, text('preferences_loading'));
            host.replaceChildren(status);
            try {
                let state = verify(await request(endpoint));
                if (!host.isConnected || turn !== generation) return;
                const sound = node('input', { type: 'checkbox', class: 'form-check-input', id: 'person-notification-sound', checked: state.preferences.sound });
                const keep = node('input', { type: 'checkbox', class: 'form-check-input', id: 'person-notification-keep', checked: state.preferences.keep_visible });
                const choice = node('select', { class: 'form-select', id: 'person-notification-choice' },
                    Object.entries(sounds).map(([value, label]) => node('option', { value }, text(label))));
                choice.value = state.preferences.sound_id;
                const test = node('button', { type: 'button', class: 'btn btn-outline-secondary' }, icon('volume-up'), text('test_sound'));
                const save = node('button', { type: 'submit', class: 'btn btn-primary' }, icon('check2'), text('preferences_save'));
                const cancel = node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: collapse }, text('preferences_discard'));
                const check = node('button', { type: 'button', class: 'btn btn-outline-secondary', hidden: true }, text('preferences_check'));
                const form = node('form', {}, node('fieldset', { class: 'record-form-section' },
                    node('legend', {}, text('preferences')),
                    node('p', { class: 'form-text' }, text('preferences_help')),
                    node('div', { class: 'form-check mb-3' }, sound, node('label', { for: sound.id, class: 'form-check-label' }, text('sound'))),
                    node('div', { class: 'mb-3' }, node('label', { for: choice.id, class: 'form-label' }, text('sound_choice')), choice),
                    node('div', { class: 'form-check mb-3' }, keep, node('label', { for: keep.id, class: 'form-check-label' }, text('keep_visible')))),
                    node('div', { class: 'd-flex flex-wrap gap-2' }, test, save, check, cancel));
                const previewStatus = node('p', { class: 'form-text', role: 'status' });
                const emailHost = node('div');
                const smsHost = node('div');
                const active = () => window.privateWorkflowActive(host) && turn === generation && form.isConnected;
                const deny = () => {
                    generation++; player?.stopPreview();
                    form.remove(); emailHost.replaceChildren(); smsHost.replaceChildren();
                    status.setAttribute('role', 'alert'); status.textContent = text('preferences_failed'); status.focus();
                };
                let previewTurn = 0;
                let pendingSave = null;
                const stop = () => { previewTurn++; player?.stopPreview(); previewStatus.textContent = ''; test.disabled = false; };
                const lock = locked => {
                    for (const control of [sound, keep, choice, test, save]) control.disabled = locked;
                };
                const announce = (key, error = false) => {
                    status.setAttribute('role', error ? 'alert' : 'status');
                    status.textContent = text(key);
                    status.focus();
                };
                const equal = (left, right) => Object.keys(left).every(key => left[key] === right[key]);
                const matches = (result, preferences) => result.own === state.own
                    && result.revision === state.revision + Number(!equal(state.preferences, preferences))
                    && equal(result.preferences, preferences);
                const saved = result => {
                    state = result; pendingSave = null; check.hidden = true; lock(false);
                    if (result.own) player?.applyPreferences(result.preferences);
                    announce('preferences_saved');
                };
                choice.addEventListener('change', stop); sound.addEventListener('change', stop);
                test.addEventListener('click', async () => {
                    const preview = ++previewTurn;
                    previewStatus.textContent = text('sound_loading'); test.disabled = true;
                    const played = await player?.previewSound(choice.value, () => host.isConnected && turn === generation && form.isConnected);
                    if (host.isConnected && turn === generation && preview === previewTurn) {
                        previewStatus.textContent = text(played ? 'sound_played' : 'sound_unavailable'); test.disabled = false;
                    }
                });
                form.addEventListener('submit', async event => {
                    event.preventDefault();
                    if (pendingSave || save.disabled || !form.reportValidity()) return;
                    stop();
                    lock(true); cancel.disabled = true;
                    status.setAttribute('role', 'status'); status.textContent = text('preferences_saving');
                    const preferences = {
                        sound: sound.checked, sound_id: choice.value, keep_visible: keep.checked,
                    };
                    try {
                        const result = verify(await request(endpoint, 'POST', { revision: state.revision, preferences }));
                        if (!active()) return;
                        if (!matches(result, preferences)) {
                            throw Object.assign(new Error(), { status: 403 });
                        }
                        saved(result);
                    } catch (error) {
                        if (!active()) return;
                        if ([401, 403, 404].includes(error.status)) deny();
                        else if ([400, 409, 422].includes(error.status)) {
                            lock(false);
                            announce(error.status === 409 ? 'preferences_changed' : 'preferences_failed', true);
                        } else {
                            pendingSave = preferences; check.hidden = false;
                            announce('preferences_uncertain', true);
                        }
                    } finally {
                        if (active()) cancel.disabled = false;
                    }
                });
                check.addEventListener('click', async () => {
                    if (!active() || !pendingSave || check.disabled) return;
                    check.disabled = true;
                    try {
                        const current = verify(await request(endpoint));
                        if (!active()) return;
                        if (matches(current, pendingSave)) return saved(current);
                        if (current.own !== state.own) return deny();
                        const unchanged = current.revision === state.revision && equal(current.preferences, state.preferences);
                        pendingSave = null; check.hidden = true; lock(!unchanged);
                        announce(unchanged ? 'preferences_not_applied' : 'preferences_changed', true);
                    } catch (error) {
                        if (!active()) return;
                        if ([401, 403, 404].includes(error.status)) deny();
                        else announce('preferences_uncertain', true);
                    } finally {
                        if (active()) check.disabled = false;
                    }
                });
                status.textContent = '';
                host.replaceChildren(form, previewStatus, status, emailHost, smsHost);
                await emailSettings(emailHost, endpoint + 'email/', () => host.isConnected && emailHost.isConnected && turn === generation, deny);
                if (host.isConnected && turn === generation && window.createPersonSmsPreferences) {
                    await window.createPersonSmsPreferences({ node, request, labels }).mount(smsHost, endpoint + 'sms/',
                        () => host.isConnected && smsHost.isConnected && turn === generation, deny);
                }
            } catch {
                if (host.isConnected && turn === generation) {
                    status.setAttribute('role', 'alert'); status.textContent = text('preferences_failed'); host.append(open);
                }
            }
        }
        if (expanded) await show(); else host.replaceChildren(open);
    }
    return { mount };
};
