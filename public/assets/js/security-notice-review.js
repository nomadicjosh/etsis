/* Operator review of account security notices whose delivery was uncertain. Reasons and proofs stay in page memory. */
(() => {
    'use strict';
    const ULID = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/;
    window.createSecurityNoticeReview = function (options) {
        const { node, request, root, labels: l, can, campusTime } = options;
        if (!root) return { load: async () => {}, leave() {} };
        const status = root.querySelector('#security-notice-status');
        const content = root.querySelector('#security-notice-content');
        let generation = 0, active = false, cursor = null, page = null, task = null;
        const permitted = () => can('admin:security-notices:review');
        const current = version => active && version === generation && root.isConnected;
        const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.split('{' + key + '}').join(String(value)), text);

        function announce(message, focus = false) {
            status.textContent = message;
            if (focus && !root.hidden) status.focus();
        }
        function denied() { task = null; content.replaceChildren(); announce(l.denied, true); }
        function when(at) {
            if (!at) return l.not_recorded;
            if (campusTime && typeof campusTime.recordText === 'function') return campusTime.recordText(at);
            return new Date(at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZoneName: 'long' });
        }
        const iso = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(value);
        function validNotice(n) {
            return n && typeof n.id === 'string' && ULID.test(n.id) && Number.isInteger(n.version) && n.version > 0
                && typeof n.kind === 'string' && iso(n.staged_at) && (n.uncertain_since === null || iso(n.uncertain_since))
                && Number.isInteger(n.resends) && Number.isInteger(n.resends_left) && typeof n.readable === 'boolean'
                && (n.owner === null || typeof n.owner === 'string') && (n.recipient === null || typeof n.recipient === 'string')
                && typeof n.address === 'string' && iso(n.expires_at);
        }
        function validPage(data) {
            return data && Array.isArray(data.notices) && data.notices.length <= 25 && data.notices.every(validNotice)
                && (data.next === null || (typeof data.next === 'string' && data.next.length <= 40))
                && Number.isInteger(data.max_resends) && Number.isInteger(data.retention_days);
        }
        const name = n => n.owner ?? l.unnamed;
        const kind = n => l.kinds[n.kind] ?? l.kinds.unknown;

        function details(n, maximum) {
            const rows = [
                [l.owner, name(n)],
                [l.recipient, n.readable ? n.recipient : l.unreadable],
                [l.staged, when(n.staged_at)],
                [l.uncertain_since, when(n.uncertain_since)],
                [l.reason_label, l.reasons[n.reason] ?? l.reasons.unknown],
                [l.expires, when(n.expires_at)],
            ];
            const list = node('dl', { class: 'row mb-2' });
            for (const [term, value] of rows) {
                list.append(node('dt', { class: 'col-sm-4' }, term), node('dd', { class: 'col-sm-8 text-break' }, value));
            }
            const notes = [node('p', { class: 'mb-1' }, fill(l.resends, { count: n.resends, maximum }))];
            const address = l.addresses[n.address];
            if (n.readable && address) notes.push(node('p', { class: n.address === 'changed' ? 'mb-1 fw-semibold' : 'mb-1' }, address));
            return [list, ...notes];
        }

        function render(data, version, message = '') {
            page = data; task = null;
            const parts = [
                node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                    node('button', { type: 'button', class: 'btn btn-outline-primary', onclick: () => load(cursor) }, l.refresh)),
                node('p', {}, fill(l.intro, { days: data.retention_days })),
            ];
            if (data.notices.length === 0) {
                parts.push(node('p', { id: 'security-notice-empty', class: 'surface p-3' }, l.empty));
            } else {
                parts.push(node('p', { class: 'text-body-secondary' }, fill(l.count, { count: data.notices.length })));
                const list = node('ul', { class: 'list-unstyled d-grid gap-3', id: 'security-notice-list' });
                for (const n of data.notices) list.append(card(n, data.max_resends, version));
                parts.push(list);
            }
            const pager = node('div', { class: 'd-flex flex-wrap gap-2 mt-3' });
            if (cursor !== null) pager.append(node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => load(null) }, l.first));
            if (data.next !== null) pager.append(node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => load(data.next) }, l.next));
            if (pager.childNodes.length) parts.push(pager);
            content.replaceChildren(...parts);
            if (message) announce(message, true);
        }

        function card(n, maximum, version) {
            const headingId = 'security-notice-' + n.id;
            const item = node('li', { class: 'surface p-3', 'aria-labelledby': headingId, 'data-notice': n.id });
            const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
            const resendable = n.readable && n.resends_left > 0;
            if (resendable) {
                actions.append(node('button', { type: 'button', class: 'btn btn-outline-primary', 'aria-label': fill(l.resend_for, { name: name(n) }),
                    onclick: event => open(n, 'resend', item, event.currentTarget, maximum, version) }, l.resend));
            }
            actions.append(node('button', { type: 'button', class: 'btn btn-outline-danger', 'aria-label': fill(l.dismiss_for, { name: name(n) }),
                onclick: event => open(n, 'dismiss', item, event.currentTarget, maximum, version) }, l.dismiss));
            item.append(node('h2', { id: headingId, class: 'h5 text-break' }, kind(n)), ...details(n, maximum));
            if (n.readable && n.resends_left === 0) item.append(node('p', { class: 'mb-2' }, fill(l.capped, { maximum })));
            item.append(actions);
            return item;
        }

        function open(n, action, item, trigger, maximum, version) {
            if (task && task.locked) return;
            closeTask();
            const panelId = 'security-notice-task';
            const heading = node('h3', { class: 'h6', tabindex: '-1', id: 'security-notice-task-heading' },
                action === 'resend' ? l.resend_heading : l.dismiss_heading);
            const warnings = [node('p', { class: 'mb-2' }, action === 'resend' ? l.resend_warning : l.dismiss_warning)];
            if (action === 'resend' && n.resends_left === 1) warnings.push(node('p', { class: 'mb-2' }, l.last_resend));
            const reason = node('textarea', { id: 'security-notice-reason', class: 'form-control', rows: '3', maxlength: '500',
                required: true, 'aria-describedby': 'security-notice-reason-help' });
            const error = node('p', { id: 'security-notice-reason-error', class: 'invalid-feedback d-block', hidden: true });
            const reviewButton = node('button', { type: 'submit', class: 'btn btn-primary' }, l.review);
            const cancel = node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => { if (!task?.locked) { closeTask(); trigger.focus(); } } }, l.cancel);
            const fieldset = node('fieldset', {},
                node('label', { class: 'form-label', for: 'security-notice-reason' }, l.reason),
                reason,
                node('p', { id: 'security-notice-reason-help', class: 'form-text' }, l.reason_help),
                error,
                node('div', { class: 'd-flex flex-wrap gap-2' }, reviewButton, cancel));
            const form = node('form', { novalidate: true }, fieldset);
            const outcome = node('div', { id: 'security-notice-outcome' });
            const panel = node('div', { id: panelId, class: 'border-top mt-3 pt-3', role: 'group', 'aria-labelledby': 'security-notice-task-heading' },
                heading, ...warnings, form, outcome);
            item.append(panel);
            task = { panel, trigger, locked: false };
            const mine = task;
            heading.focus();

            function invalid(message) {
                error.textContent = message; error.hidden = false;
                reason.setAttribute('aria-invalid', 'true');
                reason.setAttribute('aria-describedby', 'security-notice-reason-help security-notice-reason-error');
                fieldset.disabled = false;
                reason.focus();
            }
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (task !== mine || mine.locked || !current(version)) return;
                error.hidden = true; reason.removeAttribute('aria-invalid');
                reason.setAttribute('aria-describedby', 'security-notice-reason-help');
                const text = reason.value.replace(/\s+/g, ' ').trim();
                if (text === '' || text.length > 500) { invalid(l.reason_required); return; }
                fieldset.disabled = true; outcome.replaceChildren(); announce(l.reviewing);
                const payload = { version: n.version, action, reason: text };
                try {
                    const reviewed = await request('/sis/ui/security-notices/' + n.id + '/review/', 'POST', payload);
                    if (task !== mine || !current(version)) return;
                    if (!reviewed || reviewed.action !== action || !ULID.test(reviewed.operation_id ?? '')
                        || typeof reviewed.review_token !== 'string' || !validNotice(reviewed.notice) || reviewed.notice.id !== n.id) {
                        throw new Error('Invalid review.');
                    }
                    confirmStep({ ...payload, operation_id: reviewed.operation_id, review_token: reviewed.review_token }, reviewed.notice);
                } catch (failure) {
                    if (task !== mine || !current(version)) return;
                    fieldset.disabled = false;
                    failed(failure, () => invalid(l.invalid));
                }
            });

            function confirmStep(command, reviewed) {
                const confirm = node('button', { type: 'button', class: action === 'resend' ? 'btn btn-primary' : 'btn btn-danger' },
                    action === 'resend' ? l.confirm_resend : l.confirm_dismiss);
                const back = node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => { if (!mine.locked) { closeTask(); trigger.focus(); } } }, l.cancel);
                const summary = node('div', { class: 'surface p-2 mb-2' }, ...details(reviewed, maximum));
                outcome.replaceChildren(node('p', { class: 'mb-2' }, l.reviewed), summary,
                    node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, back));
                announce(l.reviewed);
                confirm.focus();
                async function send() {
                    mine.locked = true; confirm.disabled = true; back.disabled = true;
                    try {
                        const result = await request('/sis/ui/security-notices/' + n.id + '/confirm/', 'POST', command);
                        if (task !== mine || !current(version)) return;
                        if (!result || result.operation_id !== command.operation_id || result.notice_id !== n.id || result.action !== action) {
                            throw new Error('Invalid confirmation.');
                        }
                        mine.locked = false;
                        const message = (action === 'resend' ? l.resent : l.dismissed) + ' ' + fill(l.reference, { reference: result.operation_id });
                        await load(cursor, message);
                    } catch (failure) {
                        if (task !== mine || !current(version)) return;
                        if (!failure.status || failure.status >= 500 || failure.message === 'Invalid confirmation.') {
                            // The decision may have been saved: only the identical request may be sent again.
                            const retry = node('button', { type: 'button', class: 'btn btn-primary', onclick: () => { retry.remove(); send(); } }, l.retry);
                            outcome.append(retry);
                            announce(l.uncertain, true);
                            return;
                        }
                        mine.locked = false;
                        failed(failure, () => { announce(l.invalid, true); back.disabled = false; });
                    }
                }
                confirm.addEventListener('click', send);
            }
        }

        async function failed(failure, otherwise) {
            if ([401, 403].includes(failure.status)) { denied(); return; }
            if (failure.status === 409) { await load(cursor, l.stale); return; }
            if (failure.status === 404) { await load(cursor, l.gone); return; }
            if ([400, 422].includes(failure.status)) { otherwise(); return; }
            announce(l.failed, true);
        }

        function closeTask() {
            if (task) task.panel.remove();
            task = null;
        }

        async function load(after = null, message = '') {
            if (task && task.locked) return;
            active = true; const version = ++generation;
            task = null;
            content.replaceChildren(); announce(l.loading);
            if (!permitted()) { denied(); return; }
            try {
                const path = '/sis/ui/security-notices/' + (after ? '?after=' + encodeURIComponent(after) : '');
                const data = await request(path);
                if (!current(version)) return;
                if (!validPage(data)) throw new Error('Invalid notices response.');
                cursor = after;
                render(data, version, message);
                if (!message) announce('');
            } catch (failure) {
                if (!current(version)) return;
                if ([401, 403].includes(failure.status)) denied();
                else if (after !== null && [400, 422].includes(failure.status)) { cursor = null; await load(null); }
                else announce(l.failed, true);
            }
        }
        return {
            load: () => load(null),
            leave() { active = false; ++generation; task = null; page = null; cursor = null; content.replaceChildren(); announce(''); },
        };
    };
})();
