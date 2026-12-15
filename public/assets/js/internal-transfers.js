/* Reviewed receiving decisions; private grades, reasons and tokens remain in page memory. */
window.createInternalTransfers = function (ui) {
    'use strict';
    const { node, request, task, labels: l, buildForm, formData, notify } = ui;
    const base = (s, a) => `/sis/students/${s}/programs/${a}/internal-transfers/`;
    const button = (text, run, icon = 'arrow-right', primary = false) => node('button', { type: 'button',
        class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'} d-inline-flex align-items-center gap-2`,
        onclick: event => task(run, event.currentTarget) }, node('i', { class: `bi bi-${icon}`, 'aria-hidden': 'true' }), node('span', {}, text));
    const units = value => String(value / 1000);
    const drawer = (student, title) => { const host = ui.openDrawer(title, undefined, { studentId: student }); host.classList.add('internal-transfer-workbench'); return host; };
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const context = (data, student, assignment) => data?.student_id === student && data.receiving_assignment_id === assignment;
    const sourceValid = source => id(source?.source_credit_id) && id(source.course_id) && id(source.source_pursuit_id)
        && id(source.source_credential_id) && Number.isSafeInteger(source.credits_milli);
    const recordValid = record => id(record?.id) && sourceValid(record.source) && id(record.credit?.id)
        && id(record.credit.course_id) && Array.isArray(record.grades);
    function validPage(page, student, assignment, after, sources) {
        if (page?.receiving?.student_id !== student || page.receiving.assignment_id !== assignment
            || page.after !== after || !Array.isArray(page.items) || page.items.length > 10
            || (sources && !Array.isArray(page.grades))) return false;
        let previous = after;
        for (const row of page.items) {
            if (!(sources ? sourceValid(row) : recordValid(row))) return false;
            const key = sources ? row.source_credit_id : row.id;
            if (previous && (sources ? key <= previous : key >= previous)) return false;
            previous = key;
        }
        return page.next_after === null || page.items.length === 10 && page.next_after === previous;
    }
    function deny(root) {
        root.removeAttribute('data-private-confirmation-pending');
        const alert = node('p', { role: 'alert', tabindex: '-1' }, l.read_denied);
        root.replaceChildren(alert);
        ui.invalidate(root, { retiredTitle: l.title });
        alert.focus();
    }
    async function read(host, load, valid, render, focus = null) {
        const root = host.closest('.internal-transfer-workbench');
        if (!root || !ui.active(root)) return;
        const status = node('p', { role: 'status', tabindex: '-1' }, l.loading);
        host.append(status);
        async function attempt(retrying) {
            if (!ui.active(root) || !host.contains(status)) return;
            status.setAttribute('role', 'status');
            status.textContent = l.loading;
            let result;
            try { result = await load(); }
            catch (error) {
                if (!ui.active(root) || !host.contains(status)) return;
                if ([401, 403, 404].includes(error.status)) return deny(root);
                const retry = button(l.retry_read, () => attempt(true), 'arrow-clockwise');
                status.setAttribute('role', 'alert');
                status.replaceChildren(l.read_failed, ' ', retry);
                status.focus();
                return;
            }
            if (!ui.active(root) || !host.contains(status)) return;
            if (!valid(result)) return deny(root);
            const previous = status.previousElementSibling;
            status.remove();
            await render(result);
            if (retrying && ui.active(root)) {
                const target = focus || (previous ? previous.nextElementSibling : host.firstElementChild);
                if (target) { if (target.tabIndex < 0) target.tabIndex = -1; target.focus(); }
            }
        }
        await attempt(false);
    }
    function card(title, rows) {
        const list = node('dl', { class: 'row mb-0' });
        for (const [label, value] of rows) list.append(node('dt', { class: 'col-sm-5' }, label), node('dd', { class: 'col-sm-7' }, value));
        return node('section', { class: 'bg-white border rounded p-3 mb-3', 'aria-label': title }, node('h3', { class: 'h5' }, title), list);
    }
    const targetCard = target => card(l.receiving, [...(target.identity ? [[l.student, target.identity.name], [l.institutional_id, target.identity.institutional_id]] : []), [l.receiving, `${target.program_code} · ${target.program_title}`]]);
    const sourceCard = source => card(l.source, [[l.source_program, `${source.source_program_code} · ${source.source_program_title}`],
        [l.credential, source.credential_title], [l.graduated, source.credential_awarded_on],
        [l.source, `${source.course_code} · ${source.course_title}`], [l.original_credits, units(source.credits_milli)],
        [l.completed, source.completed_on], ...(source.grade ? [[l.source_grade, source.grade.code]] : [])]);
    function returns(host, root, list = null) {
        host.append(button(l.back_record, root, 'arrow-left'));
        if (list) host.append(node('section', { class: 'my-3', 'aria-label': l.back_list }, button(l.back_list, list, 'arrow-left')));
    }
    const decisionPath = (student, assignment, award, operation) =>
        base(student, assignment) + award + '/decisions/' + operation + '/';
    const reference = (award, operation) => award === operation ? award : award + '/' + operation;
    function validDecision(row, student, assignment, award, operation) {
        return context(row, student, assignment) && row.award_id === award && row.operation_id === operation
            && (award === operation ? row.action === 'grant' : ['amend', 'void', 'reinstate'].includes(row.action))
            && typeof row.recorded_at === 'string' && Number.isFinite(Date.parse(row.recorded_at))
            && (row.action === 'void' ? row.credits_milli === null && row.grade_code === null
                : Number.isSafeInteger(row.credits_milli) && row.credits_milli > 0 && row.credits_milli <= 999999
                    && typeof row.grade_code === 'string' && row.grade_code.length > 0);
    }
    function originalDecision(student, assignment, back, row) {
        const host = drawer(student, l.original);
        const box = card(l.original, [[l.reference, reference(row.award_id, row.operation_id)],
            [l.decision_type, l[row.action]], [l.recorded, new Date(row.recorded_at).toLocaleString()],
            ...(row.action === 'void' ? [] : [[l.credits, units(row.credits_milli)], [l.grade, row.grade_code]])]);
        box.classList.add('text-break');
        host.append(box, node('p', {}, l.original_help),
            button(l.current, () => detail(student, assignment, row.award_id, back)));
        returns(host, back, () => open(student, assignment, back));
        const heading = box.querySelector('h3');
        heading.tabIndex = -1;
        heading.focus();
    }
    function finder(host, student, assignment, back) {
        const field = node('input', { class: 'form-control', autocomplete: 'off', maxlength: 53,
            id: 'receiving-reference', required: true, pattern: '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}(/[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25})?' });
        const status = node('p', { role: 'status', tabindex: '-1' });
        const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, l.check_decision);
        const form = node('form', {}, node('label', { for: field.id }, l.reference), field, submit, status);
        const panel = node('details', { class: 'my-3' }, node('summary', {}, l.find_decision), form);
        host.append(panel);
        let turn = 0;
        panel.addEventListener('toggle', () => {
            if (!panel.open) { turn++; submit.disabled = false; field.value = ''; status.textContent = ''; }
        });
        field.addEventListener('input', () => { turn++; submit.disabled = false; status.textContent = ''; });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!ui.active(host) || !panel.open || submit.disabled) return;
            const [award, operation = award] = field.value.toUpperCase().split('/');
            if (!id(award) || !id(operation)) return;
            const ticket = ++turn;
            const live = () => ui.active(host) && panel.open && ticket === turn;
            submit.disabled = true;
            status.setAttribute('role', 'status');
            status.textContent = l.loading;
            try {
                const row = await request(decisionPath(student, assignment, award, operation));
                if (!live()) return;
                if (!validDecision(row, student, assignment, award, operation)) return deny(host);
                originalDecision(student, assignment, back, row);
            } catch (error) {
                if (!live()) return;
                if ([401, 403].includes(error.status)) return deny(host);
                status.setAttribute('role', 'alert');
                status.textContent = l.not_found;
                status.focus();
            } finally { if (live()) submit.disabled = false; }
        });
    }
    function confirmation(host, student, assignment, back, review) {
        const operation = review.operation_id;
        const award = review.action === 'grant' ? operation : review.request.award_id;
        const status = node('p', { role: 'status', tabindex: '-1' });
        const submit = node('button', { type: 'button', class: 'btn btn-primary' }, l.confirm);
        const check = node('button', { type: 'button', class: 'btn btn-outline-primary', hidden: true }, l.check_decision);
        host.append(node('p', { class: 'text-break' }, l.reference, ' ', node('code', {}, reference(award, operation))),
            status, node('div', { class: 'd-flex flex-wrap gap-2' }, submit, check));
        let busy = false, uncertain = false, refused = false;
        function sync() {
            host.toggleAttribute('data-private-confirmation-pending', busy || uncertain);
            for (const control of host.querySelectorAll('button')) control.disabled = busy || uncertain;
            submit.disabled = busy || refused;
            submit.textContent = uncertain ? l.retry_confirm : l.confirm;
            check.disabled = busy;
            check.hidden = !uncertain;
        }
        async function run(lookup) {
            if (!ui.active(host) || busy || refused || (lookup && !uncertain)) return;
            busy = true;
            sync();
            status.setAttribute('role', 'status');
            status.textContent = lookup ? l.loading : l.saving;
            let row;
            try {
                row = lookup ? await request(decisionPath(student, assignment, award, operation))
                    : await request(base(student, assignment) + 'confirm/', 'POST', review);
            } catch (error) {
                if (!ui.active(host)) return;
                if ([401, 403].includes(error.status) || (!lookup && error.status === 404)) return deny(host);
                busy = false;
                refused = !lookup && [400, 409, 410, 422].includes(error.status);
                uncertain = !refused;
                sync();
                status.setAttribute('role', 'alert');
                status.textContent = refused ? l.changed : lookup ? l.not_found : l.uncertain;
                status.focus();
                return;
            }
            if (!ui.active(host)) return;
            if (lookup ? !validDecision(row, student, assignment, award, operation) || row.action !== review.action
                || row.credits_milli !== (review.request.credits_milli ?? null) || row.grade_code !== (review.request.grade_code ?? null)
                : row?.award_id !== award || row.operation_id !== operation || row.status !== 'recorded') return deny(host);
            host.removeAttribute('data-private-confirmation-pending');
            if (lookup) return originalDecision(student, assignment, back, row);
            notify(l.saved);
            await detail(student, assignment, award, back);
        }
        submit.addEventListener('click', () => task(() => run(false)));
        check.addEventListener('click', () => task(() => run(true)));
    }
    async function open(student, assignment, back, after = null, host = null) {
        if (!host) { host = drawer(student, l.title); returns(host, back); finder(host, student, assignment, back); host.append(node('p', { class: 'my-3' }, l.help)); }
        return read(host, () => request(base(student, assignment) + 'page/', 'POST', { after }),
            page => validPage(page, student, assignment, after, false), page => {
                if (!after) {
                    host.append(targetCard(page.receiving));
                    if (page.receiving.status === 'active') host.append(button(l.evaluate, () => candidates(student, assignment, back), 'clipboard-check', true));
                    else host.append(node('p', { class: 'alert alert-info' }, l.closed));
                }
                for (const record of page.items) {
                    const box = card(l.received, [[l.course, `${record.credit.course_code} · ${record.credit.course_title}`],
                        [l.credits, units(record.credit.completed_milli)], [l.grade, record.credit.grade_code || l.voided], [l.completed, record.completed_on]]);
                    box.append(button(l.open, () => detail(student, assignment, record.id, back), 'journal-check')); host.append(box);
                }
                if (!page.items.length && !after) host.append(node('p', { class: 'mt-3' }, l.no_awards));
                if (page.next_after) { const more = button(l.more, async () => { await open(student, assignment, back, page.next_after, host); more.remove(); }, 'chevron-down'); host.append(more); }
            });
    }
    async function candidates(student, assignment, back, after = null, host = null) {
        if (!host) { host = drawer(student, l.candidates); returns(host, back, () => open(student, assignment, back)); }
        return read(host, () => request(base(student, assignment) + 'candidates/', 'POST', { after }),
            page => validPage(page, student, assignment, after, true), page => {
                if (!after) host.append(targetCard(page.receiving), node('p', {}, l.source_help));
                for (const source of page.items) {
                    const box = sourceCard(source); box.append(button(l.evaluate, () => edit(student, assignment, 'grant', source, page.grades, back), 'clipboard-check')); host.append(box);
                }
                if (!page.items.length && !after) host.append(node('p', { role: 'status' }, l.empty));
                if (page.next_after) { const more = button(l.more_candidates, async () => { await candidates(student, assignment, back, page.next_after, host); more.remove(); }, 'chevron-down'); host.append(more); }
            });
    }
    async function detail(student, assignment, award, back) {
        const host = drawer(student, l.title); returns(host, back, () => open(student, assignment, back));
        return read(host, () => request(base(student, assignment) + award + '/'),
            record => context(record, student, assignment) && recordValid(record) && record.id === award, async record => {
                host.append(sourceCard(record.source), card(l.received, [[l.course, `${record.credit.course_code} · ${record.credit.course_title}`],
                    [l.credits, units(record.credit.completed_milli)], [l.grade, record.credit.grade_code || l.voided],
                    [l.posting_term, record.term_code], [l.completed, record.completed_on]]));
                const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
                const kinds = record.credit.status === 'V' ? ['reinstate'] : ['amend', 'void'];
                for (const action of kinds) actions.append(button(l[action], () => edit(student, assignment, action, record.source, record.grades, back, record), action === 'void' ? 'slash-circle' : 'pencil-square'));
                if (record.credit.status !== 'V') actions.append(button(l.replace_course, () => course(student, assignment, record, back), 'journal-bookmark'));
                if (record.credit.status !== 'V') actions.append(button(l.change_term, () => postingTerm(student, assignment, record, back), 'calendar3'));
                host.append(actions);
                const history = node('section', { 'aria-label': l.history }, node('h3', { class: 'h5' }, l.history)); host.append(history);
                await timeline(history, student, assignment, award);
            });
    }
    async function timeline(host, student, assignment, award, cursor = null) {
        return read(host, () => request(base(student, assignment) + award + '/history/', 'POST', { cursor }),
            page => context(page, student, assignment) && page.award_id === award && page.cursor === cursor
                && Array.isArray(page.items) && page.items.length <= 20
                && page.items.every(row => typeof row?.recorded_at === 'string' && Number.isFinite(Date.parse(row.recorded_at)))
                && (page.next_cursor === null || typeof page.next_cursor === 'string' && page.next_cursor.length > 0
                    && page.next_cursor !== cursor), page => {
                for (const row of page.items) host.append(node('p', { class: 'bg-white border rounded p-3' },
                    `${l[row.action] || l.course_history} · ${row.recorded_at.slice(0, 10)} · ${row.reason}${row.credits_milli !== null ? ` · ${units(row.credits_milli)}` : ''}${row.grade_code ? ` · ${row.grade_code}` : ''}`));
                if (page.next_cursor) { const more = button(l.earlier, async () => { await timeline(host, student, assignment, award, page.next_cursor); more.remove(); }, 'chevron-down'); host.append(more); }
            });
    }
    async function coursePicker(form, student, assignment, draft) {
        const selection = form.elements.course_id, publication = form.elements.course_version_id;
        const status = node('p', { role: 'status', class: 'form-text' });
        const publications = node('div');
        publication.parentElement.append(status, publications);
        const label = item => typeof item?.code === 'string' && typeof item.title === 'string';
        async function load(cursor = null) {
            const courseId = selection.value;
            publications.replaceChildren();
            if (cursor === null) {
                publication.replaceChildren(node('option', { value: '' }, l.publication));
                publication.required = true;
                status.textContent = '';
            }
            if (!id(courseId)) return;
            await read(publications,
                () => request(base(student, assignment) + `courses/${courseId}/publications/`, 'POST', { cursor }),
                page => context(page, student, assignment) && page.course_id === courseId && page.cursor === cursor
                    && Array.isArray(page.items) && page.items.length <= 10
                    && new Set(page.items.map(item => item?.version_id)).size === page.items.length
                    && page.items.every(item => label(item) && id(item.version_id) && Number.isSafeInteger(item.version)
                        && ![...publication.options].some(option => option.value === item.version_id))
                    && (page.next_cursor === null || typeof page.next_cursor === 'string'
                        && page.next_cursor.length > 0 && page.next_cursor !== cursor && page.items.length === 10),
                page => {
                    for (const item of page.items) publication.append(node('option', { value: item.version_id },
                        `${item.code} · ${item.title} · ${item.version}`));
                    if (page.next_cursor) publications.append(button(l.more_publications, () => load(page.next_cursor), 'chevron-down'));
                    status.textContent = publication.options.length === 1 ? l.no_publications : l.pending;
                    if (!publication.value && draft.course_id === courseId && draft.course_version_id
                        && page.items.some(item => item.version_id === draft.course_version_id)) publication.value = draft.course_version_id;
                }, publication);
        }
        selection.addEventListener('change', () => task(() => load()));
        const inputId = `internal-course-search-${++courseSequence}`;
        const input = node('input', { id: inputId, class: 'form-control', type: 'search', maxlength: 80 });
        const results = node('div', { class: 'd-flex flex-column align-items-start gap-2 mt-3' });
        input.addEventListener('input', () => results.replaceChildren());
        async function find(after = null) {
            const search = input.value.trim();
            if (after === null) results.replaceChildren();
            return read(results, () => request(base(student, assignment) + 'search/', 'POST', { search, after }),
                page => context(page, student, assignment) && page.search === search && page.after === after
                    && Array.isArray(page.items) && page.items.length <= 20
                    && page.items.every((item, index) => label(item) && id(item.id)
                        && (index ? item.id < page.items[index - 1].id : !after || item.id < after))
                    && (page.next_after === null || page.items.length === 20 && page.items.at(-1).id === page.next_after),
                page => {
                    for (const item of page.items) {
                        const choice = button(`${l.choose}: ${item.code} · ${item.title}`, async () => {
                            if (!results.contains(choice) || search !== input.value.trim()) return;
                            if (![...selection.options].some(option => option.value === item.id))
                                selection.append(node('option', { value: item.id }, `${item.code} · ${item.title}`));
                            selection.value = item.id;
                            await load();
                        }, 'check2');
                        results.append(choice);
                    }
                    if (page.next_after) {
                        const more = button(l.more_courses, () => { more.remove(); return find(page.next_after); }, 'chevron-down');
                        results.append(more);
                    }
                    if (!page.items.length && !after) results.append(node('p', { role: 'status' }, l.no_courses));
                });
        }
        const findButton = button(l.find, () => find(), 'search');
        input.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); void task(() => find(), findButton); } });
        form.prepend(node('details', { class: 'my-3' }, node('summary', {}, l.search),
            node('label', { for: inputId, class: 'form-label mt-3' }, l.search), input, findButton, results));
        await load();
    }
    let courseSequence = 0;
    async function edit(student, assignment, action, source, grades, back, record = null, draft = {}) {
        const host = drawer(student, action === 'grant' ? l.title : l[action]);
        returns(host, back, () => record ? detail(student, assignment, record.id, back) : candidates(student, assignment, back));
        host.append(sourceCard(source), node('p', { class: action === 'void' ? 'alert alert-warning' : 'form-text' }, action === 'void' ? l.void_help : l.source_help));
        const selected = { id: draft.course_id || source.course_id, label: draft.course_label || `${source.course_code} · ${source.course_title}` };
        const fields = action === 'grant' ? [['course_id', l.course, 'choice', [{ value: selected.id, label: selected.label }]], ['course_version_id', l.publication, 'choice', []], ['term_id', l.posting_term, 'lookup', 'terms']] : [];
        if (action !== 'void') fields.push(['credits_milli', l.credits, 'credits'], ['grade_code', l.grade, 'choice', grades.map(g => ({ value: g.code, label: `${g.code} · ${g.counts_gpa ? l.gpa_included : l.gpa_excluded}` }))]);
        fields.push(['reason', l.reason, 'textarea']);
        const preset = { grade_code: record?.credit.grade_code || record?.retained_grade_code || '', ...draft, ...(draft.credits_milli === undefined ? { credits_milli: units(record?.retained_credits_milli || record?.credit.attempted_milli || source.credits_milli) } : { credits_milli: units(draft.credits_milli) }) };
        const form = await buildForm(fields, preset); if (!host.isConnected) return;
        if (form.elements.credits_milli) { form.elements.credits_milli.max = units(source.credits_milli); form.elements.credits_milli.min = '.001'; }
        form.elements.reason.maxLength = 1000;
        if (action !== 'void') host.append(node('p', { class: 'form-text' }, l.choice_help));
        host.append(form);
        if (action === 'grant') { form.elements.course_id.value = selected.id; await coursePicker(form, student, assignment, draft); }
        const review = node('button', { type: 'submit', class: 'btn btn-primary' }, l.review); form.append(review);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (!form.reportValidity()) return;
            const values = formData(form, fields), reason = values.reason; delete values.reason;
            const details = { ...values, ...(record ? { award_id: record.id } : { source_credit_id: source.source_credit_id }) };
            const result = await request(base(student, assignment) + 'review/', 'POST', { action, request: details, reason });
            if (!ui.active(host)) return;
            if (!id(result?.operation_id) || result.action !== action || result.reason !== reason.trim()
                || !result.request || Object.keys(result.request).length !== Object.keys(details).length
                || Object.entries(details).some(([key, value]) => result.request[key] !== value)
                || result.summary?.receiving?.student_id !== student || result.summary.receiving.assignment_id !== assignment
                || result.summary.source?.source_credit_id !== source.source_credit_id
                || typeof result.review_token !== 'string' || !result.review_token) return deny(host);
            const saved = { ...values, reason, ...(action === 'grant' ? { course_label: form.elements.course_id.selectedOptions[0].label } : {}) };
            const confirm = drawer(student, l.review); returns(confirm, back);
            confirm.append(button(l.edit, () => edit(student, assignment, action, source, grades, back, record, saved), 'arrow-left'), sourceCard(result.summary.source),
                targetCard(result.summary.receiving), node('p', {}, l.review_help), node('p', { class: 'fw-semibold' }, action === 'grant' ? l.grant : l[action]), node('p', {}, reason));
            if (action !== 'void') confirm.append(card(l.received, [[l.course, `${result.summary.course.definition.code} · ${result.summary.course.definition.title}`],
                [l.credits, units(result.summary.credits_milli)], [l.grade, result.summary.grade_code],
                [l.gpa_treatment, result.summary.counts_gpa ? l.gpa_included : l.gpa_excluded], [l.posting_term, result.summary.term.code]]));
            confirmation(confirm, student, assignment, back, result);
        }, review); });
    }
    async function course(student, assignment, record, back, draft = {}) {
        const host = drawer(student, l.replace_course); returns(host, back, () => detail(student, assignment, record.id, back)); host.append(sourceCard(record.source));
        const selected = { id: draft.course_id || record.credit.course_id, label: draft.course_label || `${record.credit.course_code} · ${record.credit.course_title}` };
        const fields = [['course_id', l.course, 'choice', [{ value: selected.id, label: selected.label }]], ['course_version_id', l.publication, 'choice', []], ['effective_on', l.effective, 'date'], ['reason', l.reason, 'textarea']];
        const form = await buildForm(fields, { effective_on: record.effective_on_default, ...draft }); if (!host.isConnected) return;
        form.elements.effective_on.min = record.completed_on; form.elements.effective_on.max = record.effective_on_default; form.elements.reason.maxLength = 1000;
        host.append(node('p', { class: 'form-text' }, l.date_help), form); form.elements.course_id.value = selected.id;
        await coursePicker(form, student, assignment, draft);
        const review = node('button', { type: 'submit', class: 'btn btn-primary' }, l.course_review); form.append(review);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (!form.reportValidity()) return;
            const values = formData(form, fields), prefix = `/sis/students/${student}/transfer-awards/${record.id}/accepted-course/`;
            const result = await request(prefix + 'review/', 'POST', { ...values, version: record.credit.version });
            if (!host.isConnected) return;
            const saved = { ...values, course_label: form.elements.course_id.selectedOptions[0].label };
            const confirm = drawer(student, l.course_review); returns(confirm, back);
            confirm.append(button(l.edit, () => course(student, assignment, record, back, saved), 'arrow-left'), sourceCard(record.source),
                card(l.received, [[l.course, `${result.before.course_code} → ${result.after.course_code}`], [l.effective, result.effective_on], [l.reason, result.reason]]),
                button(l.course_confirm, async () => {
                    await request(prefix + 'commit/', 'POST', { review_token: result.review_token }); notify(l.saved);
                    if (confirm.isConnected) await detail(student, assignment, record.id, back);
                }, 'check2-circle', true));
        }, review); });
    }
    async function postingTerm(student, assignment, record, back, draft = {}) {
        const host = drawer(student, l.change_term); returns(host, back, () => detail(student, assignment, record.id, back));
        host.append(sourceCard(record.source), node('p', { class: 'form-text' }, l.term_help));
        const fields = [['term_id', l.posting_term, 'lookup', 'terms'], ['effective_on', l.effective, 'date'], ['reason', l.reason, 'textarea']];
        const form = await buildForm(fields, { term_id: record.credit.term_id, effective_on: record.effective_on_default, ...draft });
        if (!host.isConnected) return;
        form.elements.effective_on.min = record.completed_on; form.elements.effective_on.max = record.effective_on_default; form.elements.reason.maxLength = 1000;
        const review = node('button', { type: 'submit', class: 'btn btn-primary' }, l.term_review); form.append(review); host.append(form);
        form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
            if (!form.reportValidity()) return;
            const values = formData(form, fields), prefix = `/sis/students/${student}/transfer-awards/${record.id}/source-period/`;
            const result = await request(prefix + 'review/', 'POST', { ...values, version: record.credit.version,
                completed_on: record.completed_on, academic_on: record.academic_on });
            if (!host.isConnected) return;
            const confirm = drawer(student, l.term_review); returns(confirm, back);
            confirm.append(button(l.edit, () => postingTerm(student, assignment, record, back, values), 'arrow-left'), sourceCard(record.source),
                card(l.received, [[l.posting_term, form.elements.term_id.selectedOptions[0].label], [l.effective, values.effective_on], [l.reason, values.reason]]),
                button(l.term_confirm, async () => { await request(prefix + 'commit/', 'POST', { review_token: result.review_token });
                    notify(l.saved); if (confirm.isConnected) await detail(student, assignment, record.id, back);
                }, 'check2-circle', true));
        }, review); });
    }
    return { open, detail };
};
