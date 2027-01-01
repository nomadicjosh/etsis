/* The institution name, optional security notices, Moodle contact privacy and student enrollment verification letters an
   administrator maintains; drafts live only in this page. */
(() => {
    'use strict';
    window.createInstitutionProfile = function (options) {
        const { node, request, root, labels: l, can, campusTime } = options;
        if (!root) return { load: async () => {}, leave() {} };
        const status = root.querySelector('#institution-profile-status');
        const content = root.querySelector('#institution-profile-content');
        let generation = 0, active = false;
        const permitted = () => can('admin:institution:configure');
        const current = version => active && version === generation && root.isConnected;
        function announce(message, focus = false) {
            status.textContent = message;
            if (focus && !root.hidden) status.focus();
        }
        function denied() { content.replaceChildren(); announce(l.denied, true); }
        function valid(profile) {
            return profile && typeof profile.name === 'string' && profile.name.length <= 120
                && Number.isInteger(profile.version) && profile.version >= 0
                && (profile.updated_at === null || typeof profile.updated_at === 'string')
                && typeof profile.notify_new_browser === 'boolean' && typeof profile.notify_sign_in_access === 'boolean'
                && typeof profile.moodle_hide_restricted_contact === 'boolean'
                && typeof profile.enrollment_verification_enabled === 'boolean'
                && typeof profile.enrollment_verification_note === 'string' && profile.enrollment_verification_note.length <= 500;
        }
        function when(at) {
            if (campusTime && typeof campusTime.recordText === 'function') return campusTime.recordText(at);
            return new Date(at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZoneName: 'long' });
        }
        function render(profile, version, message = '') {
            const toolbar = node('button', { type: 'button', class: 'btn btn-outline-primary mb-3', onclick: () => load() }, l.refresh);
            const summary = node('p', { id: 'institution-profile-summary', class: 'text-break' },
                profile.name === '' ? l.unset : l.current.replace('{name}', () => profile.name));
            const parts = [toolbar, node('h2', { class: 'h4' }, l.name_heading), node('p', {}, l.intro), summary];
            if (profile.updated_at) parts.push(node('p', { class: 'text-body-secondary' }, l.updated.replace('{time}', () => when(profile.updated_at))));
            const form = node('form', { class: 'surface p-3 p-lg-4', novalidate: true });
            const fieldset = node('fieldset', {});
            const control = node('input', { id: 'institution-profile-name', name: 'name', type: 'text', class: 'form-control',
                autocomplete: 'organization', maxlength: '120', 'aria-describedby': 'institution-profile-help' });
            control.value = profile.name;
            const error = node('p', { id: 'institution-profile-error', class: 'invalid-feedback d-block', hidden: true });
            const save = node('button', { type: 'submit', class: 'btn btn-primary mt-2' }, l.save);
            fieldset.append(
                node('label', { class: 'form-label', for: 'institution-profile-name' }, l.name),
                control,
                node('p', { id: 'institution-profile-help', class: 'form-text' }, l.help),
                error,
                save,
            );
            form.append(fieldset);
            parts.push(form, notices(profile, version), moodlePrivacy(profile, version), verification(profile, version));
            content.replaceChildren(...parts);
            function invalid(message) {
                error.textContent = message; error.hidden = false;
                control.setAttribute('aria-invalid', 'true');
                control.setAttribute('aria-describedby', 'institution-profile-help institution-profile-error');
                // A disabled control cannot take focus; the refused draft is editable again at once.
                fieldset.disabled = false;
                control.focus();
            }
            function clearInvalid() {
                error.textContent = ''; error.hidden = true;
                control.removeAttribute('aria-invalid');
                control.setAttribute('aria-describedby', 'institution-profile-help');
            }
            let busy = false;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (busy || !current(version)) return;
                clearInvalid();
                const name = control.value.replace(/\s+/g, ' ').trim();
                if (name.length > 120 || /[\u0000-\u001f\u007f]/.test(control.value)) { invalid(l.invalid); return; }
                busy = true; fieldset.disabled = true; announce('');
                try {
                    const saved = await request('/sis/ui/institution/profile/', 'POST', { version: profile.version, name });
                    if (!current(version)) return;
                    if (!valid(saved) || saved.version !== profile.version + 1) throw new Error('Invalid profile response.');
                    render(saved, version);
                    announce(saved.name === '' ? l.cleared : l.saved, true);
                } catch (failure) {
                    if (!current(version)) return;
                    if ([401, 403].includes(failure.status)) denied();
                    else if (failure.status === 409) announce(l.stale, true);
                    else if ([400, 422].includes(failure.status)) invalid(l.invalid);
                    else announce(failure.status ? l.failed : l.uncertain, true);
                } finally {
                    busy = false;
                    if (fieldset.isConnected) fieldset.disabled = false;
                }
            });
            if (message) announce(message);
        }
        function notices(profile, version) {
            const form = node('form', { class: 'surface p-3 p-lg-4 mt-4', novalidate: true, 'aria-labelledby': 'institution-notices-heading' });
            const fieldset = node('fieldset', {});
            const box = (id, name, label, help, checked) => {
                const input = node('input', { id, name, type: 'checkbox', class: 'form-check-input', 'aria-describedby': `${id}-help` });
                input.checked = checked;
                return { input, element: node('div', { class: 'form-check mb-3' }, input,
                    node('label', { class: 'form-check-label', for: id }, label),
                    node('p', { id: `${id}-help`, class: 'form-text mb-0' }, help)) };
            };
            const browser = box('institution-notify-browser', 'notify_new_browser', l.notify_browser, l.notify_browser_help, profile.notify_new_browser);
            const access = box('institution-notify-access', 'notify_sign_in_access', l.notify_access, l.notify_access_help, profile.notify_sign_in_access);
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.notices_save);
            fieldset.append(
                node('legend', { id: 'institution-notices-heading', class: 'h4' }, l.notices_heading),
                node('p', {}, l.notices_intro),
                browser.element,
                access.element,
                save,
            );
            form.append(fieldset);
            let busy = false;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (busy || !current(version)) return;
                busy = true; fieldset.disabled = true; announce('');
                try {
                    const saved = await request('/sis/ui/institution/security-notices/', 'POST', {
                        version: profile.version,
                        notify_new_browser: browser.input.checked,
                        notify_sign_in_access: access.input.checked,
                    });
                    if (!current(version)) return;
                    if (!valid(saved) || saved.version !== profile.version + 1) throw new Error('Invalid profile response.');
                    render(saved, version);
                    announce(l.notices_saved, true);
                } catch (failure) {
                    if (!current(version)) return;
                    if ([401, 403].includes(failure.status)) denied();
                    else if (failure.status === 409) announce(l.stale, true);
                    else announce(failure.status ? l.failed : l.uncertain, true);
                } finally {
                    busy = false;
                    if (fieldset.isConnected) fieldset.disabled = false;
                }
            });
            return form;
        }
        function moodlePrivacy(profile, version) {
            const form = node('form', { class: 'surface p-3 p-lg-4 mt-4', novalidate: true, 'aria-labelledby': 'institution-moodle-heading' });
            const fieldset = node('fieldset', {});
            const input = node('input', { id: 'institution-moodle-privacy', name: 'moodle_hide_restricted_contact', type: 'checkbox',
                class: 'form-check-input', 'aria-describedby': 'institution-moodle-privacy-help' });
            input.checked = profile.moodle_hide_restricted_contact;
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.moodle_save);
            fieldset.append(
                node('legend', { id: 'institution-moodle-heading', class: 'h4' }, l.moodle_heading),
                node('p', {}, l.moodle_intro),
                node('div', { class: 'form-check mb-3' }, input,
                    node('label', { class: 'form-check-label', for: 'institution-moodle-privacy' }, l.moodle_hide),
                    node('p', { id: 'institution-moodle-privacy-help', class: 'form-text mb-0' }, l.moodle_hide_help)),
                save,
            );
            form.append(fieldset);
            let busy = false;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (busy || !current(version)) return;
                busy = true; fieldset.disabled = true; announce('');
                try {
                    const saved = await request('/sis/ui/institution/moodle-privacy/', 'POST', {
                        version: profile.version,
                        moodle_hide_restricted_contact: input.checked,
                    });
                    if (!current(version)) return;
                    if (!valid(saved) || saved.version !== profile.version + 1) throw new Error('Invalid profile response.');
                    render(saved, version);
                    announce(l.moodle_saved, true);
                } catch (failure) {
                    if (!current(version)) return;
                    if ([401, 403].includes(failure.status)) denied();
                    else if (failure.status === 409) announce(l.stale, true);
                    else announce(failure.status ? l.failed : l.uncertain, true);
                } finally {
                    busy = false;
                    if (fieldset.isConnected) fieldset.disabled = false;
                }
            });
            return form;
        }
        function verification(profile, version) {
            const form = node('form', { class: 'surface p-3 p-lg-4 mt-4', novalidate: true, 'aria-labelledby': 'institution-verification-heading' });
            const fieldset = node('fieldset', {});
            const input = node('input', { id: 'institution-verification-enabled', name: 'enrollment_verification_enabled', type: 'checkbox',
                class: 'form-check-input', 'aria-describedby': 'institution-verification-enabled-help' });
            input.checked = profile.enrollment_verification_enabled;
            const note = node('textarea', { id: 'institution-verification-note', name: 'note', class: 'form-control', rows: '3',
                maxlength: '500', 'aria-describedby': 'institution-verification-note-help' });
            note.value = profile.enrollment_verification_note;
            const error = node('p', { id: 'institution-verification-note-error', class: 'invalid-feedback d-block', hidden: true });
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.verification_save);
            fieldset.append(
                node('legend', { id: 'institution-verification-heading', class: 'h4' }, l.verification_heading),
                node('p', {}, l.verification_intro),
                node('div', { class: 'form-check mb-3' }, input,
                    node('label', { class: 'form-check-label', for: 'institution-verification-enabled' }, l.verification_enabled),
                    node('p', { id: 'institution-verification-enabled-help', class: 'form-text mb-0' }, l.verification_enabled_help)),
                node('label', { class: 'form-label', for: 'institution-verification-note' }, l.verification_note),
                note,
                node('p', { id: 'institution-verification-note-help', class: 'form-text' }, l.verification_note_help),
                error,
                save,
            );
            form.append(fieldset);
            const invalid = () => {
                error.textContent = l.verification_invalid; error.hidden = false;
                note.setAttribute('aria-invalid', 'true');
                note.setAttribute('aria-describedby', 'institution-verification-note-help institution-verification-note-error');
                fieldset.disabled = false;
                note.focus();
            };
            let busy = false;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (busy || !current(version)) return;
                error.hidden = true; note.removeAttribute('aria-invalid');
                note.setAttribute('aria-describedby', 'institution-verification-note-help');
                // One paragraph: line breaks become spaces, as the server stores it.
                const text = note.value.replace(/\s+/g, ' ').trim();
                if (text.length > 500 || /[\u0000-\u001f\u007f]/.test(text)) { invalid(); return; }
                busy = true; fieldset.disabled = true; announce('');
                try {
                    const saved = await request('/sis/ui/institution/enrollment-verification/', 'POST', {
                        version: profile.version,
                        enrollment_verification_enabled: input.checked,
                        note: text,
                    });
                    if (!current(version)) return;
                    if (!valid(saved) || saved.version !== profile.version + 1) throw new Error('Invalid profile response.');
                    render(saved, version);
                    announce(l.verification_saved, true);
                } catch (failure) {
                    if (!current(version)) return;
                    if ([401, 403].includes(failure.status)) denied();
                    else if (failure.status === 409) announce(l.stale, true);
                    else if ([400, 422].includes(failure.status)) invalid();
                    else announce(failure.status ? l.failed : l.uncertain, true);
                } finally {
                    busy = false;
                    if (fieldset.isConnected) fieldset.disabled = false;
                }
            });
            return form;
        }
        async function load() {
            active = true; const version = ++generation;
            content.replaceChildren(); announce(l.loading);
            if (!permitted()) { denied(); return; }
            try {
                const profile = await request('/sis/ui/institution/profile/');
                if (!current(version)) return;
                if (!valid(profile)) throw new Error('Invalid profile response.');
                render(profile, version);
                announce('');
            } catch (failure) {
                if (!current(version)) return;
                if ([401, 403].includes(failure.status)) denied(); else announce(l.failed, true);
            }
        }
        return { load, leave() { active = false; ++generation; content.replaceChildren(); announce(''); } };
    };
})();
