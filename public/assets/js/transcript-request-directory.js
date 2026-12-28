/* Private, bounded office pages. Read recovery never repeats a business command. */
window.createTranscriptRequestDirectory = function (ui) {
    'use strict';
    const { node, request, table, badge, labels: l, host, count, search, active, open } = ui;
    const identifier = value => typeof value === 'string' && /^[0-9A-HJKMNP-TV-Z]{26}$/.test(value);
    let privacy = null;
    let turn = 0, view = 0, accepted = null, failed = null, pending = false, selected = null, dead = false;
    const live = token => !dead && active() && token === turn;
    function button(key, run) {
        const version = view;
        return node('button', { type: 'button', class: 'btn btn-outline-primary',
            onclick: () => { if (version === view && !dead && active() && !pending) void run(); } }, l[key]);
    }
    function clear() {
        privacy?.clear(); privacy = null;
        turn++; view++; accepted = null; failed = null; pending = false; selected = null;
        host.replaceChildren(); count.textContent = '';
    }
    function denied() {
        clear(); dead = true; search.value = '';
        document.getElementById('directory-tools').replaceChildren();
        document.getElementById('directory-search-form').hidden = true;
        const notice = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' }, l.queue_denied);
        host.replaceChildren(notice); notice.focus();
        ui.deny?.();
    }
    function verified(data, instruction) {
        if (!data || data.scope !== instruction.scope || data.status !== instruction.status
            || (data.held ?? 'all') !== instruction.held || !['boolean', 'undefined'].includes(typeof data.hold_rules)
            || data.search !== instruction.search || data.after !== (instruction.after || null)
            || !Array.isArray(data.items) || data.items.length > 20
            || !(data.next_after === null || identifier(data.next_after))) throw { status: 403 };
        let previous = instruction.after || null;
        for (const row of data.items) {
            if (!row || typeof row !== 'object' || Array.isArray(row)) throw { status: 403 };
            if (!identifier(row.id) || !identifier(row.student_id) || (previous && row.id >= previous)
                || !['pending', 'ready', 'fulfilled', 'cancelled'].includes(row.status)
                || !['pickup', 'mail', 'electronic'].includes(row.delivery)
                || !(Number.isSafeInteger(row.version) && row.version >= 0
                    || typeof row.version === 'string' && /^(0|[1-9][0-9]*)$/.test(row.version)
                        && Number.isSafeInteger(Number(row.version)))
                || typeof row.requested_at !== 'string' || typeof row.assignee_name !== 'string'
                || !Array.isArray(row.on_hold ?? []) || (row.on_hold ?? []).some(rule => !['hold', 'balance'].includes(rule))
                || row.on_hold?.length && !['pending', 'ready'].includes(row.status)
                || instruction.held === 'held' && !row.on_hold?.length
                || instruction.status === 'active' && !['pending', 'ready'].includes(row.status)
                || instruction.status === 'finished' && !['fulfilled', 'cancelled'].includes(row.status)
                || !['active', 'finished', 'all'].includes(instruction.status) && row.status !== instruction.status) {
                throw { status: 403 };
            }
            previous = row.id;
        }
        if (data.next_after !== null && (data.items.length !== 20 || data.next_after !== previous)) throw { status: 403 };
        return data;
    }
    function render(message = '', alert = false) {
        privacy?.clear(); privacy = null;
        const version = ++view;
        host.replaceChildren();
        const notice = node('p', { role: alert ? 'alert' : 'status', tabindex: '-1', class: 'form-text' }, message);
        host.append(notice);
        if (accepted) {
            const rows = accepted.data.items;
            const criteria = accepted.instruction;
            host.append(node('p', { class: 'form-text text-break' }, l.queue_filters
                .replace('{scope}', l[criteria.scope]).replace('{status}', l[criteria.status])
                .replace('{search}', criteria.search || l.queue_no_search)
                + (criteria.held === 'held' ? ` · ${l.held_only}` : '')));
            if (rows.length && !pending) {
                privacy = window.createStudentPrivacyChecks(ui, host,
                    () => version === view && !dead && active() && !pending);
                if (privacy) host.append(privacy.panel);
            }
            if (rows.length) host.append(node('div', { class: 'table-responsive', tabindex: '0', role: 'region',
                'aria-label': l.queue_table }, table([l.queue_request, l.queue_delivery, l.status, l.queue_requested, l.assigned, l.queue_actions],
                rows.map(row => {
                    const label = l.queue_open.replace('{reference}', row.id.slice(-6));
                    const launch = () => { if (version === view && !dead && active() && !pending) {
                        privacy?.clear();
                        selected = row.id; ui.run(() => open(row));
                    } };
                    return [node('button', { type: 'button', class: 'record-link', 'data-transcript-request': row.id,
                        onclick: launch }, `…${row.id.slice(-8)}`), l['delivery_' + row.delivery],
                    node('div', { class: 'd-flex flex-wrap gap-1' }, badge(l[row.status === 'fulfilled' ? 'delivered' : row.status]),
                        ...(row.on_hold ?? []).map(rule => node('span', { class: 'badge text-bg-warning' }, l['on_hold_' + rule]))),
                    row.requested_at, row.assignee_name,
                    node('div', { class: 'd-flex flex-wrap align-items-center gap-2' },
                        node('button', { type: 'button', class: 'icon-button', 'aria-label': label, onclick: launch },
                            node('i', { class: 'bi bi-arrow-up-right', 'aria-hidden': 'true' })),
                        ...(privacy ? [privacy.button(row.student_id,
                            l.queue_privacy.replace('{reference}', row.id.slice(-8)))] : []))];
                }), l.queue_table)));
            else host.append(node('p', {}, l.queue_empty));
            count.textContent = l.queue_count.replace('{count}', rows.length).replace('{page}', accepted.instruction.stack.length + 1);
        } else count.textContent = '';
        const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
        if (failed) actions.append(button('queue_retry', () => read(failed)));
        if (accepted) {
            const i = accepted.instruction;
            actions.append(button('queue_refresh', refresh));
            if (i.stack.length) actions.append(button('queue_previous', () => read({ ...i, after: i.stack.at(-1), stack: i.stack.slice(0, -1) })));
            if (accepted.data.next_after && i.stack.length < 49) actions.append(button('queue_next', () =>
                read({ ...i, after: accepted.data.next_after, stack: [...i.stack, i.after] })));
            if (accepted.data.next_after && i.stack.length === 49) host.append(node('p', {}, l.queue_limit));
            actions.append(button('queue_first', () => read({ ...i, after: '', stack: [] })));
        }
        host.append(actions);
        host.setAttribute('aria-busy', String(pending));
        host.querySelectorAll('button').forEach(control => { control.disabled = pending; });
        if (alert) notice.focus();
    }
    async function read(instruction, returning = false) {
        if (dead || !active()) return;
        const token = ++turn;
        pending = true; failed = null;
        // Retain accepted positions on a continuation failure, clear them for new discovery.
        render(l.queue_loading);
        try {
            const data = await request(`/sis/transcript-worklist/?${new URLSearchParams({
                scope: instruction.scope, status: instruction.status, held: instruction.held, search: instruction.search,
                after: instruction.after,
            })}`);
            if (!live(token)) return;
            verified(data, instruction);
            accepted = { instruction, data }; pending = false;
            const missing = returning && selected && !data.items.some(row => row.id === selected);
            render(missing ? l.queue_moved : '');
            if (returning && !document.getElementById('record-drawer').matches('.show, .showing, .hiding')) {
                const focus = host.querySelector(`[data-transcript-request="${selected}"]`) || host.querySelector('[role="status"]');
                focus?.focus();
            }
        } catch (error) {
            if (!live(token)) return;
            pending = false;
            if ([401, 403, 404].includes(error.status)) { denied(); return; }
            failed = instruction;
            render(accepted ? l.queue_retained : l.queue_failed, true);
        }
    }
    function discover(query, criteria) {
        if (dead) return;
        if ([...query].length > 80 || /[\u0000-\u001f\u007f]/u.test(query)) {
            search.setAttribute('aria-invalid', 'true'); search.setAttribute('aria-describedby', 'transcript-search-error');
            let error = document.getElementById('transcript-search-error');
            if (!error) { error = node('p', { id: 'transcript-search-error', role: 'alert', class: 'form-text' }); search.after(error); }
            error.textContent = l.queue_search_error; search.focus(); return;
        }
        search.removeAttribute('aria-invalid'); search.removeAttribute('aria-describedby');
        document.getElementById('transcript-search-error')?.remove();
        accepted = null; selected = null;
        return read({ ...criteria, search: query.replace(/^ +| +$/g, ''), after: '', stack: [] });
    }
    function refresh() {
        if (accepted) return read(accepted.instruction, true);
        if (failed) return read(failed);
    }
    window.addEventListener('etsis:workspace-navigation', () => {
        if (active() && dead) dead = false;
        if (!active()) { clear(); dead = false; document.getElementById('transcript-search-error')?.remove();
            search.removeAttribute('aria-invalid'); search.removeAttribute('aria-describedby'); }
    });
    window.addEventListener('pagehide', () => { clear(); dead = true; });
    return { discover, refresh, deny: denied };
};
