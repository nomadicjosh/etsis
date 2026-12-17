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
                onclick: (event) => {
                    if (window.privateWorkflowActive(event.currentTarget)) return task(callback, event.currentTarget);
                },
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

    const graduation = window.createGraduation({ ...ui, labels: ui.graduationLabels, privacyLabels: ui.recordLabels });
    const status = (value) =>
        value === null ? "Unknown" : value ? "Active" : "Inactive";
    let activityStudio = null;
    function activities() {
        activityStudio ??= window.createStudentActivity({ node, request, task, openDrawer, recordSummary, table, invalidate: ui.invalidate });
        return activityStudio;
    }
    function activity(record, back) {
        return activities().open(record, back);
    }
    function activityHistory(record, back) {
        return activities().history(record, back);
    }

    let programDecisionStudio = null;
    function programDecisions() {
        programDecisionStudio ??= window.createStudentProgramDecisions({ node, request, task, openDrawer, recordSummary, table, invalidate: ui.invalidate });
        return programDecisionStudio;
    }
    const programStatus = (record, item, back) => programDecisions().status(record, item, back);
    const programStatusHistory = (record, item, back) => programDecisions().statusHistory(record, item, back);
    const primaryProgram = (record, item, back) => programDecisions().primary(record, item, back);
    const primaryHistory = (record, back) => programDecisions().primaryHistory(record, back);

    const programLabels = JSON.parse(document.getElementById('student-program-decision-labels').textContent);
    const assignmentLabels = { ...programLabels, receipt_find: programLabels.assignment_find,
        receipt_reference: programLabels.assignment_reference };
    async function assignmentReceipt(body, record, operation, expected = null) {
        return decisions.guard(body, async () => {
            const response = await request('/sis/students/' + record.id + '/programs/receipt/', 'POST', { operation_id: operation });
            if (!ui.active(body)) return;
            const saved = response?.receipt;
            if (saved === null) throw new Error(assignmentLabels.receipt_missing);
            if (saved?.student_id !== record.id || saved.person_id !== record.person_id || saved.operation_id !== operation
                || ![saved.assignment_id, saved.program_id, saved.entry_term_id].every(recordId)
                || ![saved.program_code, saved.program_title, saved.entry_term_code].every(value => typeof value === 'string' && value.trim())
                || !Number.isFinite(Date.parse(saved.effective_at))
                || (saved.action === 'change' ? !recordId(saved.from_assignment_id) || saved.from_assignment_id === saved.assignment_id
                    : saved.action !== 'assign' || saved.from_assignment_id !== null || saved.assignment_id !== operation)
                || (expected && (saved.assignment_id !== expected.assignment_id || saved.program_id !== expected.program_id
                    || saved.entry_term_id !== expected.entry_term_id || saved.from_assignment_id !== (expected.before?.assignment_id ?? null)
                    || saved.program_code !== expected.source.program_code || saved.program_title !== expected.source.program_title
                    || saved.entry_term_code !== expected.source.entry_term_code))) {
                throw Object.assign(new Error(), { status: 403 });
            }
            return saved;
        });
    }
    function earlierCoursework(record, assignment, back) {
        return button(programLabels.review_earlier, () => ui.degreeAudit().reviewEarlierWork(
            record.id, assignment, back), "btn-primary");
    }
    function showAssignmentReceipt(record, saved, back) {
        const change = saved.action === 'change';
        const title = change ? programLabels.change_recorded : programLabels.assignment_recorded;
        const body = openDrawer(title, undefined, { studentId: record.id });
        const heading = node('h3', { class: 'h5 text-break', tabindex: '-1' }, saved.program_code + ' · ' + saved.program_title);
        body.append(heading, node('p', {}, saved.entry_term_code + ' · ' + new Date(saved.effective_at).toLocaleString()),
            node('p', { class: 'text-break' }, programLabels.assignment_reference + ' · ' + saved.operation_id));
        if (change) body.append(node('p', {}, programLabels.assignment_previous));
        body.append(node('p', {}, programLabels.assignment_original), button(programLabels.assignment_back, back));
        if (change && can("sis:academic-work:scope") && can("sis:student:read")) {
            body.append(earlierCoursework(record, saved.assignment_id, back));
        }
        heading.focus();
    }
    async function assignProgram(record, back, preset = {}, changing = false) {
        const body = openDrawer(
            changing ? "Change program" : "Assign an additional program",
            "REGISTRAR DECISION",
            { studentId: record.id },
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
                if (preview?.student_id !== record.id || preview.program_id !== data.program_id
                    || preview.entry_term_id !== data.entry_term_id || !recordId(preview.operation_id)
                    || !recordId(preview.assignment_id) || typeof preview.review_token !== 'string' || !preview.review_token
                    || (changing ? !recordId(preview.before?.assignment_id) : preview.operation_id !== preview.assignment_id)) {
                    await decisions.guard(body, () => { throw Object.assign(new Error(), { status: 403 }); });
                    return;
                }
                const source = preview.source;
                const cohort = source.cohort;
                const confirmation = openDrawer(
                    changing ? "Confirm program change" : "Confirm program assignment",
                    "REVIEWED DECISION",
                    { studentId: record.id },
                );
                const revise = button(changing ? "Revise program change" : "Revise assignment", async () => {
                    const loading = openDrawer(ui.academicWorkLabels.program_refresh);
                    loading.append(node('p', { role: 'status' }, ui.academicWorkLabels.loading));
                    const current = await decisions.guard(loading, () => request(`/sis/students/${record.id}/record/`));
                    if (!ui.active(loading)) return;
                    if (current?.id !== record.id || current.person_id !== record.person_id) {
                        await decisions.guard(loading, () => { throw Object.assign(new Error(), { status: 403 }); });
                        return;
                    }
                    await assignProgram(current, back, data, changing);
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
                confirmation.append(node('p', { class: 'text-break' }, programLabels.assignment_reference + ' · ',
                    node('code', { class: 'text-body' }, preview.operation_id)), node('p', { class: 'form-text' }, programLabels.assignment_help));
                decisions.mount(confirmation, {
                    checkSaved: {
                        label: programLabels.assignment_check, failed: programLabels.receipt_missing,
                        read: async () => ({ checked: await assignmentReceipt(confirmation, record, preview.operation_id, preview) }),
                    },
                    label: changing ? "Confirm program change" : "Confirm program assignment",
                    revise: [revise],
                    commit: async () => {
                        const result = await request(
                            `/sis/students/${record.id}/programs/${changing ? "change" : "assign"}/commit/`,
                            'POST', { review_token: preview.review_token },
                        );
                        if (result?.operation_id !== preview.operation_id || result.assignment_id !== preview.assignment_id
                            || result.status !== 'active' || (changing && (result.from_assignment_id !== preview.before.assignment_id
                                || result.previous_status !== 'closed'))) throw new Error(assignmentLabels.receipt_missing);
                        return result;
                    },
                    saved: async result => {
                        if (result.checked) return showAssignmentReceipt(record, result.checked, back);
                        if (changing && can("sis:academic-work:scope") && can("sis:student:read")) {
                            const completed = openDrawer("Program changed", "REGISTRAR DECISION RECORDED", { studentId: record.id });
                            completed.append(node("h3", {}, `${source.program_code} · ${source.program_title}`),
                                node("p", { role: "status" }, programLabels.change_recorded),
                                node("p", {}, "Review earlier coursework to choose records that may support the new pursuit. Each selected record requires an explicit reuse approval."),
                                earlierCoursework(record, result.assignment_id, back),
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

    const recordId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i.test(value);
    const recordLabels = ui.recordLabels;
    function retireRecord(body) {
        if (!ui.active(body)) return;
        disposeActionMenus(body);
        const status = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' }, recordLabels.record_cleared);
        body.replaceChildren(status);
        ui.invalidate(body, { retiredTitle: recordLabels.record_unavailable });
        status.focus();
    }

    async function student(id) {
        const pendingView = openDrawer(recordLabels.record_title, recordLabels.record_review, { pendingPrivacy: true });
        if (!recordId(id)) return retireRecord(pendingView);
        const loading = node('p', { role: 'status', class: 'form-text', tabindex: '-1' }, recordLabels.record_loading);
        pendingView.append(loading);
        const back = () => student(id);
        let record;
        try {
            record = await request(`/sis/students/${id}/record/`);
        } catch (error) {
            if (!ui.active(pendingView)) return;
            if ([401, 403, 404].includes(error.status)) return retireRecord(pendingView);
            ui.clearPrivacy(pendingView);
            loading.setAttribute('role', 'alert');
            loading.textContent = recordLabels.record_failed;
            pendingView.append(button(recordLabels.record_retry, back));
            loading.focus();
            return;
        }
        if (!ui.active(pendingView)) return;
        if (record?.id !== id || !recordId(record.person_id) || typeof record.active !== 'boolean'
            || ![record.given_name, record.family_name, record.institutional_id].every(value => typeof value === 'string')) {
            return retireRecord(pendingView);
        }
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
        if (can('sis:agreements:read') && can('sis:student:read')) extra.push(button(ui.agreementLabels.title,
            () => window.createEnrollmentAgreements({node,request,task,staff:true,can,labels:ui.agreementLabels,
                open:(title, publication = false) => openDrawer(title, undefined,
                    publication ? { skipPrivacy: true } : { studentId: id }),
                invalidate:ui.invalidate}).list(id,back)));
        if (['sis:aid:eligibility:read', 'sis:student:read', 'sis:isir:read', 'sis:aid:sap:read'].every(can))
            extra.push(button(ui.eligibilityLabels.title, () => ui.aidEligibility().list(id, back)));
        if (can('sis:aid:sap:read') && can('sis:student:read'))
            extra.push(button(ui.sapLabels.title, () => ui.sapAssessments().list(id, back)));
        if (can('sis:student:read')) extra.push(button(ui.ceuLabels?.earned_records || 'Earned CEU records',
            () => window.createEarnedCeus({ node, request, task, openDrawer, invalidate: ui.invalidate, labels: ui.ceuLabels }).records(id, back)));

        if (can('sis:history:verify') && can('sis:audit:read') && can('sis:student:read'))
            extra.push(button('Check academic history', () => ui.historyChecks().open('student', id, back, { studentId: id })));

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
                        rows: response => {
                            const credits = response?.credits;
                            const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
                            if (response?.student_id !== id || !Array.isArray(credits)
                                || !credits.every(item => item?.student_id === id && validId(item.id)
                                    && ['transfer', 'institutional'].includes(item.credit_type)
                                    && (item.source_id == null || validId(item.source_id))
                                    && (item.section_id == null || validId(item.section_id)))
                                || new Set(credits.map(item => item.id)).size !== credits.length) {
                                throw Object.assign(new Error(), { status: 403 });
                            }
                            return credits;
                        },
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
                                                                          id: item.source_id,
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
                                                                    { id: item.source_id, student_id: id },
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
                                                                                  id: item.source_id,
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
            extra.push(button("Activity history", () => activityHistory(record, back)));
            extra.push(button("Primary-program history", () => primaryHistory(record, back)));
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
        if (can('sis:registration:manage') && can('sis:student:read')) programs.append(window.privateReceiptFinder({
            node, task, body, labels: assignmentLabels,
            read: operation => assignmentReceipt(body, record, operation),
            show: saved => { if (saved && ui.active(body)) showAssignmentReceipt(record, saved, back); },
        }));
        const information = node("p", {
            class: "form-text",
            role: "status",
            "aria-live": "polite",
        });
        const content = node("div", { class: 'program-assignments' });
        let cursor = '', stack = [], nextAfter = null, busy = false, failed = null;
        const pageButton = (label, run) => node('button', {
            type: 'button', class: 'btn btn-outline-primary',
            onclick: event => {
                if (!busy && ui.active(body) && programs.contains(event.currentTarget) && !event.currentTarget.disabled) task(run);
            },
        }, label);
        const previous = pageButton(recordLabels.programs_previous, () => load(stack.at(-1), stack.slice(0, -1)));
        const next = pageButton(recordLabels.programs_next, () => load(nextAfter, [...stack, cursor]));
        const retry = pageButton(recordLabels.programs_retry, () => load(failed.after, failed.stack));
        programs.append(information, content, node('div', { class: 'inline-actions' }, previous, next, retry));
        function syncPage() {
            previous.disabled = busy || !stack.length;
            next.disabled = busy || !nextAfter;
            retry.disabled = busy || !failed;
            retry.hidden = !failed;
        }
        async function load(after, history) {
            if (busy || !ui.active(body)) return;
            busy = true;
            syncPage();
            information.setAttribute('role', 'status');
            information.textContent = recordLabels.programs_loading;
            let page;
            try {
                page = await request(`/sis/students/${id}/programs/`, 'POST', { after });
            } catch (error) {
                if (!ui.active(body)) return;
                if ([401, 403, 404].includes(error.status)) return retireRecord(body);
                failed = { after, stack: history };
                busy = false;
                syncPage();
                information.setAttribute('role', 'alert');
                information.textContent = recordLabels.programs_failed;
                retry.focus();
                return;
            }
            if (!ui.active(body)) return;
            if (!Array.isArray(page?.items) || page.items.length > 50
                || page.items.some(item => !recordId(item?.id) || item.student_id !== undefined && item.student_id !== id)
                || new Set(page.items.map(item => item.id)).size !== page.items.length
                || page.next_after != null && (!recordId(page.next_after) || page.next_after !== page.items.at(-1)?.id
                    || page.next_after === after || history.includes(page.next_after))) return retireRecord(body);
            const focusPage = Boolean(failed) || after !== cursor;
            cursor = after;
            stack = history;
            nextAfter = page.next_after;
            failed = null;
            busy = false;
            syncPage();
            information.textContent = recordLabels.programs_count.replace('{count}', String(page.items.length))
                + (nextAfter ? ' ' + recordLabels.programs_more : '');
            if (focusPage) { information.tabIndex = -1; information.focus(); }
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
                                      () => ui.historyChecks().open('standing', item.id, back, { studentId: id })));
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
                                          programStatusHistory(record, item, back),
                                      ),
                                  );
                                  extra.push(
                                      button("Matriculation cohort", () =>
                                          ui.calendar().studentCatalog(record, item, back),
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
                                              () => programStatus(record, item, back),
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
        await load('', []);
        if (
            ui.active(body) && can("sis:registration:manage") &&
            record.primary_program_status !== "closed"
        )
            await registration(body, {
                id,
                person_id: record.person_id,
                active: record.active,
                given_name: record.given_name,
                family_name: record.family_name,
                institutional_id: record.institutional_id,
            }, { active: () => ui.active(body), denied: () => retireRecord(body), labels: recordLabels });
        if (ui.active(body) && can("sis:restrictions:manage"))
            await ui.restrictions().list(body, { id, person_id: record.person_id, active: record.active });
    }
    let specializationStudio = null;
    async function specializations(studentId, assignment, back, context = 'student') {
        specializationStudio ??= window.createStudentSpecializations({ node, request, task, openDrawer, recordSummary, invalidate: ui.invalidate,
            requirements: (base, choice, resume) => specializationRequirements(base, choice, resume) });
        return specializationStudio.open(studentId, assignment, back, context);
    }
    let specializationRequirementsStudio = null;
    function specializationRequirements(base, choice, back) {
        specializationRequirementsStudio ??= window.createStudentSpecializationRequirements({ node, request, task, openDrawer, recordSummary, invalidate: ui.invalidate,
            tree: item => ui.degreeAudit().requirementsTree(item),
            progress: (path, resume) => ui.degreeAudit().specializationProgress(path, resume),
            exceptions: (path, resume) => ui.degreeAudit().specializationExceptions(path, resume) });
        return specializationRequirementsStudio.open(base, choice, back);
    }
    return { student, specializations, graduationFromProgress: graduation.fromRecordedProgress };
};
