/* Staff hiatus history. Comments and amendment reasons stay in memory and render as text. */
window.createWorkspaceHiatus = function (ui) {
    "use strict";
    const { node, request, task, table, badge, buildForm, formData, flow, openDrawer } = ui;
    const active = window.privateWorkflowActive;
    const decisions = window.createAcademicDecisionControls({ node, task, active,
        labels: ui.academicWorkLabels, onDenied: body => ui.invalidate(body, { retiredTitle: ui.privacyLabels.record_unavailable }) });
    const labels = ui.recoveryLabels;
    function scoped(value, valid) {
        if (!valid) throw Object.assign(new Error(ui.academicWorkLabels.decision_denied), { status: 403 });
        return value;
    }
    const reference = id => typeof id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(id);
    function validPage(value, after) {
        const rows = value?.items;
        return value?.after === after && Array.isArray(rows) && rows.length <= 50
            && rows.every((row, index) => reference(row?.id)
                && (index ? row.id < rows[index - 1].id : !after || row.id < after))
            && (value.next_after === null || rows.length === 50 && value.next_after === rows.at(-1).id);
    }
    async function amendments(student, id, after = null) {
        const value = await request(`/sis/students/${student}/hiatuses/${id}/history/`, "POST", after ? { after } : {});
        return scoped(value, value?.student_id === student && value.hiatus_id === id && validPage(value, after || null));
    }
    async function historyPage(student, after = null) {
        const value = await request(`/sis/students/${student}/hiatuses/`, "POST", after ? { after } : {});
        return scoped(value, value?.student?.id === student && validPage(value, after || null)
            && value.items.every(item => item?.student_id === student));
    }
    async function reviewFor(student, path, data, hiatus = null) {
        const value = await request(path, "POST", data);
        return scoped(value, value?.student?.id === student && (!hiatus || value.hiatus_id === hiatus));
    }
    function returnReceipt(value, hiatus, operation) {
        return scoped(value, value?.hiatus_id === hiatus && value.operation_id === operation);
    }
    async function savedRead(body, read, missing) {
        return decisions.guard(body, async () => {
            try { return await read(); }
            catch (error) { if (error.status === 404) throw new Error(missing); throw error; }
        });
    }
    const creditNotice = summary => summary && node('p', { class: 'alert alert-info mt-2' }, summary.minor > 0
        ? (ui.creditLabels?.review || 'Scheduled account credit: {amount}. This reduces registration charges; it does not issue a cash refund.')
            .replace('{amount}', ui.money(summary.minor, summary.currency))
        : (ui.creditLabels?.none || 'No additional registration-charge credit is due under this schedule.'));
    const button = (label, callback, style = "btn-outline-primary", settled = () => {}) =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${style}`,
                onclick: (event) => task(callback, event.currentTarget).finally(settled),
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
    const explanation =
        "Record a hiatus through a guided review of course and activity changes. End-date corrections keep an amendment history. Codes and start dates stay fixed; void an incorrect history record and create a replacement.";
    const choices = [
        "LOA — Leave of absence",
        "W — Withdrawal",
        "SA — Study abroad",
        "ILLN — Illness",
        "DISM — Dismissal",
    ];
    async function choose() {
        const body = openDrawer("Student hiatus history", "REGISTRAR RECORDS", { skipPrivacy: true, record: null });
        const form = await buildForm([["student_id", "Student", "lookup", "registrationstudents"]]);
        if (!active(body)) return;
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Open hiatus history",
        );
        form.append(submit);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (active(body) && form.reportValidity()) await page(form.elements.student_id.value);
            }, submit);
        });
        body.append(form);
    }
    async function pages(container, initial, fetchPage, render, label, position = {}) {
        let after = position.after || "",
            nextAfter = null,
            stack = position.stack || [],
            loading = false;
        const content = node("div"),
            status = node("p", {
                role: "status",
                "aria-live": "polite",
                class: "form-text",
            });
        const previous = button(
            `Previous ${label} page`,
            () => load(stack.at(-1) || "", stack.slice(0, -1)),
            undefined,
            controls,
        );
        const next = button(
            `Next ${label} page`,
            () => load(nextAfter, [...stack, after]),
            undefined,
            controls,
        );
        container.append(
            status,
            node(
                "nav",
                { class: "inline-actions mb-3", "aria-label": `${label} pages` },
                previous,
                next,
            ),
            content,
        );
        function controls() {
            previous.disabled = loading || !stack.length;
            next.disabled = loading || !nextAfter;
        }
        function show(result) {
            nextAfter = result.next_after;
            content.replaceChildren(render(result.items, { after, stack }));
            status.textContent = `${result.items.length} records on this page.${nextAfter ? " More are available." : ""}`;
            controls();
        }
        async function load(cursor, history) {
            if (loading) return;
            loading = true;
            controls();
            try {
                const root = container.closest('.record-task-content') || container;
                const result = await decisions.guard(root, () => fetchPage(cursor));
                if (!active(container)) return;
                after = cursor;
                stack = history;
                show(result);
            } finally {
                loading = false;
                controls();
            }
        }
        show(initial);
    }
    async function page(student, position = {}) {
        const pendingView = openDrawer("Student hiatus history", "RECORD REVIEW", { pendingPrivacy: true });
        pendingView.append(
            node("p", { role: "status", class: "form-text" }, "Loading record details…"),
        );
        const result = await decisions.guard(pendingView, () => historyPage(student, position.after));
        if (!active(pendingView)) return;
        const body = openDrawer("Student hiatus history", "REGISTRAR RECORDS", { studentId: student });
        body.append(
            node(
                "p",
                {},
                `${result.student.given_name} ${result.student.family_name} · ${result.student.institutional_id}`,
            ),
            node("p", { class: "form-text" }, explanation),
            button("Record a hiatus", () => create(student), "btn-primary"),
            node(
                "p",
                { class: "form-text" },
                `Status as of ${result.today} (${result.timezone}). End dates include the entire day. Records of the same type cannot overlap unless voided.`,
            ),
        );
        const panel = node("section", {
            class: "record-section",
            "aria-label": "Hiatus records",
        });
        body.append(panel);
        await pages(
            panel,
            result,
            after => historyPage(student, after),
            (rows, cursor) =>
                rows.length
                    ? grid(
                          ["Type", "From", "Through", "State", "Action"],
                          rows.map((item) => [
                              item.label,
                              item.starts_on,
                              item.ends_on || "Open-ended",
                              badge(item.state),
                              button("Review hiatus", () => record(student, item.id, null, cursor)),
                          ]),
                          "Student hiatus records",
                      )
                    : node("p", {}, "No hiatus history has been recorded."),
            "hiatus",
            position,
        );
        if (position.id && active(panel)) {
            const index = result.items.findIndex(item => item.id === position.id);
            const target = panel.querySelectorAll('tbody button')[index] || panel.querySelector('[role="status"]');
            target.tabIndex = index < 0 ? -1 : 0;
            target.focus();
        }
    }
    async function create(student, draft = {}) {
        const body = openDrawer("Record a student hiatus", "DETAILS → REVIEW → CONFIRM", { studentId: student });
        const fields = [
            ["code", "Hiatus type", "choice", choices],
            ["starts_on", "Effective start date", "date"],
            ["ends_on", "End date (optional)", "date", "", false],
            ["note", "Private staff comment", "textarea"],
        ];
        const form = await buildForm(
            fields,
            {
                ...draft,
                code: choices.find((choice) => choice.startsWith(`${draft.code} —`)) || choices[0],
            },
            { layout: "student_hiatus" },
        );
        if (!active(body)) return;
        const dates = () => {
            form.elements.ends_on.min = form.elements.starts_on.value;
        };
        form.elements.starts_on.addEventListener("input", dates);
        dates();
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review hiatus plan",
        );
        form.append(submit);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const data = { ...draft, ...formData(form, fields) };
                data.code = data.code.split(" — ")[0];
                if (draft.code && draft.code !== data.code) {
                    delete data.section_ids;
                    delete data.deactivate;
                }
                const submitted = JSON.stringify(formData(form, fields));
                const reviewed = await decisions.guard(body, () => reviewFor(
                    student, `/sis/students/${student}/hiatus-workflow/review/`, data,
                ));
                if (!active(body) || !active(form)) return;
                if (submitted !== JSON.stringify(formData(form, fields))) {
                    const latest = formData(form, fields);
                    latest.code = latest.code.split(" — ")[0];
                    const retained = { ...data, ...latest };
                    if (latest.code !== data.code) { delete retained.section_ids; delete retained.deactivate; }
                    await create(student, retained); return;
                }
                await plan(student, data, reviewed);
            }, submit);
        });
        body.append(
            node(
                "p",
                { class: "form-text" },
                "First record the details. Next, review proposed course and student-activity changes. Nothing is applied until you confirm the plan.",
            ),
            form,
        );
    }
    async function plan(student, draft, reviewed) {
        const body = openDrawer("Review student hiatus plan", "DETAILS → REVIEW → CONFIRM", { studentId: student });
        const eligible = new Set(
            reviewed.courses.filter((course) => course.eligible).map((course) => course.section_id),
        );
        const selected = new Set(
            (draft.section_ids ?? reviewed.defaults.section_ids).filter((id) => eligible.has(id)),
        );
        const activity = node("input", {
            type: "checkbox",
            class: "form-check-input",
            id: "hiatus-deactivate",
            checked:
                reviewed.effective_now &&
                reviewed.student.active &&
                (draft.deactivate ?? reviewed.defaults.deactivate),
            disabled: !reviewed.effective_now || !reviewed.student.active,
        });
        const summary = node("p", { role: "status", "aria-live": "polite" });
        function announce() {
            summary.textContent = `${selected.size} course changes selected. Student activity after confirmation: ${activity.checked || !reviewed.student.active ? "Inactive" : "Active"}.`;
        }
        activity.addEventListener("change", announce);
        const change = button(
            labels.change_details,
            () => create(student, {
                ...draft,
                section_ids: [...selected],
                deactivate: activity.checked,
            }),
            "btn-link",
        );
        body.append(
            change,
            node(
                "p",
                { class: "form-text" },
                "This review is valid for 20 minutes. If it expires, change details to review again; your entered details are kept.",
            ),
            node("h3", {}, reviewed.label),
            node(
                "p",
                {},
                `${reviewed.student.given_name} ${reviewed.student.family_name} · ${reviewed.student.institutional_id}`,
            ),
            node(
                "p",
                {},
                `Effective date: ${reviewed.starts_on}. End date: ${reviewed.ends_on || "Open-ended"}.`,
            ),
            node(
                "p",
                { class: "form-text" },
                "Review every proposed action. During drop/add, course records are removed and their original course charges reversed. After drop/add, courses and charges remain with the term’s configured grade. Cash refunds require a separate review. Final grades are protected. Co-requisite rules apply to the entire selected course set; keeping a dependent course may prevent dropping its required companion.",
            ),
            node(
                "div",
                { class: "form-check mb-3" },
                activity,
                node(
                    "label",
                    { class: "form-check-label", for: "hiatus-deactivate" },
                    "Make student record inactive now",
                ),
            ),
            node(
                "p",
                { class: "form-text" },
                "Inactive student records cannot add new registrations. This does not disable sign-in or employment.",
            ),
            reviewed.effective_now
                ? null
                : node(
                      "p",
                      { class: "alert alert-info" },
                      "This is a scheduled date. Confirmation records the history only; immediate course and activity changes are unavailable.",
                  ),
        );
        const dropLabels = JSON.parse(document.getElementById('registration-drop-labels').textContent);
        const rows = reviewed.courses.map((course) => {
            const id = `hiatus-choice-${course.section_id}`;
            const control = node("input", {
                type: "checkbox",
                class: "form-check-input me-2",
                id,
                checked: selected.has(course.section_id),
                disabled: !course.eligible,
            });
            control.addEventListener("change", () => {
                if (control.checked) selected.add(course.section_id);
                else selected.delete(course.section_id);
                announce();
            });
            return [
                course.section_code,
                course.course_title,
                course.term_code,
                node('div', {}, course.basis === 'audit' && course.drop_policy
                    ? window.describeRegistrationDropReview({ basis: course.basis, outcome: course.drop_policy }, dropLabels)
                    : course.drop_policy ? course.drop_policy.delete_records
                        ? "Remove course · reverse course charge"
                        : `Retain course · grade ${course.drop_policy.grade_code} · keep charge`
                    : course.proposed_status === "D"
                      ? "Remove course · reverse course charge"
                      : "Withdraw (W)", creditNotice(course.withdrawal_credit), (course.tuition_refund ? window.tuitionRefundNotice(node, course.tuition_refund, ui.refundLabels, ui.money) : null)),
                node(
                    "div",
                    {},
                    node("label", { for: id }, control, `Apply to ${course.section_code}`),
                    course.reason ? node("p", { class: "form-text" }, course.reason) : null,
                ),
            ];
        });
        body.append(
            rows.length
                ? grid(
                      ["Section", "Course", "Term", "Proposed status", "Apply change"],
                      rows,
                      "Proposed course changes",
                  )
                : node("p", {}, "No open course enrollments need review for this date."),
            summary,
            node("h3", {}, "Staff comment"),
            node("p", { class: "text-break", style: "white-space: pre-wrap" }, draft.note),
            node(
                "p",
                { class: "alert alert-info" },
                "Early drops reverse their original course charges; late drops keep them. Finance reviews cash refunds and other adjustments separately.",
            ),
            node("p", {}, "Case reference: ", node("code", {}, reviewed.operation_id)),
            node(
                "p",
                { class: "form-text" },
                "After an interrupted response, keep your choices unchanged and retry, or check the saved case before starting another one.",
            ),
        );
        announce();
        let original = null;
        decisions.mount(body, {
            label: labels.confirm_hiatus,
            revise: [change, ...body.querySelectorAll('input:not(:disabled)')],
            commit: () => {
                original ??= { ...draft, operation_id: reviewed.operation_id, revision: reviewed.revision,
                    review_token: reviewed.review_token, section_ids: [...selected], deactivate: activity.checked };
                return request(`/sis/students/${student}/hiatus-workflow/commit/`, "POST", original);
            },
            saved: async result => {
                completed(student, scoped(result, result?.id === reviewed.operation_id));
                await ui.refreshDirectory();
            },
        });
        body.append(button(labels.check_case, async () => {
            await savedRead(body, () => request(`/sis/students/${student}/hiatuses/${reviewed.operation_id}/`), labels.case_missing);
            if (active(body)) await record(student, reviewed.operation_id);
        }));
    }

    function completed(student, result) {
        const body = openDrawer("Hiatus plan completed", "STUDENT RECORDS UPDATED", { studentId: student });
        body.append(
            node(
                "p",
                { role: "status" },
                `${result.impact.course_changes.length} course changes recorded. Student record: ${result.impact.student_active ? "Active" : "Inactive"}.`,
            ),
            node(
                "p",
                {},
                "The hiatus history and course changes were saved together. Early course charges were reversed; late charges were retained. Cash refunds require a separate financial review.",
            ),
            button("Review saved hiatus", () => record(student, result.id), "btn-primary"),
            button("Back to hiatus history", () => page(student)),
        );
    }
    async function returnDetails(student, value, draft = {}) {
        const body = openDrawer("Return from hiatus / readmission", "DETAILS → REVIEW → CONFIRM", { studentId: student });
        const fields = [
            ["return_on", "Return effective date", "date"],
            ["note", "Reason for return decision", "textarea"],
        ];
        const form = await buildForm(fields, draft, { layout: "student_hiatus_return" });
        if (!active(body)) return;
        const submit = node(
            "button",
            { type: "submit", class: "btn btn-primary" },
            "Review return plan",
        );
        form.append(submit);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                if (!form.reportValidity()) return;
                const data = { ...draft, ...formData(form, fields) };
                const submitted = JSON.stringify(formData(form, fields));
                const review = await decisions.guard(body, () => reviewFor(
                    student, `/sis/students/${student}/hiatuses/${value.id}/return/review/`, data, value.id,
                ));
                if (!active(body) || !active(form)) return;
                if (submitted !== JSON.stringify(formData(form, fields))) {
                    await returnDetails(student, value, { ...data, ...formData(form, fields) }); return;
                }
                returnPlan(student, value, data, review);
            }, submit);
        });
        body.append(
            node(
                "p",
                {},
                "Record the registrar's return decision after completing your institution's readmission requirements. Review the program and current registration hold effects before confirming.",
            ),
            form,
        );
    }
    function returnPlan(student, value, draft, review) {
        const body = openDrawer("Review return / readmission plan", "DETAILS → REVIEW → CONFIRM", { studentId: student });
        const activity = node("input", {
            type: "checkbox",
            id: "return-reactivate",
            class: "form-check-input",
            checked: !review.student.active && (draft.reactivate ?? false),
            disabled: review.student.active,
        });
        const change = button(
            labels.change_return,
            () => returnDetails(student, value, {
                ...draft,
                reactivate: activity.checked,
            }),
            "btn-link",
        );
        body.append(
            change,
            node(
                "p",
                {},
                `${review.student.given_name} ${review.student.family_name} · ${review.student.institutional_id}`,
            ),
            node(
                "p",
                {},
                `Primary program: ${review.primary_program.code} — ${review.primary_program.title}. Entry term: ${review.entry_term.code}.`,
            ),
            node(
                "p",
                {},
                `${review.hiatus_label}: ${review.hiatus_starts_on} through ${review.hiatus_ends_on}. Return effective date: ${review.return_on}.`,
            ),
            node(
                "p",
                {},
                `Current student record: ${review.student.active ? "Active" : "Inactive"}.`,
            ),
            node(
                "div",
                { class: "form-check mb-3" },
                activity,
                node(
                    "label",
                    { for: "return-reactivate", class: "form-check-label" },
                    "Reactivate student record now",
                ),
            ),
            node(
                "p",
                { class: "alert alert-info" },
                `Current registration hold effects: staff registration ${review.staff_registration_blocked ? "blocked" : "not blocked"}; self-service registration ${review.self_registration_blocked ? "blocked" : "not blocked"}. Reactivation keeps all holds in place. Each new registration still checks its term window, prerequisites and other eligibility rules.`,
            ),
            node(
                "p",
                {},
                "The hiatus ends before the return date; an earlier recorded end stays unchanged. Returning never restores dropped or withdrawn enrollments, changes employment or login access, or adjusts charges.",
            ),
            node("p", { class: "text-break", style: "white-space: pre-wrap" }, draft.note),
            node("p", {}, "Return reference: ", node("code", {}, review.operation_id)),
            node(
                "p",
                { class: "form-text" },
                "This review is valid for 20 minutes. If the response is interrupted, keep it to retry or check the saved return. Changing return details keeps your entries.",
            ),
        );
        let original = null;
        decisions.mount(body, {
            label: labels.confirm_return,
            revise: [change, ...body.querySelectorAll('input:not(:disabled)')],
            commit: () => {
                original ??= { ...draft, operation_id: review.operation_id, revision: review.revision,
                    review_token: review.review_token, reactivate: activity.checked };
                return request(`/sis/students/${student}/hiatuses/${value.id}/return/commit/`, "POST", original);
            },
            saved: async saved => {
                returnCompleted(student, value.id, returnReceipt(saved, value.id, review.operation_id));
                await ui.refreshDirectory();
            },
        });
        body.append(button(labels.check_return, async () => {
            const saved = await savedRead(body,
                async () => returnReceipt(await request(`/sis/students/${student}/hiatuses/${value.id}/returns/${review.operation_id}/`),
                    value.id, review.operation_id), labels.return_missing);
            if (active(body)) returnCompleted(student, value.id, saved);
        }));
    }

    function returnCompleted(student, hiatus, saved) {
        const body = openDrawer("Return decision recorded", "REGISTRAR RECORDS UPDATED", { studentId: student });
        const result = saved.result;
        body.append(
            node(
                "p",
                { role: "status" },
                `Return effective date: ${result.return_on}. Student record: ${result.student_active ? "Active" : "Inactive"}.`,
            ),
            node(
                "p",
                {},
                "Earlier enrollments, holds and charges remain unchanged. Registration eligibility is checked when a new course is requested.",
            ),
            node("p", {}, "Reference: ", node("code", {}, saved.operation_id)),
            button("Review saved hiatus", () => record(student, hiatus), "btn-primary"),
        );
    }
    async function record(student, id, focusEnrollment = null, position = {}) {
        const pendingView = openDrawer("Student hiatus", "RECORD REVIEW", { pendingPrivacy: true });
        pendingView.append(
            node("p", { role: "status", class: "form-text" }, "Loading record details…"),
        );
        const value = await decisions.guard(pendingView, async () => {
            const item = await request(`/sis/students/${student}/hiatuses/${id}/`);
            return scoped(item, item?.id === id && item.student_id === student);
        });
        if (!active(pendingView)) return;
        const body = openDrawer(value.label, "STUDENT HIATUS", { studentId: student });
        body.append(
            button("Back to hiatus history", () => page(student, { ...position, id }), "btn-link"),
            node("p", {}, `${value.starts_on} through ${value.ends_on || "open-ended"}`),
            badge(value.state),
            node(
                "p",
                { class: "form-text" },
                value.history_tracked
                    ? "This case has verified decision history."
                    : "Earlier case evidence is retained; its original decision history may be incomplete.",
            ),
            node("p", { class: "form-text" }, explanation),
            node("h3", {}, "Initial staff comment"),
            node("p", { class: "text-break", style: "white-space: pre-wrap" }, value.comment),
        );
        if (value.code === "W")
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "Review the recorded course and activity actions below. Older history-only records may still require a separate course review.",
                ),
            );
        let restore;
        function courseCell(change) {
            const enrollment = change.enrollment_id;
            if (!reference(enrollment))
                return change.course_code;
            const link = button(labels.course_history.replace('{course}', change.course_code)
                .replace('{term}', change.term_code), () => {
                if (active(body)) return ui.openHistory(student, enrollment,
                    () => record(student, id, enrollment, position), { backLabel: labels.back_case });
            }, 'btn-link text-start');
            if (enrollment === focusEnrollment) restore = link;
            return link;
        }
        if (value.impact)
            body.append(
                node(
                    "section",
                    {
                        class: "record-section",
                        "aria-label": "Recorded hiatus effects",
                    },
                    node("h3", {}, "Confirmed academic changes"),
                    node(
                        "p",
                        {},
                        `Student activity after this case: ${value.impact.student_active ? "Active" : "Inactive"}.`,
                    ),
                    value.impact.course_changes.length
                        ? grid(
                              ["Course", "Term", "Result", "Effective date"],
                              value.impact.course_changes.map((change) => [
                                  courseCell(change),
                                  change.term_code,
                                  change.basis === 'audit'
                                      ? change.academic_records_removed ? labels.audit_removed : labels.audit_withdrawn
                                      : change.academic_records_removed === true
                                      ? "Course removed · course charge reversed if present"
                                      : change.grade_code
                                        ? `Retained · grade ${change.grade_code} · course charge kept`
                                        : change.status === "D"
                                          ? "Dropped (D)"
                                          : "Withdrawn (W)",
                                  change.effective_date,
                              ]),
                              "Recorded course changes",
                          )
                        : node("p", {}, "No course enrollments were changed."),
                    node(
                        "p",
                        { class: "form-text" },
                        "These are historical outcomes. Subsequent corrections are managed separately; no automatic cash refund was posted.",
                    ),
                ),
            );
        if (value.return_operation_id)
            body.append(
                button(labels.view_return, async () => {
                    const saved = await decisions.guard(body, async () => returnReceipt(await request(
                        `/sis/students/${student}/hiatuses/${id}/returns/${value.return_operation_id}/`), id, value.return_operation_id));
                    if (active(body)) returnCompleted(student, id, saved);
                }),
            );
        if (!value.voided && !value.return_operation_id)
            body.append(
                button(
                    "Review return / readmission",
                    () => returnDetails(student, value),
                    "btn-primary",
                ),
            );
        if (!value.voided)
            body.append(
                node(
                    "div",
                    { class: "inline-actions" },
                    button("Set or correct end date", async () => {
                        const operation = await decisions.guard(body, () => request("/sis/ui/operation-id/"));
                        if (!active(body)) return;
                        const form = await flow(
                            "Save hiatus end date",
                            [
                                ["ends_on", "End date", "date"],
                                ["note", "Reason for change", "textarea"],
                            ],
                            `/sis/students/${student}/hiatuses/${id}/end/`,
                            (data) => ({
                                ...data,
                                revision: value.revision,
                                operation_id: operation.id,
                            }),
                            () => record(student, id, null, position),
                            { ends_on: value.ends_on || "" },
                            "The previous date and your reason remain in the encrypted amendment history. A changed end date must not overlap another non-voided record of this type.",
                            { studentId: student },
                        );
                        form.elements.ends_on.min = value.starts_on;
                    }),
                    button(
                        "Void this record",
                        async () => {
                            const operation = await decisions.guard(body, () => request("/sis/ui/operation-id/"));
                            if (!active(body)) return;
                            await flow(
                                "Confirm hiatus void",
                                [["note", "Reason for voiding", "textarea"]],
                                `/sis/students/${student}/hiatuses/${id}/void/`,
                                (data) => ({
                                    ...data,
                                    revision: value.revision,
                                    operation_id: operation.id,
                                }),
                                () => record(student, id, null, position),
                                {},
                                "Keep this record and its comments as history, marked voided. Create a new record for corrected details. Voiding history does not restore course enrollments or reactivate the student. Review any course, activity or financial corrections separately.",
                                { studentId: student },
                            );
                        },
                        "btn-outline-danger",
                    ),
                ),
            );
        restore?.focus();
        const financePanel = node("section", {
            class: "record-section",
            "aria-label": "Finance hand-off",
        });
        body.append(financePanel);
        await decisions.guard(body, () => ui.financeReviews().handoff(student, value, financePanel));
        if (!active(body)) return;
        const panel = node(
            "section",
            {
                class: "record-section",
                "aria-label": "Hiatus amendment history",
            },
            node("h3", {}, "Amendment history"),
        );
        body.append(panel);
        if (!active(body)) return;
        const history = await decisions.guard(body, () => amendments(student, id));
        if (!active(panel)) return;
        await pages(
            panel,
            history,
            after => amendments(student, id, after),
            (rows) =>
                rows.length
                    ? node(
                          "div",
                          {},
                          rows.map((item) =>
                              node(
                                  "article",
                                  { class: "record-section" },
                                  node(
                                      "h4",
                                      {},
                                      {
                                          created: "Created",
                                          end_changed: "End date changed",
                                          voided: "Voided",
                                          returned: "Return / readmission recorded",
                                      }[item.action] || item.action,
                                  ),
                                  node(
                                      "p",
                                      { class: "form-text" },
                                      `${item.created_at} · ${item.actor_name || 'Unavailable account'}`,
                                  ),
                                  node(
                                      "p",
                                      { class: "form-text" },
                                      item.history_tracked
                                          ? "Verified decision"
                                          : "Earlier case evidence",
                                  ),
                                  item.action === "end_changed" || item.action === "returned"
                                      ? node(
                                            "p",
                                            {},
                                            `End date: ${item.previous_ends_on || "Open-ended"} → ${item.new_ends_on}`,
                                        )
                                      : null,
                                  node(
                                      "p",
                                      {
                                          class: "text-break",
                                          style: "white-space: pre-wrap",
                                      },
                                      item.note,
                                  ),
                              ),
                          ),
                      )
                    : node("p", {}, "No amendments are available."),
            "amendment",
        );
    }
    return { choose, page, record };
};
