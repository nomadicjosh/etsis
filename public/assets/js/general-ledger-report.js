window.createGeneralLedgerReport = function (ui) {
    "use strict";
    const { node, request, task, table, openDrawer, openRecord } = ui, L = ui.labels;
    let generation = 0;
    const button = (label, run) => node("button", { type: "button", class: "btn btn-outline-primary",
        onclick: event => task(run, event.currentTarget) }, label);
    const text = value => node("p", { class: "form-text" }, value);
    const amount = (value, currency) => value.decimal === null
        ? L.minor.replace("{currency}", currency).replace("{minor}", value.minor)
        : `${currency} ${value.decimal}`;
    const wrap = (caption, headers, rows) => node("div", { class: "table-responsive", tabindex: "0",
        role: "region", "aria-label": caption }, table(headers, rows, caption));
    function screen(title) {
        generation += 1;
        const root = node("section", {}, text(L.help), text(L.reversals));
        openDrawer(title, L.title).append(root);
        return root;
    }
    const current = (root, revision) => root.isConnected && generation === revision;
    function failure(target, error) {
        target.replaceChildren(node("p", { class: "alert alert-warning", role: "status" },
            [401, 403].includes(error.status) ? L.denied : L.error));
    }
    function pager(target, offset, next, load) {
        const controls = node("div", { class: "d-flex flex-wrap gap-2 mt-3" });
        if (offset > 0) controls.append(button(L.previous, () => load(offset - 20)));
        if (next !== null) controls.append(button(L.more, () => load(next)));
        target.append(controls);
    }
    function totals(data, currency) {
        return node("dl", { class: "detail-list" },
            node("dt", {}, L.debits), node("dd", {}, amount(data.debits, currency)),
            node("dt", {}, L.credits), node("dd", {}, amount(data.credits, currency)),
            ...(data.net ? [node("dt", {}, L.net), node("dd", {}, amount(data.net, currency))] : []));
    }
    function open(preset = { currency: "USD", starts_on: "", ends_on: "" }, saved = null, offset = 0) {
        const root = screen(L.title);
        const form = node("form", { class: "mb-3" });
        for (const [name, label, type] of [["currency", L.currency, "text"], ["starts_on", L.start, "date"],
            ["ends_on", L.end, "date"]]) {
            const id = `ledger-report-${name}`;
            const input = node("input", { id, name, type, class: "form-control", required: "required",
                value: preset[name], ...(name === "currency" ? { pattern: "[A-Z]{3}", maxlength: "3" } : {}) });
            form.append(node("div", { class: "mb-3" }, node("label", { for: id, class: "form-label" }, label), input));
        }
        const submit = node("button", { type: "submit", class: "btn btn-primary" }, L.run);
        form.append(submit);
        const results = node("div", { "aria-live": "polite", "aria-atomic": "false" });
        root.append(form, results);
        let token = saved, filters = { ...preset };
        const invalidate = () => { generation += 1; token = null; offset = 0; results.replaceChildren(); };
        form.addEventListener("input", invalidate);
        form.addEventListener("change", invalidate);
        async function load(page = 0, fresh = false) {
            if (fresh) token = null;
            const revision = ++generation;
            results.replaceChildren(node("p", { role: "status" }, L.loading));
            try {
                const data = await request("/sis/accounting/report/summary/", "POST", {
                    ...filters, offset: page, ...(token ? { report_token: token } : {}),
                });
                if (!current(root, revision)) return;
                token = data.report_token;
                offset = page;
                const heading = node("h3", { class: "h5", tabindex: "-1" }, L.summary);
                results.replaceChildren(heading,
                    node("p", { role: "status" }, L.count.replace("{count}", String(data.total_items))),
                    node("h4", { class: "h6" }, L.totals), totals(data, data.currency));
                if (!data.items.length) results.append(text(L.empty));
                else results.append(wrap(L.summary, [L.account, L.debits, L.credits, L.net, L.details],
                    data.items.map(row => [`${row.code} · ${row.title}`, amount(row.debits, data.currency),
                        amount(row.credits, data.currency), amount(row.net, data.currency),
                        button(L.details, () => detail(filters, token, row.id, 0, offset))])));
                results.append(button(L.refresh, () => load(0, true)));
                pager(results, page, data.next_offset, load);
                heading.focus();
            } catch (error) {
                if (!current(root, revision)) return;
                token = null;
                failure(results, error);
                throw error;
            }
        }
        form.addEventListener("submit", event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            filters = Object.fromEntries(new FormData(form));
            task(() => load(0, true), submit);
        });
        if (saved) return load(offset);
    }
    async function detail(filters, token, account, offset = 0, summaryOffset = 0) {
        const root = screen(L.detail), revision = generation;
        root.append(button(L.back, () => open(filters, token, summaryOffset)),
            button(L.back_filters, () => open(filters)));
        const results = node("div", { "aria-live": "polite" }, node("p", { role: "status" }, L.loading));
        root.append(results);
        try {
            const data = await request("/sis/accounting/report/detail/", "POST", {
                report_token: token, account_id: account, offset,
            });
            if (!current(root, revision)) return;
            token = data.report_token;
            const heading = node("h3", { class: "h5", tabindex: "-1" }, `${data.account.code} · ${data.account.title}`);
            results.replaceChildren(heading,
                text(L.range.replace("{currency}", data.currency).replace("{start}", data.starts_on).replace("{end}", data.ends_on)),
                node("p", { role: "status" }, L.detail_count.replace("{count}", String(data.total_items))),
                totals(data.account, data.currency), wrap(L.detail,
                    [L.reference, L.posted, L.recorded, L.movement, L.line, L.debits, L.credits, L.journal],
                    data.items.map(row => [row.reference, row.posted_on, row.recorded_at, L[row.movement],
                        String(row.line_number), amount(row.debits, data.currency), amount(row.credits, data.currency),
                        button(L.journal, () => openRecord("journals", { id: row.journal_id, reference: row.reference }, {
                            backLabel: L.back_detail,
                            back: () => detail(filters, token, account, offset, summaryOffset),
                        }))])));
            pager(results, offset, data.next_offset, next => detail(filters, token, account, next, summaryOffset));
            heading.focus();
        } catch (error) {
            if (!current(root, revision)) return;
            failure(results, error);
            throw error;
        }
    }
    return { open };
};
