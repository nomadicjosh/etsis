/* Turns optional Pell on or off. Once Pell work is recorded the server keeps it on. */
(() => {
    'use strict';
    window.createPellParticipation = function (options) {
        const { node, request, root, labels: l, can } = options;
        if (!root) return { load: async () => {}, leave() {} };
        const status = root.querySelector('#pell-participation-status');
        const content = root.querySelector('#pell-participation-content');
        let generation = 0, active = false, busy = false;
        const current = version => active && version === generation && root.isConnected;
        function announce(message, focus = false) {
            status.textContent = message;
            if (focus && !root.hidden) status.focus();
        }
        function denied() { content.replaceChildren(); announce(l.denied, true); }
        function valid(result) {
            return result && typeof result.enabled === 'boolean' && Number.isInteger(result.version)
                && typeof result.recorded === 'boolean' && typeof result.can_turn_off === 'boolean'
                && Array.isArray(result.changes);
        }
        function history(changes) {
            const section = node('section', { 'aria-labelledby': 'pell-participation-history' },
                node('h2', { id: 'pell-participation-history', class: 'h5 mt-4' }, l.history));
            if (!changes.length) { section.append(node('p', {}, l.no_history)); return section; }
            const list = node('ul', { class: 'list-unstyled' });
            for (const change of changes) {
                const when = new Date(change.changed_at);
                list.append(node('li', { class: 'mb-2 text-break' },
                    node('strong', {}, change.enabled ? l.turned_on : l.turned_off), ' · ',
                    node('time', { datetime: change.changed_at }, Number.isNaN(when.getTime()) ? change.changed_at : when.toLocaleString()),
                    ' · ', l.changed_by.replace('{name}', change.actor_name || l.unknown_actor),
                    node('div', { class: 'form-text', style: 'white-space:pre-wrap' }, change.reason)));
            }
            section.append(list);
            return section;
        }
        function render(state, version) {
            const turningOn = !state.enabled;
            const parts = [node('p', {}, l.intro), node('p', { class: 'fw-semibold' }, state.enabled ? l.on : l.off)];
            if (state.enabled && state.recorded) parts.push(node('p', {}, l.recorded));
            else parts.push(node('p', { class: 'form-text' }, l.lasting));
            if (turningOn || state.can_turn_off) {
                const form = node('form', { class: 'border rounded bg-white p-3' });
                const reason = node('textarea', { id: 'pell-participation-reason', name: 'reason', class: 'form-control',
                    rows: '3', minlength: '3', maxlength: '500', required: true });
                const fieldset = node('fieldset', {},
                    node('legend', { class: 'visually-hidden' }, l.title),
                    node('div', { class: 'mb-3' }, node('label', { for: 'pell-participation-reason', class: 'form-label' }, l.reason), reason),
                    node('button', { type: 'submit', class: turningOn ? 'btn btn-primary' : 'btn btn-outline-danger' },
                        turningOn ? l.turn_on : l.turn_off));
                const review = node('div', { hidden: true });
                form.append(fieldset, review);
                reason.addEventListener('input', () => reason.removeAttribute('aria-invalid'));
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (busy || !current(version) || !form.reportValidity()) return;
                    fieldset.disabled = true; fieldset.hidden = true;
                    const heading = node('h2', { class: 'h5', tabindex: '-1' }, l.review_title);
                    const confirm = node('button', { type: 'button', class: turningOn ? 'btn btn-primary' : 'btn btn-danger',
                        onclick: () => commit(confirm) }, turningOn ? l.confirm_on : l.confirm_off);
                    const cancel = node('button', { type: 'button', class: 'btn btn-outline-secondary ms-2', onclick: () => {
                        if (busy) return; review.hidden = true; review.replaceChildren();
                        fieldset.hidden = false; fieldset.disabled = false; reason.focus();
                    } }, l.cancel);
                    review.replaceChildren(heading, node('p', { class: 'text-break', style: 'white-space:pre-wrap' }, reason.value.trim()), confirm, cancel);
                    review.hidden = false; heading.focus();
                });
                async function commit(button) {
                    if (busy || !current(version)) return;
                    busy = true; button.disabled = true;
                    try {
                        const result = await request('/sis/ui/pell/', 'POST',
                            { version: state.version, enabled: turningOn, reason: reason.value.trim() });
                        if (!current(version)) return;
                        if (!valid(result)) throw new Error('Invalid response.');
                        render(result, version); announce(l.saved, true);
                    } catch (error) {
                        if (!current(version)) return;
                        if ([401, 403].includes(error.status)) denied();
                        else if (error.status === 409) announce(l.stale, true);
                        else if (error.status === 422) {
                            const message = (error.fields || []).map(f => f.message).join(' ') || l.failed;
                            review.hidden = true; review.replaceChildren(); fieldset.hidden = false; fieldset.disabled = false;
                            if ((error.fields || []).some(f => f.field === 'reason')) {
                                reason.setAttribute('aria-invalid', 'true'); reason.setAttribute('aria-describedby', status.id);
                            }
                            announce(message, true);
                        } else announce(l.uncertain, true);
                    } finally { busy = false; button.disabled = false; }
                }
                parts.push(form);
            }
            parts.push(history(state.changes));
            content.replaceChildren(node('button', { type: 'button', class: 'btn btn-outline-primary mb-3', onclick: () => load() }, l.refresh), ...parts);
        }
        async function load() {
            active = true; const version = ++generation;
            content.replaceChildren(); announce(l.loading);
            if (!can('admin:pell:configure')) { denied(); return; }
            try {
                const result = await request('/sis/ui/pell/');
                if (!current(version)) return;
                if (!valid(result)) throw new Error('Invalid response.');
                render(result, version); announce('');
            } catch (error) {
                if (!current(version)) return;
                if ([401, 403].includes(error.status)) denied(); else announce(l.failed, true);
            }
        }
        return { load, leave() { active = false; ++generation; busy = false; content.replaceChildren(); announce(''); } };
    };
})();
