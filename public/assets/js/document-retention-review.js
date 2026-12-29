/* Uploaded document retention review: periods and review list. Reasons and proofs stay in page memory. */
(() => {
    'use strict';
    const ULID = /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/;
    const DAY = /^\d{4}-\d{2}-\d{2}$/;
    const ISO = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/;
    window.createDocumentRetention = function (options) {
        const { node, request, root, labels: l, campusTime } = options;
        if (!root) return { load: async () => {}, leave() {} };
        const status = root.querySelector('#document-retention-status');
        const content = root.querySelector('#document-retention-content');
        let generation = 0, active = false, cursor = null, task = null;
        const current = version => active && version === generation && root.isConnected;
        const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.split('{' + key + '}').join(String(value)), text);
        const clean = text => text.replace(/\s+/g, ' ').trim();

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
        const day = value => value ? new Date(value + 'T12:00:00Z').toLocaleDateString(undefined, { dateStyle: 'long', timeZone: 'UTC' }) : l.not_recorded;
        const count = value => Number.isInteger(value) && value >= 0;
        const optionalDay = value => value === null || DAY.test(value);
        function validItem(i) {
            return i && ULID.test(i.id ?? '') && Number.isInteger(i.version) && i.version > 0 && ULID.test(i.person_id ?? '')
                && (i.name === null || typeof i.name === 'string') && (i.institutional_id === null || typeof i.institutional_id === 'string')
                && ['applicant', 'student'].includes(i.basis) && optionalDay(i.last_enrolled_on) && optionalDay(i.decided_on)
                && DAY.test(i.latest_upload_on ?? '') && DAY.test(i.earliest_upload_on ?? '') && DAY.test(i.eligible_on ?? '')
                && count(i.documents) && count(i.removable) && typeof i.can_dispose === 'boolean';
        }
        function validPage(d) {
            return d && d.policy && Number.isInteger(d.policy.applicant_years) && Number.isInteger(d.policy.student_years)
                && Number.isInteger(d.policy.version) && (d.policy.updated_at === null || ISO.test(d.policy.updated_at))
                && Array.isArray(d.queue) && d.queue.length <= 25 && d.queue.every(validItem)
                && (d.next === null || (typeof d.next === 'string' && d.next.length <= 40)) && Number.isInteger(d.max_keep_years);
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
                [l.basis, i.basis === 'student' ? l.basis_student : l.basis_applicant],
            ];
            if (i.decided_on) rows.push([l.decided, day(i.decided_on)]);
            if (i.last_enrolled_on) rows.push([l.last_enrolled, day(i.last_enrolled_on)]);
            rows.push([l.latest_upload, day(i.latest_upload_on)], [l.earliest_upload, day(i.earliest_upload_on)], [l.eligible, day(i.eligible_on)]);
            const list = node('dl', { class: 'row mb-2' });
            for (const [term, value] of rows) list.append(node('dt', { class: 'col-sm-4' }, term), node('dd', { class: 'col-sm-8 text-break' }, value));
            return [list, node('p', { class: 'mb-2' }, fill(l.counts, { documents: i.documents, removable: i.removable }))];
        }

        function render(data, version, message = '') {
            task = null;
            content.replaceChildren(
                node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                    node('button', { type: 'button', class: 'btn btn-outline-primary', onclick: () => load(cursor) }, l.refresh)),
                node('p', {}, l.intro),
                node('p', {}, l.protected_intro),
                policySection(data, version),
                queueSection(data, version));
            if (message) announce(message, true);
        }

        function yearsInput(value) {
            return node('input', { type: 'number', class: 'form-control', min: '1', max: '50', step: '1', required: true, value: String(value), inputmode: 'numeric' });
        }

        function policySection(data, version) {
            const section = node('section', { class: 'surface p-3 mb-4', 'aria-labelledby': 'document-retention-policy-heading' },
                node('h2', { id: 'document-retention-policy-heading', class: 'h5' }, l.policy_heading),
                node('p', { class: 'mb-2' }, fill(l.policy_current, { applicant: data.policy.applicant_years, student: data.policy.student_years })));
            if (data.policy.updated_at) section.append(node('p', { class: 'text-body-secondary' }, fill(l.policy_updated, { when: when(data.policy.updated_at) })));
            const applicant = field('document-retention-applicant-years', l.applicant_years, yearsInput(data.policy.applicant_years), l.years_help);
            const student = field('document-retention-student-years', l.student_years, yearsInput(data.policy.student_years), l.years_help);
            const save = node('button', { type: 'submit', class: 'btn btn-primary' }, l.save_policy);
            const set = node('fieldset', {}, applicant.wrap, student.wrap, save);
            const form = node('form', { novalidate: true }, set);
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (!current(version) || task?.locked) return;
                applicant.reset(); student.reset();
                const values = [Number(applicant.control.value), Number(student.control.value)];
                const bad = values.findIndex(value => !Number.isInteger(value) || value < 1 || value > 50);
                if (bad !== -1) { [applicant, student][bad].invalid(l.years_invalid); return; }
                set.disabled = true;
                try {
                    const result = await request('/sis/ui/document-retention/policy/', 'POST',
                        { applicant_years: values[0], student_years: values[1], version: data.policy.version });
                    if (!current(version)) return;
                    if (!validPage(result)) throw new Error('Invalid response.');
                    cursor = null; render(result, version, l.policy_saved);
                } catch (failure) {
                    if (!current(version)) return;
                    set.disabled = false;
                    failed(failure, () => applicant.invalid(l.years_invalid));
                }
            });
            section.append(form);
            return section;
        }

        function queueSection(data, version) {
            const section = node('section', { class: 'mb-4', 'aria-labelledby': 'document-retention-queue-heading' },
                node('h2', { id: 'document-retention-queue-heading', class: 'h5' }, l.queue_heading));
            if (data.queue.length === 0) {
                section.append(node('p', { id: 'document-retention-empty', class: 'surface p-3' }, l.empty));
            } else {
                section.append(node('p', { class: 'text-body-secondary' }, fill(l.count, { count: data.queue.length })));
                const list = node('ul', { class: 'list-unstyled d-grid gap-3', id: 'document-retention-list' });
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
            const headingId = 'document-retention-' + item.id;
            const li = node('li', { class: 'surface p-3', 'aria-labelledby': headingId, 'data-queue': item.id });
            const keep = node('button', { type: 'button', class: 'btn btn-outline-primary', 'aria-label': fill(l.keep_for, { name: name(item) }),
                onclick: event => open(item, 'keep', li, event.currentTarget, data, version) }, l.keep);
            const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
            let note = null;
            if (item.can_dispose) {
                actions.append(node('button', { type: 'button', class: 'btn btn-outline-danger', 'aria-label': fill(l.dispose_for, { name: name(item) }),
                    onclick: event => open(item, 'dispose', li, event.currentTarget, data, version) }, l.dispose));
            } else {
                // Separation of duties: the server refuses removal by whoever released this person's hold.
                note = node('p', { id: headingId + '-separated', class: 'mb-2' }, l.dispose_separated);
                keep.setAttribute('aria-describedby', note.id);
            }
            actions.append(keep);
            li.append(node('h3', { id: headingId, class: 'h6 text-break' }, name(item)), ...details(item), ...(note ? [note] : []), actions);
            return li;
        }

        function closeTask() { if (task) task.panel.remove(); task = null; }
        function cancelButton(mine) {
            return node('button', { type: 'button', class: 'btn btn-outline-secondary', onclick: () => { if (!mine.locked) { closeTask(); mine.trigger.focus(); } } }, l.cancel);
        }

        function open(item, action, li, trigger, data, version) {
            if (task && task.locked) return;
            closeTask();
            const heading = node('h3', { class: 'h6', tabindex: '-1', id: 'document-retention-task-heading' }, action === 'dispose' ? l.dispose_heading : l.keep_heading);
            const outcome = node('div', { id: 'document-retention-outcome' });
            const panel = node('div', { id: 'document-retention-task', class: 'border-top mt-3 pt-3', role: 'group', 'aria-labelledby': 'document-retention-task-heading' },
                heading, node('p', { class: 'mb-2' }, action === 'dispose' ? l.dispose_warning : l.keep_warning));
            li.append(panel);
            const mine = task = { panel, trigger, outcome, locked: false };
            heading.focus();
            const reason = field('document-retention-reason', l.reason, node('textarea', { class: 'form-control', rows: '3', maxlength: '500', required: true }), l.reason_help);
            const inputs = [];
            let years = null;
            if (action === 'keep') {
                const select = node('select', { class: 'form-select' });
                for (let n = 1; n <= data.max_keep_years; n++) select.append(node('option', { value: String(n) }, fill(l.keep_years_option, { count: n })));
                years = field('document-retention-keep-years', l.keep_years, select);
                inputs.push(years.wrap);
            }
            const set = node('fieldset', {}, ...inputs, reason.wrap,
                node('div', { class: 'd-flex flex-wrap gap-2' }, node('button', { type: 'submit', class: 'btn btn-primary' }, l.review), cancelButton(mine)));
            const form = node('form', { novalidate: true }, set);
            panel.append(form, outcome);
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (task !== mine || mine.locked || !current(version)) return;
                reason.reset();
                const text = clean(reason.control.value);
                if (text === '' || text.length > 500) { reason.invalid(l.reason_required); return; }
                const payload = { version: item.version, action, reason: text, ...(years ? { keep_years: Number(years.control.value) } : {}) };
                set.disabled = true; outcome.replaceChildren(); announce(l.reviewing);
                try {
                    const reviewed = await request('/sis/ui/document-retention/' + item.id + '/review/', 'POST', payload);
                    if (task !== mine || !current(version)) return;
                    if (!reviewed || reviewed.action !== action || !ULID.test(reviewed.operation_id ?? '') || typeof reviewed.review_token !== 'string'
                        || !validItem(reviewed.item) || reviewed.item.id !== item.id) throw new Error('Invalid review.');
                    confirmStep(mine, item, action, { ...payload, operation_id: reviewed.operation_id, review_token: reviewed.review_token }, reviewed.item, version);
                } catch (failure) {
                    if (task !== mine || !current(version)) return;
                    set.disabled = false;
                    if (action === 'dispose' && failure.status === 403) { await load(cursor, l.dispose_separated); return; }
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
                    const result = await request('/sis/ui/document-retention/' + item.id + '/confirm/', 'POST', command);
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
                    if (action === 'dispose' && failure.status === 403) { await load(cursor, l.dispose_separated); return; }
                    failed(failure, () => { announce(l.invalid, true); back.disabled = false; });
                }
            }
            confirm.addEventListener('click', send);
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
                const data = await request('/sis/ui/document-retention/' + (after ? '?after=' + encodeURIComponent(after) : ''));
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
            leave() { active = false; ++generation; task = null; cursor = null; content.replaceChildren(); announce(''); },
        };
    };
})();
