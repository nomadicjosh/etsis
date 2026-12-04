/* Institution-defined standing labels and pursuit-scoped, reviewed determinations. */
window.createWorkspaceStanding = function (ui) {
    "use strict";
    const { node, request, task, openDrawer, can } = ui;
    const proposals = window.createStandingProposals({ ...ui, labels: ui.proposalLabels });
    const button = (label, run, style = "btn-outline-primary", icon = null) => node("button", {
        type: "button", class: `btn ${style}`, onclick: event => task(run, event.currentTarget),
    }, icon ? node("i", { class: `bi bi-${icon} me-1`, "aria-hidden": "true" }) : null, label);
    const field = (label, input) => node("div", { class: "mb-3" }, node("label", {
        for: input.id, class: "form-label",
    }, label), input);
    const describe = row => `${row.code} · ${row.title} · ${row.starts_on} through ${row.ends_on || "open"}`;
    const facts = rows => rows.map(({ id, definition_id, code, title, starts_on, ends_on, policy_reference }) =>
        ({ id, definition_id, code, title, starts_on, ends_on: ends_on || null, policy_reference: policy_reference || null }));

    async function definitions(back = null, choose = null, search = "", after = null, stack = []) {
        const body = openDrawer(choose ? "Choose standing" : "Standing definitions", "INSTITUTION SETUP");
        const endpoint = choose ? "choices" : "definitions";
        const page = await request(`/sis/academic-standing/${endpoint}/`, "POST", { search, ...(after ? { after } : {}) });
        if (!body.isConnected) return;
        const input = node("input", { id: "standing-search", type: "search", class: "form-control", maxlength: "80", value: search });
        const form = node("form", { class: "mb-3" }, field("Find a standing", input),
            node("button", { type: "submit", class: "btn btn-primary" }, "Search"));
        form.addEventListener("submit", event => { event.preventDefault(); task(() => definitions(back, choose, input.value)); });
        const again = () => definitions(back, choose, search, after, stack);
        body.append(node("p", { class: "form-text" }, "Definitions are labels chosen by your institution. They do not set GPA rules, registration holds or student activity. Earlier decisions retain their accepted labels."), form);
        for (const item of page.items) body.append(node("article", { class: "surface border p-3 mb-2" },
            node("h3", { class: "h6" }, `${item.code} · ${item.title}`), node("p", { class: "form-text" }, item.active ? "Active" : "Retired"),
            choose ? button("Use standing", () => choose(item)) : button("Edit definition", () => editDefinition(item, again))));
        if (!page.items.length) body.append(node("p", { role: "status" }, "No standing definitions match. An authorized administrator can add your institution's definitions."));
        body.append(node("div", { class: "inline-actions" },
            !choose && can("sis:standing:configure") ? button(proposals.t("policy"), () => proposals.policy(again)) : null,
            !choose && can("sis:standing:configure") ? button("Add definition", () => editDefinition(null, again), "btn-primary") : null,
            ...(stack.length ? [button("Previous definitions", () => definitions(back, choose, search, stack.at(-1), stack.slice(0, -1)))] : []),
            ...(page.next_after ? [button("More definitions", () => definitions(back, choose, search, page.next_after, [...stack, after]))] : []),
            back ? button("Back", back, "btn-link") : null));
    }

    function editDefinition(saved, back) {
        const body = openDrawer(saved ? "Edit standing definition" : "Add standing definition", "INSTITUTION SETUP");
        const code = node("input", { id: "standing-code", class: "form-control", required: true, maxlength: "32", value: saved?.code || "" });
        const title = node("input", { id: "standing-title", class: "form-control", required: true, maxlength: "120", value: saved?.title || "" });
        const active = node("input", { id: "standing-active", type: "checkbox", class: "form-check-input", checked: saved?.active ?? true });
        const save = node("button", { type: "submit", class: "btn btn-primary" }, "Save definition");
        const form = node("form", {}, field("Code", code), field("Name", title),
            node("div", { class: "form-check mb-3" }, active, node("label", { for: active.id, class: "form-check-label" }, "Available for new decisions")),
            node("p", { class: "form-text" }, "Retire a definition instead of deleting it. Existing student standing keeps its original name and dates."),
            node("div", { class: "inline-actions" }, save, button("Cancel", back, "btn-link")));
        form.addEventListener("submit", event => { event.preventDefault(); task(async () => {
            if (!form.reportValidity()) return;
            await request("/sis/academic-standing/save/", "POST", { id: saved?.id || null, version: saved?.version ?? null,
                code: code.value, title: title.value, active: active.checked });
            if (body.isConnected) await back();
        }, save); });
        body.append(form);
    }

    async function open(student, pursuit, back, observed = null) {
        const loading = openDrawer("Academic standing", "STUDENT PROGRAM");
        const base = `/sis/students/${student}/programs/${pursuit}/standing/`;
        const loadingStatus = node('p', { role: 'status' }); loading.append(loadingStatus);
        const loadingActions = window.createPrivateDecisionControls({ node, task, root: loading, status: loadingStatus });
        const saved = observed || await loadingActions.guard(() => request(base));
        if (!window.privateWorkflowActive(loading)) return;
        let rows = saved.rows.map(row => ({ ...row })), reason = "", historicalEvidence = false;
        let proposal = null, proposalInfo = null, proposalTerm = null, proposalLoad = null, proposalDraft = null, notice = '', revoked = false;
        const denySources = () => {
            rows = []; reason = ''; historicalEvidence = false; proposal = proposalInfo = proposalTerm = proposalLoad = proposalDraft = null; revoked = true;
        };
        async function guardedRequest(body, url, data) {
            try { return await request(url, 'POST', data); }
            catch (error) {
                if (window.privateWorkflowActive(body) && [401, 403, 404].includes(error.status)) { denySources(); render(); }
                throw error;
            }
        }
        const clearProposal = () => { proposal = null; proposalInfo = null; notice = proposals.t('manual'); };
        async function propose() {
            const previous = document.getElementById('standing-reason');
            const source = JSON.stringify([proposalTerm?.id, proposalLoad?.id]);
            let result;
            try { result = await request(base + 'propose/', 'POST', { term_id: proposalTerm?.id || null,
                ...(proposalLoad ? { load_id: proposalLoad.id } : {}) }); }
            catch (error) {
                if (previous && window.privateWorkflowActive(previous) && [401, 403, 404].includes(error.status)) { denySources(); render(); }
                throw error;
            }
            if (!previous || !window.privateWorkflowActive(previous)) return;
            if (source !== JSON.stringify([proposalTerm?.id, proposalLoad?.id])) return;
            const old = proposal ? rows.find(row => row.id === proposal.period_id) : proposalDraft;
            if (proposal) rows = rows.filter(row => row.id !== proposal.period_id);
            rows.push({ id: result.proposal.period_id, definition_id: result.standing.definition_id,
                code: result.standing.code, title: result.standing.title,
                starts_on: old?.starts_on || result.as_of, ends_on: old?.ends_on || null, policy_reference: old?.policy_reference || null });
            proposal = result.proposal; proposalInfo = result; proposalDraft = null; notice = ''; render();
        }
        function changeLoad(value) {
            if (proposal) {
                proposalDraft = { ...rows.find(row => row.id === proposal.period_id) };
                rows = rows.filter(row => row.id !== proposal.period_id); proposal = null; proposalInfo = null;
            }
            proposalLoad = value; notice = proposals.t('load_changed'); render();
        }
        function changeTerm(value) {
            if (proposal) {
                proposalDraft = { ...rows.find(row => row.id === proposal.period_id) };
                rows = rows.filter(row => row.id !== proposal.period_id);
                proposal = null; proposalInfo = null; notice = proposals.t('term_changed');
            }
            proposalTerm = value; render();
        }
        async function choose(existing = null) {
            await definitions(render, async value => {
                const chosen = { definition_id: value.id, code: value.code, title: value.title };
                if (existing) {
                    if (proposal?.period_id === existing.id) clearProposal();
                    Object.assign(existing, chosen);
                }
                else {
                    const chooser = document.getElementById("standing-search");
                    const generated = await request("/sis/ui/operation-id/");
                    if (!chooser?.isConnected) return;
                    rows.push({ id: generated.id, ...chosen, starts_on: "", ends_on: null, policy_reference: null });
                }
                render();
            });
        }
        function render() {
            const body = openDrawer("Academic standing", "EDIT → REVIEW → CONFIRM");
            if (revoked) {
                body.append(node('p', { class: 'alert alert-warning', role: 'alert' }, proposals.t('load_denied')),
                    button(proposals.t('load_reopen'), () => open(student, pursuit, back), 'btn-outline-primary', 'arrow-clockwise'));
                return;
            }
            const form = node("form"), cards = node("div");
            if (notice) cards.append(node("p", { role: "status", class: "alert alert-info" }, notice));
            if (saved.editable && !saved.historical_correction) cards.append(node('section', { class: 'record-section bg-white border rounded p-3 mb-3' },
                node('h3', { class: 'h6' }, proposals.t('choose_term')),
                node('p', { class: 'text-break' }, proposalTerm?.code || proposals.t('term_none')),
                node('p', { class: 'form-text' }, proposals.t('term_help')),
                node('div', { class: 'inline-actions' }, button(proposals.t('choose_term'), () =>
                    proposals.termPicker(base, render, item => changeTerm({ id: item.id, code: item.code }), denySources),
                    'btn-outline-primary', 'calendar3'), proposalTerm ? button(proposals.t('clear_term'), () => changeTerm(null), 'btn-outline-secondary', 'x-lg') : null)));
            if (saved.editable && !saved.historical_correction && can('sis:load:determine')) cards.append(node('section', {
                class: 'record-section bg-white border rounded p-3 mb-3' }, node('h3', { class: 'h6' }, proposals.t('load_evidence')),
                node('p', { class: 'form-text' }, proposals.t('load_pick_help')), proposalLoad ? proposals.loadSummary(proposalLoad) : null,
                node('div', { class: 'inline-actions' }, button(proposals.t('load_choose'), () => proposals.loadPicker(
                    base, render, changeLoad, denySources), 'btn-outline-primary', 'list-check'),
                proposalLoad ? button(proposals.t('load_clear'), () => changeLoad(null), 'btn-outline-secondary', 'x-lg') : null)));
            if (proposalInfo) cards.append(proposals.summary(proposalInfo),
                node("div", { class: "inline-actions mb-3" },
                    button(proposals.t("clear"), () => { clearProposal(); render(); }, "btn-sm btn-outline-secondary")));
            const review = node("button", { type: "submit", class: "btn btn-primary" }, "Review changes");
            const update = () => { review.disabled = !saved.editable || JSON.stringify(facts(rows)) === JSON.stringify(facts(saved.rows)); };
            for (const row of rows) {
                const id = `standing-${row.id}`, summary = node("summary", { class: "fw-semibold text-break" }, describe(row));
                const start = node("input", { id: `${id}-start`, type: "date", class: "form-control", required: true, value: row.starts_on, disabled: !saved.editable });
                const end = node("input", { id: `${id}-end`, type: "date", class: "form-control", value: row.ends_on || "", min: row.starts_on, disabled: !saved.editable });
                const policy = node("input", { id: `${id}-policy`, class: "form-control", maxlength: "200", value: row.policy_reference || "", disabled: !saved.editable });
                const changed = () => {
                    row.starts_on = start.value; row.ends_on = end.value || null; row.policy_reference = policy.value || null;
                    end.min = start.value; summary.textContent = describe(row); update();
                };
                [start, end, policy].forEach(input => input.addEventListener("input", changed));
                cards.append(node("details", { class: "surface border p-3 mb-3", open: !saved.rows.some(old => old.id === row.id) }, summary,
                    field("Effective from", start), field("Effective through", end), field("Policy reference (optional)", policy),
                    saved.editable ? node("div", { class: "inline-actions" }, button("Change standing", () => choose(row), "btn-sm btn-outline-primary"),
                        button("Remove period", () => {
                            if (proposal?.period_id === row.id) clearProposal();
                            rows = rows.filter(item => item !== row); render(); }, "btn-sm btn-outline-danger")) : null));
            }
            if (!rows.length) cards.append(node("p", { role: "status" }, "No academic standing has been recorded for this pursuit."));
            const narrative = node("textarea", { id: "standing-reason", class: "form-control", rows: "3", required: true, maxlength: "10000", disabled: !saved.editable });
            narrative.value = reason;
            narrative.addEventListener("input", () => { reason = narrative.value; });
            const evidence = node("input", { id: "standing-historical-evidence", type: "checkbox", class: "form-check-input",
                required: !!saved.historical_correction, disabled: !saved.editable, checked: historicalEvidence });
            evidence.addEventListener("change", () => { historicalEvidence = evidence.checked; });
            form.append(cards, field("Reason for change", narrative),
                saved.historical_correction ? node("div", { class: "form-check mb-3" }, evidence,
                    node("label", { for: evidence.id, class: "form-check-label" }, "I verified institutional evidence for this historical correction")) : null,
                node("div", { class: "inline-actions" },
                saved.editable && rows.length < 50 ? button("Add period", () => choose()) : null,
                saved.editable && !saved.historical_correction && (rows.length < 50 || proposal)
                    ? button(proposals.t("calculate"), propose) : null, review,
                button("Degree progress", () => ui.degreeAudit().studentProgress(student, pursuit, render, "Back to academic standing")),
                can("sis:standing:configure") ? button("Definitions", () => definitions(render)) : null,
                can("sis:audit:read") ? button("Standing history", () => history()) : null,
                back ? button("Back to programs", back, "btn-link") : null));
            form.addEventListener("submit", event => { event.preventDefault(); task(async () => {
                if (!form.reportValidity()) return;
                const draft = JSON.stringify([facts(rows), reason, historicalEvidence, proposal]);
                const result = await guardedRequest(body, base + "review/", { rows: facts(rows), revision: saved.revision, reason, historical_evidence: historicalEvidence, proposal });
                if (!window.privateWorkflowActive(body)) return;
                if (draft !== JSON.stringify([facts(rows), reason, historicalEvidence, proposal])) {
                    body.prepend(node("p", { class: "alert alert-info", role: "status" }, "Your draft changed. Review the current draft again.")); return;
                }
                confirm(result);
            }, review); });
            body.append(node("h3", { class: "h5" }, `${saved.program.code} · ${saved.program.title}`),
                node("p", {}, "Record the institution's determination and inclusive dates. Standing periods cannot overlap. This does not change registration, GPA, holds or graduation."),
                node("p", { class: "form-text" }, saved.historical_correction && saved.editable ? "Correct only the standing recorded under this closed pursuit. Confirm institutional evidence and review the full change. This does not reopen the pursuit or change current-program standing." : saved.editable ? "Keep earlier periods when recording the next standing. Removing a period records a correction; earlier decisions remain in protected history."
                    : "This is a historical pursuit. Its standing remains retained; new decisions belong to the current primary pursuit."), form);
            update();
        }
        const list = values => values.length ? node("ul", {}, ...values.map(row => node("li", { class: "text-break" },
            describe(row), row.policy_reference ? ` · ${row.policy_reference}` : ""))) : node("p", {}, "No recorded standing periods.");
        function confirm(data) {
            const body = openDrawer(proposals.t('review_standing'), proposals.t('confirm_context'));
            const status = node('p', { role: 'status', 'aria-live': 'polite' }); body.append(status);
            const decisions = window.createPrivateDecisionControls({ node, task, root: body, status, onDenied: denySources });
            decisions.protect();
            if (data.proposal && proposalInfo) body.append(proposals.summary(proposalInfo));
            body.append(node("h3", { class: "h5" }, proposals.t('before')), list(data.before), node("h3", { class: "h5" }, proposals.t('after')), list(data.after),
                node("p", { class: "text-break" }, data.reason),
                data.historical_evidence ? node("p", { class: "alert alert-info" }, proposals.t('historical_confirmation')) : null,
                node("p", { class: "form-text" }, proposals.t('confirmation_privacy')));
            const revise = button(proposals.t('keep_editing'), () => !decisions.pending && render(), 'btn-link'); body.append(revise);
            const confirmation = decisions.mount(body, { label: proposals.t('confirm_changes'), revise: [revise],
                commit: async () => {
                    await request(base + "commit/", 'POST', { rows: data.rows, revision: data.revision, reason: data.reason,
                        operation_id: data.operation_id, review_token: data.review_token, historical_evidence: data.historical_evidence === true, proposal: data.proposal || null });
                    if (!window.privateWorkflowActive(body)) return null;
                    return request(base);
                }, saved: current => { if (window.privateWorkflowActive(body)) return open(student, pursuit, back, current); },
            });
            confirmation.focus();
        }
        async function history(cursor = null, stack = []) {
            const body = openDrawer("Standing history", "RETAINED DECISIONS");
            const page = await request(base + "history/", "POST", { ...(cursor ? { cursor } : {}) });
            if (!body.isConnected) return;
            for (const item of page.items) body.append(node("article", { class: "surface p-3 mb-3" },
                node("h3", { class: "h6" }, `${item.kind === "historical_correction" ? "Historical correction" : "Decision"} ${item.version} · ${item.recorded_at}`), list(item.rows), item.proposal ? proposals.summary(item.proposal, true) : null,
                node("p", { class: "text-break" }, item.reason)));
            if (!page.items.length) body.append(node("p", {}, "No standing decisions have been recorded."));
            body.append(node("div", { class: "inline-actions" },
                ...(stack.length ? [button("Previous history", () => history(stack.at(-1), stack.slice(0, -1)))] : []),
                ...(page.next_cursor ? [button("More history", () => history(page.next_cursor, [...stack, cursor]))] : []),
                button("Back to standing", render, "btn-link")));
        }
        render();
    }
    return { open, definitions };
};
