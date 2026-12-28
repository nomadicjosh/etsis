/* Current office routing. No access grants, fulfillment decisions or browser persistence. */
'use strict';
window.createTranscriptWorklist = ({ node, request, labels, changed = () => {} }) => {
    const text = key => labels[key];
    const icon = name => node('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    let scope = 'all', status = 'active', held = 'all';
    function filters(host, reload) {
        const field = (key, values, value, change) => {
            const select = node('select', { id: `transcript-work-${key}`, class: 'form-select' },
                values.map(code => node('option', { value: code }, text(code))));
            select.value = value;
            select.addEventListener('change', () => { change(select.value); reload(); });
            host.append(node('div', {}, node('label', { for: select.id, class: 'form-label' }, text(key)), select));
        };
        field('scope', ['all', 'mine', 'unassigned'], scope, value => { scope = value; });
        field('status', ['active', 'pending', 'ready', 'finished', 'all'], status, value => { status = value; });
        field('held', ['held_all', 'held_only'], held === 'held' ? 'held_only' : 'held_all',
            value => { held = value === 'held_only' ? 'held' : 'all'; });
    }
    async function mount(host, id, onDenied = () => {}) {
        const base = `/sis/transcript-requests/${encodeURIComponent(id)}/assignment/`, context = host.closest('.record-task-content') || host;
        const statusLine = node('p', { class: 'form-text', role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        let current = null, draft = null, turn = 0, loading = false, saving = false, needsReload = false;
        const live = () => window.privateWorkflowActive(host);
        const active = token => live() && token === turn;
        const blocked = () => loading || saving || needsReload;
        const identifier = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const button = (key, glyph, run, style = 'btn-outline-secondary') => node('button', {
            type: 'button', class: `btn ${style} d-inline-flex align-items-center gap-2`,
            ...(key === 'reload' ? { 'data-assignment-reload': '' } : {}), onclick: () => void run(),
        }, icon(glyph), text(key));
        function sync() {
            if (!live()) return;
            host.setAttribute('aria-busy', String(loading || saving));
            for (const control of host.querySelectorAll('button,input')) {
                control.disabled = loading || saving || (needsReload && !control.hasAttribute('data-assignment-reload'));
            }
        }
        function failure(error, token, write = false) {
            if (!active(token)) return;
            if ([401, 403, 404].includes(error.status)) {
                turn++; current = null; draft = null; statusLine.setAttribute('role', 'alert'); statusLine.textContent = text('denied');
                host.replaceChildren(statusLine); onDenied(text('denied'));
                const notice = context.querySelector('[role="alert"]'), until = performance.now() + 1000;
                const focus = () => {
                    if (!notice?.isConnected || !window.privateWorkflowActive(notice)) return;
                    if (getComputedStyle(notice).visibility !== 'visible') {
                        if (performance.now() < until) requestAnimationFrame(focus);
                        return;
                    }
                    notice.tabIndex = -1; notice.focus();
                };
                focus();
                return;
            }
            if (write) needsReload = true;
            statusLine.setAttribute('role', 'alert');
            statusLine.textContent = text(write && ![400, 409, 410, 422].includes(error.status) ? 'uncertain' : error.status === 409 ? 'changed' : 'failed');
            statusLine.focus();
        }
        function verified(data) {
            if (!data || data.request_id !== id || !Number.isInteger(data.version) || data.version < 0
                || !Number.isInteger(data.request_version) || data.request_version < 0
                || !['pending', 'ready', 'fulfilled', 'cancelled'].includes(data.status)
                || data.can_assign !== ['pending', 'ready'].includes(data.status)
                || !identifier(data.actor_id) || !identifier(data.actor_person_id)
                || !(data.assignee_id === null && data.assignee_person_id === null
                    || identifier(data.assignee_id) && identifier(data.assignee_person_id))
                || typeof data.assignee_name !== 'string'
                || current && (data.actor_id !== current.actor_id || data.actor_person_id !== current.actor_person_id)) {
                throw Object.assign(new Error(text('denied')), { status: 403 });
            }
            return data;
        }
        async function load() {
            if (!live() || loading || saving) return;
            const token = ++turn; loading = true; sync(); statusLine.setAttribute('role', 'status'); statusLine.textContent = text('loading');
            try {
                const data = await request(base); if (!active(token)) return;
                current = verified(data); needsReload = false;
                draft ??= { id: data.assignee_id, person: data.assignee_person_id, name: data.assignee_name };
                render();
            } catch (error) {
                failure(error, token);
                if (active(token) && !host.querySelector('[data-assignment-reload]')) host.append(button('reload', 'arrow-clockwise', load));
            } finally { loading = false; sync(); }
        }
        function render() {
            const token = ++turn;
            const heading = node('h3', { class: 'h5' }, text('title'));
            const selected = node('p', { class: 'fw-semibold text-break', role: 'status', tabindex: '-1' }, draft.name);
            const refresh = button('reload', 'arrow-clockwise', load);
            const summary = node('p', {}, `${text('current')}: ${current.assignee_name}`);
            host.replaceChildren(heading, node('p', { class: 'form-text' }, text('help')), summary, statusLine);
            statusLine.setAttribute('role', 'status'); statusLine.textContent = '';
            if (!current.can_assign) { host.append(node('p', { class: 'form-text' }, text('closed')), refresh); return; }
            const choose = (id, person, name) => {
                if (!active(token) || blocked()) return;
                draft = { id, person, name }; selected.textContent = name;
            };
            const search = node('input', { id: 'transcript-assignee-search', class: 'form-control', type: 'search', maxLength: 80 });
            const results = node('div'); let acceptedSearch = '', searchTurn = 0;
            const find = async (after = null, stack = []) => {
                if (!active(token) || blocked()) return;
                const lookup = ++searchTurn, query = search.value.trim();
                if (after && query !== acceptedSearch) { after = null; stack = []; }
                results.replaceChildren(node('p', { role: 'status' }, text('searching')));
                try {
                    const data = await request(`/sis/transcript-worklist/assignees/?${new URLSearchParams({ search: query, after: after || '' })}`);
                    if (!active(token) || blocked() || lookup !== searchTurn || query !== search.value.trim()) return;
                    if (!data || data.actor_id !== current.actor_id || data.actor_person_id !== current.actor_person_id
                        || data.search !== query || data.after !== after || !Array.isArray(data.items) || data.items.length > 20
                        || data.search_required !== ([...query].length < 2)
                        || data.search_required && (data.items.length !== 0 || data.next_after !== null)
                        || !data.items.every((row, index) => identifier(row?.id) && identifier(row.person_id)
                            && (index === 0 ? !after || row.id > after : row.id > data.items[index - 1].id)
                            && [row.given_name, row.family_name, row.institutional_id].every(value => typeof value === 'string'))
                        || data.next_after !== null && (data.items.length !== 20 || data.next_after !== data.items.at(-1)?.id)) {
                        failure({ status: 403 }, token);
                        return;
                    }
                    acceptedSearch = query;
                    results.replaceChildren(node('p', { role: 'status' }, text(data.search_required ? 'search_required' : data.items.length ? 'choose' : 'empty')),
                        ...data.items.map(row => buttonCandidate(row)));
                    if (stack.length) results.append(button('previous', 'arrow-left', () => find(stack.at(-1), stack.slice(0, -1))));
                    if (data.next_after) results.append(button('more', 'arrow-right', () => find(data.next_after, [...stack, after])));
                } catch (error) {
                    if (lookup === searchTurn && query === search.value.trim()) failure(error, token);
                }
            };
            const buttonCandidate = row => {
                const name = `${row.given_name} ${row.family_name}`;
                return node('button', { type: 'button', class: 'btn btn-outline-primary d-block text-start text-break mb-2',
                    onclick: () => { choose(row.id, row.person_id, name); if (active(token) && !blocked()) selected.focus(); } }, name, ` · ${row.institutional_id}`);
            };
            search.addEventListener('input', () => { searchTurn++; results.replaceChildren(); });
            const searchForm = node('form', {}, node('label', { for: search.id, class: 'form-label' }, text('search')),
                node('div', { class: 'd-flex flex-wrap align-items-start gap-2 mb-3' }, search,
                    node('button', { type: 'submit', class: 'btn btn-outline-primary d-inline-flex align-items-center gap-2' }, icon('search'), text('find'))));
            searchForm.addEventListener('submit', event => { event.preventDefault(); void find(); });
            const save = button('save', 'check2', async () => {
                if (!active(token) || blocked()) return;
                const command = { version: current.version, request_version: current.request_version,
                    assignee_id: draft.id, assignee_person_id: draft.person };
                searchTurn++; saving = true; sync(); statusLine.setAttribute('role', 'status'); statusLine.textContent = text('saving');
                try {
                    const data = await request(base, 'POST', command); if (!active(token)) return;
                    current = verified(data); draft = { id: data.assignee_id, person: data.assignee_person_id, name: data.assignee_name };
                    render(); statusLine.textContent = text('saved'); statusLine.focus(); void changed();
                } catch (error) { failure(error, token, true); }
                finally { saving = false; sync(); }
            }, 'btn-primary');
            host.append(node('fieldset', { class: 'border-0 p-0 m-0' }, node('legend', { class: 'h6' }, text('selected')), selected,
                node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                    button('claim', 'person-check', () => choose(current.actor_id, current.actor_person_id, text('you'))),
                    button('clear', 'person-dash', () => choose(null, null, text('unassigned')))), searchForm, results),
                node('div', { class: 'd-flex flex-wrap gap-2' }, save, refresh));
        }
        host.append(statusLine);
        const surface = context.closest('.offcanvas');
        if (surface?.classList.contains('showing')) await new Promise(resolve => {
            const ready = () => { surface.removeEventListener('shown.bs.offcanvas', ready); surface.removeEventListener('hide.bs.offcanvas', ready); resolve(); };
            surface.addEventListener('shown.bs.offcanvas', ready); surface.addEventListener('hide.bs.offcanvas', ready);
        });
        await load();
    }
    return { filters, mount, criteria: () => ({ scope, status, held }), reset: () => { scope = 'all'; status = 'active'; held = 'all'; } };
};
