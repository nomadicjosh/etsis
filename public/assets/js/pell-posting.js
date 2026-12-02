/* Private reviewed account credits. No notice, bank transfer or federal submission occurs in this drawer. */
window.createPellPosting = ui => {
    'use strict';
    const { node, request, openDrawer } = ui;
    let t = ui.labels, base = '/sis/pell-disbursements/', recipient = false, restoring = false, reissuing = false, returning = false, voiding = false;
    const money = minor => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(Number(minor) / 100);
    const text = value => node('p', { class: 'mb-2 text-break' }, String(value));
    const details = rows => node('dl', { class: 'text-break' }, ...rows.flatMap(([label, value]) => [node('dt', {}, label), node('dd', {}, String(value))]));
    let root = null, epoch = 0, busy = null, sequence = 0, student, year, back, context, cash, pending, returnControl;
    const valid = (view, ticket) => view === root && view.isConnected && epoch === ticket;
    const query = extra => new URLSearchParams({ student_id: student, year, ...extra });
    const actionPath = () => voiding ? 'check-voids/' : restoring ? 'restorations/' : reissuing ? 'reissues/' : returning ? 'program-returns/' : '';
    function message(value) {
        const status = root?.querySelector('[data-pell-posting-status]');
        if (status) { status.textContent = value; if (value) status.focus(); }
    }
    const button = (label, run, primary = false) => node('button', {
        type: 'button', class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'} me-2 mb-2`, onclick: () => work(run)
    }, label);
    async function work(run) {
        if (!root?.isConnected || busy === root) return;
        const view = root; busy = view; view.setAttribute('aria-busy', 'true');
        view.querySelectorAll('button').forEach(control => { control.disabled = true; });
        try { await run(); }
        catch (error) {
            if (view !== root || !view.isConnected) return;
            if ([401, 403].includes(error.status)) {
                ++epoch; context = null; cash = null; pending = null;
                frame(t.title); message(t.denied);
            } else {
                message((error.fields || []).map(f => f.message).join(' ') || error.message || t.failure);
            }
        } finally {
            if (busy === view) busy = null;
            view.removeAttribute('aria-busy');
            if (view === root) view.querySelectorAll('button').forEach(control => { control.disabled = false; });
        }
    }
    function frame(title) {
        root.replaceChildren(node('h3', { class: 'h5 text-break', tabindex: '-1' }, title), text(t.intro),
            node('p', { id: `pell-posting-status-${++sequence}`, 'data-pell-posting-status': '', role: 'status',
                'aria-live': 'polite', tabindex: '-1', class: 'text-break' }));
        const previous = button(t.back, back); previous.dataset.pellPostingNavigation = ''; root.append(previous);
        returnControl = previous;
        root.querySelector('h3').focus();
    }
    function navigation(hidden) {
        // The workspace can promote the return control into its separate task-navigation bar.
        if (returnControl?.isConnected) returnControl.hidden = hidden;
        root.querySelectorAll('[data-pell-posting-navigation]').forEach(control => { control.hidden = hidden; });
    }
    function field(parent, label, type = 'text', options = {}) {
        const id = `pell-posting-${++sequence}`;
        const input = node(type === 'textarea' ? 'textarea' : 'input', {
            ...(type === 'textarea' ? { rows: '3' } : { type }), id, class: 'form-control', required: true,
            autocomplete: 'off', ...options
        });
        parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    function select(parent, label, choices, options = {}) {
        const id = `pell-posting-${++sequence}`, input = node('select', { id, class: 'form-select', required: true, ...options },
            node('option', { value: '' }, t.choose), ...choices.map(c => node('option', { value: c.value, disabled: c.disabled === true }, c.label)));
        parent.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    function check(parent, label, required = true) {
        const id = `pell-posting-${++sequence}`, input = node('input', { type: 'checkbox', id, class: 'form-check-input', required });
        parent.append(node('div', { class: 'form-check mb-3' }, input, node('label', { for: id, class: 'form-check-label' }, label)));
        return input;
    }
    function section(parent, label) {
        const block = node('fieldset', { class: 'border rounded p-3 mb-3', style: 'min-width:0' },
            node('legend', { class: 'float-none w-auto h6 px-1 text-break' }, label));
        parent.append(block); return block;
    }
    function amount(parent, label, maximum, value = '') {
        const input = field(parent, label, 'text', { inputmode: 'decimal', maxlength: '12', pattern: '(0|[1-9][0-9]{0,7})(\\.[0-9]{1,2})?' });
        input.value = value; input.dataset.maximum = String(maximum); return input;
    }
    function minor(input, positive = false) {
        const reject = () => {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', root.querySelector('[data-pell-posting-status]').id);
            throw new Error(t.amount_invalid);
        };
        if (!/^(0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/.test(input.value)) reject();
        const [whole, cents = ''] = input.value.split('.'), value = Number(whole) * 100 + Number(cents.padEnd(2, '0'));
        if (!Number.isSafeInteger(value) || value > Number(input.dataset.maximum) || (positive && value < 1)) reject();
        return value;
    }
    async function load() {
        if (recipient) return loadPayments();
        return loadEditor();
    }
    async function loadEditor() {
        const view = root, ticket = ++epoch; pending = null; cash = null; context = null; frame(t.title);
        const result = await request(`${base}context/?${query()}`);
        if (!valid(view, ticket)) return;
        context = result;
        const refresh = button(t.refresh, load); refresh.dataset.pellPostingNavigation = '';
        root.append(details([[t.year, `${year}–${String(year + 1).slice(-2)}`], [t.posted_on, context.posted_on],
            [t.timezone, context.timezone], ...recipient ? [] : [[t.annual, money(context.annual_minor)]]]), refresh);
        const choose = node('form', { 'data-pell-posting-navigation': '' }), editor = node('div'); root.append(choose, editor);
        const period = select(choose, t.period, context.periods.map(p => ({ value: p.source_id,
            label: `${p.starts_on} – ${p.ends_on}${recipient ? '' : ` · ${money(p.remaining_minor)}`}${p.issue ? ` · ${t.issues[p.issue]}` : ''}`, disabled: p.issue != null })));
        choose.append(node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.load_sources));
        period.addEventListener('change', () => { ++epoch; pending = null; cash = null; editor.replaceChildren(); });
        choose.addEventListener('submit', event => {
            event.preventDefault(); if (!choose.reportValidity()) return;
            work(async () => {
                const current = ++epoch, selected = period.value; editor.replaceChildren(); pending = null;
                const result = await request(`${base}${recipient ? 'context' : 'cash-context'}/?${query({ source_id: selected })}`);
                if (!valid(view, current) || selected !== period.value) return;
                if (result.version !== context.version) throw new Error(t.changed);
                cash = result; buildEditor(editor, selected);
            });
        });
    }
    function buildEditor(host, source) {
        const form = node('form'), review = node('div', { tabindex: '-1' }); host.replaceChildren(form, review);
        const qualifiers = new Set(), values = {}, reissueFlags = {}, choices = [], lots = [], restoredLots = [], creditRows = [];
        const qualify = (parent, key, labels, target) => { const input = check(parent, labels[key]); qualifiers.add(input); target[key] = input; return input; };
        form.append(text(t.cash_help), text(`${t.account_balance}: ${money(cash.balance_minor)}`));
        if (reissuing) form.append(details([[t.reissue_original, context.predecessor_id],
            [t.reissue_on, context.reissue_on], [t.original_timezone, context.original_timezone],
            [t.retry_due_on, context.retry_due_on], ...(context.unclaimed_due_on ? [[t.unclaimed_due_on, context.unclaimed_due_on]] : [])]), text(t.reissue_help));
        const credit = amount(form, t.amount, restoring ? context.original_minor - context.restored_minor : (reissuing || returning) ? context.available_minor : recipient ? 2000000000 : Math.min(99999999, context.periods.find(p => p.source_id === source).remaining_minor));
        if (voiding) { credit.value = (context.original_minor / 100).toFixed(2); credit.readOnly = true; }
        const targets = recipient ? context.assets : context.counterparts;
        const counterpart = select(form, t.counterpart, targets.items.map(item => ({ value: item.id, label: `${item.code} · ${item.title}` })));
        if (voiding && targets.items.length) { counterpart.value = targets.items[0].id; counterpart.disabled = true; }
        if (!targets.items.length) form.append(text(t.no_counterparts));
        let next = targets.next_after;
        const more = button(t.more_counterparts, async () => {
            if (!next) return;
            const view = root, ticket = epoch, page = await request(`${base}${recipient ? 'assets' : 'counterparts'}/?${query({ after: next })}`);
            if (!valid(view, ticket) || !form.isConnected) return;
            for (const item of page.items) if (![...counterpart.options].some(o => o.value === item.id)) {
                counterpart.append(node('option', { value: item.id }, `${item.code} · ${item.title}`));
            }
            next = page.next_after; more.hidden = !next;
        }); more.hidden = !next; form.append(more);
        const method = recipient && !restoring && !returning ? select(form, t.method, Object.entries(t.methods).map(([value, label]) => ({ value, label }))) : null;
        const reference = recipient ? field(form, t.reference, 'text', { maxlength: '200' }) : null;
        if (recipient) form.append(text(t.reference_help));
        const actualOn = (restoring || returning) ? field(form, returning ? t.program_on : t.restore_on, 'date', { min: context.original_on, max: context.original_today }) : null;
        const unclaimedOn = voiding ? field(form, t.unclaimed_on, 'date', { min: context.original_on, max: context.original_today }) : null;
        const voidMethod = voiding ? select(form, t.void_method, Object.entries(t.void_methods).map(([value, label]) => ({ value, label }))) : null;
        const policyKnown = voiding ? check(form, t.void_policy_known, false) : null;
        const policyOn = voiding ? field(form, t.void_policy_on, 'date', { min: context.original_on, max: context.unclaimed_due_on, disabled: true }) : null;
        if (voiding) {
            policyOn.parentElement.hidden = true;
            policyKnown.addEventListener('change', () => { policyOn.disabled = !policyKnown.checked; policyOn.parentElement.hidden = !policyKnown.checked; });
            actualOn.addEventListener('change', () => { unclaimedOn.max = actualOn.value || context.original_today; });
        }
        const transfer = returning ? field(form, t.program_transfer, 'text', { maxlength: '200' }) : null;
        const grant = returning ? field(form, t.program_grant, 'text', { maxlength: '200' }) : null;
        const settlementKnown = returning ? check(form, t.program_settled_known, false) : null;
        const settledOn = returning ? field(form, t.program_settled_on, 'date', { min: context.original_on, max: context.original_today, disabled: true }) : null;
        if (returning) {
            settledOn.parentElement.hidden = true;
            settlementKnown.addEventListener('change', () => { settledOn.disabled = !settlementKnown.checked; settledOn.parentElement.hidden = !settlementKnown.checked; });
            actualOn.addEventListener('change', () => { settledOn.min = actualOn.value || context.original_on; });
        }
        const notice = section(form, t.notice); notice.hidden = recipient;
        const noticeDate = field(notice, t.notice_date, 'date', { max: context.posted_on, disabled: recipient });
        const knownTime = check(notice, t.precise_known, false), timing = node('div', { hidden: true }); notice.append(timing, text(t.notice_help));
        const noticeTime = field(timing, t.notice_time, 'text', { maxlength: '8', disabled: true,
            placeholder: t.time_format, pattern: '([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]' });
        const offsets = Array.from({ length: 105 }, (_, n) => n * 15 - 720).map(minutes => {
            const absolute = Math.abs(minutes), value = `${minutes < 0 ? '-' : '+'}${String(Math.floor(absolute / 60)).padStart(2, '0')}:${String(absolute % 60).padStart(2, '0')}`;
            return { value, label: `UTC${value}` };
        });
        const offset = select(timing, t.notice_offset, offsets, { disabled: true });
        knownTime.addEventListener('change', () => { timing.hidden = !knownTime.checked; noticeTime.disabled = offset.disabled = !knownTime.checked; });
        const noticeRef = field(notice, t.notice_reference, 'text', { maxlength: '200' });
        const noticeQualified = qualify(notice, 'qualified', { qualified: t.notice_qualified }, {});
        const funding = field(form, t.funding_reference, 'text', { maxlength: '200', disabled: recipient });
        if (recipient) {
            funding.parentElement.hidden = true;
            notice.querySelectorAll('input,select,textarea').forEach(control => { control.disabled = true; });
        }
        const requirements = field(form, t.requirements_reference, 'text', { maxlength: '200' });
        const inventory = section(form, t.inventory);
        for (const entry of cash.entries) {
            const block = section(inventory, t.types[entry.type]);
            block.append(text(`${t.entry_reference}: ${entry.id}`), text(`${t.actual_net}: ${money(entry.net_minor)}`));
            if (entry.type === 'charge') {
                choices.push({ entry, control: amount(block, t.allowable, entry.net_minor) });
            } else if (entry.known_title_iv !== null) {
                block.append(text(entry.known_title_iv ? t.known_title_iv : t.known_other)); choices.push({ entry });
            } else {
                choices.push({ entry, control: select(block, t.classification, [{ value: 'true', label: t.title_iv }, { value: 'false', label: t.other }]) });
            }
        }
        const lotSection = section(form, t.lots), lotRows = node('div'); lotSection.append(text(t.lots_help), lotRows);
        function addLot(lot = null) {
            const candidate = lot?.candidate === true;
            const block = section(lotRows, candidate ? t.reissue_original_lot : lot ? t.retained_lot : t.new_lot), known = lot !== null;
            const date = field(block, t.created_on, 'date', { max: context.posted_on, readOnly: known });
            date.value = lot?.created_on || '';
            const value = amount(block, t.lot_amount, candidate ? lot.amount_minor : lot?.outstanding_minor ?? 2000000000,
                candidate ? '' : lot ? (lot.outstanding_minor / 100).toFixed(2) : '');
            if (lot) block.append(text(`${t.due_on}: ${lot.due_on}`), text(t.retained_help));
            if (candidate) block.append(text(t.reissue_candidate));
            const allocation = recipient && !restoring ? amount(block, t.allocate, returning ? Math.min(candidate ? lot.amount_minor : lot?.outstanding_minor || 0, context.original_allocations.find(row => row.id === lot?.id)?.amount_minor || 0) : reissuing ?
                candidate ? lot.amount_minor : Math.min(lot?.outstanding_minor || 0, context.allocations[lot?.id] || 0) : lot?.outstanding_minor ?? 2000000000, '0.00') : null;
            const row = { block, id: lot?.id, date, value, known, allocation }; lots.push(row);
            if (!known) block.append(button(t.remove_lot, () => { lots.splice(lots.indexOf(row), 1); block.remove(); invalidate(); }));
            return row;
        }
        for (const lot of cash.lots) addLot(lot);
        if (reissuing || returning) for (const lot of (returning ? context.original_allocations : context.available_lots) || []) {
            if (!cash.lots.some(current => current.id === lot.id)) addLot({ ...lot, candidate: true });
        }
        lotSection.append(button(t.add_lot, async () => {
            if (cash.entries.length + lots.length + 2 > 1000) throw new Error(t.inventory_limit);
            const view = root, ticket = epoch, generated = await request('/sis/ui/operation-id/');
            if (!valid(view, ticket) || !form.isConnected) return;
            const row = addLot(); row.id = generated.id; invalidate(); row.date.focus();
        }));
        if (recipient && !restoring) lotSection.append(text(t.allocation_help));
        if (restoring) {
            const restored = section(form, t.restore_allocations); restored.append(text(t.restore_allocation_help));
            for (const lot of context.original_allocations) {
                const block = section(restored, t.retained_lot);
                block.append(details([[t.entry_reference, lot.id], [t.created_on, lot.created_on], [t.due_on, lot.due_on]]));
                restoredLots.push({ id: lot.id, restored: amount(block, t.restore_allocation, lot.amount_minor, '0.00'),
                    reinstated: amount(block, t.restore_reinstated, lot.amount_minor, '0.00') });
            }
        }
        if (returning) {
            if (!context.credit_choices.length) form.append(text(t.program_no_credit));
            for (const row of context.credit_choices) {
                const block = section(form, t.program_credit);
                block.append(details([[t.entry_reference, row.id], [t.posted_on, row.posted_on],
                    [t.program_credit_available, money(row.available_minor)], [t.counterpart, `${row.counterpart.code} · ${row.counterpart.title}`]]));
                creditRows.push({ id: row.id, value: amount(block, t.program_credit_amount, row.available_minor, '0.00') });
            }
        }
        const cashRef = field(form, t.cash_reference, 'text', { maxlength: '200' });
        const cashFlags = {}, cashQualification = section(form, t.cash_qualification);
        for (const key of Object.keys(t.cash_flags)) qualify(cashQualification, key, t.cash_flags, cashFlags);
        const qualifications = section(form, t.qualifications);
        for (const key of Object.keys(t.flags)) qualify(qualifications, key, t.flags, values);
        if (reissuing) {
            const qualification = section(form, t.reissue_title);
            for (const key of Object.keys(t.reissue_flags)) qualify(qualification, key, t.reissue_flags, reissueFlags);
        }
        const reason = field(form, t.reason, 'textarea', { maxlength: '1000' });
        const submit = node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.review); form.append(submit);
        function invalidate(event) {
            ++epoch; pending = null; review.replaceChildren();
            event?.target?.removeAttribute('aria-invalid'); event?.target?.removeAttribute('aria-describedby');
            if (!qualifiers.has(event?.target)) for (const input of qualifiers) input.checked = false;
            message('');
        }
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            work(async () => {
                const view = root, ticket = ++epoch, draft = {
                    student_id: student, year, version: context.version, account_version: cash.account_version,
                    account_id: cash.account_id, source_id: source, amount_minor: minor(credit, true), counterpart_id: counterpart.value,
                    notice: { sent_on: noticeDate.value, sent_at: knownTime.checked ? `${noticeDate.value}T${noticeTime.value}${offset.value}` : null,
                        reference: noticeRef.value, award_minor: context.annual_minor, qualified: noticeQualified.checked },
                    funding_reference: funding.value, requirements_reference: requirements.value,
                    qualifications: Object.fromEntries(Object.entries(values).map(([key, control]) => [key, control.checked])),
                    cash: { credits: [], charges: [], cash_payments: [], lots: [], reference: cashRef.value,
                        qualifications: Object.fromEntries(Object.entries(cashFlags).map(([key, control]) => [key, control.checked])) }, reason: reason.value
                };
                if (recipient) {
                    delete draft.account_id; delete draft.counterpart_id; delete draft.notice; delete draft.funding_reference;
                    draft.reference = reference.value; draft.asset_id = counterpart.value; draft.allocations = [];
                    if (restoring) {
                        delete draft.source_id; draft.payment_id = context.payment_id; draft.on = actualOn.value; draft.reinstated = [];
                        if (voiding) { draft.unclaimed_on = unclaimedOn.value; draft.void_method = voidMethod.value;
                            draft.policy_due_on = policyKnown.checked ? policyOn.value : null; }
                        for (const lot of restoredLots) {
                            const actual = minor(lot.restored), owed = minor(lot.reinstated);
                            if (actual) draft.allocations.push({ id: lot.id, amount_minor: actual });
                            if (owed) draft.reinstated.push({ id: lot.id, amount_minor: owed });
                        }
                    } else if (returning) {
                        delete draft.source_id; draft.payment_id = context.payment_id; draft.award_version = context.award_version;
                        draft.on = actualOn.value; draft.settled_on = settlementKnown.checked ? settledOn.value : null;
                        draft.transfer_reference = transfer.value; draft.grant_reference = grant.value;
                        draft.credit_allocations = creditRows.map(row => ({ id: row.id, amount_minor: minor(row.value) })).filter(row => row.amount_minor > 0);
                        for (const lot of lots) { const value = minor(lot.allocation); if (value) draft.allocations.push({ id: lot.id, amount_minor: value }); }
                    } else {
                        draft.method = method.value;
                        if (reissuing) draft.reissue = { payment_id: context.predecessor_id, version: context.predecessor_version,
                            qualifications: Object.fromEntries(Object.entries(reissueFlags).map(([key, control]) => [key, control.checked])) };
                        for (const lot of lots) {
                            const value = minor(lot.allocation);
                            if (value) draft.allocations.push({ id: lot.id, amount_minor: value });
                        }
                    }
                }
                for (const { entry, control } of choices) {
                    if (entry.type === 'charge') draft.cash.charges.push({ id: entry.id, allowable_minor: minor(control) });
                    else draft.cash[entry.type === 'payment' ? 'credits' : 'cash_payments'].push({ id: entry.id,
                        title_iv: entry.known_title_iv ?? control.value === 'true' });
                }
                for (const lot of lots) {
                    const value = minor(lot.value, !lot.known);
                    if (value) draft.cash.lots.push({ id: lot.id, created_on: lot.date.value, outstanding_minor: value });
                }
                const result = await request(`${base}${actionPath()}review/`, 'POST', draft);
                if (!valid(view, ticket) || !form.isConnected) return;
                pending = { payload: { ...draft, operation_id: result.operation_id, review_token: result.review_token }, proposal: result.proposal };
                navigation(true);
                form.hidden = true; renderReview();
            });
        });
        function renderReview() {
            const current = pending;
            const edit = () => {
                if (pending !== current) return;
                navigation(false);
                form.hidden = false; invalidate(); credit.focus();
            };
            const confirm = async () => {
                if (pending !== current) return;
                const view = root;
                try {
                    const receipt = await request(`${base}${actionPath()}confirm/`, 'POST', current.payload);
                    const saved = await request(recipient ? `${base}?${query()}` : `/sis/pell-awards/?${query()}`);
                    if (view !== root || !view.isConnected || pending !== current) return;
                    ++epoch; pending = null; cash = null; frame(t.saved);
                    root.append(details([[t.amount, money(current.payload.amount_minor)], [t.posted_on, current.proposal.action.posted_on],
                        [t.receipt, receipt.event_id], ...recipient ? [] : [[t.paid, money(saved.summary.paid_minor)], [t.remaining, money(saved.summary.reserved_minor)]]]));
                    if (recipient || saved.summary.reserved_minor > 0) root.append(button(t.another, load));
                } catch (error) {
                    if (view === root && view.isConnected && pending === current && ![401, 403].includes(error.status)) {
                        current.uncertain = !error.status || error.status >= 500 || current.uncertain;
                        if (current.uncertain) renderReview();
                        else edit();
                    }
                    throw error;
                }
            };
            const checkSaved = async () => {
                const view = root, saved = await request(recipient ? `${base}?${query()}` : `/sis/pell-awards/?${query()}`);
                if (view !== root || !view.isConnected || pending !== current) return;
                const status = review.querySelector('[data-pell-posting-current]');
                status.replaceChildren(...recipient ? saved.items.map(paymentCard) : [text(`${t.paid}: ${money(saved.summary.paid_minor)}`), text(`${t.remaining}: ${money(saved.summary.reserved_minor)}`)], text(t.receipt_help));
                status.focus();
            };
            review.replaceChildren(node('h4', { class: 'h5 text-break' }, t.review), text(current.uncertain ? t.uncertain : t.confirm_help),
                preview(current.proposal.action, current.payload), text(current.payload.reason), button(current.uncertain ? t.retry : t.confirm, confirm, true),
                button(current.uncertain ? t.check_saved : t.edit, current.uncertain ? checkSaved : edit),
                node('div', { 'data-pell-posting-current': '', tabindex: '-1' }));
            review.focus();
        }
    }
    function sourcePreview(input) {
        const inventory = node('details', { class: 'border rounded p-3 mb-3' }, node('summary', { class: 'fw-semibold' }, t.review_inventory));
        for (const entry of cash.entries) {
            const choice = input.cash[entry.type === 'charge' ? 'charges' : entry.type === 'payment' ? 'credits' : 'cash_payments'].find(row => row.id === entry.id);
            inventory.append(details([[t.entry_reference, entry.id], [t.types[entry.type], money(entry.net_minor)],
                [entry.type === 'charge' ? t.allowable : t.classification,
                    entry.type === 'charge' ? money(choice.allowable_minor) : choice.title_iv ? t.title_iv : t.other]]));
        }
        return inventory;
    }
    function preview(action, input) {
        if (returning) return node('section', { class: 'border rounded p-3 mb-3' }, details([
            [t.amount, money(action.amount_minor)], [t.program_on, action.on], [t.program_settled_on, action.settled_on || t.program_settled_unknown],
            [t.posted_on, action.posted_on], [t.program_due, action.return_due_on], [t.program_timeliness, t.program_timing[action.timeliness]],
            [t.reference, action.reference], [t.program_transfer, action.transfer_reference], [t.program_grant, action.grant_reference],
            [t.counterpart, `${action.asset.code} · ${action.asset.title}`], [t.program_after_title_iv, money(action.cash_after.title_iv_net_minor)],
            [t.before_outstanding, money(action.cash_before.outstanding_minor)], [t.after_outstanding, money(action.cash_after.outstanding_minor)]]),
            text(t.program_pending), sourcePreview(input),
            ...action.credit_allocations.map(row => details([[t.program_credit, row.id], [t.program_credit_amount, money(row.amount_minor)],
                [t.counterpart, `${row.counterpart.code} · ${row.counterpart.title}`]])),
            ...action.allocations.map(row => details([[t.entry_reference, row.id], [t.allocate, money(row.amount_minor)]])),
            ...action.cash_after.lots.map(lot => details([[t.created_on, lot.created_on], [t.lot_amount, money(lot.outstanding_minor)], [t.due_on, lot.due_on]])));
        if (restoring) return node('section', { class: 'border rounded p-3 mb-3' }, details([
            [t.amount, money(action.amount_minor)], [t.restore_on, action.on], [t.posted_on, action.posted_on],
            [t.reference, action.reference], [t.counterpart, `${action.asset.code} · ${action.asset.title}`],
            ...(voiding ? [[t.unclaimed_on, action.unclaimed_on], [t.void_method, t.void_methods[action.void_method]],
                [t.program_due, action.return_due_on], [t.void_policy_on, action.policy_due_on || t.void_policy_unknown]] : []),
            [t.requirements_reference, action.requirements_reference], [t.cash_reference, input.cash.reference],
            [t.before_outstanding, money(action.cash_before.outstanding_minor)], [t.after_outstanding, money(action.cash_after.outstanding_minor)]]),
            sourcePreview(input), ...action.allocations.map(a => details([[t.entry_reference, a.id], [t.restore_allocation, money(a.amount_minor)],
                [t.restore_reinstated, money(action.reinstated.find(r => r.id === a.id)?.amount_minor || 0)]])),
            ...action.cash_after.lots.map(lot => details([[t.created_on, lot.created_on], [t.lot_amount, money(lot.outstanding_minor)], [t.due_on, lot.due_on]])));
        if (recipient) return node('section', { class: 'border rounded p-3 mb-3' }, details([
            [t.amount, money(action.amount_minor)], [t.posted_on, action.posted_on], [t.method, t.methods[action.method]],
            [t.reference, action.reference], [t.counterpart, `${action.asset.code} · ${action.asset.title}`],
            [t.requirements_reference, action.requirements_reference], [t.cash_reference, input.cash.reference],
            ...(action.reissue ? [[t.reissue_original, action.reissue.payment_id], [t.reissue_on, action.reissue.on],
                [t.retry_due_on, action.reissue.retry_due_on], ...(action.reissue.unclaimed_due_on ? [[t.unclaimed_due_on, action.reissue.unclaimed_due_on]] : [])] : []),
            [t.before_outstanding, money(action.cash_before.outstanding_minor)],
            [t.after_outstanding, money(action.cash_after.outstanding_minor)], [t.overdue, money(action.cash_after.overdue_minor)]]), sourcePreview(input),
            ...action.allocations.map(a => details([[t.entry_reference, a.id], [t.allocate, money(a.amount_minor)]])),
            ...action.cash_after.lots.map(lot => details([[t.created_on, lot.created_on], [t.lot_amount, money(lot.outstanding_minor)], [t.due_on, lot.due_on]])));
        const b = action.cash_before, a = action.cash_after;
        const period = context.periods.find(p => p.source_id === input.source_id);
        const inventory = sourcePreview(input);
        return node('section', { class: 'border rounded bg-white p-3 mb-3' }, details([
            [t.period, `${period.starts_on} – ${period.ends_on}`], [t.account_reference, input.account_id],
            [t.remaining_period, money(period.remaining_minor - action.amount_minor)], [t.annual, money(action.notice.award_minor)],
            [t.amount, money(action.amount_minor)], [t.posted_on, action.posted_on], [t.counterpart, `${action.counterpart.code} · ${action.counterpart.title}`],
            [t.notice_date, action.notice.sent_on], [t.notice_time, action.notice.sent_at ?? t.precise_unknown], [t.notice_reference, action.notice.reference],
            [t.funding_reference, action.funding_reference], [t.requirements_reference, action.requirements_reference], [t.cod_due, action.cod_reporting_due_on],
            [t.before_title_iv, money(b.title_iv_net_minor)], [t.allowable_total, money(a.allowable_charges_minor)], [t.after_title_iv, money(a.title_iv_net_minor)],
            [t.before_outstanding, money(b.outstanding_minor)], [t.after_outstanding, money(a.outstanding_minor)],
            [t.cash_reference, input.cash.reference], [t.due_on, a.due_on ?? t.none], [t.overdue, money(a.overdue_minor)]
        ]), inventory, ...a.lots.map(lot => details([[t.created_on, lot.created_on], [t.lot_amount, money(lot.outstanding_minor)], [t.due_on, lot.due_on]])));
    }
    function paymentCard(p) {
        const c = { ...ui.labels, ...ui.cashLabels };
        const block = section(node('div'), c.statuses[p.status]);
        block.append(details([[c.amount, money(p.amount_minor)], [c.method, c.methods[p.method]], [c.issued_on, p.issued_on],
            ...p.timezone ? [[c.original_timezone, p.timezone]] : [],
            ...['received_on', 'failed_on', 'pickup_due_on', 'unclaimed_due_on', 'retry_due_on'].filter(key => p[key]).map(key => [c[key], p[key]])]));
        if (p.voided_minor > 0) block.append(text(`${c.voided_minor}: ${money(p.voided_minor)}`),
            details([[c.unclaimed_on, p.unclaimed_on], [c.voided_on, p.voided_on]]));
        if (p.status === 'unclaimed_pending_return') block.append(text(c.void_pending));
        if (p.restored_minor > 0) block.append(text(`${c.restored_minor}: ${money(p.restored_minor)}`));
        if (p.reissued_minor > 0) block.append(text(`${c.reissued_minor}: ${money(p.reissued_minor)}`));
        if (p.program_reduced_minor > 0) block.append(text(`${c.program_reduced_minor}: ${money(p.program_reduced_minor)}`));
        for (const original of p.program_returns || []) {
            const bank = original.bank, labels = c.bank;
            block.append(text(original.cod_reconciliation_current === true ? c.cod_current
                : original.cod_reconciliation_current === false ? c.cod_stale : c.cod_pending));
            if (original.cod_reconciled_on) block.append(details([[c.cod_on, original.cod_reconciled_on]]));
            if (p.version < 32 && original.cod_reconciliation_current !== true &&
                ['sis:aid:exchange:read', 'sis:aid:exchange:submit', 'sis:aid:exchange:resolve'].every(ui.can)) {
                block.append(button(c.cod_open, () => {
                    const selectedStudent = student, selectedYear = year, selectedBack = back;
                    return ui.returnCod.open({ student: selectedStudent, year: selectedYear, payment_id: p.id,
                        return_id: original.id }, () => open(selectedStudent, selectedYear, selectedBack, true));
                }));
            }
            const start = (kind, attemptId) => {
                const selectedStudent = student, selectedYear = year, selectedBack = back;
                return ui.returnBank.open({ student: selectedStudent, year: selectedYear, payment_id: p.id,
                    return_id: original.id, attempt_id: attemptId, kind }, () => open(selectedStudent, selectedYear, selectedBack, true));
            };
            block.append(details(['current_attempt_minor', 'settled_minor', 'failed_unrecovered_minor', 'held_minor']
                .map(key => [labels[key], money(bank[key])])));
            for (const attempt of bank.attempts) {
                const item = section(node('div'), labels.attempt);
                item.append(details([[labels.initiated_on, attempt.on], [labels.amount, money(attempt.amount_minor)],
                    ...(attempt.settled_on ? [[labels.settled_on, attempt.settled_on]] : []),
                    ...(attempt.failed_on ? [[labels.failed_on, attempt.failed_on]] : []),
                    [labels.recovered_minor, money(attempt.recovered_minor)]]));
                if (p.version < 32) {
                    if (!attempt.settled_on && !attempt.never_debited) item.append(button(labels.kinds.return_bank_settled, () => start('return_bank_settled', attempt.id)));
                    if (!attempt.failed_on) item.append(button(labels.kinds.return_bank_failed, () => start('return_bank_failed', attempt.id)));
                    if (attempt.failed_on && attempt.amount_minor > attempt.recovered_minor) item.append(button(labels.kinds.return_bank_recovered, () => start('return_bank_recovered', attempt.id)));
                }
                block.append(item);
            }
            if (p.version < 32 && bank.held_minor > 0) block.append(button(labels.kinds.return_bank_retry, () => start('return_bank_retry', null)));
        }
        if (p.is_reissue) block.append(text(c.reissue_record));
        if (p.reissue_of) block.append(details([[c.reissue_original, p.reissue_of]]));
        if (p.reference) block.append(text(`${c.reference}: ${p.reference}`));
        if (p.status === 'reconciliation_required') block.append(text(c.reconcile));
        if (p.history?.length) {
            const history = node('details', { class: 'mb-3' }, node('summary', {}, c.history));
            for (const h of p.history) {
                history.append(details([[c.outcome_kind, c.outcomes[h.kind]], [c.outcome_on, h.on],
                ...(h.reference !== null ? [[c.outcome_reference, h.reference]] : []),
                ...(h.reason !== null ? [[c.outcome_reason, h.reason]] : []), [h.kind.startsWith('return_bank_') ? c.bank.receipt : h.kind === 'void_check' ? c.void_receipt : h.kind === 'restore' ? c.restore_receipt : h.kind === 'return_program' ? c.program_receipt : c.receipt, h.event_id],
                ...(h.kind === 'void_check' ? [[c.unclaimed_on, h.unclaimed_on], [c.void_method, c.void_methods[h.void_method]],
                    [c.program_due, h.return_due_on], [c.void_policy_on, h.policy_due_on || c.void_policy_unknown]] : []),
                ...(h.posted_on && h.posted_on !== h.on ? [[c.posted_on, h.posted_on]] : []),
                ...(h.amount_minor ? [[h.kind.startsWith('return_bank_') ? c.bank.amount : h.kind === 'void_check' ? c.voided_minor : h.kind === 'link_reissue' ? c.reissued_minor : h.kind === 'return_program' ? c.program_reduced_minor : c.types[h.kind === 'restore' ? 'payment' : 'refund'], money(h.amount_minor)]] : [])]));
                if (h.kind === 'reconcile_cod' && h.reference === null) history.append(text(c.cod_notes_restricted));
            }
            block.append(history);
        }
        return block;
    }
    function cashLabels(restore = false, reissue = false, program = false, voidCheck = false) {
        recipient = true; restoring = restore || voidCheck; reissuing = reissue; returning = program; voiding = voidCheck; t = { ...ui.labels, ...ui.cashLabels };
        if (restore) Object.assign(t, { title: t.restore_title, intro: t.restore_intro, amount: t.restore_amount,
            counterpart: t.restore_asset, reference: t.restore_reference, reference_help: t.restore_reference_help,
            requirements_reference: t.restore_requirements, reason: t.restore_reason, review: t.restore_review,
            confirm: t.restore_confirm, confirm_help: t.restore_intro, retry: t.restore_retry, edit: t.restore_edit,
            saved: t.restore_saved, receipt: t.restore_receipt, flags: t.restore_flags,
            before_outstanding: t.restore_before, after_outstanding: t.restore_after });
        if (reissue) Object.assign(t, { title: t.reissue_title, intro: t.reissue_intro, amount: t.reissue_amount,
            reason: t.reissue_reason, review: t.reissue_review, confirm: t.reissue_confirm,
            confirm_help: t.reissue_intro, retry: t.reissue_retry, edit: t.reissue_edit,
            saved: t.reissue_saved, receipt: t.reissue_receipt });
        if (voidCheck) Object.assign(t, { title: t.void_title, intro: t.void_intro, amount: t.void_amount,
            counterpart: t.void_asset, reference: t.void_reference, reference_help: t.void_reference_help,
            restore_on: t.void_on, restore_allocation: t.void_allocation,
            restore_allocations: t.void_allocations, restore_allocation_help: t.void_allocation_help,
            requirements_reference: t.void_requirements, reason: t.void_reason, review: t.void_review,
            confirm: t.void_confirm, confirm_help: t.void_pending, retry: t.void_retry, edit: t.void_edit,
            saved: t.void_saved, receipt: t.void_receipt, flags: t.void_flags,
            before_outstanding: t.restore_before, after_outstanding: t.restore_after });
        if (program) Object.assign(t, { title: t.program_title, intro: t.program_intro, amount: t.program_amount,
            counterpart: t.program_asset, reference: t.program_reference, reference_help: t.program_reference_help,
            requirements_reference: t.program_requirements, allocate: t.program_allocate, reason: t.program_reason,
            review: t.program_review, confirm: t.program_confirm, retry: t.program_retry, edit: t.program_edit,
            saved: t.program_saved, receipt: t.program_receipt, confirm_help: t.program_pending, flags: t.program_flags });
    }
    async function loadCheckVoid(payment) {
        cashLabels(false, false, false, true); const view = root, ticket = ++epoch; pending = null; context = null; cash = null; frame(t.title);
        const result = await request(`${base}check-voids/context/?${query({ payment_id: payment.id })}`);
        if (!valid(view, ticket)) return;
        context = cash = result;
        root.append(details([[t.posted_on, result.posted_on], [t.timezone, result.timezone],
            [t.original_timezone, result.original_timezone], [t.unclaimed_due_on, result.unclaimed_due_on],
            ...(result.pickup_due_on ? [[t.pickup_due_on, result.pickup_due_on]] : [])]));
        const host = node('div'); root.append(host); buildEditor(host, result.source_id);
    }
    async function loadRestoration(payment) {
        cashLabels(true); const view = root, ticket = ++epoch; pending = null; context = null; cash = null; frame(t.title);
        const result = await request(`${base}restorations/context/?${query({ payment_id: payment.id })}`);
        if (!valid(view, ticket)) return;
        context = cash = result;
        root.append(details([[t.posted_on, result.posted_on], [t.timezone, result.timezone], [t.original_timezone, result.original_timezone]]));
        const host = node('div'); root.append(host); buildEditor(host, result.source_id);
    }
    async function loadReissue(payment) {
        cashLabels(false, true); const view = root, ticket = ++epoch; pending = null; context = null; cash = null; frame(t.title);
        const result = await request(`${base}reissues/context/?${query({ payment_id: payment.id })}`);
        if (!valid(view, ticket)) return;
        context = cash = result;
        root.append(details([[t.posted_on, result.posted_on], [t.timezone, result.timezone]]));
        const host = node('div'); root.append(host); buildEditor(host, result.source_id);
    }
    async function loadProgramReturn(payment) {
        cashLabels(false, false, true); const view = root, ticket = ++epoch; pending = null; context = null; cash = null; frame(t.title);
        const result = await request(`${base}program-returns/context/?${query({ payment_id: payment.id })}`);
        if (!valid(view, ticket)) return;
        context = cash = result;
        root.append(details([[t.posted_on, result.posted_on], [t.timezone, result.timezone],
            [t.original_timezone, result.original_timezone], [t.program_due, result.return_due_on]]));
        const host = node('div'); root.append(host); buildEditor(host, result.source_id);
    }
    async function loadPayments() {
        cashLabels(false);
        const view = root, ticket = ++epoch; pending = null; context = null; cash = null; frame(t.title);
        const result = await request(`${base}?${query()}`);
        if (!valid(view, ticket)) return;
        if (result.paid_revision_pending) root.append(text(t.paid_revision_pending));
        if (result.program_reduced_minor > 0) root.append(details([[t.program_gross, money(result.gross_pell_minor)],
            [t.program_reduced_minor, money(result.program_reduced_minor)], [t.program_net, money(result.net_pell_minor)]]));
        const refresh = button(t.refresh, loadPayments); refresh.dataset.pellPostingNavigation = ''; root.append(refresh);
        for (const payment of result.items) {
            const block = paymentCard(payment);
            if (payment.version < 32 && (payment.status === 'issued' || payment.status === 'received' && payment.method !== 'cash')) {
                block.append(button(t.outcome_title, () => outcomeEditor(payment)));
            }
            if (payment.version < 32 && ['issued', 'received'].includes(payment.status) && payment.method.startsWith('check_') &&
                !(payment.failed_on || payment.restored_minor || payment.voided_minor)) block.append(button(t.void_title, () => loadCheckVoid(payment)));
            if (payment.version < 32 && payment.status === 'unclaimed_pending_return' &&
                (payment.voided_minor || 0) > (payment.program_reduced_minor || 0)) block.append(button(t.program_title, () => loadProgramReturn(payment)));
            if (payment.version < 32 && payment.status === 'reconciliation_required' && payment.amount_minor > (payment.restored_minor || 0)) {
                block.append(button(t.restore_title, () => loadRestoration(payment)));
            }
            if (result.version < 64 && payment.version < 32 &&
                ['reconciliation_required', 'restored_pending_resolution'].includes(payment.status) &&
                (payment.restored_minor || 0) > (payment.reissued_minor || 0) + (payment.program_reduced_minor || 0)) {
                if (!result.paid_revision_pending) block.append(button(t.reissue_title, () => loadReissue(payment)));
                block.append(button(t.program_title, () => loadProgramReturn(payment)));
            }
            root.append(block);
        }
        if (!result.items.length) root.append(text(t.empty));
        if (!result.paid_revision_pending && result.version < 64 && !result.items.some(p => ['reconciliation_required', 'restored_pending_resolution', 'unclaimed_pending_return', 'program_return_bank_reconciliation'].includes(p.status))) root.append(button(t.new_payment, loadEditor));
    }
    function outcomeEditor(payment) {
        ++epoch; pending = null; frame(t.outcome_title); root.append(paymentCard(payment), text(t.outcome_help));
        const form = node('form'), review = node('div', { tabindex: '-1' }); root.append(form, review);
        const choices = payment.status === 'issued' ? ['received', 'failed', ...(payment.pickup_due_on ? ['mailed'] : [])] : ['failed'];
        const kind = select(form, t.outcome_kind, choices.map(value => ({ value, label: t.outcomes[value] })));
        const on = field(form, t.outcome_on, 'date', { min: payment.issued_on });
        const reference = field(form, t.outcome_reference, 'text', { maxlength: '200' });
        const reason = field(form, t.outcome_reason, 'textarea', { maxlength: '1000' });
        const qualified = check(form, t.outcome_qualified);
        form.append(node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.outcome_review));
        function invalidate(event) {
            ++epoch; pending = null; review.replaceChildren(); message('');
            if (event?.target !== qualified) qualified.checked = false;
        }
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            work(async () => {
                const view = root, ticket = ++epoch, draft = { student_id: student, year, payment_id: payment.id, version: payment.version,
                    action: { kind: kind.value, on: on.value, reference: reference.value, qualified: qualified.checked }, reason: reason.value };
                const result = await request(`${base}outcome/review/`, 'POST', draft);
                if (!valid(view, ticket) || !form.isConnected) return;
                pending = { payload: { ...draft, operation_id: result.operation_id, review_token: result.review_token }, summary: result.proposal.summary };
                navigation(true);
                form.hidden = true; render();
            });
        });
        function render() {
            const current = pending;
            const edit = () => {
                if (pending !== current) return;
                navigation(false);
                form.hidden = false; invalidate(); kind.focus();
            };
            const confirm = async () => {
                if (pending !== current) return;
                const view = root;
                try {
                    const receipt = await request(`${base}outcome/confirm/`, 'POST', current.payload);
                    if (view !== root || !view.isConnected || pending !== current) return;
                    ++epoch; pending = null; frame(t.outcome_saved);
                    root.append(details([[t.receipt, receipt.event_id]]), button(t.another, loadPayments));
                } catch (error) {
                    if (view === root && view.isConnected && pending === current && ![401, 403].includes(error.status)) {
                        current.uncertain = !error.status || error.status >= 500 || current.uncertain;
                        if (current.uncertain) render(); else edit();
                    }
                    throw error;
                }
            };
            review.replaceChildren(node('h4', { class: 'h5' }, t.outcome_review), text(current.uncertain ? t.uncertain : t.outcome_help),
                paymentCard(current.summary), details([[t.outcome_kind, t.outcomes[current.payload.action.kind]],
                    [t.outcome_on, current.payload.action.on], [t.outcome_reference, current.payload.action.reference], [t.outcome_reason, current.payload.reason]]),
                button(current.uncertain ? t.outcome_retry : t.outcome_confirm, confirm, true),
                ...current.uncertain ? [] : [button(t.edit, edit)]);
            review.focus();
        }
    }
    function open(studentId, awardYear, returnToAward, cashMode) {
        ++epoch; recipient = cashMode; restoring = false; reissuing = false; returning = false; voiding = false; t = cashMode ? { ...ui.labels, ...ui.cashLabels } : ui.labels;
        base = cashMode ? '/sis/pell-cash/' : '/sis/pell-disbursements/';
        student = studentId; year = awardYear; back = returnToAward;
        context = null; cash = null; pending = null;
        const host = openDrawer(t.title); root = node('div', cashMode ? { 'data-pell-cash': '' } : { 'data-pell-posting': '' }); host.append(root);
        return work(load);
    }
    return { open: (studentId, awardYear, returnToAward) => open(studentId, awardYear, returnToAward, false),
        openCash: (studentId, awardYear, returnToAward) => open(studentId, awardYear, returnToAward, true) };
};
