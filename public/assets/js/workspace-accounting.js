window.createWorkspaceStudentLedger = function (ui) {
    "use strict";
    const { node, request, task, can, table, buildForm, formData, openDrawer, openRecord, actionMenu } = ui;
    const L = ui.labels;
    const sourceKeys = ["manual_charge", "section_fee", "term_tuition", "term_fee", "credit_tuition", "credit_fee"];
    const methodKeys = ["cash", "check", "card", "bank_transfer", "wire_transfer", "money_order", "paypal", "loan", "scholarship", "grant", "other"];
    const button = (label, run, icon = "arrow-right", primary = false) => node("button", {
        type: "button", class: `btn ${primary ? "btn-primary" : "btn-outline-primary"}`,
        onclick: (event) => task(run, event.currentTarget),
    }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const card = (title, ...content) => node("section", { class: "card border bg-white shadow-sm mb-3" },
        node("div", { class: "card-body" }, node("h3", { class: "h6 mb-3" }, title), ...content));
    const controls = (...children) => node("div", { class: "d-flex flex-wrap gap-2" }, ...children);
    const text = (value) => node("p", { class: "form-text" }, value);
    const identity = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    async function call(body, path, method = "GET", data) {
        try { return await request(path, method, data); }
        catch (error) {
            if ([401, 403].includes(error.status) && body.isConnected) body.replaceChildren(
                node("p", { class: "alert alert-warning", role: "status" }, L.denied));
            throw error;
        }
    }
    function amount(value, currency) {
        const formatter = new Intl.NumberFormat(undefined, { style: "currency", currency });
        const places = formatter.resolvedOptions().maximumFractionDigits;
        const minor = BigInt(value), absolute = minor < 0n ? -minor : minor, divisor = 10n ** BigInt(places);
        const whole = new Intl.NumberFormat().format(absolute / divisor);
        const decimal = new Intl.NumberFormat().formatToParts(1.1).find((p) => p.type === "decimal")?.value || ".";
        const fraction = places ? decimal + String(absolute % divisor).padStart(places, "0") : "";
        return `${currency} ${minor < 0n ? "−" : ""}${whole}${fraction}`;
    }
    function reviewPanel(body, form, fields, endpoint, values, after, options = {}) {
        const preview = node("div", { "aria-live": "polite" });
        const submit = node("button", { type: "submit", class: "btn btn-primary" }, L.review);
        const inputs = node("fieldset", { class: "border-0 p-0 m-0" },
            node("legend", { class: "visually-hidden" }, L.review_title), ...form.children, submit);
        form.append(inputs);
        body.append(form, preview);
        let proof = null, revision = 0, busy = false, uncertain = false;
        const active = () => body.isConnected && form.isConnected && preview.isConnected;
        const feedback = node("p", { role: "status", tabindex: "-1", class: "alert alert-warning text-break" });
        const denied = error => {
            if (![403, 404].includes(error.status)) return false;
            proof = null; revision++;
            const message = node("p", { role: "status", tabindex: "-1", class: "alert alert-warning" }, L.denied);
            body.replaceChildren(message); message.focus();
            return true;
        };
        const invalidate = () => { revision += 1; proof = null; preview.replaceChildren(); };
        form.addEventListener("input", invalidate);
        form.addEventListener("change", invalidate);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            if (busy || uncertain || !form.reportValidity()) return;
            task(async () => {
                busy = true;
                proof = null; preview.replaceChildren();
                const requestedRevision = ++revision;
                const draft = values(formData(form, fields));
                let reviewed;
                try {
                    reviewed = await request(endpoint, "POST", draft);
                } catch (error) {
                    if (!active() || revision !== requestedRevision || denied(error)) return;
                    if (error.status === 401) throw error;
                    feedback.textContent = L.review_failed;
                    preview.replaceChildren(feedback); feedback.focus();
                    return;
                } finally { busy = false; }
                if (!active() || revision !== requestedRevision) return;
                if (options.verifyReview && !options.verifyReview(reviewed, draft)) {
                    feedback.textContent = L.review_changed;
                    preview.replaceChildren(feedback);
                    feedback.focus();
                    return;
                }
                proof = reviewed.review_token;
                const details = node("dl", { class: "detail-list" });
                const d = reviewed.definition;
                for (const key of ["receivable", "charge", "payment", "refund"]) {
                    if (d[key]) details.append(node("dt", {}, L[key]), node("dd", {}, `${d[key].code} · ${d[key].title}`));
                }
                for (const [field, prefix] of [["charge_sources", "source"], ["payment_methods", "method"]]) {
                    for (const [key, account] of Object.entries(d[field] || {})) details.append(
                        node("dt", {}, L[`${prefix}_${key}`]), node("dd", {}, `${account.code} · ${account.title}`));
                }
                for (const [key, label] of [["label", L.label], ["starts_on", L.start], ["ends_on", L.end], ["timezone", L.timezone]]) {
                    if (d[key]) details.append(node("dt", {}, label), node("dd", {}, d[key]));
                }
                const fees = d.service_fees || d;
                for (const key of ["cash", "liability", "expense", "application", "transcript", "asset"]) {
                    if (fees[key]) details.append(node("dt", {}, L[key]), node("dd", {}, `${fees[key].code} · ${fees[key].title}`));
                }
                if (fees.recognition) details.append(node("dt", {}, L.recognition), node("dd", {}, L[`recognition_${fees.recognition}`]));
                if (d.minor) details.append(node("dt", {}, L.expense_amount), node("dd", {}, amount(d.minor, d.currency)));
                for (const key of ["reference", "posted_on"]) if (d[key]) details.append(node("dt", {}, L[key]), node("dd", {}, d[key]));
                details.append(node("dt", {}, L.reason), node("dd", {}, reviewed.reason));
                const extra = options.render ? options.render(details, reviewed) : null;
                const confirm = button(L.confirm, async () => {
                    if (!proof || busy || !active()) return;
                    busy = true; inputs.disabled = true;
                    const acceptedProof = proof;
                    let accepted;
                    try {
                        accepted = await request(options.confirmPath || "/sis/accounting/confirm/", "POST", { review_token: acceptedProof });
                        if (options.verifyResult && !options.verifyResult(accepted, reviewed)) throw new Error();
                    } catch (error) {
                        if (!active() || revision !== requestedRevision || denied(error)) return;
                        if (error.status === 401) throw error;
                        if ([409, 422].includes(error.status)) {
                            proof = null; uncertain = false;
                            feedback.textContent = L.review_changed;
                            preview.replaceChildren(feedback);
                        } else {
                            uncertain = true;
                            feedback.textContent = L.confirm_unknown;
                            confirm.replaceChildren(L.confirm_retry);
                            confirm.before(feedback);
                        }
                        feedback.focus();
                        return;
                    } finally {
                        busy = false;
                        inputs.disabled = uncertain;
                    }
                    if (!active() || revision !== requestedRevision) return;
                    proof = null; uncertain = false;
                    ui.notify(L.saved); await after(accepted);
                }, "check2-circle", true);
                preview.replaceChildren(card(L.review_title, text(options.help || L.review_help), details, extra, confirm));
                confirm.focus();
            }, submit);
        });
    }
    async function mapping(saved, currency, after) {
        const body = openDrawer(L.mapping, L.kicker);
        body.append(button(L.back, after, "arrow-left"), text(L.mapping_help));
        const d = saved.book?.definition;
        const fields = [["timezone", L.timezone], ["receivable_code", L.ar_code], ["receivable_title", L.ar_title],
            ["charge", L.charge, "lookup", "ledger"], ["payment", L.payment, "lookup", "ledger"],
            ["refund", L.refund, "lookup", "ledger"], ["reason", L.reason, "textarea"]];
        const preset = { timezone: d?.timezone || saved.default_timezone || "UTC", receivable_code: d?.receivable.code || `AR.${currency}`,
            receivable_title: d?.receivable.title || L.ar_default, charge: d?.charge.id, payment: d?.payment.id, refund: d?.refund.id };
        const form = await buildForm(fields, preset);
        if (!body.isConnected) return;
        const overrides = node("details", { class: "card border bg-white mb-3" },
            node("summary", { class: "card-header bg-white" }, L.overrides));
        const inner = node("div", { class: "card-body" }, text(L.overrides_help));
        overrides.append(inner);
        const extra = [];
        for (const [prefix, keys, values] of [["source", sourceKeys, d?.charge_sources], ["method", methodKeys, d?.payment_methods]]) {
            for (const key of keys) {
                const name = `${prefix}_${key}`, options = [[name, L[name], "lookup", "ledger", false]];
                const nested = await buildForm(options, { [name]: values?.[key]?.id });
                if (!body.isConnected) return;
                extra.push(options[0]);
                inner.append(...nested.children);
            }
        }
        form.append(overrides);
        reviewPanel(body, form, [...fields, ...extra], "/sis/accounting/mapping/review/", (value) => {
            const output = { currency, timezone: value.timezone, receivable_code: value.receivable_code,
                receivable_title: value.receivable_title, charge: value.charge, payment: value.payment,
                refund: value.refund, reason: value.reason, charge_sources: [], payment_methods: [] };
            for (const [prefix, keys, field] of [["source", sourceKeys, "charge_sources"], ["method", methodKeys, "payment_methods"]]) {
                for (const key of keys) if (value[`${prefix}_${key}`]) output[field].push({ key, account_id: value[`${prefix}_${key}`] });
            }
            return output;
        }, after);
    }
    async function feeMapping(saved, currency, after) {
        const body = openDrawer(L.fees, L.kicker), d = saved.book.definition.service_fees;
        body.append(button(L.back, after, "arrow-left"), text(L.fee_help));
        const fields = ["cash", "liability", "expense", "application", "transcript"].map(key => [key, L[key], "lookup", "ledger"]);
        fields.push(["recognition", L.recognition, "choice", ["acceptance", "receipt"].map(value => ({ value, label: L[`recognition_${value}`] }))],
            ["reason", L.reason, "textarea"]);
        const preset = { recognition: d?.recognition || "acceptance" };
        for (const key of ["cash", "liability", "expense", "application", "transcript"]) preset[key] = d?.[key]?.id || "";
        const form = await buildForm(fields, preset);
        if (!body.isConnected) return;
        reviewPanel(body, form, fields, "/sis/accounting/fees/review/", value => ({ ...value, currency }), after);
    }
    async function expense(saved, currency, after) {
        const body = openDrawer(L.expense_title, L.kicker);
        body.append(button(L.back, after, "arrow-left"), text(L.expense_help));
        const fields = [["currency", L.currency, "currency"], ["amount_minor", L.expense_amount, "money"],
            ["asset", L.asset, "lookup", "ledger"], ["reference", L.reference], ["posted_on", L.posted_on, "date"],
            ["reason", L.reason, "textarea"]];
        const form = await buildForm(fields, { currency, asset: saved.book.definition.service_fees.cash.id,
            posted_on: saved.default_date });
        if (!body.isConnected) return;
        form.elements.currency.disabled = true;
        const places = new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits;
        form.elements.amount_minor.min = form.elements.amount_minor.step = String(10 ** -places);
        form.elements.amount_minor.max = String(2000000000 / 10 ** places);
        form.elements.reference.pattern = "[A-Z0-9][A-Z0-9._\\x2D\\x2F]{0,79}";
        reviewPanel(body, form, fields, "/sis/accounting/expense/review/", value => ({ ...value, currency }),
            result => openRecord("journals", { id: result.id }, { backLabel: L.back, back: after }));
    }
    async function createPeriod(currency, after) {
        const body = openDrawer(L.open_period, L.kicker);
        body.append(button(L.back, after, "arrow-left"), text(L.period_help));
        const fields = [["label", L.label], ["starts_on", L.start, "date"], ["ends_on", L.end, "date"], ["reason", L.reason, "textarea"]];
        const form = await buildForm(fields);
        if (!body.isConnected) return;
        reviewPanel(body, form, fields, "/sis/accounting/periods/review/", (value) => ({ ...value, currency }), after);
    }
    async function closing(period, scan, currency, after) {
        const body = openDrawer(period.definition.closed ? L.reopen : L.close, L.kicker);
        body.append(button(L.back, after, "arrow-left"), card(period.definition.label,
            text(`${period.definition.starts_on} – ${period.definition.ends_on}`), text(L.close_help)));
        const fields = [["reason", L.reason, "textarea"]], form = await buildForm(fields);
        if (!body.isConnected) return;
        reviewPanel(body, form, fields, `/sis/accounting/periods/${period.id}/review/`, (value) => ({ ...value,
            action: period.definition.closed ? "reopen" : "close", ...(scan ? { reconciliation: scan.continuation } : {}) }), after);
    }
    async function verification(period, currency, back, state = null, validate = false, onVerified = null) {
        const body = openDrawer(L.verification, L.kicker);
        body.append(button(L.back, back, "arrow-left"), card(period.definition.label, text(L.scan_help)));
        const panel = node("div", { "aria-live": "polite" });
        body.append(panel);
        let current = state;
        async function load(token = null) {
            const data = await call(body, `/sis/accounting/periods/${period.id}/reconcile/`, "POST",
                token ? { continuation: token } : {});
            if (!body.isConnected) return;
            current = data;
            render();
        }
        function render() {
            panel.replaceChildren();
            panel.append(card(L.verification, text(L.progress.replace("{checked}", current.checked).replace("{total}", current.total)),
                text(`${L.net}: ${amount(current.ar_net_minor, currency)}`)));
            const rows = current.items.map((item) => [item.reference, item.posted_on, amount(item.ar_effect_minor, currency),
                button(L.view_journal, () => openRecord("journals", { id: item.journal_id, reference: item.reference,
                    posted_on: item.posted_on, currency }, { backLabel: L.back_scan,
                    back: () => verification(period, currency, back, current, true, onVerified) }), "journal-text")]);
            if (rows.length) panel.append(node("div", { class: "table-responsive" }, table([L.journal, L.date, L.effect, L.actions], rows, L.verification)));
            else panel.append(text(current.total === 0 ? L.empty : L.verified));
            if (current.done) {
                panel.append(node("p", { class: "alert alert-success", role: "status" }, L.verified));
                if (onVerified) panel.append(button(L.open_activate, () => onVerified(current), "check2-circle", true));
                else if (!period.definition.closed && can("sis:finance:close")) panel.append(button(L.close,
                    () => closing(period, current, currency, back), "lock", true));
            } else panel.append(button(L.scan_next, () => load(current.continuation), "arrow-right", true));
            panel.append(button(L.scan_restart, () => verification(period, currency, back, null, false, onVerified), "arrow-clockwise"));
        }
        if (current && validate) {
            await call(body, `/sis/accounting/periods/${period.id}/reconcile/`, "POST", { continuation: current.continuation });
            if (body.isConnected) render();
        } else await load();
    }
    function openingOptions(currency, action, bookId) {
        const trim = value => value.replace(/^[ \t\r\n\v\0]+|[ \t\r\n\v\0]+$/g, "");
        return { confirmPath: "/sis/accounting/opening/confirm/", help: L.open_review_help,
            verifyReview(review, draft) {
                const definition = review?.definition, conversion = definition?.conversion;
                if (!conversion || definition.currency !== currency || review.action !== action
                    || conversion.status !== (action === "activate" ? "active" : "pending")
                    || !Number.isSafeInteger(review.position) || review.position < 0
                    || !Number.isSafeInteger(conversion.accounts) || conversion.accounts < 0
                    || review.reason !== trim(draft.reason)
                    || typeof review.review_token !== "string" || !review.review_token || review.review_token.length > 262144
                    || !Array.isArray(review.rows)) return false;
                if (action === "page") return review.rows.length > 0 && review.rows.length <= draft.size;
                if (review.rows.length !== 0) return false;
                if (action === "activate") return true;
                if (conversion.reference !== draft.reference || conversion.expected_debits !== draft.expected_debits
                    || conversion.expected_credits !== draft.expected_credits) return false;
                if (action === "totals") return true;
                return conversion.expected_accounts === draft.expected_accounts && conversion.posted_on === draft.posted_on
                    && definition.timezone === trim(draft.timezone) && definition.receivable?.code === trim(draft.receivable_code)
                    && definition.receivable?.title === trim(draft.receivable_title)
                    && conversion.counterpart?.id === draft.counterpart
                    && ["charge", "payment", "refund"].every(key => definition[key]?.id === draft[key])
                    && identity(review.period?.book_id) && review.period.starts_on === draft.starts_on
                    && review.period.ends_on === draft.ends_on && review.period.label === trim(draft.period_label);
            },
            verifyResult(result, review) {
                return identity(result?.id) && result.id === (bookId ?? review.period?.book_id)
                    && result.action === action && result.position === review.position + 1
                    && result.accounts === review.definition.conversion.accounts;
            },
            render(details, reviewed) {
                details.classList.add("payment-setup-details");
                const c = reviewed.definition.conversion;
                for (const [label, value] of [[L.open_counterpart, `${c.counterpart.code} · ${c.counterpart.title}`],
                    [L.open_reference, c.reference], [L.posted_on, c.posted_on],
                    [L.open_count, `${c.accounts} / ${c.expected_accounts}`],
                    [L.open_debits, `${amount(c.debits, currency)} / ${amount(c.expected_debits, currency)}`],
                    [L.open_credits, `${amount(c.credits, currency)} / ${amount(c.expected_credits, currency)}`]]) {
                    details.append(node("dt", {}, label), node("dd", { class: "text-break" }, value));
                }
                if (!reviewed.rows.length) return null;
                const panel = node("div");
                const privacy = window.createStudentPrivacyChecks(ui, panel, window.privateWorkflowActive);
                if (privacy) panel.append(privacy.panel);
                const rows = reviewed.rows.map(row => {
                    const name = row.label || `${L.open_account} …${row.account_id.slice(-6)}`;
                    const check = privacy && identity(row.student_id) && identity(row.account_id)
                        ? privacy.button(row.account_id, name, { account: true, expectedStudent: row.student_id }) : null;
                    return [node("div", {}, name, check), row.term_code, String(row.account_position),
                        amount(row.balance_minor, currency)];
                });
                panel.append(node("div", { class: "table-responsive mb-3", tabindex: "0", role: "region",
                    "aria-label": L.open_page }, table([L.open_account, L.open_term, L.open_source_position, L.open_balance],
                    rows, L.open_page)));
                return panel;
            } };
    }
    function totalsFields() {
        return [["debit_total", L.open_debit_total], ["credit_total", L.open_credit_total],
            ["reference", L.open_reference], ["source_reviewed", L.open_attestation, "checkbox"],
            ["reason", L.reason, "textarea"]];
    }
    function totalsInputs(form, currency) {
        const places = new Intl.NumberFormat(undefined, { style: "currency", currency }).resolvedOptions().maximumFractionDigits;
        for (const key of ["debit_total", "credit_total"]) {
            form.elements[key].inputMode = "decimal";
            form.elements[key].pattern = places ? `[0-9]+(?:\\.[0-9]{1,${places}})?` : "[0-9]+";
            form.elements[key].maxLength = 32;
        }
        function minor(value) {
            const [whole, fraction = ""] = value.trim().split(".");
            return BigInt(whole + fraction.padEnd(places, "0")).toString();
        }
        return value => {
            const output = { ...value, expected_debits: minor(value.debit_total), expected_credits: minor(value.credit_total) };
            delete output.debit_total; delete output.credit_total;
            return output;
        };
    }
    async function openingForm(saved, currency, after, action, scan = null) {
        const body = openDrawer(L[`open_${action}`], L.kicker);
        body.append(button(L.open_back, after, "arrow-left"), text(action === "start" ? L.open_start_help : L.open_review_help));
        if (action === "start") body.append(text(L.open_retained_help));
        const c = saved.book?.definition.conversion;
        let fields, preset = {}, values = value => value;
        if (action === "start") {
            fields = [["timezone", L.timezone], ["receivable_code", L.ar_code], ["receivable_title", L.ar_title],
                ["charge", L.charge, "lookup", "ledger"], ["payment", L.payment, "lookup", "ledger"],
                ["refund", L.refund, "lookup", "ledger"], ["counterpart", L.open_counterpart, "lookup", "ledger"],
                ["posted_on", L.posted_on, "date"], ["period_label", L.label],
                ["starts_on", L.start, "date"], ["ends_on", L.end, "date"], ...totalsFields()];
            preset = { timezone: saved.default_timezone, receivable_code: `AR.${currency}`, receivable_title: L.ar_default,
                posted_on: saved.default_date, starts_on: saved.default_date };
        } else if (action === "totals") {
            fields = totalsFields();
            preset.reference = c.reference;
        } else if (action === "page") {
            fields = [["size", L.open_page_size, "choice", [1, 5, 10, 20].map(n => ({ value: String(n), label: String(n) }))],
                ["reason", L.reason, "textarea"]];
            preset.size = "20";
        } else {
            fields = [["reason", L.reason, "textarea"]];
        }
        const form = await buildForm(fields, preset);
        if (!body.isConnected) return;
        if (action === "start") {
            body.append(text(L.open_population.replace("{count}", saved.account_count)));
            const groups = [[L.open_mapping_group, ["timezone", "receivable_code", "receivable_title", "charge", "payment", "refund", "counterpart"]],
                [L.open_date_group, ["posted_on", "period_label", "starts_on", "ends_on"]],
                [L.open_source, ["debit_total", "credit_total", "reference", "source_reviewed", "reason"]]];
            for (const [title, keys] of groups) {
                const grid = node("div", { class: "row" }), group = node("fieldset", {
                    class: "border rounded-3 bg-white p-3 mb-3" }, node("legend", { class: "float-none w-auto px-2 h6" }, title), grid);
                for (const key of keys) {
                    const container = form.elements[key].closest(".mb-4");
                    container.classList.add("col-12");
                    if (!["reason", "source_reviewed", "receivable_title", "reference"].includes(key)) container.classList.add("col-md-6");
                    grid.append(container);
                }
                form.append(group);
            }
        }
        if (["start", "totals"].includes(action)) {
            const convert = totalsInputs(form, currency);
            form.elements.source_reviewed.required = true;
            form.elements.reference.pattern = "[A-Z0-9][A-Z0-9._\\x2D\\x2F]{0,79}";
            values = value => convert(value);
        }
        reviewPanel(body, form, fields, `/sis/accounting/opening/${action}/review/`, value => ({
            ...values(value), currency,
            ...(action === "start" ? { expected_accounts: saved.account_count } : {}),
            ...(action === "page" ? { size: Number(value.size) } : {}),
            ...(action === "activate" ? { reconciliation: scan.continuation } : {}),
        }), after, openingOptions(currency, action, saved.book?.id ?? null));
    }
    async function opening(currency, returnTo) {
        const body = openDrawer(L.open_title, L.kicker);
        body.append(button(L.back, returnTo, "arrow-left"), text(L.open_help));
        const saved = await call(body, `/sis/accounting/opening/?currency=${encodeURIComponent(currency)}`);
        if (!body.isConnected) return;
        const back = () => opening(currency, returnTo), c = saved.book?.definition.conversion;
        if (!c) {
            body.append(card(L.open_source, text(L.open_population.replace("{count}", saved.account_count))));
            if (saved.requires_conversion) body.append(button(L.open_start,
                () => openingForm(saved, currency, back, "start"), "diagram-3", true));
            else body.append(text(L.open_unneeded));
            return;
        }
        const list = node("dl", { class: "detail-list payment-setup-details" });
        for (const [label, value] of [[L.status, c.status === "active" ? L.open_active : L.open_pending],
            [L.open_count, `${c.accounts} / ${c.expected_accounts}`], [L.open_reference, c.reference],
            [L.open_debits, `${amount(c.debits, currency)} / ${amount(c.expected_debits, currency)}`],
            [L.open_credits, `${amount(c.credits, currency)} / ${amount(c.expected_credits, currency)}`],
            [L.posted_on, c.posted_on]]) list.append(node("dt", {}, label), node("dd", { class: "text-break" }, value));
        body.append(card(L.open_progress, list));
        body.append(button(L.open_positions, () => positions(currency, back), "list-ul"));
        if (c.status === "active") { body.append(text(L.open_complete)); return; }
        body.append(node("p", { class: "alert alert-warning", role: "status" }, L.open_paused));
        const actions = controls();
        if (c.accounts < c.expected_accounts) actions.append(button(L.open_page,
            () => openingForm(saved, currency, back, "page"), "list-check", true));
        actions.append(button(L.open_totals, () => openingForm(saved, currency, back, "totals"), "pencil-square"));
        if (c.accounts === c.expected_accounts) {
            const period = { id: c.period_id, definition: { closed: false, label: L.open_period } };
            actions.append(button(L.open_reconcile, () => verification(period, currency, back, null, false,
                scan => openingForm(saved, currency, back, "activate", scan)), "check2-square", true));
        }
        body.append(actions);
    }
    async function positions(currency, back, after = null) {
        const body = openDrawer(L.open_positions, L.kicker);
        body.append(button(L.open_back, back, "arrow-left"), text(L.open_labels));
        const data = await call(body, `/sis/accounting/opening/positions/?currency=${encodeURIComponent(currency)}${after ? `&after=${encodeURIComponent(after)}` : ""}`);
        if (!window.privateWorkflowActive(body)) return;
        if (data?.currency !== currency || data.after !== after || !Array.isArray(data.items) || data.items.length > 20
            || data.items.some((row, index) => !identity(row?.account_id) || !identity(row.student_id)
                || !identity(row.term_id) || (row.journal_id !== null && !identity(row.journal_id))
                || row.account_id <= (index === 0 ? after ?? "" : data.items[index - 1].account_id))
            || (data.next_after !== null && (data.items.length !== 20 || data.next_after !== data.items.at(-1).account_id))) {
            const notice = node("p", { class: "alert alert-warning", role: "alert", tabindex: "-1" }, L.denied);
            body.replaceChildren(button(L.open_back, back, "arrow-left"), notice);
            notice.focus();
            return;
        }
        const privacy = window.createStudentPrivacyChecks(ui, body, window.privateWorkflowActive);
        if (privacy) body.append(privacy.panel);
        for (const row of data.items) {
            const name = row.label || `${L.open_account} …${row.account_id.slice(-6)}`;
            const list = node("dl", { class: "detail-list" });
            for (const [label, value] of [[L.open_term, row.term_code], [L.open_balance, amount(row.balance_minor, currency)],
                [L.open_source_position, String(row.account_position)], [L.posted_on, row.posted_on],
                [L.open_reference, row.reference], [L.open_counterpart, `${row.counterpart.code} · ${row.counterpart.title}`]])
                list.append(node("dt", {}, label), node("dd", { class: "text-break" }, value));
            const openSource = (source, id) => {
                privacy?.clear();
                return openRecord(source, { id }, {
                    backLabel: L.open_positions_back, back: () => positions(currency, back, after),
                });
            };
            const actions = controls(button(L.source_account, () => openSource("accounts", row.account_id), "wallet2"));
            if (privacy) actions.prepend(privacy.button(row.account_id, name, { account: true, expectedStudent: row.student_id }));
            if (row.journal_id) actions.append(button(L.view_journal, () => openSource("journals", row.journal_id), "journal-text"));
            body.append(card(name, list, actions));
        }
        if (!data.items.length) body.append(text(L.open_no_positions));
        if (data.next_after) body.append(button(L.open_next_positions, () => positions(currency, back, data.next_after), "arrow-right"));
        if (after) body.append(button(L.open_first_positions, () => positions(currency, back), "arrow-left"));
    }
    async function open(currency = "USD", after = null) {
        const body = openDrawer(L.title, L.kicker);
        body.append(text(L.intro));
        const currencyFields = [["currency", L.currency, "currency"]], form = await buildForm(currencyFields, { currency });
        if (!body.isConnected) return;
        const refresh = node("button", { type: "submit", class: "btn btn-outline-primary" }, L.refresh);
        form.append(refresh);
        form.addEventListener("submit", (event) => { event.preventDefault(); if (form.reportValidity()) task(() =>
            open(formData(form, currencyFields).currency), refresh); });
        body.append(form);
        const saved = await call(body, `/sis/accounting/?currency=${encodeURIComponent(currency)}${after ? `&after=${encodeURIComponent(after)}` : ""}`);
        if (!body.isConnected) return;
        const back = () => open(currency, after);
        if (can("sis:finance:close") && can("sis:finance:read")) body.append(card(L.open_title,
            text(L.open_help), button(L.open_title, () => opening(currency, back), "arrow-repeat")));
        if (saved.book?.definition.conversion?.status === "pending") {
            body.append(node("p", { class: "alert alert-warning", role: "status" }, L.open_paused));
            return;
        }
        if (!saved.book) body.append(node("p", { class: "alert alert-info" }, L.inactive));
        const mappingCard = card(L.mapping, text(L.mapping_help));
        if (saved.book) {
            const list = node("dl", { class: "detail-list" });
            for (const key of ["receivable", "charge", "payment", "refund"]) {
                const value = saved.book.definition[key];
                list.append(node("dt", {}, L[key]), node("dd", {}, `${value.code} · ${value.title}`));
            }
            list.append(node("dt", {}, L.timezone), node("dd", {}, saved.book.definition.timezone));
            mappingCard.firstElementChild.append(list);
        }
        mappingCard.firstElementChild.append(button(L.configure, () => mapping(saved, currency, back), "diagram-3"));
        body.append(mappingCard);
        if (!saved.book) return;
        const fees = saved.book.definition.service_fees;
        const feeCard = card(L.fees, text(L.fee_help));
        if (!fees) feeCard.firstElementChild.append(text(L.fee_inactive));
        else {
            const list = node("dl", { class: "detail-list" });
            for (const key of ["cash", "liability", "expense", "application", "transcript"]) list.append(
                node("dt", {}, L[key]), node("dd", {}, `${fees[key].code} · ${fees[key].title}`));
            list.append(node("dt", {}, L.recognition), node("dd", {}, L[`recognition_${fees.recognition}`]));
            feeCard.firstElementChild.append(list, button(L.expense_title, () => expense(saved, currency, back), "receipt"));
        }
        if (can("sis:fees:configure")) feeCard.firstElementChild.append(button(L.fee_configure,
            () => feeMapping(saved, currency, back), "diagram-3"));
        body.append(feeCard);
        const periods = card(L.periods, text(L.period_help), button(L.open_period, () => createPeriod(currency, back), "calendar-plus"));
        for (const p of saved.periods) {
            const actions = controls();
            if (can("sis:finance:read")) actions.append(button(L.reconcile, () => verification(p, currency, back), "check2-square"));
            if (p.definition.closed && can("sis:finance:close") && can("sis:finance:read")) actions.append(actionMenu(L.more,
                [{ label: L.reopen, icon: "unlock", run: () => closing(p, null, currency, back) }], { context: p.definition.label }));
            periods.firstElementChild.append(card(p.definition.label,
                text(`${p.definition.starts_on} – ${p.definition.ends_on}`),
                node("p", {}, node("span", { class: `badge ${p.definition.closed ? "text-bg-secondary" : "text-bg-success"}` },
                    p.definition.closed ? L.closed : L.open)), actions));
        }
        if (!saved.periods.length) periods.firstElementChild.append(text(L.no_periods));
        if (saved.next_after) periods.firstElementChild.append(button(L.more_periods, () => open(currency, saved.next_after), "arrow-right"));
        if (after) periods.firstElementChild.append(button(L.back, () => open(currency), "arrow-left"));
        body.append(periods);
    }
    return { open };
};
