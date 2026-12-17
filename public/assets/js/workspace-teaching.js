/* Paged teaching tools. Each read and download is authorized again on the server. */
window.createWorkspaceTeaching = function (ui) {
    "use strict";
    const {
        node,
        request,
        requestFile,
        task,
        buildForm,
        formData,
        openDrawer,
        openRecord,
        table,
        badge,
        flow,
        recordSummary,
    } = ui;
    const calculationUi = () => window.createGradebookCalculation({ node, labels: ui.categoryRuleLabels });
    const validReference = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const status = (value) =>
        ({
            A: "Staff registered",
            N: "Self registered",
            D: "Dropped",
            W: "Withdrawn",
            C: "Cancelled",
        })[value] || value;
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
    const area = (title) =>
        node("section", { class: "record-section", "aria-label": title }, node("h3", {}, title));
    const quantityReview = (quantities, reviewed = true) => {
        const value = (milli) => (milli == null ? "Unknown" : String(Number(milli) / 1000));
        return node(
            "section",
            { "aria-label": "Withdrawn credit quantities" },
            node(
                "h3",
                { class: "h6" },
                reviewed ? "Reviewed credit quantities" : "Recorded credit quantities",
            ),
            recordSummary([
                ["Attempted credits", value(quantities.attempted_milli)],
                [
                    "Earned credits",
                    reviewed ? `${value(quantities.completed_milli)} → 0` : value(quantities.completed_milli),
                ],
                [
                    "GPA quality points",
                    reviewed
                        ? `${value(quantities.grade_points_milli)} → ${value(quantities.expected_grade_points_milli)}`
                        : value(quantities.grade_points_milli),
                ],
            ]),
        );
    };
    const unitReview = (summary) =>
        node(
            "section",
            { "aria-label": "Credit-unit correction" },
            node("h3", { class: "h6" }, "Reviewed credit units"),
            recordSummary(
                [
                    ["Attempted credits", "attempted_milli"],
                    ["Earned credits", "completed_milli"],
                    ["GPA quality points", "grade_points_milli"],
                ].map(([label, key]) => [
                    label,
                    `${Number(summary[`previous_${key}`]) / 1000} → ${Number(summary[key]) / 1000}`,
                ]),
            ),
            node(
                "p",
                { class: "alert alert-info" },
                "The original course definition, registration and charges stay unchanged. Review any financial adjustment separately. Earlier academic values remain in history.",
            ),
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
    let certification = null;
    const rosterFilters = new Map();
    let worksheet = null;
    const gradeLabels = ui.gradeDecisionLabels;
    let gradeConfirmation = null;
    const canLeave = () => !(gradeConfirmation?.controls.pending
        && window.privateWorkflowActive(gradeConfirmation.root)) && (worksheet?.canLeave() ?? true);
    const decisionControls = root => window.createPrivateDecisionControls({
        node, task, root, status: node("p", { role: "status", tabindex: "-1", "aria-live": "polite" }),
        onDenied: () => {
            rosterFilters.clear();
            ui.studentPrivacy.invalidate(root, { retiredTitle: gradeLabels.record_unavailable });
        },
    });
    function protectGradeConfirmation(root) {
        const controls = decisionControls(root);
        gradeConfirmation = { root, controls };
        controls.protect();
        return controls;
    }
    async function readAfterGrade(run) {
        try { return await run(); }
        catch (error) {
            // Acceptance preceded this read; a read conflict cannot unlock a replacement command.
            if (![401, 403, 404].includes(error.status)) error.status = 503;
            throw error;
        }
    }
    const classWorksheet = () => worksheet ??= window.createTeachingWorksheet({
        ...ui,
        onAccessLost: () => rosterFilters.clear(),
    });
    const gradeAssignment = (id, row, back) => classWorksheet().assignment(id, row, back);
    const takeAttendance = (row, back) => classWorksheet().attendance(row, back);
    const finalGradeSheet = (row, back, search) => classWorksheet().finalGrades(row, back, search);

    async function pages(container, fetchPage, render) {
        let source = { after: "", previous: [] }, currentPage = null, pending = false, failed = null;
        const labels = ui.gradeDecisionLabels;
        const information = node("p", {
            class: "form-text",
            role: "status",
            "aria-live": "polite",
            tabindex: "-1",
        });
        const content = node("div");
        const action = (label, run) => node("button", {
            type: "button", class: "btn btn-outline-primary", onclick: () => task(run),
        }, label);
        const previous = action("Previous page", () =>
            load({ after: source.previous.at(-1), previous: source.previous.slice(0, -1) }));
        const next = action("Next page", () =>
            load({ after: currentPage.next_after, previous: [...source.previous, source.after] }));
        const retry = action(labels.page_retry, () => load(failed));
        const keep = action(labels.page_keep, () => {
            failed = null;
            showPageCount();
            sync();
            information.focus();
        });
        container.append(information, content, node("div", { class: "inline-actions mt-3" }, previous, next, retry, keep));
        function sync() {
            previous.disabled = pending || !!failed || !source.previous.length;
            next.disabled = pending || !!failed || !currentPage?.next_after;
            retry.hidden = !failed;
            keep.hidden = !failed || !currentPage;
            content.inert = pending || !!failed;
        }
        function showPageCount() {
            information.setAttribute("role", "status");
            information.textContent = `${currentPage.items.length} records on this page.${currentPage.next_after ? " More are available." : ""}`;
        }
        async function load(target) {
            if (pending || !target || !window.privateWorkflowActive(container)) return null;
            const focusPage = [previous, next, retry].includes(document.activeElement);
            pending = true;
            failed = null;
            sync();
            content.setAttribute("aria-busy", "true");
            try {
                const page = await fetchPage(target.after);
                if (!page || !window.privateWorkflowActive(container)) return null;
                const nextContent = await render(page, target.after);
                if (!window.privateWorkflowActive(container)) return null;
                source = target;
                currentPage = page;
                content.replaceChildren(nextContent);
                showPageCount();
                if (focusPage && (container.contains(document.activeElement) || document.activeElement === document.body)) {
                    information.focus();
                }
                return page;
            } catch (error) {
                if (!window.privateWorkflowActive(container)) return null;
                if ([401, 403, 404].includes(error.status)) {
                    currentPage = null;
                    source = { after: "", previous: [] };
                    content.replaceChildren();
                    information.textContent = labels.page_read_denied;
                } else {
                    if (!currentPage) throw error;
                    failed = target;
                    information.textContent = labels.page_read_failed;
                }
                information.setAttribute("role", "alert");
                information.focus();
                return null;
            } finally {
                pending = false;
                content.removeAttribute("aria-busy");
                sync();
            }
        }
        return load(source);
    }
    async function section(body, row, sectionName) {
        const back = () => openRecord(sectionName, row);
        if (sectionName === "teaching")
            body.append(
                recordSummary([
                    ["Section", row.code],
                    ["Course", row.course_title || row.course_code],
                    ["Term", row.term_code],
                    ["Seat capacity", row.capacity],
                ]),
            );
        else if (row.term_code)
            body.append(
                node(
                    "p",
                    { class: "form-text" },
                    [row.course_title || row.course_code, row.term_code].filter(Boolean).join(" · "),
                ),
            );
        const panel = area("Section roster");
        body.append(panel);
        const filters = rosterFilters.get(row.id) || { search: "", grade_status: "all" };
        rosterFilters.delete(row.id);
        rosterFilters.set(row.id, filters);
        if (rosterFilters.size > 20) rosterFilters.delete(rosterFilters.keys().next().value);
        const searchId = `roster-search-${row.id}`,
            statusId = `roster-status-${row.id}`;
        const search = node("input", {
            id: searchId,
            type: "search",
            class: "form-control",
            maxlength: 80,
            value: filters.search,
        });
        const gradeStatus = node(
            "select",
            { id: statusId, class: "form-select" },
            node("option", { value: "all" }, "All registrations"),
            node("option", { value: "active" }, "Active registrations"),
        );
        const controls = node(
            "form",
            { class: "record-form mb-3", "aria-label": "Find roster students" },
            node("label", { for: searchId, class: "form-label" }, "Student name or institutional ID"),
            search,
            node("label", { for: statusId, class: "form-label" }, "Roster view"),
            gradeStatus,
        );
        const apply = node("button", { type: "submit", class: "btn btn-primary" }, "Apply filters");
        controls.append(apply);
        panel.append(controls);
        const results = node("div");
        panel.append(results);
        const assignments = area("Assignments");
        let gradingAccess;
        function retireRoster() {
            if (!window.privateWorkflowActive(panel)) return;
            const message = node("p", { role: "alert", tabindex: "-1" }, ui.privacyLabels.denied);
            const retry = ["needs_grade", "graded"].includes(filters.grade_status);
            filters.search = "";
            rosterFilters.delete(row.id);
            panel.replaceChildren(message);
            assignments.remove();
            if (retry) panel.append(button("Show all registrations", back));
            message.focus();
        }
        async function sectionPage(context, data, source) {
            try {
                const result = await request(`/sis/ui/context/${context}/${row.id}/`, "POST", data);
                if (!window.privateWorkflowActive(source)) return null;
                if (context === "roster") {
                    if (!window.matchesTeachingRoster(result, row.id, data)) {
                        retireRoster();
                        return null;
                    }
                    gradingAccess ??= result.can_grade;
                    if (gradingAccess !== result.can_grade) {
                        retireRoster();
                        return null;
                    }
                }
                return result;
            } catch (error) {
                if (!window.privateWorkflowActive(source)) return null;
                if (![401, 403, 404].includes(error.status)) throw error;
                retireRoster();
                return null;
            }
        }
        function rosterActions(student, grading, privacy) {
            const actions = node("div", { class: "inline-actions" });
            if (grading && ["A", "N"].includes(student.status)) {
                actions.append(button("Grade & attendance", () => studentRecord(row, student, back)));
            }
            if (privacy) actions.append(privacy.button(student.student_id, `${student.given_name} ${student.family_name}`));
            return actions.children.length ? actions : "—";
        }
        async function loadRoster() {
            const selected = { ...filters };
            const listing = node("div");
            const privacy = window.createStudentPrivacyChecks(ui, listing, source =>
                window.privateWorkflowActive(source) && !source.querySelector("[inert]"));
            if (privacy) listing.append(privacy.panel);
            let rosterGeneration = 0;
            async function exportRoster(page, after, active) {
                if (!active()) return;
                try {
                    await requestFile(`/sis/ui/exports/roster/${row.id}/`, {
                        after, ...selected, export_revision: page.export_revision,
                    }, "section-roster.csv", { active });
                } catch (error) {
                    if (!active()) return;
                    if ([401, 403, 404].includes(error.status)) return retireRoster();
                    if (error.status !== 409) throw error;
                    privacy?.clear();
                    const message = node("p", { role: "alert", tabindex: "-1" }, gradeLabels.roster_changed);
                    listing.replaceChildren(message, button(gradeLabels.roster_reload, loadRoster));
                    message.focus();
                }
            }
            function downloadButton(page, after) {
                const trigger = button("Export roster page", () => {
                    const generation = rosterGeneration;
                    const active = () => generation === rosterGeneration && window.privateWorkflowActive(trigger)
                        && !trigger.closest("[inert]");
                    return exportRoster(page, after, active);
                },
                    "btn-outline-secondary btn-sm");
                return trigger;
            }
            const viewLabels = {
                all: "All registrations",
                active: "Active registrations",
                needs_grade: "Not yet graded",
                graded: "Graded",
            };
            results.replaceChildren(
                node(
                    "p",
                    { class: "form-text", role: "status" },
                    `Applied: ${selected.search ? `${selected.search} · ` : ""}${viewLabels[selected.grade_status]}`,
                ),
                listing,
            );
            return pages(
                listing,
                (after) => {
                    rosterGeneration++;
                    privacy?.clear();
                    return sectionPage("roster", { after, ...selected }, listing);
                },
                (page, after) =>
                    node(
                        "div",
                        {},
                        node(
                            "div",
                            { class: "record-list-actions" },
                            downloadButton(page, after),
                        ),
                        node("p", { class: "form-text" }, gradeLabels.roster_private),
                        page.items.length
                            ? grid(
                                  ["Student", "Institutional ID", "Registration", "Final grade", "Action"],
                                  page.items.map((student) => [
                                      `${student.given_name} ${student.family_name}`,
                                      student.institutional_id,
                                      status(student.status),
                                      student.basis === 'audit'
                                          ? JSON.parse(document.getElementById('workspace-config').textContent).course_auditing_labels.auditor
                                          : student.grade_code || "—",
                                      rosterActions(student, page.can_grade, privacy),
                                  ]),
                                  "Section roster",
                              )
                            : node(
                                  "p",
                                  { class: "muted-text mt-3" },
                                  "No students match this roster view. Adjust the search or filters to see other registrations.",
                              ),
                    ),
            );
        }
        controls.addEventListener("submit", (event) => {
            event.preventDefault();
            if (!controls.reportValidity()) return;
            filters.search = search.value.trim();
            filters.grade_status = gradeStatus.value;
            task(loadRoster, apply);
        });
        const first = await loadRoster();
        if (!first || !body.isConnected) return;
        if (first.can_grade) {
            controls.append(node("p", { class: "form-text" }, "Grade views include active registrations."));
            gradeStatus.append(
                node("option", { value: "needs_grade" }, "Not yet graded"),
                node("option", { value: "graded" }, "Graded"),
            );
        }
        gradeStatus.value = filters.grade_status;
        if (!first.can_grade) return;
        panel.querySelector("h3").after(
            node(
                "div",
                { class: "inline-actions mb-3" },
                button("Take attendance", () => takeAttendance(row, back), "btn-primary"),
                button("Final-grade worksheet", () => finalGradeSheet(row, back, filters.search)),
                ui.actionMenu("Class actions", [
                    {heading:"Review & certification"},
                    button("Review ungraded", () => gradeQueue(row, back, filters.search)),
                    ...(ui.can("sis:gradebook:certify") ? [button(JSON.parse(document.getElementById("grade-certification-labels").textContent).title, () => {
                        certification ??= window.createGradeCertification(ui);
                        return certification.open(row, back);
                    })] : []),
                    {divider:true},
                    {heading:"Section setup"},
                    button("Section contact hours", () => window.createSectionContactHours(ui).open(row, back, false)),
                ], {context:"More class actions",icon:"sliders"}),
            ),
        );
        body.append(assignments);
        assignments.append(node("div", {class:"inline-actions",role:"group","aria-label":"Assignment tasks"},
            button("Add assignment", () => assignmentForm(null, row, back), "btn-primary"),
            button("Gradebook setup", () => calculationSetup(row, back)),
        ));
        await pages(
            assignments,
            (after) => sectionPage("assignments", { after }, assignments),
            (page) =>
                page.items.length
                    ? grid(
                          ["Assignment", "Possible points", "Bonus limit", "Due", "Action"],
                          page.items.map((item) => [
                              item.possible_hundredths === 0 ? `${item.title} · Bonus only` : item.title,
                              item.possible_hundredths === 0
                                  ? "No base points"
                                  : Number(item.possible_hundredths) / 100,
                              Number(item.bonus_hundredths || 0) / 100,
                              item.due_on,
                              node(
                                  "div",
                                  { class: "inline-actions" },
                                  button(
                                      "Grade assignment",
                                      () => gradeAssignment(item.id, row, back),
                                      "btn-primary btn-sm",
                                  ),
                                  button(
                                      "Edit assignment",
                                      () => editAssignment(item.id, back),
                                      "btn-outline-secondary btn-sm",
                                  ),
                              ),
                          ]),
                          "Assignments",
                      )
                    : node("p", { class: "muted-text mt-3" }, "Add an assignment to begin recording scores."),
        );
    }
    async function calculationSetup(row, back) {
        const body = openDrawer("Gradebook setup", `${row.code} · Coursework calculation`);
        const setup = await request(`/sis/sections/${row.id}/gradebook/calculation/`);
        if (!body.isConnected) return;
        const mode = node(
            "select",
            { class: "form-select", id: "gradebook-mode" },
            node("option", { value: "points" }, "Total points"),
            node("option", { value: "weighted" }, "Assignment weights"),
            node("option", { value: "category" }, "Category weights"),
        );
        mode.value = setup.mode;
        const status = node("p", {
            class: "form-text",
            role: "status",
            "aria-live": "polite",
            id: "gradebook-weight-help",
        });
        const fields = node("fieldset", {}, node("legend", { class: "h6" }, "Assignment weights"));
        const inputs = [];
        const equal = button(
            "Equal weights",
            () => {
                const regular = inputs.filter(([, , bonusOnly]) => !bonusOnly);
                if (!regular.length) return;
                const base = Math.floor(10000 / regular.length);
                const remainder = 10000 % regular.length;
                regular.forEach(([, input], index) => {
                    input.value = ((base + (index < remainder ? 1 : 0)) / 100).toFixed(2);
                });
                update();
            },
            "btn-outline-secondary btn-sm mb-3",
        );
        equal.disabled = !setup.assignments.some((a) => a.possible_hundredths !== 0);
        fields.append(equal);
        const weightGrid = node("div", { class: "row g-3" });
        fields.append(weightGrid);
        for (const assignment of setup.assignments) {
            const id = `weight-${assignment.id}`;
            const input = node("input", {
                id,
                type: "number",
                class: "form-control",
                min: "0",
                max: "100",
                step: "0.01",
                required: true,
                "aria-describedby": "gradebook-weight-help",
            });
            input.value = ((setup.weights[assignment.id] || 0) / 100).toFixed(2);
            const bonusOnly = assignment.possible_hundredths === 0;
            inputs.push([assignment.id, input, bonusOnly]);
            weightGrid.append(
                node(
                    "div",
                    { class: "col-md-6" },
                    node(
                        "label",
                        { for: id, class: "form-label" },
                        `${assignment.title} · ${bonusOnly ? "Bonus percentage points" : "Weight %"}`,
                    ),
                    input,
                ),
            );
        }
        const policyEditor = calculationUi().policyEditor(setup);
        const categoryEditor = calculationUi()
            .editor(setup.assignments, setup.categories || [], update);
        const form = node(
            "form",
            {},
            node(
                "p",
                { class: "form-text" },
                "Choose total points, individual assignment weights or category weights. Zero-weight and unassigned work is excluded from weighted calculations. Official final grades stay unchanged.",
            ),
            node("label", { for: "gradebook-mode", class: "form-label" }, "Calculate using"),
            mode,
            status,
            fields,
            categoryEditor.element,
            policyEditor.element,
        );
        const save = node("button", { type: "submit", class: "btn btn-primary" }, "Save setup");
        form.append(node("div", { class: "inline-actions" }, save, button("Back to section", back)));
        function update() {
            const weighted = mode.value === "weighted";
            const category = mode.value === "category";
            categoryEditor.setEnabled(category);
            fields.hidden = !weighted;
            let total = 0,
                bonusTotal = 0;
            for (const [, input, bonusOnly] of inputs) {
                input.disabled = !weighted;
                if (bonusOnly) bonusTotal += Math.round(Number(input.value) * 100);
                else total += Math.round(Number(input.value) * 100);
            }
            const groups = categoryEditor.serialize();
            const empty = groups.filter((c) => c.weight_hundredths > 0 && !c.assignments.length).length;
            status.textContent = category
                ? `Assigned ${(groups.reduce((sum, c) => sum + c.weight_hundredths, 0) / 100).toFixed(2)}% of 100%. Use unique names and whole drop counts from 0 to 499. ${empty} positive-weight ${empty === 1 ? "category has" : "categories have"} no assignments.`
                : weighted
                  ? `Assigned ${(total / 100).toFixed(2)}% of 100% regular weights. Bonus-only limits add up to ${(bonusTotal / 100).toFixed(2)} percentage points, separately. Ungraded bonus work never lowers the average; combined bonus limits cannot exceed 100 points.`
                  : "Regular work supplies possible points. Bonus-only work adds earned points without a denominator or missing-work penalty.";
            save.disabled =
                (weighted && (total !== 10000 || bonusTotal > 10000 || !inputs.length)) ||
                (category && !categoryEditor.valid());
        }
        mode.addEventListener("change", update);
        inputs.forEach(([, input]) => input.addEventListener("input", update));
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            if (!form.reportValidity() || save.disabled) return;
            const weights =
                mode.value === "weighted"
                    ? Object.fromEntries(
                          inputs.map(([id, input]) => [id, Math.round(Number(input.value) * 100)]),
                      )
                    : {};
            task(async () => {
                await request(`/sis/sections/${row.id}/gradebook/calculation/`, "POST", {
                    mode: mode.value,
                    weights,
                    revision: setup.revision,
                    grade_policy: policyEditor.serialize(),
                    grade_policy_scope: policyEditor.scope(),
                    categories: mode.value === "category" ? categoryEditor.serialize() : [],
                });
                if (body.isConnected) await back();
            }, save);
        });
        update();
        body.append(form);
    }
    async function editAssignment(id, back) {
        const loading = openDrawer("Edit assignment", "COURSEWORK");
        loading.append(node("p", { role: "status" }, "Loading assignment…"));
        const record = await request(`/sis/assignments/${id}/`);
        if (!loading.isConnected) return;
        await assignmentForm(record, { id: record.section_id }, back);
    }
    async function assignmentForm(record, section, back) {
        const form = await flow(
            record ? "Save assignment" : "Add assignment",
            [
                ["title", "Assignment title"],
                [
                    "assignment_kind",
                    "Assignment type",
                    "choice",
                    [
                        { value: "regular", label: "Regular assignment" },
                        { value: "bonus", label: "Bonus-only assignment" },
                    ],
                ],
                ["possible_hundredths", "Possible points", "hundredths"],
                ["bonus_hundredths", "Bonus limit", "hundredths", "", false],
                ["due_on", "Due on", "date"],
            ],
            record ? `/sis/assignments/${record.id}/edit/` : `/sis/sections/${section.id}/assignments/`,
            ({ assignment_kind, ...data }) => ({
                ...data,
                ...(assignment_kind === "bonus" ? { possible_hundredths: 0 } : {}),
                ...(record ? { revision: record.revision } : {}),
            }),
            back,
            {
                ...(record || {}),
                assignment_kind: record?.possible_hundredths === 0 ? "bonus" : "regular",
                possible_hundredths: record ? Number(record.possible_hundredths) / 100 : 100,
                bonus_hundredths: Number(record?.bonus_hundredths || 0) / 100,
            },
            "Regular assignments have base possible points. A bonus raises the score limit without adding possible points to the average. Bonus-only work has no base points and never lowers the average. The combined limit cannot be below a recorded mark. Official final grades are recorded separately.",
            { layout: "teaching_assignment" },
        );
        if (!form.isConnected) return;
        const kind = form.elements.assignment_kind;
        const possible = form.elements.possible_hundredths;
        const bonus = form.elements.bonus_hundredths;
        const help = node("p", {
            id: "assignment-points-help",
            class: "form-text",
            role: "status",
        });
        possible.setAttribute("aria-describedby", help.id);
        bonus.setAttribute("aria-describedby", help.id);
        form.append(help);
        let regularPoints = Number(possible.value) > 0 ? possible.value : "100";
        function update() {
            const onlyBonus = kind.value === "bonus";
            if (onlyBonus && Number(possible.value) > 0) regularPoints = possible.value;
            possible.readOnly = onlyBonus;
            possible.min = onlyBonus ? "0" : "0.01";
            possible.value = onlyBonus ? "0" : regularPoints;
            bonus.min = onlyBonus ? "0.01" : "0";
            bonus.required = onlyBonus;
            bonus.setAttribute("aria-required", String(onlyBonus));
            help.textContent = onlyBonus
                ? "Enter the maximum bonus points. This optional work adds no possible points or missing-work penalty. In Gradebook setup, place it with regular work in a category, or set its separate bonus percentage-point limit for assignment weights."
                : "Possible points set the denominator. An optional bonus extends the earned-score limit. Changing base points changes existing percentages. Before converting weighted work to another type, set its weight to zero and rebalance regular weights in Gradebook setup.";
        }
        kind.addEventListener("change", update);
        update();
    }

    async function gradeQueue(sectionRow, back, search = "", after = null) {
        const body = openDrawer("Final-grade queue", "INDIVIDUAL ACADEMIC REVIEWS", { skipPrivacy: true });
        body.append(
            button("Back to roster", back, "btn-link"),
            node("p", { role: "status" }, "Finding the next active registration without a final grade…"),
        );
        const filter = { search, grade_status: "needs_grade", after };
        let page;
        try {
            page = await request(`/sis/ui/context/roster/${sectionRow.id}/`, "POST", filter);
            if (!window.privateWorkflowActive(body)) return;
            if (!window.matchesTeachingRoster(page, sectionRow.id, filter) || !page.can_grade) {
                throw Object.assign(new Error(), { status: 403 });
            }
        } catch (error) {
            if (!window.privateWorkflowActive(body)) return;
            if (![401, 403, 404].includes(error.status)) throw error;
            const unavailable = node("p", { role: "alert", tabindex: "-1" }, gradeLabels.worksheet_denied);
            body.replaceChildren(unavailable, button("Back to roster", back, "btn-link"));
            unavailable.focus();
            return;
        }
        const student = page.items[0];
        if (!student) {
            body.replaceChildren(
                node(
                    "p",
                    { role: "status" },
                    "End of this pass. Skipped or newly registered students may still need review.",
                ),
                node(
                    "p",
                    { class: "form-text" },
                    search ? `Applied roster search: ${search}` : "Using the full section roster.",
                ),
                button("Restart queue", () => gradeQueue(sectionRow, back, search)),
                button("Back to roster", back, "btn-link"),
            );
            return;
        }
        await recordFinalGrade(sectionRow, student, back, null, null, {
            search,
            next: () => gradeQueue(sectionRow, back, search, student.id),
        });
    }

    async function recordFinalGrade(
        sectionRow,
        student,
        back,
        assignment = null,
        draft = null,
        queue = null,
        observedChoices = null,
    ) {
        const identity = () =>
            recordSummary([
                ["Student", `${student.given_name} ${student.family_name}`],
                ["Institutional ID", student.institutional_id],
                ["Section", sectionRow.code || "Selected section"],
                ...(sectionRow.course_code ? [["Course", sectionRow.course_code]] : []),
            ]);
        function appendContext(container) {
            container.append(identity());
            if (queue)
                container.append(
                    node(
                        "p",
                        { class: "form-text" },
                        queue.search
                            ? `Applied roster search: ${queue.search}`
                            : "Using the full section roster.",
                    ),
                    node(
                        "p",
                        { class: "form-text" },
                        "Each student needs a separate confirmation. Grades and coursework choices are not carried forward.",
                    ),
                    button("Skip student", queue.next),
                );
            container.append(button(queue ? "Back to roster" : "Back to record", back, "btn-link"));
        }
        const loading = openDrawer("Review final grade", "ACADEMIC RECORD", { studentId: student.student_id });
        appendContext(loading);
        loading.append(node("p", { role: "status" }, "Loading grading context…"));
        const choicesPath = `/sis/sections/${sectionRow.id}/students/${student.student_id}/grade-choices/`;
        const requestChoices = () => request(choicesPath, "POST", {
            enrollment_id: student.id,
            ...(assignment ? { assignment_id: assignment } : {}),
        });
        const readChoices = async () => {
            try { return await requestChoices(); }
            catch (error) {
                if (error.status === 409) return { enrollment_id: null };
                throw error;
            }
        };
        const choices = observedChoices ?? await decisionControls(loading).guard(readChoices);
        if (!window.privateWorkflowActive(loading)) return;
        if (!student.id || choices.enrollment_id !== student.id) {
            const notice = node("p", { role: "alert", tabindex: "-1" }, gradeLabels.registration_changed);
            loading.replaceChildren(
                identity(), notice,
                ...(queue ? [button("Skip student", queue.next)] : []),
                button(queue ? "Back to roster" : "Back to record", back, "btn-link"),
            );
            notice.focus();
            return;
        }
        if (choices.auditing) {
            const labels = JSON.parse(document.getElementById('workspace-config').textContent).course_auditing_labels;
            loading.replaceChildren(identity(), node('p', { role: 'status', class: 'alert alert-info' }, labels.no_grade),
                ...(queue ? [button('Next student', queue.next)] : []), button('Back to roster', back, 'btn-link'));
            return;
        }
        if (queue && choices.posted) {
            loading.replaceChildren(
                identity(),
                node(
                    "p",
                    { role: "status" },
                    "This record already has an official grade. The queue will not change it.",
                ),
                button("Next student", queue.next),
                button("Back to roster", back, "btn-link"),
            );
            return;
        }
        if (choices.needs_assignment) {
            const body = openDrawer("Choose grading program", "STUDENT PROGRAM CONTEXT", { studentId: student.student_id });
            body.append(identity());
            if (queue) body.append(button("Skip student", queue.next));
            const key = "grade-pursuit-choice";
            const select = node(
                "select",
                { id: key, class: "form-select" },
                node("option", { value: "" }, "Choose the applicable program"),
            );
            for (const pursuit of choices.pursuits)
                select.append(node("option", { value: pursuit.id }, `${pursuit.code} · ${pursuit.title}`));
            body.append(
                node(
                    "p",
                    {},
                    "This student pursues programs with different grading scales. Choose the program for this academic record.",
                ),
                node("label", { for: key, class: "form-label" }, "Program pursuit"),
                select,
                button("Use selected program", async () => {
                    if (!select.value) throw new Error("Choose the applicable program.");
                    await recordFinalGrade(sectionRow, student, back, select.value, null, queue);
                }),
                button("Back to roster", back, "btn-link"),
            );
            return;
        }
        if (!choices.items.length) {
            loading.replaceChildren(
                identity(),
                node(
                    "p",
                    { role: "status" },
                    "Catalog staff must publish the applicable grading scale before a grade can be recorded.",
                ),
                button(queue ? "Back to roster" : "Back to record", back, "btn-link"),
            );
            if (queue) loading.append(button("Skip student", queue.next));
            return;
        }
        const body = openDrawer(
            choices.missing_withdrawal_grade
                ? "Resolve withdrawn grade"
                : choices.posted
                  ? "Correct final grade"
                  : "Record final grade",
            "ACADEMIC RECORD",
            { studentId: student.student_id },
        );
        appendContext(body);
        body.append(
            recordSummary([
                [
                    "Final grade",
                    choices.current_grade_code ||
                        (choices.missing_withdrawal_grade ? "Unknown definition" : "Not graded"),
                ],
                ...(!choices.withdrawal_grade_correction
                    ? [["Actual completion date", choices.completed_on || "Unknown"]]
                    : []),
                ...(choices.can_record_academic_period
                    ? [["Recorded academic period start", choices.academic_on || "Unknown"]]
                    : []),
            ]),
        );
        const related = node("div", {
            class: "inline-actions",
            role: "group",
            "aria-label": "Related academic reviews",
        });
        if (ui.can('sis:student:read')) related.append(button(ui.ceuLabels?.earned_title || 'Earned CEUs',
            () => window.createEarnedCeus({ node, request, task, openDrawer, invalidate: ui.studentPrivacy.invalidate, labels: ui.ceuLabels })
                .open(student.student_id, sectionRow.id, choices.enrollment_id,
                    () => recordFinalGrade(sectionRow, student, back, assignment, null, queue))));
        if (choices.can_accept_course || choices.can_correct_course)
            related.append(
                button(
                    choices.can_correct_course ? "Correct awarded course" : "Review course publication",
                    () =>
                        coursePublication(sectionRow, student, choices, () =>
                            recordFinalGrade(sectionRow, student, back, assignment, null, queue),
                        ),
                ),
            );
        if (
            choices.posted &&
            choices.can_amend &&
            (!choices.withdrawal_grade_correction ||
                choices.can_record_academic_period ||
                choices.can_correct_posting_term)
        )
            related.append(
                button(choices.can_correct_posting_term ? "Academic details" : "Review academic dates", () =>
                    academicDates(sectionRow, student, choices, () =>
                        recordFinalGrade(sectionRow, student, back, assignment, null, queue),
                    ),
                ),
            );
        if (choices.posted && choices.can_amend && choices.enrollment_id) {
            const receipts = academicReceiptTools(sectionRow.id, student.student_id, choices.enrollment_id, back, true);
            const lookup = node("div");
            related.append(button(receipts.L.date_receipt_find, () => receipts.finder(body, lookup)), lookup);
        }
        if (related.childElementCount) body.append(related);
        if (choices.posted && !choices.can_amend) {
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "A posted grade requires an authorized academic records officer to approve a correction.",
                ),
                button("View grade history", () => gradeHistory(sectionRow, student, back)),
            );
            return;
        }
        if (choices.pending_grade_change) {
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "A grade correction is awaiting review. The posted grade stays in effect until a different authorized registrar approves it.",
                ),
                button("Review correction", () => gradeChangeRecord(choices.pending_grade_change.id, back, {
                    expectedStudent: student.student_id,
                })),
            );
            return;
        }
        if (choices.withdrawal_grade_correction)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    choices.requires_quantity_reconciliation
                        ? "This review also corrects withdrawn-credit quantities. Enrollment stays withdrawn, earned credit is set to zero and charges stay unchanged. The selected grade definition determines its GPA treatment."
                        : "This corrects the withdrawn grade only. Enrollment stays withdrawn, earned credit stays zero and charges stay unchanged. The selected grade definition determines its GPA treatment.",
                ),
            );
        const evidenceNotice = choices.missing_withdrawal_grade
            ? node(
                  "p",
                  { id: "grade-evidence-help", class: "alert alert-warning" },
                  "The earlier withdrawal has no saved grading definition. Verify the grade against institutional records and explain the evidence in your reason. This records a decision now; it does not identify the unknown earlier definition. If no grading policy was retained, the available grades come from the selected current policy.",
              )
            : null;
        const quantityNotice = choices.requires_quantity_reconciliation
            ? node(
                  "div",
                  { id: "withdrawal-quantity-help", class: "alert alert-warning" },
                  node(
                      "p",
                      {},
                      "The recorded withdrawn-credit quantities need reconciliation. Verify the institutional evidence and select the correct grade. Review will show zero earned credit and GPA quality points calculated from that grade; attempted credits and charges stay unchanged.",
                  ),
                  quantityReview(choices.withdrawal_quantities, false),
              )
            : null;
        const descriptors = [
            [
                "grade_id",
                "Institutional grade",
                "choice",
                choices.items.map((g) => ({
                    value: g.id,
                    label: `${g.code} · ${Number(g.points_milli) / 1000} grade points`,
                })),
            ],
            ["effective_on", "Effective date", "date"],
            [
                "reason",
                choices.posted ? "Reason for correction" : "Decision note (optional)",
                "textarea",
                "",
                !!choices.posted,
            ],
        ];
        if (choices.missing_withdrawal_grade)
            descriptors.push([
                "grade_evidence",
                "I verified the grade against institutional records",
                "checkbox",
            ]);
        if (quantityNotice)
            descriptors.push([
                "reconcile_withdrawal_quantities",
                "I verified the withdrawn credit quantities against institutional records",
                "checkbox",
            ]);
        if (choices.can_correct_credit_units) {
            descriptors.push(
                ["correct_credit_units", "Correct credit units", "checkbox"],
                ["attempted_milli", "Corrected attempted credits", "credits", "", false],
            );
        }
        const form = await buildForm(
            descriptors,
            {
                effective_on: choices.effective_on_default,
                ...(draft || {}),
                attempted_milli:
                    Number(
                        draft?.attempted_milli ?? choices.current_credit_quantities?.attempted_milli ?? 0,
                    ) / 1000,
            },
            { layout: "final_grade" },
        );
        if (!window.privateWorkflowActive(body)) return;
        const controls = decisionControls(body);
        form.elements.reason.maxLength = 1000;
        form.elements.effective_on.max = choices.effective_on_default;
        if (choices.can_correct_credit_units) {
            const changeUnits = form.elements.correct_credit_units,
                units = form.elements.attempted_milli;
            units.max = "999.999";
            units.min = "0";
            units.step = "0.001";
            const help = node(
                "p",
                { id: "credit-unit-help", class: "form-text" },
                "Change units only when institutional evidence supports this student's credit correction. The reviewed grade determines earned credit and GPA. Registration, catalog definitions and charges stay unchanged.",
            );
            units.setAttribute("aria-describedby", "credit-unit-help");
            const toggleUnits = (focus = false) => {
                units.disabled = !changeUnits.checked;
                units.required = changeUnits.checked;
                units.parentElement.hidden = !changeUnits.checked;
                help.hidden = !changeUnits.checked;
                if (focus && changeUnits.checked) units.focus();
            };
            form.append(help);
            changeUnits.addEventListener("change", () => toggleUnits(true));
            toggleUnits();
        }
        if (evidenceNotice) {
            form.elements.grade_evidence.required = true;
            form.elements.grade_evidence.setAttribute("aria-describedby", "grade-evidence-help");
            form.append(evidenceNotice);
        }
        if (quantityNotice) {
            form.elements.reconcile_withdrawal_quantities.required = true;
            form.elements.reconcile_withdrawal_quantities.setAttribute(
                "aria-describedby",
                "withdrawal-quantity-help",
            );
            form.append(quantityNotice);
        }
        let courseworkRevision = !choices.posted && choices.coursework?.available
            && draft?.coursework_revision === choices.coursework.revision
            && draft?.grade_id === choices.coursework.grade_id ? draft.coursework_revision : null;
        if (!choices.posted && choices.coursework) {
            const suggestion = choices.coursework;
            const message = node(
                "p",
                { role: "status", "aria-live": "polite", class: "mb-2" },
                suggestion.available
                    ? `${calculationUi().comparisonText(suggestion)} → ${suggestion.grade_code}`
                    : `${suggestion.score_display ? `${calculationUi().comparisonText(suggestion)} · ` : ""}${suggestion.message}`,
            );
            const card = node(
                "section",
                { class: "alert alert-light border", "aria-label": "Coursework suggestion" },
                node("h4", { class: "h6" }, "Coursework suggestion"),
                message,
            );
            if (suggestion.available) {
                card.append(
                    node(
                        "p",
                        { class: "small" },
                        calculationUi().policyText(suggestion.grade_policy, suggestion.grade_policy_context) + " Uses this record’s retained grading ranges. Approximate displays are shortened to six decimals.",
                    ),
                    button("Use suggested grade", () => {
                        form.elements.grade_id.value = suggestion.grade_id;
                        courseworkRevision = suggestion.revision;
                        message.textContent = `Selected ${suggestion.grade_code} from ${calculationUi().comparisonText(suggestion)}. Review before confirming; the accepted calculation will be retained.`;
                    }),
                    button(
                        "Choose manually",
                        () => {
                            courseworkRevision = null;
                            message.textContent =
                                "Choose the institutional grade using the institution's policy. No coursework calculation will be attached.";
                            form.elements.grade_id.focus();
                        },
                        "btn-link",
                    ),
                );
            }
            card.append(
                button(
                    "Refresh suggestion",
                    () =>
                        recordFinalGrade(
                            sectionRow,
                            student,
                            back,
                            assignment,
                            formData(form, descriptors),
                            queue,
                        ),
                    "btn-outline-secondary btn-sm",
                ),
            );
            form.elements.grade_id.addEventListener("change", () => {
                courseworkRevision = null;
                message.textContent = "Manual grade selection. Review before confirming.";
            });
            form.prepend(card);
        }
        const reviewButton = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            choices.posted && choices.requires_approval ? "Review request" : "Review final grade",
        );
        form.append(reviewButton);
        body.append(
            node(
                "p",
                { class: "form-text" },
                "Review the grade before it becomes part of the academic record. Earlier decisions are preserved. Corrections require a reason and separate permission.",
            ),
            form,
        );
        let reviewSequence = 0;
        form.addEventListener("input", () => { reviewSequence++; });
        form.addEventListener("change", () => { reviewSequence++; });
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!window.privateWorkflowActive(body) || !form.reportValidity()) return;
                const payload = {
                    ...formData(form, descriptors),
                    student_id: student.student_id,
                    enrollment_id: choices.enrollment_id,
                    initial_only: !choices.posted,
                    version: choices.current_version,
                    ...(assignment ? { assignment_id: assignment } : {}),
                    ...(courseworkRevision ? { coursework_revision: courseworkRevision } : {}),
                };
                if (!form.elements.correct_credit_units?.checked) delete payload.attempted_milli;
                delete payload.correct_credit_units;
                const sequence = ++reviewSequence;
                const review = await controls.guard(() => request(
                    `/sis/sections/${sectionRow.id}/final-grades/review/`, "POST", payload,
                ));
                if (!window.privateWorkflowActive(body) || !form.isConnected || sequence !== reviewSequence) return;
                const confirmation = openDrawer(
                    review.requires_approval ? "Submit grade correction" : "Confirm final grade",
                    "REVIEW ACADEMIC DECISION",
                    { studentId: student.student_id },
                );
                confirmation.append(
                    ...[
                        identity(),
                        review.coursework_summary
                            ? node(
                                  "p",
                                  { class: "alert alert-info" },
                                  `Using the reviewed coursework calculation: ${calculationUi().comparisonText(review.coursework_summary)}. ${calculationUi().policyText(review.coursework_summary.grade_policy, review.coursework_summary.grade_policy_context)} Its inputs will be retained with the grade decision; later score edits will not change this official grade.`,
                              )
                            : null,
                        review.withdrawal_grade_correction
                            ? node(
                                  "p",
                                  { class: "alert alert-info" },
                                  review.withdrawal_quantity_reconciliation
                                      ? "Enrollment remains withdrawn. Earned credit is set to zero. Charges stay unchanged; the selected grade definition controls GPA treatment."
                                      : "Enrollment remains withdrawn. Earned credit remains zero. Charges stay unchanged; the selected grade definition controls GPA treatment.",
                              )
                            : null,
                        review.missing_withdrawal_grade
                            ? node(
                                  "p",
                                  { class: "alert alert-warning" },
                                  "The earlier grading definition remains unknown. This confirms a new, evidence-reviewed grade decision.",
                              )
                            : null,
                        review.withdrawal_quantity_reconciliation
                            ? quantityReview(review.withdrawal_quantities)
                            : null,
                        review.credit_unit_summary ? unitReview(review.credit_unit_summary) : null,
                        review.requires_approval
                            ? node(
                                  "p",
                                  { class: "alert alert-info" },
                                  "This submits a request for another authorized registrar. The original grade remains in effect until approval.",
                              )
                            : null,
                        node(
                            "p",
                            {},
                            `${choices.current_grade_code || (choices.missing_withdrawal_grade ? "Unknown definition" : "Not graded")} → ${review.grade.code} · ${Number(review.grade.points_milli) / 1000} grade points`,
                        ),
                        node("p", {}, `Effective date: ${payload.effective_on}`),
                        node("p", {}, review.reason),
                        node(
                            "p",
                            { class: "form-text" },
                            "This review expires after 20 minutes. If it expires, choose Change review and review again; your entries are preserved.",
                        ),
                        review.earlier_history_unknown
                            ? node(
                                  "p",
                                  { class: "alert alert-info" },
                                  "Earlier academic facts are retained as an observation. Earlier decision dates and authors are unknown.",
                              )
                            : null,
                    ].filter(Boolean),
                );
                const receipts = finalGradeReceipts(confirmation, sectionRow.id, student, review.credit_id);
                const canCheck = gradeDecisionReference(review.operation_id) && gradeDecisionReference(review.credit_id);
                if (canCheck) confirmation.append(
                    node('p', { class: 'text-break' }, gradeLabels.posting_reference + ' ', node('code', {}, review.operation_id)),
                    node('p', { class: 'form-text' }, gradeLabels.posting_help),
                );
                const confirmationControls = protectGradeConfirmation(confirmation);
                const revise = button(gradeLabels.change_review, async () => {
                    if (confirmationControls.pending || !window.privateWorkflowActive(confirmation)) return;
                    const current = await confirmationControls.guard(readChoices);
                    if (!window.privateWorkflowActive(confirmation)) return;
                    return recordFinalGrade(sectionRow, student, back, assignment, {
                        ...formData(form, descriptors),
                        ...(courseworkRevision ? { coursework_revision: courseworkRevision } : {}),
                    }, queue, current);
                });
                confirmation.append(revise);
                confirmationControls.mount(confirmation, {
                    label: review.requires_approval ? gradeLabels.submit_request : gradeLabels.confirm_grade,
                    revise: [revise],
                    commit: () => confirmationControls.guard(async () => {
                        const result = await request(`/sis/sections/${sectionRow.id}/final-grades/commit/`, "POST", {
                            student_id: student.student_id, review_token: review.review_token,
                        });
                        if (!window.privateWorkflowActive(confirmation)) return null;
                        await readAfterGrade(requestChoices);
                        return result;
                    }),
                    checkSaved: canCheck ? {
                        label: gradeLabels.posting_check,
                        failed: gradeLabels.posting_failed,
                        read: async () => ({ submission: await receipts.read(review.operation_id, review) }),
                    } : null,
                    saved: async result => {
                        if (!window.privateWorkflowActive(confirmation)) return;
                        const resume = () => queue ? queue.next() : back();
                        if (result?.submission) {
                            receipts.show(confirmation, result.submission, resume, gradeLabels.posting_continue);
                        } else await resume();
                    },
                });
            }, reviewButton);
        });
    }
    const gradeDecisionReference = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);

    function finalGradeReceipts(root, section, student, credit) {
        return window.createFinalGradeReceipts({
            root, section, student: student.student_id, enrollment: student.id, credit,
            node, button, request, recordSummary, labels: gradeLabels, guard: decisionControls(root).guard,
        });
    }

    async function savedGradeResolution(id, reference, expected = null) {
        const result = await request(`/sis/grade-changes/${id}/receipts/${reference}/`);
        const validDate = value => typeof value === "string" && Number.isFinite(Date.parse(value));
        if (result?.request_id !== id || result.operation_id !== reference || !gradeDecisionReference(result.student_id)
            || !["approved","rejected","cancelled"].includes(result.outcome)
            || !Number.isSafeInteger(result.version) || result.version < 1
            || !validDate(result.effective_at) || !validDate(result.recorded_at)
            || (result.outcome === "approved" ? typeof result.grade_code !== "string" || result.grade_code.length > 64
                || !result.grade_code : result.grade_code !== null)
            || expected && (result.student_id !== expected.student_id || result.outcome !== expected.outcome
                || result.version !== expected.version
                || result.outcome === "approved" && result.grade_code !== expected.grade?.code))
            throw Object.assign(new Error(), {status:403});
        return result;
    }

    function showGradeResolution(result, back) {
        const L = gradeLabels;
        const body = openDrawer(L.resolution_saved,L.resolution_help,{pendingPrivacy:true});
        if (!ui.studentPrivacy.bind(body,result.student_id)) return;
        const title = node("h3",{class:"h5",tabindex:"-1"},L.resolution_saved);
        body.append(title,node("p",{},L.resolution_help),recordSummary([
            [L.resolution_request,result.request_id],
            [L.resolution_reference,result.operation_id],
            [L.resolution_outcome,L[`resolution_${result.outcome}`]],
            [L.resolution_recorded,result.recorded_at],
            [L.resolution_effective,result.effective_at],
            ...(result.grade_code ? [[L.resolution_grade,result.grade_code]] : []),
        ]),button(L.resolution_current,() => gradeChangeRecord(result.request_id, back, {
            expectedStudent: result.student_id,
        })),button("Back",back,"btn-link"));
        title.focus();
    }

    function findGradeResolution(back = gradeChanges) {
        const L = gradeLabels, body = openDrawer(L.resolution_find,L.resolution_help,{skipPrivacy:true});
        const input = name => node("input",{id:`grade-resolution-${name}`,class:"form-control",type:"text",
            required:true,maxlength:26,pattern:"[0-7][0-9A-HJKMNP-TV-Z]{25}",autocomplete:"off",spellcheck:"false"});
        const requestId = input("request"), reference = input("reference");
        const label = (control,text) => node("label",{for:control.id,class:"form-label mt-2"},text);
        const submit = node("button",{type:"submit",class:"btn btn-primary mt-3"},L.resolution_check);
        const form = node("form",{},label(requestId,L.resolution_request),requestId,label(reference,L.resolution_reference),reference,submit);
        const notice = node("p",{role:"status",tabindex:"-1"});
        let busy = false;
        body.append(form,notice,button("Back",back,"btn-link"));requestId.focus();
        const active = () => window.privateWorkflowActive(body) && body.contains(form);
        form.addEventListener("submit",event => {
            event.preventDefault();
            if (!active() || busy || !form.reportValidity() || ![requestId,reference].every(control => gradeDecisionReference(control.value))) return;
            const id = requestId.value, ref = reference.value;
            busy = true;requestId.readOnly = reference.readOnly = submit.disabled = true;
            notice.setAttribute("role","status");notice.textContent = L.resolution_loading;
            task(async () => {
                try {
                    const result = await decisionControls(body).guard(async () => {
                        try {return await savedGradeResolution(id,ref);}
                        catch (error) {if (!active() || error.status === 404) return null;throw error;}
                    });
                    if (!active()) return;
                    if (result) {showGradeResolution(result,back);return;}
                    notice.setAttribute("role","alert");notice.textContent = L.resolution_failed;notice.focus();
                } catch {
                    if (active()) {notice.setAttribute("role","alert");notice.textContent = L.resolution_failed;notice.focus();}
                } finally {busy = false;requestId.readOnly = reference.readOnly = submit.disabled = false;}
            },submit);
        });
    }

    async function gradeChanges() {
        const body = openDrawer("Grade corrections", "ACADEMIC RECORDS", { skipPrivacy: true });
        body.append(button("Refresh", gradeChanges, "btn-outline-secondary btn-sm"),
            button(gradeLabels.resolution_find,() => findGradeResolution()));
        body.append(
            node(
                "p",
                { class: "form-text" },
                "Pending requests retain the original grade until a different authorized registrar approves. Student and course labels below are current directory labels.",
            ),
        );
        if (ui.can?.("sis:gradebook:policy")) body.append(button("Grade policy", () => gradeChangePolicy()));
        const privacy = window.createStudentPrivacyChecks(ui, body, window.privateWorkflowActive);
        if (privacy) body.append(privacy.panel);
        await pages(
            body,
            (after) => {
                privacy?.clear();
                return request("/sis/grade-changes/", "POST", { after });
            },
            (page) => {
                privacy?.clear();
                return page.items.length
                    ? grid(
                          ["Student ID", "Course", "Requested change", "Action"],
                          page.items.map((row) => [
                              row.institutional_id || "Unavailable",
                              row.course_code || "Unavailable",
                              `${row.before} → ${row.proposed}${
                                  row.credit_unit_correction
                                      ? ` · Credits ${row.credit_unit_correction.previous_attempted_milli / 1000} → ${row.credit_unit_correction.attempted_milli / 1000}`
                                      : ""
                              }`,
                              node("div", { class: "inline-actions" },
                                  button("Review request", () => gradeChangeRecord(row.id, gradeChanges, {
                                      expectedStudent: row.student_id,
                                  })),
                                  ...(privacy && validReference(row.student_id) && row.institutional_id
                                      ? [privacy.button(row.student_id, row.institutional_id)]
                                      : []),
                              ),
                          ]),
                          "Pending grade corrections",
                      )
                    : node("p", {}, "No grade corrections are awaiting review.");
            },
        );
    }
    async function gradeChangePolicy() {
        const body = openDrawer("Grade correction policy", "INSTITUTIONAL POLICY", { skipPrivacy: true });
        const policy = await request("/sis/grade-change-policy/");
        if (!body.isConnected) return;
        const fields = [
            [
                "mode",
                "Posted-grade corrections",
                "choice",
                [
                    { value: "direct", label: "Direct correction by authorized records staff" },
                    { value: "approval", label: "Require a different registrar’s approval" },
                ],
            ],
        ];
        const form = await buildForm(fields, policy);
        if (!body.isConnected) return;
        const save = node("button", { type: "submit", class: "btn btn-primary" }, "Save policy");
        form.append(save);
        body.append(
            node(
                "p",
                { class: "form-text" },
                "This applies to corrections of posted grades. Initial grades retain their existing teaching authority. Pending requests still need approval, rejection or cancellation if this policy later changes.",
            ),
            form,
        );
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                await request("/sis/grade-change-policy/", "POST", {
                    ...formData(form, fields),
                    revision: policy.revision,
                });
                if (body.isConnected) await gradeChangePolicy();
            }, save);
        });
    }
    async function gradeChangeRecord(id, back = gradeChanges, { expectedStudent = null, draft = null, observedRecord = null } = {}) {
        const active = body => ui.studentPrivacy.active(body);
        const panel = title => openDrawer(title, "REGISTRAR REVIEW", { pendingPrivacy: true });
        const invalid = (body, status) => {
            if (active(body)) {
                body.replaceChildren(node("p", { role: "alert", class: "alert alert-warning" },
                    ui.privacyLabels.unavailable));
                ui.studentPrivacy.invalidate(body);
            }
            throw Object.assign(new Error(ui.privacyLabels.unavailable), { status });
        };
        async function guarded(body, run) {
            if (!active(body)) return null;
            try {
                return await run();
            } catch (error) {
                if (!active(body)) return null;
                if ([401, 403, 404].includes(error.status)) invalid(body, error.status);
                throw error;
            }
        }
        function matchesRecord(record, student) {
            return record?.id === id && gradeDecisionReference(record.student_id)
                && (student === null || record.student_id === student);
        }
        const body = panel("Grade correction");
        let record;
        try {
            record = observedRecord ?? await request(`/sis/grade-changes/${id}/`);
        } catch (error) {
            if (!active(body)) return;
            invalid(body, error.status);
        }
        if (!active(body)) return;
        if (!matchesRecord(record, expectedStudent)) return invalid(body);
        const student = record.student_id;
        if (!ui.studentPrivacy.bind(body, student)) invalid(body);
        let editor = body;
        const content = node("div");
        body.append(content);
        if (record.withdrawal_grade_correction)
            content.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "This request corrects a withdrawn grade. It does not reopen the enrollment, award earned credit or change charges. Approval requires separate withdrawn-grade correction authority.",
                ),
            );
        content.append(
            button("Back", back, "btn-link"),
            recordSummary([
                ["Student ID", record.institutional_id || "Unavailable"],
                ["Course", record.course_code || "Unavailable"],
                ["Status", record.status],
                ["Grade before request", record.before?.code || "Unknown definition"],
                ["Proposed grade", record.grade.code],
                ["Effective date", record.effective_at.slice(0, 10)],
            ]),
            node("h3", { class: "h6" }, "Reason for request"),
            node("p", { class: "text-break" }, record.reason),
        );
        if (record.missing_withdrawal_grade)
            content.append(
                node(
                    "p",
                    { class: "alert alert-warning" },
                    "No earlier grading definition was saved. Review the requester's evidence and selected grade before approving a new decision. The earlier definition will remain unknown.",
                ),
            );
        if (record.withdrawal_quantity_reconciliation) {
            content.append(
                node(
                    "p",
                    { class: "alert alert-warning" },
                    "This request also reconciles the recorded withdrawn-credit quantities. Review the evidence and before/after values. Rejection or cancellation preserves the existing quantities; approval records zero earned credit and the selected grade's GPA treatment, with charges unchanged.",
                ),
                quantityReview(record.withdrawal_quantities),
            );
        }
        if (record.credit_unit_summary) {
            content.append(unitReview(record.credit_unit_summary));
        }
        if (record.stale)
            content.append(
                node(
                    "p",
                    { class: "alert alert-warning" },
                    "The academic record changed after this request. Reject or cancel this request and prepare a fresh correction.",
                ),
            );
        const options = [];
        if (record.can_approve) options.push({ value: "approved", label: "Approve correction" });
        if (record.can_reject) options.push({ value: "rejected", label: "Reject request" });
        if (record.can_cancel) options.push({ value: "cancelled", label: "Cancel my request" });
        if (!options.length) return;
        const fields = [
            ["outcome", "Decision", "choice", options],
            ["reason", "Reason for decision", "textarea"],
        ];
        const form = await buildForm(fields, { outcome: options[0].value, ...(draft || {}) });
        if (!active(editor)) return;
        form.elements.reason.maxLength = 1000;
        const review = node("button", { type: "submit", class: "btn btn-primary" }, "Review decision");
        form.append(review);
        content.append(form);
        let reviewSequence = 0;
        form.addEventListener("input", () => { reviewSequence++; });
        form.addEventListener("change", () => { reviewSequence++; });
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!active(editor) || !form.reportValidity()) return;
                const sequence = ++reviewSequence;
                const command = formData(form, fields);
                const resultReview = await guarded(editor, () => request(
                    `/sis/grade-changes/${id}/review/`,
                    "POST",
                    command,
                ));
                if (!active(editor) || !form.isConnected || sequence !== reviewSequence) return;
                if (resultReview?.request_id !== id || resultReview.student_id !== student
                    || !gradeDecisionReference(resultReview.operation_id)
                    || !Number.isSafeInteger(resultReview.version) || resultReview.version < 1
                    || !options.some(option => option.value === command.outcome) || resultReview.outcome !== command.outcome
                    || resultReview.reason !== command.reason.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, '')
                    || resultReview.before?.code !== record.before?.code || resultReview.grade?.code !== record.grade.code
                    || typeof resultReview.review_token !== 'string' || !resultReview.review_token || resultReview.review_token.length > 65536) {
                    return invalid(editor);
                }
                const confirmation = panel("Confirm grade decision");
                if (!ui.studentPrivacy.bind(confirmation, student)) invalid(confirmation);
                confirmation.append(
                    recordSummary([
                        ["Student ID", record.institutional_id || "Unavailable"],
                        ["Course", record.course_code || "Unavailable"],
                    ]),
                    ...(record.withdrawal_quantity_reconciliation && resultReview.outcome === "approved"
                        ? [quantityReview(record.withdrawal_quantities)]
                        : []),
                    ...(record.credit_unit_summary && resultReview.outcome === "approved"
                        ? [unitReview(record.credit_unit_summary)]
                        : []),
                    node(
                        "p",
                        {},
                        `${record.before?.code || "Unknown definition"} → ${record.grade.code} · ${resultReview.outcome}`,
                    ),
                    node("p", { class: "text-break" }, resultReview.reason),
                    node("p", {class:"text-break"},gradeLabels.resolution_request + " ",node("code",{},id)),
                    node("p", {class:"text-break"},gradeLabels.resolution_reference + " ",node("code",{},resultReview.operation_id)),
                    node(
                        "p",
                        { class: "form-text" },
                        resultReview.outcome === "approved"
                            ? "Approval posts the requested correction and preserves the earlier grade. This review expires after 20 minutes."
                            : "The original grade remains in effect. This review expires after 20 minutes.",
                    ),
                );
                const controls = protectGradeConfirmation(confirmation);
                const revise = button(gradeLabels.change_review, async () => {
                    if (!active(confirmation) || controls.pending) return;
                    const current = await controls.guard(() => request(`/sis/grade-changes/${id}/`));
                    if (active(confirmation)) return gradeChangeRecord(id, back, {
                        expectedStudent: student, draft: formData(form, fields), observedRecord: current,
                    });
                });
                confirmation.append(revise);
                controls.mount(confirmation, {
                    label: gradeLabels.confirm_decision, revise: [revise],
                    checkSaved:{label:gradeLabels.resolution_check,failed:gradeLabels.resolution_failed,
                        read:async () => ({decision:await savedGradeResolution(id,resultReview.operation_id,resultReview)})},
                    commit: () => controls.guard(async () => {
                        const result = await request(`/sis/grade-changes/${id}/commit/`, "POST", {
                            review_token: resultReview.review_token,
                        });
                        if (!active(confirmation)) return null;
                        if (result?.operation_id !== resultReview.operation_id || result.first_version !== resultReview.version
                            || result.last_version !== resultReview.version) {
                            throw Object.assign(new Error(), { status: 503 });
                        }
                        const current = await readAfterGrade(() => request(`/sis/grade-changes/${id}/`));
                        if (!active(confirmation)) return null;
                        if (!matchesRecord(current, student) || current.status !== resultReview.outcome) {
                            return invalid(confirmation, 403);
                        }
                        return result;
                    }),
                    saved: async result => {
                        if (!active(confirmation)) return;
                        if (result?.decision) showGradeResolution(result.decision,back);
                        else await back();
                    },
                });
            }, review);
        });
    }
    async function academicSource(root, sectionRow, student, enrollment = student.id) {
        return decisionControls(root).guard(async () => {
            const choices = await request(`/sis/sections/${sectionRow.id}/students/${student.student_id}/grade-choices/`, "POST", {
                enrollment_id: enrollment,
            });
            if (!choices.can_amend || !enrollment || choices.enrollment_id !== enrollment)
                throw Object.assign(new Error(decisionControls(root).labels.denied), { status: 403 });
            return choices;
        });
    }
    async function reviewCoursePublication(sectionRow, student, back) {
        const pendingView = openDrawer("Review course publication", "CONNECTED WORKSPACE", { studentId: student.student_id });
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading record details…"));
        const choices = await academicSource(pendingView, sectionRow, student);
        if (!window.privateWorkflowActive(pendingView)) return;
        if (!choices.can_accept_course && !choices.can_correct_course) {
            const body = openDrawer("Course publication", "RETAINED ACADEMIC REFERENCE", { studentId: student.student_id });
            body.append(
                node(
                    "p",
                    {},
                    choices.requires_quantity_reconciliation
                        ? "Review and reconcile this withdrawn record's credit quantities before reviewing its course publication."
                        : choices.pending_grade_change
                          ? "Resolve the pending grade correction before reviewing the course publication."
                          : "This record has a retained registration-time course or offering publication, or needs verified grade evidence first. The unknown-reference correction cannot replace known facts.",
                ),
                ...(choices.requires_quantity_reconciliation
                    ? [button("Review withdrawn record", () => recordFinalGrade(sectionRow, student, back))]
                    : []),
                button("Back to record", back, "btn-link"),
            );
            return;
        }
        await coursePublication(sectionRow, student, choices, back);
    }

    async function coursePublication(
        sectionRow,
        student,
        gradeChoices,
        back,
        selectedCourse = null,
        draft = {},
        observed = null,
        retainedSelection = null,
    ) {
        const receipts = academicReceiptTools(sectionRow.id, student.student_id, gradeChoices.enrollment_id, back, true);
        const correction = gradeChoices.can_correct_course === true;
        const targetCourse = selectedCourse || gradeChoices.course_id;
        const title = correction ? "Correct awarded course" : "Course publication acceptance";
        const base = `/sis/sections/${sectionRow.id}/students/${student.student_id}/course-publication/`;
        const loading = openDrawer(title, "REASONED ACADEMIC CORRECTION", { studentId: student.student_id });
        loading.append(node("p", { role: "status" }, "Loading course publications…"));
        const matchesAttempt = page => page?.student_id === student.student_id && page.section_id === sectionRow.id
            && page.enrollment_id === gradeChoices.enrollment_id && Array.isArray(page.items);
        const matchesChoices = (page, cursor) => matchesAttempt(page) && page.course_id === targetCourse
            && page.cursor === cursor && (page.next_cursor === null
                || (typeof page.next_cursor === "string" && page.next_cursor && page.next_cursor !== cursor));
        const refuse = controls => controls.guard(() => {
            throw Object.assign(new Error(controls.labels.denied), { status: 403 });
        });
        const choices = observed ?? await decisionControls(loading).guard(() => request(base + "choices/", "POST", {
            enrollment_id: gradeChoices.enrollment_id,
            ...(correction ? { course_id: targetCourse } : {}),
        }));
        if (!window.privateWorkflowActive(loading)) return;
        if (!matchesChoices(choices, null)) return refuse(decisionControls(loading));
        const identity = () =>
            recordSummary([
                ["Student", `${student.given_name} ${student.family_name}`],
                ["Institutional ID", student.institutional_id],
                ["Section", sectionRow.code || sectionRow.course_code || "Selected section"],
            ]);
        const body = openDrawer(title, "REASONED ACADEMIC CORRECTION", { studentId: student.student_id });
        body.append(
            identity(),
            ...(gradeChoices.withdrawal_grade_correction
                ? [
                      node(
                          "p",
                          { class: "alert alert-info" },
                          "This attempt remains withdrawn. The review cannot reopen registration or award earned credit.",
                      ),
                  ]
                : []),
            node(
                "p",
                {},
                correction
                    ? "Correct the academic course or its exact publication using institutional evidence. The original section and offering remain in history. This does not move registration, create another award, change the student's pursuit or recalculate grades, credits, instructional dates or charges. A course correction does not establish reusable equivalence."
                    : "The registration-time course publication was not recorded. Choose an exact publication of this same course supported by institutional evidence. This records a later acceptance; it does not prove which publication applied at registration. Grades, credits, completion dates and charges stay as recorded.",
            ),
            node("p", {}, `${choices.current_course_code} · ${choices.current_course_title}`),
            button("Back to grade record", back, "btn-link"),
        );
        if (!choices.items.length && !correction) {
            body.append(
                node(
                    "p",
                    { role: "status" },
                    "Catalog staff must publish this course before its reference can be reviewed.",
                ),
            );
            return;
        }
        const label = (item) => `Version ${item.version} · ${item.code} · ${item.transcript_title}`;
        const fields = [
            [
                "course_version_id",
                "Accepted course publication",
                "choice",
                choices.items.map((item) => ({
                    value: item.version_id,
                    label: label(item),
                })),
            ],
            ["effective_on", "Acceptance effective date", "date", "", true],
            ["reason", "Reason and course-publication evidence", "textarea", "", true],
        ];
        const form = await buildForm(fields, {
            effective_on: choices.effective_on_default,
            ...draft,
            course_version_id: retainedSelection?.value || "",
        });
        if (!window.privateWorkflowActive(body)) return;
        const controls = decisionControls(body);
        if (retainedSelection && !Array.from(form.elements.course_version_id.options).some(option => option.value === retainedSelection.value))
            form.elements.course_version_id.append(node("option", { value: retainedSelection.value }, retainedSelection.textContent));
        if (retainedSelection) form.elements.course_version_id.value = retainedSelection.value;
        form.elements.effective_on.max = choices.effective_on_default;
        form.elements.reason.maxLength = 1000;
        let cursor = choices.next_cursor;
        if (cursor) {
            const seen = new Set();
            const more = button("Load more course publications", async () => {
                const requested = cursor;
                const page = await controls.guard(() => request(base + "choices/", "POST", {
                    enrollment_id: gradeChoices.enrollment_id,
                    cursor: requested,
                    ...(correction ? { course_id: targetCourse } : {}),
                }));
                if (!window.privateWorkflowActive(body) || !form.isConnected || requested !== cursor) return;
                if (!matchesChoices(page, requested) || seen.has(page.next_cursor)) return refuse(controls);
                if (page.current_version !== choices.current_version) {
                    throw Object.assign(new Error(controls.labels.review_changed), { status: 409 });
                }
                seen.add(requested);
                for (const item of page.items) {
                    if (!Array.from(form.elements.course_version_id.options).some(option => option.value === item.version_id))
                        form.elements.course_version_id.append(node("option", { value: item.version_id }, label(item)));
                }
                cursor = page.next_cursor;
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
            correction ? "Review course change" : "Review course publication acceptance",
        );
        form.append(submit);
        if (correction) {
            const searchForm = await buildForm([["search", "Find another course", "search", "", true]]);
            if (!window.privateWorkflowActive(body)) return;
            searchForm.elements.search.maxLength = 80;
            const results = node("div", { "aria-live": "polite" });
            const find = node("button", { type: "submit", class: "btn btn-outline-primary" }, "Find course");
            searchForm.append(find);
            let searchAfter = null,
                query = "",
                sequence = 0;
            async function search(append = false) {
                const current = ++sequence;
                const requested = append ? searchAfter : null;
                const page = await controls.guard(() => request(base + "courses/", "POST", {
                    enrollment_id: gradeChoices.enrollment_id,
                    search: query,
                    ...(requested ? { after: requested } : {}),
                }));
                if (!window.privateWorkflowActive(body) || !searchForm.isConnected || current !== sequence) return;
                if (!matchesAttempt(page) || page.search !== query || page.after !== requested) return refuse(controls);
                if (!append) results.replaceChildren();
                if (!page.items.length)
                    results.append(node("p", {}, "No matching courses. Try another code or title."));
                else
                    results.append(
                        grid(
                            ["Course", "Title", "Action"],
                            page.items.map((item) => [
                                item.code,
                                item.title,
                                button("Use course", () =>
                                    coursePublication(
                                        sectionRow,
                                        student,
                                        gradeChoices,
                                        back,
                                        item.id,
                                        formData(form, fields),
                                    ),
                                ),
                            ]),
                            "Matching courses",
                        ),
                    );
                searchAfter = page.next_after;
                moreCourses.hidden = !searchAfter;
            }
            const moreCourses = button("More courses", () => search(true), "btn-link");
            moreCourses.hidden = true;
            searchForm.elements.search.addEventListener("input", () => {
                sequence++; searchAfter = null; results.replaceChildren(); moreCourses.hidden = true;
            });
            searchForm.addEventListener("submit", (event) => {
                event.preventDefault();
                if (!searchForm.reportValidity()) return;
                query = searchForm.elements.search.value.trim();
                task(() => search(), find);
            });
            body.append(searchForm, results, moreCourses);
            if (!choices.items.length)
                body.append(
                    node(
                        "p",
                        { role: "status" },
                        "No publications for this course. Search for another course or ask catalog staff to publish the required definition.",
                    ),
                );
        }
        body.append(form);
        if (retainedSelection) form.elements.course_version_id.focus();
        let sequence = 0;
        form.addEventListener("input", () => { sequence++; });
        form.addEventListener("change", () => { sequence++; });
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!window.privateWorkflowActive(body) || !form.reportValidity()) return;
                const values = formData(form, fields);
                const current = ++sequence;
                const review = await controls.guard(() => request(base + "review/", "POST", {
                    ...values,
                    enrollment_id: gradeChoices.enrollment_id,
                    version: choices.current_version,
                    ...(correction ? { course_id: targetCourse } : {}),
                }));
                if (!window.privateWorkflowActive(body) || !form.isConnected || current !== sequence) return;
                const confirmation = openDrawer(
                    correction ? "Confirm course change" : "Confirm course publication acceptance",
                    "PRESERVE ORIGINAL FACTS",
                    { studentId: student.student_id },
                );
                confirmation.append(
                    identity(),
                    node(
                        "p",
                        {},
                        `${review.before.course_code} · ${review.before.course_title} → ${review.after.course_code} · ${review.after.course_title}`,
                    ),
                    node("p", {}, `Acceptance effective: ${review.effective_on}`),
                    node("p", {}, review.reason),
                    node("p",{class:"text-break"},receipts.L.date_receipt_reference + " ",node("code",{},review.operation_id)),
                    node(
                        "p",
                        {},
                        correction
                            ? "The original course and offering remain in protected history. Current transcript and degree-progress checks will use the corrected awarded course. Earlier issued documents remain unchanged. Grades, credits, pursuit, registration and charges stay as recorded."
                            : "The earlier reference remains unknown. Original facts and previous decisions remain in protected history. This changes the current accepted course labels/reference; no grades, credits or charges are recalculated.",
                    ),
                );
                const recovery = protectGradeConfirmation(confirmation);
                const revise = button(correction ? "Revise course change" : "Change course publication review", async () => {
                    if (recovery.pending || !window.privateWorkflowActive(confirmation)) return;
                    const fresh = await academicSource(confirmation, sectionRow, student, gradeChoices.enrollment_id);
                    if (!window.privateWorkflowActive(confirmation)) return;
                    const publications = await recovery.guard(() => request(base + "choices/", "POST", {
                        enrollment_id: fresh.enrollment_id,
                        ...(correction ? { course_id: targetCourse } : {}),
                    }));
                    if (!window.privateWorkflowActive(confirmation)) return;
                    return coursePublication(sectionRow, student, fresh, back, targetCourse, values, publications,
                        form.elements.course_version_id.selectedOptions[0]);
                }, "btn-link");
                confirmation.append(revise);
                recovery.mount(confirmation, {
                    label: correction ? "Confirm course change" : "Confirm course publication acceptance", revise: [revise],
                    checkSaved: {label:receipts.L.date_receipt_check,failed:receipts.L.date_receipt_failed,
                        read:async () => ({receipt:await receipts.read(review.operation_id,review)})},
                    commit: () => recovery.guard(async () => {
                        const result = await request(base + "commit/", "POST", { review_token: review.review_token });
                        if (!window.privateWorkflowActive(confirmation)) return null;
                        await readAfterGrade(() => academicSource(confirmation, sectionRow, student, gradeChoices.enrollment_id));
                        return result;
                    }),
                    saved: async result => {
                        if (window.privateWorkflowActive(confirmation)) {
                            if (result?.receipt) receipts.showRecovered(result.receipt);
                            else await back();
                        }
                    },
                });
            }, submit);
        });
    }

    function academicReceiptTools(section, student, enrollment, back, course = false) {
        const labelsByKind = JSON.parse(document.getElementById("academic-read-labels").textContent);
        const L = {...labelsByKind};
        if (course) for (const key of ["title","find","check","reference","failed","help"])
            L[`date_receipt_${key}`] = labelsByKind[`course_receipt_${key}`];
        const route = course ? "course-publication" : "academic-dates";
        const endpoint = `/sis/sections/${section}/students/${student}/${route}/${enrollment}/receipts/`;
        const labels = {academic_on:L.date_receipt_start, completed_on:L.date_receipt_completion, posting_term_id:L.date_receipt_term};
        async function read(reference, expected = null) {
            if (!validReference(reference)) throw Object.assign(new Error(), {status:403});
            const data = await request(`${endpoint}${reference}/`);
            const badScope = data?.student_id !== student || data.section_id !== section || data.enrollment_id !== enrollment
                || data.operation_id !== reference || !Number.isSafeInteger(data.first_version) || data.first_version < 1
                || !Number.isSafeInteger(data.current?.version) || data.current.version < data.first_version
                || typeof data.effective_at !== "string" || !Number.isFinite(Date.parse(data.effective_at));
            if (badScope) throw Object.assign(new Error(), {status:403});
            if (course) {
                const validCourse = value => value && typeof value.course_code === "string" && value.course_code.length <= 200
                    && typeof value.course_title === "string" && value.course_title.length <= 500;
                if (!["accepted","corrected"].includes(data.kind) || !validCourse(data.before) || !validCourse(data.after)
                    || !validCourse(data.current) || !validReference(data.current.course_version_id)
                    || (data.current.version === data.first_version && ['course_code', 'course_title', 'course_version_id']
                        .some(key => data.current[key] !== data.after[key]))
                    || !(data.before.course_version_id === null || validReference(data.before.course_version_id))
                    || !validReference(data.after.course_version_id)
                    || expected && (data.kind !== (expected.course_correction ? "corrected" : "accepted")
                        || data.after.course_version_id !== expected.course_version_id
                        || ["course_code","course_title"].some(key => data.before[key] !== expected.before[key]
                            || data.after[key] !== expected.after[key])))
                    throw Object.assign(new Error(), {status:403});
                return data;
            }
            const changes = Object.entries(data?.changes || {});
            const validValue = (value, kind) => value === null || typeof value === "string" && (kind === "posting_term_id"
                ? value.length > 0 && value.length <= 200 : /^\d{4}-\d{2}-\d{2}$/.test(value)
                    && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value);
            if (changes.length < 1 || changes.length > 3
                || data.current.version < data.first_version + changes.length - 1
                || !validValue(data.current.academic_on, 'academic_on') || !validValue(data.current.completed_on, 'completed_on')
                || !validValue(data.current.posting_term_code, 'posting_term_id') || data.current.posting_term_code === null
                || changes.some(([kind,value]) => !Object.hasOwn(labels,kind) || !value
                    || !validValue(value.before,kind) || !validValue(value.after,kind))
                || (data.current.version === data.first_version + changes.length - 1 && changes.some(([kind, value]) =>
                    data.current[kind === 'posting_term_id' ? 'posting_term_code' : kind] !== value.after))
                || expected && (data.first_version !== expected.expected_version + 1
                    || changes.length !== expected.changes.length
                    || changes.some(([kind,value],index) => kind !== expected.changes[index]
                        || value.before !== (kind === "posting_term_id" ? expected.previous_term_code : expected[`previous_${kind}`])
                        || value.after !== (kind === "posting_term_id" ? expected.posting_term_code : expected[kind]))))
                throw Object.assign(new Error(), {status:403});
            return data;
        }
        function show(target, data) {
            const title = node("h3",{class:"h5",tabindex:"-1"},L.date_receipt_title);
            const displayCourse = item => `${item.course_code} · ${item.course_title} · ${item.course_version_id ?? L.date_receipt_unknown}`;
            const changes = course ? [
                [L.course_receipt_before,displayCourse(data.before)],
                [L.course_receipt_after,displayCourse(data.after)],
            ] : Object.entries(data.changes).map(([kind,value]) =>
                [labels[kind],`${value.before ?? L.date_receipt_unknown} → ${value.after ?? L.date_receipt_unknown}`]);
            const currentTitle = course ? L.course_current : L.academic_dates_current;
            const current = course ? [[L.course_receipt_after, displayCourse(data.current)]] : [
                [L.date_receipt_start, data.current.academic_on ?? L.date_receipt_unknown],
                [L.date_receipt_completion, data.current.completed_on ?? L.date_receipt_unknown],
                [L.date_receipt_term, data.current.posting_term_code],
            ];
            target.replaceChildren(title,node("p",{class:"text-break"},L.date_receipt_reference + " ",node("code",{},data.operation_id)),
                node("p",{},L.date_receipt_help),
                ...(course ? [node("p",{},L[`course_receipt_${data.kind}`])] : []),
                recordSummary([[L.date_receipt_effective,data.effective_at],...changes]),
                node('section', { class: 'record-section text-break', 'aria-label': currentTitle },
                    node('h4', { class: 'h6' }, currentTitle), recordSummary(current)));
            title.focus();
        }
        function finder(host, target) {
            const panel = node("section",{class:"border rounded p-3 mb-3","aria-label":L.date_receipt_find});
            const input = node("input",{id:"academic-date-receipt-reference",class:"form-control", type:"text",
                required:true,maxlength:26,pattern:"[0-7][0-9A-HJKMNP-TV-Z]{25}",autocomplete:"off",spellcheck:"false"});
            const submit = node("button",{type:"submit",class:"btn btn-primary mt-2"},L.date_receipt_check);
            const form = node("form",{},node("label",{for:input.id,class:"form-label"},L.date_receipt_reference),input,submit);
            const notice = node("p",{role:"status",tabindex:"-1"}), result = node("div");
            const active = () => window.privateWorkflowActive(host) && host.contains(panel);
            let busy = false; panel.append(form,notice,result); target.replaceChildren(panel); input.focus();
            form.addEventListener("submit",event => {
                event.preventDefault();
                if (!active() || busy || !form.reportValidity() || !validReference(input.value)) return;
                busy = true; input.readOnly = true; submit.disabled = true; result.replaceChildren();
                notice.setAttribute("role","status");notice.textContent = L.date_receipt_loading;
                task(async () => {
                    try {
                        const data = await decisionControls(host).guard(async () => {
                            try {return await read(input.value);}
                            catch (error) {if (!active() || error.status === 404) return null;throw error;}
                        });
                        if (!active()) return;
                        if (data) {notice.textContent = "";show(result,data);return;}
                        notice.setAttribute("role","alert");notice.textContent = L.date_receipt_failed;notice.focus();
                    } catch {
                        if (active()) {notice.setAttribute("role","alert");notice.textContent = L.date_receipt_failed;notice.focus();}
                    } finally {busy = false;input.readOnly = false;submit.disabled = false;}
                });
            });
        }
        return {L,read,finder,showRecovered: data => {
            const body = openDrawer(L.date_receipt_title, L.date_receipt_help, { studentId: student });
            show(body,data);body.append(button(L.date_receipt_current,back));
        }};
    }

    async function academicDates(sectionRow, student, choices, back, draft = {}) {
        const withdrawn = choices.withdrawal_grade_correction === true;
        const placement = choices.can_correct_posting_term === true;
        const receipts = academicReceiptTools(sectionRow.id, student.student_id, choices.enrollment_id, back);
        const lookup = node("div");
        const title = placement ? "Academic details" : "Academic dates";
        const loading = openDrawer(title, "REVIEWED ACADEMIC CORRECTION", { studentId: student.student_id });
        loading.append(node("p", { role: "status" }, "Preparing academic dates…"));
        const descriptors = [
            ...(placement
                ? [
                      ["posting_term_id", "Academic posting term", "lookup", "terms"],
                      ["effective_on", "Correction effective date", "date", "", true],
                  ]
                : []),
            ...(choices.can_record_academic_period
                ? [["academic_on", "Source academic-period start (blank marks unknown)", "date", "", false]]
                : []),
            ...(!withdrawn
                ? [["completed_on", "Actual completion date (blank marks unknown)", "date", "", false]]
                : []),
            [
                "reason",
                placement ? "Reason for academic correction" : "Reason for date change",
                "textarea",
                "",
                true,
            ],
        ];
        const form = await buildForm(
            descriptors,
            {
                academic_on: choices.academic_on || "",
                completed_on: choices.completed_on || "",
                posting_term_id: choices.posting_term_id,
                effective_on: choices.effective_on_default,
                ...draft,
            },
            { layout: "academic_date" },
        );
        if (!window.privateWorkflowActive(loading)) return;
        for (const name of ["academic_on", "completed_on", "effective_on"]) {
            if (form.elements[name]) form.elements[name].max = choices.effective_on_default;
        }
        form.elements.reason.maxLength = 1000;
        if (placement && form.elements.posting_term_id.value === choices.posting_term_id && form.elements.posting_term_id.selectedOptions[0]) {
            form.elements.posting_term_id.selectedOptions[0].textContent =
                choices.posting_term_code || "Current academic term";
        }
        const identity = () =>
            recordSummary([
                ["Student", `${student.given_name} ${student.family_name}`],
                ["Institutional ID", student.institutional_id],
                ["Section", sectionRow.code || sectionRow.course_code || "Selected section"],
            ]);
        function edit() {
            const body = openDrawer(title, "REVIEWED ACADEMIC CORRECTION", { studentId: student.student_id });
            body.append(
                identity(),
                ...(placement
                    ? [
                          node(
                              "p",
                              { class: "alert alert-info" },
                              "The academic posting term controls where this credit appears academically. Correcting it does not move the original registration, billing term, instructional dates or charges. Review source dates separately within this same confirmation.",
                          ),
                      ]
                    : []),
                node(
                    "p",
                    {},
                    withdrawn
                        ? "The attempt stays withdrawn with no earned credits and cannot be marked completed here. Use institutional evidence for any editable source date; a blank editable date explicitly marks that fact unknown."
                        : "Record when this attempt actually completed, including a non-passing attempt. This is separate from instructional end dates, grade posting and correction dates. A blank editable date explicitly marks that fact unknown.",
                ),
                node(
                    "p",
                    {},
                    choices.can_record_academic_period
                        ? "For this older attempt, the source academic-period start must come from institutional records. Do not substitute today's term dates or the date a grade was entered. Review both dates together before confirming."
                        : "Offering dates are retained and cannot be changed here.",
                ),
                recordSummary([
                    ...(choices.can_record_academic_period
                        ? [["Current academic-period start", choices.academic_on || "Unknown"]]
                        : []),
                    ...(!withdrawn ? [["Current completion date", choices.completed_on || "Unknown"]] : []),
                ]),
                button("Back to grade record", back, "btn-link"),
                button(receipts.L.date_receipt_find, () => receipts.finder(body, lookup)),
                lookup,
                form,
            );
            return body;
        }
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            placement ? "Review details" : "Review dates",
        );
        form.append(submit);
        const body = edit(), controls = decisionControls(body);
        let sequence = 0;
        form.addEventListener("input", () => { sequence++; });
        form.addEventListener("change", () => { sequence++; });
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!window.privateWorkflowActive(body) || !form.reportValidity()) return;
                lookup.replaceChildren();
                const values = formData(form, descriptors),
                    current = ++sequence;
                const base = `/sis/sections/${sectionRow.id}/students/${student.student_id}/${placement ? "academic-details" : "academic-dates"}/`;
                const review = await controls.guard(() => request(`${base}review/`, "POST", {
                    enrollment_id: choices.enrollment_id,
                    version: choices.current_version,
                    academic_on: choices.can_record_academic_period
                        ? values.academic_on || null
                        : choices.academic_on || null,
                    completed_on: withdrawn ? choices.completed_on || null : values.completed_on || null,
                    reason: values.reason,
                    ...(placement
                        ? { posting_term_id: values.posting_term_id, effective_on: values.effective_on }
                        : {}),
                }));
                if (!window.privateWorkflowActive(body) || !form.isConnected || current !== sequence) return;
                const confirmation = openDrawer(
                    placement ? "Confirm academic details" : "Confirm academic dates",
                    "PRESERVE THE ORIGINAL ACADEMIC FACTS",
                    { studentId: student.student_id },
                );
                confirmation.append(
                    identity(),
                    recordSummary([
                        ...(placement
                            ? [
                                  [
                                      "Academic posting term",
                                      `${review.previous_posting_term_code_display} → ${review.posting_term_code}`,
                                  ],
                                  ["Effective date", values.effective_on],
                              ]
                            : []),
                        ...(choices.can_record_academic_period
                            ? [
                                  [
                                      "Academic-period start",
                                      `${review.previous_academic_on || "Unknown"} → ${review.academic_on || "Unknown"}`,
                                  ],
                              ]
                            : []),
                        ...(!withdrawn
                            ? [
                                  [
                                      "Actual completion date",
                                      `${review.previous_completed_on || "Unknown"} → ${review.completed_on || "Unknown"}`,
                                  ],
                              ]
                            : []),
                    ]),
                    node("p", {}, review.reason),
                    node("p", {class:"text-break"}, receipts.L.date_receipt_reference + " ",node("code",{},review.operation_id)),
                    node(
                        "p",
                        {},
                        (placement
                            ? "Academic placement and the reviewed source dates are confirmed together. "
                            : withdrawn
                              ? "The attempt remains withdrawn with no earned credit or completion date. "
                              : choices.can_record_academic_period
                                ? "Both dates are confirmed together. "
                                : "The academic period remains unchanged. ") +
                            "Grades, credits, enrollment and charges remain unchanged. Retained repeat policies may use these dates to order attempts. Earlier dates and unknown facts remain in history.",
                    ),
                    node(
                        "p",
                        { class: "form-text" },
                        "This review expires after 20 minutes. Revise and review again if the record changes or the review expires.",
                    ),
                );
                const recovery = protectGradeConfirmation(confirmation);
                const revise = button(placement ? "Revise details" : "Revise dates", async () => {
                    if (recovery.pending || !window.privateWorkflowActive(confirmation)) return;
                    const fresh = await recovery.guard(async () => {
                        const source = await academicSource(confirmation, sectionRow, student, choices.enrollment_id);
                        if (placement && source && !source.can_correct_posting_term)
                            throw Object.assign(new Error(recovery.labels.denied), { status: 403 });
                        return source;
                    });
                    if (window.privateWorkflowActive(confirmation)) return academicDates(sectionRow, student, fresh, back, values);
                }, "btn-link");
                confirmation.append(revise);
                recovery.mount(confirmation, {
                    label: placement ? "Confirm details" : "Confirm dates", revise: [revise],
                    checkSaved: {label:receipts.L.date_receipt_check,failed:receipts.L.date_receipt_failed,
                        read:async () => ({receipt:await receipts.read(review.operation_id,review)})},
                    commit: () => recovery.guard(async () => {
                        const result = await request(`${base}commit/`, "POST", { review_token: review.review_token });
                        if (!window.privateWorkflowActive(confirmation)) return null;
                        await readAfterGrade(() => academicSource(confirmation, sectionRow, student, choices.enrollment_id));
                        return result;
                    }),
                    saved: async result => {
                        if (window.privateWorkflowActive(confirmation)) {
                            if (result?.receipt) receipts.showRecovered(result.receipt);
                            else await back();
                        }
                    },
                });
            }, submit);
        });
    }
    async function gradeHistory(sectionRow, student, back) {
        const body = openDrawer("Grade history", "ACADEMIC RECORD", { studentId: student.student_id });
        body.append(button("Back to record", back, "btn-link"));
        let selectedCheck = false;
        let credit = null;
        await pages(
            body,
            async (cursor) => {
                let page;
                try {
                    page = await decisionControls(body).guard(async () => {
                        const result = await request(
                            `/sis/sections/${sectionRow.id}/students/${student.student_id}/grade-history/`,
                            "POST",
                            { enrollment_id: student.id, cursor: cursor || null },
                        );
                        if (result?.student_id !== student.student_id || result.section_id !== sectionRow.id
                            || result.enrollment_id !== student.id || typeof result.credit_id !== "string"
                            || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(result.credit_id)
                            || credit !== null && result.credit_id !== credit) {
                            throw Object.assign(new Error(), { status: 403 });
                        }
                        if (!credit && window.privateWorkflowActive(body)
                            && (result.can_review_scores === true || ui.can('sis:gradebook:amend') && ui.can('sis:student:read'))) {
                            body.append(finalGradeReceipts(body, sectionRow.id, student, result.credit_id).finder());
                        }
                        credit = result.credit_id;
                        return result;
                    });
                    if (!page || !window.privateWorkflowActive(body)) return null;
                } catch (error) {
                    // The private decision guard already cleared the drawer and focused its alert.
                    if ([401, 403, 404].includes(error.status)) return null;
                    if (error.status !== 409) throw error;
                    if (window.privateWorkflowActive(body)) {
                        body.replaceChildren(
                            node("p", { role: "status" }, gradeLabels.registration_changed),
                            button("Back to record", back, "btn-link"),
                        );
                    }
                    return { items: [], next_after: null };
                }
                if (
                    !selectedCheck && body.isConnected && page.credit_id && ui.historyChecks &&
                    ["sis:history:verify", "sis:audit:read", "sis:student:read"].every(ui.can)
                ) {
                    selectedCheck = true;
                    body.prepend(
                        button(ui.historyCheckLabels.check_credit, () =>
                            ui.historyChecks().open("credit", page.credit_id, back, { studentId: student.student_id }),
                        ),
                    );
                }
                return { ...page, next_after: page.next_cursor };
            },
            (page) => {
                const scores = page.can_review_scores === true ? window.createAcceptedScoreReview({
                    root: body, node, button, request, labels: gradeLabels, guard: decisionControls(body).guard,
                    section: sectionRow.id, student: student.student_id, enrollment: student.id, credit: page.credit_id,
                    changed: () => {
                        const notice = node("p", { role: "alert", tabindex: "-1" }, gradeLabels.registration_changed);
                        body.replaceChildren(notice, button("Back to record", back, "btn-link"));
                        notice.focus();
                    },
                }) : null;
                return node(
                    "div",
                    {},
                    page.earlier_history_unknown
                        ? node(
                              "p",
                              { class: "alert alert-info" },
                              "Earlier history is unknown. An observation preserves the facts first seen by the new history system.",
                          )
                        : null,
                    page.items.length
                        ? grid(
                              [
                                  "Decision",
                                  "Grade or course",
                                  "Academic detail change",
                                  "Effective",
                                  "Recorded",
                              ],
                              page.items.map((item) => [
                                  item.credit_unit_correction
                                      ? "Grade and credit units corrected"
                                      : item.withdrawal_quantity_reconciled
                                        ? "Withdrawn credits reconciled"
                                        : {
                                              registration: "Registration accepted",
                                              observed_existing: "Existing facts observed",
                                              grade_decided: "Grade decision",
                                              registered_credits_corrected: "Registered credits corrected",
                                              correction_requested: "Grade correction requested",
                                              correction_approved: "Grade correction approved",
                                              correction_rejected: "Grade correction rejected",
                                              correction_cancelled: "Grade correction cancelled",
                                              completion_recorded: "Actual completion date recorded",
                                              period_recorded: "Source academic period recorded",
                                              posting_term_corrected: "Academic posting term corrected",
                                              course_accepted: "Course publication accepted",
                                              course_corrected: "Awarded course corrected",
                                              dropped: "Course dropped",
                                              reinstated: "Withdrawal reinstated",
                                          }[item.action] || "Academic decision",
                                  ["course_accepted", "course_corrected"].includes(item.action)
                                      ? `${item.course_code} · ${item.course_title}`
                                      : item.grade_code
                                        ? `${item.grade_code}${item.coursework_summary ? ` · Coursework ${calculationUi().comparisonText(item.coursework_summary)} · ${calculationUi().policyText(item.coursework_summary.grade_policy, item.coursework_summary.grade_policy_context)}` : ""}`
                                        : "—",
                                  node('div', {}, item.action === "posting_term_corrected"
                                      ? `${item.previous_posting_term_code || "Earlier label unknown"} → ${item.posting_term_code}`
                                      : item.registered_credit_correction
                                        ? `${item.registered_credit_correction.previous_registered_milli / 1000} → ${item.registered_credit_correction.registered_milli / 1000} registered credits`
                                      : item.registered_credit_restoration
                                        ? `Kept ${item.registered_credit_restoration.registered_milli / 1000} registered credits; originally ${item.registered_credit_restoration.original_milli / 1000}. Accepted corrections preserved: ${item.registered_credit_restoration.correction_count}.`
                                      : item.credit_unit_correction
                                        ? `${item.credit_unit_correction.previous_attempted_milli / 1000} → ${item.credit_unit_correction.attempted_milli / 1000} credits`
                                        : item.action === "completion_recorded"
                                          ? `${item.previous_completed_on || "Unknown"} → ${item.completed_on || "Unknown"}`
                                          : item.action === "period_recorded"
                                            ? `${item.previous_academic_on || "Unknown"} → ${item.academic_on || "Unknown"}`
                                            : "—",
                                  item.ceu_preservation ? node('p', { class: 'text-break mb-0' },
                                      window.reinstatementCeuText(item.ceu_preservation, ui.ceuLabels)) : null),
                                  item.effective_at,
                                  scores && item.action === "grade_decided" && item.coursework_summary
                                      ? node("div", {}, item.recorded_at, scores.toggle(item.version))
                                      : item.recorded_at,
                              ]),
                              "Academic grade decisions",
                          )
                        : node("p", {}, "No recorded decisions yet."),
                    scores?.panel ?? null,
                );
            },
        );
    }

    async function studentRecord(sectionRow, student, back) {
        const body = openDrawer(`${student.given_name} ${student.family_name}`, "GRADES & ATTENDANCE", { studentId: student.student_id });
        const controls = decisionControls(body);
        let changed = false;
        async function read(path, data = {}) {
            if (changed) return null;
            try {
                const page = await controls.guard(() => request(path, "POST", { ...data, enrollment_id: student.id }));
                return changed || !window.privateWorkflowActive(body) ? null : page;
            } catch (error) {
                if (error.status !== 409) throw error;
                changed = true;
                const status = node("p", { role: "alert", tabindex: "-1" }, gradeLabels.registration_changed);
                body.replaceChildren(status, button("Back to roster", back, "btn-link"));
                status.focus();
                return null;
            }
        }
        body.append(button("Back to roster", back, "btn-link"));
        const final = area("Final grade");
        const attendance = area("Attendance");
        const scores = area("Assignment scores");
        const navigation = node("nav", {
            class: "record-section-nav",
            "aria-label": "Gradebook sections",
        });
        for (const [title, target] of [
            ["Final grade", final],
            ["Attendance", attendance],
            ["Scores", scores],
        ]) {
            const heading = target.querySelector("h3");
            heading.tabIndex = -1;
            navigation.append(
                button(
                    title,
                    () => {
                        heading.focus({ preventScroll: true });
                        heading.scrollIntoView({
                            block: "start",
                            behavior: "instant",
                        });
                    },
                    "record-jump-link",
                ),
            );
        }
        body.append(
            recordSummary([
                ["Institutional ID", student.institutional_id],
                ["Section", sectionRow.code || "Not specified"],
                ["Term", sectionRow.term_code || "Not specified"],
            ]),
            navigation,
            final,
            attendance,
            scores,
        );
        const scoresLoading = node("p", { class: "form-text", role: "status" }, "Loading assignment scores…");
        scores.append(scoresLoading);
        final.append(
            node("p", {}, `Current grade: ${student.grade_code || "Not graded"}`),
            node(
                "div",
                { class: "inline-actions" },
                button(
                    student.grade_code ? "Review final grade" : "Record final grade",
                    () => recordFinalGrade(sectionRow, student, back),
                    "btn-primary",
                ),
                button("Grade history", () => gradeHistory(sectionRow, student, back)),
            ),
        );
        let term = null;
        const recordAttendance = button("Record attendance", () => attendanceForm(sectionRow, student, back, null, term));
        recordAttendance.disabled = true;
        attendance.append(recordAttendance);
        await pages(
            attendance,
            (after) =>
                read(`/sis/sections/${sectionRow.id}/students/${student.student_id}/attendance/`, {
                    after,
                }),
            (page) => {
                term = page.term;
                recordAttendance.disabled = !term?.starts_on || !term?.ends_on;
                return node(
                    "div",
                    {},
                    node(
                        "p",
                        { class: "form-text" },
                        ["present", "absent", "late", "excused"]
                            .map((key) => `${key}: ${page.counts[key] || 0}`)
                            .join(" · "),
                    ),
                    page.items.length
                        ? grid(
                              ["Class date", "Mark", "Action"],
                              page.items.map((item) => [
                                  item.held_on,
                                  badge(item.status),
                                  button("Correct mark", () =>
                                      attendanceForm(sectionRow, student, back, item, term),
                                  ),
                              ]),
                              "Recorded attendance",
                          )
                        : node("p", {}, "No attendance has been recorded."),
                );
            },
        );
        if (changed || !window.privateWorkflowActive(body)) return;
        scoresLoading.remove();
        try {
            const summary = await read(
                `/sis/sections/${sectionRow.id}/students/${student.student_id}/gradebook-summary/`,
            );
            if (changed || !window.privateWorkflowActive(body)) return;
            scores.append(calculationUi().panel(summary));
        } catch (error) {
            if (changed || !window.privateWorkflowActive(body)) return;
            if ([401, 403, 404].includes(error.status)) throw error;
            scores.append(
                node(
                    "p",
                    { class: "alert alert-warning", role: "status" },
                    "The running average is unavailable. You can still review individual scores and official grades.",
                ),
            );
        }
        await pages(
            scores,
            (after) =>
                read(`/sis/sections/${sectionRow.id}/students/${student.student_id}/score-page/`, {
                    after,
                }),
            (page) =>
                page.items.length
                    ? grid(
                          ["Assignment", "Earned / possible", "Calculation", "Action"],
                          page.items.map((item) => [
                              item.title,
                              calculationUi().scoreLabel(item),
                              calculationUi().assignmentLabel(item),
                              button("Enter score", async () => {
                                  const form = await flow(
                                      "Save score",
                                      [
                                          [
                                              "earned_hundredths",
                                              "Points earned (blank clears score)",
                                              "hundredths",
                                              "",
                                              false,
                                          ],
                                          ["excused", "Excuse this assignment", "checkbox", "", false],
                                      ],
                                      `/sis/assignments/${item.assignment_id}/scores/`,
                                      (data) => ({
                                          ...data,
                                          earned_hundredths: data.earned_hundredths ?? null,
                                          student_id: student.student_id,
                                          enrollment_id: student.id,
                                          assignment_revision: item.assignment_revision,
                                          version: Number(item.version),
                                      }),
                                      () => studentRecord(sectionRow, student, back),
                                      {
                                          excused: item.excused === true,
                                          earned_hundredths:
                                              item.earned_hundredths == null
                                                  ? ""
                                                  : Number(item.earned_hundredths) / 100,
                                      },
                                      "",
                                      { studentId: student.student_id },
                                  );
                                  form.elements.earned_hundredths.max =
                                      Number(item.score_limit_hundredths) / 100;
                                  const help = node(
                                      "p",
                                      { class: "form-text", id: "score-point-limit" },
                                      `Base: ${Number(item.possible_hundredths) / 100} points. Bonus limit: ${Number(item.bonus_hundredths) / 100} points. Maximum earned: ${Number(item.score_limit_hundredths) / 100} points. Excused work is omitted from the average without clearing the entered mark. Uncheck to include it again.`,
                                  );
                                  form.elements.earned_hundredths.setAttribute("aria-describedby", help.id);
                                  form.elements.excused.setAttribute("aria-describedby", help.id);
                                  form.append(help);
                              }),
                          ]),
                          "Assignment scores",
                      )
                    : node("p", {}, "No assignments have been defined."),
        );
    }
    async function attendanceForm(section, student, back, record = null, term = null) {
        const descriptors = [
            ["held_on", "Class date", "date"],
            ["status", "Attendance", "choice", ["present", "absent", "late", "excused"]],
        ];
        const form = await flow(
            record ? "Save attendance correction" : "Save attendance",
            descriptors,
            `/sis/sections/${section.id}/attendance/`,
            (data) => ({
                ...data,
                student_id: student.student_id,
                enrollment_id: student.id,
                ...(record ? { held_on: record.held_on, revision: record.revision } : {}),
            }),
            () => studentRecord(section, student, back),
            record || {},
            record
                ? "This corrects the selected mark and checks its current revision before saving."
                : "Attendance must fall within the term. To change an existing mark, use its Correct mark action in the attendance history.",
            { layout: "attendance_mark", studentId: student.student_id },
        );
        if (record) form.elements.held_on.readOnly = true;
        if (term) {
            form.elements.held_on.min = term.starts_on;
            form.elements.held_on.max = term.ends_on;
        }
    }
    return {
        canLeave,
        section,
        recordFinalGrade,
        gradeHistory,
        reviewCoursePublication,
        gradeChanges,
        gradeChangePolicy,
        gradeChangeRecord,
    };
};
