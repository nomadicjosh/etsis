/* The institution name an administrator maintains; the draft lives only in this page. */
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
                && (profile.updated_at === null || typeof profile.updated_at === 'string');
        }
        function when(at) {
            if (campusTime && typeof campusTime.recordText === 'function') return campusTime.recordText(at);
            return new Date(at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZoneName: 'long' });
        }
        function render(profile, version, message = '') {
            const toolbar = node('button', { type: 'button', class: 'btn btn-outline-primary mb-3', onclick: () => load() }, l.refresh);
            const summary = node('p', { id: 'institution-profile-summary', class: 'text-break' },
                profile.name === '' ? l.unset : l.current.replace('{name}', () => profile.name));
            const parts = [toolbar, node('p', {}, l.intro), summary];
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
            parts.push(form);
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
