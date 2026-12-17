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
    const describe = row => tr('period', { code: row.code, title: row.title, start: row.starts_on, end: row.ends_on || R.open });
    const facts = rows => rows.map(({ id, definition_id, code, title, starts_on, ends_on, policy_reference }) =>
        ({ id, definition_id, code, title, starts_on, ends_on: ends_on || null, policy_reference: policy_reference || null }));

    const library = window.createStandingDefinitions({ ...ui, policy: proposals.policy,
        reopen: options => library.open(options) });
    const definitions = (back = null, choose = null, options = {}) => library.open({ back, choose, ...options });

    const R = JSON.parse(document.getElementById('standing-evidence-labels').textContent);
    const tr = (key, values = {}) => R[key].replace(/\{([a-z_]+)\}/g, (_, key) => String(values[key] ?? ''));
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const text = (value, max = 10000) => typeof value === 'string' && value.length <= max;
    const integer = value => Number.isSafeInteger(value) && value >= 0 && value <= 2147483646;
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) && Number.isFinite(Date.parse(value))
        && new Date(value).toISOString().slice(0, 10) === value;
    const validRows = rows => Array.isArray(rows) && rows.length <= 50 && rows.every(row => row && id(row.id) && id(row.definition_id)
        && text(row.code, 32) && text(row.title, 120) && date(row.starts_on) && (row.ends_on === null || date(row.ends_on) && row.ends_on >= row.starts_on)
        && (row.policy_reference === null || text(row.policy_reference, 200))) && new Set(rows.map(row => row.id)).size === rows.length;
    const inScope = (data, student, pursuit) => id(student) && id(pursuit)
        && data?.student_id === student && data.pursuit_id === pursuit;
    const validView = (data, student, pursuit) => inScope(data, student, pursuit) && validRows(data.rows) && typeof data.revision === 'string' && /^[a-f0-9]{64}$/.test(data.revision)
        && typeof data.editable === 'boolean' && typeof data.historical_correction === 'boolean'
        && data.historical_correction === (data.status === 'closed')
        && data.program && text(data.program.code, 2000) && text(data.program.title, 2000);
    const validLoad = load => load && (load.restricted === true || id(load.record_id) && date(load.determined_on) && text(load.term_code, 2000)
        && integer(load.credits_milli) && (load.classification === null || load.classification && text(load.classification.code, 2000) && text(load.classification.label, 2000)));
    const sameClassification = (a, b) => a === null && b === null || a && b && a.code === b.code && a.label === b.label;
    const validSummary = data => data && integer(data.gpa_milli) && integer(data.gpa_credits_milli) && date(data.as_of)
        && integer(data.policy_version) && data.policy_version > 0
        && (data.scope === undefined || data.scope && ['institution', 'program', 'academic_level'].includes(data.scope.kind)
            && (data.scope.kind === 'institution' || text(data.scope.code, 2000) && text(data.scope.title, 2000)))
        && (data.assessment === undefined || data.assessment && ['term', 'cumulative'].includes(data.assessment.basis)
            && (data.assessment.basis !== 'term' || text(data.assessment.term_code, 2000))) && (data.load === undefined || validLoad(data.load));
    const normalizeRows = rows => facts(rows).sort((a, b) => a.starts_on.localeCompare(b.starts_on) || a.id.localeCompare(b.id));
    const equalRows = (a, b) => JSON.stringify(normalizeRows(a)) === JSON.stringify(normalizeRows(b));
    const periodFor = (proposal, rows) => rows.find(row => row.id === proposal.period_id) ?? null;
    const validRetainedProposal = (proposal, rows) => validSummary(proposal)
        && (proposal.period_id === undefined || id(proposal.period_id) && periodFor(proposal, rows) !== null);
    let standingSequence = 0;

    async function open(student, pursuit, back, observed = null) {
        const work = ++standingSequence;
        const loading = openDrawer(R.title, R.program_context, { pendingPrivacy: true });
        const retire = body => ui.invalidate(body, { retiredTitle: R.title });
        const base = `/sis/students/${student}/programs/${pursuit}/standing/`;
        const loadingStatus = node('p', { role: 'status' }); loading.append(loadingStatus);
        let saved;
        loadingStatus.textContent = R.loading;
        try { saved = observed || await request(base); }
        catch (error) {
            if (work !== standingSequence || !window.privateWorkflowActive(loading)) return;
            const denied = [401, 403, 404].includes(error.status);
            if (denied) retire(loading);
            else ui.clearPrivacy(loading);
            loadingStatus.textContent = denied ? R.denied : R.read_failed;
            loadingStatus.setAttribute('role', 'alert'); loadingStatus.tabIndex = -1; loadingStatus.focus();
            if (!denied) loading.append(button(R.retry_standing, () => {
                if (work === standingSequence && window.privateWorkflowActive(loading)) return open(student, pursuit, back);
            }));
            return;
        }
        if (work !== standingSequence || !window.privateWorkflowActive(loading)) return;
        if (!validView(saved, student, pursuit)) { retire(loading); loadingStatus.textContent = R.denied; loadingStatus.setAttribute('role', 'alert'); return; }
        let serial = 0, activeBody = loading, delegated = false;
        const choiceState = { terms: {}, loads: new Map(), loadTerm: null };
        const current = (turn, body) => work === standingSequence && turn === serial && window.privateWorkflowActive(body);
        const action = (label, run, style = 'btn-outline-primary', icon = null) => {
            const turn = serial;
            const control = button(label, () => {
                if (work === standingSequence && turn === serial && window.privateWorkflowActive(control) && !control.closest('[hidden], [inert]')) return run();
            }, style, icon); return control;
        };
        function enter(title, context) {
            serial++;
            delegated = false;
            activeBody = openDrawer(title, context, revoked ? { skipPrivacy: true } : { studentId: student });
            if (revoked) retire(activeBody);
            return activeBody;
        }
        let rows = saved.rows.map(row => ({ ...row })), reason = "", historicalEvidence = false;
        let proposal = null, proposalInfo = null, proposalTerm = null, proposalLoad = null, proposalDraft = null, notice = '', revoked = false;
        let calculationSequence = 0, calculating = false, failedCalculation = null;
        let historyPage = { cursor: null, stack: [] };
        const denySources = () => {
            rows = []; reason = ''; historicalEvidence = false; proposal = proposalInfo = proposalTerm = proposalLoad = proposalDraft = null; revoked = true; serial++;
            saved = null; failedCalculation = null; notice = ''; calculating = false; calculationSequence++;
            historyPage = { cursor: null, stack: [] };
            choiceState.terms = {}; choiceState.loads.clear(); choiceState.loadTerm = null;
        };
        const clearProposal = () => { proposal = null; proposalInfo = null; notice = proposals.t('manual'); };
        function handoff() { calculating = false; calculationSequence++; serial++; delegated = true; }
        function showReadError(body, message) {
            if (!window.privateWorkflowActive(body)) return;
            let status = body.querySelector('[data-standing-status]');
            if (!status) { status = node('p', { 'data-standing-status': '', role: 'alert', tabindex: '-1', class: 'alert alert-warning' }); body.prepend(status); }
            status.textContent = message; status.focus({ preventScroll: true });
        }
        async function propose(retry = null) {
            if (work !== standingSequence || revoked || calculating) return;
            const command = retry || { term_id: proposalTerm?.id || null, ...(proposalLoad ? { load_id: proposalLoad.id } : {}) };
            if (command.term_id !== (proposalTerm?.id || null) || (command.load_id || null) !== (proposalLoad?.id || null)) return;
            const old = proposal ? rows.find(row => row.id === proposal.period_id) : proposalDraft;
            if (proposal) rows = rows.filter(row => row.id !== proposal.period_id);
            proposalDraft = old; proposal = proposalInfo = null; failedCalculation = null; calculating = true; notice = R.calculating;
            render(); const body = activeBody, turn = serial, sequence = ++calculationSequence;
            let result;
            try { result = await request(base + 'propose/', 'POST', structuredClone(command)); }
            catch (error) {
                if (!current(turn, body) || sequence !== calculationSequence) return;
                calculating = false;
                if ([401, 403, 404].includes(error.status)) { denySources(); render(); return; }
                failedCalculation = structuredClone(command); notice = [400, 409, 410, 422].includes(error.status) ? R.fresh : R.calculation_failed; render(); return;
            }
            if (!current(turn, body) || sequence !== calculationSequence) return;
            calculating = false;
            const proof = result?.proposal;
            if (!validSummary(result) || result.student_id !== student || result.pursuit_id !== pursuit
                || !result.scope || !result.assessment || !id(result.policy_publication_id) || !result.standing || !id(result.standing.definition_id)
                || !text(result.standing.code, 32) || !text(result.standing.title, 120) || !proof || !id(proof.period_id)
                || typeof proof.revision !== 'string' || !/^[a-f0-9]{64}$/.test(proof.revision) || !text(proof.token, 8192) || !proof.token
                || (proof.term_id || null) !== command.term_id || (proof.load_id || null) !== (command.load_id || null)
                || result.assessment.basis !== (command.term_id ? 'term' : 'cumulative')
                || (command.term_id && result.assessment.term_code !== proposalTerm.code)
                || (!command.load_id && result.load !== undefined)
                || (command.load_id && (!validLoad(result.load) || result.load.record_id !== command.load_id
                    || result.load.determined_on !== proposalLoad.as_of_date || result.load.term_code !== proposalLoad.term_code
                    || result.load.credits_milli !== proposalLoad.credits_milli
                    || !sameClassification(result.load.classification, proposalLoad.classification)))
                || rows.some(row => row.id === proof.period_id)) { denySources(); render(); return; }
            rows.push({ id: proof.period_id, definition_id: result.standing.definition_id, code: result.standing.code, title: result.standing.title,
                starts_on: old?.starts_on ?? result.as_of, ends_on: old?.ends_on ?? null, policy_reference: old?.policy_reference ?? null });
            proposal = proof; proposalInfo = result; proposalDraft = null; notice = ''; render();
        }
        function changeLoad(value) {
            calculating = false; calculationSequence++; failedCalculation = null;
            if (proposal) {
                proposalDraft = { ...rows.find(row => row.id === proposal.period_id) };
                rows = rows.filter(row => row.id !== proposal.period_id); proposal = null; proposalInfo = null;
            }
            proposalLoad = value; notice = proposals.t('load_changed'); render();
        }
        function changeTerm(value) {
            calculating = false; calculationSequence++; failedCalculation = null;
            if (proposal) {
                proposalDraft = { ...rows.find(row => row.id === proposal.period_id) };
                rows = rows.filter(row => row.id !== proposal.period_id);
                proposal = null; proposalInfo = null; notice = proposals.t('term_changed');
            }
            proposalTerm = value; render();
        }
        async function choose(existing = null) {
            handoff(); const turn = serial;
            await definitions(() => { if (work === standingSequence && turn === serial && !revoked) render(); }, async value => {
                if (work !== standingSequence || turn !== serial || revoked) return;
                const chosen = { definition_id: value.id, code: value.code, title: value.title };
                if (existing) {
                    if (proposal?.period_id === existing.id) clearProposal();
                    Object.assign(existing, chosen); render();
                } else {
                    const target = enter(R.title, R.edit_context), next = serial;
                    target.append(node('p', { role: 'status' }, R.loading));
                    try {
                        const generated = await request('/sis/ui/operation-id/');
                        if (!current(next, target)) return;
                        if (!id(generated?.id)) { denySources(); render(); return; }
                        rows.push({ id: generated.id, ...chosen, starts_on: '', ends_on: null, policy_reference: null }); render();
                    } catch (error) {
                        if (!current(next, target)) return;
                        if ([401, 403, 404].includes(error.status)) denySources();
                        else notice = R.read_failed;
                        render();
                    }
                }
            }, { isCurrent: () => work === standingSequence && turn === serial && !revoked,
                denied: () => { if (work === standingSequence) { denySources(); render(); } }, retire: denySources });
        }
        function render() {
            if (work !== standingSequence) return;
            const body = enter(R.title, R.edit_context), turn = serial;
            if (revoked) {
                body.append(node('p', { class: 'alert alert-warning', role: 'alert' }, R.denied), node('p', {}, proposals.t('load_denied')),
                    action(proposals.t('load_reopen'), () => open(student, pursuit, back), 'btn-outline-primary', 'arrow-clockwise'));
                return;
            }
            const form = node("form"), cards = node("div");
            const editAction = (...args) => { const control = action(...args); control.disabled = calculating; return control; };
            if (notice) cards.append(node("p", { role: "status", class: "alert alert-info" }, notice));
            if (saved.editable && !saved.historical_correction) cards.append(node('section', { class: 'record-section bg-white border rounded p-3 mb-3' },
                node('h3', { class: 'h6' }, proposals.t('choose_term')),
                node('p', { class: 'text-break' }, proposalTerm?.code || proposals.t('term_none')),
                node('p', { class: 'form-text' }, proposals.t('term_help')),
                node('div', { class: 'inline-actions' }, action(proposals.t('choose_term'), () => pick('gpa'),
                    'btn-outline-primary', 'calendar3'), proposalTerm ? action(proposals.t('clear_term'), () => changeTerm(null), 'btn-outline-secondary', 'x-lg') : null)));
            if (saved.editable && !saved.historical_correction && can('sis:load:determine')) cards.append(node('section', {
                class: 'record-section bg-white border rounded p-3 mb-3' }, node('h3', { class: 'h6' }, proposals.t('load_evidence')),
                node('p', { class: 'form-text' }, proposals.t('load_pick_help')), proposalLoad ? proposals.loadSummary(proposalLoad) : null,
                node('div', { class: 'inline-actions' }, action(proposals.t('load_choose'), () => pick('load'), 'btn-outline-primary', 'list-check'),
                proposalLoad ? action(proposals.t('load_clear'), () => changeLoad(null), 'btn-outline-secondary', 'x-lg') : null)));
            if (proposalInfo) cards.append(proposals.summary(proposalInfo),
                node("div", { class: "inline-actions mb-3" },
                    action(proposals.t("clear"), () => { clearProposal(); render(); }, "btn-sm btn-outline-secondary")));
            const review = node("button", { type: "submit", class: "btn btn-primary" }, R.review);
            const update = () => { review.disabled = calculating || !saved.editable || JSON.stringify(facts(rows)) === JSON.stringify(facts(saved.rows)); };
            for (const row of rows) {
                const id = `standing-${row.id}`, summary = node("summary", { class: "fw-semibold text-break" }, describe(row));
                const start = node("input", { id: `${id}-start`, type: "date", class: "form-control", required: true, value: row.starts_on, disabled: !saved.editable });
                const end = node("input", { id: `${id}-end`, type: "date", class: "form-control", value: row.ends_on || "", min: row.starts_on, disabled: !saved.editable });
                const policy = node("input", { id: `${id}-policy`, class: "form-control", maxlength: "200", value: row.policy_reference || "", disabled: !saved.editable });
                const timing = proposal?.period_id === row.id
                    ? node('p', { class: 'alert alert-info', 'aria-live': 'polite',
                        hidden: row.starts_on >= proposalInfo.as_of }, proposals.t('earlier_effective_date')) : null;
                const changed = () => {
                    if (!current(turn, body) || calculating) return;
                    row.starts_on = start.value; row.ends_on = end.value || null; row.policy_reference = policy.value || null;
                    end.min = start.value; summary.textContent = describe(row); update();
                    if (timing) timing.hidden = !date(row.starts_on) || row.starts_on >= proposalInfo.as_of;
                };
                [start, end, policy].forEach(input => input.addEventListener("input", changed));
                cards.append(node("details", { class: "surface border p-3 mb-3", open: !saved.rows.some(old => old.id === row.id) }, summary,
                    field(R.start, start), timing, field(R.end, end), field(R.reference, policy),
                    saved.editable ? node("div", { class: "inline-actions" }, editAction(R.change, () => choose(row), "btn-sm btn-outline-primary"),
                        editAction(R.remove, () => {
                            if (proposal?.period_id === row.id) clearProposal();
                            rows = rows.filter(item => item !== row); render(); }, "btn-sm btn-outline-danger")) : null));
            }
            if (!rows.length) cards.append(node("p", { role: "status" }, R.empty));
            const narrative = node("textarea", { id: "standing-reason", class: "form-control", rows: "3", required: true, maxlength: "10000", disabled: !saved.editable });
            narrative.value = reason;
            narrative.addEventListener("input", () => { if (current(turn, body) && !calculating) reason = narrative.value; });
            const evidence = node("input", { id: "standing-historical-evidence", type: "checkbox", class: "form-check-input",
                required: !!saved.historical_correction, disabled: !saved.editable, checked: historicalEvidence });
            evidence.addEventListener("change", () => { if (current(turn, body) && !calculating) historicalEvidence = evidence.checked; });
            form.append(cards, field(R.reason, narrative),
                saved.historical_correction ? node("div", { class: "form-check mb-3" }, evidence,
                    node("label", { for: evidence.id, class: "form-check-label" }, R.evidence)) : null,
                node("div", { class: "inline-actions" },
                saved.editable && rows.length < 50 ? editAction(R.add, () => choose()) : null,
                saved.editable && !saved.historical_correction && (rows.length < 50 || proposal)
                    ? editAction(proposals.t("calculate"), () => propose()) : null,
                failedCalculation ? action(R.retry_calculation, () => propose(failedCalculation)) : null, review,
                action(R.progress, () => { handoff(); return ui.degreeAudit().studentProgress(student, pursuit, render, R.back_standing); }),
                can("sis:standing:configure") ? action(R.definitions, () => { handoff(); const turn = serial; return definitions(
                    () => { if (work === standingSequence && turn === serial && !revoked) render(); }, null, {
                    isCurrent: () => work === standingSequence && turn === serial && !revoked,
                    denied: () => { if (work === standingSequence) { denySources(); render(); } }, retire: denySources }); }) : null,
                action(R.saved_find, findReceipt),
                can("sis:audit:read") ? action(R.history_title, () => history()) : null,
                back ? action(R.programs, () => { denySources(); return back(); }, "btn-link") : null));
            form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
                if (!current(turn, body) || calculating || !form.reportValidity()) return;
                const stamp = JSON.stringify([facts(rows), reason, historicalEvidence, proposal]);
                const command = { rows: facts(rows), revision: saved.revision, reason, historical_evidence: historicalEvidence, proposal };
                let result;
                try { result = await request(base + 'review/', 'POST', command); }
                catch (error) {
                    if (!current(turn, body)) return;
                    if ([401, 403, 404].includes(error.status)) { denySources(); render(); }
                    else showReadError(body, [400, 409, 410, 422].includes(error.status) ? R.fresh : R.review_failed);
                    return;
                }
                if (!current(turn, body)) return;
                if (stamp !== JSON.stringify([facts(rows), reason, historicalEvidence, proposal])) { showReadError(body, R.changed); return; }
                if (!inScope(result, student, pursuit) || !id(result.operation_id) || !validRows(result.before) || !validRows(result.rows) || !validRows(result.after)
                    || !equalRows(result.before, saved.rows) || !equalRows(result.rows, command.rows) || !equalRows(result.rows, result.after)
                    || result.revision !== command.revision || result.reason !== reason.trim()
                    || result.historical_evidence !== historicalEvidence || JSON.stringify(result.proposal || null) !== JSON.stringify(command.proposal || null)
                    || !text(result.review_token, 8192) || !result.review_token) { denySources(); render(); return; }
                confirm(result);
            }, review); });
            body.append(node("h3", { class: "h5" }, `${saved.program.code} · ${saved.program.title}`),
                node("p", {}, R.instructions),
                node("p", { class: "form-text" }, saved.historical_correction && saved.editable ? R.correction : saved.editable ? R.retention
                    : R.historical_pursuit), form);
            if (calculating) form.querySelectorAll('input, textarea, select').forEach(control => { control.disabled = true; });
            update();
        }
        const list = values => values.length ? node("ul", {}, ...values.map(row => node("li", { class: "text-break" },
            describe(row), row.policy_reference ? ` · ${row.policy_reference}` : ""))) : node("p", {}, R.no_periods);
        const recordedDate = new Intl.DateTimeFormat(undefined, {
            dateStyle: 'medium', timeStyle: 'long',
        });
        async function readReceipt(reference, expected = null) {
            const result = await request(base + `receipts/${reference}/`);
            if (result?.student_id !== student || result.pursuit_id !== pursuit || result.operation_id !== reference
                || result.status !== 'updated' || !integer(result.version) || result.version < 1
                || typeof result.historical_correction !== 'boolean' || !validRows(result.rows)
                || result.recorded_at !== undefined && (!text(result.recorded_at, 40) || !Number.isFinite(Date.parse(result.recorded_at)))
                || result.proposal !== undefined && !validRetainedProposal(result.proposal, result.rows)
                || expected && !equalRows(result.rows, expected)) throw Object.assign(new Error(), { status: 403 });
            return result;
        }
        function showReceipt(result, backToLookup = null) {
            const body = enter(R.saved_title, R.program_context), turn = serial;
            const title = node('h3', { class: 'h5', tabindex: '-1' }, R.saved_title);
            const comparison = node('section', { class: 'record-section mt-3', 'aria-label': R.saved_comparison });
            const compare = action(R.saved_compare, async () => {
                comparison.replaceChildren(node('p', { role: 'status' }, R.loading));
                let data;
                try {
                    data = await request(base);
                } catch (error) {
                    if (!current(turn, body)) return;
                    if ([401, 403, 404].includes(error.status)) { denySources(); render(); }
                    else comparison.replaceChildren(node('p', { role: 'alert' }, R.compare_failed));
                    return;
                }
                if (!current(turn, body)) return;
                if (!validView(data, student, pursuit) || !integer(data.version) || data.version < result.version
                    || (data.version === result.version && !equalRows(data.rows, result.rows))) {
                    denySources(); render(); return;
                }
                const heading = node('h4', { class: 'h6', tabindex: '-1' }, R.saved_comparison);
                comparison.replaceChildren(heading, node('p', {}, tr('current_version', { version: data.version })), list(data.rows));
                heading.focus();
            });
            body.append(title, node('p', { class: 'text-break' }, R.saved_reference + ' ', node('code', {}, result.operation_id)),
                node('p', {}, tr('saved_version', { version: result.version })),
                result.recorded_at ? node('p', {}, tr('saved_recorded_at', {
                    date: recordedDate.format(new Date(result.recorded_at)),
                })) : null,
                result.historical_correction ? node('p', {}, R.historical) : null,
                node('p', {}, R.saved_help), list(result.rows),
                result.proposal ? proposals.summary(result.proposal, true, periodFor(result.proposal, result.rows)) : null,
                compare, action(R.saved_current, () => open(student, pursuit, back)),
                backToLookup ? action(R.saved_find, backToLookup) : null, comparison);
            title.focus();
        }
        function findReceipt(value = '') {
            calculating = false; calculationSequence++;
            const body = enter(R.saved_find, R.program_context), turn = serial;
            const input = node('input', { id: 'standing-decision-reference', type: 'text', class: 'form-control',
                required: true, maxlength: 26, pattern: '[0-7][0-9A-HJKMNP-TV-Z]{25}', autocomplete: 'off', spellcheck: 'false' });
            input.value = value;
            const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, R.saved_check);
            const form = node('form', {}, field(R.saved_reference, input), submit);
            const notice = node('p', { role: 'status', tabindex: '-1' });
            let busy = false;
            body.append(form, notice, action(R.back_standing, render));
            input.focus();
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (!current(turn, body) || busy || !form.reportValidity()) return;
                const reference = input.value;
                busy = true; input.readOnly = true; submit.disabled = true;
                notice.setAttribute('role', 'status'); notice.textContent = R.loading;
                task(async () => {
                    try {
                        const result = await readReceipt(reference);
                        if (current(turn, body)) showReceipt(result, () => findReceipt(reference));
                    } catch (error) {
                        if (!current(turn, body)) return;
                        if ([401, 403].includes(error.status)) { denySources(); render(); return; }
                        notice.setAttribute('role', 'alert'); notice.textContent = R.saved_failed; notice.focus();
                    } finally {
                        busy = false; input.readOnly = false; submit.disabled = false;
                    }
                });
            });
        }
        function confirm(data) {
            const body = enter(proposals.t('review_standing'), proposals.t('confirm_context')), turn = serial;
            const status = node('p', { role: 'status', 'aria-live': 'polite' }); body.append(status);
            const decisions = window.createPrivateDecisionControls({ node, task, root: body, status, onDenied: () => { denySources(); retire(body); } });
            decisions.protect(undefined, { navigation: true });
            if (data.proposal && proposalInfo) body.append(proposals.summary(proposalInfo, false, periodFor(data.proposal, data.after)));
            body.append(node("h3", { class: "h5" }, proposals.t('before')), list(data.before), node("h3", { class: "h5" }, proposals.t('after')), list(data.after),
                node("p", { class: "text-break" }, data.reason),
                data.historical_evidence ? node("p", { class: "alert alert-info" }, proposals.t('historical_confirmation')) : null,
                node("p", { class: "form-text" }, proposals.t('confirmation_privacy')),
                node('p', { class: 'text-break' }, R.saved_reference + ' ', node('code', {}, data.operation_id)));
            const revise = action(proposals.t('keep_editing'), () => !decisions.pending && render(), 'btn-link'); body.append(revise);
            const command = structuredClone({ rows: data.rows, revision: data.revision, reason: data.reason, operation_id: data.operation_id,
                review_token: data.review_token, historical_evidence: data.historical_evidence === true, proposal: data.proposal || null });
            const confirmation = decisions.mount(body, { label: proposals.t('confirm_changes'), revise: [revise], beforeConfirm: () => current(turn, body),
                checkSaved: { label: R.saved_check, failed: R.saved_failed,
                    read: async () => ({ receipt: await readReceipt(command.operation_id, command.rows) }) },
                commit: async () => {
                    body.setAttribute('data-private-confirmation-pending', '');
                    try {
                        const accepted = await request(base + 'commit/', 'POST', structuredClone(command));
                        if (!current(turn, body)) return null;
                        if (!accepted || accepted.status !== 'updated' || accepted.operation_id !== command.operation_id || !integer(accepted.version) || accepted.version < 1) {
                            throw Object.assign(new Error(), { status: 403 });
                        }
                        try {
                            const observed = await request(base);
                            if (!current(turn, body)) return null;
                            if (!validView(observed, student, pursuit)) throw Object.assign(new Error(), { status: 403 });
                            return observed;
                        } catch (error) { if (![401, 403, 404].includes(error.status)) error.status = 503; throw error; }
                    } catch (error) {
                        if (current(turn, body) && [400, 401, 403, 404, 409, 410, 422].includes(error.status)) body.removeAttribute('data-private-confirmation-pending');
                        throw error;
                    }
                }, saved: observed => {
                    if (current(turn, body)) {
                        body.removeAttribute('data-private-confirmation-pending');
                        return observed?.receipt ? showReceipt(observed.receipt) : open(student, pursuit, back, observed);
                    }
                },
            });
            confirmation.focus();
        }
        async function history(cursor = historyPage.cursor, stack = historyPage.stack) {
            if (work !== standingSequence || revoked) return;
            if (stack.length >= 50) { showReadError(activeBody, R.page_limit); return; }
            calculating = false; calculationSequence++;
            const body = enter(R.history_title, R.history_context), turn = serial;
            historyPage = { cursor, stack: [...stack] };
            body.append(node('p', { role: 'status' }, R.loading), action(R.back_standing, render));
            let page;
            try { page = await request(base + 'history/', 'POST', { cursor }); }
            catch (error) {
                if (!current(turn, body)) return;
                if ([401, 403, 404].includes(error.status)) { denySources(); render(); }
                else { showReadError(body, R.read_failed); body.append(action(R.retry_history, () => history(cursor, stack))); }
                return;
            }
            if (!current(turn, body)) return;
            if (!inScope(page, student, pursuit) || page.cursor !== cursor || !Array.isArray(page.items)
                || page.items.length > 20 || !page.items.every(item => item
                && ['determination', 'historical_correction'].includes(item.kind) && integer(item.version) && item.version > 0
                && text(item.recorded_at, 2000) && Number.isFinite(Date.parse(item.recorded_at)) && text(item.reason) && validRows(item.rows)
                && (item.proposal === undefined || validRetainedProposal(item.proposal, item.rows)))
                || new Set(page.items.map(item => item.version)).size !== page.items.length
                || !(page.next_cursor === null || text(page.next_cursor, 8192) && page.next_cursor.length > 0 && page.next_cursor !== cursor && !stack.includes(page.next_cursor))) {
                denySources(); render(); return;
            }
            body.replaceChildren();
            for (const item of page.items) body.append(node('article', { class: 'surface p-3 mb-3' },
                node('h3', { class: 'h6' }, tr('history_item', { kind: item.kind === 'historical_correction' ? R.historical : R.decision, version: item.version, date: item.recorded_at })),
                list(item.rows), item.proposal ? proposals.summary(item.proposal, true, periodFor(item.proposal, item.rows)) : null,
                node('p', { class: 'text-break' }, item.reason)));
            if (!page.items.length) body.append(node('p', {}, R.no_history));
            body.append(node('div', { class: 'd-flex flex-wrap gap-2 my-3' },
                ...(stack.length ? [action(R.previous_history, () => history(stack.at(-1), stack.slice(0, -1)))] : []),
                ...(page.next_cursor ? [action(R.more_history, () => history(page.next_cursor, [...stack, cursor]))] : []),
                action(R.refresh_history, () => history(cursor, stack)), action(R.back_standing, render)));
            const title = node('h3', { class: 'h5', tabindex: '-1' }, R.history_title); body.prepend(title); title.focus({ preventScroll: true });
        }
        function pick(purpose) {
            handoff();
            return proposals.evidence.open({ base, student, pursuit, purpose, state: choiceState, back: render,
                choose: value => { if (work === standingSequence) return purpose === 'load' ? changeLoad(value) : changeTerm({ id: value.id, code: value.code }); },
                denied: () => { if (work === standingSequence) { denySources(); render(); } }, retire: denySources });
        }
        const surface = loading.closest('#record-drawer');
        const cleanup = () => { observer.disconnect(); surface?.removeEventListener('hidden.bs.offcanvas', exited); window.removeEventListener('pagehide', exited); };
        const exited = event => {
            if (event?.type === 'hidden.bs.offcanvas' && delegated) return;
            denySources(); cleanup();
        };
        const observer = new MutationObserver(() => {
            if (work !== standingSequence || !delegated && !activeBody.isConnected) { denySources(); cleanup(); }
        });
        observer.observe(document.body, { subtree: true, childList: true });
        surface?.addEventListener('hidden.bs.offcanvas', exited); window.addEventListener('pagehide', exited);
        render();
    }
    return { open, definitions };
};
