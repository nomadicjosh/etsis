/* Advising record retention: period, review queue and legal holds. Reasons and proofs stay in page memory. */
(() => {
    'use strict';
    const ULID = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/;
    const DAY = /^\d{4}-\d{2}-\d{2}$/;
    const ISO = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/;
    window.createAdvisingRetention = function (options) {
        const { node, request, root, labels: l, campusTime } = options;
        if (!root) return { load: async () => {}, leave() {} };
        const status = root.querySelector('#advising-retention-status');
        const content = root.querySelector('#advising-retention-content');
        let generation = 0, active = false, cursor = null, page = null, task = null;
        const current = version => active && version === generation && root.isConnected;
        const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.split('{' + key + '}').join(String(value)), text);
        const clean = text => text.replace(/\s+/g, ' ').trim();

        function announce(message, focus = false) {
            status.textContent = message;
            if (focus && !root.hidden) status.focus();
        }
        function denied() { task = null; page = null; content.replaceChildren(); announce(l.denied, true); }
        function when(at) {
            if (!at) return l.not_recorded;
            if (campusTime && typeof campusTime.recordText === 'function') return campusTime.recordText(at);
            return new Date(at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZoneName: 'long' });
        }
        const day = value => value ? new Date(value + 'T12:00:00Z').toLocaleDateString(undefined, { dateStyle: 'long', timeZone: 'UTC' }) : l.not_recorded;
        const count = value => Number.isInteger(value) && value >= 0;
        function validItem(i) {
            return i && ULID.test(i.id ?? '') && Number.isInteger(i.version) && i.version > 0 && ULID.test(i.student_id ?? '')
                && (i.name === null || typeof i.name === 'string') && (i.institutional_id === null || typeof i.institutional_id === 'string')
                && (i.last_enrolled_on === null || DAY.test(i.last_enrolled_on)) && DAY.test(i.latest_record_on ?? '')
                && DAY.test(i.earliest_on ?? '') && DAY.test(i.eligible_on ?? '') && count(i.checkins) && count(i.appointments) && count(i.updates);
        }
        function validHold(h) {
            return h && ULID.test(h.id ?? '') && Number.isInteger(h.version) && (h.name === null || typeof h.name === 'string')
                && (h.institutional_id === null || typeof h.institutional_id === 'string') && ISO.test(h.placed_at ?? '');
        }
        function validPage(d) {
            return d && d.policy && Number.isInteger(d.policy.years) && Number.isInteger(d.policy.version)
                && (d.policy.updated_at === null || ISO.test(d.policy.updated_at))
                && typeof d.can_decide === 'boolean' && typeof d.can_hold === 'boolean'
                && Array.isArray(d.queue) && d.queue.length <= 25 && d.queue.every(validItem)
                && (d.next === null || (typeof d.next === 'string' && d.next.length <= 40))
                && Array.isArray(d.holds) && d.holds.length <= 100 && d.holds.every(validHold) && typeof d.more_holds === 'boolean'
                && Number.isInteger(d.max_keep_years) && ULID.test(d.new_operation ?? '');
        }
        const name = i => i.name ?? l.unnamed;

        function field(id, label, control, help = null) {
            const error = node('p', { id: id + '-error', class: 'invalid-feedback d-block', hidden: true });
            control.id = id;
            if (help) control.setAttribute('aria-describedby', id + '-help');
            const wrap = node('div', { class: 'mb-3' }, node('label', { class: 'form-label', for: id }, label), control);
            if (help) wrap.append(node('p', { id: id + '-help', class: 'form-text' }, help));
            wrap.append(error);
            return {
                wrap, control,
                invalid(message) {
                    error.textContent = message; error.hidden = false;
                    control.setAttribute('aria-invalid', 'true');
                    control.setAttribute('aria-describedby', [help ? id + '-help' : '', id + '-error'].filter(Boolean).join(' '));
                    control.focus();
                },
                reset() {
                    error.hidden = true; control.removeAttribute('aria-invalid');
                    if (help) control.setAttribute('aria-describedby', id + '-help'); else control.removeAttribute('aria-describedby');
                },
            };
        }

        function details(i) {
            const rows = [
                [l.institutional_id, i.institutional_id ?? l.no_id],
                [l.last_enrolled, i.last_enrolled_on ? day(i.last_enrolled_on) : l.never_enrolled],
                [l.latest_record, day(i.latest_record_on)],
                [l.earliest_record, day(i.earliest_on)],
                [l.eligible, day(i.eligible_on)],
            ];
            const list = node('dl', { class: 'row mb-2' });
            for (const [term, value] of rows) list.append(node('dt', { class: 'col-sm-4' }, term), node('dd', { class: 'col-sm-8 text-break' }, value));
            return [list, node('p', { class: 'mb-2' }, fill(l.counts, { checkins: i.checkins, appointments: i.appointments, updates: i.updates }))];
        }

        function render(data, version, message = '') {
            page = data; task = null;
            const parts = [
                node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                    node('button', { type: 'button', class: 'btn btn-outline-primary', onclick: () => load(cursor) }, l.refresh)),
                node('p', {}, l.intro),
                policySection(data, version),
            ];
            if (data.can_decide) parts.push(queueSection(data, version));
            parts.push(holdSection(data, version));
            content.replaceChildren(...parts);
            if (message) announce(message, true);
        }

        function policySection(data, version) {
            const section = node('section', { class: 'surface p-3 mb-4', 'aria-labelledby': 'advising-retention-policy-heading' },
                node('h2', { id: 'advising-retention-policy-heading', class: 'h5' }, l.policy_heading),
                node('p', { class: 'mb-2' }, fill(l.policy_current, { years: data.policy.years })));
            if (data.policy.updated_at) section.append(node('p', { class: 'text-body-secondary' }, fill(l.policy_updated, { when: when(data.policy.updated_at) })));
            if (!data.can_decide) return section;
            const years = field('advising-retention-years', l.years,
                node('input', { type: 'number', class: 'form-control', min: '1', max: '50', step: '1', required: true, value: String(data.policy.years), inputmode: 'numeric' }), l.years_help);
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.save_policy);
            const set = node('fieldset', {}, years.wrap, save);
            const form = node('form', { novalidate: true }, set);
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!current(version) || task?.locked) return;
                years.reset();
                const value = Number(years.control.value);
                if (!Number.isInteger(value) || value < 1 || value > 50) { years.invalid(l.years_invalid); return; }
                set.disabled = true;
                try {
                    const result = await request('/sis/ui/advising-retention/policy/', 'POST', { years: value, version: data.policy.version });
                    if (!current(version)) return;
                    if (!validPage(result)) throw new Error('Invalid response.');
                    cursor = null; render(result, version, l.policy_saved);
                } catch (failure) {
                    if (!current(version)) return;
                    set.disabled = false;
                    failed(failure, () => years.invalid(l.years_invalid));
                }
            });
            section.append(form);
            return section;
        }

        function queueSection(data, version) {
            const section = node('section', { class: 'mb-4', 'aria-labelledby': 'advising-retention-queue-heading' },
                node('h2', { id: 'advising-retention-queue-heading', class: 'h5' }, l.queue_heading));
            if (data.queue.length === 0) {
                section.append(node('p', { id: 'advising-retention-empty', class: 'surface p-3' }, l.empty));
            } else {
                section.append(node('p', { class: 'text-body-secondary' }, fill(l.count, { count: data.queue.length })));
                const list = node('ul', { class: 'list-unstyled d-grid gap-3', id: 'advising-retention-list' });
                for (const item of data.queue) list.append(card(item, data, version));
                section.append(list);
            }
            const pager = node('div', { class: 'd-flex flex-wrap gap-2 mt-3' });
            if (cursor !== null) pager.append(node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => load(null) }, l.first));
            if (data.next !== null) pager.append(node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => load(data.next) }, l.next));
            if (pager.childNodes.length) section.append(pager);
            return section;
        }

        function card(item, data, version) {
            const headingId = 'advising-retention-' + item.id;
            const li = node('li', { class: 'surface p-3', 'aria-labelledby': headingId, 'data-queue': item.id });
            const actions = node('div', { class: 'd-flex flex-wrap gap-2' },
                node('button', { type: 'button', class: 'btn btn-outline-danger', 'aria-label': fill(l.dispose_for, { name: name(item) }),
                    onclick: event => open(item, 'dispose', li, event.currentTarget, data, version) }, l.dispose),
                node('button', { type: 'button', class: 'btn btn-outline-primary', 'aria-label': fill(l.keep_for, { name: name(item) }),
                    onclick: event => open(item, 'keep', li, event.currentTarget, data, version) }, l.keep));
            li.append(node('h3', { id: headingId, class: 'h6 text-break' }, name(item)), ...details(item), actions);
            return li;
        }

        function closeTask() { if (task) task.panel.remove(); task = null; }
        function begin(container, headingText, trigger, extra = []) {
            if (task && task.locked) return null;
            closeTask();
            const heading = node('h3', { class: 'h6', tabindex: '-1', id: 'advising-retention-task-heading' }, headingText);
            const outcome = node('div', { id: 'advising-retention-outcome' });
            const panel = node('div', { id: 'advising-retention-task', class: 'border-top mt-3 pt-3', role: 'group', 'aria-labelledby': 'advising-retention-task-heading' }, heading, ...extra);
            container.append(panel);
            task = { panel, trigger, outcome, locked: false };
            heading.focus();
            return task;
        }
        function cancelButton(mine) {
            return node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => { if (!mine.locked) { closeTask(); mine.trigger.focus(); } } }, l.cancel);
        }

        function open(item, action, li, trigger, data, version) {
            const mine = begin(li, action === 'dispose' ? l.dispose_heading : l.keep_heading, trigger,
                [node('p', { class: 'mb-2' }, action === 'dispose' ? l.dispose_warning : l.keep_warning)]);
            if (!mine) return;
            const reason = field('advising-retention-reason', l.reason, node('textarea', { class: 'form-control', rows: '3', maxlength: '500', required: true }), l.reason_help);
            const inputs = [];
            let years = null;
            if (action === 'keep') {
                const select = node('select', { class: 'form-select' });
                for (let n = 1; n <= data.max_keep_years; n++) select.append(node('option', { value: String(n) }, fill(l.keep_years_option, { count: n })));
                years = field('advising-retention-keep-years', l.keep_years, select);
                inputs.push(years.wrap);
            }
            const set = node('fieldset', {}, ...inputs, reason.wrap,
                node('div', { class: 'd-flex flex-wrap gap-2' }, node('button', { type: 'submit', class: 'btn btn-primary' }, l.review), cancelButton(mine)));
            const form = node('form', { novalidate: true }, set);
            mine.panel.append(form, mine.outcome);
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (task !== mine || mine.locked || !current(version)) return;
                reason.reset();
                const text = clean(reason.control.value);
                if (text === '' || text.length > 500) { reason.invalid(l.reason_required); return; }
                const payload = { version: item.version, action, reason: text, ...(years ? { keep_years: Number(years.control.value) } : {}) };
                set.disabled = true; mine.outcome.replaceChildren(); announce(l.reviewing);
                try {
                    const reviewed = await request('/sis/ui/advising-retention/' + item.id + '/review/', 'POST', payload);
                    if (task !== mine || !current(version)) return;
                    if (!reviewed || reviewed.action !== action || !ULID.test(reviewed.operation_id ?? '') || typeof reviewed.review_token !== 'string'
                        || !validItem(reviewed.item) || reviewed.item.id !== item.id) throw new Error('Invalid review.');
                    confirmStep(mine, item, action, { ...payload, operation_id: reviewed.operation_id, review_token: reviewed.review_token }, reviewed.item, version);
                } catch (failure) {
                    if (task !== mine || !current(version)) return;
                    set.disabled = false;
                    failed(failure, () => reason.invalid(l.invalid));
                }
            });
        }

        function confirmStep(mine, item, action, command, reviewed, version) {
            const confirm = node('button', { type: 'button', class: action === 'dispose' ? 'btn btn-danger' : 'btn btn-primary' },
                action === 'dispose' ? l.confirm_dispose : l.confirm_keep);
            const back = cancelButton(mine);
            mine.outcome.replaceChildren(node('p', { class: 'mb-2' }, l.reviewed), node('div', { class: 'surface p-2 mb-2' }, ...details(reviewed)),
                node('div', { class: 'd-flex flex-wrap gap-2' }, confirm, back));
            announce(l.reviewed);
            confirm.focus();
            async function send() {
                mine.locked = true; confirm.disabled = true; back.disabled = true;
                try {
                    const result = await request('/sis/ui/advising-retention/' + item.id + '/confirm/', 'POST', command);
                    if (task !== mine || !current(version)) return;
                    if (!result || result.operation_id !== command.operation_id || result.queue_id !== item.id || result.action !== action) throw new Error('Invalid confirmation.');
                    mine.locked = false;
                    await load(cursor, (action === 'dispose' ? l.disposed : l.kept) + ' ' + fill(l.reference, { reference: result.operation_id }));
                } catch (failure) {
                    if (task !== mine || !current(version)) return;
                    if (!failure.status || failure.status >= 500 || failure.message === 'Invalid confirmation.') {
                        // The decision may have been saved: only the identical request may be sent again.
                        const retry = node('button', { type: 'button', class: 'btn btn-primary', onclick: () => { retry.remove(); send(); } }, l.retry);
                        mine.outcome.append(retry);
                        announce(l.uncertain, true);
                        return;
                    }
                    mine.locked = false;
                    failed(failure, () => { announce(l.invalid, true); back.disabled = false; });
                }
            }
            confirm.addEventListener('click', send);
        }

        function holdSection(data, version) {
            const section = node('section', { class: 'mb-4', 'aria-labelledby': 'advising-retention-holds-heading' },
                node('h2', { id: 'advising-retention-holds-heading', class: 'h5' }, l.holds_heading),
                node('p', {}, l.holds_intro));
            if (data.holds.length === 0) section.append(node('p', { id: 'advising-retention-holds-empty', class: 'surface p-3' }, l.holds_empty));
            else {
                const list = node('ul', { class: 'list-unstyled d-grid gap-3', id: 'advising-retention-holds' });
                for (const hold of data.holds) {
                    const headingId = 'advising-hold-' + hold.id;
                    const li = node('li', { class: 'surface p-3', 'aria-labelledby': headingId, 'data-hold': hold.id },
                        node('h3', { id: headingId, class: 'h6 text-break' }, name(hold)),
                        node('p', { class: 'mb-1' }, l.institutional_id + ': ' + (hold.institutional_id ?? l.no_id)),
                        node('p', { class: 'mb-2' }, fill(l.placed, { when: when(hold.placed_at) })));
                    if (data.can_hold) {
                        li.append(node('button', { type: 'button', class: 'btn btn-outline-primary', 'aria-label': fill(l.release_for, { name: name(hold) }),
                            onclick: event => release(hold, li, event.currentTarget, data, version) }, l.release));
                    }
                    list.append(li);
                }
                section.append(list);
            }
            if (data.more_holds) section.append(node('p', { class: 'text-body-secondary' }, l.holds_more));
            if (data.can_hold) section.append(placeForm(data, version));
            return section;
        }

        function holdWrite(mine, path, payload, set, invalid, message, version) {
            async function send() {
                mine.locked = true; set.disabled = true;
                try {
                    const result = await request(path, 'POST', payload);
                    if (task !== mine || !current(version)) return;
                    if (!validPage(result)) throw new Error('Invalid confirmation.');
                    mine.locked = false; cursor = null; render(result, version, message);
                } catch (failure) {
                    if (task !== mine || !current(version)) return;
                    if (!failure.status || failure.status >= 500 || failure.message === 'Invalid confirmation.') {
                        const retry = node('button', { type: 'button', class: 'btn btn-primary', onclick: () => { retry.remove(); send(); } }, l.retry);
                        mine.outcome.append(retry);
                        announce(l.uncertain, true);
                        return;
                    }
                    mine.locked = false; set.disabled = false;
                    failed(failure, invalid);
                }
            }
            return send();
        }

        function release(hold, li, trigger, data, version) {
            const mine = begin(li, l.release_heading, trigger);
            if (!mine) return;
            const reason = field('advising-retention-release-reason', l.reason, node('textarea', { class: 'form-control', rows: '3', maxlength: '500', required: true }), l.reason_help);
            const set = node('fieldset', {}, reason.wrap,
                node('div', { class: 'd-flex flex-wrap gap-2' }, node('button', { type: 'submit', class: 'btn btn-primary' }, l.confirm_release), cancelButton(mine)));
            const form = node('form', { novalidate: true }, set);
            mine.panel.append(form, mine.outcome);
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (task !== mine || mine.locked || !current(version)) return;
                reason.reset();
                const text = clean(reason.control.value);
                if (text === '' || text.length > 500) { reason.invalid(l.reason_required); return; }
                holdWrite(mine, '/sis/ui/advising-retention/holds/' + hold.id + '/release/',
                    { version: hold.version, reason: text, operation_id: data.new_operation }, set, () => reason.invalid(l.invalid), l.released, version);
            });
        }

        function placeForm(data, version) {
            const wrap = node('div', { class: 'surface p-3', id: 'advising-retention-place' });
            const heading = node('h3', { class: 'h6' }, l.place_heading);
            const student = field('advising-retention-student', l.student_id, node('input', { type: 'text', class: 'form-control', maxlength: '32', required: true, autocomplete: 'off' }));
            const reason = field('advising-retention-hold-reason', l.reason, node('textarea', { class: 'form-control', rows: '3', maxlength: '500', required: true }), l.reason_help);
            const set = node('fieldset', {}, student.wrap, reason.wrap, node('button', { type: 'submit', class: 'btn btn-primary' }, l.place));
            const outcome = node('div');
            const form = node('form', { novalidate: true }, set);
            wrap.append(heading, form, outcome);
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!current(version) || task?.locked) return;
                student.reset(); reason.reset();
                const id = student.control.value.trim();
                const text = clean(reason.control.value);
                if (id === '' || id.length > 32) { student.invalid(l.student_id_required); return; }
                if (text === '' || text.length > 500) { reason.invalid(l.reason_required); return; }
                closeTask();
                task = { panel: node('div'), trigger: form, outcome, locked: false };
                holdWrite(task, '/sis/ui/advising-retention/holds/', { institutional_id: id, reason: text, operation_id: data.new_operation },
                    set, () => student.invalid(l.invalid), l.placed_hold, version);
            });
            return wrap;
        }

        async function failed(failure, otherwise) {
            if ([401, 403].includes(failure.status)) { denied(); return; }
            if (failure.status === 409) { await load(cursor, l.stale); return; }
            if (failure.status === 404) { await load(cursor, l.gone); return; }
            if ([400, 422].includes(failure.status)) { otherwise(); return; }
            announce(l.failed, true);
        }

        async function load(after = null, message = '') {
            if (task && task.locked) return;
            active = true; const version = ++generation;
            task = null;
            content.replaceChildren(); announce(l.loading);
            try {
                const data = await request('/sis/ui/advising-retention/' + (after ? '?after=' + encodeURIComponent(after) : ''));
                if (!current(version)) return;
                if (!validPage(data)) throw new Error('Invalid response.');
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
