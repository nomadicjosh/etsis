/* Curated office history: frozen page reads remain separate from current application decisions. */
window.createAdmissionHistory = function (ui) {
    'use strict';
    const { node, request, task, container, application, onReturn } = ui;
    const L = JSON.parse(document.getElementById('admission-history-labels').textContent);
    const format = (key, values = {}) => L[key].replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const root = node('section', { 'data-admission-history': '' });
    const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite', class: 'form-text' });
    const content = node('div'), pages = node('nav', { class: 'inline-actions mb-3', 'aria-label': L.pages });
    let accepted = null, failed = null, busy = false, retired = false, generation = 0;
    const live = () => !retired && root.isConnected && container.isConnected && window.privateWorkflowActive(root);
    const integer = value => Number.isSafeInteger(value) && value >= 0;
    const text = value => typeof value === 'string' && value.length > 0 && value.length <= 20000
        && Array.from(value).length <= 10000;
    const date = value => text(value) && /^\d{4}-\d\d-\d\dT/.test(value) && Number.isFinite(Date.parse(value));
    const states = ['submitted', 'accepted', 'rejected', 'withdrawn', 'matriculated'];
    const kinds = ['submission', 'observation', 'decision', 'correction', 'withdrawal', 'review_resumed',
        'resubmission', 'program_correction', 'entry_defer', 'entry_reconfirm', 'entry_correct', 'entry_recheck',
        'offer_issue', 'offer_accept', 'offer_decline', 'offer_cancel'];
    const source = value => value && text(value.program_code) && text(value.program_title) && text(value.entry_term_code)
        && (value.submission === null || value.submission && text(value.submission.form_name)
            && integer(value.submission.form_version) && value.submission.form_version > 0);
    const program = value => value && text(value.code) && text(value.title);
    const term = value => value && text(value.code) && text(value.year_code)
        && /^\d{4}-\d\d-\d\d$/.test(value.starts_on) && /^\d{4}-\d\d-\d\d$/.test(value.ends_on);
    function valid(data, query) {
        if (data?.application_id !== application || !integer(data.current_version) || !states.includes(data.current_status)
            || !integer(data.through_version) || data.through_version > 500
            || typeof data.history_recorded !== 'boolean' || typeof data.earlier_history_unknown !== 'boolean'
            || !Array.isArray(data.items) || data.items.length > 10
            || !(data.next_cursor === null || text(data.next_cursor))
            || query.cursor !== null && data.through_version !== query.through
            || data.through_version < query.after + data.items.length
            || data.next_cursor !== null && (data.items.length !== 10 || data.next_cursor === query.cursor
                || query.stack.some(page => page.query.cursor === data.next_cursor))) return false;
        if (data.submission !== null && (!source(data.submission?.source) || !date(data.submission.effective_at)
            || !date(data.submission.recorded_at) || !['owner','staff'].includes(data.submission.authorization))) return false;
        for (const [index, item] of data.items.entries()) {
            const offer = typeof item?.kind === 'string' && item.kind.startsWith('offer_');
            if (!item || item.position !== query.after + index + 1 || !kinds.includes(item.kind)
                || !(offer ? ['pending','accepted','declined','cancelled'] : states).includes(item.status)
                || !date(item.recorded_at) || (item.kind === 'observation' ? item.effective_at !== null : !date(item.effective_at))
                || item.source !== null && !source(item.source)
                || item.kind === 'correction' && !['accepted','rejected'].includes(item.previous_status)
                || ['decision','correction'].includes(item.kind) && !['accepted','rejected'].includes(item.status)
                || item.kind === 'program_correction' && (!program(item.program?.before) || !program(item.program?.after))
                || item.kind.startsWith('entry_') && (!term(item.entry?.before) || !term(item.entry?.after))
                || offer && (!text(item.offer?.title) || !text(item.offer?.message))) return false;
            if (item.checklist !== null) {
                const c = item.checklist;
                if (!c || typeof c.required !== 'boolean' || typeof c.ready !== 'boolean'
                    || ![c.needed,c.complete,c.not_needed].every(integer) || c.needed > 30
                    || c.complete + c.not_needed > c.needed) return false;
            }
            if (item.evidence !== null && (!Array.isArray(item.evidence) || item.evidence.length > 10
                || item.evidence.some(file => !text(file?.name)))) return false;
        }
        const end = query.after + data.items.length;
        return data.next_cursor === null ? end === data.through_version : end < data.through_version;
    }
    function focus() {
        const ticket = generation, surface = root.closest('.offcanvas');
        const apply = () => { if (ticket === generation && root.isConnected && window.privateWorkflowActive(root)) status.focus({ preventScroll: true }); };
        if (surface?.matches('.showing')) surface.addEventListener('shown.bs.offcanvas', apply, { once: true });
        else apply();
    }
    function button(label, action, allowBusy = false) {
        const ticket = generation;
        return node('button', { type: 'button', class: 'btn btn-outline-primary mw-100 text-wrap', disabled: busy && !allowBusy,
            onclick: () => { if (live() && (!busy || allowBusy) && ticket === generation) void task(action); } }, label);
    }
    function retire() {
        if (retired) return;
        retired = true; generation++; accepted = null; failed = null; busy = false; root.replaceChildren();
        observer.disconnect(); window.removeEventListener('pagehide', retire); window.removeEventListener('etsis:workspace-navigation', retire);
    }
    function deny() {
        retire(); container.replaceChildren(root); status.textContent = L.denied; status.setAttribute('role', 'alert');
        root.append(status); focus();
    }
    const originalQuery = () => ({ cursor: null, after: 0, through: null, stack: [] });
    function paint(message = '', error = false, takeFocus = false) {
        generation++; pages.replaceChildren(); content.replaceChildren();
        status.textContent = message; status.setAttribute('role', error ? 'alert' : 'status'); root.setAttribute('aria-busy', String(busy));
        pages.append(button(L.back, onReturn, true));
        if (failed) pages.append(button(L.retry, () => load(failed, true)));
        if (accepted) {
            const { query, data } = accepted;
            pages.append(button(L.refresh, () => load(query, true)));
            if (query.stack.length) pages.append(button(L.previous, () => {
                accepted = query.stack.at(-1); failed = null;
                paint(format('ready', { count: accepted.data.items.length }), false, true);
            }));
            if (data.next_cursor && query.stack.length < 49) pages.append(button(L.next, () => load({
                cursor: data.next_cursor, after: query.after + data.items.length, through: data.through_version,
                stack: [...query.stack, { query, data }],
            }, true)));
            if (data.next_cursor && query.stack.length >= 49) pages.append(node('p', { class: 'form-text' }, L.limit));
            content.append(node('p', { class: 'fw-semibold text-break' }, format('position', { page: query.stack.length + 1, through: data.through_version })),
                node('p', {}, format('current', { status: L['status_' + data.current_status], version: data.current_version })),
                node('p', { class: 'form-text' }, L.snapshot));
            const birth = data.submission;
            if (birth) {
                const section = node('section', { class: 'record-section' }, node('h3', { class: 'h5' }, L.submitted));
                sourceText(section, birth.source);
                section.append(node('p', {}, birth.source.submission ? format('form', {
                    name: birth.source.submission.form_name, version: birth.source.submission.form_version,
                }) : L.direct), node('p', {}, format('submission_dates', { effective: birth.effective_at, recorded: birth.recorded_at })),
                node('p', {}, L[birth.authorization])); content.append(section);
            }
            if (data.earlier_history_unknown) content.append(node('p', { class: 'form-text' }, L.unknown));
            if (!data.history_recorded) content.append(node('p', {}, L.no_decision));
            for (const item of data.items.filter(item => item.kind !== 'submission')) renderItem(item);
            if (!data.items.length) content.append(node('p', {}, L.empty));
            content.append(node('p', { class: 'form-text' }, L.footer));
        }
        pages.append(button(L.first, () => load(originalQuery(), true)));
        if (takeFocus) focus();
    }
    function sourceText(section, value) {
        section.append(node('p', { class: 'text-break' }, format('source', {
            program: value.program_code, title: value.program_title, term: value.entry_term_code,
        })));
    }
    function renderItem(item) {
        const offer = item.kind.startsWith('offer_'), observed = item.kind === 'observation';
        const title = offer ? format('offer', { status: L['status_' + item.status] })
            : item.kind === 'correction' ? format('correction', { before: L['status_' + item.previous_status], after: L['status_' + item.status] })
            : item.kind === 'decision' ? L[item.status] : item.kind === 'withdrawal' && item.withdrawal_channel === 'applicant'
                ? L.applicant_withdrawal : L[item.kind];
        const section = node('section', { class: 'record-section' }, node('h3', { class: 'h5 text-break' }, title));
        if (item.source) sourceText(section, item.source);
        section.append(node('p', { class: 'text-break' }, format(observed ? 'observed' : 'dates', {
            status: L['status_' + item.status], effective: item.effective_at, recorded: item.recorded_at,
        })));
        if (item.kind === 'program_correction') section.append(node('p', { class: 'text-break' }, format('program_change', {
            before_code: item.program.before.code, before_title: item.program.before.title,
            after_code: item.program.after.code, after_title: item.program.after.title,
        })));
        if (item.kind.startsWith('entry_')) section.append(node('p', { class: 'text-break' }, format('entry_change', {
            before: item.entry.before.code, after: item.entry.after.code, year: item.entry.after.year_code,
        })), node('p', {}, format('term_dates', { start: item.entry.after.starts_on, end: item.entry.after.ends_on })));
        if (item.checklist) section.append(node('p', { class: 'form-text' }, format('checklist', {
            ...item.checklist, policy: L[item.checklist.required ? 'required' : 'advisory'],
            readiness: L[item.checklist.ready ? 'checklist_ready' : 'checklist_not_ready'],
        })));
        else if (['decision','correction'].includes(item.kind)) section.append(node('p', { class: 'form-text' }, L.checklist_unknown));
        if (offer) section.append(node('h4', { class: 'h6 text-break' }, item.offer.title),
            node('p', { class: 'private-text text-break', style: 'white-space: pre-wrap' }, item.offer.message));
        if (['decision','correction','observation','program_correction'].includes(item.kind)) {
            section.append(node('h4', { class: 'h6' }, L.evidence));
            if (item.evidence?.length) section.append(node('ul', {}, ...item.evidence.map(file => node('li', { class: 'text-break' }, file.name))));
            else section.append(node('p', {}, item.evidence === null ? L.evidence_unknown : L.evidence_empty));
        }
        content.append(section);
    }
    async function load(query, takeFocus = false) {
        if (!live() || busy) return;
        busy = true; failed = null; paint(L.loading);
        try {
            const path = `/sis/applications/${application}/decision/history/`;
            const data = query.cursor === null ? await request(path) : await request(path + 'page/', 'POST', { cursor: query.cursor });
            if (!live()) return;
            if (!valid(data, query)) { deny(); return; }
            accepted = { query, data }; busy = false; paint(format('ready', { count: data.items.length }), false, takeFocus);
        } catch (error) {
            if (!live()) return;
            busy = false;
            if ([401,403,404].includes(error.status)) { deny(); return; }
            failed = query; paint(accepted ? L.retained : L.failed, true, true);
        }
    }
    root.append(status, pages, content); container.append(root);
    const observer = new MutationObserver(() => { if (!root.isConnected || !container.isConnected) retire(); });
    observer.observe(document.body, { childList: true, subtree: true });
    window.addEventListener('pagehide', retire); window.addEventListener('etsis:workspace-navigation', retire);
    void load(originalQuery());
};
