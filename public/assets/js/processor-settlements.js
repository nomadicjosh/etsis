window.createProcessorSettlements = function (ui) {
    "use strict";
    const { node, request, task, labels: L } = ui;
    let serial = 0;
    const button = (label, run, icon = "arrow-right", primary = false) => node("button", {
        type: "button", class: `btn ${primary ? "btn-primary" : "btn-outline-primary"}`,
        onclick: e => task(run, e.currentTarget),
    }, node("i", { class: `bi bi-${icon} me-2`, "aria-hidden": "true" }), label);
    const text = value => node("p", { class: "form-text text-break" }, value);
    const card = (title, ...children) => node("section", { class: "card bg-white border mb-3" },
        node("div", { class: "card-body text-break" }, node("h3", { class: "h6" }, title), ...children));
    const controls = (...children) => node("div", { class: "d-flex flex-wrap gap-2 mb-3" }, ...children);
    const surface = title => {
        const body = ui.openDrawer(title, L.title, { record: null });
        body.classList.add('processor-reconciliation-task');
        return body;
    };
    const money = (n, currency) => {
        const f = new Intl.NumberFormat(undefined, { style: "currency", currency });
        return f.format(n / 10 ** f.resolvedOptions().maximumFractionDigits);
    };
    async function call(body, path, method = "GET", data) {
        try { return await request(path, method, data); }
        catch (error) {
            if ([401, 403, 404].includes(error.status) && body.isConnected) {
                body.replaceChildren(node("p", { class: "alert alert-warning", role: "status" }, L.denied));
            }
            throw error;
        }
    }
    function field(form, name, label, value = "", type = "text") {
        const id = `settlement-field-${++serial}`;
        const input = node(type === "textarea" ? "textarea" : "input", { id, name, class: "form-control", required: true,
            ...(type === "textarea" ? { rows: 4, maxLength: 2000 } : { type, maxLength: 191 }), value });
        form.append(node("div", { class: "mb-3" }, node("label", { for: id, class: "form-label" }, label), input));
        return input;
    }
    async function select(form, name, label, body, load, initial = "") {
        const id = `settlement-select-${++serial}`, input = node("select", { id, name, class: "form-select", required: true },
            node("option", { value: "" }, L.choose));
        const wrap = node("div", { class: "mb-3" }, node("label", { for: id, class: "form-label" }, label), input);
        form.append(wrap);
        let after = null;
        const more = button(L.more, async () => append(), "chevron-down"); more.classList.add("mt-2");
        async function append() {
            const r = await load(after);
            if (!body.isConnected) return;
            for (const item of r.items) input.append(node("option", { value: item.id },
                item.name ? `${item.name} · ${item.currency} · ${item.live ? L.live : L.test}` : `${item.code} · ${item.title}`));
            after = r.next_after; more.hidden = !after;
        }
        wrap.append(more); await append();
        if (initial && [...input.options].some(o => o.value === initial)) input.value = initial;
        return input;
    }
    function sourceDetails(s) {
        const list = node("dl", { class: "detail-list text-break" });
        for (const [label, value] of [[L.reference, s.transaction_id], [L.kind, L[s.kind]], [L.created_on, s.created_on], [L.available_on, s.available_on],
            [L.currency, s.currency], [L.gross, money(s.gross_minor, s.currency)],
            [L.fee, money(s.fee_minor, s.currency)], [L.net, money(s.net_minor, s.currency)]]) {
            list.append(node("dt", {}, label), node("dd", {}, value));
        }
        return card(L.source, list);
    }
    function definitionDetails(d, lines = [], proposed = false) {
        const existing = !!d.existing_journal, allocated = !!d.existing_journal?.allocation;
        const effects = allocated ? L.allocated_amounts : existing ? L.existing_amounts : L.effects;
        const list = node("dl", { class: "detail-list text-break" });
        for (const [key, label] of [["asset", L.asset], ["expense", L.expense], ["bank", L.bank]]) {
            if (d[key]) list.append(node("dt", {}, label), node("dd", {}, `${d[key].code} · ${d[key].title}`));
        }
        list.append(node("dt", {}, existing ? L.original_date : L.date), node("dd", {}, d.posted_on));
        if (d.bank_reference) list.append(node("dt", {}, L.bank_reference), node("dd", {}, d.bank_reference));
        const table = node("table", { class: "table table-sm align-middle mb-0" }, node("caption", { class: "visually-hidden" }, effects),
            node("thead", {}, node("tr", {}, ...[L.account, L.debit, L.credit].map(label => node("th", { scope: "col" }, label)))));
        const rows = node("tbody");
        for (const line of lines) {
            const a = [d.asset, d.expense, d.bank].find(a => a?.id === line.account_id);
            rows.append(node("tr", {}, node("th", { scope: "row" }, a?.code || line.account_id),
                node("td", { class: "text-end" }, line.minor > 0 ? money(line.minor, d.source.currency) : ""),
                node("td", { class: "text-end" }, line.minor < 0 ? money(-line.minor, d.source.currency) : "")));
        }
        table.append(rows);
        return card(existing ? (d.action === 'correct' ? L.unlinked : proposed ? L.association_review : L.associated) : L.review_title,
            list, ...(existing ? [text(d.existing_journal.reference), text(d.action === 'correct' ? L.unlink_help : allocated ? L.allocation_help : L.existing_help)] : []),
            ...(d.journal_id === null ? [text(L.zero)] : existing && d.action === 'correct' ? [] :
                [node('div', { class: 'table-scroll table-responsive', tabIndex: 0, role: 'region', 'aria-label': effects }, table)]));
    }
    function allocationDetails(summary, currency, openAllocation = null) {
        const table = node('table', { class: 'table table-sm align-middle processor-capacity-table' },
            node('caption', { class: 'visually-hidden' }, L.remaining_amounts),
            node('thead', {}, node('tr', {}, ...[L.account, L.debit, L.credit].map(value => node('th', { scope: 'col' }, value)))));
        const rows = node('tbody');
        const accounts = new Map();
        for (const line of summary.remaining) {
            if (!accounts.has(line.account_id)) accounts.set(line.account_id, { code: line.code, title: line.title, debit: 0, credit: 0 });
            const account = accounts.get(line.account_id);
            account.debit += Math.max(0, line.minor);
            account.credit += Math.max(0, -line.minor);
        }
        for (const account of accounts.values()) rows.append(node('tr', {},
            node('th', { scope: 'row' }, `${account.code} · ${account.title}`),
            node('td', { class: 'text-end text-nowrap' }, account.debit ? money(account.debit, currency) : '—'),
            node('td', { class: 'text-end text-nowrap' }, account.credit ? money(account.credit, currency) : '—')));
        table.append(rows);
        return card(L.allocation_title,
            node('p', { class: summary.complete ? 'text-success fw-semibold' : 'fw-semibold' }, summary.complete ? L.allocation_complete : L.allocation_incomplete),
            text(L.allocation_count.replace('{count}', summary.allocations.length)),
            text(L.allocation_sides),
            text(L.allocation_certification),
            node('div', { class: 'table-responsive', tabIndex: 0, role: 'region', 'aria-label': L.remaining_amounts }, table),
            ...(openAllocation ? [controls(...summary.allocations.map((row, i) => button(
                L.view_allocation.replace('{number}', i + 1), () => openAllocation(row.settlement_id), 'link-45deg')))] : []));
    }
    async function open(after = null, back = null) {
        const body = surface(L.title);
        if (back) body.append(button(L.back_record, back, "arrow-left"));
        body.append(text(L.intro), controls(button(L.inspect, () => inspect(() => open(after, back)), "search", true),
            ...(ui.can('sis:import:manage') ? [button(L.statements, () => statements(() => open(after, back)), 'cloud-download')] : [])));
        const r = await call(body, `/sis/settlements/${after ? `?after=${encodeURIComponent(after)}` : ""}`);
        if (!body.isConnected) return;
        for (const row of r.items) body.append(card(row.definition.source.transaction_id,
            text(row.definition.action === "correct" ? L.corrected : L.reconcile),
            text(L[row.definition.source.kind]), button(L.view, () => record(row.id, () => open(after, back)), "journal-check")));
        if (!r.items.length) body.append(text(L.empty));
        if (r.next_after) body.append(button(L.more, () => open(r.next_after, back), "chevron-down"));
    }
    async function inspect(back, preset = null) {
        const body = surface(L.inspect), form = node("form", { class: "card card-body bg-white border" });
        body.append(button(L.back, back, "arrow-left"), text(L.inspect_help), form);
        const connection = await select(form, "connection_id", L.connection, body, after => call(body,
            `/sis/settlements/connections/${after ? `?after=${encodeURIComponent(after)}` : ""}`));
        if (!body.isConnected) return;
        const key = `settlement-kind-${++serial}`, kind = node("select", { id: key, name: "kind", class: "form-select" },
            ...["transaction", "payout"].map(v => node("option", { value: v }, L[v])));
        form.append(node("div", { class: "mb-3" }, node("label", { for: key, class: "form-label" }, L.kind), kind));
        const reference = field(form, "reference", L.reference);
        if (preset) {
            if (![...connection.options].some(o => o.value === preset.connection_id)) {
                connection.append(node('option', { value: preset.connection_id }, L.statement_connection));
            }
            connection.value = preset.connection_id; kind.value = preset.kind; reference.value = preset.reference;
        }
        const submit = node("button", { type: "submit", class: "btn btn-primary" }, L.fetch); form.append(submit);
        let revision = 0; form.addEventListener("input", () => revision++); form.addEventListener("change", () => revision++);
        form.addEventListener("submit", e => { e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const at = revision, r = await call(body, "/sis/settlements/inspect/", "POST", Object.fromEntries(new FormData(form)));
                if (body.isConnected && at === revision) {
                    if (r.existing && r.existing.definition.action !== "correct") await record(r.id, back);
                    else await reconcile(r, back);
                }
            }, submit);
        });
    }
    function reviewable(body, form, send, after) {
        const panel = node("div", { "aria-live": "polite" }), submit = node("button", { type: "submit", class: "btn btn-primary" }, L.review);
        let revision = 0, proof = null;
        const clear = () => { revision++; proof = null; panel.replaceChildren(); };
        form.addEventListener("input", clear); form.addEventListener("change", clear);
        form.append(submit); body.append(panel);
        form.addEventListener("submit", e => { e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const at = revision; proof = null; panel.replaceChildren();
                const r = await send(Object.fromEntries(new FormData(form)));
                if (!body.isConnected || at !== revision) return;
                proof = r.review_token;
                const confirm = button(L.confirm, async () => {
                    if (!proof) return;
                    try {
                        const saved = await call(body, "/sis/settlements/confirm/", "POST", { review_token: proof });
                        if (body.isConnected) { ui.notify(L.saved); await after(saved); }
                    } catch (error) { proof = null; panel.replaceChildren(); throw error; }
                }, "check2-circle", true);
                panel.replaceChildren(definitionDetails(r.definition, r.lines, true), card(L.reason, text(r.reason), confirm)); confirm.focus();
            }, submit);
        });
    }
    async function reconcile(source, back) {
        const body = surface(L.review), s = source.source, form = node("form", { class: "card card-body bg-white border" });
        body.append(button(L.back, back, "arrow-left"), sourceDetails(s), form);
        const accountChoices = kind => after => call(body,
            `/sis/settlements/accounts/?currency=${encodeURIComponent(s.currency)}&kind=${kind}${after ? `&after=${encodeURIComponent(after)}` : ""}`);
        if (s.kind === "payment_fee") {
            form.append(text(`${L.asset}: ${source.asset.code} · ${source.asset.title}`), text(L.original_asset));
            form.append(node("input", { type: "hidden", name: "asset_id", value: source.asset.id }));
        } else await select(form, "asset_id", L.asset, body, accountChoices("asset"), source.asset.id);
        if (s.kind === "provider_fee" || s.fee_minor !== 0) await select(form, "expense_id", L.expense, body, accountChoices("expense"));
        if (s.kind === "payout") {
            await select(form, "bank_id", L.bank, body, accountChoices("asset"));
            field(form, "bank_reference", L.bank_reference); form.append(text(L.bank_help));
        }
        if (!body.isConnected) return;
        const postedOn = field(form, "posted_on", L.date, new Date().toISOString().slice(0, 10), "date");
        field(form, "reason", L.reason, "", "textarea");
        const id = `settlement-unrecorded-${++serial}`, check = node("input", { type: "checkbox", id, name: "unrecorded", class: "form-check-input", required: true });
        form.append(node("div", { class: "form-check mb-3" }, check, node("label", { class: "form-check-label", for: id }, L.unrecorded)));
        const association = manualJournalForm(form, body, source, check, postedOn);
        reviewable(body, form, values => call(body, "/sis/settlements/review/", "POST",
            { ...values, ...association(), unrecorded: check.checked, source_token: source.source_token }), saved => record(saved.id, back));
    }
    function manualJournalForm(form, body, source, unrecorded, postedOn) {
        const modeId = `settlement-mode-${++serial}`, journalId = `settlement-existing-${++serial}`;
        const canAssociate = source.source.kind === 'payout' || (source.source.kind === 'provider_fee' ? source.source.net_minor !== 0 : source.source.fee_minor !== 0);
        const mode = node('select', { id: modeId, class: 'form-select' },
            node('option', { value: 'post' }, L.post_new), node('option', { value: 'associate', disabled: !canAssociate }, L.associate_existing),
            node('option', { value: 'allocate', disabled: !canAssociate }, L.allocate_existing));
        if (!canAssociate) form.append(text(L.existing_zero));
        form.append(node('div', { class: 'mb-3' }, node('label', { for: modeId, class: 'form-label' }, L.accounting_treatment), mode));
        const help = text(L.existing_help), capacity = node('div');
        const wrap = node('section', { class: 'card card-body bg-white border mb-3' }, help);
        const journal = node('select', { id: journalId, class: 'form-select' }, node('option', { value: '' }, L.existing_choose));
        wrap.append(node('div', { class: 'mb-3' }, node('label', { for: journalId, class: 'form-label' }, L.existing_journal), journal));
        const key = `settlement-existing-attest-${++serial}`, confirmed = node('input', { id: key, type: 'checkbox', class: 'form-check-input' });
        const confirmationLabel = node('label', { for: key, class: 'form-check-label' }, L.existing_confirmed);
        wrap.append(capacity, node('div', { class: 'form-check mb-3' }, confirmed, confirmationLabel));
        const more = button(L.existing_more, async () => { await load(); }, 'chevron-down'); wrap.append(more); form.append(wrap);
        let loaded = false, after = null;
        const journals = new Map();
        async function load() {
            const r = await call(body, `/sis/settlements/journals/?currency=${encodeURIComponent(source.source.currency)}${after ? `&after=${encodeURIComponent(after)}` : ''}`);
            if (!body.isConnected) return;
            for (const j of r.items) {
                journals.set(j.id, j);
                journal.append(node('option', { value: j.id, disabled: !j.available, 'data-date': j.posted_on },
                    `${j.reference} · ${j.posted_on}${j.available ? '' : ` · ${L.existing_unavailable}`}`));
            }
            loaded = true; after = r.next_after; more.hidden = !after; sync();
        }
        function sync() {
            const existing = mode.value !== 'post', allocating = mode.value === 'allocate'; wrap.hidden = !existing;
            help.textContent = allocating ? L.allocation_help : L.existing_help;
            confirmationLabel.textContent = allocating ? L.allocation_confirmed : L.existing_confirmed;
            for (const option of [...journal.options].slice(1)) {
                const j = journals.get(option.value);
                option.disabled = !j.available || (!allocating && j.allocation_summary?.allocations.length > 0);
            }
            if (journal.selectedOptions[0]?.disabled) journal.value = '';
            journal.disabled = !existing; journal.required = existing;
            confirmed.disabled = !existing; confirmed.required = existing;
            unrecorded.disabled = existing; unrecorded.required = !existing;
            unrecorded.parentElement.hidden = existing; postedOn.readOnly = existing;
            form.querySelector(`label[for="${postedOn.id}"]`).textContent = existing ? L.original_date : L.date;
            if (existing) postedOn.value = journal.selectedOptions[0]?.dataset.date || '';
            const selected = journals.get(journal.value)?.allocation_summary;
            capacity.replaceChildren(...(selected ? [allocationDetails(selected, source.source.currency)] : []));
        }
        mode.addEventListener('change', () => task(async () => {
            confirmed.checked = false; unrecorded.checked = false; sync();
            if (mode.value !== 'post' && !loaded) await load();
            if (body.isConnected) sync();
        }, mode));
        journal.addEventListener('change', () => { confirmed.checked = false; sync(); });
        form.addEventListener('change', event => {
            if (['asset_id', 'expense_id', 'bank_id'].includes(event.target.name)) confirmed.checked = false;
        });
        sync();
        return () => mode.value !== 'post' ? { existing_journal_id: journal.value, existing_confirmed: confirmed.checked,
            allocate: mode.value === 'allocate' } : {};
    }
    async function record(id, back = () => open()) {
        const body = surface(L.record); body.append(button(L.back, back, "arrow-left"));
        const r = await call(body, `/sis/settlements/${encodeURIComponent(id)}/`);
        if (!body.isConnected) return;
        const d = r.definition;
        body.append(text(d.existing_journal ? (d.action === 'correct' ? L.unlinked : L.associated) : d.action === "correct" ? L.corrected : L.reconcile), sourceDetails(d.source), definitionDetails(d, r.lines), card(L.reason, text(r.reason)));
        if (d.existing_journal && r.recorded_at) body.append(text(`${L.association_recorded}: ${r.recorded_at}`));
        if (r.journal_allocations) body.append(allocationDetails(r.journal_allocations, d.source.currency,
            other => record(other, () => record(id, back))));
        if (d.existing_journal && d.action === 'reconcile' && r.existing_journal_current === false) {
            body.append(node('p', { class: 'alert alert-warning', role: 'status' }, L.existing_changed));
        }
        if (r.statement_close_id) body.append(button(L.close_open, () => certification(r.statement_close_id, () => record(id, back)), 'clipboard-check'));
        if (d.journal_id) body.append(button(L.journal, () => ui.openRecord("journals", { id: d.journal_id, currency: d.source.currency },
            { backLabel: L.back_record, back: () => record(id, back) }), "journal-text"));
        if (r.history?.length > 1) {
            const history = card(L.history);
            for (const old of r.history.slice(0, -1).reverse()) history.firstElementChild.append(node("section", { class: "bg-white border rounded p-3 mb-2" },
                node("h4", { class: "h6" }, `${old.posted_on} · ${old.existing_journal ? (old.action === "correct" ? L.unlinked : L.associated) : old.action === "correct" ? L.corrected : L.reconcile}`),
                text(old.reason), ...(old.existing_journal && old.recorded_at ? [text(`${L.association_recorded}: ${old.recorded_at}`)] : []), ...(old.journal_id ? [button(L.earlier_journal, () => ui.openRecord("journals", { id: old.journal_id, currency: d.source.currency },
                    { backLabel: L.back_record, back: () => record(id, back) }), "journal-text")] : [])));
            body.append(history);
        }
        if (r.version < 64 && d.action === "reconcile") {
            body.append(ui.actionMenu(L.more_actions, [{ label: d.existing_journal ? L.unlink : L.correct, icon: d.existing_journal ? "link-45deg" : "arrow-counterclockwise", run: () => correction(r, back) }]));
        } else if (r.version < 64) body.append(button(L.again, () => inspect(() => record(id, back)), "arrow-repeat"));
    }
    async function correction(r, back) {
        const existing = !!r.definition.existing_journal;
        const body = surface(existing ? L.unlink : L.correct), form = node("form", { class: "card card-body bg-white border" });
        body.append(button(L.back_record, () => record(r.id, back), "arrow-left"), text(existing ? L.unlink_help : L.correct_help), sourceDetails(r.definition.source), form);
        const date = field(form, 'posted_on', existing ? L.original_date : L.date,
            existing ? r.definition.posted_on : new Date().toISOString().slice(0, 10), 'date');
        date.readOnly = existing;
        field(form, "reason", L.reason, "", "textarea");
        reviewable(body, form, values => call(body, `/sis/settlements/${encodeURIComponent(r.id)}/correct/`, "POST",
            { ...values, version: r.version }), saved => record(saved.id, back));
    }
    async function statements(back, after = null) {
        const body = surface(L.statements);
        body.append(button(L.back, back, 'arrow-left'), text(L.statement_help),
            controls(button(L.statement_new, () => startStatement(() => statements(back)), 'cloud-download', true)));
        const r = await call(body, `/sis/processor-statements/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        for (const row of r.items) body.append(card(row.payout_id, text(L[`statement_${row.phase}`]),
            button(L.statement_open, () => statement(row.id, () => statements(back, after)), 'list-check')));
        if (!r.items.length) body.append(text(L.statement_empty));
        if (r.next_after) body.append(button(L.more, () => statements(back, r.next_after), 'chevron-down'));
    }
    async function startStatement(back) {
        const body = surface(L.statement_new), form = node('form', { class: 'card card-body bg-white border' });
        body.append(button(L.statement_back, back, 'arrow-left'), text(L.statement_help), form);
        await select(form, 'connection_id', L.connection, body, after => call(body,
            `/sis/settlements/connections/${after ? `?after=${encodeURIComponent(after)}` : ''}`));
        if (!body.isConnected) return;
        const reference = field(form, 'reference', L.statement_reference); reference.pattern = 'po_[A-Za-z0-9_]+';
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' },
            node('i', { class: 'bi bi-cloud-download me-2', 'aria-hidden': 'true' }), L.statement_queue);
        form.append(submit);
        form.addEventListener('submit', e => { e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                // Freeze this submitted retrieval request; navigation cannot change what was queued.
                const values = Object.fromEntries(new FormData(form));
                form.querySelectorAll('input, select, button').forEach(el => { el.disabled = true; });
                try {
                    const r = await call(body, '/sis/processor-statements/start/', 'POST', values);
                    if (body.isConnected) await statement(r.id, back);
                } finally { form.querySelectorAll('input, select, button').forEach(el => { el.disabled = false; }); }
            }, submit);
        });
    }
    async function statement(id, back, offset = 0) {
        const body = surface(L.statement_open);
        body.append(button(L.statement_back, back, 'arrow-left'));
        const r = await call(body, `/sis/processor-statements/${encodeURIComponent(id)}/?offset=${offset}`);
        if (!body.isConnected) return;
        body.append(card(r.payout_id, text(L[`statement_${r.phase}`]), text(L.statement_progress
            .replace('{fetched}', String(r.row_count)).replace('{checked}', String(r.checked))),
        text(L[`statement_job_${r.job.state}`] || L.statement_job_attention)),
        controls(button(L.statement_refresh, () => statement(id, back, offset), 'arrow-clockwise')));
        if (r.phase === 'complete') {
            if (r.close_id) body.append(button(L.close_open, () => certification(r.close_id, () => statement(id, back, offset), r), 'clipboard-check'));
            body.append(card(L.statement_totals, text(`${L.net}: ${money(r.net_minor, r.payout.currency)}`),
                text(`${L.statement_payout_total}: ${money(r.payout.amount_minor, r.payout.currency)}`), text(L.statement_match_help)));
            const entry = (title, match, reference, kind, row = null) => card(title,
                text(L[`statement_match_${match.state}`]), ...(row ? [text(`${row.type} · ${money(row.net_minor, row.currency)}`)] : []),
                controls(...(match.id ? [button(L.view, () => record(match.id, () => statement(id, back, offset)), 'journal-check')] : []),
                    button(L.inspect, () => inspect(() => statement(id, back, offset),
                        { connection_id: r.connection_id, reference, kind }), 'search')));
            body.append(entry(L.statement_bank, r.bank_match, r.payout_id, 'payout'));
            for (const row of r.items) body.append(entry(row.transaction_id, row.match, row.transaction_id, 'transaction', row));
            const paging = controls();
            if (offset > 0) paging.append(button(L.statement_previous, () => statement(id, back, offset - 20), 'chevron-left'));
            if (r.next_offset !== null) paging.append(button(L.more, () => statement(id, back, r.next_offset), 'chevron-right'));
            body.append(paging);
        }
        if (['queued', 'running'].includes(r.job.state)) body.append(button(L.statement_stop, async () => {
            await call(body, `/sis/imports/jobs/${encodeURIComponent(r.job.id)}/cancel/`, 'POST', {});
            if (body.isConnected) await statement(id, back, offset);
        }, 'stop-circle'));
        let removalPanel = null;
        const remove = button(L.statement_remove, () => {
            if (removalPanel?.isConnected) { removalPanel.querySelector('button')?.focus(); return; }
            const panel = card(L.statement_remove, text(L.statement_remove_help));
            removalPanel = panel;
            const cancel = button(L.statement_keep, () => { panel.remove(); remove.focus(); }, 'x-lg');
            const confirm = button(L.statement_remove_confirm, async () => {
                await call(body, `/sis/processor-statements/${encodeURIComponent(id)}/remove/`, 'POST', { version: r.version });
                if (body.isConnected) await back();
            }, 'trash');
            panel.append(controls(cancel, confirm)); body.append(panel); cancel.focus();
        }, 'trash');
        body.append(remove);
    }
    function closeSummary(r, proposed = false) {
        return card(proposed ? L.close_proposed : r.action === 'certify' ? L.close_certified : L.close_reopened,
            text(r.payout.payout_id), text(`${L.currency}: ${r.payout.currency}`),
            text(`${L.statement_payout_total}: ${money(r.payout.amount_minor, r.payout.currency)}`),
            text(`${L.close_count}: ${r.row_count}`), ...(r.checked_on ? [text(`${L.close_checked}: ${r.checked_on}`)] : []));
    }
    async function certification(id, back, working = null, offset = 0, revision = null) {
        const body = surface(L.close_title), again = () => certification(id, back, working, offset, revision);
        body.append(button(working ? L.close_back_statement : L.back_record, back, 'arrow-left'), text(L.close_help));
        const r = await call(body, `/sis/statement-certifications/${encodeURIComponent(id)}/?offset=${offset}${revision === null ? "" : `&revision=${revision}`}`);
        if (!body.isConnected) return;
        const selected = r.selected || r.current;
        if (r.is_latest === false) body.append(node('p', { class: 'alert alert-info', role: 'status' }, L.close_historical),
            button(L.close_current, () => certification(id, back, working), 'arrow-left'));
        if (selected) {
            body.append(closeSummary(selected));
            if (selected.action === 'certify' && !r.source_current) body.append(node('p', { class: 'alert alert-warning', role: 'status' }, L.close_stale));
            if (r.bank_id) body.append(button(L.statement_bank, () => record(r.bank_id, again), 'bank'));
            for (const item of r.items) body.append(card(item.row.transaction_id,
                text(money(item.row.net_minor, item.row.currency)), text(`${L.close_source_revision}: ${item.settlement_version}`),
                button(L.view, () => record(item.settlement_id, again), 'journal-check')));
        } else body.append(text(L.close_none));
        if (offset > 0) body.append(button(L.statement_previous, () => certification(id, back, working, offset - 20, revision), 'chevron-left'));
        if (r.next_offset !== null) body.append(button(L.more, () => certification(id, back, working, r.next_offset, revision), 'chevron-right'));
        if (r.is_latest !== false && (r.current?.action === 'certify' || working)) body.append(button(r.current?.action === 'certify' ? L.close_reopen : L.close_certify,
            () => closeDecision(id, r, working, again), 'clipboard-check'));
        const history = node('details', { class: 'card card-body bg-white border mt-3' },
            node('summary', { class: 'fw-semibold' }, L.close_history));
        for (const h of [...r.history].reverse()) history.append(closeSummary(h), text(`${h.version} · ${h.recorded_at}`), text(h.reason),
            ...(h.action === 'certify' && h.version !== r.selected_version ? [button(`${L.close_retained} ${h.version}`,
                () => certification(id, back, working, 0, h.version), 'clock-history')] : []));
        body.append(history);
    }
    function closeDecision(id, record, working, back) {
        const action = record.current?.action === 'certify' ? 'reopen' : 'certify';
        const body = surface(action === 'certify' ? L.close_certify : L.close_reopen);
        const form = node('form', { class: 'card card-body bg-white border' });
        body.append(button(L.close_back, back, 'arrow-left'), text(L.close_help), form);
        const reason = field(form, 'reason', L.close_reason, '', 'textarea'); reason.maxLength = 1000;
        const key = `statement-close-${++serial}`, attested = node('input', { id: key, type: 'checkbox', required: true, class: 'form-check-input' });
        form.append(node('div', { class: 'form-check mb-3' }, attested, node('label', { for: key, class: 'form-check-label' }, L.close_attest)));
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.close_review);
        const panel = node('div', { class: 'mt-3', 'aria-live': 'polite' }); form.append(submit); body.append(panel);
        let generation = 0;
        const clear = () => { ++generation; panel.replaceChildren(); };
        form.addEventListener('input', clear); form.addEventListener('change', clear);
        form.addEventListener('submit', e => { e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const data = { id, version: record.version, action, statement_id: action === 'certify' ? working.id : null,
                    statement_version: action === 'certify' ? working.version : null, reason: reason.value, attested: attested.checked };
                const n = ++generation; panel.replaceChildren();
                const r = await call(body, '/sis/statement-certifications/review/', 'POST', data);
                if (!body.isConnected || n !== generation) return;
                panel.append(closeSummary(r.proposal, true), text(reason.value), button(L.close_confirm, async () => {
                    if (n !== generation) return;
                    try {
                        await call(body, '/sis/statement-certifications/confirm/', 'POST', { ...data, operation_id: r.operation_id, review_token: r.review_token });
                        if (body.isConnected) await back();
                    } catch (error) { clear(); throw error; }
                }, 'check2-circle'));
            }, submit);
        });
    }
    return { open, record };
};
