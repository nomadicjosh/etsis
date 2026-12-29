'use strict';

/** Team teaching: a section's primary and additional instructors, changed against the reviewed list. */
window.createSectionInstructors = function ({ node, request, openDrawer, labels: L }) {
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const text = value => typeof value === 'string' && [...value].length <= 400;
    const person = value => value && id(value.user_id) && text(value.name);
    const valid = (value, section) => value && value.section_id === section && text(value.section_code)
        && (value.primary === null || person(value.primary)) && Array.isArray(value.additional)
        && value.additional.length <= 20 && value.additional.every(person)
        && typeof value.revision === 'string' && /^[a-f0-9]{64}$/.test(value.revision);
    const fill = (template, values) => Object.entries(values)
        .reduce((out, [key, value]) => out.replace(`{${key}}`, () => String(value)), template);
    const messages = error => Array.isArray(error.fields) ? error.fields.map(field => field.message).filter(Boolean) : [];

    function open(section, back = null) {
        if (!id(section)) return;
        const content = openDrawer(L.title, L.eyebrow);
        const root = node('section', { class: 'text-break', 'aria-label': L.title, 'data-section-instructors': '' });
        const status = node('p', { role: 'status', class: 'mt-2', tabindex: '-1' });
        content.replaceChildren(root);
        let current = null, busy = false, results = [], query = '';
        const live = () => root.isConnected;

        function announce(message, alert = false) {
            status.setAttribute('role', alert ? 'alert' : 'status');
            status.textContent = message;
            if (alert) status.focus();
        }
        function button(label, handler, variant = 'outline-primary', attributes = {}) {
            return node('button', { type: 'button', class: `btn btn-${variant} btn-sm text-wrap`, ...attributes, onclick(event) {
                const control = event.currentTarget;
                if (live() && !busy && root.contains(control) && !control.disabled) handler(control);
            } }, label);
        }
        async function read(message = '') {
            if (!live()) return;
            busy = true;
            root.replaceChildren(status);
            announce(L.loading);
            try {
                const result = await request(`/sis/sections/${section}/instructors/current/`, 'POST', {});
                busy = false;
                if (!live()) return;
                if (!valid(result, section)) { announce(L.read_failed, true); return; }
                current = result;
                render(message);
            } catch (error) {
                busy = false;
                if (!live()) return;
                root.replaceChildren(status, node('div', { class: 'd-flex flex-wrap gap-2 my-3' },
                    ...([401, 403, 404].includes(error.status) ? [] : [button(L.retry, () => read())]),
                    ...(back ? [button(L.back, () => back())] : [])));
                announce([401, 403, 404].includes(error.status) ? L.denied : L.read_failed, true);
            }
        }
        async function change(action, user, success) {
            if (!current || busy) return;
            busy = true;
            announce(L.saving);
            root.querySelectorAll('button').forEach(control => { control.disabled = true; });
            try {
                const result = await request(`/sis/sections/${section}/instructors/${action}/`, 'POST',
                    { user_id: user, revision: current.revision });
                busy = false;
                if (!live()) return;
                if (!valid(result, section)) { read(); return; }
                current = result;
                results = results.filter(item => item.user_id !== user);
                render(success);
            } catch (error) {
                busy = false;
                if (!live()) return;
                if (error.status === 409) { read(L.conflict); return; }
                render();
                announce(messages(error).join(' ') || error.message || L.save_failed, true);
            }
        }
        async function search(term) {
            if (!current || busy) return;
            busy = true;
            query = term;
            announce(L.searching);
            try {
                const result = await request('/sis/ui/data/faculty/', 'POST', { search: term, after: '' });
                busy = false;
                if (!live()) return;
                const taken = new Set([current.primary?.user_id, ...current.additional.map(item => item.user_id)]);
                results = (Array.isArray(result.items) ? result.items : [])
                    .filter(item => id(item.owner_user_id) && !taken.has(item.owner_user_id))
                    .slice(0, 20)
                    .map(item => ({ user_id: item.owner_user_id, name: [item.given_name, item.family_name].filter(Boolean).join(' ')
                        + (item.institutional_id ? ` · ${item.institutional_id}` : '') }));
                render(results.length ? fill(L.found, { count: results.length }) : L.none_found);
            } catch (error) {
                busy = false;
                if (live()) { render(); announce(messages(error).join(' ') || L.search_failed, true); }
            }
        }
        function render(message = '') {
            const heading = node('h3', { class: 'h5', tabindex: '-1' }, fill(L.heading, { section: current.section_code }));
            const primary = node('div', { class: 'mb-3' }, node('h4', { class: 'h6 mb-1' }, L.primary),
                node('p', { class: 'mb-1' }, current.primary ? current.primary.name : L.no_primary),
                node('p', { class: 'form-text mb-0' }, L.primary_help));
            const list = node('ul', { class: 'list-unstyled mb-0' }, ...current.additional.map(item => node('li',
                { class: 'd-flex flex-wrap align-items-center gap-2 border-bottom py-2' },
                node('span', { class: 'me-auto' }, item.name),
                button(L.make_primary, () => change('primary', item.user_id, fill(L.made_primary, { name: item.name })),
                    'outline-secondary', { 'aria-label': fill(L.make_primary_named, { name: item.name }) }),
                button(L.remove, () => change('remove', item.user_id, fill(L.removed, { name: item.name })),
                    'outline-danger', { 'aria-label': fill(L.remove_named, { name: item.name }) }))));
            const additional = node('div', { class: 'mb-3' }, node('h4', { class: 'h6 mb-1' }, L.additional),
                current.additional.length ? list : node('p', { class: 'mb-0' }, L.no_additional));
            const parts = [heading, status, primary, additional];
            if (!current.primary) {
                parts.push(node('p', { class: 'alert alert-info' }, L.primary_first));
            } else if (current.additional.length >= (current.limit || 20)) {
                parts.push(node('p', { class: 'alert alert-info' }, L.limit));
            } else {
                const input = node('input', { id: 'section-instructor-search', class: 'form-control', type: 'search',
                    maxlength: 80, value: query, autocomplete: 'off', 'aria-describedby': 'section-instructor-search-help' });
                const form = node('form', { class: 'mb-3', role: 'search' },
                    node('h4', { class: 'h6' }, L.add_heading),
                    node('label', { class: 'form-label', for: input.id }, L.search_label),
                    node('div', { class: 'd-flex flex-wrap gap-2' }, input,
                        node('button', { type: 'submit', class: 'btn btn-primary btn-sm' }, L.find)),
                    node('p', { id: 'section-instructor-search-help', class: 'form-text' }, L.search_help));
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    if (live() && !busy) search(input.value.trim());
                });
                parts.push(form);
                if (results.length) {
                    parts.push(node('ul', { class: 'list-unstyled', 'aria-label': L.results }, ...results.map(item => node('li',
                        { class: 'd-flex flex-wrap align-items-center gap-2 py-1' },
                        node('span', { class: 'me-auto' }, item.name),
                        button(L.add, () => change('add', item.user_id, fill(L.added, { name: item.name })), 'outline-primary',
                            { 'aria-label': fill(L.add_named, { name: item.name }) })))));
                }
            }
            parts.push(node('p', { class: 'form-text' }, L.publication));
            if (back) parts.push(button(L.back, () => back(), 'outline-primary'));
            root.replaceChildren(...parts);
            if (message) { announce(message); heading.focus(); } else { status.textContent = ''; heading.focus(); }
        }
        read();
    }
    return { open };
};
