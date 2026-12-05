/* Connected student activity, programs and registration. No private browser storage. */
window.createWorkspaceStudents = function (ui) {
    "use strict";
    const transcriptCopies = window.createTranscriptCopies({ node: ui.node, request: ui.request, labels: ui.transcriptDesignLabels });
    const {
        node,
        request,
        task,
        can,
        openDrawer,
        openPerson,
        table,
        badge,
        flow,
        registration,
        showAudit,
        actionMenu,
        recordSummary,
        disposeActionMenus,
    } = ui;
    const decisions = window.createAcademicDecisionControls({ node, task, active: ui.active,
        labels: ui.academicWorkLabels, onDenied: ui.invalidate });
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
                tabindex: "0",
                role: "region",
                "aria-label": caption,
            },
            table(headers, rows, caption),
        );

    const graduation = window.createGraduation({ ...ui, labels: ui.graduationLabels });
    const status = (value) =>
        value === null ? "Unknown" : value ? "Active" : "Inactive";
    async function activity(record, back) {
        const pendingView = openDrawer("Review student activity", "RECORD REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const page = await request(
            `/sis/students/${record.id}/activity/history/`,
            "POST",
            {},
        );
        if (!pendingView.isConnected) return;
        const body = openDrawer(
            "Review student activity",
            "REGISTRAR DECISION",
        );
        body.append(
            button("Back to student", back),
            node(
                "p",
                {},
                "Record when the status takes effect and why. Inactive students cannot add registrations. Existing courses, credits, charges, sign-in and employment stay connected.",
            ),
        );
        const descriptors = [
            ["active", "Active student record", "checkbox"],
            ["effective_on", "Effective date", "date"],
            ["reason", "Reason for this decision", "textarea"],
        ];
        const form = await ui.buildForm(descriptors, {
            active: record.active,
            effective_on: page.today,
        }, { layout: 'student_activity' });
        form.elements.effective_on.max = page.today;
        form.elements.effective_on.required = true;
        form.elements.reason.required = true;
        form.elements.reason.maxLength = 10000;
        const review = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review activity decision",
        );
        form.append(review);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const data = ui.formData(form, descriptors);
                const preview = await request(
                    `/sis/students/${record.id}/activity/review/`,
                    "POST",
                    {
                        ...data,
                        revision: record.revision,
                    },
                );
                const confirmBody = openDrawer(
                    "Confirm student activity",
                    "REVIEWED DECISION",
                );
                confirmBody.append(
                    button("Revise decision", () => activity(record, back)),
                    node(
                        "h3",
                        {},
                        `${status(preview.requested_active)} from ${preview.effective_on}`,
                    ),
                    node(
                        "dl",
                        { class: "detail-list" },
                        node(
                            "div",
                            {},
                            node("dt", {}, "Previously known on that date"),
                            node("dd", {}, status(preview.active_on_date)),
                        ),
                        node(
                            "div",
                            {},
                            node("dt", {}, "Current status before"),
                            node("dd", {}, status(preview.current_active)),
                        ),
                        node(
                            "div",
                            {},
                            node("dt", {}, "Current status after"),
                            node("dd", {}, status(preview.resulting_active)),
                        ),
                    ),
                );
                if (preview.resulting_active !== preview.requested_active)
                    confirmBody.append(
                        node(
                            "p",
                            { class: "alert alert-info" },
                            "A later effective decision continues to control today's status. This decision changes the earlier period only.",
                        ),
                    );
                confirmBody.append(
                    node(
                        "p",
                        { class: "form-text" },
                        "Earlier history before tracking began is unknown. This decision retains its effective date, recording time and protected reason; it does not drop courses or reverse charges.",
                    ),
                    button(
                        "Confirm activity decision",
                        async () => {
                            await request(
                                `/sis/students/${record.id}/activity/commit/`,
                                "POST",
                                {
                                    review_token: preview.review_token,
                                },
                            );
                            await back();
                        },
                        "btn-primary",
                    ),
                );
                confirmBody.querySelector("h3").tabIndex = -1;
                confirmBody.querySelector("h3").focus();
            }, review);
        });
        body.append(form);
    }
    async function activityHistory(id, back, cursor = null, previous = []) {
        const pendingView = openDrawer("Activity history", "RECORD REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const page = await request(
            `/sis/students/${id}/activity/history/`,
            "POST",
            cursor ? { cursor } : {},
        );
        if (!pendingView.isConnected) return;
        const body = openDrawer("Activity history", "REGISTRAR RECORD");
        body.append(
            button("Back to student", back),
            node("p", {}, `Current status: ${status(page.active)}`),
            node(
                "p",
                { class: "form-text" },
                page.earlier_history_unknown === false
                    ? "This timeline starts with initial activation at matriculation. Effective dates determine when later statuses apply. Protected reasons are not included here."
                    : "This timeline lists decisions in recording order. Effective dates determine when each status applies. Earlier history is unknown; an observation records the status seen when tracking began. Protected reasons are not included here.",
            ),
        );
        const sources = {
            matriculation: "Initial activation at matriculation",
            observed_existing: "Observed current status",
            registrar: "Registrar decision",
            hiatus: "Hiatus",
            hiatus_return: "Return from hiatus",
        };
        body.append(
            page.items.length
                ? grid(
                      ["Status", "Effective date", "Recorded", "Source"],
                      page.items.map((item) => [
                          status(item.active),
                          item.effective_on,
                          item.recorded_at,
                          sources[item.source] || "Decision",
                      ]),
                      "Student activity decisions",
                  )
                : node(
                      "p",
                      {},
                      "No activity decisions have been recorded yet.",
                  ),
        );
        const controls = node("div", { class: "inline-actions" });
        if (previous.length)
            controls.append(
                button("Previous activity page", () =>
                    activityHistory(
                        id,
                        back,
                        previous[previous.length - 1],
                        previous.slice(0, -1),
                    ),
                ),
            );
        if (page.next_cursor)
            controls.append(
                button("Next activity page", () =>
                    activityHistory(id, back, page.next_cursor, [
                        ...previous,
                        cursor,
                    ]),
                ),
            );
        body.append(controls);
    }

    async function programStatus(id, item, back, preset = {}) {
        const closing = item.status === "active";
        const body = openDrawer(
            closing ? "Close program assignment" : "Reopen program assignment",
            "REGISTRAR DECISION",
        );
        body.append(
            button("Back to student", back),
            node("p", {}, `${item.program_code} · ${item.program_title}`),
            node(
                "p",
                { class: "form-text" },
                "This status change takes effect when confirmed. It preserves the program's entry term, degree requirements, credits and financial history. Closing an assignment does not record graduation or withdraw the student from courses.",
            ),
        );
        const descriptors = [
            ["reason", "Reason for this program decision", "textarea"],
        ];
        const form = await ui.buildForm(descriptors, preset, { layout: "decision_reason" });
        form.elements.reason.required = true;
        form.elements.reason.maxLength = 10000;
        const review = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review program status",
        );
        form.append(review);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const data = ui.formData(form, descriptors);
                const preview = await request(
                    `/sis/students/${id}/programs/${item.id}/status/review/`,
                    "POST",
                    { ...data, active: !closing, revision: item.revision },
                );
                const confirmation = openDrawer(
                    "Confirm program status",
                    "REVIEWED DECISION",
                );
                confirmation.append(
                    button("Revise program decision", () =>
                        programStatus(id, item, back, data),
                    ),
                    node(
                        "h3",
                        {},
                        `${preview.program.code}: ${preview.before} → ${preview.after}`,
                    ),
                    node(
                        "p",
                        {},
                        `Entry term: ${preview.entry_term.code}. Takes effect when confirmed on ${preview.effective_on}.`,
                    ),
                    node(
                        "p",
                        { class: "form-text" },
                        "The previous status and this decision will be retained. Earlier history before tracking began is unknown. Your reason is protected and is not included in the ordinary status timeline.",
                    ),
                    button(
                        closing
                            ? "Confirm program closure"
                            : "Confirm program reopening",
                        async () => {
                            await request(
                                `/sis/students/${id}/programs/${item.id}/status/commit/`,
                                "POST",
                                {
                                    review_token: preview.review_token,
                                },
                            );
                            await back();
                        },
                        "btn-primary",
                    ),
                );
                const heading = confirmation.querySelector("h3");
                heading.tabIndex = -1;
                heading.focus();
            }, review);
        });
        body.append(form);
    }
    async function programStatusHistory(
        id,
        item,
        back,
        cursor = null,
        previous = [],
    ) {
        const pendingView = openDrawer("Program status history", "RECORD REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const page = await request(
            `/sis/students/${id}/programs/${item.id}/status/history/`,
            "POST",
            cursor ? { cursor } : {},
        );
        if (!pendingView.isConnected) return;
        const body = openDrawer("Program status history", "REGISTRAR RECORD");
        body.append(
            button("Back to student", back),
            node("h3", {}, `${item.program_code} · ${item.program_title}`),
            node("p", {}, `Current assignment status: ${page.status}`),
            node(
                "p",
                { class: "form-text" },
                page.earlier_history_unknown === false
                    ? "This history starts with the recorded assignment. Protected reasons and raw event details are excluded."
                    : "An observation records the status seen when tracking began. Earlier decisions are unknown. Protected reasons and raw event details are excluded from this timeline.",
            ),
        );
        if (page.assignment_source) {
            const source = page.assignment_source;
            body.append(
                node(
                    "p",
                    { class: "form-text" },
                    `As assigned: ${source.program_code} · ${source.program_title}; entry term ${source.entry_term_code}; ` +
                        (source.cohort
                            ? `cohort ${source.cohort.year_code}, curriculum revision ${source.cohort.revision}.`
                            : "cohort was not linked at assignment."),
                ),
            );
        }
        body.append(
            page.items.length
                ? grid(
                      ["Status", "Effective", "Recorded", "Record"],
                      page.items.map((row) => [
                          row.kind === "cohort" ? `${row.catalog.year_code} · revision ${row.catalog.revision}` : row.status,
                          row.effective_at,
                          row.recorded_at,
                          row.kind === "cohort"
                              ? "Cohort changed"
                              : row.kind === "program_change"
                              ? "Program change"
                              : row.kind === "assignment"
                              ? "Program assigned"
                              : row.kind === "observation"
                                ? "Observed current assignment"
                                : "Registrar decision",
                      ]),
                      "Program status decisions",
                  )
                : node(
                      "p",
                      {},
                      "No program status decisions have been recorded yet.",
                  ),
        );
        const controls = node("div", { class: "inline-actions" });
        if (previous.length)
            controls.append(
                button("Previous program history page", () =>
                    programStatusHistory(
                        id,
                        item,
                        back,
                        previous[previous.length - 1],
                        previous.slice(0, -1),
                    ),
                ),
            );
        if (page.next_cursor)
            controls.append(
                button("Next program history page", () =>
                    programStatusHistory(id, item, back, page.next_cursor, [
                        ...previous,
                        cursor,
                    ]),
                ),
            );
        body.append(controls);
    }

    async function primaryProgram(record, item, back, preset = {}) {
        const body = openDrawer("Review primary program", "REGISTRAR DECISION");
        body.append(
            button("Back to student", back),
            node("h3", {}, `${item.program_code} · ${item.program_title}`),
            node(
                "p",
                { class: "form-text" },
                "Choose this existing assignment as primary when you confirm. Future rules that use the primary program will use this selection. Other programs, entry terms, degree requirements, earned credits and posted charges stay connected to their existing records.",
            ),
        );
        const descriptors = [
            ["reason", "Reason for this primary-program decision", "textarea"],
        ];
        const form = await ui.buildForm(descriptors, preset, { layout: "decision_reason" });
        form.elements.reason.required = true;
        form.elements.reason.maxLength = 10000;
        const review = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review primary selection",
        );
        form.append(review);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const data = ui.formData(form, descriptors);
                const preview = await request(
                    `/sis/students/${record.id}/primary-program/review/`,
                    "POST",
                    {
                        ...data,
                        assignment_id: item.id,
                        revision: record.revision,
                    },
                );
                const confirmation = openDrawer(
                    "Confirm primary program",
                    "REVIEWED DECISION",
                );
                confirmation.append(
                    button("Revise primary decision", () =>
                        primaryProgram(record, item, back, data),
                    ),
                    node(
                        "h3",
                        {},
                        `${preview.before.program_code} → ${preview.after.program_code}`,
                    ),
                    node(
                        "dl",
                        { class: "detail-list" },
                        node(
                            "div",
                            {},
                            node("dt", {}, "Previous primary pursuit"),
                            node(
                                "dd",
                                {},
                                `${preview.before.program_title} · ${preview.before.entry_term_code}`,
                            ),
                        ),
                        node(
                            "div",
                            {},
                            node("dt", {}, "New primary pursuit"),
                            node(
                                "dd",
                                {},
                                `${preview.after.program_title} · ${preview.after.entry_term_code}`,
                            ),
                        ),
                    ),
                    node(
                        "p",
                        {},
                        `Takes effect when confirmed on ${preview.effective_on}.`,
                    ),
                    node(
                        "p",
                        { class: "form-text" },
                        "The previous selection and this decision will be retained. Earlier history before tracking began is unknown. Existing charges will not be recalculated.",
                    ),
                    button(
                        "Confirm primary program",
                        async () => {
                            await request(
                                `/sis/students/${record.id}/primary-program/commit/`,
                                "POST",
                                {
                                    assignment_id: item.id,
                                    review_token: preview.review_token,
                                },
                            );
                            await back();
                        },
                        "btn-primary",
                    ),
                );
                const heading = confirmation.querySelector("h3");
                heading.tabIndex = -1;
                heading.focus();
            }, review);
        });
        body.append(form);
    }
    async function primaryHistory(id, back, cursor = null, previous = []) {
        const pendingView = openDrawer("Primary-program history", "RECORD REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const page = await request(
            `/sis/students/${id}/primary-program/history/`,
            "POST",
            cursor ? { cursor } : {},
        );
        if (!pendingView.isConnected) return;
        const body = openDrawer("Primary-program history", "REGISTRAR RECORD");
        body.append(
            button("Back to student", back),
            node(
                "p",
                {},
                `Current primary pursuit: ${page.current_selection.program_code} · ${page.current_selection.entry_term_code}`,
            ),
            node(
                "p",
                { class: "form-text" },
                page.earlier_history_unknown === false
                    ? "This history starts with the first primary program at matriculation. Labels are retained as recorded. Protected reasons and actor details are excluded."
                    : "These labels are retained as recorded. An observation describes the selection seen when tracking began; earlier selections are unknown. Protected reasons and actor details are excluded.",
            ),
        );
        body.append(
            page.items.length
                ? grid(
                      [
                          "Program as recorded",
                          "Pursuit entry term",
                          "Effective",
                          "Recorded",
                          "Record",
                      ],
                      page.items.map((row) => [
                          `${row.selection.program_code} · ${row.selection.program_title}`,
                          row.selection.entry_term_code,
                          row.effective_at,
                          row.recorded_at,
                          row.kind === "initial"
                              ? "Initial primary program"
                              : row.kind === "observation"
                                ? "Observed current selection"
                                : "Registrar selection",
                      ]),
                      "Primary-program decisions",
                  )
                : node(
                      "p",
                      {},
                      "No primary-program decisions have been recorded yet.",
                  ),
        );
        const controls = node("div", { class: "inline-actions" });
        if (previous.length)
            controls.append(
                button("Previous primary history page", () =>
                    primaryHistory(
                        id,
                        back,
                        previous[previous.length - 1],
                        previous.slice(0, -1),
                    ),
                ),
            );
        if (page.next_cursor)
            controls.append(
                button("Next primary history page", () =>
                    primaryHistory(id, back, page.next_cursor, [
                        ...previous,
                        cursor,
                    ]),
                ),
            );
        body.append(controls);
    }

    async function assignProgram(record, back, preset = {}, changing = false) {
        const body = openDrawer(
            changing ? "Change program" : "Assign an additional program",
            "REGISTRAR DECISION",
        );
        body.append(
            button("Back to student", back),
            node(
                "p",
                { class: "form-text" },
                changing
                    ? "Choose the new program and its entry term. Confirmation adds the new pursuit, makes it current and closes the old pursuit together. Student activity at the institution stays unchanged."
                    : "Choose the program and its entry term. The cohort follows the academic year linked to that term. The student's original institutional entry term and primary program stay unchanged.",
            ),
        );
        const descriptors = [
            ["program_id", "Academic program", "lookup", "programs"],
            ["entry_term_id", "Program entry term", "lookup", "terms"],
            ["reason", changing ? "Reason for this program change" : "Reason for this assignment", "textarea"],
        ];
        const form = await ui.buildForm(descriptors, preset, { layout: 'student_program' });
        if (!ui.active(body)) return;
        form.elements.reason.required = true;
        form.elements.reason.maxLength = 10000;
        const review = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            changing ? "Review program change" : "Review program assignment",
        );
        form.append(review);
        let reviewVersion = 0;
        form.addEventListener('input', () => { reviewVersion++; });
        form.addEventListener('change', () => { reviewVersion++; });
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!ui.active(body) || !form.reportValidity()) return;
                const selectedVersion = ++reviewVersion;
                const data = ui.formData(form, descriptors);
                const preview = await decisions.guard(body, () => request(
                    `/sis/students/${record.id}/programs/${changing ? "change" : "assign"}/review/`,
                    "POST",
                    {
                        ...data,
                        revision: record.revision,
                    },
                ));
                if (!ui.active(body) || selectedVersion !== reviewVersion) return;
                const source = preview.source;
                const cohort = source.cohort;
                const confirmation = openDrawer(
                    changing ? "Confirm program change" : "Confirm program assignment",
                    "REVIEWED DECISION",
                );
                const revise = button(changing ? "Revise program change" : "Revise assignment", async () => {
                    const loading = openDrawer(ui.academicWorkLabels.program_refresh);
                    loading.append(node('p', { role: 'status' }, ui.academicWorkLabels.loading));
                    const current = await decisions.guard(loading, () => request(`/sis/students/${record.id}/record/`));
                    if (ui.active(loading)) await assignProgram(current, back, data, changing);
                });
                confirmation.append(
                    revise,
                    node(
                        "h3",
                        {},
                        `${source.program_code} · ${source.program_title}`,
                    ),
                    node(
                        "dl",
                        { class: "detail-list" },
                        node(
                            "div",
                            {},
                            node("dt", {}, "Program entry term"),
                            node("dd", {}, source.entry_term_code),
                        ),
                        node(
                            "div",
                            {},
                            node("dt", {}, "Matriculation cohort"),
                            node(
                                "dd",
                                {},
                                cohort
                                    ? `${cohort.year_code} · curriculum revision ${cohort.revision}${cohort.catalog_id ? "" : " (created on confirmation)"}`
                                    : "Academic calendar review needed",
                            ),
                        ),
                    ),
                    node(
                        "p",
                        {},
                        changing
                            ? `Changes from ${preview.before.program_code} · ${preview.before.program_title} to this program on ${preview.effective_on}. The old pursuit closes and the new pursuit becomes current in the same confirmation.`
                            : `The additional assignment becomes active when confirmed on ${preview.effective_on}.`,
                    ),
                );
                if (!cohort)
                    confirmation.append(
                        node(
                            "p",
                            { class: "alert alert-warning" },
                            "This entry term is not linked to an academic year. The assignment will be saved without a cohort; review its academic calendar setup.",
                        ),
                    );
                confirmation.append(
                    node(
                        "p",
                        { class: "form-text" },
                        changing
                            ? "This is a program change, not institutional withdrawal or graduation. Existing enrollments, grades, charges, institutional entry term and earlier curriculum stay recorded under their original pursuit. Reusing earlier coursework requires a separate registrar approval. Degree requirements for the new pursuit are selected through their own review."
                            : "This preserves the student's existing programs, earned credits, charges and original entry term. Choose Make primary separately if needed. Degree requirements are selected through their own review.",
                    ),
                );
                decisions.mount(confirmation, {
                    label: changing ? "Confirm program change" : "Confirm program assignment",
                    revise: [revise],
                    commit: () => request(
                        `/sis/students/${record.id}/programs/${changing ? "change" : "assign"}/commit/`,
                        "POST",
                        { review_token: preview.review_token },
                    ),
                    saved: async result => {
                        if (changing && can("sis:academic-work:scope") && can("sis:student:read")) {
                            const completed = openDrawer("Program changed", "REGISTRAR DECISION RECORDED");
                            completed.append(node("h3", {}, `${source.program_code} · ${source.program_title}`),
                                node("p", { role: "status" }, "The new pursuit is current and the former pursuit is closed. Student activity and existing academic and financial records remain intact."),
                                node("p", {}, "Review earlier coursework to choose records that may support the new pursuit. Each selected record requires an explicit reuse approval."),
                                button("Review earlier coursework", () => ui.degreeAudit().reviewEarlierWork(
                                    record.id, result.assignment_id, back), "btn-primary"),
                                button("Back to student", back));
                        } else await back();
                    },
                });
                const heading = confirmation.querySelector("h3");
                heading.tabIndex = -1;
                heading.focus();
            }, review);
        });
        body.append(form);
    }

    async function student(id) {
        const pendingView = openDrawer("Student record", "RECORD REVIEW", { studentId: id, pendingPrivacy: true });
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const record = await request(`/sis/students/${id}/record/`);
        const back = () => student(id);
        if (!pendingView.isConnected) return;
        const body = openDrawer(
            `${record.given_name} ${record.family_name}`,
            "STUDENT RECORD",
            {
                record: {
                    key: `student:${id}`,
                    label: `${record.given_name} ${record.family_name}`,
                    run: back,
                },
            },
        );
        body.append(
            recordSummary([
                ["Institutional ID", record.institutional_id],
                ["Student activity", badge(status(record.active))],
                [
                    "Primary program",
                    record.primary_program
                        ? `${record.primary_program.code} · ${record.primary_program.title}`
                        : "No primary program recorded",
                ],
                ...(record.primary_program_status
                    ? [["Primary pursuit", record.primary_program_status === "closed" ? "Closed" : "Active"]]
                    : []),
                ["Institutional entry term", record.entry_term?.code ?? "Not recorded"],
            ]),
        );
        const actions = node("div", {
            class: "inline-actions",
            role: "group",
            "aria-label": "Student tasks",
        });
        body.append(actions);
        const extra = [];
        if (['sis:aid:eligibility:read', 'sis:student:read', 'sis:isir:read', 'sis:aid:sap:read'].every(can))
            extra.push(button(ui.eligibilityLabels.title, () => ui.aidEligibility().list(id, back)));
        if (can('sis:aid:sap:read') && can('sis:student:read'))
            extra.push(button(ui.sapLabels.title, () => ui.sapAssessments().list(id, back)));
        if (can('sis:student:read')) extra.push(button(ui.ceuLabels?.earned_records || 'Earned CEU records',
            () => window.createEarnedCeus({ node, request, task, openDrawer, invalidate: ui.invalidate, labels: ui.ceuLabels }).records(id, back)));

        if (can('sis:history:verify') && can('sis:audit:read') && can('sis:student:read'))
            extra.push(button('Check academic history', () => ui.historyChecks().open('student', id, back)));

        if (can("sis:person:manage"))
            actions.append(
                button("Open connected person", () =>
                    openPerson(record.person_id),
                ),
            );
        if (can("sis:audit:read"))
            extra.push(button("View audit history", () => showAudit("students", id)));
        if (can('sis:communications:manage') && can('sis:person:manage'))
            extra.push(button('Message student', () => ui.messageRecord('student', id, back, body)));

        if (can("sis:student:read"))
            actions.append(
                button("View transcript", async () => {
                    const transcript = openDrawer(
                        "Academic transcript",
                        "STUDENT RECORD",
                    );
                    const viewer = window.createPrivateTranscriptRecord({ node, request, labels: ui.transcriptDesignLabels,
                        active: () => ui.active(transcript), denied: () => ui.invalidate(transcript) });
                    const transcriptRecord = viewer({
                        path: `/sis/students/${id}/transcript/`,
                        rows: response => response.credits,
                        render: (items, content, denied) => {
                            content.append(
                                button("Back to student", back),
                                transcriptCopies(id, false, "/sis", denied),
                                transcriptCopies(id, true, "/sis", denied),
                                grid(
                                    ["Course", "Title", "Academic term", "Grade", "Action"],
                                    items.map(
                                        (item) => [
                                            item.course_code,
                                            item.course_title,
                                            item.term_code || "Unknown",
                                            item.grade_code || "—",
                                            item.credit_type === "transfer" &&
                                            item.source_id &&
                                            can("sis:transfer:manage") &&
                                            can("sis:student:read")
                                                ? button("Review transfer award", () =>
                                                      ui
                                                          .transferAwards()
                                                          .record(id, item.source_id),
                                                  )
                                                : item.credit_type ===
                                                        "institutional" &&
                                                    item.section_id
                                                  ? node(
                                                        "div",
                                                        { class: "inline-actions" },
                                                        can("sis:gradebook:amend") &&
                                                            can("sis:student:read") &&
                                                            (["A", "N"].includes(item.status) ||
                                                                (item.status === "W" &&
                                                                    item.grade_id &&
                                                                    Number(item.completed_milli) === 0 &&
                                                                    can("sis:gradebook:closed")))
                                                            ? button("Course publication", () =>
                                                                  ui.teaching().reviewCoursePublication(
                                                                      {
                                                                          id: item.section_id,
                                                                          code: item.section_code,
                                                                          course_code: item.course_code,
                                                                      },
                                                                      {
                                                                          student_id: id,
                                                                          given_name: record.given_name,
                                                                          family_name: record.family_name,
                                                                          institutional_id: record.institutional_id,
                                                                      },
                                                                      back,
                                                                  ),
                                                              )
                                                            : null,
                                                        button("Grade history", () =>
                                                            ui
                                                                .teaching()
                                                                .gradeHistory(
                                                                    {
                                                                        id: item.section_id,
                                                                    },
                                                                    { student_id: id },
                                                                    back,
                                                                ),
                                                        ),
                                                        can("sis:gradebook:amend") &&
                                                            can("sis:student:read") &&
                                                            (item.grade_code || item.status === "W" ||
                                                                can(
                                                                    "sis:gradebook:manage",
                                                                )) &&
                                                            (["A", "N"].includes(
                                                                item.status,
                                                            ) ||
                                                                (item.status === "W" &&
                                                                    can("sis:gradebook:closed")))
                                                            ? button(
                                                                  item.status === "W"
                                                                      ? item.grade_id
                                                                          ? "Correct withdrawn grade"
                                                                          : "Resolve withdrawn grade"
                                                                      : "Review final grade",
                                                                  () =>
                                                                      ui
                                                                          .teaching()
                                                                          .recordFinalGrade(
                                                                              {
                                                                                  id: item.section_id,
                                                                                  code:
                                                                                      item.section_code,
                                                                                  course_code:
                                                                                      item.course_code,
                                                                              },
                                                                              {
                                                                                  student_id:
                                                                                      id,
                                                                                  given_name:
                                                                                      record.given_name,
                                                                                  family_name:
                                                                                      record.family_name,
                                                                                  institutional_id:
                                                                                      record.institutional_id,
                                                                                  grade_code:
                                                                                      item.grade_code,
                                                                              },
                                                                              back,
                                                                          ),
                                                              )
                                                            : null,
                                                    )
                                                  : "—",
                                        ],
                                    ),
                                    "Academic transcript",
                                ),
                            );
                        },
                    });
                    transcript.append(transcriptRecord.root);
                    await transcriptRecord.load();
                }),
            );
        if (can("sis:registration:manage"))
            actions.append(
                button("Registration history", () =>
                    ui.registrationHistory().history(id, back),
                ),
            );
        if (can("sis:registration:manage"))
            actions.append(
                button("Hiatus history", () => ui.hiatus().page(id)),
            );
        if (can("sis:registration:manage")) {
            extra.push(button("Change student activity", () => activity(record, back)));
            extra.push(button("Activity history", () => activityHistory(id, back)));
            extra.push(button("Primary-program history", () => primaryHistory(id, back)));
        }

        if (can("sis:finance:read") && can("sis:student:read") && can("sis:finance:post") && can("sis:finance:ledger"))
            extra.push(button(ui.tuitionLabels.assignment, () => ui.tuition().assignment(back, { scope: "student", scope_id: id })));
        if (extra.length) actions.append(actionMenu("More", extra, { context: "More student actions" }));

        const programs = node(
            "section",
            { class: "record-section", "aria-label": "Student programs" },
            node("h3", {}, "Student programs"),
        );
        body.append(programs);
        programs.append(
            node(
                "p",
                { class: "form-text" },
                record.primary_program_status === "closed"
                    ? "This primary pursuit is closed. Its history and transcript remain available."
                    : "Each program has its own entry term. Assignments take effect now; the institutional entry term stays unchanged. Closing an assignment is not graduation or withdrawal.",
            ),
        );
        if (can("sis:registration:manage"))
            programs.append(
                node(
                    "div",
                    { class: "inline-actions", role: "group", "aria-label": "Program assignment tasks" },
                    record.primary_program_status !== "closed"
                        ? button("Change program", () => assignProgram(record, back, {}, true), "btn-primary") : null,
                    button("Assign an additional program", () => assignProgram(record, back)),
                ),
            );
        const information = node("p", {
            class: "form-text",
            role: "status",
            "aria-live": "polite",
        });
        const content = node("div", { class: 'program-assignments' });
        let after = "";
        let nextAfter = null;
        let serial = 0;
        const previousCursors = [];
        const previous = button("Previous program page", async () => {
            after = previousCursors.pop() || "";
            await load();
        });
        const next = button("Next program page", async () => {
            previousCursors.push(after);
            after = nextAfter;
            await load();
        });
        programs.append(
            information,
            content,
            node("div", { class: "inline-actions" }, previous, next),
        );
        async function load() {
            const token = ++serial;
            const page = await request(`/sis/students/${id}/programs/`, "POST", { after });
            if (!body.isConnected || token !== serial) return;
            nextAfter = page.next_after;
            previous.disabled = previousCursors.length === 0;
            next.disabled = !nextAfter;
            information.textContent = `${page.items.length} programs on this page.${nextAfter ? " More are available." : ""}`;
            disposeActionMenus(content);
            content.replaceChildren(
                page.items.length
                    ? node(
                          "div",
                          { class: "record-program-list", role: "group", "aria-label": "Program assignments" },
                          page.items.map((item) => {
                              const controls = node("div", {
                                  class: "program-actions",
                              });
                              const extra = [];
                              if (can("sis:student:read") && can("sis:registration:prerequisite-exception")) extra.push(button("Prerequisite exceptions", () => ui.prerequisitePermissions().open(id, item.id)));
                              if (can("sis:student:read")) extra.push(button("Enrollment load", () => ui.enrollmentLoad().open(id, item.id)));
                              if (can("sis:standing:manage")) extra.push(button("Academic standing", () => ui.standing().open(id, item.id, back)));
                              if (can('sis:student:read') && can('sis:standing:manage') && can('sis:history:verify') && can('sis:audit:read'))
                                  extra.push(button(ui.historyCheckLabels?.check_standing || 'Check standing history',
                                      () => ui.historyChecks().open('standing', item.id, back)));
                              if (can("sis:student:read") && can("sis:advising:appointments:manage")) extra.push(button(
                                  JSON.parse(document.getElementById('advising-appointment-labels').textContent).title,
                                  () => ui.advising().appointments(id, item.id, back)));
                              if (can("sis:student:read") && can("sis:advising:checkin")) extra.push(button("Advising check-ins", () => ui.advising().checkins(id, item.id, back)));
                              if (can("sis:advising:manage")) extra.push(button("Academic advisors", () => ui.advising().open(id, item.id, back)));
                              if (can("sis:student:read"))
                                  controls.append(
                                      button(
                                          "Degree requirements",
                                          () => ui.degreeAudit().studentRequirements(id, item.id, back),
                                          "btn-outline-primary btn-sm",
                                      ),
                                      button(
                                          "Specializations",
                                          () => specializations(id, item.id, back),
                                          "btn-link btn-sm",
                                      ),
                                  );
                              extra.push(button(ui.graduationLabels.title, () => graduation.open(id, item.id, back)));
                              if (can('sis:transfer:manage') && can('sis:student:read')) extra.push(button(ui.internalTransferLabels.title, () => ui.internalTransfers().open(id, item.id, back)));
                              if (can("sis:registration:manage")) {
                                  extra.push(
                                      button("Program status history", () =>
                                          programStatusHistory(id, item, back),
                                      ),
                                  );
                                  extra.push(
                                      button("Matriculation cohort", () =>
                                          ui.calendar().studentCatalog(id, item.id, back),
                                      ),
                                  );
                                  if (
                                      !item.is_primary && item.status === "active"
                                  )
                                      extra.push(
                                          button("Make primary", () => primaryProgram(record, item, back)),
                                      );
                                  if (!item.is_primary)
                                      extra.push(
                                          button(
                                              item.status === "active"
                                                  ? "Close assignment"
                                                  : "Reopen assignment",
                                              () => programStatus(id, item, back),
                                          ),
                                      );
                              }
                              if (extra.length)
                                  controls.append(
                                      actionMenu("More", extra, {
                                          context: `More actions for ${item.program_code} · ${item.term_code || "Entry term unknown"}`,
                                          compact: true,
                                      }),
                                  );
                              return node(
                                  "article",
                                  {
                                      class: "record-program-card",
                                      "aria-label": `${item.program_code} · ${item.term_code || "Entry term unknown"}`,
                                  },
                                  node(
                                      "div",
                                      { class: "record-program-heading" },
                                      node(
                                          "div",
                                          { class: "record-program-identity" },
                                          node("i", { class: "bi bi-mortarboard", "aria-hidden": "true" }),
                                          node("h4", {}, node("strong", {}, item.program_code), node("span", {}, item.program_title)),
                                      ),
                                      node(
                                          "div",
                                          { class: "record-program-badges" },
                                          item.is_primary ? badge("Primary") : null,
                                          badge(item.status === "active" ? "Active" : item.status === "closed" ? "Closed" : item.status),
                                      ),
                                  ),
                                  recordSummary([
                                      ["Entry term", item.term_code || "Not recorded"],
                                      ["Catalog", item.catalog_year ? `${item.catalog_year} · revision ${item.catalog_revision}` : "Catalog needs review"],
                                  ]),
                                  node("div", { class: "record-program-footer" }, controls),
                              );
                          }),
                      )
                    : node("p", {}, "No program assignments are recorded."),
            );
        }
        await load();
        if (
            body.isConnected && can("sis:registration:manage") &&
            record.primary_program_status !== "closed"
        )
            await registration(body, {
                id,
                person_id: record.person_id,
                active: record.active,
                given_name: record.given_name,
                family_name: record.family_name,
                institutional_id: record.institutional_id,
            });
        if (body.isConnected && can("sis:restrictions:manage"))
            await ui.restrictions().list(body, { id, person_id: record.person_id, active: record.active });
    }
    function specializationSummary(selection, title, action = null) {
        const section = node(
            "section",
            { class: "surface p-3 my-3", "aria-label": title },
            node("h3", { class: "h5" }, title),
        );
        if (!selection) {
            section.append(
                node("p", {}, "No specialization decision has been recorded."),
            );
            return section;
        }
        section.append(
            node(
                "p",
                {},
                `${selection.program_code} · ${selection.program_title} · ${selection.academic_year_code} · revision ${selection.catalog_revision}`,
            ),
        );
        if (!selection.specializations.length)
            section.append(node("p", {}, "No specializations selected."));
        for (const choice of selection.specializations) {
            section.append(
                node(
                    "p",
                    { class: "mb-1" },
                    `${choice.code} — ${choice.title}`,
                ),
                node("p", { class: "form-text" }, window.curriculumOrganizationText(choice)),
                node("p", { class: "form-text" }, window.curriculumMajorText(choice)),
            );
            if (action)
                section.append(
                    node("div", { class: "inline-actions" }, action(choice)),
                );
            if (choice.description)
                section.append(
                    node(
                        "details",
                        { class: "mb-2" },
                        node("summary", {}, `About ${choice.code}`),
                        node(
                            "p",
                            { class: "course-description-text" },
                            choice.description,
                        ),
                    ),
                );
        }
        return section;
    }
    async function specializations(
        studentId,
        assignment,
        back,
        preset = null,
        notice = "",
        backLabel = "Back to student",
    ) {
        const path = `/sis/students/${studentId}/programs/${assignment}/specializations/`;
        const body = openDrawer(
            "Student specializations",
            "ONE PROGRAM PURSUIT",
        );
        body.append(node("p", { role: "status" }, "Loading the selected curriculum…"));
        let data;
        try {
            data = await request(path);
        } catch (error) {
            if (!body.isConnected) return;
            body.replaceChildren(node("p", { role: "alert" }, "This curriculum could not be loaded. Return and try again."));
            throw error;
        }
        if (!body.isConnected) return;
        body.replaceChildren();
        const reopen = () => specializations(studentId, assignment, back, null, "", backLabel);
        if (notice)
            body.append(
                node(
                    "p",
                    { role: "status", class: "alert alert-success" },
                    notice,
                ),
            );
        body.append(
            button(backLabel, back),
            node(
                "p",
                {},
                "Choose from this pursuit’s retained program publication. Later catalog edits preserve these choices. Degree requirements, credits and charges remain separate.",
            ),
            specializationSummary(
                data.selection,
                "Recorded selection",
                (choice) =>
                    button(`Requirements for ${choice.code}`, () =>
                        specializationRequirements(path, choice, reopen),
                    ),
            ),
            button("Specialization history", () =>
                specializationHistory(path, reopen),
            ),
        );
        if (data.cohort_changed)
            body.append(
                node(
                    "p",
                    { role: "alert", class: "alert alert-warning" },
                    "The matriculation cohort changed after the recorded selection. Earlier choices remain retained. Review a new selection against this pursuit’s current cohort.",
                ),
            );
        if (!data.program) {
            body.append(
                node(
                    "p",
                    { role: "status", class: "alert alert-info" },
                    "This pursuit has no retained program publication. Review its matriculation cohort before selecting specializations. Today’s catalog is not used to invent earlier choices.",
                ),
            );
            return;
        }
        const snapshot = data.program.specializations;
        body.append(
            node(
                "h3",
                { class: "h5 mt-3" },
                `Program publication · ${data.program.academic_year_code} · revision ${data.program.catalog_revision}`,
            ),
            node(
                "p",
                {},
                `Required: ${snapshot.effective.minimum} · Maximum: ${snapshot.effective.maximum}. ${snapshot.effective.minimum === 0 && !Object.values(snapshot.kind_limits || {}).some(rule => rule.minimum > 0) ? "Selection is optional." : "This program requires a selection."}`,
            ),
        );
        body.append(node("p", {}, snapshot.kind_limits == null ? "Curriculum types were not required by this earlier publication." : Object.entries(snapshot.kind_limits).map(([kind, rule]) => `${kind}: ${rule.minimum}–${rule.maximum}`).join(" · ") || "No additional limits by curriculum type."));
        body.append(window.curriculumExclusionSummary(node, snapshot));
        if (!data.can_manage) {
            body.append(
                node(
                    "p",
                    { role: "status" },
                    data.scope.status === "active"
                        ? "Changing selections requires degree-assignment permission and student-record access."
                        : "This pursuit is closed. Its recorded selections and history remain available.",
                ),
            );
            return;
        }
        const selected = new Set(
            preset?.ids ??
                (!data.cohort_changed
                    ? (data.selection?.specializations || []).map(
                          (item) => item.id,
                      )
                    : []),
        );
        const form = node("form", { class: "surface p-3 mt-3" });
        const search = node("input", {
            id: "student-specialization-search",
            type: "search",
            class: "form-control",
            placeholder: "Search code or title",
        });
        const count = node("p", {
            role: "status",
            "aria-live": "polite",
            class: "mt-2",
        });
        const choices = node(
            "fieldset",
            { class: "mb-3" },
            node("legend", { class: "h6" }, "Offered specializations"),
        );
        const list = node("div");
        const controls = node("div", { class: "inline-actions" });
        choices.append(list, controls);
        let offset = 0;
        const updateCount = () => {
            const types = Object.entries(snapshot.kind_limits || {}).map(([kind, rule]) => ({ kind, rule, count: snapshot.offered.filter(choice => selected.has(choice.id) && choice.kind === kind).length }));
            count.textContent = `${selected.size} selected. Required ${snapshot.effective.minimum}; maximum ${snapshot.effective.maximum}. Selections on other pages are preserved. ${types.map(item => `${item.kind}: ${item.count} selected (${item.rule.minimum}–${item.rule.maximum} required/allowed)`).join(" · ")}`;
            const missingMajors = snapshot.offered.filter(choice => selected.has(choice.id) && choice.parent_major && !selected.has(choice.parent_major.id));
            const incompatible = window.curriculumExclusionPairs(snapshot, selected);
            if (incompatible.length) count.textContent += ` ${window.curriculumChoiceLabels.conflict} ${incompatible.join('; ')}`;
            if (missingMajors.length) count.textContent += ` Select required majors for: ${missingMajors.map(choice => choice.code).join(", ")}.`;
            review.disabled = selected.size < snapshot.effective.minimum || selected.size > snapshot.effective.maximum || missingMajors.length > 0 || incompatible.length > 0 || types.some(item => item.count < item.rule.minimum || item.count > item.rule.maximum);
        };
        function show(focus = false) {
            const term = search.value.trim().toLowerCase();
            const matches = snapshot.offered.filter((item) =>
                `${item.code} ${item.title}`.toLowerCase().includes(term),
            );
            const heading = node(
                "p",
                { role: "status", tabindex: "-1" },
                matches.length
                    ? `Choices ${offset + 1}–${Math.min(offset + 20, matches.length)} of ${matches.length}`
                    : "No offered choices match this search.",
            );
            list.replaceChildren(heading);
            for (const choice of matches.slice(offset, offset + 20)) {
                const input = node("input", {
                    id: `student-specialization-${choice.id}`,
                    type: "checkbox",
                    class: "form-check-input",
                    checked: selected.has(choice.id),
                    "aria-describedby": `student-component-kind-${choice.id}`,
                });
                input.addEventListener("change", () => {
                    if (input.checked) selected.add(choice.id);
                    else selected.delete(choice.id);
                    updateCount();
                });
                const row = node(
                    "div",
                    { class: "border-top py-2" },
                    node(
                        "div",
                        { class: "form-check" },
                        input,
                        node(
                            "label",
                            { for: input.id, class: "form-check-label" },
                            `${choice.code} — ${choice.title}`,
                        ),
                    ),
                );
                row.append(node("p", { id: `student-component-kind-${choice.id}`, class: "small mb-1" }, `Curriculum type: ${choice.kind || "not recorded"}. ${window.curriculumMajorText(choice)}`));
                if (choice.description)
                    row.append(
                        node(
                            "details",
                            {},
                            node("summary", {}, `About ${choice.code}`),
                            node(
                                "p",
                                { class: "course-description-text" },
                                choice.description,
                            ),
                        ),
                    );
                list.append(row);
            }
            controls.replaceChildren();
            if (offset)
                controls.append(
                    button("Previous choices", () => {
                        offset -= 20;
                        show(true);
                    }),
                );
            if (offset + 20 < matches.length)
                controls.append(
                    button("More choices", () => {
                        offset += 20;
                        show(true);
                    }),
                );
            if (focus) heading.focus();
        }
        search.addEventListener("input", () => {
            offset = 0;
            show();
        });
        const reason = node("textarea", {
            id: "student-specialization-reason",
            class: "form-control",
            required: true,
            maxlength: "1000",
            rows: "3",
        });
        reason.value = preset?.reason || "";
        const review = node(
            "button",
            { type: "submit", class: "btn btn-primary mt-3" },
            "Review specialization selection",
        );
        form.append(
            node(
                "label",
                { for: search.id, class: "form-label" },
                "Find an offered specialization",
            ),
            search,
            count,
            choices,
            node(
                "label",
                { for: reason.id, class: "form-label" },
                "Reason for this selection change",
            ),
            reason,
            review,
        );
        updateCount();
        show();
        body.append(form);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const draft = {
                    ids: [...selected].sort(),
                    reason: reason.value,
                };
                const prepared = await request(path + "review/", "POST", {
                    revision: data.revision,
                    specialization_ids: draft.ids,
                    reason: draft.reason,
                });
                if (!body.isConnected) return;
                const confirm = openDrawer(
                    "Confirm specialization selection",
                    "REVIEW BEFORE RECORDING",
                );
                confirm.append(
                    button("Revise selection", () =>
                        specializations(studentId, assignment, back, draft, "", backLabel),
                    ),
                    specializationSummary(prepared.before, "Before"),
                    specializationSummary(prepared.after, "After"),
                    node("p", {}, prepared.reason),
                    node(
                        "p",
                        {},
                        "This decision takes effect when confirmed. Earlier selections remain in restricted history. This records curriculum component choices. Their assigned requirements use the shared degree-progress review; this selection does not award a credential.",
                    ),
                    button(
                        "Confirm specialization selection",
                        async () => {
                            await request(path + "commit/", "POST", {
                                review_token: prepared.review_token,
                            });
                            if (confirm.isConnected) {
                                await specializations(
                                    studentId,
                                    assignment,
                                    back,
                                    null,
                                    "Specialization selection recorded.",
                                    backLabel,
                                );
                            }
                        },
                        "btn-primary",
                    ),
                );
            }, review);
        });
    }
    async function specializationHistory(
        path,
        back,
        cursor = null,
        previous = [],
    ) {
        const pendingView = openDrawer("Specialization selection history", "RECORD REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const data = await request(path + "history/", "POST", { cursor });
        if (!pendingView.isConnected) return;
        const body = openDrawer(
            "Specialization selection history",
            "RETAINED DECISIONS",
        );
        body.append(
            button("Back to specializations", back),
            node(
                "p",
                {},
                "These choices and program labels are retained as recorded. Protected reasons and actor details are excluded.",
            ),
        );
        if (!data.items.length)
            body.append(
                node(
                    "p",
                    {},
                    "No specialization decisions have been recorded.",
                ),
            );
        for (const item of data.items) {
            body.append(
                item.kind === "requirements"
                    ? node(
                          "section",
                          {
                              class: "surface p-3 my-3",
                              "aria-label": `Decision ${item.version}`,
                          },
                          node(
                              "h3",
                              { class: "h5" },
                              `Requirements assigned · ${item.specialization.code} — ${item.specialization.title}`,
                          ),
                          node(
                              "p",
                              {},
                              `${item.requirements_name} · Publication ${item.requirements_version}`,
                          ),
                      )
                    : specializationSummary(
                          item.selection,
                          `Decision ${item.version}`,
                      ),
                node(
                    "p",
                    {},
                    `Effective: ${item.effective_at} · Recorded: ${item.recorded_at}`,
                ),
            );
        }
        const navigation = node("div", { class: "inline-actions" });
        if (previous.length)
            navigation.append(
                button("Previous specialization history page", () =>
                    specializationHistory(
                        path,
                        back,
                        previous[previous.length - 1],
                        previous.slice(0, -1),
                    ),
                ),
            );
        if (data.next_cursor)
            navigation.append(
                button("Next specialization history page", () =>
                    specializationHistory(path, back, data.next_cursor, [
                        ...previous,
                        cursor,
                    ]),
                ),
            );
        body.append(navigation);
    }
    async function specializationRequirements(base, choice, back, notice = "") {
        const pendingView = openDrawer("Specialization requirements", "RECORD REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const path = `${base}${choice.id}/requirements/`;
        const data = await request(path);
        if (!pendingView.isConnected) return;
        const body = openDrawer(
            "Specialization requirements",
            "RETAINED STUDENT REQUIREMENTS",
        );
        const reopen = (message = "") =>
            specializationRequirements(base, choice, back, message);
        body.append(
            node("h3", { class: "h5" }, `${choice.code} — ${choice.title}`),
            button("Back to specialization choices", back),
            node(
                "p",
                {},
                "Assign an exact published requirements version. Later publications do not replace it. Degree requirements, earned work and financial records stay connected to their existing decisions.",
            ),
        );
        if (notice)
            body.append(
                node(
                    "p",
                    { role: "status", class: "alert alert-success" },
                    notice,
                ),
            );
        if (data.cohort_changed)
            body.append(
                node(
                    "p",
                    { role: "alert", class: "alert alert-warning" },
                    "The cohort changed after this assignment. Earlier requirements remain retained. Review the specialization choices against the current cohort before assigning new requirements.",
                ),
            );
        if (data.selection)
            body.append(
                node(
                    "p",
                    { class: "fw-semibold" },
                    `${data.selection.requirements_name} · Assigned publication ${data.selection.requirements_version}`,
                ),
                button("Inspect assigned requirements", () =>
                    ui
                        .degreeAudit()
                        .inspectRequirements(data.requirements, reopen),
                ),
                button("Review specialization progress", () =>
                    ui.degreeAudit().specializationProgress(path, reopen),
                ),
                button("Specialization exceptions", () =>
                    ui.degreeAudit().specializationExceptions(path, reopen),
                ),
            );
        else
            body.append(
                node(
                    "p",
                    { role: "status" },
                    "No requirements publication has been assigned to this specialization.",
                ),
            );
        if (data.can_manage)
            body.append(
                button(
                    "Choose a requirements publication",
                    () => requirementVersions(path, reopen),
                    "btn-primary",
                ),
            );
        else
            body.append(
                node(
                    "p",
                    {},
                    "A new assignment needs an active pursuit, current cohort selection and degree-assignment permission.",
                ),
            );
    }
    async function requirementVersions(
        path,
        back,
        cursor = null,
        previous = [],
        reason = "",
    ) {
        const pendingView = openDrawer("Choose specialization requirements", "RECORD REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const data = await request(path + "choices/", "POST", { cursor });
        if (!pendingView.isConnected) return;
        const body = openDrawer(
            "Choose specialization requirements",
            "EXACT PUBLISHED VERSION",
        );
        body.append(
            node(
                "h3",
                { class: "h5" },
                `${data.specialization.code} — ${data.specialization.title}`,
            ),
            button("Back to assigned requirements", back),
        );
        const input = node("textarea", {
            id: "specialization-requirement-reason",
            class: "form-control",
            maxlength: "1000",
            rows: "3",
            required: true,
        });
        input.value = reason;
        body.append(
            node(
                "label",
                { for: input.id, class: "form-label" },
                "Reason for assigning these requirements",
            ),
            input,
        );
        if (!data.items.length)
            body.append(
                node(
                    "p",
                    { role: "status" },
                    "No requirements are published for this specialization and academic year. A catalog author can build and publish them from Program specializations.",
                ),
            );
        for (const version of data.items) {
            const card = node(
                "section",
                { class: "surface p-3 my-3" },
                node(
                    "h3",
                    { class: "h5" },
                    `${version.name} · Publication ${version.version}`,
                ),
                node("p", {}, version.assignment_note),
            );
            if (version.assignable)
                card.append(
                    button(
                        `Review publication ${version.version}`,
                        async () => {
                            if (!input.reportValidity()) return;
                            const note = input.value;
                            const reviewed = await request(
                                path + "review/",
                                "POST",
                                {
                                    revision: data.revision,
                                    template_id: data.template_id,
                                    requirements_version_id: version.version_id,
                                    reason: note,
                                },
                            );
                            if (!body.isConnected) return;
                            const restore = () =>
                                requirementVersions(
                                    path,
                                    back,
                                    cursor,
                                    previous,
                                    note,
                                );
                            function showReview() {
                                const confirm = openDrawer(
                                    "Confirm specialization requirements",
                                    "REVIEW BEFORE RECORDING",
                                );
                                confirm.append(
                                    node(
                                        "h3",
                                        { class: "h5" },
                                        reviewed.requirements.definition.name,
                                    ),
                                    node(
                                        "p",
                                        {},
                                        `${data.specialization.code} — ${data.specialization.title} · Publication ${reviewed.requirements.version}`,
                                    ),
                                    node(
                                        "p",
                                        {},
                                        reviewed.before
                                            ? `Previously assigned: ${reviewed.before.requirements_name} · Publication ${reviewed.before.requirements_version}`
                                            : "No earlier requirements publication is assigned.",
                                    ),
                                    node("p", {}, reviewed.reason),
                                    node(
                                        "p",
                                        {},
                                        "Confirm within 20 minutes. This records the selected requirements; combined degree and specialization allocation remains in development.",
                                    ),
                                    button(
                                        "Inspect reviewed requirements",
                                        () =>
                                            ui
                                                .degreeAudit()
                                                .inspectRequirements(
                                                    reviewed.requirements,
                                                    showReview,
                                                ),
                                    ),
                                    button(
                                        "Revise requirements assignment",
                                        restore,
                                    ),
                                    button(
                                        "Confirm requirements assignment",
                                        async () => {
                                            await request(
                                                path + "commit/",
                                                "POST",
                                                {
                                                    review_token:
                                                        reviewed.review_token,
                                                },
                                            );
                                            if (confirm.isConnected)
                                                await back(
                                                    "Requirements assignment recorded.",
                                                );
                                        },
                                        "btn-primary",
                                    ),
                                );
                                confirm.querySelector("h3").tabIndex = -1;
                                confirm.querySelector("h3").focus();
                            }
                            showReview();
                        },
                    ),
                );
            body.append(card);
        }
        const navigation = node("div", { class: "inline-actions" });
        if (previous.length)
            navigation.append(
                button("Previous requirements page", () =>
                    requirementVersions(
                        path,
                        back,
                        previous.at(-1),
                        previous.slice(0, -1),
                        input.value,
                    ),
                ),
            );
        if (data.next_cursor)
            navigation.append(
                button("Next requirements page", () =>
                    requirementVersions(
                        path,
                        back,
                        data.next_cursor,
                        [...previous, cursor],
                        input.value,
                    ),
                ),
            );
        body.append(navigation);
    }
    return { student, specializations };
};
