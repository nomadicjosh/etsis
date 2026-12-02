window.createPellPaidAllocation = ui => {
    'use strict';
    const { node, request, openDrawer, labels: t } = ui;
    const base = '/sis/pell-awards/paid-allocation/';
    const money = value => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(value / 100);
    const text = value => node('p', { class: 'text-break' }, String(value));
    const details = rows => node('dl', { class: 'text-break' }, ...rows.flatMap(([label, value]) => [
        node('dt', {}, label), node('dd', {}, String(value))]));
    const amountKeys = ['calculated_target_minor', 'rounding_target_minor', 'approved_minor', 'gross_minor', 'reduced_minor', 'net_minor',
        'excess_net_minor', 'approved_above_net_minor'];
    let root, student, year, back, context, pending, busy, navigation, refresh, epoch = 0, sequence = 0;
    const valid = (view, ticket) => view === root && view.isConnected && ticket === epoch;
    function message(value) {
        const status = root.querySelector('[data-paid-allocation-status]');
        if (status) { status.textContent = value; if (value) status.focus(); }
    }
    async function work(run) {
        const view = root; if (!view?.isConnected || busy === view) return;
        busy = view; view.setAttribute('aria-busy', 'true'); view.querySelectorAll('button').forEach(b => { b.disabled = true; });
        try { await run(); }
        catch (error) {
            if (root !== view || !view.isConnected) return;
            if ([401, 403].includes(error.status)) { ++epoch; pending = context = null; frame(); message(t.denied); }
            else {
                message((error.fields || []).map(f => f.message).join(' ') || error.message || t.failure);
                for (const f of error.fields || []) {
                    const input = typeof f.field === 'string' ? view.querySelector(`[name="${CSS.escape(f.field)}"]`) : null;
                    if (input) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby',
                        view.querySelector('[data-paid-allocation-status]').id); }
                }
            }
        } finally {
            if (busy === view) busy = null;
            view.removeAttribute('aria-busy');
            if (view === root) view.querySelectorAll('button').forEach(b => { b.disabled = false; });
        }
    }
    const button = (label, run, primary = false) => node('button', { type: 'button',
        class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'} me-2 mb-2`, onclick: () => work(run) }, label);
    function frame() {
        root.replaceChildren(node('h3', { class: 'h5', tabindex: '-1' }, t.title), text(t.intro),
            node('p', { id: `paid-allocation-status-${++sequence}`, 'data-paid-allocation-status': '', role: 'status',
                'aria-live': 'polite', tabindex: '-1', class: 'text-break' }));
        navigation = button(t.back, back); root.append(navigation); root.querySelector('h3').focus();
    }
    function preview(p) {
        return node('section', { class: 'border rounded p-3 mb-3' }, details(amountKeys.map(key => [t[key], money(p[key])])),
            ...p.periods.map(c => node('section', { class: 'border rounded p-3 my-3' },
                node('h4', { class: 'h6 text-break' }, `${c.program.title} · ${c.period.code}`),
                text(`${c.period.starts_on} – ${c.period.ends_on}`), details(amountKeys.map(key => [t[key], money(c[key])])))),
            text(t.pending));
    }
    const decimal = (value, digits, maximum, error) => {
        if (!new RegExp(`^(?:0|[1-9][0-9]{0,6})(?:\\.[0-9]{1,${digits}})?$`).test(value)) throw new Error(error);
        const [whole, part = ''] = value.split('.');
        const units = Number(BigInt(whole) * 10n ** BigInt(digits) + BigInt(part.padEnd(digits, '0')));
        if (!Number.isSafeInteger(units) || units > maximum) throw new Error(error);
        return units;
    };
    async function load() {
        const view = root, ticket = ++epoch; pending = context = null; frame();
        const result = await request(`${base}context/?${new URLSearchParams({ student_id: student, year })}`);
        if (!valid(view, ticket)) return;
        context = result;
        if (result.current_allocation) root.append(node('section', { class: 'border rounded p-3 mb-3' },
            node('h4', { class: 'h6' }, t.recorded), preview(result.current_allocation.preview)));
        refresh = button(t.refresh, load); root.append(refresh);
        if (result.version < 64) build();
    }
    function build() {
        const form = node('form'), review = node('div', { tabindex: '-1' }), flags = {}, periods = [];
        root.append(form, review);
        const field = (parent, name, label, type = 'text', maximum = 200) => {
            const id = `paid-allocation-field-${++sequence}`;
            const input = node(type === 'textarea' ? 'textarea' : 'input', { id, name, required: true,
                class: 'form-control', autocomplete: 'off', maxlength: String(maximum),
                ...(type === 'textarea' ? { rows: '3' } : { type }) });
            parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label text-break' }, label), input));
            return input;
        };
        const choose = (name, values) => {
            const id = `paid-allocation-field-${++sequence}`;
            const control = node('select', { id, name, required: true, class: 'form-select' },
                node('option', { value: '' }, t.choose), ...Object.entries(values).map(([value, label]) => node('option', { value }, label)));
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label text-break' }, t[name]), control));
            return control;
        };
        const effective = field(form, 'effective_on', t.effective_on, 'date', 10); effective.max = context.reviewed_on;
        effective.min = context.revision.effective_on;
        for (const p of context.preview.periods) {
            const block = node('fieldset', { class: 'border rounded p-3 mb-3' },
                node('legend', { class: 'h6 text-break' }, `${p.program.title} · ${p.period.code}`),
                text(`${p.period.starts_on} – ${p.period.ends_on}`), details([
                    [t.calculated_target_minor, money(p.target_minor)], [t.net_minor, money(p.net_minor)]]));
            form.append(block);
            const amount = field(block, `amount_${p.case_id}`, t.amount, 'text', 10); amount.inputMode = 'decimal';
            periods.push({ case_id: p.case_id, input: amount });
        }
        form.append(text(t.observation_help));
        const observed = field(form, 'observed_on', t.observed_on, 'date', 10);
        observed.min = observed.max = context.reviewed_on;
        const annualScope = choose('annual_scope', { other_schools_current_award_year: t.annual_scope_value });
        const lifetimeScope = choose('lifetime_scope', { excluding_this_school_current_award_year: t.lifetime_scope_value });
        const annual = field(form, 'annual_used', t.annual_used, 'text', 11); annual.inputMode = 'decimal';
        const lifetime = field(form, 'lifetime_used', t.lifetime_used, 'text', 11); lifetime.inputMode = 'decimal';
        const limit = choose('annual_limit_percent', { 100: t.ordinary, 150: t.year_round });
        const yearRoundId = `paid-allocation-field-${++sequence}`;
        const yearRound = node('input', { id: yearRoundId, name: 'year_round_qualified', type: 'checkbox', class: 'form-check-input' });
        const yearRoundBox = node('div', { class: 'form-check mb-3', hidden: true }, yearRound,
            node('label', { for: yearRoundId, class: 'form-check-label' }, t.year_round_qualified));
        form.append(yearRoundBox);
        limit.addEventListener('change', () => {
            yearRound.checked = false; yearRound.required = limit.value === '150'; yearRoundBox.hidden = !yearRound.required;
        });
        const rounding = choose('rounding', { cents: t.cents, whole_dollars: t.whole_dollars });
        form.append(text(t.rounding_help));
        const externalReference = field(form, 'external_reference', t.external_reference);
        const reference = field(form, 'reference', t.reference), reason = field(form, 'reason', t.reason, 'textarea', 1000);
        for (const [key, label] of Object.entries(t.flags)) {
            const id = `paid-allocation-field-${++sequence}`, input = node('input', {
                id, name: key, type: 'checkbox', required: true, class: 'form-check-input' });
            flags[key] = input; form.append(node('div', { class: 'form-check mb-3' }, input,
                node('label', { for: id, class: 'form-check-label' }, label)));
        }
        form.append(node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.review));
        const draft = () => JSON.stringify([...new FormData(form)]);
        let lastDraft = draft();
        const invalidate = event => {
            if (event && draft() === lastDraft) return;
            ++epoch; pending = null; review.replaceChildren(); message('');
            if (!Object.values(flags).includes(event?.target)) Object.values(flags).forEach(f => { f.checked = false; });
            if (event?.target) { event.target.removeAttribute('aria-invalid'); event.target.removeAttribute('aria-describedby'); }
            lastDraft = draft();
        };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            work(async () => {
                const view = root, ticket = ++epoch;
                const input = { student_id: student, year, version: context.version, context_id: context.context_id,
                    source_token: context.source_token, revision_id: context.revision.id, effective_on: effective.value,
                    periods: periods.map(p => ({ case_id: p.case_id, amount_minor: decimal(p.input.value, 2, 99999999, t.invalid_amount) })),
                    external: { observed_on: observed.value, annual_scope: annualScope.value, lifetime_scope: lifetimeScope.value,
                        annual_used_units: decimal(annual.value, 7, 1500000000, t.invalid_annual_percent),
                        lifetime_used_units: decimal(lifetime.value, 7, 6000000000, t.invalid_percent),
                        annual_limit_percent: Number(limit.value), year_round_qualified: yearRound.checked,
                        rounding: rounding.value, reference: externalReference.value },
                    reference: reference.value, reason: reason.value,
                    ...Object.fromEntries(Object.entries(flags).map(([key, f]) => [key, f.checked])) };
                const result = await request(`${base}review/`, 'POST', input);
                if (!valid(view, ticket) || !form.isConnected) {
                    if (view === root && view.isConnected && form.isConnected) message(t.changed);
                    return;
                }
                pending = { proposal: result.proposal, payload: { ...input, operation_id: result.operation_id,
                    review_token: result.review_token } };
                navigation.hidden = refresh.hidden = true; form.hidden = true; render();
            });
        });
        function edit() {
            navigation.hidden = refresh.hidden = false; form.hidden = false; invalidate();
            Object.values(flags).forEach(f => { f.checked = false; }); lastDraft = draft(); reference.focus();
        }
        function render() {
            const current = pending, p = current.proposal, e = p.choice.external;
            const confirm = async () => {
                const view = root; if (pending !== current) return;
                try {
                    const receipt = await request(`${base}confirm/`, 'POST', current.payload);
                    if (root !== view || !view.isConnected || pending !== current) return;
                    ++epoch; pending = context = null; frame(); root.append(text(t.saved), details([[t.receipt, receipt.event_id]]));
                } catch (error) {
                    if (root === view && view.isConnected && pending === current && ![401, 403].includes(error.status)) {
                        current.uncertain = current.uncertain || !error.status || error.status >= 500;
                        if (current.uncertain) render(); else edit();
                    }
                    throw error;
                }
            };
            review.replaceChildren(node('h4', { class: 'h5' }, t.review), text(current.uncertain ? t.uncertain : t.confirm_help),
                details([[t.effective_on, p.choice.effective_on], [t.observed_on, e.observed_on],
                    [t.annual_scope, t.annual_scope_value], [t.lifetime_scope, t.lifetime_scope_value],
                    [t.annual_used, `${(e.annual_used_units / 10000000).toFixed(7)}%`],
                    [t.lifetime_used, `${(e.lifetime_used_units / 10000000).toFixed(7)}%`],
                    [t.annual_limit_percent, `${e.annual_limit_percent}%`], [t.rounding, t[e.rounding]],
                    [t.external_reference, e.reference], [t.reference, p.choice.reference], [t.reason, p.reason]]),
                preview(p.preview), button(current.uncertain ? t.retry : t.confirm, confirm, true),
                ...current.uncertain ? [] : [button(t.edit, edit)]);
            review.focus();
        }
    }
    return { open: (selectedStudent, selectedYear, returnToAward) => {
        ++epoch; student = selectedStudent; year = selectedYear; back = returnToAward; pending = context = null;
        const host = openDrawer(t.title); root = node('div', { 'data-pell-paid-allocation': '' }); host.append(root); return work(load);
    } };
};
