window.createTuitionRefunds = function (ui) {
    "use strict";
    const { node, request, task, labels: L } = ui;
    const active = body => window.privateWorkflowActive(body);
    const views = new WeakMap();
    function controls(body) {
        if (!views.has(body)) views.set(body, window.createPrivateDecisionControls({ node, task, root: body,
            status: node("p", { role: "status", tabindex: "-1", "aria-live": "polite" }),
            onDenied: () => { body.removeAttribute("data-private-confirmation-pending"); ui.invalidate?.(body); },
        }));
        return views.get(body);
    }
    const prefix = ui.staff ? "/sis" : "/portal/api";
    const url = `${prefix}/tuition/refunds/`;
    const scale = currency => 10 ** new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits;
    const money = (minor, currency) => new Intl.NumberFormat(undefined, { style: "currency", currency }).format(minor / scale(currency));
    const button = (label, run, icon = "arrow-right") => node("button", { type: "button", class: "btn btn-outline-primary",
        onclick: e => { if (!e.currentTarget.closest("[data-private-confirmation-pending]")) task(run, e.currentTarget); } }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const actions = (...children) => node("div", { class: "d-flex flex-wrap gap-2 mb-3" }, ...children);
    const card = (title, ...children) => node("section", { class: "card bg-white border mb-3" },
        node("div", { class: "card-body text-break" }, node("h3", { class: "h6" }, title), ...children));
    const text = value => node("p", { class: "form-text" }, value);
    const facts = rows => {
        const dl = node("dl", { class: "detail-list" });
        for (const [key, value] of rows) dl.append(node("dt", {}, key), node("dd", {}, String(value)));
        return dl;
    };
    async function read(body, path, method = "GET", data, verify = () => true) {
        return controls(body).guard(async () => {
            const result = await request(url + path, method, data);
            if (!verify(result)) throw Object.assign(new Error(controls(body).labels.denied), { status: 403 });
            return result;
        });
    }
    const matchesBill = (item, source) => /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(item?.student_id)
        && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(item.term_id)
        && (!source || item.student_id === source.student_id && item.term_id === source.term_id && item.currency === source.currency);
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const label = value => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= 500;
    const amount = value => Number.isSafeInteger(value) && value >= 0;
    const date = value => typeof value === 'string' && /^\d{4}-\d\d-\d\d$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
    const policyAmount = (line, rate) => Math.floor((line.eligible_minor * rate + 5000) / 10000);
    function validProposal(line, rate) {
        if (![line.original_minor, line.eligible_minor, line.offset_minor, line.available_minor, line.minor]
            .every(part => amount(part) && part <= 2000000000)) return false;
        const target = policyAmount(line, rate);
        return line.eligible_minor <= line.original_minor && line.available_minor <= line.original_minor
            && line.offset_minor <= Math.min(target, line.original_minor - line.available_minor)
            && line.minor === Math.min(target - line.offset_minor, line.available_minor);
    }
    function validCase(value) {
        if (!['pending', 'approved', 'declined', 'not_due'].includes(value.status)
            || !label(value.student_label) || !label(value.section_label) || !date(value.effective_on)
            || !label(value.term_label) || !label(value.policy_name)
            || !date(value.anchor_on) || !amount(value.basis_points) || value.basis_points > 10000
            || !Array.isArray(value.lines) || value.lines.length > 100
            || !value.lines.every(item => label(item?.name) && validProposal(item, value.basis_points)
                && (item.invoice_id === undefined || reference(item.invoice_id))
                && (value.status === 'approved' ? amount(item.approved_minor) && item.approved_minor <= item.minor
                    : item.approved_minor === null))) return false;
        const proposed = value.lines.reduce((sum, item) => sum + item.minor, 0);
        if (!amount(proposed)) return false;
        if (value.status === 'approved') return amount(value.decision_minor)
            && value.lines.reduce((sum, item) => sum + item.approved_minor, 0) === value.decision_minor;
        return value.status === 'declined' ? value.decision_minor === 0 : value.decision_minor === null;
    }
    function breakdown(item, r) {
        return facts([
            [L.owner_invoiced, money(item.original_minor, r.currency)],
            [L.owner_eligible, money(item.eligible_minor, r.currency)],
            [L.owner_policy_amount, money(policyAmount(item, r.basis_points), r.currency)],
            ...(item.offset_minor ? [[L.owner_offset, money(item.offset_minor, r.currency)]] : []),
            ...(item.available_minor < item.original_minor
                ? [[L.owner_available, money(item.available_minor, r.currency)]] : []),
            [L.owner_line_proposed, money(item.minor, r.currency)],
            ...(r.status === 'approved' ? [[L.owner_line_approved, money(item.approved_minor, r.currency)]] : []),
        ]);
    }
    const currentCase = (body, id, original = null) => read(body, `${encodeURIComponent(id)}/`, "GET", undefined,
        r => r?.id === id && matchesBill(r, original) && (!original || r.bill_id === original.bill_id)
            && reference(r.bill_id) && /^[A-Z]{3}$/.test(r.currency) && validCase(r)
            && r.lines.every(line => reference(line.source_id) && reference(line.invoice_id))
            && new Set(r.lines.map(line => line.source_id)).size === r.lines.length);
    const currentPolicy = (body, id) => read(body, `policies/${encodeURIComponent(id)}/`, "GET", undefined,
        r => r?.id === id && amount(r.version) && settingDefinition(r.definition, null));
    const currentAssignment = (body, scope, id) => read(body, `assignment/?${new URLSearchParams({ scope, scope_id: id })}`,
        "GET", undefined, r => r?.scope === scope && r.scope_id === id && label(r.label)
            && (scope === 'account' ? [r.student_id, r.person_id, r.bill_id].every(reference) : r.bill_id === null)
            && (r.record === null || reference(r.record?.id) && amount(r.record.version)
                && settingDefinition(r.record.definition, r)));
    function review(body, form, send, describe, done, options) {
        window.mountPrivateReviewForm({ node, task, button, root: body, form, controls: controls(body), labels: L,
            send, comparison: result => [card(L.review_title, ...describe(result.definition), text(result.reason),
                ...(options?.checkSaved && result.operation_id ? [node('p', { class: 'text-break' }, L.receipt_reference + ' · ',
                    node('code', { class: 'text-body' }, result.operation_id)),
                    text(options.referenceHelp || L.receipt_help)] : []))],
            commit: proof => options.kind ? read(body, "confirm/", "POST", { review_token: proof },
                r => reference(r?.id) && r.kind === options.kind && (!options.expectedId || r.id === options.expectedId))
                : request(url + "confirm/", "POST", { review_token: proof }),
            saved: async current => { ui.notify?.(L.saved); await done(current); }, ...options,
        });
    }
    const policySources = ["term_tuition", "section_fee", "credit_fee", "term_fee"];
    function settingDefinition(definition, target) {
        if (target) return definition?.scope === target.scope && definition.scope_id === target.scope_id
            && (definition.mode === 'policy' ? reference(definition.policy_id)
                : (definition.mode === 'manual' || target.scope === 'account' && definition.mode === 'inherit')
                    && definition.policy_id === null);
        return label(definition?.name) && Array.isArray(definition.periods)
            && definition.periods.length >= 1 && definition.periods.length <= 12
            && definition.periods.every(row => Number.isSafeInteger(row?.through_day) && amount(row.basis_points)
                && row.basis_points <= 10000)
            && Array.isArray(definition.sources) && definition.sources.length > 0
            && definition.sources.every(source => policySources.includes(source));
    }
    async function settingReceipt(body, operation, target, expectedId = null, reviewed = null) {
        const scope = target?.scope ?? null, key = target?.scope_id ?? null;
        const response = await read(body, 'settings/receipt/', 'POST', {
            operation_id: operation, scope, scope_id: key,
        }, result => {
            const saved = result?.receipt;
            if (saved === null) return true;
            return saved?.operation_id === operation && saved.scope === scope && saved.scope_id === key
                && saved.student_id === (target?.student_id ?? null) && saved.person_id === (target?.person_id ?? null)
                && saved.bill_id === (target?.bill_id ?? null)
                && reference(saved.id) && (!expectedId || saved.id === expectedId)
                && saved.kind === (target ? 'assignments' : 'policies') && amount(saved.version) && saved.version > 0
                && Number.isFinite(Date.parse(saved.recorded_at))
                && saved.current?.id === saved.id && amount(saved.current.version) && saved.current.version >= saved.version
                && settingDefinition(saved.definition, target) && settingDefinition(saved.current.definition, target)
                && (!reviewed || (target ? saved.definition.mode === reviewed.mode && saved.definition.policy_id === reviewed.policy_id
                    : saved.definition.name === reviewed.name && saved.definition.sources.join() === reviewed.sources.join()
                        && saved.definition.periods.length === reviewed.periods.length
                        && saved.definition.periods.every((row, i) => row.through_day === reviewed.periods[i].through_day
                            && row.basis_points === reviewed.periods[i].basis_points)));
        });
        if (!response?.receipt) throw new Error(L.receipt_missing);
        return response.receipt;
    }
    function showSettingReceipt(saved, back) {
        const body = ui.open(L.receipt_title, saved.student_id);
        if (saved.student_id) ui.setStudentPrivacy(body, saved.student_id, saved.person_id);
        const heading = node('h3', { class: 'h5', tabindex: '-1' }, L.setting_receipt_original);
        const detail = definition => saved.scope === null
            ? [text(definition.name), text(definition.sources.map(source => L[source]).join(', ')),
                ...definition.periods.map(period => facts([
                    [L.through_day, period.through_day], [L.basis_points, period.basis_points / 100 + '%'],
                ]))]
            : [text(L[definition.mode]), ...(definition.policy_id ? [text(L.select_policy + ' · ' + definition.policy_id)] : [])];
        body.append(heading, facts([[L.receipt_reference, saved.operation_id], [L.receipt_date, new Date(saved.recorded_at).toLocaleString()]]),
            ...detail(saved.definition), card(L.setting_receipt_current, ...detail(saved.current.definition)),
            button(L.back, back, 'arrow-left'));
        heading.focus();
    }
    const setupReceipt = (body, target, expectedId, back) => ({
        label: L.setting_receipt_check, failed: L.receipt_missing,
        read: review => settingReceipt(body, review.operation_id, target, expectedId, review.definition),
        show: saved => showSettingReceipt(saved, back),
    });
    const settingFinder = (body, target, back) => window.privateReceiptFinder({
        node, task, body, labels: { ...L, receipt_find: L.setting_receipt_find, receipt_submit: L.setting_receipt_check },
        read: operation => settingReceipt(body, operation, target), show: saved => showSettingReceipt(saved, back),
    });
    const policyPage = (body, after) => read(body, `policies/${after === null ? '' : '?after=' + encodeURIComponent(after)}`,
        'GET', undefined, page => page?.after === after && Array.isArray(page.items) && page.items.length <= 20
            && page.items.every((item, i) => reference(item?.id) && amount(item.version)
                && item.id > (i ? page.items[i - 1].id : after ?? '') && settingDefinition(item.definition, null))
            && (page.next_after === null || page.items.length > 0 && page.next_after === page.items.at(-1).id));
    function ownerList(back, bill, after, currency) {
        const shared = window.createOwnerBillingReader({
            node, request, task, labels: { ...ui.billingLabels, title: L.title },
            onDenied: ui.onOwnerDenied,
        });
        if (!shared.id(bill) || typeof currency !== 'string' || !/^[A-Z]{3}$/.test(currency)) return;
        const body = ui.open(L.title);
        if (!body.isConnected) return;
        const row = value => shared.id(value?.id) && value.bill_id === bill && value.currency === currency
            && label(value.student_label) && label(value.section_label) && date(value.effective_on)
            && ['pending', 'approved', 'declined', 'not_due'].includes(value.status);
        function listing(source, selected = null) {
            const v = shared.view(body, back, L.back_bill, L.title);
            const readPage = (target = source, focus = null) => {
                const params = new URLSearchParams({ bill_id: bill });
                if (target.after !== null) params.set('after', target.after);
                return v.run(`refunds/?${params}`, response =>
                    response?.bill_id === bill && response.after === target.after
                    && shared.page(response.items, response.next_after, target, row, true), response => {
                    v.content.replaceChildren(text(L.intro),
                        ...response.items.map(item => card(`${item.student_label} · ${item.section_label}`,
                            text(`${item.effective_on} · ${L[item.status]}`),
                            v.button(L.view, () => details(item.id, target), false, { 'data-owner-billing-row': item.id }))),
                        ...(response.items.length ? [] : [text(L.empty)]));
                    shared.navigation(v, target, response.next_after, readPage);
                    shared.focusRow(v, focus, L.owner_case_missing);
                }, () => readPage(target, focus));
            };
            v.start(() => readPage(source, selected));
        }
        function details(selected, source, focusLine = null) {
            const v = shared.view(body, () => listing(source, selected), L.back_credits, L.title);
            const load = () => v.run(`refunds/${selected}/`, response => row(response) && response.id === selected && validCase(response), r => {
                const proposed = r.lines.reduce((sum, item) => sum + item.minor, 0);
                const summary = [
                    [L.status, L[r.status]], [L.select_policy, r.policy_name], [L.effective, r.effective_on],
                    [L.anchor, r.anchor_on], [L.basis_points, `${r.basis_points / 100}%`],
                    [L.proposed, money(proposed, currency)],
                    ...(r.status === 'approved' ? [[L.actual, money(r.decision_minor, currency)]] : []),
                ];
                v.content.replaceChildren(card(`${r.student_label} · ${r.section_label}`, text(r.term_label), facts(summary)),
                    text(L.intro), text(L.no_reprice), text(L.owner_calculation),
                    ...r.lines.map((item, index) => card(item.name, breakdown(item, r), ...(item.invoice_id && ui.openInvoice ? [v.button(L.open_invoice, () => {
                        v.retire();
                        return ui.openInvoice(item.invoice_id, () => details(selected, source, index), body);
                    }, false, { 'data-credit-invoice-line': index })] : []))));
                v.controls.replaceChildren(v.button(ui.billingLabels.owner_refresh, load));
                v.say(ui.billingLabels.owner_loaded);
                if (focusLine !== null) {
                    (v.content.querySelector(`[data-credit-invoice-line="${focusLine}"]`) || v.status).focus();
                    focusLine = null;
                }
            }, load);
            v.start(load);
        }
        listing({ ...shared.first(), after });
    }
    async function list(back, bill = null, after = null, ownerCurrency = null, original = null, previous = [], selected = null) {
        if (!ui.staff) return ownerList(back, bill, after, ownerCurrency);
        const body = ui.open(L.title, original?.student_id);
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        const results = node('div');
        body.append(actions(button(L.back, back, 'arrow-left')), text(L.intro), status, results);
        const params = new URLSearchParams();
        if (bill) params.set('bill_id', bill);
        if (after) params.set('after', after);
        const validPage = page => page?.bill_id === bill && page.after === after && Array.isArray(page.items)
            && page.items.length <= 20 && page.items.every((row, index) => matchesBill(row, original)
                && reference(row.id) && reference(row.bill_id) && (!bill || row.bill_id === bill)
                && (!index ? !after || row.id > after : row.id > page.items[index - 1].id)
                && label(row.student_label) && label(row.section_label) && date(row.effective_on)
                && /^[A-Z]{3}$/.test(row.currency) && ['pending', 'approved', 'declined', 'not_due'].includes(row.status))
            && (page.next_after === null || page.items.length === 20 && page.next_after === page.items.at(-1).id);
        const live = () => body.contains(results) && active(body);
        const revisit = (cursor, earlier, focus = null) => {
            if (live()) return list(back, bill, cursor, null, original, earlier, focus);
        };
        status.textContent = L.queue_loading;
        let result;
        try {
            result = await read(body, '?' + params, 'GET', undefined, validPage);
        } catch (error) {
            if (!live() || [401, 403, 404].includes(error.status)) return;
            status.textContent = L.queue_failed;
            status.setAttribute('role', 'alert');
            results.append(button(L.queue_retry, () => revisit(after, previous, selected), 'arrow-clockwise'));
            status.focus();
            return;
        }
        if (!live()) return;
        const privacy = !original && window.createStudentPrivacyChecks(ui, body, active);
        if (privacy) results.append(privacy.panel);
        let restore = null;
        for (const row of result.items) {
            const view = button(L.view, () => {
                if (live()) return detail(row.id, () => list(back, bill, after, null, original, previous, row.id), null, row);
            }, 'receipt');
            if (selected === row.id) restore = view;
            results.append(card(`${row.student_label} · ${row.section_label}`,
                text(`${row.effective_on} · ${L[row.status]}`), privacy ? privacy.button(row.student_id, row.student_label) : null,
                view));
        }
        const navigation = actions();
        if (previous.length) navigation.append(button(L.previous,
            () => revisit(previous.at(-1), previous.slice(0, -1)), 'chevron-left'));
        if (result.next_after) navigation.append(button(L.more,
            () => revisit(result.next_after, [...previous, after]), 'chevron-right'));
        results.append(navigation);
        status.textContent = selected && !restore ? L.owner_case_missing : result.items.length
            ? L.queue_ready.replace('{page}', previous.length + 1).replace('{count}', result.items.length) : L.empty;
        (restore || status).focus();
    }
    async function receipt(body, r, operation, review = null) {
        const { receipt: saved } = await read(body, r.id + '/receipt/', 'POST', { operation_id: operation }, response => {
            const item = response?.receipt;
            if (item === null) return true;
            if (!matchesBill(item, r) || item.case_id !== r.id || item.bill_id !== r.bill_id
                || item.operation_id !== operation || !Number.isFinite(Date.parse(item.recorded_at))
                || !['approved', 'declined'].includes(item.status) || !Array.isArray(item.lines)
                || item.lines.length !== r.lines.length || new Set(item.lines.map(l => l?.source_id)).size !== r.lines.length
                || (r.status !== 'pending' && item.status !== r.status)) return false;
            if (review && (review.definition.case_id !== r.id
                || item.status !== (review.definition.action === 'approve' ? 'approved' : 'declined'))) return false;
            return r.lines.every(source => {
                const line = item.lines.find(l => l?.source_id === source.source_id);
                return Number.isSafeInteger(line?.minor) && line.minor >= 0 && line.minor <= source.minor
                    && (item.status !== 'declined' || line.minor === 0)
                    && (!review || review.definition.lines.find(l => l.source_id === source.source_id)?.minor === line.minor);
            });
        });
        if (!saved) throw new Error(L.receipt_missing);
        return saved;
    }
    function showReceipt(r, saved, back) {
        const body = ui.open(L.receipt_title, r.student_id);
        const heading = node('h3', { class: 'h5', tabindex: '-1' }, L[saved.status]);
        body.append(heading, text(L.receipt_history), card(r.student_label + ' · ' + r.section_label, text(r.term_label), facts([
            [L.receipt_reference, saved.operation_id],
            [L.receipt_date, new Date(saved.recorded_at).toLocaleString()],
            [L.actual, money(saved.lines.reduce((sum, l) => sum + l.minor, 0), saved.currency)],
            ...saved.lines.map(l => [r.lines.find(source => source.source_id === l.source_id).name, money(l.minor, saved.currency)]),
        ])), button(L.receipt_back, () => back(), 'arrow-left'));
        heading.focus();
    }
    async function detail(id, back, observed = null, original = null) {
        const body = ui.open(L.title); body.append(button(L.back, back, "arrow-left"));
        const r = observed ?? await currentCase(body, id, original); if (!active(body)) return;
        ui.setStudentPrivacy(body, r.student_id);
        body.append(card(`${r.student_label} · ${r.section_label}`, text(r.term_label), facts([
            [L.status, L[r.status]], [L.select_policy, r.policy_name], [L.effective, r.effective_on],
            [L.anchor, r.anchor_on], [L.basis_points, `${r.basis_points / 100}%`],
            [L.proposed, money(r.lines.reduce((sum, l) => sum + l.minor, 0), r.currency)],
            ...(r.decision_minor === null ? [] : [[L.actual, money(r.decision_minor, r.currency)]])])), text(L.no_reprice));
        if (ui.staff && ui.openBill) body.append(actions(button(L.open_bill,
            () => ui.openBill(r.bill_id, () => detail(id, back, null, r), r), "receipt")));
        for (const line of r.lines) body.append(card(line.name, breakdown(line, r),
            ...(ui.staff && ui.openInvoice && line.invoice_id ? [button(L.open_invoice,
                () => ui.openInvoice(line.invoice_id, () => detail(id, back, null, r), { ...r, id: r.bill_id }), "file-earmark-text")] : [])));
        if (ui.staff && ui.can('sis:finance:post') && r.status !== 'not_due') body.append(window.privateReceiptFinder({
            node, task, body, labels: L, read: operation => receipt(body, r, operation),
            show: saved => showReceipt(r, saved, () => detail(id, back, null, r)),
        }));
        if (ui.staff && ui.can("sis:finance:post") && r.status === "pending") body.append(actions(
            button(L.approve, () => decide(r, false, current => detail(id, back, current, r)), "check2-circle"),
            button(L.decline, () => decide(r, true, current => detail(id, back, current, r)), "x-circle")));
    }
    async function decide(r, decline, back, draft = null) {
        const body = ui.open(decline ? L.decline : L.approve, r.student_id); body.append(button(L.back, () => back(), "arrow-left"), text(L.no_reprice));
        const fields = [["reason", L.reason, "textarea"]], form = await ui.buildForm(fields, { reason: draft?.reason || "" });
        if (!active(body)) return;
        form.dataset.currency = r.currency; const lines = [];
        for (const [i, line] of r.lines.entries()) {
            const key = `credit_${i}`, descriptor = [[key, L.amount, "money"]];
            const child = await ui.buildForm(descriptor, { [key]: (decline ? 0 : (draft?.lines.find(l => l.source_id === line.source_id)?.minor ?? line.minor) / scale(r.currency)) });
            if (!active(body)) return;
            form.append(card(line.name, breakdown(line, r), ...child.children));
            const input = form.elements[key]; input.min = "0"; input.max = String(line.minor / scale(r.currency));
            input.step = String(1 / scale(r.currency)); input.readOnly = decline;
            lines.push({ key, descriptor, source: line.source_id });
        }
        const capture = () => ({ reason: form.elements.reason.value,
            lines: lines.map(l => ({ source_id: l.source, minor: ui.formData(form, l.descriptor)[l.key] })) });
        function reviewCredit() {
            const command = { version: r.version, action: decline ? 'decline' : 'approve', ...capture() };
            return read(body, `${r.id}/review/`, 'POST', command, result => {
                const decision = result?.definition;
                return decision?.case_id === r.id && decision.action === command.action
                    && Array.isArray(decision.lines) && decision.lines.length === command.lines.length
                    && command.lines.every(sent => decision.lines.some(line =>
                        line?.source_id === sent.source_id && line.minor === sent.minor));
            });
        }
        review(body, form, reviewCredit,
        d => d.lines.map(l => card(r.lines.find(line => line.source_id === l.source_id).name, text(money(l.minor, r.currency)))), back, {
            capture, current: () => currentCase(body, r.id, r),
            checkSaved: {
                label: L.receipt_check, failed: L.receipt_missing,
                read: review => receipt(body, r, review.operation_id, review),
                show: saved => showReceipt(r, saved, back),
            },
            refresh: async draft => {
                const current = await currentCase(body, r.id, r);
                if (active(body)) await (current.status === "pending" ? decide(current, decline, back, draft) : back(current));
            },
        });
    }
    async function policies(back, after = null) {
        const body = ui.open(L.policies); body.append(actions(button(L.back, back, "arrow-left"),
            button(L.new, () => policy(null, () => policies(back, after)), "plus-circle")));
        body.append(settingFinder(body, null, () => policies(back, after)));
        const result = await policyPage(body, after);
        if (!active(body)) return;
        for (const r of result.items) body.append(card(r.definition.name, button(L.edit, () => policy(r, () => policies(back, after)), "pencil")));
        if (result.next_after) body.append(button(L.more, () => policies(back, result.next_after), "chevron-right"));
    }
    async function policy(saved, back, draft = null) {
        const body = ui.open(saved ? L.edit : L.new); body.append(button(L.back, back, "arrow-left"), text(L.help), text(L.calculation));
        const sources = policySources;
        const fields = [["name", L.name], ...sources.map(k => [k, L[k], "checkbox"]),
            ["reason", L.reason, "textarea"]];
        const preset = { name: saved?.definition.name || "", ...Object.fromEntries(sources
            .map(k => [k, saved ? saved.definition.sources.includes(k) : k === "term_tuition"])) };
        const form = await ui.buildForm(fields, { ...preset, ...draft }); if (!active(body)) return;
        const host = node("div"), rows = []; let serial = 0;
        async function add(period = { through_day: 30, basis_points: 0 }) {
            if (rows.length >= 12) return;
            form.dispatchEvent(new Event("change"));
            const n = ++serial, descriptors = [[`day_${n}`, L.through_day, "signed"], [`percent_${n}`, L.basis_points, "hundredths"]];
            const part = await ui.buildForm(descriptors, { [`day_${n}`]: period.through_day, [`percent_${n}`]: period.basis_points / 100 });
            if (!active(body) || controls(body).pending) return;
            const box = node("fieldset", { class: "border rounded bg-white p-3 mb-3" }, node("legend", { class: "h6" }, L.period), ...part.children);
            const row = { box, descriptors }; rows.push(row); host.append(box);
            const day = box.querySelector(`[name=day_${n}]`), percent = box.querySelector(`[name=percent_${n}]`);
            day.min = "-365"; day.max = "3650"; percent.max = "100"; percent.min = "0";
            box.append(button(L.remove, () => { rows.splice(rows.indexOf(row), 1); box.remove(); form.dispatchEvent(new Event("change")); }, "trash"));
            form.dispatchEvent(new Event("change"));
        }
        form.append(node("h3", { class: "h5" }, L.periods), host);
        for (const p of draft?.periods || saved?.definition.periods || [undefined]) await add(p);
        form.append(actions(button(L.add, () => add(), "plus-circle")));
        const capture = () => ({ ...ui.formData(form, fields), periods: rows.map(row => { const d = ui.formData(form, row.descriptors);
            return { through_day: d[row.descriptors[0][0]], basis_points: d[row.descriptors[1][0]] }; }) });
        review(body, form, () => read(body, "policy/review/", "POST", { ...capture(), id: saved?.id || null,
            version: saved?.version || 0 }, r => settingDefinition(r?.definition, null)),
        d => [text(d.name), text(d.sources.map(s => L[s]).join(" · ")), ...d.periods.map(p =>
            card(L.period, facts([[L.through_day, p.through_day], [L.basis_points, `${p.basis_points / 100}%`]])))], back, {
                capture, current: result => currentPolicy(body, result.id),
                kind: 'policies', expectedId: saved?.id,
                checkSaved: setupReceipt(body, null, saved?.id, back), referenceHelp: L.setting_receipt_help,
                refresh: async draft => {
                    const current = saved ? await currentPolicy(body, saved.id) : await policyPage(body, null).then(() => null);
                    if (active(body)) await policy(current, back, draft);
                },
            });
    }
    async function assignment(scope, id, back, draft = null, observed = null) {
        const body = ui.open(L.assignment); body.append(button(L.back, back, "arrow-left"), text(L.calculation));
        const current = observed ?? await currentAssignment(body, scope, id);
        if (!active(body)) return;
        if (scope === 'account') ui.setStudentPrivacy(body, current.student_id, current.person_id);
        body.append(settingFinder(body, current, () => assignment(scope, id, back)));
        const definition = current.record?.definition, selected = draft?.policy_id ?? definition?.policy_id;
        const choices = []; let next = null;
        const source = node("select", { class: "form-select", id: "refund-policy-choice" }, node("option", { value: "" }, L.select_policy));
        const more = button(L.more, () => load(next), "chevron-right");
        async function load(after = null) {
            const r = await policyPage(body, after);
            if (!active(body)) return;
            for (const p of r.items) if (!choices.includes(p.id)) { choices.push(p.id); source.append(node("option", { value: p.id }, p.definition.name)); }
            next = r.next_after; more.hidden = !next;
        }
        await load(); if (!active(body)) return;
        if (selected && !choices.includes(selected)) {
            const p = await currentPolicy(body, selected);
            if (!active(body)) return; choices.push(p.id); source.append(node("option", { value: p.id }, p.definition.name));
        }
        const modes = scope === "account" ? ["inherit", "policy", "manual"] : ["manual", "policy"];
        const fields = [["mode", L.mode, "choice", modes.map(value => ({ value, label: L[value] }))], ["reason", L.reason, "textarea"]];
        const form = await ui.buildForm(fields, { mode: definition?.mode || modes[0], ...draft }); if (!active(body)) return;
        source.value = selected || "";
        form.prepend(text(current.label)); form.append(node("label", { class: "form-label", for: source.id }, L.select_policy), source, more);
        const sync = () => { source.disabled = form.elements.mode.value !== "policy"; source.required = !source.disabled; };
        form.elements.mode.addEventListener("change", sync); sync();
        const capture = () => ({ mode: form.elements.mode.value, policy_id: source.disabled ? null : source.value,
            reason: form.elements.reason.value });
        review(body, form, () => read(body, "assignment/review/", "POST", { scope, scope_id: id,
            ...capture(), version: current.record?.version || 0 }, r => settingDefinition(r?.definition, current)),
        d => [text(current.label), text(L[d.mode]), ...(d.mode === "policy" ? [text(source.selectedOptions[0].textContent)] : [])], back, {
            capture, current: () => currentAssignment(body, scope, id),
            kind: 'assignments', expectedId: current.record?.id,
            checkSaved: setupReceipt(body, current, current.record?.id, back), referenceHelp: L.setting_receipt_help,
            refresh: async draft => {
                const fresh = await currentAssignment(body, scope, id);
                if (active(body)) await assignment(scope, id, back, draft, fresh);
            },
        });
    }
    return { list, policies, assignment };
};
window.tuitionRefundNotice = function (node, value, labels, money) {
    if (!value || !labels) return null;
    if (value.manual) return node("p", { class: "alert alert-info" }, labels.manual);
    return node("section", { class: "alert alert-info", role: "status" },
        node("p", {}, labels.pending_notice),
        node("p", { class: "mb-0" }, `${value.name || labels.title} · ${labels.proposed}: ${money(value.minor, value.currency)}`));
};
