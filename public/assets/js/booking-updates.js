/* Current requester inbox. Capture read queries and reconcile only the displayed acknowledgement. */
'use strict';
window.mountBookingUpdates = function ({ node, request, task, active, labels: L }, root) {
    const endpoint = '/portal/api/booking-updates/';
    const scope = node('div', { class: 'd-flex flex-wrap align-items-center gap-3 mb-4' });
    const include = node('input', { type: 'checkbox', id: 'booking-updates-show-read', class: 'form-check-input' });
    const count = node('p', { role: 'status', class: 'campus-muted' });
    const feedback = node('p', { role: 'status', tabindex: '-1', class: 'campus-muted' });
    const recovery = node('div', { class: 'd-flex flex-wrap gap-2 mb-2' });
    const list = node('section', { 'aria-label': L.list });
    const detail = node('section', { hidden: true, 'aria-label': L.details });
    const enabled = () => root.isConnected && active();
    let generation = 0;
    let accepted = null;
    const key = id => typeof id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(id);
    const utc = at => typeof at === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(at);
    const whole = n => Number.isSafeInteger(n) && n >= 0;
    const validSummary = item => key(item?.id) && whole(item.version) && utc(item.updated_at)
        && ['approved','cancelled','meeting_cancelled','rescheduled'].includes(item.kind)
        && ['title','label','status','updated_local'].every(field => typeof item[field] === 'string')
        && typeof item.unread === 'boolean';
    const validPacket = p => typeof p?.location === 'string' && typeof p.timezone === 'string'
        && ['requested','approved','cancelled'].includes(p.status) && (p.room_code === null || typeof p.room_code === 'string')
        && Array.isArray(p.meetings) && p.meetings.length >= 1 && p.meetings.length <= 366
        && p.meetings.every(m => typeof m?.local_start === 'string' && typeof m.local_end === 'string'
            && typeof m.cancelled === 'boolean');
    const current = turn => enabled() && turn === generation;
    function button(label, run, primary = false) {
        const control = node('button', { type: 'button', class: `btn ${primary ? 'campus-button' : 'campus-button-outline'}` }, label);
        control.addEventListener('click', () => {
            if (enabled() && root.contains(control) && !control.closest('[hidden]') && !control.disabled) return task(run, control);
        });
        return control;
    }
    function say(message, focus = false, error = false) {
        feedback.setAttribute('role', error ? 'alert' : 'status');
        feedback.textContent = message;
        if (focus) feedback.focus();
    }
    function denied() {
        generation++;
        accepted = null;
        list.replaceChildren();
        detail.replaceChildren();
        recovery.replaceChildren();
        scope.hidden = true;
        count.textContent = '';
        say(L.denied, true, true);
    }
    const lost = error => [401,403,404].includes(error.status);
    const showCount = (n, zone) => {
        count.textContent = L.unread_count.replace('%count%', String(n)) + ' · ' + zone;
    };
    function pageValid(r, q) {
        if (!Array.isArray(r?.items) || r.items.length > 20 || !r.items.every(validSummary)
            || !whole(r.unread_count) || typeof r.timezone !== 'string' || !r.query
            || Object.keys(q).some(field => q[field] !== r.query[field])
            || (q.unread_only && r.items.some(row => !row.unread))
            || new Set(r.items.map(row => row.id)).size !== r.items.length) return false;
        let prior = q.after_at === null ? null : { at: q.after_at, id: q.after_id };
        for (const row of r.items) {
            if (prior && (row.updated_at > prior.at || row.updated_at === prior.at && row.id >= prior.id)) return false;
            prior = { at: row.updated_at, id: row.id };
        }
        return r.next === null || r.items.length === 20 && prior?.at === r.next?.at && prior.id === r.next.id;
    }
    function query(cursor, unreadOnly) {
        return { unread_only: unreadOnly, after_at: cursor?.at ?? null, after_id: cursor?.id ?? null };
    }
    function discover() { return readPage(query(null, !include.checked), [], { focus: true }); }
    scope.append(node('div', { class: 'form-check' }, include,
        node('label', { for: include.id, class: 'form-check-label' }, L.include)), button(L.refresh, discover));
    include.addEventListener('change', () => { if (enabled() && !scope.hidden) void task(discover); });
    root.append(node('p', { class: 'campus-muted' }, L.intro), scope, count, feedback, recovery, list, detail);

    async function readPage(q, trail, { focus = false, returnTo = null } = {}) {
        const turn = ++generation;
        const returning = !detail.hidden;
        detail.hidden = true;
        detail.replaceChildren();
        scope.hidden = list.hidden = false;
        recovery.replaceChildren();
        if (returning) {
            accepted = null;
            list.replaceChildren();
            count.textContent = '';
        }
        say(L.loading_page);
        try {
            const packet = await request(endpoint + 'page/', 'POST', q);
            if (!current(turn)) return;
            if (!pageValid(packet, q)) { denied(); return; }
            accepted = { q, trail };
            include.checked = !q.unread_only;
            showCount(packet.unread_count, packet.timezone);
            const selected = renderPage(packet, q, trail, returnTo);
            say(returnTo && !selected ? L.not_in_page : L.page_ready, focus && !selected);
            if (selected) selected.focus();
        } catch (error) {
            if (!current(turn)) return;
            if (lost(error)) { denied(); return; }
            if (accepted) include.checked = !accepted.q.unread_only;
            const retry = button(L.retry_page, () => readPage(q, trail, { focus: true, returnTo }));
            recovery.replaceChildren(retry);
            say(accepted ? L.page_failed_retained : L.page_failed, true, true);
        }
    }
    function renderPage(packet, q, trail, returnTo) {
        let selected = null;
        const open = item => openDetail(item.id, item.version, { q, trail });
        const elements = packet.items.map(item => {
            const view = button(L.open, () => {
                if (accepted?.q === q && !list.hidden) return open(item);
            });
            const headingId = 'booking-update-' + item.id;
            view.id = headingId + '-action';
            view.setAttribute('aria-labelledby', view.id + ' ' + headingId);
            if (item.id === returnTo) selected = view;
            return node('article', { class: 'campus-surface text-break' },
                node('h2', { class: 'h5' }, item.label), node('h3', { id: headingId, class: 'h6 private-text' }, item.title),
                node('p', { class: 'campus-muted' }, item.updated_local + ' · ' + (item.unread ? L.unread : L.read)), view);
        });
        if (!elements.length) elements.push(node('p', {}, q.unread_only ? L.empty_unread : L.empty));
        const nav = node('nav', { class: 'd-flex flex-wrap gap-2 mt-4', 'aria-label': L.pages });
        if (trail.length) nav.append(button(L.previous, () => readPage(trail.at(-1), trail.slice(0,-1), { focus: true })));
        if (packet.next && trail.length < 49) {
            nav.append(button(L.next, () => readPage(query(packet.next, q.unread_only), [...trail,q], { focus: true })));
        } else if (packet.next) nav.append(node('p', {}, L.bound));
        list.replaceChildren(...elements, nav);
        return selected;
    }

    function meetings(packet, title) {
        const holder = node('section', { class: 'campus-surface text-break' }, node('h3', { class: 'h5' }, title),
            node('p', {}, packet.location + (packet.room_code ? ' · ' + packet.room_code : '')),
            node('p', { class: 'campus-muted' }, packet.timezone + ' · ' + L[packet.status]));
        const dates = node('ul', { tabindex: '-1' });
        const pagination = node('div', { class: 'd-flex flex-wrap gap-2' });
        function draw(page, focus = false) {
            dates.replaceChildren(...packet.meetings.slice(page * 20, (page + 1) * 20).map(m =>
                node('li', {}, m.local_start + ' – ' + m.local_end + (m.cancelled ? ' · ' + L.cancelled : ''))));
            pagination.replaceChildren();
            if (page > 0) pagination.append(button(L.previous_dates, () => draw(page - 1, true)));
            if ((page + 1) * 20 < packet.meetings.length) pagination.append(button(L.more_dates, () => draw(page + 1, true)));
            if (focus) dates.focus();
        }
        draw(0);
        holder.append(dates, pagination);
        return holder;
    }
    async function openDetail(id, version, position, acknowledgement = null) {
        const turn = ++generation;
        scope.hidden = list.hidden = true;
        detail.hidden = false;
        count.textContent = '';
        recovery.replaceChildren();
        const back = button(L.back, () => readPage(position.q, position.trail, { focus: true, returnTo: id }));
        detail.replaceChildren(back);
        say(L.loading_detail, true);
        try {
            const data = await request(endpoint + id + '/');
            if (!current(turn)) return;
            if (!validSummary(data) || data.id !== id || data.version < version || !whole(data.unread_count)
                || !validPacket(data.booking)
                || (data.kind === 'rescheduled' ? !validPacket(data.replacement) : data.replacement !== null)) {
                denied(); return;
            }
            showCount(data.unread_count, data.booking.timezone);
            const heading = node('h2', { tabindex: '-1', class: 'h4' }, data.label);
            detail.append(heading, node('h3', { class: 'h5 private-text text-break' }, data.title),
                node('p', { class: 'campus-muted' }, data.updated_local + ' · ' + (data.unread ? L.unread : L.read)),
                meetings(data.booking, data.replacement ? L.original : L.meetings));
            if (data.replacement) detail.append(meetings(data.replacement, L.replacement));
            const refresh = button(L.refresh_detail, () => openDetail(id, data.version, position));
            if (data.unread) detail.append(button(L.mark, () => acknowledge(data, position, turn), true));
            detail.append(refresh);
            if (acknowledgement) {
                const message = data.version > acknowledgement.version ? L.newer
                    : !data.unread ? L.marked : L.still_unread;
                say(message, true);
            } else { say(''); heading.focus(); }
        } catch (error) {
            if (!current(turn)) return;
            if (lost(error)) { denied(); return; }
            recovery.replaceChildren(button(L.retry_detail, () => openDetail(id, version, position, acknowledgement)));
            say(acknowledgement ? L.check_failed : L.detail_failed, true, true);
        }
    }
    async function acknowledge(data, position, view) {
        if (!current(view)) return;
        const turn = ++generation;
        detail.replaceChildren(button(L.back, () => readPage(position.q, position.trail, { focus: true, returnTo: data.id })));
        count.textContent = '';
        say(L.acknowledging, true);
        try {
            const receipt = await request(endpoint + data.id + '/read/', 'POST', { version: data.version });
            if (!current(turn)) return;
            if (receipt?.status !== 'read' || receipt.id !== data.id || receipt.version !== data.version) {
                throw new Error();
            }
            await openDetail(data.id, data.version, position, data);
        } catch (error) {
            if (!current(turn)) return;
            if (lost(error)) { denied(); return; }
            recovery.replaceChildren(button(L.refresh_detail, () => openDetail(data.id, data.version, position, data)));
            say(error.status === 409 ? L.newer_required : L.unknown, true, true);
        }
    }
    return readPage(query(null, true), []);
};
