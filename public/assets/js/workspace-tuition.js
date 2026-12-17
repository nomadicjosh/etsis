window.createWorkspaceTuition = function (ui) {
    "use strict";
    const { node, request, task, openDrawer, buildForm, formData, can, openRecord, labels: L } = ui;
    const active = body => window.privateWorkflowActive(body), views = new WeakMap();
    function recovery(body) {
        if (!views.has(body)) views.set(body, window.createPrivateDecisionControls({ node, task, root: body,
            status: node("p", { role: "status", tabindex: "-1", "aria-live": "polite" }),
            onDenied: () => { body.removeAttribute("data-private-confirmation-pending"); ui.invalidate?.(body); },
        }));
        return views.get(body);
    }
    const controls = (...c) => node("div", { class: "d-flex flex-wrap gap-2 mb-3" }, ...c);
    const button = (label, run, icon = "arrow-right", primary = false) => node("button", { type: "button",
        class: `btn ${primary ? "btn-primary" : "btn-outline-primary"}`, onclick: e => { if (!e.currentTarget.closest("[data-private-confirmation-pending]")) task(run, e.currentTarget); } },
    node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const card = (title, ...c) => node("section", { class: "card bg-white border mb-3" },
        node("div", { class: "card-body text-break" }, node("h3", { class: "h6" }, title), ...c));
    const money = (v, currency) => new Intl.NumberFormat(undefined, { style: "currency", currency }).format(v / scale(currency));
    const scale = currency => 10 ** new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits;
    const setup = () => can("sis:finance:post") && can("sis:finance:ledger");
    const text = value => node("p", { class: "form-text" }, value);
    async function call(body, path, method = "GET", data, verify = () => true) {
        return recovery(body).guard(async () => {
            const result = await request(path, method, data);
            if (!verify(result)) throw Object.assign(new Error(recovery(body).labels.denied), { status: 403 });
            return result;
        });
    }
    const currentSchedule = (body, id) => call(body, `/sis/tuition/schedules/${encodeURIComponent(id)}/`, "GET", undefined, r => r.id === id);
    const currentAssignment = (body, scope, id) => call(body, `/sis/tuition/assignment/?${new URLSearchParams({ scope, scope_id: id })}`,
        "GET", undefined, r => r.scope === scope && r.scope_id === id);
    const scope = value => /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value?.student_id)
        && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value?.term_id);
    const matches = (value, original) => scope(value) && (!original || value.student_id === original.student_id
        && value.term_id === original.term_id && value.currency === original.currency);
    const currentBill = (body, id, original = null, after = null) => call(body,
        `/sis/tuition/bills/${encodeURIComponent(id)}/${after ? `?invoice_after=${encodeURIComponent(after)}` : ""}`, "GET", undefined,
        r => r?.id === id && matches(r, original) && window.tuitionCalculation.valid(r));
    const feeDetails = (line, currency) => window.tuitionCalculation.feeDetails(line, currency, node, money, L);
    const currentInvoice = (body, id, original = null) => call(body, `/sis/tuition/invoices/${encodeURIComponent(id)}/`, "GET", undefined,
        r => r?.id === id && matches(r, original) && window.tuitionCalculation.validFees(r.lines)
            && window.tuitionCalculation.validInvoiceCaps(r.lines)
            && (!original || r.bill_id === original.id));
    function validComparison(comparison, currency) {
        const nonnegative = v => Number.isSafeInteger(v) && v >= 0;
        const evidence = value => value && nonnegative(value.version) && value.version > 0
            && nonnegative(value.credits_milli) && value.credits_milli <= 999999
            && ['quote_minor', 'covered_minor', 'increases_minor', 'reductions_minor', 'invoiced_minor']
                .every(key => nonnegative(value[key]))
            && value.reductions_minor <= value.covered_minor
            && Number.isSafeInteger(value.covered_minor + value.increases_minor)
            && value.covered_minor + value.increases_minor - value.reductions_minor === value.invoiced_minor;
        return comparison?.currency === currency && evidence(comparison.recorded) && evidence(comparison.current)
            && comparison.current.version >= comparison.recorded.version
            && (comparison.current.version !== comparison.recorded.version
                || Object.entries(comparison.recorded).every(([key, value]) => comparison.current[key] === value));
    }
    async function receipt(body, data, operation, review = null, original = null) {
        const { receipt: saved } = await call(body, `/sis/tuition/bills/${data.id}/receipt/`, 'POST',
            { operation_id: operation, ...(original ? { compare: true } : {}) }, result => {
                const value = result?.receipt;
                if (value === null) return true;
                if (!value || value.operation_id !== operation || value.bill_id !== data.id
                    || value.student_id !== data.student_id || value.term_id !== data.term_id
                    || !Number.isFinite(Date.parse(value.recorded_at)) || (review && review.action !== value.action)) return false;
                if (original && (!Object.entries(original).every(([field, fact]) => value[field] === fact)
                    || !validComparison(value.comparison, data.currency))) return false;
                if (value.action === 'invoice') return /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value.invoice_id)
                    && value.currency === data.currency && Number.isSafeInteger(value.total_minor) && value.total_minor >= 0
                    && typeof value.reference === 'string' && value.reference.length > 0
                    && (!review || (value.invoice_id === review.definition.invoice_id && value.reference === review.definition.reference
                        && value.total_minor === review.definition.lines.reduce((sum, line) => sum + line.minor, 0)));
                return value.action === 'reprice' && can('sis:finance:ledger')
                    && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value.schedule_event_id) && typeof value.schedule_name === 'string'
                    && (!review || value.schedule_event_id === review.definition.snapshot.schedule_event_id);
            });
        if (!saved) throw new Error(L.receipt_missing);
        return saved;
    }
    function showReceipt(data, saved, back) {
        const body = openDrawer(L.receipt_title, undefined, { studentId: data.student_id });
        const issued = saved.action === 'invoice';
        const heading = node('h3', { class: 'h5', tabindex: '-1' }, issued ? L.receipt_issued : L.receipt_repriced);
        body.append(heading, text(L.receipt_history), card(data.student_label + ' · ' + data.term_label, listFacts([
            [L.receipt_reference, saved.operation_id],
            [L.receipt_date, new Date(saved.recorded_at).toLocaleString()],
            ...(issued ? [[L.reference, saved.reference], [L.total, money(saved.total_minor, saved.currency)]]
                : [[L.receipt_schedule, saved.schedule_name], [L.receipt_publication, saved.schedule_event_id]]),
        ])));
        if (issued) body.append(button(L.invoice, () => invoice(saved.invoice_id, () => showReceipt(data, saved, back),
            L.receipt_back, null, data), 'file-earmark-text'));
        const comparison = node('div');
        const compare = button(L.receipt_compare, async () => {
            compare.disabled = true;
            const status = node('p', { role: 'status', tabindex: '-1' }, L.receipt_reading);
            comparison.replaceChildren(status);
            try {
                const result = await receipt(body, data, saved.operation_id, null, saved);
                if (!active(body) || !body.contains(comparison)) return;
                const facts = (title, value) => card(title, listFacts([
                    [L.credits, (value.credits_milli / 1000).toLocaleString(undefined, { maximumFractionDigits: 3 })],
                    [L.tuition_quote, money(value.quote_minor, data.currency)],
                    [L.reviewed_quotes, money(value.covered_minor, data.currency)],
                    [L.invoiced_tuition, money(value.invoiced_minor, data.currency)],
                    [L.tuition_pending, money(Math.max(0, value.quote_minor - value.covered_minor), data.currency)],
                ]));
                const { recorded, current } = result.comparison;
                status.textContent = L.receipt_comparison_loaded;
                comparison.append(facts(L.receipt_original_tuition, recorded), facts(L.receipt_current_tuition, current));
                status.focus();
            } catch (error) {
                if (!active(body) || !body.contains(comparison) || [401, 403, 404].includes(error.status)) return;
                status.textContent = L.receipt_comparison_failed;
                status.setAttribute('role', 'alert');
                status.focus();
            } finally {
                if (active(body) && body.contains(compare)) compare.disabled = false;
            }
        }, 'arrow-repeat');
        body.append(controls(compare, button(L.back_bill, () => back(), 'arrow-left')), comparison);
        heading.focus();
    }
    const checkSaved = (body, data, back) => ({
        label: L.receipt_check, failed: L.receipt_missing,
        read: review => receipt(body, data, review.operation_id, review),
        show: saved => showReceipt(data, saved, back),
    });
    function reviewForm(body, form, send, describe, done, options) {
        window.mountPrivateReviewForm({ node, task, button, root: body, form, controls: recovery(body), labels: L,
            send, comparison: result => [card(L.review_title, text(L.review_help), ...describe(result), node("p", {}, result.reason),
                ...(options.checkSaved && result.operation_id ? [node('p', { class: 'text-break' }, L.receipt_reference + ' · ',
                    node('code', { class: 'text-body' }, result.operation_id)), text(L.receipt_help)] : []))],
            commit: proof => request("/sis/tuition/confirm/", "POST", { review_token: proof }),
            saved: async current => { ui.notify?.(L.saved); await done(current); }, ...options,
        });
    }
    function listFacts(rows) {
        const list = node("dl", { class: "detail-list" });
        for (const [name, value] of rows) list.append(node("dt", {}, name), node("dd", {}, String(value)));
        return list;
    }
    async function open(pending = true, after = null) {
        const body = openDrawer(L.title, undefined, { skipPrivacy: true, record: null }); body.append(text(L.intro));
        const nav = controls(button(pending ? L.all : L.pending, () => open(!pending), "list-ul"));
        if (setup()) nav.append(button(L.schedules, () => schedules(() => open(pending, after)), "collection"),
            button(L.assignment, () => assignment(() => open(pending, after)), "diagram-3"));
        nav.append(button(ui.refundLabels.title, () => ui.refunds().list(() => open(pending, after)), "cash-stack"));
        if (setup()) nav.append(button(ui.refundLabels.policies, () => ui.refunds().policies(() => open(pending, after)), "sliders"));
        nav.append(button(ui.planLabels.requests, () => ui.plans().requests(() => open(pending, after)), "calendar-check"));
        if (setup()) nav.append(button(ui.planLabels.templates, () => ui.plans().templates(() => open(pending, after)), "calendar-range"));
        body.append(nav);
        const result = await call(body, `/sis/tuition/bills/?pending=${pending ? "true" : "false"}${after ? `&after=${encodeURIComponent(after)}` : ""}`);
        if (!active(body)) return;
        const privacy = window.createStudentPrivacyChecks(ui, body, active);
        if (privacy) body.append(privacy.panel);
        for (const r of result.items) body.append(card(`${r.student_label} · ${r.term_label}`,
            text(r.schedule_name), node("p", {}, `${L.pending_total}: ${money(r.pending_minor, r.currency)}`),
            privacy?.button(r.student_id, r.student_label),
            button(L.view, () => bill(r.id, () => open(pending, after), null, null, r), "receipt")));
        if (!result.items.length) body.append(text(L.empty));
        if (result.next_after) body.append(button(L.more, () => open(pending, result.next_after), "chevron-right"));
        if (after) body.append(button(L.back, () => open(pending), "arrow-left"));
    }
    async function schedules(back, after = null) {
        const body = openDrawer(L.schedules); body.append(controls(button(L.back, back, "arrow-left"),
            button(L.new_schedule, () => schedule(null, () => schedules(back, after)), "plus-circle")));
        const result = await call(body, `/sis/tuition/schedules/${after ? `?after=${encodeURIComponent(after)}` : ""}`);
        if (!active(body)) return;
        const privacy = window.createStudentPrivacyChecks(ui, body, active);
        if (privacy) body.append(privacy.panel);
        for (const r of result.items) body.append(card(r.definition.name, text(r.definition.currency),
            button(L.edit, () => schedule(r, () => schedules(back, after)), "pencil"),
            button(ui.refundLabels.schedule_default, () => ui.refunds().assignment("schedule", r.id, () => schedules(back, after)), "cash-stack"),
            button(ui.planLabels.assign, () => ui.plans().assignment(r.id, () => schedules(back, after)), "calendar-range")));
        if (!result.items.length) body.append(text(L.empty));
        if (result.next_after) body.append(button(L.more, () => schedules(back, result.next_after), "chevron-right"));
    }
    async function schedule(saved, back) {
        const body = openDrawer(saved ? L.edit : L.new_schedule); body.append(button(L.back, back, "arrow-left"));
        const d = saved?.definition, fields = [["name", L.name], ["currency", L.currency, "currency"],
            ["income", L.income, "lookup", "ledger"], ["reason", L.reason, "textarea"]];
        const form = await buildForm(fields, { name: d?.name || "", currency: d?.currency || "USD", income: d?.income.id });
        if (!active(body)) return;
        const rows = [], host = node("div"); let serial = 0;
        form.append(node("h3", { class: "h5" }, L.brackets), text(L.bracket_help), host);
        async function add(b = null) {
            if (rows.length >= 12) return;
            form.dispatchEvent(new Event("change"));
            const n = ++serial;
            const keys = ["from_milli", "through_milli", "flat_minor", "rate_minor", "rate_from_milli", "cap_minor"];
            const rowFields = keys.map(key => [
                `bracket_${n}_${key}`, L[key], key.endsWith("milli") ? "credits" : "money", null, key !== "cap_minor",
            ]);
            const preset = {}, currency = form.elements.currency.value;
            for (const key of keys) preset[`bracket_${n}_${key}`] = key.endsWith("milli")
                ? ((b?.[key] ?? (key === "through_milli" ? 999999 : 0)) / 1000).toFixed(3)
                : ((b?.[key] ?? 0) / scale(currency)).toFixed(Math.log10(scale(currency)));
            if (b?.cap_minor === undefined) preset[`bracket_${n}_cap_minor`] = "";
            const built = await buildForm(rowFields, preset);
            if (!active(body) || recovery(body).pending) return;
            const legend = node("legend", { class: "h6" }, `${L.bracket} ${rows.length + 1}`);
            const box = node("fieldset", { class: "record-form-section bg-white border rounded p-3 mb-3" }, legend,
                ...built.children);
            for (const input of box.querySelectorAll("input[type=number]")) {
                input.max = input.name.endsWith("milli") ? "999.999" : String(2000000000 / scale(currency));
                if (!input.name.endsWith("milli")) input.min = "0";
            }
            const row = { box, fields: rowFields, keys, legend };
            const renumber = () => rows.forEach((r, i) => { r.legend.textContent = `${L.bracket} ${i + 1}`; });
            const move = step => { const i = rows.indexOf(row), j = i + step; if (j < 0 || j >= rows.length) return;
                [rows[i], rows[j]] = [rows[j], rows[i]]; host.replaceChildren(...rows.map(r => r.box)); renumber();
                form.dispatchEvent(new Event("change")); };
            box.append(controls(button(L.up, () => move(-1), "arrow-up"), button(L.down, () => move(1), "arrow-down"),
                button(L.remove_bracket, () => { rows.splice(rows.indexOf(row), 1); box.remove(); renumber();
                    form.dispatchEvent(new Event("change")); }, "trash")));
            rows.push(row); host.append(box); form.dispatchEvent(new Event("change"));
        }
        for (const b of d?.brackets || [null]) await add(b);
        form.append(controls(button(L.add_bracket, () => add(), "plus-circle")));
        const capture = () => ({ ...formData(form, fields), brackets: rows.map(r => {
            const parsed = formData(form, r.fields);
            return Object.fromEntries(r.keys.map((key, i) => [key, parsed[r.fields[i][0]]])
                .filter(([, value]) => value !== undefined));
        }) });
        reviewForm(body, form, () => call(body, "/sis/tuition/schedule/review/", "POST", { ...capture(), id: saved?.id || null,
            version: saved?.version || 0 }), r => [listFacts([[L.name, r.definition.name], [L.currency, r.definition.currency],
            [L.income, `${r.definition.income.code} · ${r.definition.income.title}`]]), ...r.definition.brackets.map((b, i) =>
            card(`${L.bracket} ${i + 1}`, listFacts([[L.from_milli, b.from_milli / 1000], [L.through_milli, b.through_milli / 1000],
                [L.flat_minor, money(b.flat_minor, r.definition.currency)], [L.rate_minor, money(b.rate_minor, r.definition.currency)],
                [L.rate_from_milli, b.rate_from_milli / 1000],
                ...(b.cap_minor === undefined ? [] : [[L.cap_minor, money(b.cap_minor, r.definition.currency)]])])))], back, {
                    capture, current: result => currentSchedule(body, result.id),
                    refresh: async () => {
                        if (saved) saved = await currentSchedule(body, saved.id);
                        else await call(body, "/sis/tuition/schedules/");
                    },
                });
    }
    async function assignment(back, preset = {}) {
        const body = openDrawer(L.assignment); body.append(button(L.back, back, "arrow-left"), text(L.scope_help));
        const fields = [["scope", L.scope, "choice", ["student", "program", "term"].map(value => ({ value, label: L[value] }))],
            ["reason", L.reason, "textarea"]];
        const form = await buildForm(fields, { scope: preset.scope || "term" });
        if (!active(body)) return;
        const targetHost = node("div"), scheduleSelect = node("select", { id: "tuition-assigned-schedule", class: "form-select" },
            node("option", { value: "" }, L.fallback));
        form.append(targetHost, node("div", { class: "mb-3" }, node("label", { for: scheduleSelect.id, class: "form-label" }, L.schedule), scheduleSelect));
        const status = node("p", { class: "form-text", role: "status" }); form.append(status);
        let current = null, sequence = 0, target = null, next = null;
        async function loadSchedules(after = null) {
            const page = await call(body, `/sis/tuition/schedules/${after ? `?after=${encodeURIComponent(after)}` : ""}`);
            if (!active(body)) return;
            for (const r of page.items) if (![...scheduleSelect.options].some(o => o.value === r.id)) scheduleSelect.append(
                node("option", { value: r.id }, `${r.definition.name} · ${r.definition.currency}`));
            next = page.next_after; more.hidden = !next;
        }
        const more = button(L.more, () => loadSchedules(next), "chevron-right"); form.append(more);
        async function read() {
            if (!active(body) || recovery(body).pending) return;
            form.dispatchEvent(new Event("input"));
            const seq = ++sequence; current = null; scheduleSelect.disabled = true; status.textContent = L.loading;
            if (!target?.value) { status.textContent = ""; return; }
            const scope = form.elements.scope.value, value = target.value;
            const result = await currentAssignment(body, scope, value);
            if (!active(body) || recovery(body).pending || seq !== sequence) return;
            const selected = result.record?.definition.schedule_id;
            if (selected && ![...scheduleSelect.options].some(o => o.value === selected)) {
                const s = await currentSchedule(body, selected);
                if (!active(body) || recovery(body).pending || seq !== sequence) return;
                scheduleSelect.append(node("option", { value: s.id }, `${s.definition.name} · ${s.definition.currency}`));
            }
            current = result; scheduleSelect.value = selected || ""; scheduleSelect.disabled = false;
            status.textContent = L.current;
        }
        async function targetField() {
            if (!active(body) || recovery(body).pending) return;
            ++sequence; current = null; targetHost.replaceChildren();
            const scope = form.elements.scope.value;
            const built = await buildForm([["scope_id", L.target, "lookup", { student: "students", program: "programs", term: "terms" }[scope]]],
                { scope_id: preset.scope === scope ? preset.scope_id : "" });
            if (!active(body) || recovery(body).pending || form.elements.scope.value !== scope) return;
            targetHost.append(...built.children); target = form.elements.scope_id; target.addEventListener("change", () => task(read));
            if (target.value) await read();
        }
        form.elements.scope.addEventListener("change", () => task(targetField));
        await loadSchedules(); await targetField();
        if (!active(body)) return;
        const capture = () => ({ scope: form.elements.scope.value, scope_id: target?.value,
            schedule_id: scheduleSelect.value || null, reason: form.elements.reason.value });
        reviewForm(body, form, () => {
            if (!current || current.scope !== form.elements.scope.value || current.scope_id !== target?.value) throw new Error(L.loading);
            return call(body, "/sis/tuition/assignment/review/", "POST", { scope: current.scope, scope_id: current.scope_id,
                schedule_id: scheduleSelect.value || null, version: current.record?.version || 0, reason: form.elements.reason.value });
        }, () => [listFacts([[L.scope, L[current.scope]], [L.target, current.label],
            [L.schedule, scheduleSelect.selectedOptions[0].textContent]])], back, {
                capture, current: () => currentAssignment(body, current.scope, current.scope_id),
                refresh: async draft => {
                    const observed = await currentAssignment(body, draft.scope, draft.scope_id);
                    if (active(body)) { current = observed; status.textContent = L.current; }
                },
            });
    }
    async function bill(id, back = () => open(), after = null, observed = null, original = null) {
        const body = openDrawer(L.title, undefined, { pendingPrivacy: true }); body.append(button(L.back, back, "arrow-left"));
        const data = observed ?? await currentBill(body, id, original, after);
        if (!active(body)) return;
        ui.setStudentPrivacy(body, data.student_id);
        body.append(card(`${data.student_label} · ${data.term_label}`, text(data.schedule_name),
            listFacts([[L.credits, data.credits_milli / 1000], [L.pending_total, money(data.pending_minor, data.currency)]])), text(L.pending_notice));
        body.append(window.tuitionCalculation.render(data, node, money, L));
        if (Number.isSafeInteger(data.adjustment_minor) && data.adjustment_minor > 0) {
            body.append(node("p", { class: "alert alert-warning", role: "status" },
                L.adjustment.replace("{amount}", money(data.adjustment_minor, data.currency))));
        }
        const again = (observed = null) => bill(id, back, after, observed, data);
        if (can('sis:finance:post')) body.append(window.privateReceiptFinder({
            node, task, body, labels: L, read: operation => receipt(body, data, operation),
            show: saved => showReceipt(data, saved, again),
        }));
        body.append(button(ui.refundLabels.view_bill, () => ui.refunds().list(again, id, null, null, data), "cash-stack"));
        body.append(button(ui.planLabels.title, () => ui.plans().show(id, again, null, null, data), "calendar-range"));
        if (data.account_id && setup()) body.append(button(ui.refundLabels.account_override,
            () => ui.refunds().assignment("account", data.account_id, again), "sliders"));
        if (data.lines.length && can("sis:finance:post")) {
            body.append(button(L.issue, () => invoiceForm(data, again), "receipt", true));
        }
        if (data.can_reprice && setup()) body.append(button(L.reprice, () => reprice(data, again), "arrow-clockwise"));
        for (const line of data.lines) body.append(card(line.name, ...feeDetails(line, data.currency),
            node("p", {}, money(line.minor, data.currency))));
        body.append(node("h3", { class: "h5" }, L.invoices));
        for (const inv of data.invoices) body.append(card(inv.reference, text(`${inv.issued_at.slice(0, 10)} · ${money(inv.total_minor, data.currency)}`),
            button(L.invoice, () => invoice(inv.id, again, L.back_bill, null, data), "file-earmark-text")));
        if (data.next_invoice_after) body.append(button(L.more, () => bill(id, back, data.next_invoice_after, null, data), "chevron-right"));
    }
    async function reprice(data, back) {
        const body = openDrawer(L.reprice, undefined, { studentId: data.student_id }); body.append(button(L.back_bill, back, "arrow-left"), text(L.reprice_help));
        const fields = [["reason", L.reason, "textarea"]], form = await buildForm(fields);
        if (!active(body)) return;
        reviewForm(body, form, () => call(body, `/sis/tuition/bills/${data.id}/reprice/`, "POST",
            { version: data.version, reason: form.elements.reason.value }), r => [text(r.definition.snapshot.definition.name)],
        current => back(current), {
            checkSaved: checkSaved(body, data, back),
            capture: () => formData(form, fields), current: () => currentBill(body, data.id, data),
            refresh: async () => {
                const current = await currentBill(body, data.id, data);
                if (!active(body)) return;
                if (!current.can_reprice) await back(current);
                else data = current;
            },
        });
    }
    async function invoiceForm(data, back, draft = null) {
        const body = openDrawer(L.issue, undefined, { studentId: data.student_id }); body.append(button(L.back_bill, back, "arrow-left"), text(L.invoice_help));
        const fields = [["due_on", L.due_on, "date"], ["reason", L.reason, "textarea"]];
        const form = await buildForm(fields, { due_on: data.default_due_on, ...draft });
        if (!active(body)) return;
        form.dataset.currency = data.currency;
        const rows = [];
        for (const [i, line] of data.lines.entries()) {
            const key = `invoice_line_${i}`, descriptor = [[key, L.amount, "money"]];
            const inputForm = await buildForm(descriptor, { [key]: ((draft?.lines.find(l => l.key === line.key)?.minor ?? line.minor) / scale(data.currency)).toFixed(Math.log10(scale(data.currency))) });
            if (!active(body)) return;
            const box = card(line.name, ...feeDetails(line, data.currency), text(`${L.quoted}: ${money(line.quoted_minor, data.currency)}`), ...inputForm.children);
            form.append(box); const input = form.elements[key]; input.min = "0"; input.step = String(1 / scale(data.currency));
            input.max = String(2000000000 / scale(data.currency));
            box.firstElementChild.append(controls(button(L.exclude, () => { input.value = "0"; form.dispatchEvent(new Event("input")); }, "x-circle"),
                button(L.restore, () => { input.value = String(line.minor / scale(data.currency)); form.dispatchEvent(new Event("input")); }, "arrow-counterclockwise")));
            rows.push({ key, descriptor, line });
        }
        const capture = () => ({ due_on: form.elements.due_on.value, reason: form.elements.reason.value,
            lines: rows.map(r => ({ key: r.line.key, minor: formData(form, r.descriptor)[r.key] })) });
        reviewForm(body, form, () => call(body, `/sis/tuition/bills/${data.id}/review/`, "POST", {
            version: data.version, ...capture() }), r => [
                listFacts([[L.reference, r.definition.reference], [L.due_on, r.definition.due_on]]),
                ...r.definition.lines.map(l => card(l.name, listFacts([[L.quoted, money(l.quoted_minor, data.currency)],
                    [L.amount, money(l.minor, data.currency)]])))], result => invoice(result.id, back, L.back_bill, result, data), {
                        checkSaved: checkSaved(body, data, back),
                        capture, current: result => currentInvoice(body, result.id, data),
                        refresh: async draft => {
                            const current = await currentBill(body, data.id, data);
                            if (active(body)) await (current.lines.length ? invoiceForm(current, back, draft) : bill(data.id, back, null, current));
                        },
                    });
    }
    async function invoice(id, back, backLabel = L.back_bill, observed = null, original = null) {
        const body = openDrawer(L.invoice, undefined, { pendingPrivacy: true }); body.append(button(backLabel, back, "arrow-left"));
        const r = observed ?? await currentInvoice(body, id, original);
        if (!active(body)) return;
        ui.setStudentPrivacy(body, r.student_id);
        body.append(listFacts([[L.reference, r.reference], [L.student, r.recipient.name], [L.term, r.term_label],
            [L.issued, r.issued_at], [L.due_on, r.due_on], [L.total, money(r.total_minor, r.currency)]]));
        for (const line of r.lines) {
            const amounts = [[L.invoiced_amount, money(line.minor, r.currency)]];
            const adjusted = Number.isSafeInteger(line.quoted_minor) && line.quoted_minor >= 0
                && line.quoted_minor !== line.minor;
            if (adjusted) amounts.unshift([L.quoted, money(line.quoted_minor, r.currency)]);
            body.append(card(line.name, ...feeDetails(line, r.currency),
                ...window.tuitionCalculation.capDetails(line, r.currency, node, money, L), listFacts(amounts),
                ...(adjusted && line.minor === 0 ? [text(L.excluded_line)] : [])));
        }
        const links = controls(node("a", { class: "btn btn-outline-primary", href: `/sis/tuition/invoices/${encodeURIComponent(id)}/print/`,
            target: "_blank", rel: "noopener" }, node("i", { class: "bi bi-printer me-2", "aria-hidden": "true" }), L.print));
        if (r.account_id) links.append(button(L.open_account, () => openRecord("accounts", { id: r.account_id, student_id: r.student_id, term_id: r.term_id },
            { backLabel: L.back_invoice, back: () => invoice(id, back, backLabel, null, { ...r, id: r.bill_id }) }), "wallet2"));
        body.append(links);
    }
    return { open, assignment, bill, invoice };
};
