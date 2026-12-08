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
    const currentCase = (body, id, original = null) => read(body, `${encodeURIComponent(id)}/`, "GET", undefined,
        r => r.id === id && (!original || r.bill_id === original.bill_id && r.currency === original.currency));
    const currentPolicy = (body, id) => read(body, `policies/${encodeURIComponent(id)}/`, "GET", undefined, r => r.id === id);
    const currentAssignment = (body, scope, id) => read(body, `assignment/?${new URLSearchParams({ scope, scope_id: id })}`,
        "GET", undefined, r => r.scope === scope && r.scope_id === id);
    function review(body, form, send, describe, done, options) {
        window.mountPrivateReviewForm({ node, task, button, root: body, form, controls: controls(body), labels: L,
            send, comparison: result => [card(L.review_title, ...describe(result.definition), text(result.reason))],
            commit: proof => request(url + "confirm/", "POST", { review_token: proof }),
            saved: async current => { ui.notify?.(L.saved); await done(current); }, ...options,
        });
    }
    function ownerList(back, bill, after, currency) {
        const shared = window.createOwnerBillingReader({
            node, request, task, labels: { ...ui.billingLabels, title: L.title },
            onDenied: ui.onOwnerDenied,
        });
        if (!shared.id(bill) || typeof currency !== 'string' || !/^[A-Z]{3}$/.test(currency)) return;
        const body = ui.open(L.title);
        if (!body.isConnected) return;
        const label = value => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= 500;
        const amount = value => Number.isSafeInteger(value) && value >= 0;
        const date = value => typeof value === 'string' && /^\d{4}-\d\d-\d\d$/.test(value)
            && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
        const row = value => shared.id(value?.id) && value.bill_id === bill && value.currency === currency
            && label(value.student_label) && label(value.section_label) && date(value.effective_on)
            && ['pending', 'approved', 'declined', 'not_due'].includes(value.status);
        function valid(value, requested) {
            if (!row(value) || value.id !== requested || !label(value.term_label) || !label(value.policy_name)
                || !date(value.anchor_on) || !amount(value.basis_points) || value.basis_points > 10000
                || !Array.isArray(value.lines) || value.lines.length > 100
                || !value.lines.every(item => label(item?.name) && amount(item.minor)
                    && (value.status === 'approved' ? amount(item.approved_minor) && item.approved_minor <= item.minor
                        : item.approved_minor === null))) return false;
            const proposed = value.lines.reduce((sum, item) => sum + item.minor, 0);
            if (!amount(proposed)) return false;
            if (value.status === 'approved') return amount(value.decision_minor)
                && value.lines.reduce((sum, item) => sum + item.approved_minor, 0) === value.decision_minor;
            return value.status === 'declined' ? value.decision_minor === 0 : value.decision_minor === null;
        }
        function listing(source, selected = null) {
            const v = shared.view(body, back, L.back_bill, L.title);
            const readPage = (target = source, focus = null) => {
                const params = new URLSearchParams({ bill_id: bill });
                if (target.after !== null) params.set('after', target.after);
                return v.run(`refunds/?${params}`, response =>
                    shared.page(response?.items, response?.next_after, target, row, true), response => {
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
        function details(selected, source) {
            const v = shared.view(body, () => listing(source, selected), L.back_credits, L.title);
            const load = () => v.run(`refunds/${selected}/`, response => valid(response, selected), r => {
                const proposed = r.lines.reduce((sum, item) => sum + item.minor, 0);
                const summary = [
                    [L.status, L[r.status]], [L.select_policy, r.policy_name], [L.effective, r.effective_on],
                    [L.anchor, r.anchor_on], [L.basis_points, `${r.basis_points / 100}%`],
                    [L.proposed, money(proposed, currency)],
                    ...(r.status === 'approved' ? [[L.actual, money(r.decision_minor, currency)]] : []),
                ];
                v.content.replaceChildren(card(`${r.student_label} · ${r.section_label}`, text(r.term_label), facts(summary)),
                    text(L.intro), text(L.no_reprice),
                    ...r.lines.map(item => card(item.name, facts([
                        [L.owner_line_proposed, money(item.minor, currency)],
                        ...(r.status === 'approved' ? [[L.owner_line_approved, money(item.approved_minor, currency)]] : []),
                    ]))));
                v.controls.replaceChildren(v.button(ui.billingLabels.owner_refresh, load));
                v.say(ui.billingLabels.owner_loaded);
            }, load);
            v.start(load);
        }
        listing({ ...shared.first(), after });
    }
    async function list(back, bill = null, after = null, ownerCurrency = null) {
        if (!ui.staff) return ownerList(back, bill, after, ownerCurrency);
        const body = ui.open(L.title); body.append(actions(button(L.back, back, "arrow-left")), text(L.intro));
        const params = new URLSearchParams(); if (bill) params.set("bill_id", bill); if (after) params.set("after", after);
        const result = await read(body, `?${params}`);
        if (!active(body)) return;
        for (const row of result.items) body.append(card(`${row.student_label} · ${row.section_label}`,
            text(`${row.effective_on} · ${L[row.status]}`), button(L.view, () => detail(row.id, () => list(back, bill, after)), "receipt")));
        if (!result.items.length) body.append(text(L.empty));
        if (result.next_after) body.append(button(L.more, () => list(back, bill, result.next_after), "chevron-right"));
    }
    async function detail(id, back, observed = null) {
        const body = ui.open(L.title); body.append(button(L.back, back, "arrow-left"));
        const r = observed ?? await currentCase(body, id); if (!active(body)) return;
        body.append(card(`${r.student_label} · ${r.section_label}`, text(r.term_label), facts([
            [L.status, L[r.status]], [L.select_policy, r.policy_name], [L.effective, r.effective_on],
            [L.anchor, r.anchor_on], [L.basis_points, `${r.basis_points / 100}%`],
            [L.proposed, money(r.lines.reduce((sum, l) => sum + l.minor, 0), r.currency)],
            ...(r.decision_minor === null ? [] : [[L.actual, money(r.decision_minor, r.currency)]])])), text(L.no_reprice));
        if (ui.staff && ui.openBill) body.append(actions(button(L.open_bill,
            () => ui.openBill(r.bill_id, () => detail(id, back)), "receipt")));
        for (const line of r.lines) body.append(card(line.name, text(money(line.minor, r.currency)),
            ...(ui.staff && ui.openInvoice && line.invoice_id ? [button(L.open_invoice,
                () => ui.openInvoice(line.invoice_id, () => detail(id, back)), "file-earmark-text")] : [])));
        if (ui.staff && ui.can("sis:finance:post") && r.status === "pending") body.append(actions(
            button(L.approve, () => decide(r, false, current => detail(id, back, current)), "check2-circle"),
            button(L.decline, () => decide(r, true, current => detail(id, back, current)), "x-circle")));
    }
    async function decide(r, decline, back, draft = null) {
        const body = ui.open(decline ? L.decline : L.approve); body.append(button(L.back, () => back(), "arrow-left"), text(L.no_reprice));
        const fields = [["reason", L.reason, "textarea"]], form = await ui.buildForm(fields, { reason: draft?.reason || "" });
        if (!active(body)) return;
        form.dataset.currency = r.currency; const lines = [];
        for (const [i, line] of r.lines.entries()) {
            const key = `credit_${i}`, descriptor = [[key, L.amount, "money"]];
            const child = await ui.buildForm(descriptor, { [key]: (decline ? 0 : (draft?.lines.find(l => l.source_id === line.source_id)?.minor ?? line.minor) / scale(r.currency)) });
            if (!active(body)) return;
            form.append(card(line.name, text(`${L.proposed}: ${money(line.minor, r.currency)}`), ...child.children));
            const input = form.elements[key]; input.min = "0"; input.max = String(line.minor / scale(r.currency));
            input.step = String(1 / scale(r.currency)); input.readOnly = decline;
            lines.push({ key, descriptor, source: line.source_id });
        }
        const capture = () => ({ reason: form.elements.reason.value,
            lines: lines.map(l => ({ source_id: l.source, minor: ui.formData(form, l.descriptor)[l.key] })) });
        review(body, form, () => read(body, `${r.id}/review/`, "POST", { version: r.version,
            action: decline ? "decline" : "approve", ...capture() }),
        d => d.lines.map(l => card(r.lines.find(line => line.source_id === l.source_id).name, text(money(l.minor, r.currency)))), back, {
            capture, current: () => currentCase(body, r.id, r),
            refresh: async draft => {
                const current = await currentCase(body, r.id, r);
                if (active(body)) await (current.status === "pending" ? decide(current, decline, back, draft) : back(current));
            },
        });
    }
    async function policies(back, after = null) {
        const body = ui.open(L.policies); body.append(actions(button(L.back, back, "arrow-left"),
            button(L.new, () => policy(null, () => policies(back, after)), "plus-circle")));
        const result = await read(body, `policies/${after ? `?after=${encodeURIComponent(after)}` : ""}`);
        if (!active(body)) return;
        for (const r of result.items) body.append(card(r.definition.name, button(L.edit, () => policy(r, () => policies(back, after)), "pencil")));
        if (result.next_after) body.append(button(L.more, () => policies(back, result.next_after), "chevron-right"));
    }
    async function policy(saved, back, draft = null) {
        const body = ui.open(saved ? L.edit : L.new); body.append(button(L.back, back, "arrow-left"), text(L.help), text(L.calculation));
        const sources = ["term_tuition", "section_fee", "credit_fee", "term_fee"];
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
            version: saved?.version || 0 }),
        d => [text(d.name), text(d.sources.map(s => L[s]).join(" · ")), ...d.periods.map(p =>
            card(L.period, facts([[L.through_day, p.through_day], [L.basis_points, `${p.basis_points / 100}%`]])))], back, {
                capture, current: result => currentPolicy(body, result.id),
                refresh: async draft => {
                    const current = saved ? await currentPolicy(body, saved.id) : await read(body, "policies/").then(() => null);
                    if (active(body)) await policy(current, back, draft);
                },
            });
    }
    async function assignment(scope, id, back, draft = null, observed = null) {
        const body = ui.open(L.assignment); body.append(button(L.back, back, "arrow-left"), text(L.calculation));
        const current = observed ?? await currentAssignment(body, scope, id);
        if (!active(body)) return;
        const definition = current.record?.definition, selected = draft?.policy_id ?? definition?.policy_id;
        const choices = []; let next = null;
        const source = node("select", { class: "form-select", id: "refund-policy-choice" }, node("option", { value: "" }, L.select_policy));
        const more = button(L.more, () => load(next), "chevron-right");
        async function load(after = null) {
            const r = await read(body, `policies/${after ? `?after=${encodeURIComponent(after)}` : ""}`);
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
            ...capture(), version: current.record?.version || 0 }),
        d => [text(current.label), text(L[d.mode]), ...(d.mode === "policy" ? [text(source.selectedOptions[0].textContent)] : [])], back, {
            capture, current: () => currentAssignment(body, scope, id),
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
