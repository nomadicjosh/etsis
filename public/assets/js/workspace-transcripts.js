/* Reviewed, immutable transcript documents and separately recorded delivery evidence. */
window.createWorkspaceTranscripts = function (ui) {
    "use strict";
    const fallbackLabels = {
        selection_required: "Choose at least one definition or include all standings.",
        setup_unavailable: "Transcript setup is no longer available. Reopen it after access is restored.",
        newer_edits_unsaved: "Transcript setup saved. Newer edits are still unsaved.",
        setup_selection_hint: "This setup selects particular standing definitions for new preparations.",
        document_selection_hint: "This document includes institution-selected standing definitions.",
        selected_standing_empty: "No selected academic standing is included through this date.",
    };
    const text = key => ui.standingLabels?.[key] || fallbackLabels[key];
    const gpaLabels = ui.gpaLabels;
    const calculationLabels = ui.calculationLabels;
    const pursuitLabels = calculationLabels?.pursuit;
    const calculatedQuantity = value => value === null ? calculationLabels.undetermined : units(value);
    function calculationPanel(snapshot) {
        const selection = snapshot.calculation_policy, profile = selection?.profile;
        if (!profile) return null;
        const l = calculationLabels;
        return ui.node('div', {}, ui.node('p', {}, l.recorded_help), ui.recordSummary([
            [l.applied, `${profile.code} · ${profile.label}`], [l.version, selection.version],
            [l.credit, profile.repeat_credit === 'highest_earned' ? l.credit_highest : l.credit_all],
            [l.gpa, ({ highest_grade: l.gpa_highest, latest_eligible: l.gpa_latest })[profile.repeat_gpa] || l.gpa_all],
            [l.transfer, profile.transfer_gpa === 'exclude' ? l.transfer_exclude : l.transfer_include],
            [l.order, profile.attempt_order === 'academic_period' ? l.order_period : l.order_completion],
            [l.earned, calculatedQuantity(snapshot.calculation_review.earned_milli)],
        ]), ...snapshot.calculation_review.issues.map(issue => ui.node('p', { class: 'alert alert-warning' },
            `${l.issues}: ${l.reasons[issue.split(':')[1]] || l.undetermined}`)));
    }
    const gpaPanel = snapshot => {
        const review = snapshot.gpa_review;
        if (!review) return null;
        return ui.node('section', { 'aria-label': gpaLabels.title, class: 'mt-3' },
            ui.node('h4', {}, gpaLabels.title), snapshot.calculation_policy ? calculationPanel(snapshot)
                : ui.node('p', {}, gpaLabels.basis),
            review.status === 'undetermined' ? ui.node('p', { class: 'alert alert-warning' },
                snapshot.calculation_policy ? calculationLabels.uncertain_gpa : gpaLabels.separate) : null,
            review.status === 'not_applicable' ? ui.node('p', {}, gpaLabels.none) : null,
            review.unknown_records > 0 ? ui.node('p', { class: 'alert alert-warning' }, gpaLabels.unknown) : null,
            (review.groups.length > 1 || (review.unknown_records > 0 && review.groups.length))
                ? ui.table([gpaLabels.context_column, gpaLabels.credits, gpaLabels.gpa],
                    review.groups.map(group => [gpaLabels.context.replace('{number}', group.number),
                        group.gpa_credits_milli === null ? gpaLabels.undetermined : units(group.gpa_credits_milli),
                        group.gpa_milli === null ? gpaLabels.undetermined : units(group.gpa_milli)]), gpaLabels.contexts) : null);
    };
    const {
        node,
        request,
        requestHtml,
        requestFile,
        task,
        can,
        table,
        badge,
        buildForm,
        formData,
        openDrawer,
        recordSummary,
        studentPrivacy,
    } = ui;
    const active = body => studentPrivacy.active(body);
    function panel(title, label, options = {}) {
        return openDrawer(title, label, { ...options, pendingPrivacy: true });
    }
    function invalidContext(body) {
        if (active(body)) {
            body.replaceChildren(node('p', { role: 'alert', class: 'alert alert-warning' }, ui.privacyLabels.unavailable));
            studentPrivacy.invalidate(body);
        }
        throw new Error(ui.privacyLabels.unavailable);
    }
    async function guarded(body, run) {
        try {
            return await run();
        } catch (error) {
            if (!active(body)) return null;
            if ([401, 403, 404].includes(error.status)) {
                body.replaceChildren(node('p', { role: 'alert', class: 'alert alert-warning' },
                    ui.privacyLabels.unavailable));
                studentPrivacy.invalidate(body);
                throw Object.assign(new Error(ui.privacyLabels.unavailable), { status: error.status });
            }
            throw error;
        }
    }
    async function context(body, id, expectedStudent) {
        try {
            const source = await request(`/portal/api/transcripts/${id}/`);
            if (!active(body)) return null;
            if (source?.id !== id || typeof source.student_id !== 'string'
                || !/^[0-9A-HJKMNP-TV-Z]{26}$/.test(source.student_id)
                || (expectedStudent !== null && source.student_id !== expectedStudent)) invalidContext(body);
            // Request metadata is authoritative for current scope; historical document names are not.
            if (can('sis:student:read')) studentPrivacy.bind(body, source.student_id);
            else studentPrivacy.unavailable(body);
            return source;
        } catch (error) {
            if (!active(body)) return null;
            body.replaceChildren(node('p', { role: 'alert', class: 'alert alert-warning' },
                ui.privacyLabels.unavailable));
            studentPrivacy.invalidate(body);
            throw Object.assign(new Error(ui.privacyLabels.unavailable), { status: error.status });
        }
    }
    const button = (label, callback, style = "btn-outline-primary", settled = () => {}) =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${style}`,
                onclick: (event) => Promise.resolve(task(callback, event.currentTarget)).finally(settled),
            },
            label,
        );
    const grid = (headers, rows, caption) =>
        node(
            "div",
            {
                class: "table-responsive",
                tabindex: "0",
                role: "region",
                "aria-label": caption,
            },
            table(headers, rows, caption),
        );
    const units = (value) => (value / 1000).toFixed(3);
    function workflow(status) {
        const stages = { pending: 1, ready: 2, fulfilled: 3 };
        if (!Object.hasOwn(stages, status)) return null;
        const current = stages[status];
        return node("ol", { class: "transcript-workflow", "aria-label": "Transcript fulfillment progress" },
            ["Request received", "Prepare document", "Record delivery"].map((label, index) => {
                const complete = index < current;
                return node("li", {
                    class: complete ? "complete" : index === current ? "current" : "upcoming",
                    "aria-current": index === current ? "step" : null,
                }, node("i", { class: `bi bi-${complete ? "check2-circle" : index === current ? "arrow-right-circle" : "circle"}`, "aria-hidden": "true" }),
                node("span", {}, node("strong", {}, label),
                    node("small", {}, complete ? "Complete" : index === current ? "Current step" : "Next step")));
            }));
    }
    function taskCard(title, description, glyph, action) {
        return node("section", { class: "record-task-card", "aria-label": title },
            node("div", { class: "record-task-heading" },
                node("span", { class: "icon-soft", "aria-hidden": "true" }, node("i", { class: `bi bi-${glyph}` })),
                node("h3", {}, title)),
            node("p", { class: "form-text" }, description), action);
    }
    function releaseChecklist(policy, stage, changed = () => {}) {
        const section = node("fieldset", { class: "record-section" },
            node("legend", { class: "h5" }, "Institutional release checks"));
        const checks = policy.checks.filter((check) => check.stage === stage || check.stage === "both");
        const inputs = checks.map((check) => {
            const id = `transcript-${stage}-${check.id}`;
            const input = node("input", { type: "checkbox", class: "form-check-input", id,
                "aria-describedby": check.details ? `${id}-help` : undefined });
            input.addEventListener("change", changed);
            section.append(node("div", { class: "form-check mb-3" }, input,
                node("label", { for: id, class: "form-check-label fw-semibold" }, check.label),
                check.details ? node("p", { id: `${id}-help`, class: "form-text mb-0" }, check.details) : null));
            return { id: check.id, input };
        });
        section.append(node("p", { class: "form-text" }, checks.length
            ? `Confirm each check before continuing. Setup revision ${policy.revision}.`
            : "No additional checks are configured for this step."));
        return { section, complete: () => inputs.every(({ input }) => input.checked),
            confirmation: () => ({ revision: policy.revision,
                checks: inputs.filter(({ input }) => input.checked).map(({ id }) => id).sort() }) };
    }
    function releaseSummary(title, evidence) {
        if (!evidence) return null;
        return node("section", { class: "record-section", "aria-label": title },
            node("h3", { class: "h5" }, title),
            node("p", { class: "form-text" }, `Setup revision ${evidence.revision} · Confirmed ${evidence.confirmed_at}`),
            node("p", { class: "form-text" }, evidence.include_standing ? "Academic standing selected in this institutional setup." : "Academic standing not selected in this institutional setup."),
            evidence.include_standing && evidence.standing_definitions ? node('p', { class: 'form-text' },
                text('setup_selection_hint')) : null,
            evidence.include_standing ? node('p', { class: 'form-text' },
                text(evidence.standing_presentation?.periods === 'effective_at_cutoff' ? 'current_hint' : 'all_hint'),
                ' ', text(evidence.standing_presentation?.show_dates === false ? 'dates_hidden' : 'dates_shown')) : null,
            evidence.checks.length ? node("ul", {}, ...evidence.checks.map((check) =>
                node("li", {}, node("strong", {}, check.label), check.details ? ` — ${check.details}` : "")))
                : node("p", {}, "No additional institutional checks applied."));
    }
    const currencyDigits = currency => {
        try {
            return new Intl.NumberFormat("en", { style: "currency", currency }).resolvedOptions().maximumFractionDigits;
        } catch { return 2; }
    };
    const formatMinor = (minor, currency) => {
        const digits = currencyDigits(currency);
        try {
            return new Intl.NumberFormat(undefined, { style: "currency", currency }).format(minor / 10 ** digits);
        } catch { return `${(minor / 10 ** digits).toFixed(digits)} ${currency}`; }
    };
    function holdRulesEditor(saved) {
        const codes = node("textarea", { id: "transcript-hold-codes", class: "form-control", rows: "4",
            "aria-describedby": "transcript-hold-codes-help transcript-hold-codes-error" });
        codes.value = (saved.hold_codes || []).join("\n");
        const balance = node("input", { id: "transcript-hold-balance", type: "checkbox", class: "form-check-input",
            checked: saved.balance_limit !== null && saved.balance_limit !== undefined });
        const currency = node("input", { id: "transcript-hold-currency", type: "text", class: "form-control",
            maxlength: "3", autocomplete: "off", value: saved.balance_limit?.currency || "USD",
            "aria-describedby": "transcript-hold-balance-error" });
        const amount = node("input", { id: "transcript-hold-amount", type: "text", inputmode: "decimal",
            class: "form-control", autocomplete: "off", "aria-describedby": "transcript-hold-amount-help transcript-hold-balance-error",
            value: saved.balance_limit ? (saved.balance_limit.amount_minor
                / 10 ** currencyDigits(saved.balance_limit.currency)).toFixed(currencyDigits(saved.balance_limit.currency)) : "0" });
        const codeError = node("p", { id: "transcript-hold-codes-error", class: "form-text text-danger", role: "alert" });
        const balanceError = node("p", { id: "transcript-hold-balance-error", class: "form-text text-danger", role: "alert" });
        const limitArea = node("div", { class: "row g-2" },
            node("div", { class: "col-sm-8" }, node("label", { for: amount.id, class: "form-label" }, "Hold when the balance due is over"),
                amount, node("p", { id: "transcript-hold-amount-help", class: "form-text" },
                    "Only balances in this currency count. A balance equal to the amount does not hold the transcript.")),
            node("div", { class: "col-sm-4" }, node("label", { for: currency.id, class: "form-label" }, "Currency code"), currency));
        const sync = () => { limitArea.hidden = !balance.checked; };
        balance.addEventListener("change", sync);
        sync();
        const list = () => [...new Set(codes.value.split(/\r?\n/).map(code => code.trim().toUpperCase()).filter(Boolean))].sort();
        const limit = () => {
            if (!balance.checked) return null;
            const code = currency.value.trim().toUpperCase();
            if (!/^[A-Z]{3}$/.test(code)) return undefined;
            const digits = currencyDigits(code);
            const match = /^([0-9]{1,12})(?:\.([0-9]+))?$/.exec(amount.value.trim());
            if (!match || (match[2] || "").length > digits) return undefined;
            const value = Number(match[1]) * 10 ** digits + Number((match[2] || "").padEnd(digits, "0") || "0");
            return Number.isSafeInteger(value) && value <= 100000000000 ? { amount_minor: value, currency: code } : undefined;
        };
        function valid() {
            const items = list();
            const badCodes = items.length > 30 || items.some(code => [...code].length > 22 || /[\u0000-\u001f\u007f]/u.test(code));
            codeError.textContent = badCodes ? "List up to 30 hold codes, one per line, each up to 22 characters." : "";
            codes.setAttribute("aria-invalid", String(badCodes));
            const badLimit = limit() === undefined;
            balanceError.textContent = badLimit ? "Enter a three-letter currency code and an amount of zero or more." : "";
            amount.setAttribute("aria-invalid", String(badLimit));
            currency.setAttribute("aria-invalid", String(badLimit));
            return !badCodes && !badLimit;
        }
        const section = node("fieldset", { class: "record-section" },
            node("legend", { class: "h5" }, "Official transcript holds"),
            node("p", { class: "form-text" }, "Official transcripts wait on hold while a rule below applies. Requests are still accepted. " +
                "Unofficial transcripts are never held. Staff with transcript duties can release a held transcript with a recorded reason."),
            node("label", { for: codes.id, class: "form-label" }, "Hold codes that block official transcripts"), codes,
            node("p", { id: "transcript-hold-codes-help", class: "form-text" },
                "One hold code per line, as recorded on student holds. Leave empty so no hold code blocks transcripts."),
            codeError,
            node("div", { class: "form-check mb-2" }, balance,
                node("label", { for: balance.id, class: "form-check-label" }, "Hold official transcripts for a balance due")),
            limitArea, balanceError);
        return { section, valid, focus: () => (codeError.textContent ? codes : amount).focus(),
            value: () => ({ hold_codes: list(), balance_limit: limit() ?? null }) };
    }
    function holdList(holds) {
        return node("ul", {}, ...holds.map(hold => node("li", {}, hold.rule === "hold"
            ? `Student hold ${hold.code}${hold.office ? ` · ${hold.office}` : ""}`
            : `Balance due ${formatMinor(hold.due_minor, hold.currency)} is over ${formatMinor(hold.limit_minor, hold.currency)}`)));
    }
    function holdRelease(holds, prefix, changed = () => {}) {
        if (!Array.isArray(holds) || !holds.length) return { section: null, ready: () => true, reason: () => null };
        const reason = node("textarea", { id: `${prefix}-hold-release`, class: "form-control", rows: "3", maxlength: "500",
            "aria-describedby": `${prefix}-hold-release-help`, required: true });
        reason.addEventListener("input", changed);
        const section = node("section", { class: "record-section border border-warning rounded p-3", "aria-labelledby": `${prefix}-hold-heading` },
            node("h3", { class: "h5", id: `${prefix}-hold-heading` }, "This official transcript is on hold"),
            holdList(holds),
            node("p", {}, "Resolve the hold and refresh this review, or release this transcript anyway with a reason."),
            node("label", { for: reason.id, class: "form-label" }, "Reason for releasing despite the hold"), reason,
            node("p", { id: `${prefix}-hold-release-help`, class: "form-text" },
                "The reason is recorded with this step for this request only. The student does not see it."));
        return { section, ready: () => reason.value.trim().length > 0, reason: () => reason.value.trim() || null, input: reason };
    }
    function holdSummary(title, evidence) {
        if (!evidence) return null;
        return node("section", { class: "record-section", "aria-label": title }, node("h3", { class: "h5" }, title),
            node("p", { class: "form-text" }, `Checked ${evidence.evaluated_at}`),
            evidence.holds.length ? holdList(evidence.holds) : node("p", {}, "No hold applied."),
            evidence.release_reason ? node("p", {}, node("strong", {}, "Released despite the hold: "), evidence.release_reason) : null);
    }
    async function policy() {
        const body = openDrawer("Transcript setup", "INSTITUTIONAL SETUP", { skipPrivacy: true });
        const saved = await request("/sis/transcript-policy/");
        if (!active(body)) return;
        const standing = node("input", { id: "transcript-standing", type: "checkbox", class: "form-check-input",
            checked: saved.include_standing === true });
        const periods = node('select', { id: 'transcript-standing-periods', class: 'form-select',
            'aria-describedby': 'transcript-standing-periods-help' },
            node('option', { value: 'through_cutoff' }, text('periods_all')),
            node('option', { value: 'effective_at_cutoff' }, text('periods_current')));
        periods.value = saved.standing_presentation?.periods || 'through_cutoff';
        const dates = node('input', { id: 'transcript-standing-dates', type: 'checkbox', class: 'form-check-input',
            checked: saved.standing_presentation?.show_dates !== false });
        const periodDescription = node('p', { id: 'transcript-standing-periods-help', class: 'form-text' });
        const explainPeriod = () => { periodDescription.textContent = text(periods.value === 'effective_at_cutoff'
            ? 'current_hint' : 'all_hint'); };
        periods.addEventListener('change', explainPeriod);
        explainPeriod();
        const presentationArea = node('div', { class: 'record-section bg-white border rounded p-3 mb-3' },
            node('label', { for: periods.id, class: 'form-label' }, text('periods')), periods, periodDescription,
            node('div', { class: 'form-check mt-3' }, dates,
                node('label', { for: dates.id, class: 'form-check-label' }, text('show_dates'))),
            node('p', { class: 'form-text mb-0' }, text('presentation_help')));
        const holdArea = holdRulesEditor(saved.hold_rules || { hold_codes: [], balance_limit: null });
        const list = node("div");
        let rows = [], adding = false, saving = false, notice = '';
        const status = node("p", { class: "form-text", role: "status" });
        const selectionArea = node('div', { class: 'record-field-group mb-3' });
        const selection = window.createTranscriptStandingSelection({ node, request, task,
            labels: ui.standingLabels, container: selectionArea, saved, enabled: () => standing.checked,
            changed: () => update(), denied });
        const draft = () => ({ checks: rows.map(row => ({ id: row.id, label: row.label.value.trim(),
            details: row.details.value.trim(), stage: row.stage.value })), include_standing: standing.checked,
            standing_definitions: selection.valid() ? selection.value() : null,
            standing_presentation: { periods: periods.value, show_dates: dates.checked },
            hold_rules: holdArea.value() });
        function denied() {
            if (active(body)) body.replaceChildren(node('p', { role: 'alert', class: 'form-text' },
                text('setup_unavailable')));
        }
        const save = button("Save setup", async () => {
            const captured = draft();
            if (captured.checks.some((check) => !check.label)) {
                notice = "Give every check a title before saving.";
                rows.find((row) => !row.label.value.trim())?.label.focus();
                return;
            }
            if (!holdArea.valid()) {
                notice = "Correct the transcript hold rules before saving.";
                holdArea.focus();
                return;
            }
            if (standing.checked && !selection.valid()) {
                notice = text('selection_required');
                document.getElementById('transcript-standing-mode')?.focus();
                return;
            }
            saving = true; update();
            try {
                const result = await request("/sis/transcript-policy/", "POST", { revision: saved.revision, ...captured });
                if (!active(body)) return;
                saved.revision = result.revision;
                if (JSON.stringify(draft()) === JSON.stringify(captured)) { await policy(); return; }
                notice = text('newer_edits_unsaved');
            } catch (error) {
                if ([401, 403].includes(error.status)) denied();
                throw error;
            } finally { saving = false; update(); }
        }, "btn-primary", update);
        const add = button("Add check", async () => {
            if (adding || rows.length >= 12) return;
            adding = true;
            try {
                const operation = await request("/sis/transcript-policy/check-id/");
                if (active(body) && rows.length < 12) {
                    append({ id: operation.id, label: "", details: "", stage: "preparation" }, true);
                }
            } finally { adding = false; update(); }
        }, "btn-outline-primary", update);
        function update() {
            const message = `${notice ? `${notice} ` : ''}${rows.length} of 12 checks · Setup revision ${saved.revision}`;
            if (status.textContent !== message) status.textContent = message;
            add.disabled = adding || rows.length >= 12;
            save.disabled = adding || saving || selection.pending();
        }
        function append(check, focus = false) {
            const label = node("input", { id: `release-title-${check.id}`, type: "text", class: "form-control",
                value: check.label, maxlength: "160", required: true });
            const details = node("textarea", { id: `release-help-${check.id}`, class: "form-control", rows: "3",
                maxlength: "500", value: check.details });
            const stage = node("select", { id: `release-stage-${check.id}`, class: "form-select" },
                node("option", { value: "preparation" }, "Preparation"),
                node("option", { value: "delivery" }, "Delivery"), node("option", { value: "both" }, "Both steps"));
            stage.value = check.stage;
            const title = node("summary", { class: "fw-semibold" }, check.label || "New release check");
            label.addEventListener("input", () => { title.textContent = label.value.trim() || "New release check"; });
            const card = node("details", { class: "border rounded p-3 mb-3", open: focus }, title,
                node("div", { class: "mt-3" }, node("label", { for: label.id, class: "form-label" }, "Check title"), label),
                node("div", { class: "mt-3" }, node("label", { for: details.id, class: "form-label" }, "Instructions"), details),
                node("div", { class: "mt-3" }, node("label", { for: stage.id, class: "form-label" }, "Required at"), stage),
                button("Remove check", () => { rows = rows.filter((row) => row.id !== check.id); card.remove(); update(); }, "btn-outline-danger mt-3"));
            rows.push({ id: check.id, label, details, stage });
            list.append(card);
            update();
            if (focus) label.focus();
        }
        body.append(node("h3", { class: "h5" }, "Transcript content"),
            node("div", { class: "form-check mb-3" }, standing, node("label", { for: standing.id, class: "form-check-label" },
                "Include recorded academic standing")),
            node("p", { class: "form-text" }, text('content_help')),
            presentationArea, selectionArea, holdArea.section,
            node("h3", { class: "h5" }, "Release checks"), node("p", {}, "Set the confirmations your office requires before preparation, delivery, or both. " +
            "These are staff confirmations; hold rules above are checked separately."),
            node("p", { class: "form-text" }, "Changes apply to new confirmations. Earlier documents and confirmations retain their original checks. " +
                "If setup changes while you edit, reload it before saving again."), status, list,
            node("div", { class: "inline-actions" }, add, save, button("Reload setup", policy, "btn-link")));
        saved.checks.forEach((check) => append(check));
        standing.addEventListener('change', () => { presentationArea.hidden = !standing.checked; selection.refresh(); });
        presentationArea.hidden = !standing.checked;
        selection.refresh();
        update();
    }

    function standingPanel(standing, programs = []) {
        if (!standing) return null;
        if (standing.pursuits) return node('div', {}, ...standing.pursuits.map(member => {
            const program = programs.find(item => item.work_scope.assignment_id === member.assignment_id);
            return node('section', { class: 'record-section' }, node('h4', {},
                `${program.program.code} · ${program.program.title} · ${program.work_scope.entry_term_code}`),
                standingPanel(member.standing));
        }));
        return node("section", { class: "record-section", "aria-label": "Transcript academic standing" },
                node("h3", { class: "h5" }, "Recorded academic standing"),
                standing.filtered ? node('p', { class: 'form-text' },
                    text('document_selection_hint')) : null,
                node("p", { class: "form-text" }, `Recorded periods through ${standing.through}. Earlier unrecorded standing is not inferred.`),
                node('p', { class: 'form-text' },
                    text(standing.presentation?.periods === 'effective_at_cutoff' ? 'current_hint' : 'all_hint')),
                standing.periods.length ? node("ul", {}, ...standing.periods.map(row => node("li", { class: "text-break" },
                    `${row.code} · ${row.title}${standing.presentation?.show_dates === false
                        ? '' : ` · ${row.starts_on} through ${row.ends_on || "open"}`}`)))
                    : node("p", {}, standing.presentation?.periods === 'effective_at_cutoff'
                        ? text(standing.filtered ? 'current_selected_empty' : 'current_empty')
                        : standing.filtered ? text('selected_standing_empty')
                            : "No standing is recorded through this date."));
    }

    function programPanel(member, credits) {
        return node('section', { class: 'record-section' }, node('h4', {},
            `${member.program.code} · ${member.program.title}`), recordSummary([
                [pursuitLabels.entry, member.work_scope.entry_term_code],
                [pursuitLabels.catalog, member.catalog?.year_code || pursuitLabels.unknown_catalog],
            ]), member.program_verification.status === 'closed' ? node('p', {}, pursuitLabels.closed) : null,
            !member.program_verification.labels_retained ? node('p', {}, pursuitLabels.evidence_unknown) : null,
            !member.work_scope.entry_term_label_retained ? node('p', {}, pursuitLabels.current_term) : null,
            !credits.some(row => row.pursuit_id === member.work_scope.assignment_id)
                ? node('p', {}, pursuitLabels.empty) : null);
    }

    function academic(snapshot) {
        return node(
            "section",
            {
                class: "record-section",
                "aria-label": "Reviewed academic transcript",
            },
            node("h3", {}, snapshot.student.name),
            recordSummary([
                ["Institutional ID", snapshot.student.institutional_id],
                ...snapshot.programs ? [] : [[snapshot.work_scope ? pursuitLabels.program : "Program",
                    `${snapshot.program.code} — ${snapshot.program.title}`]],
            ]),
            snapshot.programs ? node('section', {}, node('h3', {}, pursuitLabels.group),
                node('p', {}, pursuitLabels.group_included),
                ...snapshot.programs.map(member => programPanel(member, snapshot.credits))) : null,
            snapshot.work_scope && !snapshot.programs ? node('div', {}, node('p', {}, pursuitLabels.included),
                recordSummary([[pursuitLabels.entry, snapshot.work_scope.entry_term_code]]),
                !snapshot.work_scope.entry_term_label_retained ? node('p', { class: 'form-text' },
                    pursuitLabels.current_term) : null,
                !snapshot.credits.length ? node('p', {}, pursuitLabels.empty) : null) : null,
            snapshot.academic_verification?.status === "history_gaps"
                ? node(
                      "p",
                      { class: "alert alert-warning" },
                      "Some earlier academic history was not recorded. Current-state observations are identified; missing decisions have not been reconstructed.",
                  )
                : null,
            snapshot.identity_verification?.earlier_history_unknown
                ? node(
                      "p",
                      { class: "form-text" },
                      "Earlier name and ID history was not fully recorded. This document preserves the profile reviewed at preparation.",
                  )
                : null,
            snapshot.program_verification
                ? recordSummary([
                      [
                          "Program pursuit",
                          snapshot.program_verification.status === "closed"
                              ? "Closed at preparation"
                              : "Active at preparation",
                      ],
                      [
                          "Program evidence",
                          snapshot.program_verification.definition_recorded
                              ? "Retained cohort publication"
                              : snapshot.program_verification.labels_retained
                                ? "Retained program labels"
                                : "Observed current labels",
                      ],
                  ])
                : null,
            standingPanel(snapshot.standing, snapshot.programs),
            snapshot.purpose === 'continuing_education' ? grid(
                [ui.ceuLabels?.record_term || 'Term', ui.ceuLabels?.record_course || 'Course',
                    ui.ceuLabels?.record_title || 'Title', ui.ceuLabels?.earned_completion || 'Verified actual completion',
                    ui.ceuLabels?.earned_title || 'Earned CEUs'],
                snapshot.credits.map(row => [
                    row.term_label_retained === false ? row.term_code + ' · ' + ui.ceuLabels.record_current : row.term_code,
                    row.course_code,
                    row.course_title,
                    row.earned_ceus.completed_on,
                    window.earnedCeuText(row.earned_ceus, ui.ceuLabels),
                ]),
                ui.ceuLabels?.ceu_transcript || 'Continuing education transcript',
            ) : grid(
                ["Term", "Course", "Title", "Attempted", "Earned", "Grade", "History"],
                snapshot.credits.map((row) => [
                    row.term_code,
                    row.course_code,
                    row.pursuit_id ? node('span', {}, row.course_title, node('small', { class: 'd-block' },
                        `${pursuitLabels.work_pursuit}: ${snapshot.programs.find(member =>
                            member.work_scope.assignment_id === row.pursuit_id).program.code}`)) : row.course_title,
                    units(row.attempted_milli),
                    units(row.completed_milli),
                    node('span', {}, row.grade_code || 'In progress',
                        snapshot.gpa_review?.status === 'undetermined' && row.counts_gpa && row.attempted_milli > 0
                            && (!row.calculation_treatment || row.gpa_context || ['grading_policy_unknown', 'grade_unknown',
                                'undetermined'].includes(row.calculation_treatment.gpa))
                            ? node('small', { class: 'd-block' }, row.gpa_context
                                ? gpaLabels.context.replace('{number}', row.gpa_context) : gpaLabels.unknown_context) : null,
                        ...row.calculation_treatment ? ['credit', 'gpa'].map(component => node('small', { class: 'd-block' },
                            `${calculationLabels[`${component}_treatment`]}: ${calculationLabels.reasons[row.calculation_treatment[component]]
                                || calculationLabels.undetermined}`)) : []),
                    node(
                        "details",
                        {},
                        node("summary", {}, "Dates & history"),
                        recordSummary([
                            [
                                "Recorded source-period start",
                                row.academic_on ||
                                    (row.section_version_id ? "Retained by offering" : "Unknown"),
                            ],
                            ["Actual completion", row.completed_on || "Not recorded"],
                            [
                                "Earlier history",
                                row.history_recorded === undefined
                                    ? "Not captured in this document"
                                    : !row.history_recorded
                                      ? "Observed current facts"
                                      : row.earlier_history_unknown
                                        ? "Some earlier decisions are unknown"
                                        : "Recorded",
                            ],
                        ]),
                    ),
                ]),
                "Transcript credit history",
            ),
            node(
                "div",
                { class: "transcript-totals" },
                snapshot.purpose === 'continuing_education' ? recordSummary([
                    [ui.ceuLabels?.earned_total || 'Total earned CEUs', units(snapshot.totals.earned_ceu_milli)],
                ]) : recordSummary([
                    ["Attempted credits", units(snapshot.totals.attempted_milli)],
                    [snapshot.calculation_policy ? calculationLabels.recorded_earned : "Earned credits",
                        units(snapshot.totals.completed_milli)],
                    [
                        snapshot.calculation_policy ? calculationLabels.selected_gpa : "GPA",
                        snapshot.totals.gpa_milli === null
                            ? (snapshot.gpa_review?.status === 'undetermined' ? gpaLabels.undetermined
                                : snapshot.gpa_review?.status === 'not_applicable' ? gpaLabels.not_applicable
                                    : 'Not yet available')
                            : units(snapshot.totals.gpa_milli),
                    ],
                ]),
            ),
            gpaPanel(snapshot),
        );
    }
    function deliveryLabel(value) {
        return { pickup: "Student pickup (sealed envelope)", mail: "Mail", electronic: "Electronic (earlier request)" }[value]
            ?? "Not recorded";
    }
    /* The whole address, line by line, as it goes on the envelope. Shown only to transcript staff. */
    function mailingAddress(address) {
        if (!address || typeof address !== "object") return "Not recorded";
        const lines = [address.name, address.organization, address.line1, address.line2,
            [address.city, address.region, address.postal_code].filter(Boolean).join(" "), address.country]
            .filter(line => typeof line === "string" && line !== "");
        return node("address", { class: "mb-0 text-break" }, ...lines.flatMap((line, index) =>
            index ? [node("br"), line] : [line]));
    }
    async function record(id, student = null) {
        const body = panel("Transcript request", "REGISTRAR WORKSPACE", {
            record: { key: `transcript-request:${id}`, label: "Transcript request", run: () => record(id, student) },
        });
        const loading = node("p", { role: "status", class: "form-text" }, "Loading transcript request…");
        body.append(loading);
        const original = await context(body, id, student);
        if (original === null) return;
        const currentStatus = node("span", {}, badge(original.status));
        body.append(
            recordSummary([
                ["Request status", currentStatus],
                ["Requested delivery", deliveryLabel(original.delivery)],
                [
                    original.delivery === "mail" ? "Mailing address" : "Recipient",
                    original.delivery === "mail"
                        ? mailingAddress(original.mailing_address)
                        : original.recipient || (original.delivery === "pickup" ? "Student pickup" : "Not recorded"),
                ],
            ]),
        );
        if (!can("sis:student:read")) {
            loading.remove();
            body.append(
                node(
                    "p",
                    {},
                    "Preparing or viewing transcript documents also requires student academic read permission. Request that office grant before continuing.",
                ),
            );
            return;
        }
        const current = await guarded(body, () => request(`/sis/transcript-requests/${id}/fulfillment/`));
        if (!active(body)) return;
        if (current?.request_id !== id) invalidContext(body);
        loading.remove();
        currentStatus.replaceChildren(badge(current.status));
        if (ui.worklist) {
            const assignment = node('section', { class: 'record-section' });
            body.append(assignment);
            void ui.worklist.mount(assignment, id, message => {
                if (active(body)) {
                    body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'alert' }, message));
                    studentPrivacy.invalidate(body);
                }
            });
        }
        const progress = workflow(current.status);
        if (progress) body.append(progress);
        const actions = node("div", {
            class: "record-task-grid transcript-request-tasks",
            role: "group",
            "aria-label": "Transcript request tasks",
        });
        if (current.document)
            actions.append(
                taskCard("Prepared document", "Review the retained document, download its protected PDF or record actual delivery.",
                    "file-earmark-check", node("div", { class: "inline-actions" },
                        button("Review transcript", () => document(id, current.document.id, original.student_id), "btn-primary"),
                        button(ui.preparationReceiptLabels.find, () => findPreparation(id, original.student_id)))),
            );
        if (["pending", "ready"].includes(current.status))
            actions.append(
                taskCard("Preparation", current.document
                    ? "Review the current academic record and prepare a new revision. Earlier prepared documents retain their values."
                    : "Review the academic record, document layout and institutional release checks before preparing a document.", "journal-check", button(
                    current.document ? "Review new revision" : "Review preparation",
                    () => review(id, original.student_id),
                    current.document ? "btn-outline-secondary" : "btn-primary",
                )),
            );
        if (actions.childElementCount) body.append(actions);
        body.append(
            node(
                "p",
                { class: "form-text" },
                "Preparation creates an encrypted snapshot. A PDF download alone never marks a transcript as delivered. Record actual delivery evidence after using the institution's approved process; this screen does not send email.",
            ),
        );
    }
    async function review(id, student, layoutCode = null, calculationProfile = null, assignments = []) {
        assignments = [...assignments].sort();
        const body = panel("Review transcript preparation", "ACADEMIC REVIEW → PREPARE PDF");
        const loading = node("p", { role: "status", class: "form-text" }, "Loading preparation review…");
        body.append(loading);
        const source = await context(body, id, student);
        if (source === null) return;
        const reviewed = await guarded(body, () => request(`/sis/transcript-requests/${id}/review/`, "POST",
            { ...layoutCode === null ? {} : { layout_code: layoutCode },
                ...calculationProfile === null ? {} : { calculation_profile_id: calculationProfile },
                ...assignments.length ? { assignment_ids: assignments } : {} }));
        if (!active(body)) return;
        if (reviewed?.request_id !== id || reviewed.student_id !== source.student_id
            || !/^[0-9A-HJKMNP-TV-Z]{26}$/.test(reviewed.operation_id ?? "")
            || typeof reviewed.review_token !== "string" || !reviewed.review_token) invalidContext(body);
        if ((reviewed.snapshot.calculation_policy?.profile.id || null) !== calculationProfile) invalidContext(body);
        if (JSON.stringify(reviewed.snapshot.work_scope?.assignment_ids
            || (reviewed.snapshot.work_scope?.assignment_id ? [reviewed.snapshot.work_scope.assignment_id] : []))
            !== JSON.stringify(assignments)) invalidContext(body);
        loading.remove();
        const consent = node("input", {
            type: "checkbox",
            id: "transcript-release-reviewed",
            class: "form-check-input",
        });
        let command = null;
        const checklist = releaseChecklist(reviewed.release_policy, "preparation", () => update());
        const held = holdRelease(reviewed.release_holds, "transcript-preparation", () => update());
        const ready = () => consent.checked && checklist.complete() && held.ready() && Boolean(reviewed.snapshot.issuer.name);
        const update = () => { if (command === null) prepare.disabled = !ready(); };
        consent.addEventListener("change", update);
        const layouts = node("fieldset", { class: "record-section" }, node("legend", { class: "h5" }, "Document layout"));
        layouts.append(node("p", { class: "form-text" },
            "Choose a style and paper size. Changing the layout starts a fresh review. Academic values stay the same."));
        const choices = node("div", { class: "row g-2" });
        layouts.append(choices);
        for (const layout of reviewed.layouts) {
            const selected = layout.code === reviewed.layout.code;
            const choice = node("input", { type: "radio", class: "form-check-input m-0", name: "transcript-layout",
                id: `transcript-layout-${layout.code}`, value: layout.code, checked: layout.code === reviewed.layout.code });
            choice.addEventListener("change", () => {
                if (choice.checked && active(body)) task(() => review(id, student, layout.code,
                    layout.purpose === 'continuing_education' ? null : calculationProfile,
                    layout.purpose === 'continuing_education' ? [] : assignments), choice);
            });
            choices.append(node("div", { class: "col-sm-6" }, node("label", {
                for: choice.id, class: `d-flex align-items-center gap-2 border rounded p-3 h-100 ${selected ? "border-primary bg-primary-subtle" : "bg-body"}`,
            }, choice, node("span", {}, layout.label))));
        }
        const profileChoices = node('div', { class: 'record-section' });
        if (reviewed.calculation_profiles?.length) {
            const select = node('select', { id: 'transcript-calculation-profile', class: 'form-select' },
                node('option', { value: '' }, calculationLabels.posted),
                ...reviewed.calculation_profiles.map(profile => node('option', { value: profile.id },
                    `${profile.code} · ${profile.label}`)));
            select.value = calculationProfile || '';
            select.addEventListener('change', () => {
                if (active(body)) task(() => review(id, student, reviewed.layout.code, select.value || null, assignments), select);
            });
            profileChoices.append(node('label', { for: select.id, class: 'form-label' }, calculationLabels.choose_profile),
                select, node('p', { class: 'form-text' }, calculationLabels.selection_help));
        }
        const pursuitChoices = node('div', { class: 'record-section' });
        if (reviewed.pursuits?.length) {
            const label = pursuit => `${pursuit.code} · ${pursuit.title} · ${pursuit.entry_term_code} · `
                + (pursuit.status === 'closed' ? pursuitLabels.closed_status : pursuitLabels.active);
            const select = node('select', { id: 'transcript-pursuit', class: 'form-select' },
                node('option', { value: '' }, pursuitLabels.all),
                ...assignments.length > 1 ? [node('option', { value: '__selected__' }, pursuitLabels.group)] : [],
                ...reviewed.pursuits.map(pursuit => node('option', { value: pursuit.id }, label(pursuit))));
            select.value = assignments.length > 1 ? '__selected__' : assignments[0] || '';
            select.addEventListener('change', () => {
                if (active(body) && select.value !== '__selected__')
                    task(() => review(id, student, null, null, select.value ? [select.value] : []), select);
            });
            pursuitChoices.append(node('label', { for: select.id, class: 'form-label' }, pursuitLabels.scope), select,
                node('p', { class: 'form-text' }, pursuitLabels.help),
                node('p', { class: 'form-text' }, pursuitLabels.current_choices));
            if (assignments.length) {
                const selected = node('ul', {});
                for (const pursuit of reviewed.pursuits.filter(item => assignments.includes(item.id))) {
                    const remove = button(pursuitLabels.remove, () => active(body) ? review(id, student, null, null,
                        assignments.filter(value => value !== pursuit.id)) : undefined);
                    remove.setAttribute('aria-label', `${pursuitLabels.remove}: ${label(pursuit)}`);
                    remove.disabled = assignments.length === 1;
                    selected.append(node('li', {}, node('span', {}, label(pursuit)), remove));
                }
                const additional = node('select', { id: 'transcript-additional-pursuit', class: 'form-select' },
                    node('option', { value: '' }, pursuitLabels.choose),
                    ...reviewed.pursuits.filter(item => !assignments.includes(item.id))
                        .map(pursuit => node('option', { value: pursuit.id }, label(pursuit))));
                const add = button(pursuitLabels.add, () => active(body) && additional.value && assignments.length < 20
                    ? review(id, student, null, null, [...assignments, additional.value]) : undefined);
                add.disabled = true;
                additional.addEventListener('change', () => { add.disabled = !additional.value || assignments.length >= 20; });
                pursuitChoices.append(selected, node('label', { for: additional.id, class: 'form-label' },
                    pursuitLabels.additional), additional, add);
                if (assignments.length >= 20) pursuitChoices.append(node('p', { role: 'status' }, pursuitLabels.maximum));
            }
        }
        const preview = node("section", { class: "record-section", "aria-label": "Document layout preview", hidden: true });
        const previewButton = button("Preview layout", async () => {
            const html = await guarded(body, () => requestHtml(`/sis/transcript-requests/${id}/preview/`, {
                operation_id: reviewed.operation_id, revision: reviewed.revision,
                review_token: reviewed.review_token, layout_code: reviewed.layout.code,
                ...calculationProfile === null ? {} : { calculation_profile_id: calculationProfile },
                ...assignments.length ? { assignment_ids: assignments } : {},
            }));
            if (!active(body)) return;
            preview.hidden = false;
            const heading = node("h3", { class: "h5", tabindex: "-1" }, "Preview only");
            preview.replaceChildren(heading,
                node("p", { class: "form-text" }, "This is a layout preview. Preparation and delivery remain separate steps."),
                node("iframe", { sandbox: "", title: `${reviewed.layout.label} transcript preview`,
                    srcdoc: html, class: "w-100 border rounded", style: "height: 32rem;", tabindex: "0" }));
            heading.focus();
        });
        body.append(
            node(
                "p",
                {},
                `Issuer: ${reviewed.snapshot.issuer.name || "Not configured"}. Intended delivery: ${reviewed.delivery}.`,
            ),
            layouts,
            pursuitChoices,
            profileChoices,
            node("div", { class: "inline-actions" }, previewButton),
            preview,
            academic(reviewed.snapshot),
            ...held.section ? [held.section] : [],
            checklist.section,
            ...!reviewed.snapshot.issuer.name
                ? [node(
                      "p",
                      { class: "alert alert-warning" },
                      "Configure the institution's transcript issuer before preparing an official document.",
                  )]
                : [],
            node(
                "p",
                {},
                "Review final grades, credit totals, current restrictions and the institution's release requirements before confirming. Configured transcript hold rules are shown above; these confirmations do not certify external policy requirements.",
            ),
            node(
                "div",
                { class: "form-check mb-3" },
                consent,
                node(
                    "label",
                    {
                        for: "transcript-release-reviewed",
                        class: "form-check-label",
                    },
                    "I reviewed the academic record and institutional release requirements",
                ),
            ),
            node("p", {}, "Preparation reference: ", node("code", {}, reviewed.operation_id)),
            node(
                "p",
                { class: "form-text" },
                ui.preparationRecoveryHelp,
            ),
            node(
                "div",
                { class: "inline-actions" },
                button("Refresh review", () => review(id, student, reviewed.layout.code, calculationProfile, assignments)),
                button("Back to request", () => record(id, student), "btn-link"),
            ),
        );
        const status = node("p", { role: "status", "aria-live": "polite" });
        const controls = window.createPrivateDecisionControls({
            node, task, root: body, status,
            deniedMessage: ui.privacyLabels.unavailable,
            onDenied: () => studentPrivacy.invalidate(body),
        });
        controls.protect(undefined, { navigation: true });
        function verified(document) {
            if (document?.id !== reviewed.operation_id || document.request_id !== id) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return document;
        }
        const prepare = controls.mount(body, {
            label: "Prepare transcript",
            revise: [...body.querySelectorAll("button, input, select")].filter(control => !control.disabled),
            beforeConfirm: () => active(body) && (command !== null || ready()),
            checkSaved: {
                label: ui.checkSavedPreparation,
                failed: ui.savedPreparationUnavailable,
                read: async () => verified(await request(
                    `/sis/transcript-requests/${id}/documents/${reviewed.operation_id}/`,
                )),
            },
            commit: async () => {
                command ??= {
                    operation_id: reviewed.operation_id,
                    revision: reviewed.revision,
                    release_reviewed: true,
                    release_confirmation: checklist.confirmation(),
                    review_token: reviewed.review_token,
                    layout_code: reviewed.layout.code,
                    ...held.reason() === null ? {} : { hold_release_reason: held.reason() },
                    ...calculationProfile === null ? {} : { calculation_profile_id: calculationProfile },
                    ...assignments.length ? { assignment_ids: [...assignments] } : {},
                };
                body.setAttribute("data-private-confirmation-pending", "");
                try {
                    return verified(await request(`/sis/transcript-requests/${id}/prepare/`, "POST", structuredClone(command)));
                } catch (error) {
                    if ([400, 401, 403, 404, 409, 410, 422].includes(error.status))
                        body.removeAttribute("data-private-confirmation-pending");
                    throw error;
                }
            },
            saved: async saved => {
                body.removeAttribute("data-private-confirmation-pending");
                if (!active(body)) return;
                await document(id, saved.id, student);
                await ui.refreshDirectory();
            },
        });
        update();
    }
    const preparedPath = (id, documentId) => `/sis/transcript-requests/${id}/documents/${documentId}/`;
    async function findPreparation(id, student) {
        const labels = ui.preparationReceiptLabels;
        const body = panel(labels.find, "OFFICIAL TRANSCRIPT");
        const source = await context(body, id, student);
        if (source === null || !active(body)) return;
        const finder = window.privateReceiptFinder({
            node, task, body, available: () => active(body),
            labels: { receipt_find: labels.find, receipt_reference: labels.reference, receipt_submit: labels.submit,
                receipt_reading: labels.loading, receipt_missing: labels.missing },
            read: async reference => {
                const saved = await request(preparedPath(id, reference));
                if (saved?.id !== reference || saved.request_id !== id) throw Object.assign(new Error(), { status: 403 });
                return saved;
            },
            denied: error => invalidContext(body, error.status),
            show: saved => task(() => document(id, saved.id, source.student_id, saved)),
        });
        finder.open = true;
        body.append(finder, button("Back to transcript request", () => record(id, student), "btn-link"));
        finder.querySelector('input').focus();
    }
    async function document(id, documentId, student, observed = null) {
        const body = panel("Prepared transcript", "OFFICIAL TRANSCRIPT", {
            record: { key: `transcript-document:${id}:${documentId}`, label: "Prepared transcript", run: () => document(id, documentId, student) },
        });
        const loading = node("p", { role: "status", class: "form-text" }, "Loading prepared transcript…");
        body.append(loading);
        const source = await context(body, id, student);
        if (source === null) return;
        const value = observed ?? await guarded(body, () => request(preparedPath(id, documentId)));
        if (!active(body)) return;
        if (value?.id !== documentId || value.request_id !== id) invalidContext(body);
        const current = await guarded(body, () => request(`/sis/transcript-requests/${id}/fulfillment/`));
        if (!active(body)) return;
        if (current?.request_id !== id) invalidContext(body);
        const latest = value.is_latest && current.document?.id === documentId;
        const identity = node("h3", { tabindex: "-1" }, value.snapshot.student.name);
        loading.remove();
        body.append(
            node("div", { class: "transcript-document-identity" },
                node("span", { class: "icon-soft", "aria-hidden": "true" }, node("i", { class: "bi bi-file-earmark-check" })),
                node("div", {}, identity,
                    node("p", { class: "form-text" }, `Institutional ID: ${value.snapshot.student.institutional_id}`)),
                badge(latest ? "Current document" : "Earlier document")),
            recordSummary([
                ["Prepared at", value.created_at],
                ["Document layout", value.snapshot.presentation.label],
                ["Document reference", value.id],
            ]),
        );
        if (value.academic_check === "unavailable")
            body.append(
                node(
                    "p",
                    { class: "alert alert-warning", role: "status" },
                    "Current identity, program or academic history could not be verified. The prepared document remains available. Ask the records office to review the current record before preparing or recording delivery.",
                ),
            );
        if (value.academic_changed)
            body.append(
                node(
                    "p",
                    { class: "alert alert-warning" },
                    gpaLabels.changed,
                ),
            );
        if (!latest)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "This historical document has been superseded by a later revision.",
                ),
            );
        const actions = node(
            "div",
            {
                class: "inline-actions",
                role: "group",
                "aria-label": "Transcript document tasks",
            },
            button("Download protected PDF", () => guarded(body, () =>
                requestFile(
                    `/sis/transcript-requests/${id}/documents/${documentId}/pdf/`,
                    {},
                    `transcript-${documentId}.pdf`,
                    { type: "application/pdf", maximum: 4 * 1024 * 1024 },
                )),
            ),
            node(
                "a",
                {
                    class: "btn btn-outline-primary",
                    href: `/sis/transcript-requests/${id}/documents/${documentId}/view/`,
                    target: "_blank",
                    rel: "noopener",
                    "aria-label": "Accessible view (opens in a new tab)",
                },
                "Accessible view",
            ),
        );
        if (
            current.status === "ready" &&
            latest &&
            value.academic_changed === false &&
            ["verified", "history_gaps"].includes(value.academic_check)
        )
            actions.append(
                button("Record delivery", () => delivery(id, documentId, current.version, source.student_id), "btn-primary"),
            );
        actions.append(button(ui.deliveryReceiptLabels.find, () => findDeliveryReceipt(id, documentId, source.student_id)));
        body.append(...[actions, academic(value.snapshot), releaseSummary("Preparation checks", value.preparation_release),
            holdSummary("Preparation hold check", value.preparation_holds),
            releaseSummary("Delivery checks", value.delivery_release),
            holdSummary("Delivery hold check", value.delivery_holds)].filter(item => item !== null));
        if (value.delivery)
            body.append(
                node(
                    "section",
                    {
                        class: "record-section",
                        "aria-label": "Recorded delivery evidence",
                    },
                    node("h3", {}, "Delivery evidence"),
                    node("p", {}, value.delivery.delivered_at),
                    node(
                        "p",
                        { class: "text-break", style: "white-space: pre-wrap" },
                        value.delivery.evidence,
                    ),
                ),
            );
        body.append(button("Back to transcript request", () => record(id, student), "btn-link"));
        if (observed) identity.focus();
    }
    const deliveryReceiptPath = (id, documentId, operation) =>
        `/sis/transcript-requests/${id}/documents/${documentId}/delivery-receipts/${operation}/`;
    function validDeliveryReceipt(result, id, documentId, operation) {
        return result?.request_id === id && result.document_id === documentId && result.operation_id === operation
            && result.status === "fulfilled" && typeof result.delivered_at === "string"
            && Number.isFinite(Date.parse(result.delivered_at));
    }
    async function findDeliveryReceipt(id, documentId, student) {
        const labels = ui.deliveryReceiptLabels;
        const body = panel(labels.find, "OFFICIAL TRANSCRIPT");
        if (await context(body, id, student) === null || !active(body)) return;
        const input = node("input", { id: "transcript-delivery-reference", class: "form-control",
            required: true, maxlength: 26, pattern: "[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}",
            autocomplete: "off", spellcheck: "false" });
        const submit = node("button", { type: "submit", class: "btn btn-primary" }, labels.find);
        const form = node("form", { class: "record-section" },
            node("label", { for: input.id, class: "form-label" }, labels.reference),
            input, node("div", { class: "mt-2" }, submit));
        const status = node("p", { role: "status", tabindex: "-1" });
        const result = node("div");
        form.addEventListener("submit", async event => {
            event.preventDefault();
            if (submit.disabled || !form.reportValidity()) return;
            const operation = input.value.toUpperCase();
            input.disabled = submit.disabled = true;
            status.textContent = "";
            result.replaceChildren();
            try {
                const saved = await request(deliveryReceiptPath(id, documentId, operation));
                if (!active(body) || !form.isConnected) return;
                if (!validDeliveryReceipt(saved, id, documentId, operation)) return invalidContext(body);
                status.textContent = labels.found;
                result.replaceChildren(recordSummary([
                    [labels.reference, operation],
                    [labels.document, documentId],
                    [labels.delivered_at, saved.delivered_at],
                ]));
            } catch (error) {
                if (!active(body) || !form.isConnected) return;
                if ([401, 403].includes(error.status)) {
                    body.replaceChildren(node("p", { role: "alert" }, ui.privacyLabels.unavailable));
                    studentPrivacy.invalidate(body);
                    return;
                }
                status.textContent = error.status === 404 ? labels.missing : labels.error;
            } finally {
                if (active(body) && form.isConnected) {
                    input.disabled = submit.disabled = false;
                    status.focus();
                }
            }
        });
        body.append(form, status, result, button(labels.back, () => document(id, documentId, student), "btn-link"));
        input.focus();
    }
    async function delivery(id, documentId, version, student, draft = {}) {
        const body = panel("Record transcript delivery", "DETAILS → REVIEW → CONFIRM");
        const source = await context(body, id, student);
        if (source === null) return;
        const mail = source.delivery === "mail";
        if (mail) body.append(node("section", { class: "record-section", "aria-label": "Mailing address" },
            node("h3", { class: "h6" }, "Mail to"), mailingAddress(source.mailing_address),
            node("p", { class: "form-text" }, "Print on official transcript paper, seal the envelope and mail it. "
                + "Then record when it was mailed.")));
        const policy = await guarded(body, () => request("/sis/transcript-policy/"));
        if (!active(body)) return;
        const held = holdRelease(draft.holds, "transcript-delivery", () => { submit.disabled = !complete(); });
        const checklist = releaseChecklist(policy, "delivery", () => { submit.disabled = !complete(); });
        const complete = () => checklist.complete() && held.ready();
        const fields = [
            ["delivered_at", mail ? "Date and time mailed" : "Actual delivery time", "datetime-local"],
            ["evidence", mail ? "Mailing reference (for example, postage receipt or tracking number)"
                : "Delivery evidence / institutional reference", "textarea"],
        ];
        const form = await buildForm(fields, draft, {
            layout: "transcript_delivery",
        });
        if (!active(body)) return;
        const submit = node("button", { type: "submit", class: "btn btn-primary" }, "Review delivery");
        form.elements.evidence.maxLength = 2000;
        submit.disabled = !complete();
        const refresh = button("Refresh checks", () => delivery(id, documentId, version, student, {
            delivered_at: form.elements.delivered_at.value, evidence: form.elements.evidence.value,
        }));
        if (held.input && draft.hold_release_reason) held.input.value = draft.hold_release_reason;
        submit.disabled = !complete();
        form.append(...held.section ? [held.section] : [], checklist.section,
            node("div", { class: "inline-actions", role: "group", "aria-label": "Delivery review actions" }, submit, refresh));
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity() || !complete()) return;
                const data = { ...formData(form, fields), version, release_confirmation: checklist.confirmation(),
                    ...held.reason() === null ? {} : { hold_release_reason: held.reason() } };
                const entered = {
                    delivered_at: form.elements.delivered_at.value,
                    evidence: form.elements.evidence.value,
                };
                const reviewed = await guarded(body, () => request(
                    `/sis/transcript-requests/${id}/documents/${documentId}/delivery-review/`,
                    "POST",
                    data,
                ));
                if (!active(body)) return;
                const selected = checklist.confirmation();
                if (form.elements.delivered_at.value !== entered.delivered_at
                    || form.elements.evidence.value !== entered.evidence
                    || JSON.stringify(selected) !== JSON.stringify(data.release_confirmation)) {
                    throw Object.assign(new Error(ui.deliveryReviewChanged), { status: 409 });
                }
                if (reviewed?.delivery?.request_id !== id || reviewed.delivery.document_id !== documentId
                    || reviewed.delivery.version !== data.version
                    || Date.parse(reviewed.delivery.delivered_at) !== Date.parse(data.delivered_at)
                    || reviewed.delivery.evidence !== data.evidence.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, "")
                    || reviewed.release_policy?.revision !== selected.revision
                    || reviewed.delivery.release_confirmation?.revision !== selected.revision
                    || JSON.stringify(reviewed.delivery.release_confirmation?.checks) !== JSON.stringify(selected.checks)
                    || (reviewed.delivery.hold_release ?? null) !== (data.hold_release_reason ?? null)
                    || !Array.isArray(reviewed.release_holds ?? []))
                    invalidContext(body);
                const holds = reviewed.release_holds ?? [];
                // A hold found now, or one that has ended, needs a fresh review before confirmation.
                if (holds.length > 0 !== (data.hold_release_reason !== undefined)) {
                    await delivery(id, documentId, version, student, { ...entered, holds,
                        hold_release_reason: data.hold_release_reason || "" });
                    return;
                }
                await deliveryPlan(id, documentId, student, { ...reviewed, release_holds: holds }, { ...entered, holds,
                    hold_release_reason: data.hold_release_reason || "" });
            }, submit).then(() => { submit.disabled = !complete(); },
                () => { submit.disabled = !complete(); });
        });
        body.append(
            node(
                "p",
                { class: "alert alert-info" },
                "Record evidence only after actual delivery through the institution's approved process. This screen does not send a document or email.",
            ),
            form,
            button("Back to document", () => document(id, documentId, student), "btn-link"),
        );
    }
    async function deliveryPlan(id, documentId, student, reviewed, draft) {
        const body = panel("Review transcript delivery", "DETAILS → REVIEW → CONFIRM");
        const source = await context(body, id, student);
        if (source === null) return;
        if (typeof reviewed.operation_id !== "string" || !/^[0-9A-HJKMNP-TV-Z]{26}$/.test(reviewed.operation_id)
            || typeof reviewed.review_token !== "string" || !reviewed.review_token
            || !Number.isFinite(Date.parse(reviewed.delivery.delivered_at))) invalidContext(body);
        const command = structuredClone({
            version: reviewed.delivery.version,
            delivered_at: reviewed.delivery.delivered_at,
            evidence: reviewed.delivery.evidence,
            release_confirmation: reviewed.delivery.release_confirmation,
            operation_id: reviewed.operation_id,
            review_token: reviewed.review_token,
            ...reviewed.delivery.hold_release ? { hold_release_reason: reviewed.delivery.hold_release } : {},
        });
        const status = node("p", { role: "status", "aria-live": "polite" });
        const revise = button("Change details", () => delivery(id, documentId, command.version, student, draft));
        const back = button("Back to document", () => document(id, documentId, student), "btn-link");
        const controls = window.createPrivateDecisionControls({
            node, task, root: body, status,
            deniedMessage: ui.privacyLabels.unavailable,
            onDenied: () => studentPrivacy.invalidate(body),
        });
        controls.protect(undefined, { navigation: true });
        function verified(result) {
            if (!validDeliveryReceipt(result, id, documentId, command.operation_id)
                || Date.parse(result.delivered_at) !== Date.parse(command.delivered_at)) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return result;
        }
        body.append(
            status,
            recordSummary([
                ["Document", documentId],
                ["Actual delivery time", reviewed.delivery.delivered_at],
                [ui.deliveryReceiptLabels.reference, command.operation_id],
            ]),
            node("section", { class: "record-section", "aria-label": "Reviewed delivery evidence" },
                node("h3", {}, "Delivery evidence"),
                node("p", { class: "text-break", style: "white-space: pre-wrap" }, reviewed.delivery.evidence)),
            node("section", { class: "record-section", "aria-label": "Reviewed delivery release checks" },
                node("h3", {}, "Confirmed release checks"),
                node("ul", {}, ...reviewed.release_policy.checks.filter((check) => check.stage === "delivery" || check.stage === "both")
                    .map((check) => node("li", {}, check.label)))),
            ...reviewed.release_holds.length ? [node("section", { class: "record-section", "aria-label": "Reviewed transcript holds" },
                node("h3", {}, "Released despite the hold"), holdList(reviewed.release_holds),
                node("p", { class: "text-break", style: "white-space: pre-wrap" }, reviewed.delivery.hold_release))] : [],
            node(
                "p",
                { class: "form-text" },
                ui.deliveryRecoveryHelp + " " + ui.deliveryReceiptLabels.help,
            ),
            node("div", { class: "inline-actions" }, revise, back),
        );
        controls.mount(body, {
            label: "Confirm delivery",
            revise: [revise, back],
            beforeConfirm: () => active(body),
            checkSaved: {
                label: ui.checkSavedDelivery,
                failed: ui.savedDeliveryUnavailable,
                read: async () => verified(await request(
                    deliveryReceiptPath(id, documentId, command.operation_id),
                )),
            },
            commit: async () => {
                body.setAttribute("data-private-confirmation-pending", "");
                try {
                    const result = await request(`/sis/transcript-requests/${id}/documents/${documentId}/deliver/`,
                        "POST", structuredClone(command));
                    if (!active(body)) return null;
                    return verified(result);
                } catch (error) {
                    if ([400, 401, 403, 404, 409, 410, 422].includes(error.status))
                        body.removeAttribute("data-private-confirmation-pending");
                    throw error;
                }
            },
            saved: async () => {
                body.removeAttribute("data-private-confirmation-pending");
                if (!active(body)) return;
                await document(id, documentId, student);
                await ui.refreshDirectory();
            },
        });
    }
    return { record, policy };
};
