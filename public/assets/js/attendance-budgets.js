window.createAttendanceBudgets = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = `${ui.staff ? '/sis' : '/portal/api'}/attendance-budgets/`;
    const keys = ['tuition', 'fees', 'books', 'housing', 'food', 'transportation', 'personal', 'dependent_care', 'disability', 'loan_fees', 'licensing'];
    let serial = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = s => node('p', { class: 'text-break mb-2' }, String(s));
    const card = (title, ...items) => node('section', { class: 'card bg-white border mb-3' }, node('div', { class: 'card-body text-break' },
        node('h3', { class: 'h6' }, title), ...items));
    const format = currency => new Intl.NumberFormat(undefined, { style: 'currency', currency });
    const factor = currency => 10 ** format(currency).resolvedOptions().maximumFractionDigits;
    const money = (minor, currency) => format(currency).format(minor / factor(currency));
    const allowed = p => ui.staff && ui.can(p);
    function needDetails(n) {
        if (!n) return node('div');
        const values = node('dl', { class: 'row mb-2' });
        for (const key of ['coa_minor', 'effective_sai_minor', 'assistance_minor', 'remaining_need_minor', 'remaining_coa_minor', 'assistance_above_cost_minor']) {
            if (n.result[key] !== undefined) values.append(node('dt', { class: 'col-7 fw-normal text-break' }, L[key]),
                node('dd', { class: 'col-5 text-end text-break' }, money(n.result[key], 'USD')));
        }
        return card(L.need_title, text(`${L.funding_program}: ${L[n.funding_program]}`),
            text(`${L.program}: ${n.program.code} · ${n.program.title}`), text(`${L.reviewed_on}: ${n.reviewed_on}`),
            ...(n.source ? [text(`${L.isir_source}: ${n.source.year} · ${L.transaction} ${n.source.number}`),
                text(`${L.sai_minor}: ${n.source.sai}`)] : []), values,
            ...(n.assistance ? n.assistance.map(a => text(`${a.label}: ${money(a.minor, 'USD')}`)) : []),
            ...(n.coa_reference ? [text(`${L.coa_reference}: ${n.coa_reference}`),
                text(`${L.assistance_reference}: ${n.assistance_reference}`)] : []), text(L.need_help));
    }
    async function call(body, path = '', method = 'GET', data) {
        try { return await request(base + path, method, data); }
        catch (error) {
            if ([401, 403, 404].includes(error.status) && body.isConnected) body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
            throw error;
        }
    }
    function details(d) {
        const costs = node('dl', { class: 'row mb-2' });
        for (const key of keys) costs.append(node('dt', { class: 'col-7 fw-normal text-break' }, L[key]),
            node('dd', { class: 'col-5 text-end text-break' }, money(d.costs[key], d.currency)));
        return card(d.name, text(`${L.year}: ${d.year}–${String(d.year + 1).slice(-2)}`), text(`${L.term}: ${d.term.code}`),
            text(`${L.period}: ${d.term.starts_on} – ${d.term.ends_on}`), text(d.active ? L.active : L.inactive), costs,
            node('p', { class: 'fw-semibold' }, `${L.total}: ${money(keys.reduce((s, k) => s + d.costs[k], 0), d.currency)}`), needDetails(d.need_review));
    }
    function ownerList(account, back) {
        const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
            node, request, task, labels: L, prefix: base,
        });
        const scope = ui.account;
        const body = ui.open(L.title);
        const label = value => typeof value === 'string' && value.trim() !== '' && value.length <= 500;
        const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            && Number.isFinite(Date.parse(value));
        const total = d => keys.reduce((sum, key) => sum + d.costs[key], 0);
        const needKeys = ['coa_minor', 'assistance_minor', 'remaining_need_minor', 'remaining_coa_minor', 'assistance_above_cost_minor'];
        const minor = value => Number.isSafeInteger(value) && value >= 0;
        const validNeed = n => n === undefined || (n && ['fseog', 'fws', 'direct_subsidized'].includes(n.funding_program)
            && label(n.program?.code) && label(n.program?.title) && date(n.reviewed_on)
            && needKeys.every(key => minor(n.result?.[key])));
        const valid = (d, version) => d?.version === version && typeof d.recorded_at === 'string'
            && d.recorded_at.length <= 40 && Number.isFinite(Date.parse(d.recorded_at))
            && label(d.name) && Number.isInteger(d.year) && d.year >= 1900 && d.year <= 9998
            && typeof d.active === 'boolean' && d.currency === scope.currency && d.term?.id === scope.term_id
            && label(d.term.code) && date(d.term.starts_on) && date(d.term.ends_on) && d.term.starts_on <= d.term.ends_on
            && keys.every(key => minor(d.costs?.[key]) && d.costs[key] <= 99999999)
            && d.total_minor > 0 && d.total_minor <= 999999999 && d.total_minor === total(d) && validNeed(d.need_review);
        const row = r => id(r?.id) && r.account_id === account && Number.isInteger(r.current?.version)
            && r.current.version >= 1 && r.current.version <= 64 && valid(r.current, r.current.version);
        // Project only the published owner need fields. Never render additional source or staff metadata.
        const ownerDetails = d => details({ ...d, need_review: d.need_review && {
            funding_program: d.need_review.funding_program, program: d.need_review.program,
            reviewed_on: d.need_review.reviewed_on, result: Object.fromEntries(needKeys.map(key => [key, d.need_review.result[key]])),
        } });
        const readList = (source = first(), selected = null) => {
            const v = view(body, back, L.back_account);
            const load = (target = source, focus = null) => {
                const query = new URLSearchParams({ account_id: account, ...(target.after ? { after: target.after } : {}) });
                return v.run(`?${query}`, r => r?.account_id === account && page(r.items, r.next_after, target, row, true),
                    r => {
                        v.content.replaceChildren(text(L.help), ...r.items.flatMap(item => [ownerDetails(item.current),
                            v.button(L.view, () => readBudget(item.id, target), false, { 'data-owner-billing-row': item.id })]),
                        ...(r.items.length ? [] : [text(L.empty)]));
                        navigation(v, target, r.next_after, load);
                        focusRow(v, focus, L.owner_missing);
                    }, () => load(target, focus));
            };
            v.start(() => load(source, selected));
        };
        function comparison(entry, earlier) {
            if (!earlier) return text(L.first_revision);
            const changes = [...keys.map(key => [L[key], earlier.costs[key], entry.costs[key]]),
                [L.total, earlier.total_minor, entry.total_minor]].filter(([, before, after]) => before !== after);
            const list = node('dl', { class: 'mb-2' });
            for (const [name, before, after] of changes) {
                list.append(node('dt', {}, name),
                    node('dd', { class: 'text-break' },
                        `${L.earlier_amount} ${money(before, entry.currency)} · ${L.revised_amount} ${money(after, entry.currency)}`));
            }
            return card(L.changes, ...(changes.length ? [list] : [text(L.no_cost_changes)]),
                ...(entry.active === earlier.active ? [] : [text(entry.active ? L.restored : L.withdrawn)]));
        }
        function readBudget(budget, source) {
            const v = view(body, () => readList(source, budget), L.back_budgets);
            const load = () => v.run(`${budget}/`, r => row(r) && r.id === budget && Array.isArray(r.history)
                && r.history.length === r.current.version && r.history.every((d, i) => valid(d, i + 1) && d.year === r.current.year)
                && JSON.stringify(r.current) === JSON.stringify(r.history.at(-1))
                && (r.need_source_current === undefined || typeof r.need_source_current === 'boolean'), r => {
                const history = node('details', { class: 'card card-body bg-white border mt-3' },
                    node('summary', { class: 'fw-semibold' }, L.history));
                for (let i = r.history.length - 1; i >= 0; i--) {
                    const entry = r.history[i];
                    history.append(node('section', { class: 'mt-3' },
                        node('h3', { class: 'h6' }, `${L.revision} ${entry.version} · ${entry.recorded_at.slice(0, 10)}`),
                        comparison(entry, r.history[i - 1]), ownerDetails(entry)));
                }
                v.content.replaceChildren(text(L.help), ownerDetails(r.current),
                    ...(r.current.active && r.need_source_current === false
                        ? [node('p', { class: 'alert alert-warning', role: 'status' }, L.need_changed)] : []), history);
                v.controls.replaceChildren(v.button(L.owner_refresh, load));
                v.say(L.owner_loaded);
                v.status.focus();
            }, load);
            v.start(load);
        }
        if (id(account) && scope?.id === account && id(scope.term_id) && /^[A-Z]{3}$/.test(scope.currency)) readList();
        else view(body).deny(false);
    }
    async function list(account = null, back = () => {}, after = null, choose = false, old = null) {
        if (!ui.staff) return ownerList(account, back);
        const body = ui.open(account && !choose ? L.title : L.presets);
        body.append(button(choose ? (old ? L.back_budget : L.back_budgets) : account ? L.back_account : L.back_workspace, back, 'arrow-left'), text(L.help));
        const qs = new URLSearchParams();
        if (account) qs.set('account_id', account);
        if (after) qs.set('after', after);
        if (choose) qs.set('choices', '1');
        const r = await call(body, `?${qs}`);
        if (!body.isConnected) return;
        const again = () => list(account, back, after, choose, old);
        if (ui.staff && !choose) {
            if (!account && allowed('sis:aid:costs:manage')) body.append(button(L.create, () => edit(null, null, null, again), 'plus-circle'));
            if (account && allowed('sis:aid:costs:assign')) body.append(button(L.assign, () => list(account, again, null, true), 'calculator'));
        }
        if (!r.items.length) body.append(text(L.empty));
        for (const item of r.items) {
            const d = ui.staff ? item.definition : item.current;
            body.append(details(d), choose ? button(L.choose, () => edit(account, item, old, back), 'check2-circle') :
                button(L.view, () => show(item.id, again), 'eye'));
        }
        if (r.next_after) body.append(button(L.next, () => list(account, back, r.next_after, choose, old), 'chevron-right'));
    }
    async function show(id, back) {
        const body = ui.open(L.title); body.append(button(L.back_budgets, back, 'arrow-left'), text(L.help));
        const r = await call(body, `${encodeURIComponent(id)}/`);
        if (!body.isConnected) return;
        const d = ui.staff ? r.definition : r.current, again = () => show(id, back);
        body.append(details(d));
        if (d.active && r.need_source_current === false) body.append(node('p', { class: 'alert alert-warning', role: 'status' }, L.need_changed));
        if (r.need_restricted) body.append(text(L.need_restricted));
        if (ui.staff) {
            if (d.kind === 'preset' && allowed('sis:aid:costs:manage')) body.append(button(L.edit, () => edit(null, r, null, again), 'pencil-square'));
            if (d.kind === 'student' && allowed('sis:aid:costs:assign')) {
                body.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                    ...(!r.need_restricted ? [button(L.adjust, () => list(d.account_id, again, null, true, r), 'pencil-square')] : [])));
                if (d.active && !r.need_restricted) body.append(button(L.withdraw, () => edit(d.account_id, null, r, again, true), 'x-circle'));
            }
            if (d.preset) body.append(card(L.source, text(`${d.preset.definition.name} · ${d.preset.version}`)),
                ...(d.adjustment_reference ? [text(d.adjustment_reference)] : []));
        }
        const history = node('details', { class: 'card card-body bg-white border mt-3' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const item of [...r.history].reverse()) {
            const entry = ui.staff ? item.definition : item;
            history.append(details(entry), text(`${item.version} · ${item.recorded_at}`));
            if (ui.staff) history.append(text(item.reason), ...(entry.adjustment_reference ? [text(entry.adjustment_reference)] : []));
        }
        body.append(history);
    }
    function field(form, label, value = '', type = 'text', required = true) {
        const id = `attendance-${++serial}`, input = node(type === 'textarea' ? 'textarea' : 'input', { id,
            class: 'form-control', required, ...(type === 'textarea' ? { rows: 3, maxLength: 1000 } : { type, maxLength: 120 }), value });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input)); return input;
    }
    function needEditor(form, body, account, year, saved, costFields) {
        const generation = { pursuits: 0, isir: 0 };
        const id = `attendance-${++serial}`, enabled = node('input', { id, type: 'checkbox', class: 'form-check-input', checked: !!saved?.need_review });
        form.append(node('div', { class: 'form-check mb-3' }, enabled, node('label', { for: id, class: 'form-check-label' }, L.need_enable)));
        const section = node('fieldset', { class: 'border rounded bg-white p-3 mb-3', style: 'min-width: 0' }, node('legend', { class: 'float-none w-auto h6' }, L.need_title), text(L.need_help), text(L.need_scope)); form.append(section);
        const select = (label, values = []) => {
            const key = `attendance-${++serial}`, c = node('select', { id: key, class: 'form-select', required: true }, node('option', { value: '' }, L.need_choose),
                ...values.map(value => node('option', { value }, L[value])));
            section.append(node('div', { class: 'mb-3' }, node('label', { for: key, class: 'form-label' }, label), c)); return c;
        };
        const funding = select(L.funding_program, ['fseog', 'fws', 'direct_subsidized']); funding.value = saved?.need_review?.funding_program || '';
        const pursuit = select(L.pursuit), source = select(L.isir_source);
        if (saved?.need_review) {
            const n = saved.need_review;
            pursuit.append(node('option', { value: n.pursuit_id }, `${n.program.code} · ${n.program.title}`)); pursuit.value = n.pursuit_id;
            source.append(node('option', { value: n.source.id }, `${n.source.year}–${n.source.year + 1} · ${L.transaction} ${n.source.number} · SAI ${n.source.sai}`)); source.value = n.source.id;
        }
        const loadControls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }); section.append(loadControls);
        const loadNote = node('p', { class: 'small text-body-secondary', role: 'status' }); section.append(loadNote);
        async function load(kind, after = null) {
            const at = ++generation[kind];
            const r = await call(body, `need-sources/?${new URLSearchParams({ account_id: account, year: String(year), kind, ...(after ? { after } : {}) })}`);
            if (!body.isConnected || !enabled.checked || at !== generation[kind]) return;
            const c = kind === 'pursuits' ? pursuit : source;
            for (const item of r.items) {
                const option = [...c.options].find(o => o.value === item.id) || node('option', { value: item.id });
                option.disabled = kind === 'isir' && (item.disposition !== 'reviewed' || item.sai === null);
                option.textContent = kind === 'pursuits' ? `${item.program.code} · ${item.status}` :
                    `${item.year}–${item.year + 1} · ${L.transaction} ${item.number} · SAI ${item.sai ?? L.unavailable} · ${item.disposition === 'reviewed' ? L.reviewed_source : L.review_needed}`;
                if (!option.parentElement) c.append(option);
            }
            qualified.checked = false; form.dispatchEvent(new Event('input', { bubbles: true }));
            loadNote.textContent = r.items.length ? '' : kind === 'pursuits' ? L.no_pursuits : L.no_isir;
            if (r.next_after) { const more = button(kind === 'pursuits' ? L.more_pursuits : L.more_isir, async () => { await load(kind, r.next_after); more.remove(); }); loadControls.append(more); }
        }
        loadControls.append(button(L.load_pursuits, () => load('pursuits'), 'collection'), button(L.load_isir, () => load('isir'), 'file-earmark-check'));
        const coa = field(section, L.coa_reference, saved?.need_review?.coa_reference || ''); coa.maxLength = 100;
        const assistanceReference = field(section, L.assistance_reference, saved?.need_review?.assistance_reference || ''); assistanceReference.maxLength = 100;
        const rows = [], container = node('div'); section.append(container, text(L.assistance_help));
        function syncRows() { addButton.disabled = rows.length >= 40; rows.forEach((r, i) => { r.title.textContent = `${L.assistance_entry} ${i + 1}`; r.remove.setAttribute('aria-label', `${L.remove_assistance} ${i + 1}`); }); }
        function add(item = {}) {
            if (rows.length >= 40) return;
            const box = node('fieldset', { class: 'border rounded bg-white p-3 mb-3', style: 'min-width: 0' }), title = node('legend', { class: 'float-none w-auto h6' }); box.append(title);
            const label = field(box, L.assistance_label, item.label || ''), amount = field(box, L.assistance_amount, item.minor === undefined ? '' : (item.minor / 100).toFixed(2));
            label.maxLength = 120; amount.inputMode = 'decimal';
            const row = { box, title, label, amount }; row.remove = button(L.remove_assistance, () => { rows.splice(rows.indexOf(row), 1); box.remove(); syncRows(); qualified.checked = false; form.dispatchEvent(new Event('input', { bubbles: true })); }, 'trash');
            row.remove.className = 'btn btn-outline-danger'; box.append(row.remove); rows.push(row); container.append(box); syncRows();
        }
        const addButton = button(L.add_assistance, () => { add(); qualified.checked = false; form.dispatchEvent(new Event('input', { bubbles: true })); }, 'plus-circle'); section.append(addButton);
        for (const item of saved?.need_review?.assistance || []) add(item);
        const qualifiedId = `attendance-${++serial}`, qualified = node('input', { id: qualifiedId, type: 'checkbox', class: 'form-check-input', required: true });
        section.append(node('div', { class: 'form-check mt-3' }, qualified, node('label', { for: qualifiedId, class: 'form-check-label' }, L.need_attest)));
        function sync() { ++generation.pursuits; ++generation.isir; section.hidden = !enabled.checked; for (const c of section.querySelectorAll('input,select')) c.disabled = !enabled.checked; qualified.checked = false; }
        enabled.addEventListener('change', sync); sync();
        for (const c of Object.values(costFields)) c.addEventListener('input', () => { qualified.checked = false; });
        section.addEventListener('input', e => { if (e.target !== qualified) qualified.checked = false; });
        section.addEventListener('change', e => { if (e.target !== qualified) qualified.checked = false; });
        return () => {
            if (!enabled.checked) return saved?.need_review ? { need_removed: true } : {};
            return { need_enabled: true, pursuit_id: pursuit.value, source_id: source.value, funding_program: funding.value,
                coa_reference: coa.value, assistance_reference: assistanceReference.value, need_qualified: qualified.checked,
                assistance: rows.map(r => { const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(r.amount.value.trim());
                    if (!match) throw new Error(L.invalid_amount); const minor = Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'));
                    if (!Number.isSafeInteger(minor) || minor > 99999999) throw new Error(L.invalid_amount);
                    return { label: r.label.value, minor }; }) };
        };
    }
    async function edit(account, preset, old, back, withdraw = false) {
        const body = ui.open(withdraw ? L.withdraw : account ? L.adjust : L.create);
        body.append(button(account ? (old ? L.back_budget : L.back_budgets) : preset ? L.back_budget : L.back_standard, back, 'arrow-left'), text(L.help), text(account ? L.student_help : L.scope_help));
        const d = preset?.definition, saved = old?.definition;
        const form = node('form', { class: 'card card-body bg-white border mb-3', autocomplete: 'off' });
        let name, year, currency, term;
        if (!account) {
            name = field(form, L.name, d?.name || '');
            year = field(form, L.year, d?.year || '', 'number'); year.min = 1900; year.max = 9998;
            currency = field(form, L.currency, d?.currency || 'USD'); currency.maxLength = 3; currency.pattern = '[A-Z]{3}';
            if (d) { year.readOnly = true; currency.readOnly = true; term = { value: d.term.id }; form.append(text(`${L.term}: ${d.term.code}`)); }
            else {
                const id = `attendance-${++serial}`;
                term = node('select', { id, class: 'form-select', required: true }, node('option', { value: '' }, L.choose_term));
                form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.term), term));
                async function more(after = null) {
                    const r = await call(body, `terms/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
                    if (!body.isConnected) return;
                    for (const t of r.items) term.append(node('option', { value: t.id }, t.code));
                    if (r.next_after) { const next = button(L.next, async () => { await more(r.next_after); next.remove(); }); form.append(next); }
                }
                await more(); if (!body.isConnected) return;
            }
        } else {
            body.append(details(withdraw ? saved : d));
            currency = { value: (withdraw ? saved : d).currency };
        }
        const initial = saved?.costs || d?.costs || Object.fromEntries(keys.map(k => [k, 0]));
        const fields = {}, grid = node('div', { class: 'row g-3 mb-3' });
        for (const key of keys) {
            const cell = node('div', { class: 'col-12 col-md-6' });
            fields[key] = field(cell, L[key], String(initial[key] / factor(currency.value)));
            fields[key].inputMode = 'decimal'; fields[key].readOnly = withdraw;
            grid.append(cell);
        }
        form.append(grid, text(L.precision));
        let reference = null;
        if (account && !withdraw) { reference = field(form, L.reference, saved?.adjustment_reference || '', 'text', false); reference.maxLength = 100; form.append(text(L.reference_help)); }
        const needValues = account && !withdraw && currency.value === 'USD' && allowed('sis:isir:read') ?
            needEditor(form, body, account, d.year, saved, fields) : () => ({});
        let active = null;
        if (!account) {
            const id = `attendance-${++serial}`;
            active = node('input', { id, type: 'checkbox', class: 'form-check-input', checked: d?.active ?? true });
            form.append(node('div', { class: 'form-check mb-3' }, active, node('label', { for: id, class: 'form-check-label' }, L.availability)));
        }
        if (withdraw) form.append(text(L.withdraw_help));
        const reason = field(form, L.reason, '', 'textarea'); form.append(text(L.no_tax));
        const preview = node('div', { 'aria-live': 'polite' }), submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
        form.append(submit); body.append(form, preview);
        let generation = 0, proof = null;
        const invalidate = () => { ++generation; proof = null; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        for (const input of Object.values(fields)) input.addEventListener('input', () => input.setCustomValidity(''));
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const at = generation, f = factor(currency.value), digits = Math.log10(f), costs = [];
                for (const key of keys) {
                    const v = fields[key].value.trim(), match = /^(\d+)(?:\.(\d+))?$/.exec(v);
                    const minor = match && (match[2]?.length || 0) <= digits ? Number(match[1]) * f + Number((match[2] || '').padEnd(digits, '0')) : NaN;
                    if (!Number.isSafeInteger(minor) || minor < 0 || minor > 99999999) { fields[key].setCustomValidity(L.invalid_amount); fields[key].reportValidity(); return; }
                    costs.push({ component: key, minor });
                }
                const input = { ...needValues(), id: account ? old?.id || null : preset?.id || null, version: account ? old?.version || 0 : preset?.version || 0,
                    account_id: account, costs, reason: reason.value, active: account ? !withdraw : active.checked };
                if (account) Object.assign(input, { preset_id: withdraw ? saved.preset.id : preset.id,
                    adjustment_reference: withdraw ? saved.adjustment_reference : reference.value.trim() || null });
                else Object.assign(input, { name: name.value, year: Number(year.value), currency: currency.value, term_id: term.value });
                const r = await call(body, 'review/', 'POST', input);
                if (!body.isConnected || generation !== at) return;
                proof = { ...input, id: r.proposal.id, operation_id: r.operation_id, review_token: r.review_token };
                const confirm = button(L.confirm, async () => {
                    if (!proof) return;
                    try { const result = await call(body, 'confirm/', 'POST', proof); invalidate(); if (body.isConnected) await show(result.id, back); }
                    catch (error) { invalidate(); throw error; }
                }, 'check2-circle');
                preview.replaceChildren(details(r.proposal.definition), text(r.proposal.reason), confirm); confirm.focus();
            }, submit);
        });
    }
    return { list, show };
};
