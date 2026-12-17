/* Private, reviewed application program correction. Drafts and tokens stay in memory. */
(() => {
    'use strict';
    let serial = 0;
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const version = value => Number.isSafeInteger(value) && value >= 0;
    const label = value => typeof value === 'string' && value.length > 0;
    const program = value => reference(value?.id) && label(value.code) && label(value.title);
    window.createAdmissionProgram = ({ node, request, task, notify, labels }) => ({
        mount(container, application, { onComplete = async () => {} } = {}) {
            const text = key => labels[key];
            const base = `/sis/applications/${application}/program/`;
            const status = node('p', { role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true', class: 'form-text' });
            const content = node('div'); container.append(status, content);
            let busy = false, dirty = false, generation = 0, selected = null, reasonText = '', record = null;
            const decisions = window.createPrivateDecisionControls({ node, task, root: content, status,
                onDenied: () => { generation++; selected = null; reasonText = ''; record = null; dirty = false; busy = false; } });
            const verify = (value, matches) => {
                if (!matches(value)) throw Object.assign(new Error(text('denied')), { status: 403 });
                return value;
            };
            function verifyRevision(data, expected) {
                verify(data, value => value?.application_id === application && version(value.version));
                if (data.version > expected) throw Object.assign(new Error(text('application_changed')), { programChanged: true });
                return data.version === expected;
            }
            const alive = ticket => ticket === generation && window.privateWorkflowActive(container) && content.isConnected;
            const button = (key, run, style = 'btn-outline-secondary') => {
                const b = node('button', { type: 'button', class: `btn ${style}` }, text(key));
                b.addEventListener('click', () => { if (!busy && !decisions.pending) task(run, b); }); return b;
            };
            const summary = (program, key) => node('section', { class: 'record-form-section mb-3' },
                node('h3', { class: 'h6' }, text(key)), node('p', { class: 'fw-semibold text-break mb-0' }, `${program.code} · ${program.title}`));
            function failure(error, key) {
                if (error.programChanged) {
                    generation++;
                    selected = null;
                    content.replaceChildren(button('reload', load));
                    status.textContent = text('application_changed');
                    content.querySelector('button').focus();
                } else if ([401, 403].includes(error.status)) {
                    generation++; content.replaceChildren(); selected = null; reasonText = ''; record = null; dirty = false;
                    status.textContent = text('denied');
                } else status.textContent = text(key);
            }
            async function load() {
                const ticket = ++generation; busy = true; status.textContent = text('loading');
                try {
                    const loaded = await decisions.guard(async () => verify(await request(base), data =>
                        data?.application_id === application && reference(data.person_id) && version(data.version) && program(data.current)
                        && ['submitted', 'accepted', 'rejected', 'withdrawn', 'matriculated'].includes(data.status)
                        && ['program_form', 'answers_pending', 'withdrawal_pending'].every(key => typeof data[key] === 'boolean')));
                    if (!alive(ticket)) return;
                    record = loaded;
                    edit(); status.textContent = '';
                } catch (error) { if (alive(ticket)) failure(error, 'load_failed'); throw error; }
                finally { busy = false; }
            }
            function edit() {
                generation++; content.replaceChildren();
                content.append(summary(record.current, 'current'), node('p', { class: 'form-text' }, text('help')));
                const blocked = record.status !== 'submitted' ? 'closed'
                    : record.answers_pending || record.withdrawal_pending ? 'pending' : null;
                if (blocked) { content.append(node('p', { class: 'alert alert-info' }, text(blocked))); return; }
                if (record.program_form) content.append(node('p', { class: 'alert alert-info' }, text('program_form')));
                const form = node('form', { class: 'record-form-section' });
                const searchId = `program-search-${++serial}`, reasonId = `program-reason-${++serial}`;
                const search = node('input', { id: searchId, type: 'search', maxlength: 80, class: 'form-control' });
                const result = node('fieldset', { class: 'mt-3' }, node('legend', { class: 'h6' }, text('available')));
                const choices = node('div'), pages = node('nav', { class: 'd-flex flex-wrap gap-2 mt-2', 'aria-label': text('pages') });
                const chosen = node('p', { class: 'form-text text-break', 'aria-live': 'polite' }, selected ? `${selected.code} · ${selected.title}` : text('choose'));
                const find = button('find', () => list());
                result.append(choices, pages);
                const controls = node('div', { class: 'd-flex flex-wrap gap-2 align-items-end' },
                    node('div', { class: 'flex-grow-1', style: 'min-width:0' }, node('label', { class: 'form-label', for: searchId }, text('search')), search), find);
                const reason = node('textarea', { id: reasonId, rows: 3, maxlength: 2000, required: true, class: 'form-control mb-3' });
                reason.value = reasonText;
                reason.addEventListener('input', () => { reasonText = reason.value; dirty = true; });
                const review = node('button', { type: 'submit', class: 'btn btn-primary' }, text('review'));
                form.append(controls, result);
                if (!record.program_form) form.append(chosen,
                    node('label', { class: 'form-label', for: reasonId }, text('reason')), reason, review);
                content.append(form);
                async function list(after = null) {
                    const ticket = generation, queryText = search.value, source = record;
                    const normalized = queryText.trim();
                    const query = new URLSearchParams({ search: normalized }); if (after) query.set('after', after);
                    busy = true; find.disabled = true; review.disabled = true; status.textContent = text('finding');
                    try {
                        const packet = await decisions.guard(async () => {
                            const data = await request(`${base}choices/?${query}`);
                            if (!alive(ticket) || queryText !== search.value) return data;
                            return verify(data, reply => verifyRevision(reply, source.version) && reply.program_id === source.current.id
                                && reply.search === normalized && reply.after === after
                                && Array.isArray(reply.items) && reply.items.length <= 20
                                && reply.items.every((item, i) => program(item) && item.id !== source.current.id
                                    && (i ? item.id > reply.items[i - 1].id : after === null || item.id > after)
                                    && ['correction', 'new_application', 'no_form'].includes(item.form_path))
                                && (reply.next === null || reply.items.length === 20 && reply.next === reply.items.at(-1).id));
                        });
                        if (!alive(ticket) || !form.isConnected) return;
                        if (queryText !== search.value) { status.textContent = text('search_changed'); return; }
                        choices.replaceChildren(); pages.replaceChildren();
                        for (const program of packet.items) {
                            if (record.program_form || program.form_path !== 'correction') {
                                if (selected?.id === program.id) {
                                    selected = null;
                                    chosen.textContent = text('choose');
                                }
                                choices.append(node('div', { class: 'border rounded p-3 mb-2 text-start' },
                                    node('p', { class: 'fw-semibold text-break mb-1' }, `${program.code} · ${program.title}`),
                                    node('p', { class: 'form-text mb-0' }, text(program.form_path === 'new_application'
                                        ? 'new_application' : 'no_form'))));
                                continue;
                            }
                            const id = `program-choice-${++serial}`;
                            const radio = node('input', { id, type: 'radio', name: 'target_program', value: program.id,
                                class: 'form-check-input me-2', checked: selected?.id === program.id });
                            radio.addEventListener('change', () => {
                                if (busy) return;
                                selected = program; dirty = true; chosen.textContent = `${program.code} · ${program.title}`;
                            });
                            choices.append(node('div', { class: 'form-check border rounded p-3 ps-5 mb-2 text-start' }, radio,
                                node('label', { for: id, class: 'form-check-label text-break' }, `${program.code} · ${program.title}`)));
                        }
                        if (after) pages.append(button('first', () => list()));
                        if (packet.next) pages.append(button('more', () => list(packet.next)));
                        status.textContent = packet.items.length ? '' : text('empty');
                    } catch (error) {
                        if (alive(ticket)) failure(error, 'search_failed');
                        if (!error.programChanged) throw error;
                    }
                    finally { busy = false; find.disabled = false; review.disabled = false; }
                }
                search.addEventListener('keydown', event => {
                    if (event.key === 'Enter') { event.preventDefault(); if (!busy) task(() => list(), find); }
                });
                form.addEventListener('submit', event => {
                    event.preventDefault(); if (busy || record.program_form) return;
                    if (!selected) { status.textContent = text('choose'); search.focus(); return; }
                    const ticket = generation, target = selected, source = record;
                    reasonText = reason.value; dirty = true; busy = true;
                    for (const field of form.querySelectorAll('input, textarea, button')) field.disabled = true;
                    status.textContent = text('preparing');
                    task(async () => {
                        try {
                            const value = await decisions.guard(async () => {
                                const response = await request(`${base}review/`, 'POST', { target_program: target.id, reason: reasonText });
                                return !alive(ticket) ? response : verify(response, data =>
                                    data?.person_id === source.person_id && verifyRevision(data, source.version)
                                    && reference(data.decision_id) && label(data.review_token)
                                    && program(data.before) && data.before.id === source.current.id
                                    && program(data.after) && data.after.id === target.id
                                    && ['given_name', 'family_name', 'institutional_id'].every(key => label(data.person?.[key])));
                            });
                            if (alive(ticket)) confirm(value);
                        } catch (error) {
                            if (alive(ticket)) failure(error, 'review_failed');
                            if (!error.programChanged) throw error;
                        }
                        finally {
                            busy = false;
                            if (form.isConnected) for (const field of form.querySelectorAll('input, textarea, button')) field.disabled = false;
                        }
                    }, review);
                });
            }
            function confirm(value) {
                generation++; content.replaceChildren();
                content.append(node('p', { class: 'fw-semibold text-break' },
                    `${value.person.given_name} ${value.person.family_name} · ${value.person.institutional_id}`),
                    summary(value.before, 'before'), summary(value.after, 'after'),
                    node('p', { class: 'form-text' }, text('help')), node('p', { class: 'text-break' }, reasonText));
                const ticket = generation;
                const revise = button('revise', () => { edit(); status.textContent = ''; });
                content.append(revise);
                const commit = decisions.mount(content, { label: text('confirm'), revise: [revise],
                    commit: async () => {
                        status.textContent = '';
                        const accepted = await request(`${base}commit/`, 'POST', { review_token: value.review_token });
                        if (!alive(ticket)) return null;
                        verify(accepted, data => data?.application_id === application && data.decision_id === value.decision_id
                            && data.kind === 'program_correction' && data.status === 'submitted' && data.version === value.version + 1
                            && data.before?.id === value.before.id && data.after?.id === value.after.id);
                        const current = await request(`/sis/applications/${application}/review/`);
                        return !alive(ticket) ? null : verify(current, data => data?.application?.id?.value === application
                            && data.person?.id?.value === value.person_id);
                    }, saved: async observed => {
                        if (!alive(ticket)) return;
                        dirty = false; selected = null; reasonText = ''; notify(text('saved')); await onComplete(observed);
                    },
                });
                status.textContent = text('ready'); commit.focus();
            }
            const beforeLeave = () => !busy && !decisions.pending && (!dirty || window.confirm(text('leave')));
            const drawer = container.closest?.('.offcanvas');
            const detach = () => {
                drawer?.removeEventListener('hide.bs.offcanvas', leaving);
                drawer?.removeEventListener('hidden.bs.offcanvas', hidden);
            };
            const leaving = event => {
                if (!content.isConnected) { detach(); return; }
                if (!beforeLeave()) event.preventDefault();
            };
            const hidden = () => {
                generation++; selected = null; reasonText = ''; record = null; dirty = false; detach();
            };
            drawer?.addEventListener('hide.bs.offcanvas', leaving);
            drawer?.addEventListener('hidden.bs.offcanvas', hidden);
            task(load);
            return { beforeLeave };
        }
    });
})();
