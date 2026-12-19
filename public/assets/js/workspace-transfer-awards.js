/* Registrar corrections preserve the posted award and an encrypted history of every reviewed change. */
window.createWorkspaceTransferAwards = function (ui) {
    "use strict";
    const { node, request, task, table, recordSummary, actionMenu, buildForm, formData, openDrawer } = ui;
    let receivingSearchSerial = 0;
    const button = (label, callback, style = "btn-outline-primary") =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${style}`,
                onclick: (event) => task(callback, event.currentTarget),
            },
            label,
        );
    const grid = (headers, rows, caption) =>
        node(
            "div",
            {
                class: "table-responsive",
                role: "region",
                tabindex: "0",
                "aria-label": caption,
            },
            table(headers, rows, caption),
        );
    const state = (credit) => (credit.status === "V" ? "Voided" : "Awarded");
    const title = (action) =>
        ({ amend: "Correct credits or grade", void: "Void this award", reinstate: "Reinstate this award" })[
            action
        ];
    const endpoint = (student, award) => `/sis/students/${student}/transfer-awards/${award}/`;
    const recoveryLabels = ui.recoveryLabels;
    const active = content => ui.studentPrivacy.active(content);
    function invalidContext(body, status) {
        if (active(body)) {
            const message = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' },
                ui.privacyLabels.unavailable);
            body.removeAttribute('data-private-confirmation-pending');
            body.replaceChildren(message);
            message.focus();
            ui.studentPrivacy.invalidate(body);
        }
        throw Object.assign(new Error(ui.privacyLabels.unavailable), { status });
    }
    async function guarded(body, run) {
        if (!active(body)) return null;
        try {
            return await run();
        } catch (error) {
            if (!active(body)) return null;
            if ([401, 403, 404].includes(error.status)) invalidContext(body, error.status);
            throw error;
        }
    }
    function reviewForm(body, form) {
        let revision = 0;
        const changed = () => { revision++; };
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);
        return async run => {
            if (!active(body) || !form.isConnected || !form.reportValidity()) return null;
            const ticket = ++revision;
            const fields = [...form.querySelectorAll('input, select, textarea')].map(field => [field, field.disabled]);
            fields.forEach(([field]) => { field.disabled = true; });
            try {
                const result = await guarded(body, run);
                return active(body) && form.isConnected && revision === ticket ? result : null;
            } finally {
                if (active(body) && form.isConnected) fields.forEach(([field, disabled]) => { field.disabled = disabled; });
            }
        };
    }
    async function panel(student, award, title, eyebrow, options = {}) {
        const { observed = null, ...drawerOptions } = options;
        const body = openDrawer(title, eyebrow, { ...drawerOptions, pendingPrivacy: true });
        let value = observed;
        if (value === null) {
            try {
                value = await request(endpoint(student, award));
            } catch (error) {
                if (!active(body)) return null;
                invalidContext(body, error.status);
            }
        }
        if (!active(body)) return null;
        if (value?.id !== award || value.student_id !== student
            || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(student)) invalidContext(body);
        if (!ui.studentPrivacy.bind(body, student)) invalidContext(body);
        return { body, value };
    }
    const referenceId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const correctionPath = (student, award, operation) => endpoint(student, award) + `corrections/${operation}/`;
    function correctionReview(review, student, award, data) {
        return review.student_id === student && review.award_id === award
            && referenceId(review.operation_id)
            && typeof review.review_token === 'string' && review.review_token.length > 0
            && review.reason === data.reason.trim();
    }
    function correctionLookup(student, award, review, matches) {
        return {
            operation: review.operation_id, checkOnly: true,
            check: () => request(correctionPath(student, award, review.operation_id)),
            matches: row => row.student_id === student && row.award_id === award
                && Number.isFinite(Date.parse(row.recorded_at)) && matches(row),
        };
    }
    function confirmationControls(body, student, award, options) {
        const status = node('p', { role: 'status', 'aria-live': 'polite', tabindex: '-1' });
        const controls = node('div', { class: 'inline-actions' });
        let busy = false, uncertain = false, rejected = false, attempted = false, unavailable = false;
        const control = (label, run, style = 'btn-outline-primary') =>
            node('button', { type: 'button', class: `btn ${style}`, onclick: run }, label);
        const message = key => {
            status.textContent = recoveryLabels[key];
            if (active(body)) status.focus();
        };
        const denied = () => {
            status.className = 'alert alert-danger';
            body.removeAttribute('data-private-confirmation-pending');
            body.replaceChildren(status);
            message('denied');
            ui.studentPrivacy.invalidate(body);
        };
        const privateFailure = error => [401, 403, 404].includes(error.status);
        const update = () => {
            submit.disabled = busy || rejected;
            revise.disabled = busy || uncertain || unavailable;
            currentAward.disabled = busy || uncertain;
            if (check) check.disabled = busy || !attempted || rejected;
        };
        const finish = async (receipt, lookup = false) => {
            if (!active(body)) return;
            if (!receipt || receipt.operation_id !== options.operation
                || (receipt.award_id !== undefined && receipt.award_id !== award)
                || (options.matches && (lookup || !options.checkOnly) && !options.matches(receipt))) {
                denied();
                return;
            }
            let current;
            try { current = await request(endpoint(student, award)); }
            catch (error) {
                if (!privateFailure(error)) error.status = 503;
                throw error;
            }
            if (!active(body)) return;
            if (current.id !== award || current.student_id !== student || current.source_kind === 'same_institution') {
                denied();
                return;
            }
            body.removeAttribute('data-private-confirmation-pending');
            await task(() => options.saved(receipt, current));
        };
        const revise = control(options.reviseLabel, async () => {
            if (busy || uncertain || unavailable || !active(body)) return;
            busy = true;
            update();
            message('loading');
            try {
                const current = await request(endpoint(student, award));
                if (!active(body)) return;
                if (current.id !== award || current.student_id !== student || current.source_kind === 'same_institution') {
                    denied();
                    return;
                }
                const available = options.available ? options.available(current) : ['A', 'N'].includes(current.credit.status);
                if (!available) {
                    rejected = true;
                    unavailable = true;
                    message('state_changed');
                    return;
                }
                await task(() => options.revise(current));
            } catch (error) {
                if (!active(body)) return;
                if (privateFailure(error)) denied();
                else message('refresh_failed');
            } finally {
                busy = false;
                if (active(body)) update();
            }
        });
        const submit = control(options.confirmLabel, async () => {
            if (busy || rejected || !active(body)) return;
            busy = true;
            attempted = true;
            update();
            status.textContent = recoveryLabels.saving;
            body.setAttribute('data-private-confirmation-pending', '');
            try {
                const receipt = await options.commit();
                await finish(receipt);
            } catch (error) {
                if (!active(body)) return;
                if (privateFailure(error)) {
                    denied();
                } else if ([400, 409, 410, 422].includes(error.status)) {
                    rejected = true;
                    uncertain = false;
                    body.removeAttribute('data-private-confirmation-pending');
                    message('changed');
                } else {
                    uncertain = true;
                    submit.textContent = recoveryLabels.retry;
                    message('uncertain');
                }
            } finally {
                busy = false;
                if (active(body)) update();
            }
        }, 'btn-primary');
        const check = options.check ? control(recoveryLabels.check, async () => {
            if (busy || !attempted || rejected || !active(body)) return;
            busy = true;
            update();
            let received = false;
            body.setAttribute('data-private-confirmation-pending', '');
            try {
                const receipt = await options.check();
                received = true;
                await finish(receipt, true);
            } catch (error) {
                if (!active(body)) return;
                if ([401, 403].includes(error.status) || (received && error.status === 404)) denied();
                else {
                    uncertain = true;
                    submit.textContent = recoveryLabels.retry;
                    message('read_failed');
                }
            } finally {
                busy = false;
                if (active(body)) update();
            }
        }) : null;
        const currentAward = control(recoveryLabels.current, () => {
            if (!busy && !uncertain && active(body)) task(() => record(student, award));
        });
        controls.append(submit, revise, ...check ? [check] : [], currentAward);
        if (options.operation) body.append(node('p', { class: 'form-text' },
            recoveryLabels.reference, ': ', node('code', {}, options.operation)));
        body.append(status, controls);
        update();
    }
    function identity(record) {
        return node(
            "div",
            { class: "record-section" },
            node("h3", {}, `${record.given_name} ${record.family_name}`),
            recordSummary([
                ["Institutional ID", record.institutional_id],
                ["Institutional course", `${record.credit.course_code} · ${record.credit.course_title}`],
                ["Sending institution", record.institution_name],
                ["External course", record.external_code],
            ]),
            node(
                "p",
                { class: "form-text" },
                `Completed ${record.completed_on} · Posting term ${record.term_code}`,
            ),
            node(
                "p",
                { class: "form-text" },
                record.course_version_id
                    ? "Accepted course publication: retained with this award."
                    : "Accepted course publication: unknown; no definition has been inferred from today's catalog.",
            ),
            node(
                "p",
                { class: "form-text" },
                `Sending institution's period start: ${record.academic_on || "Unknown"}`,
            ),
        );
    }
    function comparison(before, after, historical = false) {
        return grid(
            historical ? ["Academic record", recoveryLabels.before_decision, recoveryLabels.after_decision]
                : ["Academic record", "Current", "After confirmation"],
            [
                ["Status", state(before), state(after)],
                ["Attempted credits", before.attempted_milli / 1000, after.attempted_milli / 1000],
                ["Earned credits", before.completed_milli / 1000, after.completed_milli / 1000],
                [
                    "Grade",
                    before.status === "V" ? "Voided" : before.grade_code || "—",
                    after.status === "V" ? "Voided" : after.grade_code || "—",
                ],
                ["Quality points", before.grade_points_milli / 1000, after.grade_points_milli / 1000],
                ["Counts toward GPA", before.counts_gpa ? "Yes" : "No", after.counts_gpa ? "Yes" : "No"],
            ],
            "Transfer correction comparison",
        );
    }
    const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
        && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().startsWith(value);
    function originalFacts(row) {
        const l = recoveryLabels;
        switch (row.action) {
            case 'void':
                return row.credits_milli === null && row.grade_code === null ? [] : null;
            case 'amend':
            case 'reinstate':
                if (!Number.isSafeInteger(row.credits_milli) || row.credits_milli <= 0 || typeof row.grade_code !== 'string') return null;
                return [[l.credits, row.credits_milli / 1000], [l.grade, row.grade_code]];
            case 'course_replaced':
            case 'course_accepted':
                if (!referenceId(row.course_id) || !referenceId(row.course_version_id)
                    || typeof row.course_code !== 'string' || typeof row.course_title !== 'string') return null;
                return [[l.publication, row.course_code + ' · ' + row.course_title + ' · ' + row.course_version_id]];
            case 'dates_recorded':
            case 'posting_term_changed': {
                const moved = row.action === 'posting_term_changed';
                if (!date(row.completed_on) || (row.academic_on !== null
                    && (!date(row.academic_on) || row.academic_on > row.completed_on))
                    || (moved && (!referenceId(row.term_id) || typeof row.term_code !== 'string'))) return null;
                return [[l.start, row.academic_on ?? l.unknown], [l.completed, row.completed_on],
                    ...(moved ? [[l.term, row.term_code]] : [])];
            }
            default: return null;
        }
    }
    function currentCorrectionFacts(value, action) {
        const l = recoveryLabels;
        switch (action) {
            case 'void':
            case 'amend':
            case 'reinstate': {
                const { completed_milli: credits, status } = value.credit;
                if (!Number.isSafeInteger(credits) || credits < 0 || !['A', 'N', 'V'].includes(status)
                    || (status === 'V' && credits !== 0)
                    || (value.grade_code !== null && typeof value.grade_code !== 'string')) return null;
                return [[l.award_status, status === 'V' ? l.void : l.current_awarded],
                    [l.credits, credits / 1000], ...(status === 'V' ? [] : [[l.grade, value.grade_code ?? l.unknown]])];
            }
            case 'course_replaced':
            case 'course_accepted':
                if (!referenceId(value.course_version_id) || typeof value.credit.course_code !== 'string'
                    || typeof value.credit.course_title !== 'string') return null;
                return [[l.publication, value.credit.course_code + ' · ' + value.credit.course_title + ' · ' + value.course_version_id]];
            case 'dates_recorded':
            case 'posting_term_changed':
                if (!date(value.completed_on) || (value.academic_on !== null
                    && (!date(value.academic_on) || value.academic_on > value.completed_on))
                    || typeof value.term_code !== 'string') return null;
                return [[l.start, value.academic_on ?? l.unknown], [l.completed, value.completed_on], [l.term, value.term_code]];
            default:
                return null;
        }
    }
    function compareCorrection(body, student, award, credit, action) {
        const l = recoveryLabels;
        const comparison = node('section', { class: 'record-section mt-3', 'aria-label': l.compare_title });
        comparison.hidden = true;
        const compare = button(l.compare, async () => {
            const selected = () => active(body) && comparison.isConnected && comparison.closest('details')?.open;
            if (!selected()) return;
            comparison.hidden = false;
            comparison.replaceChildren(node('p', { role: 'status' }, l.loading));
            let current;
            try {
                current = await request(endpoint(student, award));
            } catch (error) {
                if (!selected()) return;
                if ([401, 403, 404].includes(error.status)) return invalidContext(body, error.status);
                comparison.replaceChildren(node('p', { role: 'alert' }, l.compare_failed));
                return;
            }
            if (!selected()) return;
            const facts = current?.id === award && current.student_id === student && current.credit?.id === credit
                && current.source_kind !== 'same_institution' && currentCorrectionFacts(current, action);
            if (!facts) return invalidContext(body, 403);
            const heading = node('h4', { class: 'h6', tabindex: '-1' }, l.compare_title);
            comparison.replaceChildren(heading, recordSummary(facts));
            heading.focus();
        });
        return node('div', {}, compare, comparison);
    }
    function correctionFinder(body, student, award, credit) {
        const l = recoveryLabels;
        body.append(window.privateReceiptFinder({
            node, task, body, available: () => active(body),
            labels: { receipt_find: l.find, receipt_reference: l.reference, receipt_submit: l.check,
                receipt_reading: l.loading, receipt_missing: l.missing },
            read: async operation => {
                const row = await request(correctionPath(student, award, operation));
                const facts = row && originalFacts(row);
                if (!facts || row.student_id !== student || row.award_id !== award || row.operation_id !== operation
                    || !Number.isFinite(Date.parse(row.recorded_at))) throw Object.assign(new Error(), { status: 403 });
                return { row, facts };
            },
            denied: error => invalidContext(body, error.status),
            render: ({ row, facts }) => [node('h3', {}, l.original), node('p', {}, l[row.action]),
                recordSummary([[l.reference, row.operation_id], [l.recorded, new Date(row.recorded_at).toLocaleString()], ...facts]),
                node('p', {}, l.prior_help), compareCorrection(body, student, award, credit, row.action)],
        }));
    }
    async function record(student, award, observed = null) {
        const context = await panel(student, award, "Posted transfer credit", "REGISTRAR REVIEW", {
            observed,
            record: { key: `transfer-award:${student}:${award}`, label: "Posted transfer credit", run: () => record(student, award) },
        });
        if (!context) return;
        const { body, value } = context;
        if (value.source_kind === 'same_institution') {
            return ui.internalTransfers().detail(student, value.receiving_assignment_id, award, () => ui.openStudent(student));
        }
        const actions = node("div", {
            class: "inline-actions",
            role: "group",
            "aria-label": "Transfer award tasks",
        });
        body.replaceChildren(
            button("Back to equivalency", () => ui.back(value.equivalency_id), "btn-link mb-3"),
            identity(value),
            node(
                "section",
                { class: "record-section", "aria-label": "Current transfer award" },
                node("h3", {}, "Current award"),
                recordSummary([
                    ["Earned credits", value.credit.completed_milli / 1000],
                    ["Grade", value.credit.status === "V" ? "Voided" : value.grade_code || "—"],
                    ["Status", state(value.credit)],
                ]),
            ),
            actions,
            node(
                "p",
                { class: "form-text" },
                "Correct this student’s awarded credits or grade with a reviewed reason. Catalog equivalencies and other students’ awards keep their values.",
            ),
        );
        body.append(
            node(
                "p",
                { class: "alert alert-info" },
                value.earlier_history_unknown
                    ? "Earlier award decisions are unknown. Existing facts are preserved as an observation when a correction is confirmed; earlier saved receipts remain available."
                    : "Source details and grading policy are retained with the award’s recorded history.",
            ),
        );
        correctionFinder(body, student, award, value.credit.id);
        const action = value.credit.status === "V" ? "reinstate" : "amend";
        actions.append(button(title(action), () => edit(student, award, value, action), "btn-primary"));
        actions.append(
            ...(value.credit.status !== "V"
                ? [button("Academic details", () => editDetails(student, award, value))]
                : []),
            ...(value.credit.status !== "V"
                ? [button("Review accepted course", () => editCourse(student, award, value))]
                : []),
        );
        const more = [
            button("Correction history", () => history(student, award)),
            button("Course definition history", () => courseHistory(student, award)),
            button("Academic history", () => periodHistory(student, award)),
        ];
        if (value.credit.status !== "V")
            more.push(
                button("Void this award", () => edit(student, award, value, "void"), "btn-outline-danger"),
            );
        if (ui.historyChecks && ["sis:history:verify", "sis:audit:read", "sis:student:read"].every(ui.can)) {
            more.push(
                button(ui.historyCheckLabels.check_credit, () =>
                    ui.historyChecks().open("credit", value.credit.id, () => record(student, award), { studentId: student }),
                ),
            );
        }
        actions.append(actionMenu("More", more, { context: "More transfer award actions" }));
    }
    async function editCourse(student, award, value, target = null, draft = null, observed = null) {
        const context = await panel(student, award, "Accepted course definition", "REASONED TRANSFER REVIEW", { observed });
        if (!context) return;
        const { body } = context;
        value = context.value;
        const base = endpoint(student, award) + "accepted-course/";
        const selected = target || {
            id: value.credit.course_id,
            code: value.credit.course_code,
            title: value.credit.course_title,
        };
        let form = null,
            fields = [];
        const draftValues = () =>
            form
                ? {
                      ...formData(form, fields),
                      _publication_label:
                          form.elements.course_version_id.selectedOptions?.[0]?.textContent ||
                          "Selected publication",
                  }
                : draft;

        const label = (item) =>
            `Version ${item.version} · ${item.code} · ${item.transcript_title} · ${item.credits_milli / 1000} catalog credits`;
        body.append(
            identity(value),
            node(
                "p",
                {},
                "Select the receiving course and publication supported by your evaluation. Its course identity, code and transcript title will apply to this award. Credits, grade, pursuit, sending institution, source dates and posting term stay unchanged. The original equivalency and earlier decisions remain preserved.",
            ),
            button("Back to award", () => record(student, award)),
        );
        body.append(
            node("p", { class: "fw-semibold" }, `Receiving course: ${selected.code} · ${selected.title}`),
        );
        const searchId = `receiving-course-search-${++receivingSearchSerial}`;
        const search = node("input", {
            type: "search",
            id: searchId,
            class: "form-control",
            maxlength: 80,
            required: true,
            placeholder: "Course code or title",
        });
        const results = node("div", { class: "d-grid gap-2 mt-3" });
        const searchStatus = node(
            "p",
            { role: "status", class: "form-text" },
            "Search for a course before choosing a publication.",
        );
        let searchRequest = 0,
            after = null;
        const moreResults = button("More courses", () => findCourses(after), "btn-outline-secondary btn-sm");
        moreResults.hidden = true;
        async function findCourses(continuation = null) {
            const query = search.value.trim(),
                sequence = ++searchRequest;
            if (!continuation) results.replaceChildren();
            moreResults.hidden = true;
            searchStatus.textContent = "Searching courses…";
            const found = await guarded(body, () => request(base + "search/", "POST", { search: query, after: continuation }));
            if (!active(body) || sequence !== searchRequest || search.value.trim() !== query) return;
            found.items.forEach((item) =>
                results.append(
                    button(
                        `${item.code} · ${item.title}`,
                        () =>
                            editCourse(student, award, value, item, {
                                ...(draftValues() || {}),
                                course_version_id: "",
                            }),
                        "btn-outline-primary text-start",
                    ),
                ),
            );
            after = found.next_after;
            moreResults.hidden = !after;
            searchStatus.textContent = found.search_required
                ? "Enter a course code or title."
                : found.items.length
                  ? "Choose a course, then select its published definition."
                  : "No matching courses found.";
        }
        const searchForm = node(
            "form",
            { role: "search", "aria-label": "Receiving courses", class: "mt-3" },
            node("label", { for: searchId, class: "form-label" }, "Find receiving course"),
            search,
        );
        const find = node(
            "button",
            { type: "submit", class: "btn btn-outline-primary mt-2" },
            "Find courses",
        );
        searchForm.append(find, searchStatus, results, moreResults);
        searchForm.addEventListener("submit", (event) => {
            event.preventDefault();
            if (searchForm.reportValidity()) task(() => findCourses(), find);
        });
        body.append(
            node("details", { class: "mb-4" }, node("summary", {}, "Choose another course"), searchForm),
        );
        const choices = await guarded(body, () => request(base + "choices/", "POST", { course_id: selected.id }));
        if (!active(body)) return;
        if (!choices.items.length) {
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "Catalog staff must publish the receiving course before reviewing its acceptance. Choose another course or return to the award.",
                ),
            );
            return;
        }
        if (!value.course_version_id)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "The earlier accepted publication is unknown. This records a new reviewed acceptance; it does not reconstruct an earlier decision.",
                ),
            );
        fields = [
            [
                "course_version_id",
                "Accepted course publication",
                "choice",
                choices.items.map((item) => ({ value: item.version_id, label: label(item) })),
            ],
            ["effective_on", "Effective date", "date"],
            ["reason", "Reason and acceptance evidence", "textarea"],
        ];
        form = await buildForm(
            fields,
            { effective_on: value.effective_on_default, ...(draft || {}) },
            { layout: "transfer_course" },
        );
        if (!active(body)) return;
        if (
            draft?.course_version_id &&
            ![...form.elements.course_version_id.options].some(
                (option) => option.value === draft.course_version_id,
            )
        ) {
            form.elements.course_version_id.append(
                node(
                    "option",
                    { value: draft.course_version_id },
                    draft._publication_label || "Previously selected publication",
                ),
            );
            form.elements.course_version_id.value = draft.course_version_id;
        }
        body.append(
            button(
                "Refresh award",
                async () => {
                    const fresh = await guarded(body, () => request(endpoint(student, award)));
                    if (active(body)) await editCourse(student, award, fresh, selected, draftValues());
                },
                "btn-outline-secondary btn-sm",
            ),
        );
        form.elements.effective_on.min = value.completed_on;
        form.elements.effective_on.max = value.effective_on_default;
        form.elements.reason.maxLength = 1000;
        let cursor = choices.next_cursor;
        const status = node(
            "p",
            { role: "status", class: "form-text" },
            `${choices.items.length} publications loaded.`,
        );
        form.elements.course_version_id.parentElement.append(status);
        if (cursor) {
            const more = button("More course choices", async () => {
                const next = await guarded(body, () => request(base + "choices/", "POST", { cursor, course_id: selected.id }));
                if (!form.isConnected || !active(body)) return;
                next.items.forEach((item) =>
                    form.elements.course_version_id.append(
                        node("option", { value: item.version_id }, label(item)),
                    ),
                );
                cursor = next.next_cursor;
                status.textContent = `${form.elements.course_version_id.options.length - 1} publications loaded.`;
                if (!cursor) {
                    more.remove();
                    form.elements.course_version_id.focus();
                }
            });
            form.elements.course_version_id.parentElement.append(more);
        }
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review accepted definition",
        );
        form.append(submit);
        body.append(form);
        const prepareReview = reviewForm(body, form);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!active(body) || !form.reportValidity()) return;
                const data = formData(form, fields);
                const review = await prepareReview(() => request(base + "review/", "POST", {
                    ...data,
                    course_id: selected.id,
                    version: value.credit.version,
                }));
                if (!review || !form.isConnected || !active(body)) return;
                if (!correctionReview(review, student, award, data) || review.course_id !== selected.id
                    || review.course_version_id !== data.course_version_id || review.effective_on !== data.effective_on
                    || review.before?.course_code !== value.credit.course_code
                    || review.replacement !== (selected.id !== value.credit.course_id)
                    || typeof review.after?.course_code !== 'string' || typeof review.after.course_title !== 'string')
                    return invalidContext(body);
                const context = await panel(student, award, "Confirm accepted course", "PRESERVE ORIGINAL ACCEPTANCE");
                if (!context) return;
                const confirm = context.body;
                confirm.append(
                    grid(
                        ["Record", "Current", "After confirmation"],
                        [
                            ["Course code", review.before.course_code, review.after.course_code],
                            ["Transcript title", review.before.course_title, review.after.course_title],
                            [
                                "Publication",
                                review.previous_course_version_id ? "Retained" : "Unknown",
                                "Explicitly selected",
                            ],
                            [
                                "Awarded credits",
                                value.credit.completed_milli / 1000,
                                value.credit.completed_milli / 1000,
                            ],
                            ["Grade", value.grade_code || "—", value.grade_code || "—"],
                        ],
                        "Accepted course comparison",
                    ),
                    ...review.replacement
                        ? [node(
                              "p",
                              { class: "alert alert-warning" },
                              "This replaces the receiving course for this award only. It does not create a reusable equivalency or re-award catalog credits. Course matching and repeat-course calculations may change.",
                          )]
                        : [],
                    node("p", {}, `Effective ${review.effective_on}`),
                    node("p", {}, review.reason),
                    node(
                        "p",
                        {},
                        "This can change course-group matching and the current transcript labels. Existing issued documents and earlier decisions remain preserved; a prepared transcript may need a fresh review.",
                    ),
                    node(
                        "p",
                        { class: "text-muted small" },
                        "This review expires after 20 minutes. Interrupted confirmations retry the same review.",
                    ),
                );
                const draft = draftValues();
                confirmationControls(confirm, student, award, {
                    ...correctionLookup(student, award, review, row =>
                        row.action === (review.replacement ? 'course_replaced' : 'course_accepted')
                        && row.course_id === review.course_id && row.course_version_id === review.course_version_id
                        && row.course_code === review.after.course_code && row.course_title === review.after.course_title),
                    confirmLabel: 'Confirm course acceptance', reviseLabel: 'Revise accepted course',
                    revise: current => editCourse(student, award, current, selected, draft, current),
                    commit: () => request(base + 'commit/', 'POST', { review_token: review.review_token }),
                    saved: (receipt, current) => record(student, award, current),
                });
            }, submit);
        });
    }
    function validRevision(item, award, credit) {
        return item?.award_id === award && item.credit_id === credit && referenceId(item.operation_id)
            && referenceId(item.actor_id) && ['amend', 'void', 'reinstate'].includes(item.action)
            && Number.isSafeInteger(item.version) && item.version > 0 && typeof item.reason === 'string'
            && [item.before, item.after].every(row => row && row.id === credit && row.source_id === award
                && ['A', 'V'].includes(row.status) && [row.attempted_milli, row.completed_milli, row.grade_points_milli]
                    .every(amount => Number.isSafeInteger(amount) && amount >= 0));
    }
    async function historyPage(context, student, award, path, position, stack, open) {
        const { body, value } = context;
        const corrections = path === 'history/';
        const key = corrections ? 'after' : 'cursor';
        let page;
        try {
            page = await guarded(body, () => request(endpoint(student, award) + path, 'POST', { [key]: position }));
        } catch (error) {
            if (!active(body)) return null;
            if ([401, 403, 404].includes(error.status)) throw error;
            const status = node('p', { role: 'alert', tabindex: '-1' }, recoveryLabels.history_failed);
            body.append(status, button(recoveryLabels.retry_history, () => open(student, award, position, stack)),
                button("Back to award", () => record(student, award)));
            status.focus();
            return null;
        }
        if (!active(body)) return null;
        const next = page?.['next_' + key];
        if (page?.student_id !== student || page.award_id !== award || page[key] !== position
            || !Array.isArray(page.items) || page.items.length > (corrections ? 50 : 20)
            || (next !== null && (next === position || stack.includes(next)
                || (corrections ? !referenceId(next) || page.items.at(-1)?.operation_id !== next
                    : typeof next !== 'string' || !next.trim() || next.length > 16384)))) invalidContext(body);
        if (corrections) {
            if (page.items.some((row, index) => !validRevision(row, award, value.credit.id)
                || row.operation_id === position || (index && row.version >= page.items[index - 1].version))
                || new Set(page.items.map(row => row.operation_id)).size !== page.items.length) invalidContext(body);
        } else {
            const actions = ['award', 'observed_existing', 'course_accepted', 'course_replaced'];
            if (path === 'source-period/history/') actions.push('period_recorded', 'dates_recorded',
                'posting_term_changed', 'amend', 'void', 'reinstate');
            if (typeof page.earlier_history_unknown !== 'boolean'
                || page.items.some(row => !actions.includes(row?.action) || !Number.isFinite(Date.parse(row.recorded_at))
                    || (path === 'accepted-course/history/' && (typeof row.course_code !== 'string'
                        || typeof row.course_title !== 'string')))) invalidContext(body);
        }
        return page;
    }
    async function courseHistory(student, award, cursor = null, stack = []) {
        const context = await panel(student, award, "Accepted course history", "RETAINED TRANSFER DECISIONS");
        if (!context) return;
        const { body } = context;
        const data = await historyPage(context, student, award, 'accepted-course/history/', cursor, stack, courseHistory);
        if (!data || !active(body)) return;
        body.append(button("Back to award", () => record(student, award)));
        if (data.earlier_history_unknown)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "Earlier acceptance decisions remain unknown. Observed facts and later reviewed acceptances are recorded separately.",
                ),
            );
        body.append(
            data.items.length
                ? grid(
                      ["Decision", "Accepted course", "Publication", "Effective", "Recorded"],
                      data.items.map((item) => [
                          {
                              award: "Original award",
                              observed_existing: "Earlier facts observed",
                              course_accepted: "Course acceptance reviewed",
                              course_replaced: "Receiving course replaced",
                          }[item.action],
                          item.action === "course_replaced"
                              ? `${item.previous_course_code} · ${item.previous_course_title} → ${item.course_code} · ${item.course_title}`
                              : `${item.course_code} · ${item.course_title}`,
                          item.course_version_id ? "Retained" : "Unknown",
                          item.effective_at || "Unknown",
                          item.recorded_at,
                      ]),
                      "Accepted course decisions",
                  )
                : node("p", {}, "No course acceptance decisions on this page."),
        );
        const actions = node("div", { class: "inline-actions" });
        if (stack.length)
            actions.append(
                button("Previous course history page", () =>
                    courseHistory(student, award, stack.at(-1), stack.slice(0, -1)),
                ),
            );
        if (data.next_cursor)
            actions.append(
                button("Next course history page", () =>
                    courseHistory(student, award, data.next_cursor, [...stack, cursor]),
                ),
            );
        body.append(actions);
    }
    async function editDetails(student, award, value, draft = null, observed = null) {
        const context = await panel(student, award, "Transfer academic details", "REVIEWED SENDING-INSTITUTION FACT", { observed });
        if (!context) return;
        const { body } = context;
        value = context.value;
        body.append(
            identity(value),
            node(
                "p",
                {},
                "Record the sending institution's actual course completion and optional period start. The period must not start after completion. A blank start explicitly marks it unknown. Choose the receiving institution's posting term independently from these source dates.",
            ),
            button("Back to award", () => record(student, award)),
        );
        const fields = [
            ["term_id", "Posting term", "lookup", "terms"],
            ["completed_on", "External completion date", "date"],
            ["academic_on", "Source period start", "date", "", false],
            ["effective_on", "Effective date", "date"],
            ["reason", "Reason and source evidence", "textarea"],
        ];
        const form = await buildForm(
            fields,
            {
                term_id: value.term_id,
                academic_on: value.academic_on || "",
                completed_on: value.completed_on,
                effective_on: value.effective_on_default,
                ...(draft || {}),
            },
            { layout: "transfer_details" },
        );
        if (!active(body)) return;
        form.elements.completed_on.max = value.effective_on_default;
        form.elements.effective_on.max = value.effective_on_default;
        const bounds = () => {
            form.elements.academic_on.max = form.elements.completed_on.value || value.effective_on_default;
            form.elements.effective_on.min = form.elements.completed_on.value || "";
        };
        form.elements.completed_on.addEventListener("input", bounds);
        bounds();
        body.append(
            button(
                "Refresh details",
                async () => {
                    const fresh = await guarded(body, () => request(endpoint(student, award)));
                    if (!form.isConnected || !active(body)) return;
                    await editDetails(student, award, fresh, formData(form, fields));
                },
                "btn-outline-secondary btn-sm",
            ),
        );
        form.elements.reason.maxLength = 1000;
        const submit = node("button", { type: "submit", class: "btn btn-primary" }, "Review details");
        form.append(submit);
        body.append(form);
        const prepareReview = reviewForm(body, form);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!active(body) || !form.reportValidity()) return;
                const data = formData(form, fields);
                const base = endpoint(student, award) + "source-period/";
                const review = await prepareReview(() => request(base + "review/", "POST", {
                    term_id: data.term_id,
                    academic_on: data.academic_on || null,
                    completed_on: data.completed_on,
                    effective_on: data.effective_on,
                    reason: data.reason,
                    version: value.credit.version,
                }));
                if (!review || !form.isConnected || !active(body)) return;
                if (!correctionReview(review, student, award, data) || review.term_id !== data.term_id
                    || review.previous_term_id !== value.term_id || review.academic_on !== (data.academic_on || null)
                    || review.completed_on !== data.completed_on || review.effective_at?.slice(0, 10) !== data.effective_on)
                    return invalidContext(body);
                const moved = review.previous_term_id !== review.term_id;
                const context = await panel(student, award, "Confirm academic details", "PRESERVE EARLIER SOURCE EVIDENCE");
                if (!context) return;
                const confirm = context.body;
                confirm.append(
                    node(
                        "p",
                        {},
                        `Period start: ${review.previous_academic_on || "Unknown"} → ${review.academic_on || "Unknown"}`,
                    ),
                    node("p", {}, `Posting term: ${review.previous_term_code} → ${review.term_code}`),
                    node("p", {}, `Completion: ${review.previous_completed_on} → ${review.completed_on}`),
                    node("p", {}, `Effective: ${review.effective_at}`),
                    node("p", {}, review.reason),
                    ...review.earlier_history_unknown
                        ? [node(
                              "p",
                              { class: "alert alert-info" },
                              "Existing facts will be observed now. Earlier decision times and authors remain unknown.",
                          )]
                        : [],
                    node(
                        "p",
                        {},
                        "Credits, grade, course, pursuit and charges stay unchanged. Corrected dates can change repeat-course ordering and require fresh transcript preparation. Check institutional award policy when changing completion.",
                    ),
                    node(
                        "p",
                        { class: "text-muted small" },
                        "This review expires after 20 minutes. An interrupted confirmation retries the same review.",
                    ),
                );
                confirmationControls(confirm, student, award, {
                    ...correctionLookup(student, award, review, row =>
                        row.action === (moved ? 'posting_term_changed' : 'dates_recorded')
                        && row.academic_on === review.academic_on && row.completed_on === review.completed_on
                        && row.term_id === (moved ? review.term_id : null)
                        && row.term_code === (moved ? review.term_code : null)),
                    confirmLabel: 'Confirm details', reviseLabel: 'Revise details',
                    revise: current => editDetails(student, award, current, data, current),
                    commit: () => request(base + 'commit/', 'POST', { review_token: review.review_token }),
                    saved: (receipt, current) => record(student, award, current),
                });
            }, submit);
        });
    }
    async function periodHistory(student, award, cursor = null, stack = []) {
        const context = await panel(student, award, "Academic history", "PRIVATE TRANSFER CHRONOLOGY");
        if (!context) return;
        const { body } = context;
        const data = await historyPage(context, student, award, 'source-period/history/', cursor, stack, periodHistory);
        if (!data || !active(body)) return;
        body.append(
            button("Back to award", () => record(student, award)),
            node(
                "p",
                {},
                "Award and credit decisions are included for context. Date decisions retain earlier source dates. Protected reasons and actors are omitted.",
            ),
        );
        if (data.earlier_history_unknown)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "Earlier source history is unknown. No period start has been reconstructed from today's calendar.",
                ),
            );
        body.append(
            data.items.length
                ? grid(
                      ["Decision", "Posting term", "Period start", "Completion", "Effective", "Recorded"],
                      data.items.map((item) => [
                          {
                              course_accepted: "Accepted course reviewed",
                              course_replaced: "Receiving course replaced",
                              period_recorded: "Source period recorded",
                              dates_recorded: "Academic dates recorded",
                              posting_term_changed: "Posting term corrected",
                              award: "Award established",
                              observed_existing: "Earlier facts observed",
                              amend: "Award corrected",
                              void: "Award voided",
                              reinstate: "Award reinstated",
                          }[item.action],
                          item.action === "posting_term_changed"
                              ? `${item.previous_term_code} → ${item.term_code}`
                              : "No term change",
                          ["period_recorded", "dates_recorded", "posting_term_changed"].includes(item.action)
                              ? `${item.previous_academic_on || "Unknown"} → ${item.academic_on || "Unknown"}`
                              : "No period change",
                          ["dates_recorded", "posting_term_changed"].includes(item.action)
                              ? `${item.previous_completed_on} → ${item.completed_on}`
                              : "No completion change",
                          item.effective_at || "Unknown",
                          item.recorded_at,
                      ]),
                      "Transfer academic decisions",
                  )
                : node("p", {}, "No recorded source decisions on this page."),
        );
        const actions = node("div", { class: "inline-actions" });
        if (stack.length)
            actions.append(
                button("Previous source history page", () =>
                    periodHistory(student, award, stack.at(-1), stack.slice(0, -1)),
                ),
            );
        if (data.next_cursor)
            actions.append(
                button("Next source history page", () =>
                    periodHistory(student, award, data.next_cursor, [...stack, cursor]),
                ),
            );
        body.append(actions);
    }
    async function edit(student, award, value, action, preset = null, observed = null) {
        const context = await panel(student, award, title(action), "REVIEW → CONFIRM → SAVED RECEIPT", { observed });
        if (!context) return;
        const { body } = context;
        value = context.value;
        body.append(
            identity(value),
            node(
                "p",
                {},
                action === "void"
                    ? "Voiding removes this award’s attempted credits, earned credits and GPA contribution. Its history remains available."
                    : "Enter the corrected award values and a reason. The system calculates grade points from the selected grade.",
            ),
        );
        const fields = [
            ...(action === "void"
                ? []
                : [
                      ["credits_milli", "Credits awarded", "credits"],
                      ["awarded_grade", "Awarded grade code"],
                  ]),
            ["effective_on", "Effective date", "date"],
            ["reason", "Registrar reason", "textarea"],
        ];
        const initial = preset || {
            credits_milli: value.credit.status === "V" ? undefined : value.credit.completed_milli,
            awarded_grade: value.grade_code || "",
            effective_on: value.effective_on_default,
        };
        const form = await buildForm(
            fields,
            {
                ...initial,
                credits_milli:
                    initial.credits_milli == null ? undefined : Number(initial.credits_milli) / 1000,
            },
            { layout: "transfer_correction" },
        );
        if (!active(body)) return;
        form.elements.effective_on.min = value.completed_on;
        form.elements.effective_on.max = value.effective_on_default;
        if (action !== "void") {
            form.elements.credits_milli.min = 0.001;
            form.elements.credits_milli.max = 999.999;
            form.elements.awarded_grade.maxLength = 12;
        }
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review proposed correction",
        );
        form.append(
            node(
                "div",
                { class: "inline-actions" },
                submit,
                button("Back to award", () => record(student, award)),
            ),
        );
        const prepareReview = reviewForm(body, form);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!active(body) || !form.reportValidity()) return;
                const data = { ...formData(form, fields), action };
                const review = await prepareReview(() => request(endpoint(student, award) + "preview/", "POST", data));
                if (review && form.isConnected && active(body)) await confirm(student, award, review);
            }, submit);
        });
        body.append(form);
    }
    async function confirm(student, award, review) {
        const context = await panel(student, award, "Confirm transfer correction", "REVIEWED ACADEMIC CHANGE");
        if (!context) return;
        const { body } = context;
        if (review.record?.id !== award || review.record.student_id !== student) invalidContext(body);
        const operation = review.operation_id;
        const payload = {
            ...review.request,
            revision: review.revision,
            operation_id: operation,
            review_token: review.review_token,
        };
        body.append(
            identity(review.record),
            comparison(review.before, review.after),
            node("p", {}, `Effective date: ${review.request.effective_on}`),
            node("h3", {}, "Registrar reason"),
            node("p", { class: "private-text" }, review.request.reason),
            node(
                "p",
                { class: "form-text" },
                "This review expires after 20 minutes. If it expires, choose Change correction to review again; your entries are preserved.",
            ),
            node(
                "p",
                { class: "form-text" },
                "Future prerequisite checks and newly prepared transcripts use the corrected award. Existing enrollments, posted charges and previously generated documents retain their history. A prepared transcript must be reviewed again before delivery.",
            ),
        );
        confirmationControls(body, student, award, {
            operation,
            matches: row => row.award_id === award && row.action === review.request.action
                && row.credit_id === review.record.credit.id && Number.isSafeInteger(row.version),
            confirmLabel: 'Confirm academic correction', reviseLabel: 'Change correction',
            available: current => review.request.action === 'reinstate'
                ? current.credit.status === 'V' : ['A', 'N'].includes(current.credit.status),
            revise: current => edit(student, award, current, review.request.action, review.request, current),
            commit: () => request(endpoint(student, award) + 'confirm/', 'POST', payload),
            check: () => request(endpoint(student, award) + `changes/${operation}/`),
            saved: (receipt, current) => saved(student, award, receipt, current),
        });
    }
    async function saved(student, award, receipt, observed) {
        const context = await panel(student, award, "Transfer correction saved", "ACADEMIC RECEIPT", { observed });
        if (!context) return;
        const { body } = context;
        if (receipt?.award_id !== award) invalidContext(body);
        body.append(
            node(
                "p",
                { role: "status" },
                `Saved ${receipt.action === "amend" ? "correction" : receipt.action === "void" ? "void" : "reinstatement"} at academic record revision ${receipt.version + 1}.`,
            ),
            node("p", {}, "Reference: ", node("code", {}, receipt.operation_id)),
            node(
                "div",
                { class: "inline-actions" },
                button("Review current award", () => record(student, award)),
                button("Correction history", () => history(student, award)),
            ),
        );
    }
    async function history(student, award, after = null, stack = []) {
        const context = await panel(student, award, "Transfer correction history", "PRIVATE REGISTRAR HISTORY");
        if (!context) return;
        const { body } = context;
        const result = await historyPage(context, student, award, 'history/', after, stack, history);
        if (!result || !active(body)) return;
        body.append(
            button("Back to award", () => record(student, award)),
            node(
                "p",
                { class: "form-text" },
                "Newest revisions first. Reasons and before/after snapshots are restricted to transfer staff with academic read access.",
            ),
        );
        result.items.forEach((item) => {
            body.append(
                node(
                    "section",
                    { class: "record-section" },
                    node(
                        "h3",
                        {},
                        `${item.action === "amend" ? "Correction" : item.action === "void" ? "Voided" : "Reinstated"} · Revision ${item.version + 1}`,
                    ),
                    node(
                        "p",
                        { class: "form-text" },
                        `${item.created_at} · Recorded by ${item.actor_name || 'an unavailable account'}`,
                    ),
                    node(
                        "p",
                        { class: "form-text" },
                        item.history_source === "legacy_receipt"
                            ? "Earlier saved receipt · effective time unknown"
                            : `Effective: ${item.effective_at || "Unknown"}`,
                    ),
                    node("p", { class: "private-text" }, item.reason),
                    comparison(item.before, item.after, true),
                ),
            );
        });
        if (!result.items.length)
            body.append(
                node("p", {}, "This award has no corrections. Its original posted values remain current."),
            );
        const navigation = node("div", { class: "inline-actions" });
        if (stack.length)
            navigation.append(
                button("Previous correction page", () =>
                    history(student, award, stack.at(-1), stack.slice(0, -1)),
                ),
            );
        if (result.next_after)
            navigation.append(
                button("Next correction page", () =>
                    history(student, award, result.next_after, [...stack, after]),
                ),
            );
        body.append(navigation);
    }
    return { record };
};
