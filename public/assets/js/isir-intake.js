window.createIsirIntake = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui;
    let sequence = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: event => task(run, event.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = value => node('p', { class: 'text-break mb-2' }, String(value ?? L.unknown));
    const yearLabel = year => `${year}–${String(year + 1).slice(-2)}`;
    const card = (title, ...children) => node('section', { class: 'card bg-white border mb-3' },
        node('div', { class: 'card-body text-break' }, node('h3', { class: 'h6' }, title), ...children));
    async function call(body, path, method = 'GET', data) {
        try { return await request(`/sis/isir/${path}`, method, data); }
        catch (error) {
            if ([401, 403, 404].includes(error.status) && body.isConnected) {
                body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
            }
            throw error;
        }
    }
    function field(form, label, type = 'text') {
        const id = `isir-${++sequence}`;
        const input = node(type === 'textarea' ? 'textarea' : 'input', { id, class: 'form-control', required: true,
            ...(type === 'textarea' ? { rows: 4, maxLength: 1000 } : { type, maxLength: 191 }) });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    function sourceCard(s) {
        return card(`${L.transaction} ${s.number}`, text(`${s.given_name} ${s.family_name}`),
            text(`${L.award_year}: ${yearLabel(s.year)}`),
            text(`${L.birth_date}: ${s.birth_date}`), text(`${L.processed_on}: ${s.processed_on}`),
            ...(s.processed_at ? [text(`${L.processed_at}: ${s.processed_at}`)] : []),
            text(`${L.sai}: ${s.sai ?? L.unknown}`), text(`${L.verification}: ${s.verification || L.none}`),
            text(`${L.c_flag}: ${s.c_flag ? L.yes : L.no}`), text(`${L.rejects}: ${s.rejects.join(', ') || L.none}`),
            text(`${L.source_status}: ${s.status === 'Processed' ? L.processed : L.action_required}`),
            text(`${L.reference}: ${s.source_reference}`));
    }
    async function open(back = () => {}, after = null) {
        const body = ui.open(L.title);
        body.append(button(L.back_workspace, back, 'arrow-left'), text(L.intro),
            card(L.server_intake, text(L.server_help)), node('div', { 'aria-live': 'polite' }));
        const r = await call(body, after ? `?after=${encodeURIComponent(after)}` : '');
        if (!body.isConnected) return;
        for (const item of r.items) body.append(card(`${item.given_name} ${item.family_name}`,
            text(`${yearLabel(item.year)} · ${L.transaction} ${item.latest}`),
            text(item.matched ? L.matched : L.unmatched), text(L[item.disposition]),
            button(L.view, () => show(item.id, () => open(back, after)), 'person-vcard')));
        if (!r.items.length) body.append(text(L.empty));
        if (r.next_after) body.append(button(L.more, () => open(back, r.next_after), 'chevron-right'));
    }
    async function show(id, back) {
        const body = ui.open(L.record);
        body.append(button(L.back_queue, back, 'arrow-left'));
        const r = await call(body, `${encodeURIComponent(id)}/`);
        if (!body.isConnected) return;
        const state = r.state, latest = state.transactions[state.latest];
        body.append(text(L.intro), sourceCard(latest));
        const person = state.person;
        body.append(card(L.person, person ? text(`${person.institutional_id} · ${person.given_name} ${person.family_name}`) : text(L.unmatched),
            text(L[state.disposition])));
        if (ui.can('sis:isir:review')) {
            const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                button(person ? L.rematch : L.match, () => decision(r, 'matched', () => show(id, back)), 'person-check'));
            if (person) controls.append(button(L.remove_match, () => decision(r, 'unmatched', () => show(id, back)), 'person-dash'));
            controls.append(button(L.review, () => decision(r, 'reviewed', () => show(id, back)), 'journal-check'));
            body.append(controls);
        }
        const corrections = node('details', { class: 'card card-body bg-white mb-3' }, node('summary', { class: 'fw-semibold' }, L.transactions));
        for (const s of Object.values(state.transactions).sort((a, b) => b.number - a.number)) corrections.append(sourceCard(s));
        const history = node('details', { class: 'card card-body bg-white' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const event of r.history) history.append(card(`${event.version} · ${L[event.action]}`,
            text(`${event.recorded_at} · ${L.actor}: ${event.actor_id}`), text(event.reason),
            ...(event.action === 'matched' ? [text(`${event.data.institutional_id} · ${event.data.given_name} ${event.data.family_name}`)] : []),
            ...(event.action === 'reviewed' ? [text(L[event.data.disposition])] : [])));
        body.append(corrections, history);
    }
    function decision(r, action, back) {
        const body = ui.open(action === 'matched' ? L.match : action === 'unmatched' ? L.remove_match : L.review);
        body.append(button(L.back_record, back, 'arrow-left'), text(action === 'matched' ? L.match_help :
            action === 'unmatched' ? L.remove_help : L.review_help),
            sourceCard(r.state.transactions[r.state.latest]));
        const form = node('form', { class: 'card card-body bg-white border mb-3' });
        let choice, verified = null;
        if (action === 'matched') {
            choice = field(form, L.institutional_id);
            const id = `isir-${++sequence}`;
            verified = node('input', { id, type: 'checkbox', class: 'form-check-input', required: true });
            form.append(node('div', { class: 'form-check mb-3' }, verified,
                node('label', { for: id, class: 'form-check-label' }, L.verified)));
        } else if (action === 'unmatched') {
            choice = { value: 'remove' };
            form.append(text(L.remove_help));
        } else {
            const id = `isir-${++sequence}`;
            const s = r.state.transactions[r.state.latest];
            const flagged = !r.state.person || s.c_flag || s.rejects.length || s.verification || s.status !== 'Processed' || s.sai === null;
            choice = node('select', { id, required: true, class: 'form-select' },
                node('option', { value: '' }, L.choose),
                ...['needs_followup', 'reviewed', 'excluded'].map(value => node('option',
                    { value, disabled: value === 'reviewed' && Boolean(flagged) }, L[value])));
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.disposition), choice));
        }
        const reason = field(form, L.reason, 'textarea');
        form.append(node('p', { class: 'form-text' }, L.private_help));
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.preview),
            preview = node('div', { 'aria-live': 'polite' });
        let revision = 0, proof = null;
        const invalidate = () => { ++revision; proof = null; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.append(submit); body.append(form, preview);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const at = revision, data = { version: r.version, action, choice: choice.value, reason: reason.value, verified: verified?.checked || false };
                const review = await call(body, `${encodeURIComponent(r.id)}/review/`, 'POST', data);
                if (!body.isConnected || at !== revision) return;
                proof = { ...data, operation_id: review.operation_id, review_token: review.review_token };
                const d = review.proposal.data;
                const confirm = button(L.confirm, async () => {
                    if (!proof) return;
                    const grant = proof;
                    try { await call(body, `${encodeURIComponent(r.id)}/confirm/`, 'POST', grant); invalidate(); if (body.isConnected) await back(); }
                    catch (error) { invalidate(); throw error; }
                }, 'check2-circle');
                preview.replaceChildren(card(L.preview, text(action === 'matched' ?
                    `${d.institutional_id} · ${d.given_name} ${d.family_name}` : action === 'unmatched' ? L.unmatched : L[d.disposition]),
                    text(`${L.award_year}: ${yearLabel(r.state.transactions[r.state.latest].year)}`),
                    text(review.proposal.reason), text(L.confirm_help)), confirm);
                confirm.focus();
            }, submit);
        });
    }
    return { open };
};
