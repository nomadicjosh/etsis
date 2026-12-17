window.createPaymentPlans = function (ui) {
    "use strict";
    const { node, request, task, labels: L } = ui;
    let surface = null, generation = 0;
    function open(title, student) { generation++; surface = ui.open(title, student); return surface; }
    const active = body => window.privateWorkflowActive(body) && ui.active(body);
    const views = new WeakMap();
    function recovery(body) {
        if (!views.has(body)) views.set(body, window.createPrivateDecisionControls({ node, task, root: body,
            status: node("p", { role: "status", tabindex: "-1", "aria-live": "polite" }),
            onDenied: () => { body.removeAttribute("data-private-confirmation-pending"); ui.invalidate?.(body); },
        }));
        return views.get(body);
    }
    const id = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const integer = value => Number.isSafeInteger(value) && value >= 0;
    const date = value => typeof value === "string" && /^\d{4}-\d\d-\d\d$/.test(value)
        && Number.isFinite(Date.parse(value + "T00:00:00Z")) && new Date(value + "T00:00:00Z").toISOString().slice(0,10) === value;
    const label = value => typeof value === "string" && value.length > 0;
    const validPeriods = rows => Array.isArray(rows) && rows.length > 0 && rows.length <= 12
        && rows.every(row => Number.isSafeInteger(row.due_day) && integer(row.basis_points));
    const validSources = rows => Array.isArray(rows) && rows.length <= 100
        && rows.every(row => id(row.invoice_id) && label(row.name) && integer(row.minor));
    const validInstallments = rows => Array.isArray(rows) && rows.length > 0 && rows.length <= 12
        && rows.every(row => date(row.due_on) && integer(row.minor));
    const invalid = () => { throw Object.assign(new Error(), { status: 403 }); };
    const url = `${ui.staff ? "/sis" : "/portal/api"}/tuition/plans/`;
    const scale = currency => 10 ** new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits;
    const money = (v, currency) => new Intl.NumberFormat(undefined, { style: "currency", currency }).format(v / scale(currency));
    const button = (label, run, icon = "arrow-right") => {
        const owner = surface, ticket = generation;
        return node("button", { type: "button", class: "btn btn-outline-primary",
        onclick: e => { const control = e.currentTarget;
            if (ticket === generation && active(owner) && (owner.contains(control) || owner.closest('.offcanvas')?.contains(control))
                && !control.disabled && !control.closest("[data-private-confirmation-pending]"))
                return task(run, control);
        } }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    };
    const text = value => node("p", { class: "form-text text-break" }, value);
    const actions = (...children) => node("div", { class: "d-flex flex-wrap gap-2 mb-3" }, ...children);
    const card = (title, ...children) => node("section", { class: "card bg-white border mb-3" }, node("div", { class: "card-body text-break" },
        node("h3", { class: "h6" }, title), ...children));
    const write = () => ui.staff && ui.can("sis:finance:post");
    const setup = () => write() && ui.can("sis:finance:ledger");
    async function read(body, path, method = "GET", data, verify = () => true) {
        if (!active(body)) return null;
        return recovery(body).guard(async () => {
            try {
                const result = await request(url + path, method, data);
                if (!active(body)) return null;
                if (!verify(result)) invalid();
                return result;
            } catch (error) {
                if (!active(body)) return null;
                throw Object.assign(new Error([401,403,404].includes(error.status) ? L.denied : L.unavailable), { status: error.status });
            }
        });
    }
    const currentBill = (body, bill, original = null) => read(body, `bills/${bill}/`, "GET", undefined,
        r => r?.bill_id === bill && integer(r.version) && /^[A-Z]{3}$/.test(r.currency) && date(r.today)
            && typeof r.student_label === "string" && typeof r.term_label === "string"
            && (ui.staff || id(r.request_operation_id) && typeof r.can_request === "boolean")
            && (!ui.staff || id(r.student_id) && id(r.term_id) && (!original ||
                r.student_id === original.student_id && r.term_id === original.term_id))
            && (!original || r.currency === original.currency)
            && (!original?.request_id || r.account_id === original.account_id && r.request?.request_id === original.request_id)
            && (r.request === null || id(r.request?.request_id) && integer(r.request.version)
                && ["pending","accepted","declined"].includes(r.request.status) && date(r.request.first_due_on))
            && (r.plan === null || ["active","satisfied","cancelled"].includes(r.plan?.status)
                && integer(r.plan.scheduled_minor) && integer(r.plan.current_minor)
                && label(r.plan.name) && validSources(r.plan.sources) && validInstallments(r.plan.installments)
                && r.plan.installments.every(row => integer(row.outstanding_minor) && integer(row.covered_minor))));
    const currentTemplate = (body, key) => read(body, `templates/${key}/`, "GET", undefined,
        r => r?.id === key && integer(r.version) && settingDefinition(r.definition, null));
    const currentAssignment = (body, key) => read(body, `assignment/${key}/`, "GET", undefined,
        r => r?.schedule_id === key && label(r.label) && (r.record === null
            || id(r.record?.id) && integer(r.record.version) && settingDefinition(r.record.definition, key)));
    async function reader(body, fetch, render, moveFocus = false, container = body) {
        const host = node("div"), status = node("p", { role:"status",tabindex:"-1","aria-live":"polite" });
        container.append(host); let busy = false;
        const retry = button(L.retry_read, () => load(true), "arrow-clockwise");
        async function load(focus = false) {
            if (!active(body) || !body.contains(host) || busy) return;
            busy = true; status.textContent = L.loading; status.setAttribute("role","status"); host.replaceChildren(status);
            let restored = false;
            try {
                const result = await fetch(); if (!active(body) || !body.contains(host)) return;
                host.replaceChildren(); restored = await render(result,host);
            } catch (error) {
                if (!active(body) || !body.contains(host) || [401,403,404].includes(error.status)) return;
                status.textContent = L.unavailable; status.setAttribute("role","alert"); host.replaceChildren(status,retry); status.focus();
            } finally { busy = false; }
            if (focus && !restored && active(body) && body.contains(host)) {
                const target = host.querySelector('[role="alert"], h3') || status;
                if (target.isConnected) { target.tabIndex = -1; target.focus(); }
            }
        }
        await load(moveFocus);
    }
    function reviewed(body, form, send, describe, done, options) {
        window.mountPrivateReviewForm({ node, task, button, root:body, form, controls:recovery(body), labels:L,
            send: () => recovery(body).guard(async () => {
                const result = await send();
                if (active(body) && (typeof result?.review_token !== "string" || !result.definition
                    || options.bill && result.definition.bill_id !== options.bill
                    || options.currency && result.definition.currency !== options.currency
                    || options.schedule && result.definition.schedule_id !== options.schedule
                    || options.kind === "templates" && (!label(result.definition.name) || !validPeriods(result.definition.periods)))) invalid();
                return result;
            }),
            comparison: result => [card(L.review_title, ...describe(result.definition), text(result.reason),
                ...(options.checkSaved && id(result.operation_id)
                    ? reference(result.operation_id, options.referenceHelp) : []))],
            commit: proof => read(body,"confirm/","POST",{review_token:proof},r => id(r?.id) && r.kind === options.kind
                && (!options.expectedId || r.id === options.expectedId)
                && (options.bill ? r.bill_id === options.bill : r.bill_id === null)),
            saved: async current => { if (active(body)) { ui.notify?.(L.saved); await done(current); } },
            capture: () => null, ...options,
        });
    }
    function schedule(rows, currency) {
        return rows.map((r, i) => card(`${L.period} ${i + 1}`, text(r.due_on), text(money(r.minor, currency)),
            ...(r.outstanding_minor === undefined ? [] : [text(`${L.covered}: ${money(r.covered_minor, currency)}`),
                text(`${L.outstanding}: ${money(r.outstanding_minor, currency)}`), text(L[r.status])])));
    }
    const reference = (operation, help = L.receipt_help) => [
        node('p', { class: 'text-break' }, L.receipt_reference + ' · ', node('code', { class: 'text-body' }, operation)),
        text(help),
    ];
    const setupReceiptLabels = { ...L, receipt_find: L.setting_receipt_find, receipt_submit: L.receipt_check };
    const settingSources = ["term_tuition", "term_fee", "section_fee", "credit_fee"];
    function settingDefinition(definition, schedule) {
        if (schedule !== null) return definition?.schedule_id === schedule
            && (definition.template_id === null || id(definition.template_id));
        return label(definition?.name) && /^[A-Z]{3}$/.test(definition.currency) && validPeriods(definition.periods)
            && Array.isArray(definition.sources) && definition.sources.length > 0
            && definition.sources.every(source => settingSources.includes(source));
    }
    function templatePage(body, after) {
        const query = after === null ? '' : '?after=' + encodeURIComponent(after);
        return read(body, 'templates/' + query, 'GET', undefined, page => page?.after === after
            && Array.isArray(page.items) && page.items.length <= 20
            && page.items.every((item, index) => id(item?.id) && integer(item.version)
                && item.id > (index ? page.items[index - 1].id : after ?? '')
                && settingDefinition(item.definition, null))
            && (page.next_after === null || page.items.length === 20 && page.next_after === page.items.at(-1).id));
    }
    async function settingReceipt(body, operation, schedule, expectedId = null, reviewed = null) {
        const response = await read(body, 'settings/receipt/', 'POST', { operation_id: operation, schedule_id: schedule }, result => {
            const saved = result?.receipt;
            if (saved === null) return true;
            return saved?.operation_id === operation && saved.schedule_id === schedule && id(saved.id)
                && (!expectedId || saved.id === expectedId) && saved.kind === (schedule === null ? 'templates' : 'assignments')
                && integer(saved.version) && saved.version > 0 && Number.isFinite(Date.parse(saved.recorded_at))
                && saved.current?.id === saved.id && integer(saved.current.version) && saved.current.version >= saved.version
                && settingDefinition(saved.definition, schedule) && settingDefinition(saved.current.definition, schedule)
                && (!reviewed || (schedule !== null ? saved.definition.template_id === reviewed.template_id
                    : saved.definition.name === reviewed.name && saved.definition.currency === reviewed.currency
                        && saved.definition.sources.join() === reviewed.sources.join()
                        && saved.definition.periods.length === reviewed.periods.length
                        && saved.definition.periods.every((row, i) => row.due_day === reviewed.periods[i].due_day
                            && row.basis_points === reviewed.periods[i].basis_points)));
        });
        if (!response?.receipt) throw new Error(L.receipt_missing);
        return response.receipt;
    }
    function showSettingReceipt(saved, back) {
        const body = open(L.receipt_title);
        const heading = node('h3', { class: 'h5', tabindex: '-1' }, L.setting_receipt_original);
        const detail = definition => saved.schedule_id !== null
            ? [text(definition.template_id ? L.select + ' · ' + definition.template_id : L.none)]
            : [text(definition.name + ' · ' + definition.currency), text(definition.sources.map(source => L[source]).join(', ')),
                ...definition.periods.map(period => text(L.due_day + ' · ' + period.due_day + ' · ' + period.basis_points / 100 + '%'))];
        body.append(heading, text(L.receipt_reference + ' · ' + saved.operation_id),
            text(new Date(saved.recorded_at).toLocaleString()), ...detail(saved.definition),
            card(L.setting_receipt_current, ...detail(saved.current.definition)),
            button(L.back, back, 'arrow-left'));
        heading.focus();
    }
    const checkSetting = (body, schedule, expectedId, back) => ({
        label: L.receipt_check, failed: L.receipt_missing,
        read: review => settingReceipt(body, review.operation_id, schedule, expectedId, review.definition),
        show: saved => showSettingReceipt(saved, back),
    });
    const settingFinder = (body, schedule, back) => window.privateReceiptFinder({
        node, task, body, labels: setupReceiptLabels, read: operation => settingReceipt(body, operation, schedule),
        show: saved => showSettingReceipt(saved, back),
    });
    async function receipt(body, r, operation, review = null) {
        const data = ui.staff || !review ? { operation_id: operation } : review;
        const result = await read(body, 'bills/' + r.bill_id + '/receipt/', 'POST', data, response => {
            const item = response?.receipt;
            if (item === null) return true;
            if (!item || item.bill_id !== r.bill_id || item.operation_id !== operation || item.currency !== r.currency
                || !Number.isFinite(Date.parse(item.recorded_at))
                || (ui.staff && (item.student_id !== r.student_id || item.term_id !== r.term_id))) return false;
            const expected = ui.staff ? review?.definition : review;
            if (!ui.staff || item.action === 'declined') {
                return item.action === (ui.staff ? 'declined' : 'submitted') && id(item.request_id)
                    && (ui.staff || item.request_id === operation)
                    && date(item.first_due_on) && integer(item.installment_count)
                    && item.installment_count >= 1 && item.installment_count <= 12
                    && (!expected || ((!ui.staff || expected.request_id === item.request_id)
                        && item.first_due_on === expected.first_due_on && item.installment_count === expected.installment_count));
            }
            return ['active', 'cancelled'].includes(item.action) && label(item.name)
                && integer(item.scheduled_minor) && validInstallments(item.installments)
                && item.installments.reduce((sum, row) => sum + row.minor, 0) === item.scheduled_minor
                && (!expected || (expected.status === item.action && expected.remaining_minor === item.scheduled_minor
                    && expected.template.definition.name === item.name && expected.installments.length === item.installments.length
                    && expected.installments.every((row, i) => item.installments[i].minor === row.minor
                        && item.installments[i].due_on === row.due_on)));
        });
        if (!result?.receipt) throw new Error(L.receipt_missing);
        return result.receipt;
    }
    function showReceipt(r, saved, back) {
        const body = open(L.receipt_title, r.student_id);
        const heading = node('h3', { class: 'h5', tabindex: '-1' }, L['receipt_' + saved.action]);
        body.append(heading, text(r.student_label + ' · ' + r.term_label), text(L.receipt_history),
            text(L.receipt_reference + ' · ' + saved.operation_id), text(new Date(saved.recorded_at).toLocaleString()));
        if (saved.installments) body.append(card(saved.name, text(L.scheduled + ' · ' + money(saved.scheduled_minor, r.currency))),
            ...schedule(saved.installments, r.currency));
        else body.append(text(L.count + ' · ' + saved.installment_count), text(L.first + ' · ' + saved.first_due_on));
        const comparison = node('div', { class: 'mt-3' });
        const compare = button(L.receipt_compare, async () => {
            compare.disabled = true;
            try {
                comparison.replaceChildren();
                await reader(body, () => currentBill(body, r.bill_id, r), (current, host) => {
                    if (!active(body) || !current || !body.contains(comparison)) return;
                    const plan = current.plan, request = current.request;
                    host.append(node('section', { 'aria-label': L.receipt_current },
                        node('h3', { class: 'h5' }, L.receipt_current),
                        request ? text((request.request_id === saved.request_id ? L.receipt_same_request
                            : L.receipt_latest_request) + ' · ' + L[request.status]) : text(L.receipt_no_request),
                        plan ? card(plan.name, text(L[plan.status]),
                            text(L.remaining + ' · ' + money(plan.current_minor, r.currency))) : text(L.empty)));
                }, true, comparison);
            } finally {
                if (active(body) && body.contains(compare)) compare.disabled = false;
            }
        }, 'arrow-repeat');
        // Retain the original receipt while refreshing the current billing summary.
        body.append(actions(compare, button(L.receipt_back, () => back(), 'arrow-left')), comparison);
        heading.focus();
    }
    const checkSaved = (body, r, back) => ({
        label: L.receipt_check, failed: L.receipt_missing,
        read: review => receipt(body, r, review.operation_id, review),
        show: saved => showReceipt(r, saved, back),
    });
    async function show(bill, back, observed = null, invoice = null, original = null) {
        const body = open(L.title); body.append(actions(button(ui.staff ? L.back : L.back_bill, back, "arrow-left")));
        await reader(body, () => observed || currentBill(body, bill, original), (r, host) => {
            observed = null;
            if (ui.staff) ui.setStudentPrivacy(body, r.student_id);
            let sourceControl = null;
            const done = current => show(bill, back, current, null, r);
            host.append(card(`${r.student_label} · ${r.term_label}`, text(L.calculation)));
            if (!ui.staff || write()) host.append(window.privateReceiptFinder({
                node, task, body, labels: L, read: operation => receipt(body, r, operation),
                show: saved => showReceipt(r, saved, done),
            }));
            if (r.request) {
                const q = r.request;
                host.append(card(L.request_title, text(L[q.status]), text(`${L.count}: ${q.installment_count}`), text(`${L.first}: ${q.first_due_on}`),
                    text(q.note), ...(q.decision_note ? [text(q.decision_note)] : [])));
                if (write() && q.status === "pending") host.append(actions(
                    button(L.accept_request, () => editor(r, done, q), "calendar-check"),
                    button(L.decline_request, () => decline(r, done), "x-circle")));
            }
            if (!ui.staff && r.can_request) host.append(button(L.request, () => requestForm(r, done), "calendar-plus"));
            if (!r.plan) host.append(text(L.empty));
            else {
                const p = r.plan;
                const cancelled = p.status === "cancelled";
                const scheduled = cancelled ? L.cancelled_scheduled : L.scheduled;
                host.append(card(p.name, text(`${L.status}: ${L[p.status]}`), text(`${scheduled}: ${money(p.scheduled_minor, r.currency)}`),
                    text(`${L.remaining}: ${money(p.current_minor, r.currency)}`)));
                if (!cancelled || ui.staff) {
                    host.append(text(L.coverage));
                    if (p.outside_plan_minor > 0) host.append(node("p", { class: "alert alert-warning", role: "status" }, L.outside));
                    if (p.unscheduled_minor > 0) host.append(node("p", { class: "alert alert-warning", role: "status" }, L.unscheduled));
                }
                if (!cancelled) host.append(...schedule(p.installments, r.currency));
                if (ui.openInvoice && p.sources.length) {
                    const groups = new Map();
                    for (const line of p.sources) {
                        if (!groups.has(line.invoice_id)) groups.set(line.invoice_id, []);
                        groups.get(line.invoice_id).push(line);
                    }
                    host.append(node("h3", { class: "h6" }, cancelled ? L.cancelled_invoice_sources : L.invoice_sources),
                        text(L.invoice_source_help));
                    for (const [key, entries] of groups) {
                        const control = button(L.open_invoice, () => ui.openInvoice(key, () => show(bill, back, null, key, r), { ...r, id: bill }),
                            "file-earmark-text");
                        if (key === invoice) sourceControl = control;
                        const detailsId = `plan-invoice-charges-${key}`;
                        control.setAttribute("aria-describedby", detailsId);
                        const details = node("dl", { id: detailsId });
                        for (const line of entries) details.append(node("dt", {}, line.name),
                            node("dd", {}, money(line.minor, r.currency)));
                        const group = node("div", { class: "card bg-white border mb-3" },
                            node("div", { class: "card-body text-break" }, details, control));
                        host.append(group);
                    }
                } else {
                    for (const line of p.sources) host.append(card(line.name, text(money(line.minor, r.currency))));
                }
            }
            if (!ui.staff) {
                if (r.plan?.status === "cancelled") {
                    host.append(text(L.cancelled_help));
                } else host.append(text(r.plan?.status === "active" ? L.pay_help : L.no_installments_help));
            }
            if (write() && r.account_id) host.append(actions(button(r.plan ? L.adjust : L.activate, () => editor(r, done), "calendar-range"),
                ...(r.plan && r.plan.status !== "cancelled" ? [button(L.cancel, () => cancel(r, done), "x-circle")] : [])));
            if (write() && !r.account_id) host.append(text(L.no_account));
            if (invoice !== null) {
                if (!sourceControl) {
                    sourceControl = node("p", { class: "alert alert-warning", role: "status", tabindex: "-1" }, L.invoice_source_missing);
                    host.prepend(sourceControl);
                }
                sourceControl.focus();
                return true;
            }
            return false;
        });
    }
    async function requests(back, after = null, previous = [], selected = null, moveFocus = false) {
        const body = open(L.requests);
        body.append(button(L.back, back, "arrow-left"));
        const verify = result => result?.after === after && Array.isArray(result.items) && result.items.length <= 20
            && result.items.every((row, index) => id(row?.account_id) && id(row.request_id) && id(row.bill_id) && id(row.student_id)
                && id(row.term_id) && /^[A-Z]{3}$/.test(row.currency) && label(row.student_label) && label(row.term_label)
                && integer(row.installment_count) && row.installment_count >= 1 && row.installment_count <= 12
                && date(row.first_due_on) && (index > 0 ? row.account_id > result.items[index - 1].account_id
                    : after === null || row.account_id > after))
            && (result.next_after === null || result.items.length === 20 && result.next_after === result.items.at(-1).account_id);
        await reader(body, () => read(body, `requests/${after ? `?after=${encodeURIComponent(after)}` : ""}`, "GET", undefined, verify), (r, host) => {
            const privacy = window.createStudentPrivacyChecks(ui, body, active);
            if (privacy) host.append(privacy.panel);
            let selectedControl = null;
            for (const row of r.items) {
                const view = button(L.view, () => show(row.bill_id,
                    () => requests(back, after, previous, row.request_id, true), null, null, row), "calendar-range");
                if (row.request_id === selected) selectedControl = view;
                host.append(card(`${row.student_label} · ${row.term_label}`, text(`${row.installment_count} · ${row.first_due_on}`),
                    privacy?.button(row.student_id, row.student_label), view));
            }
            if (!r.items.length) {
                const empty = text(L.empty_requests);
                empty.setAttribute("role", "status");
                host.append(empty);
                if (moveFocus) { empty.tabIndex = -1; empty.focus(); }
            }
            host.append(actions(
                ...(previous.length ? [button(L.previous_page,
                    () => requests(back, previous.at(-1), previous.slice(0, -1), null, true), "chevron-left")] : []),
                ...(r.next_after ? [button(L.more,
                    () => requests(back, r.next_after, [...previous, after], null, true), "chevron-right")] : [])));
            selectedControl?.focus();
            return !!selectedControl || !r.items.length && moveFocus;
        }, moveFocus);
    }
    async function choices(body, select, selected = null) {
        let next = null;
        const more = button(L.more, () => load(next), "chevron-right");
        async function load(after = null) {
            const r = await templatePage(body, after); if (!active(body)) return;
            for (const t of r.items) if (![...select.options].some(o => o.value === t.id)) select.append(node("option", { value: t.id }, `${t.definition.name} · ${t.definition.currency}`));
            next = r.next_after; more.hidden = !next;
        }
        await load();
        if (selected && ![...select.options].some(o => o.value === selected)) {
            const r = await currentTemplate(body, selected); if (!active(body)) return more;
            select.append(node("option", { value: r.id }, `${r.definition.name} · ${r.definition.currency}`));
        }
        if (selected) select.value = selected;
        return more;
    }
    async function templates(back, after = null) {
        const body = open(L.templates); body.append(actions(button(L.back, back, "arrow-left"),
            ...(setup() ? [button(L.new, () => template(null, () => templates(back, after)), "plus-circle")] : [])));
        if (setup()) body.append(settingFinder(body, null, () => templates(back, after)));
        const r = await templatePage(body, after); if (!active(body)) return;
        for (const t of r.items) body.append(card(t.definition.name, text(t.definition.currency),
            ...(setup() ? [button(L.edit, () => template(t, () => templates(back, after)), "pencil")] : [])));
        if (!r.items.length) body.append(text(L.empty_templates));
        if (r.next_after) body.append(button(L.more, () => templates(back, r.next_after), "chevron-right"));
    }
    async function template(saved, back) {
        const body = open(saved ? L.edit : L.new); body.append(button(L.back, back, "arrow-left"), text(L.help), text(L.calculation));
        const sources = settingSources;
        const fields = [["name", L.name], ["currency", L.currency, "currency"], ...sources.map(k => [k, L[k], "checkbox"]), ["reason", L.reason, "textarea"]];
        const form = await ui.buildForm(fields, { name: saved?.definition.name || "", currency: saved?.definition.currency || "USD",
            ...Object.fromEntries(sources.map(k => [k, saved ? saved.definition.sources.includes(k) : k === "term_tuition"])) });
        if (!active(body)) return;
        const host = node("div"), rows = []; let serial = 0;
        async function add(p = { due_day: 30, basis_points: 5000 }) {
            if (rows.length >= 12) return;
            const n = ++serial, fields = [[`day_${n}`, L.due_day, "signed"], [`percent_${n}`, L.percent, "hundredths"]];
            const part = await ui.buildForm(fields, { [`day_${n}`]: p.due_day, [`percent_${n}`]: p.basis_points / 100 });
            if (!active(body) || recovery(body).pending || rows.length >= 12) return;
            const box = node("fieldset", { class: "border rounded bg-white p-3 mb-3" }, node("legend", { class: "h6" }, L.period), ...part.children);
            const row = { fields, box }; rows.push(row); host.append(box);
            box.querySelector(`[name=day_${n}]`).min = "-365"; box.querySelector(`[name=day_${n}]`).max = "3650";
            box.querySelector(`[name=percent_${n}]`).min = "0.01"; box.querySelector(`[name=percent_${n}]`).max = "100";
            box.append(button(L.remove, () => { if (!rows.includes(row)) return;
                rows.splice(rows.indexOf(row), 1); box.remove(); form.dispatchEvent(new Event("change")); }, "trash"));
            form.dispatchEvent(new Event("change"));
        }
        form.append(node("h3", { class: "h5" }, L.periods), host);
        for (const p of saved?.definition.periods || [{ due_day: 30, basis_points: 5000 }, { due_day: 60, basis_points: 5000 }]) await add(p);
        form.append(actions(button(L.add, () => add(), "plus-circle")));
        reviewed(body, form, () => read(body, "template/review/", "POST", { ...ui.formData(form, fields), id: saved?.id || null, version: saved?.version || 0,
            periods: rows.map(r => { const d = ui.formData(form, r.fields); return { due_day: d[r.fields[0][0]], basis_points: d[r.fields[1][0]] }; }) }),
        d => [text(`${d.name} · ${d.currency}`), ...d.periods.map(p => text(`${L.due_day}: ${p.due_day} · ${p.basis_points / 100}%`))], back, {
            kind:"templates", expectedId:saved?.id, current: result => currentTemplate(body,result.id),
            checkSaved: checkSetting(body, null, saved?.id, back), referenceHelp: L.setting_receipt_help,
            refresh: async () => { if (saved) saved = await currentTemplate(body,saved.id); else await templatePage(body, null); },
        });
    }
    async function assignment(id, back) {
        const body = open(L.assign); body.append(button(L.back, back, "arrow-left"), text(L.calculation));
        let r = await currentAssignment(body,id); if (!active(body)) return;
        if (setup()) body.append(settingFinder(body, id, () => assignment(id, back)));
        const form = await ui.buildForm([["reason", L.reason, "textarea"]]); if (!active(body)) return;
        const select = node("select", { class: "form-select", id: "payment-plan-default" }, node("option", { value: "" }, L.none));
        form.prepend(node("div", { class: "mb-3" }, node("label", { class: "form-label", for: select.id }, L.select), select));
        form.append(await choices(body, select, r.record?.definition.template_id));
        reviewed(body, form, () => read(body, "assignment/review/", "POST", { schedule_id: id, template_id: select.value || null,
            version: r.record?.version || 0, reason: form.elements.reason.value }), () => [text(r.label), text(select.selectedOptions[0].textContent)], back, {
            kind:"assignments", schedule: id, current: () => currentAssignment(body,id),
            checkSaved: checkSetting(body, id, r.record?.id, back), referenceHelp: L.setting_receipt_help,
            refresh: async () => { r = await currentAssignment(body,id); },
        });
    }
    async function editor(r, back, pending = null) {
        pending ||= r.request?.status === "pending" ? r.request : null;
        const body = open(L.title, r.student_id); body.append(button(L.back, back, "arrow-left"),
            node("h3", {class:"h6 text-break"}, r.plan ? L.adjust : L.activate), text(L.calculation), text(L.coverage));
        if (pending) body.append(card(L.request_title, text(L.request_warning), text(`${L.count}: ${pending.installment_count}`), text(pending.first_due_on), text(pending.note)));
        const fields = [["selection", L.selection, "choice", ["retained", "default", "template"].filter(v => v !== "retained" || r.has_retained_template)
            .map(value => ({ value, label: L[value] }))], ["reason", L.reason, "textarea"]];
        const form = await ui.buildForm(fields, { selection: r.has_retained_template ? "retained" : "default" }); if (!active(body)) return;
        form.dataset.currency = r.currency;
        const select = node("select", { class: "form-select", id: "payment-plan-template" }, node("option", { value: "" }, L.select));
        const selected = node("div", { class: "mb-3" }, node("label", { class: "form-label", for: select.id }, L.select), select);
        selected.hidden = true; form.prepend(selected); form.append(await choices(body, select));
        const host = node("div"), feedback = text(L.load), rows = [];
        const addButton = button(L.add, () => add(), "plus-circle"); addButton.disabled = true; let serial = 0, quote = null, sequence = 0, availableMinor = 0;
        async function add(value = { due_on: r.today, minor: 1 }, seq = sequence) {
            if (rows.length >= 12) return;
            const n = ++serial, fields = [[`due_${n}`, L.due_on, "date"], [`amount_${n}`, L.amount, "money"]];
            const part = await ui.buildForm(fields, { [`due_${n}`]: value.due_on, [`amount_${n}`]: value.minor / scale(r.currency) });
            if (!active(body) || seq !== sequence || recovery(body).pending || rows.length >= 12) return;
            const box = node("fieldset", { class: "border rounded bg-white p-3 mb-3" }, node("legend", { class: "h6" }, L.period), ...part.children);
            const row = { box, fields }; rows.push(row); host.append(box); box.querySelector(`[name=due_${n}]`).min = r.today;
            const amount = box.querySelector(`[name=amount_${n}]`);
            amount.min = String(1 / scale(r.currency)); amount.step = String(1 / scale(r.currency));
            amount.max = String(availableMinor / scale(r.currency));
            box.append(button(L.remove, () => { if (!rows.includes(row)) return;
                rows.splice(rows.indexOf(row), 1); box.remove(); form.dispatchEvent(new Event("change")); }, "trash"));
            form.dispatchEvent(new Event("change"));
        }
        const loadButton = button(L.load, () => load(), "arrow-clockwise");
        async function load(preserve = false, propagate = false) {
            const seq = ++sequence; quote = null; addButton.disabled = true; feedback.textContent = L.loading;
            form.dispatchEvent(new Event("change"));
            const params = new URLSearchParams({ selection: form.elements.selection.value });
            if (params.get("selection") === "template") params.set("template_id", select.value);
            try {
                const q = await read(body, `bills/${r.bill_id}/quote/?${params}`, "GET", undefined,
                    q => integer(q?.version) && q.definition?.bill_id === r.bill_id && q.definition.currency === r.currency
                        && integer(q.definition.remaining_minor) && validInstallments(q.definition.installments));
                if (!active(body) || seq !== sequence) return;
                availableMinor = q.definition.remaining_minor; feedback.textContent = `${L.remaining}: ${money(availableMinor,r.currency)}`;
                if (!preserve) {
                    host.replaceChildren(); rows.splice(0);
                    for (const value of q.definition.installments) await add(value,seq);
                }
                if (!active(body) || seq !== sequence) return;
                for (const row of rows) {
                    row.box.querySelector(`[name=${row.fields[0][0]}]`).min = r.today;
                    row.box.querySelector(`[name=${row.fields[1][0]}]`).max = String(availableMinor / scale(r.currency));
                }
                quote = q; addButton.disabled = false; form.dispatchEvent(new Event("change"));
            } catch (error) {
                if (!active(body) || seq !== sequence) return;
                feedback.textContent = L.unavailable;
                if (propagate) throw error;
            }
        }
        function reset() { sequence++; quote = null; addButton.disabled = true; host.replaceChildren(); rows.splice(0); feedback.textContent = L.load;
            selected.hidden = form.elements.selection.value !== "template"; form.dispatchEvent(new Event("change")); }
        form.elements.selection.addEventListener("change", reset); select.addEventListener("change", reset);
        form.append(actions(loadButton), feedback, host, actions(addButton));
        reviewed(body, form, () => {
            if (!quote) throw new Error(L.load);
            return read(body, `bills/${r.bill_id}/review/`, "POST", { version: quote.version, selection: form.elements.selection.value,
                template_id: form.elements.selection.value === "template" ? select.value : null, request_id: pending?.request_id || null,
                installments: rows.map(row => { const d = ui.formData(form, row.fields); return { due_on: d[row.fields[0][0]], minor: d[row.fields[1][0]] }; }),
                reason: form.elements.reason.value });
        }, d => [text(d.template.definition.name), text(money(d.remaining_minor, d.currency)),
            ...d.sources.map(source => card(source.name, text(money(source.minor, d.currency)))), ...schedule(d.installments, d.currency)], back, {
                kind:"plans", checkSaved: checkSaved(body, r, back), bill:r.bill_id, currency:r.currency, current: () => currentBill(body,r.bill_id,r),
                refresh: async () => {
                    const fresh = await currentBill(body,r.bill_id,r);
                    if ((fresh.request?.status === "pending" ? fresh.request.request_id : null) !== (pending?.request_id || null))
                        throw Object.assign(new Error(L.request_changed), { status:409 });
                    r = fresh; await load(true,true);
                },
            });
    }
    async function cancel(r, back) {
        const body = open(L.cancel, r.student_id); body.append(button(L.back, back, "arrow-left"), text(L.cancel_help));
        const form = await ui.buildForm([["reason", L.reason, "textarea"]]); if (!active(body)) return;
        reviewed(body, form, () => read(body, `bills/${r.bill_id}/cancel/`, "POST", { version: r.version, reason: form.elements.reason.value }),
            d => [text(d.template.definition.name), text(L.cancel_help)], back, {
                kind:"cancel", checkSaved: checkSaved(body, r, back), bill:r.bill_id, currency:r.currency, current: () => currentBill(body,r.bill_id,r),
                refresh: async () => { r = await currentBill(body,r.bill_id,r); },
            });
    }
    async function decline(r, back) {
        const body = open(L.decline_request, r.student_id); body.append(button(L.back, back, "arrow-left"));
        const form = await ui.buildForm([["reason", L.shared_reason, "textarea"]]); if (!active(body)) return;
        reviewed(body, form, () => read(body, `bills/${r.bill_id}/decline/`, "POST", { request_id: r.request.request_id, version: r.request.version,
            reason: form.elements.reason.value }), () => [text(L.declined)], back, {
                kind:"decline", checkSaved: checkSaved(body, r, back), bill:r.bill_id, current: () => currentBill(body,r.bill_id,r),
                refresh: async () => {
                    const fresh = await currentBill(body,r.bill_id,r);
                    if (fresh.request?.status !== "pending" || fresh.request.request_id !== r.request.request_id)
                        throw Object.assign(new Error(L.request_changed), { status:409 });
                    r = fresh;
                },
            });
    }
    async function requestForm(r, back, draft = null) {
        const body = open(L.request); body.append(button(L.back, back, "arrow-left"), text(L.request_help));
        const form = node("form"), fields = {};
        for (const [name, label, type] of [["installment_count", L.count, "number"], ["first_due_on", L.first, "date"], ["note", L.note, "textarea"]]) {
            const id = `payment-plan-request-${name}`, input = node(type === "textarea" ? "textarea" : "input", { id, name, class: "form-control", ...(type === "textarea" ? { rows: 4, maxLength: 2000 } : { type, required: true }) });
            fields[name] = input; form.append(node("div", { class: "mb-3" }, node("label", { for: id, class: "form-label" }, label), input));
        }
        fields.installment_count.min = "1"; fields.installment_count.max = "12"; fields.installment_count.step = "1"; fields.installment_count.value = "3";
        fields.first_due_on.min = r.today; fields.first_due_on.value = r.today;
        if (draft) for (const name of Object.keys(fields)) fields[name].value = draft[name];
        const controls = node("fieldset", {}, node("legend", { class: "visually-hidden" }, L.request_title));
        controls.append(...form.childNodes); form.append(controls);
        const status = node("p", { role: "status", tabindex: "-1" });
        let original = null, saving = false, refused = false;
        const capture = () => Object.fromEntries(Object.entries(fields).map(([name,input]) => [name,input.value]));
        const refresh = button(L.refresh, async () => {
            const draft = capture(), fresh = await currentBill(body,r.bill_id,r);
            if (!active(body)) return;
            if (fresh.can_request) return requestForm(fresh,back,draft);
            status.textContent = L.request_changed; status.setAttribute("role","alert"); status.focus();
        }, "arrow-clockwise");
        body.append(...reference(r.request_operation_id), refresh, form, status); const guard = recovery(body); guard.protect();
        const confirm = guard.mount(form, {
            checkSaved: {
                label: L.receipt_check, failed: L.receipt_missing,
                read: async () => ({ checked: await receipt(body, r, original.operation_id, original) }),
            },
            label:L.submit, revise:[...body.querySelectorAll("button")],
            beforeConfirm: () => !saving && !refused && (original !== null || form.reportValidity()),
            commit: () => guard.guard(async () => {
                original ??= { operation_id:r.request_operation_id,version:r.request?.version || 0,
                    installment_count:Number(fields.installment_count.value),first_due_on:fields.first_due_on.value,note:fields.note.value };
                saving = true; controls.disabled = true; body.setAttribute("data-private-confirmation-pending","");
                try {
                    await read(body,`bills/${r.bill_id}/request/`,"POST",original,result => result?.status === "submitted");
                    if (!active(body)) return null;
                    try { return await currentBill(body,r.bill_id,r); }
                    catch (error) { if (![401,403,404].includes(error.status)) error.status = 503; throw error; }
                } catch (error) {
                    if ([400,401,403,404,409,410,422].includes(error.status)) {
                        refused = true; controls.disabled = false; body.removeAttribute("data-private-confirmation-pending");
                    }
                    throw error;
                } finally { saving = false; }
            }),
            saved: async current => {
                body.removeAttribute("data-private-confirmation-pending");
                if (active(body) && current?.checked) return showReceipt(r, current.checked, back);
                if (active(body)) { ui.notify?.(L.submitted); await back(current); }
            },
        });
        confirm.type = "submit"; form.addEventListener("submit", event => event.preventDefault());
    }
    return { show, templates, assignment, requests };
};
