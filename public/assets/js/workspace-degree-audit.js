/* Reusable course groups, retained degree requirements and current-work review. */
window.createWorkspaceDegreeAudit = function (ui) {
    "use strict";
    const { node, request: transport, task } = ui;
    let studentContext = null, privacy = null, privacyHost = null;
    let trialContext = null, trialPrivacy = null, trialPrivacyHost = null, retireTrial = null;
    const privacyNotice = () => privacy ??= window.createStudentDirectoryPrivacyNotice({
        node, request: transport, labels: ui.directoryPrivacyLabels,
    });
    function denyStudentContext(surface, message = ui.recoveryLabels.denied) {
        if (!studentContext || surface !== dialog || !surface?.open) return;
        studentContext.denied = true; studentContext.verified = false; studentContext.epoch++;
        exceptionDecision = null;
        taskNavigation?.dispose();
        taskNavigation?.element.remove();
        taskNavigation = null;
        if (privacyHost) privacyNotice().unavailable(privacyHost);
        const body = surface.querySelector('.report-workbench-body');
        const alert = node('p', { role: 'alert', tabindex: '-1', class: 'alert alert-warning' },
            message);
        body.replaceChildren(alert); alert.focus();
    }
    async function request(path, ...args) {
        const scope = studentContext, surface = dialog, epoch = scope?.epoch;
        const match = path.match(/^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\//);
        if (scope && match && match[1] !== scope.student) {
            denyStudentContext(surface);
            throw Object.assign(new Error(ui.recoveryLabels.denied), { status: 403 });
        }
        const scoped = scope && match?.[1] === scope.student;
        if (!scoped) return transport(path, ...args);
        try {
            const data = await transport(path, ...args);
            if (scope !== studentContext || scope.epoch !== epoch || surface !== dialog || (surface && !surface.open))
                throw Object.assign(new Error(ui.recoveryLabels.denied), { inactiveDegreeSurface: true });
            if (data?.student_id !== undefined && data.student_id !== scope.student)
                throw Object.assign(new Error(ui.recoveryLabels.denied), { status: 403 });
            if (!scope.verified) {
                scope.verified = true; scope.denied = false;
                if (privacyHost && ui.can?.('sis:student:read')) privacyNotice().mount(privacyHost, scope.student);
            }
            return data;
        } catch (error) {
            if (scope !== studentContext || scope.epoch !== epoch || surface !== dialog || (surface && !surface.open))
                error.inactiveDegreeSurface = true;
            else if ([401, 403, 404].includes(error.status)) {
                const message = !decisionPending() && path.includes('/degree-requirements/records/')
                    ? ui.recordedProgressReadLabels.denied : ui.recoveryLabels.denied;
                denyStudentContext(surface, message);
                error = Object.assign(new Error(message), { status: error.status });
            }
            throw error;
        }
    }
    async function studentEntry(student, run) {
        if (decisionPending()) throw new Error(exceptionDecision.controls.labels.uncertain);
        close(true);
        if (!/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(student))
            throw new Error(ui.recoveryLabels.denied);
        studentContext = { student, verified: false, denied: false, epoch: 0, host: null, noticeMounted: false };
        try { return await run(); }
        catch (error) { if (!error.inactiveDegreeSurface) throw error; }
    }
    function referenceEntry(run) {
        if (decisionPending()) throw new Error(exceptionDecision.controls.labels.uncertain);
        close(true);
        return run();
    }
    function syncTrialPrivacy() {
        if (!trialPrivacyHost || !ui.can?.('sis:student:read')) return;
        if (!trialContext?.pursuit) {
            trialPrivacy?.clear();
            return;
        }
        trialPrivacy ??= window.createStudentDirectoryPrivacyNotice({
            node, request: transport, labels: ui.directoryPrivacyLabels, onDenied: () => retireTrial?.(),
        });
        trialPrivacy.mount(trialPrivacyHost, trialContext.student.id);
    }
    const studentFromPath = base => base.match(/^\/sis\/students\/([0-7][0-9A-HJKMNP-TV-Z]{25})\//)?.[1];
    function verifiedExceptionContext(data, base) {
        const ids = base.match(/\/programs\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/(?:specializations\/([0-7][0-9A-HJKMNP-TV-Z]{25})\/)?/);
        if (!ids || !data || data.student_id !== studentFromPath(base) || data.assignment_id !== ids[1]
            || data.specialization_id !== (ids[2] ?? null)) {
            denyStudentContext(dialog);
            throw Object.assign(new Error(ui.recoveryLabels.denied), { status: 403 });
        }
        return data;
    }
    const workActive = body => dialog?.open === true && body.isConnected && body.closest('dialog') === dialog;
    const decisions = window.createAcademicDecisionControls({ node, task, active: workActive,
        labels: ui.academicWorkLabels });
    const exceptionLabels = ui.exceptionLabels;
    let exceptionDecision = null;
    const decisionPending = () => exceptionDecision?.controls.pending && workActive(exceptionDecision.root);
    function exceptionControls(root, purge = () => {}) {
        return window.createPrivateDecisionControls({ node, task, root,
            status: node("p", { role: "status", tabindex: "-1", "aria-live": "polite" }),
            onDenied: () => {
                purge();
                const alert = dialog?.querySelector('[role="alert"]');
                if (alert && !root.contains(alert)) { alert.textContent = ""; alert.hidden = true; }
            },
        });
    }
    let dialog = null,
        opener = null,
        lastTrigger = null,
        sequence = 0,
        scopeHistoryRequest = 0;
    document.addEventListener(
        "click",
        (e) => {
            if (!dialog) lastTrigger = e.target.closest?.("button, a") || lastTrigger;
        },
        true,
    );
    const componentType = choice => ({ major: "Major", minor: "Minor", concentration: "Concentration", track: "Track", specialization: "Specialization" })[choice?.kind] || "Component (type not recorded)";
    const post = (path, data = {}) => request(path, "POST", data);
    const op = async () => (await request("/sis/ui/operation-id/")).id;
    function fail(error) {
        if (error.inactiveDegreeSurface) return;
        if (studentContext?.denied && [401, 403, 404].includes(error.status)) return;
        const target = dialog?.querySelector('[role="alert"]');
        if (!target) throw error;
        target.textContent = [
            error.message || "Please review this request.",
            ...(error.fields || []).map((f) => f.message),
        ]
            .filter(Boolean)
            .join(" ");
        target.hidden = false;
        target.focus();
    }
    const button = (label, run, style = "btn-outline-primary") =>
        node(
            "button",
            {
                type: "button",
                class: `btn ${style}`,
                onclick: (e) => {
                    const control = e.currentTarget;
                    if (!workActive(control)) return;
                    return task(async () => {
                        if (!workActive(control)) return;
                        try {
                            await run();
                        } catch (error) {
                            fail(error);
                        }
                    }, control);
                },
            },
            label,
        );
    function close(force = false) {
        if (force !== true && decisionPending()) return;
        taskNavigation?.dispose();
        taskNavigation = null;
        studentContext = trialContext = retireTrial = null;
        privacy?.clear(); trialPrivacy?.clear(); privacyHost = trialPrivacyHost = null;
        dialog?.close();
        dialog?.remove();
        dialog = null;
        exceptionDecision = null;
        [opener, ...document.querySelectorAll("#directory-results button, #directory-tabs a, #directory-tabs button")]
            .find((el) => el?.isConnected && !el.disabled && el.getClientRects().length)
            ?.focus({ preventScroll: true });
    }
    let taskNavigation = null;
    function screen(title, eyebrow = "ACADEMIC REQUIREMENTS") {
        if (decisionPending()) throw new Error(exceptionDecision.controls.labels.uncertain);
        exceptionDecision = null;
        taskNavigation?.dispose();
        opener = dialog ? opener : lastTrigger || document.activeElement;
        dialog?.close();
        dialog?.remove();
        ui.closeDrawer();
        dialog = node("dialog", {
            class: "report-workbench degree-audit-studio",
            "aria-labelledby": "degree-audit-title",
        });
        const body = node("div", { class: "report-workbench-body" });
        privacyHost = null;
        trialPrivacyHost = null;
        if (studentContext) {
            studentContext.host ??= node('div', { class: 'px-3 pt-3' });
            privacyHost = studentContext.host;
        }
        if (trialContext && ui.can?.('sis:student:read')) trialPrivacyHost = node('div', { class: 'px-3 pt-3' });
        taskNavigation = ui.taskNavigation?.(body, title) || null;
        dialog.append(
            node(
                "header",
                { class: "report-workbench-heading" },
                node(
                    "div",
                    {},
                    node("p", { class: "report-workbench-eyebrow" }, eyebrow),
                    node("h1", { id: "degree-audit-title" }, title),
                ),
                button("Close builder", close),
            ),
            node("div", {
                class: "alert alert-danger",
                role: "alert",
                tabindex: "-1",
                hidden: true,
            }),
            ...(privacyHost ? [privacyHost] : []),
            ...(trialPrivacyHost ? [trialPrivacyHost] : []),
            taskNavigation?.element,
            body,
        );
        dialog.addEventListener("cancel", (e) => {
            e.preventDefault();
            close();
        });
        document.body.append(dialog);
        dialog.showModal();
        if (trialPrivacyHost) syncTrialPrivacy();
        if (privacyHost && !studentContext.noticeMounted) {
            if (studentContext.denied || !ui.can?.('sis:student:read')) privacyNotice().unavailable(privacyHost);
            else if (studentContext.verified) privacyNotice().mount(privacyHost, studentContext.student);
            else privacyNotice().waiting(privacyHost);
            studentContext.noticeMounted = true;
        }
        return body;
    }
    window.addEventListener("pagehide", () => close(true));
    window.addEventListener('etsis:workspace-navigation', () => {
        if ((studentContext || trialContext) && !decisionPending()) close(true);
    });
    window.addEventListener("beforeunload", event => {
        if (decisionPending()) { event.preventDefault(); event.returnValue = ""; }
    });
    const text = (value) => (value == null ? "" : String(value / 1000));
    function milli(value, nullable = false) {
        if (nullable && value === "") return null;
        if (!/^\d{1,7}(\.\d{1,3})?$/.test(value))
            throw new Error("Use nonnegative numbers with up to three decimal places.");
        const [whole, fraction = ""] = value.split(".");
        return Number(whole) * 1000 + Number(fraction.padEnd(3, "0"));
    }
    function field(label, value, update, options = {}) {
        const id = `audit-input-${++sequence}`,
            input = node("input", {
                id,
                class: "form-control",
                value: value ?? "",
                ...options,
            });
        input.addEventListener("input", () => update(input.value));
        return node("div", { class: "mb-3" }, node("label", { for: id, class: "form-label" }, label), input);
    }
    function search(label, value, run) {
        let query = value;
        const form = node("form", { class: "audit-search" }),
            submit = node("button", { type: "submit", class: "btn btn-primary" }, "Search");
        form.append(
            field(label, value, (v) => (query = v), {
                type: "search",
                maxlength: 80,
            }),
            submit,
        );
        form.addEventListener("submit", (e) => {
            e.preventDefault();
            task(async () => {
                try {
                    await run(query.trim());
                } catch (error) {
                    fail(error);
                }
            }, submit);
        });
        return form;
    }
    const badge = (label) => node("span", { class: "audit-tag" }, label);
    const actions = (...buttons) => node("div", { class: "audit-actions" }, buttons);
    const panel = (title, help) =>
        node(
            "section",
            { class: "audit-panel" },
            node("h2", { class: "h5" }, title),
            node("p", { class: "form-text" }, help),
        );
    const count = (d) =>
        d.requirement_type === "courses"
            ? `${d.min_courses} ${d.min_courses === 1 ? "course" : "courses"}${d.min_gpa_milli == null ? "" : ` · ${(d.min_gpa_milli / 1000).toFixed(3)} minimum group GPA`}`
            : `${text(d.min_credits_milli)} credits${d.min_gpa_milli == null ? "" : d.requirement_type ? ` · ${(d.min_gpa_milli / 1000).toFixed(3)} minimum group GPA` : ` · ${text(d.min_gpa_milli)} group GPA (earlier definition)`}`;
    const scaleText = (value) =>
        Number(value / 1000).toLocaleString(undefined, {
            minimumFractionDigits: 1,
            maximumFractionDigits: 3,
        });
    const courseLabel = (c) => `${c.code} · ${c.title}`;
    function groupPlan(definition, details, editing = false) {
        const ids = [
            ...new Set(
                definition.courses
                    ? definition.courses.map((course) => course.course_id)
                    : definition.rules.flatMap((rule) => rule.course_ids),
            ),
        ];
        let credits = 0;
        for (const id of ids) {
            if (!Number.isInteger(details[id]?.credits_milli))
                return {
                    course_count: ids.length,
                    catalog_credits_milli: null,
                    rule_count: definition.rules.length,
                    warnings: ["Course details are unavailable. Reload the group before comparing totals."],
                };
            credits += details[id].credits_milli;
        }
        const summary = {
            course_count: ids.length,
            catalog_credits_milli: credits,
            rule_count: definition.rules.length,
            warnings: [],
        };
        if (definition.work_eligibility && (definition.work_eligibility.credit_origin !== "any" ||
            definition.work_eligibility.completed_from || definition.work_eligibility.completed_through ||
            definition.work_eligibility.max_age_months_at_pursuit_start != null ||
            definition.work_eligibility.max_age_months_at_evaluation != null ||
            definition.work_eligibility.completed_since_pursuit_start ||
            definition.work_eligibility.transfer_institutions?.length))
            summary.warnings.push("Catalog totals do not check a student's credit origin or actual completion date. Run a student test.");
        if ((definition.rules || []).some(rule => rule.credit_origin && rule.credit_origin !== "any"))
            summary.warnings.push("Requirement credit origins need an actual student test; catalog totals are planning figures.");
        if ((definition.rules || []).some(rule => Number(rule.min_course_grade_points_milli) > 0))
            summary.warnings.push("Catalog totals do not check per-card grade minima. Run a student test.");
        const raw = definition.requirement_type === "courses" ? definition.min_courses : definition.min_credits_milli;
        let required = raw;
        if (editing) {
            const pattern = definition.requirement_type === "courses" ? /^\d{1,3}$/ : /^\d{1,7}(\.\d{1,3})?$/;
            if (!pattern.test(String(raw))) required = null;
            else required = definition.requirement_type === "courses" ? Number(raw) : milli(String(raw));
        }
        if (definition.rules.some((r) => r.eligibility))
            summary.warnings.push(
                "Listed totals exclude saved-rule matches. Run a student test to evaluate matching work.",
            );
        else if (!ids.length) summary.warnings.push("Add published courses to plan this group.");
        else if (required == null)
            summary.warnings.push("Enter a valid required total to compare it with the listed courses.");
        else if (definition.requirement_type === "courses") {
            if (required > ids.length)
                summary.warnings.push("The required course count exceeds the number of distinct listed courses.");
        } else if (required > credits)
            summary.warnings.push(
                "The required credits exceed the catalog credits of the listed courses. Review this total.",
            );
        return summary;
    }
    function planningPanel(liveUpdates = false) {
        const counts = node("p", { class: "mb-2" }),
            warnings = node("div"),
            live = node("div", liveUpdates ? { role: "status", "aria-atomic": "true" } : {}, counts, warnings),
            element = node(
                "section",
                { class: "audit-tree-section", role: "group", "aria-label": "Group planning summary" },
                node("h3", { class: "h6" }, "Group at a glance"),
                live,
                node(
                    "p",
                    { class: "form-text" },
                    "Each listed course is counted once. Catalog credits are planning figures; student progress depends on grades, awards and approved exceptions.",
                ),
            );
        return {
            element,
            update(summary) {
                counts.textContent = `${summary.course_count} distinct ${summary.course_count === 1 ? "course" : "courses"} · ${summary.catalog_credits_milli == null ? "Catalog credits unavailable" : `${text(summary.catalog_credits_milli)} catalog credits`} · ${summary.rule_count} requirement ${summary.rule_count === 1 ? "card" : "cards"}`;
                warnings.replaceChildren(
                    ...summary.warnings.map((message) => node("p", { class: "alert alert-warning py-2" }, message)),
                );
            },
        };
    }
    function courseRuleTree(saved) {
        const fields = {
            course_id: "Course",
            subject_id: "Subject",
            department_id: "Department",
            academic_level_id: "Academic level",
            course_level_id: "Course level",
            course_level_number: "Numeric course level",
        };
        const operators = {
            equal: "is",
            not_equal: "is not",
            in: "is one of",
            not_in: "is not one of",
            greater: "is greater than",
            less: "is less than",
        };
        const group = (value) =>
            node(
                "div",
                { class: "audit-tree-section" },
                node("strong", {}, value.condition === "AND" ? "All conditions" : "Any condition"),
                node(
                    "ul",
                    {},
                    value.rules.map((rule) => {
                        if (rule.condition) return node("li", {}, group(rule));
                        const values = Array.isArray(rule.value) ? rule.value : [rule.value];
                        const labels = values.map((v) =>
                            rule.id === "course_level_number"
                                ? String(v)
                                : saved.definition.references[rule.id]?.[v]?.code || "Selected reference",
                        );
                        return node("li", {}, `${fields[rule.id]} ${operators[rule.operator]} ${labels.join(", ")}`);
                    }),
                ),
            );
        return node(
            "section",
            { class: "audit-preview" },
            node("h3", { class: "h6" }, `${saved.code} · ${saved.title} · Revision ${saved.revision}`),
            group(saved.definition.tree),
        );
    }
    function acceptedPublicationList(course) {
        const versions = course?.accepted_versions || [];
        if (!versions.length) return null;
        const view = node("details", {}, node("summary", {}, `Also accepted publications (${versions.length})`));
        let loaded = false;
        view.addEventListener("toggle", () => {
            if (!view.open || loaded) return;
            loaded = true;
            view.append(
                node(
                    "ul",
                    {},
                    versions.map((v) =>
                        node(
                            "li",
                            {},
                            `${v.version ? `Version ${v.version} · ` : ""}${courseLabel(v)} · ${text(v.credits_milli)} credits`,
                        ),
                    ),
                ),
            );
        });
        return view;
    }
    function groupTree(item, open = true) {
        const d = item.definition,
            details = item.course_details || {};
        const tree = node("details", { class: "audit-tree", open }, node("summary", {}, d.name, " ", badge(count(d))));
        if (!item.course_approvals) {
            const plan = planningPanel();
            plan.update(item.planning_summary || groupPlan(d, details));
            tree.append(plan.element);
        }
        tree.append(node("p", { class: "form-text" }, [window.degreeGroupEligibilityText(d.work_eligibility), window.degreeRequirementPoliciesText(d)].filter(Boolean).join(" ")));
        if (d.requirement_type && d.min_gpa_milli != null)
            tree.append(
                node(
                    "p",
                    { class: "form-text" },
                    `The courses applied to this group must average at least ${(d.min_gpa_milli / 1000).toFixed(3)} out of ${scaleText(item.effective_grade_point_scale?.maximum_milli ?? d.max_course_grade_points_milli)} GPA, weighted by attempted credits.`,
                ),
            );
        if (d.max_pass_fail_credits_milli != null)
            tree.append(node("p", { class: "form-text" }, `At most ${text(d.max_pass_fail_credits_milli)} pass/fail credits count toward this group.`));
        if (d.max_transfer_credits_milli != null)
            tree.append(node("p", { class: "form-text" }, `At most ${text(d.max_transfer_credits_milli)} transfer credits count toward this group.`));
        for (const item of d.sequences || [])
            tree.append(node("p", { class: "form-text" }, `Required order: ${details[item.first_course_id] ? courseLabel(details[item.first_course_id]) : "Selected course"} before ${details[item.then_course_id] ? courseLabel(details[item.then_course_id]) : "Selected course"}${item.same_term ? ", or in the same term" : ""}.`));
        if (d.min_course_grade_points_milli != null)
            tree.append(
                node(
                    "p",
                    { class: "form-text" },
                    `Each applied course requires at least ${text(d.min_course_grade_points_milli)} out of ${scaleText(item.effective_grade_point_scale?.maximum_milli ?? d.max_course_grade_points_milli)} grade points, using its grade definition.`,
                ),
            );
        for (const r of d.rules) {
            tree.append(
                node(
                    "section",
                    {},
                    node(
                        "h3",
                        { class: "h6" },
                        r.mode === "all"
                            ? "Take all"
                            : r.mode === "choose"
                              ? `Choose ${r.minimum_courses}`
                              : r.mode === "credits"
                                ? `Take ${text(r.minimum_credits_milli)} credits ${r.eligibility ? "matching this rule" : "from this list"}`
                                : d.requirement_type
                                  ? "Eligible courses"
                                  : "Credit pool",
                    ),
                    r.eligibility ? courseRuleTree(r.eligibility) : null,
                    node(
                        "ul",
                        {},
                        r.course_ids.map((id) => {
                            const waived = item.course_approvals?.waived_course_ids.includes(id),
                                replacement = item.course_approvals?.replacements[id];
                            return node(
                                "li",
                                {},
                                node(
                                    waived ? "s" : "span",
                                    {},
                                    details[id] ? courseLabel(details[id]) : "Selected course",
                                ),
                                " ",
                                details[id] ? badge(`${text(details[id].credits_milli)} credits`) : null,
                                ...(details[id]?.accepted_versions?.length
                                    ? [acceptedPublicationList(details[id])]
                                    : []),
                                ...(item.course_approvals?.publications?.[id] || []).map((v) =>
                                    node(
                                        "p",
                                        { class: "form-text" },
                                        `Additional publication accepted for this pursuit: version ${v.version} · ${courseLabel(v)} · ${text(v.credits_milli)} catalog credits. Earned work remains separate.`,
                                    ),
                                ),
                                ...(waived ? [" ", badge("Waived for this pursuit")] : []),
                                ...(replacement
                                    ? [
                                          node(
                                              "p",
                                              { class: "form-text" },
                                              `Approved alternative: ${courseLabel(replacement)} · Publication ${replacement.version} · ${text(replacement.credits_milli)} catalog credits. Completion still depends on earned work.`,
                                          ),
                                      ]
                                    : []),
                            );
                        }),
                    ),
                ),
            );
        }
        if (!d.rules.length) tree.append(node("p", {}, "Add a requirement to begin."));
        return tree;
    }
    const policyChoices = {
        group_reuse: [
            ["one_group", "Apply a completed course to one group"],
            ["multiple_groups", "Allow a completed course in multiple groups"],
        ],
        repeat_credit: [
            ["highest_earned", "Highest earned award per course"],
            ["all_eligible", "Every eligible earned award"],
        ],
        repeat_gpa: [
            ["all_eligible", "All eligible graded attempts"],
            ["highest_grade", "Highest eligible grade per course"],
            ["latest_eligible", "Latest eligible attempt per course"],
        ],
        repeat_attempt_order: [
            ["academic_period", "Academic term / instructional period"],
            ["completion_date", "Actual completion date"],
        ],
        transfer_overall_gpa: [
            ["exclude", "Exclude transfer awards"],
            ["include_eligible", "Include accepted GPA-eligible awards"],
        ],
    };
    const policyLabels = {
        group_reuse: "Completed courses across requirement groups",
        repeat_credit: "Repeated-course earned credit",
        repeat_gpa: "Repeated-course GPA",
        repeat_attempt_order: "How latest attempts are ordered",
        transfer_overall_gpa: "Transfer awards in overall GPA",
    };
    function degreeTree(item, approvals = null) {
        const d = approvals ? { ...item.definition, ...approvals.effective_minimums.degree } : item.definition,
            tree = node(
                "section",
                { class: "audit-preview" },
                node("h2", { class: "h4" }, d.name),
                node(
                    "p",
                    {},
                    `${text(d.min_credits_milli)} total credits · ${text(d.min_resident_milli)} resident credits${d.min_final_resident_milli == null ? "" : ` · final ${text(d.min_final_resident_milli)} credits earned here`}`,
                ),
            );
        if (item.specialization)
            tree.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    `Specialization requirements · ${item.specialization.code} — ${item.specialization.title}`,
                ),
            );
        if (item.program_publication) {
            const program = item.program_publication;
            const definition = program.definition;
            const facts = node(
                "details",
                { class: "audit-tree-section" },
                node("summary", {}, `Retained program · ${definition.code} — ${definition.title}`),
                node("p", {}, `${program.academic_year_code} · Catalog revision ${program.catalog_revision}`),
                node("p", { class: "course-description-text" }, definition.description || "No description specified."),
                node('p', {}, window.programOrganizationText(definition.classifications)),
            );
            for (const [kind, label] of Object.entries({
                department: "Department",
                academic_level: "Academic level",
                award: "Award",
            })) {
                const value = definition.classifications[kind];
                facts.append(node("p", {}, `${label}: ${value ? `${value.code} — ${value.title}` : "Not specified"}`));
            }
            tree.append(facts);
        }
        if (item.grade_scale) {
            const scale = item.grade_scale;
            const scaleDetails = node(
                "details",
                { class: "audit-tree" },
                node(
                    "summary",
                    {},
                    `${scale.source === "program" ? "Program" : scale.source === "default" ? "Unconfigured default" : "Global"} grading scale · Maximum ${scaleText(scale.maximum_milli)} grade points`,
                ),
            );
            for (const grade of scale.definition.grades)
                scaleDetails.append(
                    node(
                        "p",
                        {},
                        `${grade.code}: ${grade.min_score_milli == null ? "No percentage range" : `${text(grade.min_score_milli)}–${text(grade.max_score_milli)}%`} · ${text(grade.points_milli)} grade points · ${grade.counts_gpa ? "Counts in GPA" : "Excluded from GPA"}`,
                    ),
                );
            tree.append(scaleDetails);
        } else
            tree.append(
                node("p", { class: "form-text" }, "Grading scale was not recorded with this earlier definition."),
            );
        const courseApprovals = approvals ? previewCourseApprovals(approvals) : null;
        for (const g of d.groups) {
            const resolved = item.group_details?.[g.group_id];
            if (resolved)
                tree.append(
                    groupTree({
                        ...resolved,
                        definition: approvals
                            ? { ...resolved.definition, ...approvals.effective_minimums.groups[g.group_id] }
                            : resolved.definition,
                        effective_grade_point_scale: item.grade_scale,
                        ...(approvals ? { course_approvals: courseApprovals } : {}),
                    }),
                );
            else if (g.rules)
                tree.append(
                    groupTree({
                        definition: g,
                        course_details: item.course_details,
                        ...(approvals ? { course_approvals: courseApprovals } : {}),
                    }),
                );
        }
        for (const [key, choices] of Object.entries(policyChoices))
            tree.append(
                node(
                    "p",
                    { class: "form-text" },
                    `${policyLabels[key]}: ${choices.find(([v]) => v === d.policies?.[key])?.[1] || "Not recorded"}`,
                ),
            );
        tree.append(
            node(
                "p",
                { class: "form-text" },
                "Waivers remove required courses everywhere; they create no earned credit or GPA points. This is a requirements preview, not a student degree audit.",
            ),
        );
        return tree;
    }
    function pager(target, data, after, stack, run, cursorKey = "next_after") {
        if (stack.length) target.append(button("Previous page", () => run(stack.at(-1), stack.slice(0, -1))));
        if (data[cursorKey]) target.append(button("Next page", () => run(data[cursorKey], [...stack, after])));
    }
    async function library(query = "", after = null, stack = [], back = null) {
        const pendingView = screen("Course group library", "REUSABLE BUILDING BLOCKS");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const result = await post("/sis/course-groups/page/", {
            published_only: false,
            ...(query ? { search: query } : {}),
            ...(after ? { after } : {}),
        });
        if (!pendingView.isConnected) return;
        const body = screen("Course group library", "REUSABLE BUILDING BLOCKS");
        body.append(
            node(
                "p",
                {},
                "Build a group once. Reuse its published versions in any degree, program or academic year. Groups have no program owner.",
            ),
            actions(
                button(
                    "Create course group",
                    () => newGroup(back || (() => library()), result.grade_point_scale),
                    "btn-primary",
                ),
                back ? button("Return to degree draft", back) : null,
            ),
            search("Search course groups", query, (q) => library(q, null, [], back)),
        );
        const cards = node("div", { class: "audit-library-grid" });
        for (const g of result.items)
            cards.append(
                node(
                    "article",
                    { class: "audit-library-card" },
                    badge(g.published_version_id ? "Published version available" : "Draft"),
                    node("h2", { class: "h5" }, g.name),
                    node("p", { class: "form-text" }, `Working draft · revision ${g.revision}`),
                    actions(
                        button(`Build ${g.name}`, async () => {
                            const saved = await request(`/sis/course-groups/${g.id}/`);
                            if (!body.isConnected) return;
                            groupEditor(saved, back || (() => library(query, after, stack)));
                        }),
                        button("Version history", () =>
                            history("group", g.id, null, back || (() => library(query, after, stack))),
                        ),
                    ),
                ),
            );
        if (!result.items.length) cards.append(node("p", {}, "No groups yet. Create a reusable block to get started."));
        body.append(cards);
        pager(body, result, after, stack, (a, s) => library(query, a, s, back));
    }
    function newGroup(back, scale = { maximum_milli: 4000, is_default: true }) {
        let name = "",
            creationId = null;
        const body = screen("Create a reusable course group");
        body.append(
            node(
                "p",
                {},
                "General education, a major core, or a flexible elective pool: each is an independent library block.",
            ),
            field("Course group name", "", (v) => (name = v), { maxlength: 191 }),
            actions(
                button(
                    "Create group draft",
                    async () => {
                        const result = await post("/sis/course-groups/create/", {
                            id: (creationId ??= await op()),
                            definition: {
                                name: name.trim(),
                                min_credits_milli: 0,
                                requirement_type: "credits",
                                min_courses: 0,
                                min_course_grade_points_milli: null,
                                max_course_grade_points_milli: scale.maximum_milli,
                                grade_scale_program_id: null,
                                courses: [],
                                rules: [],
                            },
                        });
                        if (!body.isConnected) return;
                        groupEditor(result, back);
                    },
                    "btn-primary",
                ),
                button(back.returnLabel || "Back to library", back),
            ),
        );
    }
    const auditScopePath = (program, specialization = null) =>
        specialization
            ? `/sis/programs/${program}/specializations/${specialization}/degree-audits/`
            : `/sis/programs/${program}/degree-audits/`;
    async function launch(program, after = null, stack = [], specialization = null, back = null) {
        const pendingView = screen(specialization ? "Specialization audit builder" : "Degree audit builder");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const result = await post(auditScopePath(program, specialization) + "page/", after ? { after } : {});
        if (!pendingView.isConnected) return;
        const body = screen(specialization ? "Specialization audit builder" : "Degree audit builder");
        const directory = () => launch(program, after, stack, specialization, back);
        if (specialization)
            body.append(
                node("h2", { class: "h5" }, `${componentType(result.specialization)} · ${result.specialization.code} — ${result.specialization.title}`),
                node(
                    "p",
                    { class: "alert alert-info" },
                    "Build and test requirements for this specialization and academic year. Publication retains its offered program revision. Use assigned combined progress for retained student choices and approvals, or start from a degree test to compare draft combinations.",
                ),
            );
        if (back) body.append(button("Back to specializations", back));
        body.append(
            node(
                "p",
                {},
                "Compose the requirements for a program and academic year from published course-group blocks. Each selection keeps its exact published version.",
            ),
            actions(
                button(
                    "Set up an academic year",
                    () => years(program, null, "", null, [], specialization, back),
                    "btn-primary",
                ),
                button("Course group library", () => library("", null, [], directory)),
            ),
        );
        const cards = node("div", { class: "audit-library-grid" });
        for (const row of result.items)
            cards.append(
                node(
                    "article",
                    { class: "audit-library-card" },
                    badge(row.academic_year_code),
                    node("h2", { class: "h5" }, row.name || "Degree requirements"),
                    node("p", {}, `Draft revision ${row.revision}`),
                    actions(
                        button(`Edit ${row.academic_year_code} requirements`, async () => {
                            const saved = await request(`/sis/degree-audits/${row.id}/`);
                            if (!body.isConnected) return;
                            degreeEditor(saved, null, directory);
                        }),
                        ui.can("sis:student:read")
                            ? button(`Test ${row.academic_year_code} audit`, async () => {
                                  const saved = await request(`/sis/degree-audits/${row.id}/`);
                                  if (!body.isConnected) return;
                                  auditTrial(saved, saved.definition, directory);
                              })
                            : null,
                        button("Published requirements", () => history("degree", row.id, program, directory)),
                    ),
                ),
            );
        if (!result.items.length)
            cards.append(node("p", {}, "No requirements for this program yet. Choose an academic year to start."));
        body.append(cards);
        pager(body, result, after, stack, (a, s) => launch(program, a, s, specialization, back));
    }
    async function years(
        program,
        source = null,
        query = "",
        after = null,
        stack = [],
        specialization = null,
        back = null,
    ) {
        const pendingView = screen(source ? "Clone requirements to another academic year" : "Choose an academic year");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        specialization = specialization || source?.specialization_id || null;
        query = query.trim();
        const result = await post("/sis/academic-years/", {
            ...(query ? { search: query } : {}),
            ...(after ? { after } : {}),
        });
        if (!pendingView.isConnected) return;
        const body = screen(source ? "Clone requirements to another academic year" : "Choose an academic year");
        body.append(
            node(
                "p",
                {},
                "Academic years are set up in the Academic catalog. Catalog years remain derived from matriculation.",
            ),
            search("Academic year search", query, (q) => years(program, source, q, null, [], specialization, back)),
        );
        for (const y of result.items)
            body.append(
                node(
                    "article",
                    { class: "audit-library-card" },
                    node("h2", { class: "h5" }, y.code),
                    button(`Use ${y.code}`, async () => {
                        const row = source
                            ? await post(`/sis/degree-audits/${source.id}/clone/`, {
                                  version_id: source.version,
                                  program_id: program,
                                  academic_year_id: y.id,
                                  ...(specialization ? { specialization_id: specialization } : {}),
                              })
                            : await post(auditScopePath(program, specialization) + "open/", {
                                  academic_year_id: y.id,
                                  ...(specialization ? { specialization_id: specialization } : {}),
                              });
                        if (!body.isConnected) return;
                        degreeEditor(row, null, () => launch(program, null, [], specialization, back));
                    }),
                ),
            );
        if (!result.items.length)
            body.append(
                node("p", {}, "No matching academic years. Set up an academic year in the Academic catalog first."),
            );
        pager(body, result, after, stack, (a, s) => years(program, source, query, a, s, specialization, back));
        body.append(button("Back to requirement drafts", () => launch(program, null, [], specialization, back)));
    }
    function workbench(body, titles) {
        const grid = node("div", { class: "audit-builder-grid" }),
            parts = titles.map(([title, help]) => panel(title, help));
        grid.append(...parts);
        body.append(grid);
        return parts;
    }
    function checkbox(label, update) {
        const input = node("input", {
            type: "checkbox",
            class: "form-check-input",
        });
        input.addEventListener("change", () => update(input.checked));
        return node("label", { class: "audit-source-choice" }, input, node("span", {}, label));
    }
    function draggable(element, payload) {
        element.draggable = true;
        element.addEventListener("dragstart", (e) => {
            e.dataTransfer.setData("application/x-etsis-requirement", JSON.stringify(payload));
            e.dataTransfer.effectAllowed = "copyMove";
        });
        element.append(node("span", { class: "audit-drag-hint", "aria-hidden": "true" }, "⠿ Drag or use the buttons"));
    }
    function dropzone(element, accept) {
        element.addEventListener("dragover", (e) => {
            if (e.dataTransfer.types.includes("application/x-etsis-requirement")) {
                e.preventDefault();
                e.dataTransfer.dropEffect = "copy";
            }
        });
        element.addEventListener("drop", (e) => {
            e.preventDefault();
            e.stopPropagation();
            task(async () => {
                try {
                    const data = JSON.parse(e.dataTransfer.getData("application/x-etsis-requirement"));
                    await accept(data);
                } catch (error) {
                    fail(error);
                }
            }, element);
        });
    }
    function move(list, index, offset) {
        const next = index + offset;
        if (next < 0 || next >= list.length) return;
        [list[index], list[next]] = [list[next], list[index]];
    }
    function normalGroup(model) {
        const d = structuredClone(model);
        d.name = d.name.trim();
        d.min_credits_milli = d.requirement_type === "credits" ? milli(d.min_credits_milli) : 0;
        d.min_courses = d.requirement_type === "courses" ? Number(d.min_courses) : 0;
        d.min_course_grade_points_milli = milli(d.min_course_grade_points_milli, true);
        if (
            d.min_course_grade_points_milli != null &&
            d.min_course_grade_points_milli > d.max_course_grade_points_milli
        )
            throw new Error("The per-course minimum cannot exceed the maximum from grade definitions.");
        // Saved only when entered, so groups without it keep their original definition.
        const average = d.min_gpa_milli == null ? null : milli(String(d.min_gpa_milli), true);
        if (average === null) delete d.min_gpa_milli;
        else if (average < 1 || average > d.max_course_grade_points_milli)
            throw new Error("Enter a group GPA minimum above zero and no higher than the grading scale maximum, or leave it blank.");
        else d.min_gpa_milli = average;
        // Credit limits and sequences are saved only when set, so earlier groups keep their definition.
        for (const key of ["max_pass_fail_credits_milli", "max_transfer_credits_milli"]) {
            const limit = d[key] == null || d[key] === "" ? null : milli(String(d[key]));
            if (limit === null) delete d[key];
            else if (d.requirement_type !== "credits")
                throw new Error("Pass/fail and transfer credit limits apply only to groups that require credits.");
            else d[key] = limit;
        }
        if (!d.sequences?.length) delete d.sequences;
        if (d.work_eligibility) {
            d.work_eligibility.completed_from = d.work_eligibility.completed_from || null;
            d.work_eligibility.completed_through = d.work_eligibility.completed_through || null;
            if ((d.work_eligibility.transfer_institutions || []).length > 20)
                throw new Error("Choose at most 20 sending institutions for this group.");
            if (d.work_eligibility.credit_origin === "institutional" && d.work_eligibility.transfer_institutions?.length)
                throw new Error("Remove the sending-institution list or allow transfer work in the origin rule.");
            const age = d.work_eligibility.max_age_months_at_pursuit_start;
            if (age != null && (!Number.isInteger(age) || age < 1 || age > 1200))
                throw new Error("Enter a course-age limit of 1–1,200 whole months, or leave it blank.");
            const expiration = d.work_eligibility.max_age_months_at_evaluation;
            if (expiration != null && (!Number.isInteger(expiration) || expiration < 1 || expiration > 1200))
                throw new Error("Enter a review-date age limit of 1–1,200 whole months, or leave it blank.");
            if (d.work_eligibility.completed_from && d.work_eligibility.completed_through &&
                d.work_eligibility.completed_from > d.work_eligibility.completed_through)
                throw new Error("The earliest completion date must be on or before the latest date.");
        }
        const used = new Set();
        for (const r of d.rules) {
            if (Object.hasOwn(r, "min_course_grade_points_milli")) {
                r.min_course_grade_points_milli = r.min_course_grade_points_milli === "" || r.min_course_grade_points_milli == null
                    ? null : milli(String(r.min_course_grade_points_milli));
                if (r.min_course_grade_points_milli !== null && (r.min_course_grade_points_milli < 0 || r.min_course_grade_points_milli > d.max_course_grade_points_milli))
                    throw new Error("A card grade minimum must stay within the selected grading maximum.");
            }
            r.minimum_courses =
                r.mode === "all" ? r.course_ids.length : r.mode === "choose" ? Number(r.minimum_courses) : 0;
            if (r.mode === "credits") r.minimum_credits_milli = milli(String(r.minimum_credits_milli));
            else delete r.minimum_credits_milli;
            r.course_ids.forEach((id) => used.add(id));
        }
        d.courses = d.courses.filter((c) => used.has(c.course_id));
        for (const sequence of d.sequences || []) {
            if (!used.has(sequence.first_course_id) || !used.has(sequence.then_course_id))
                throw new Error("Remove the course sequence that uses a removed course, then save again.");
        }
        return d;
    }
    // Both builders share one consent and stale-editor workflow. No browser storage.
    function readinessButton(kind, body, current, normalize) {
        return button(`Optional ${kind} AI help`, async () => {
            const saved = current();
            const baseline = JSON.stringify(saved.definition);
            if (JSON.stringify(normalize()) !== baseline) {
                throw new Error("Save changes before reviewing optional assistance.");
            }
            const preview = await request(
                `/sis/${kind === "group" ? "course-groups" : "degree-audits"}/${saved.id}/assistance/`,
            );
            if (!body.isConnected) return;
            if (preview.saved_revision !== current().revision || JSON.stringify(normalize()) !== baseline) {
                throw new Error("The saved draft changed. Reload it and inspect a fresh preview.");
            }
            body.querySelector(`[data-${kind}-assistance]`)?.remove();
            const panel = node(
                "section",
                {
                    [`data-${kind}-assistance`]: "",
                    "aria-label": `Optional ${kind} assistance`,
                    class: "record-section",
                },
                node("h3", { tabindex: "-1" }, `Saved ${kind} setup readiness`),
            );
            body.append(panel);
            panel.querySelector("h3").focus();
            if (!preview.enabled) {
                panel.append(
                    node(
                        "p",
                        { role: "status" },
                        "Optional assistance is disabled. Normal editing and publication remain available.",
                    ),
                );
                return;
            }
            const consent = node("input", {
                type: "checkbox",
                id: `${kind}-ai-consent`,
                class: "form-check-input",
                required: true,
            });
            const progress = node("p", { role: "status", class: "form-text" });
            const results = node("div", { "aria-live": "polite" });
            const controls = node(
                "fieldset",
                { class: "border-0 p-0" },
                node("legend", { class: "h5" }, `Consent for one ${kind} request`),
                node(
                    "div",
                    { class: "form-check mb-3" },
                    consent,
                    node(
                        "label",
                        { for: consent.id, class: "form-check-label" },
                        `I agree to send the displayed saved ${kind} setup to ${preview.label} for this request.`,
                    ),
                ),
                button(`Suggest saved ${kind} checks`, async () => {
                    if (!consent.reportValidity()) return;
                    if (JSON.stringify(normalize()) !== baseline || current().revision !== preview.saved_revision) {
                        throw new Error("The saved draft changed. Save it and inspect a fresh preview.");
                    }
                    controls.disabled = true;
                    consent.checked = false;
                    results.replaceChildren();
                    progress.textContent = "Requesting suggestions… No requirements are being changed.";
                    try {
                        const response = await request(
                            `/sis/${kind === "group" ? "course-groups" : "degree-audits"}/${saved.id}/assistance/`,
                            "POST",
                            {
                                consent: true,
                                revision: preview.revision,
                            },
                        );
                        if (!results.isConnected) return;
                        if (JSON.stringify(normalize()) !== baseline || current().revision !== preview.saved_revision) {
                            progress.textContent =
                                "Your draft changed. Suggestions were discarded; review a fresh saved preview.";
                            return;
                        }
                        const list = node("ul");
                        response.advice.suggestions.forEach((value) => list.append(node("li", {}, value)));
                        results.append(
                            node("h4", {}, "Suggestions to review"),
                            node("p", {}, response.advice.summary),
                            list,
                        );
                        progress.textContent =
                            "Suggestions received. No draft, publication or student requirements were changed.";
                    } finally {
                        controls.disabled = false;
                        if (!results.childNodes.length && !progress.textContent.includes("discarded"))
                            progress.textContent = "No suggestion was applied. Another request requires fresh consent.";
                    }
                }),
            );
            panel.append(
                node(
                    "p",
                    {},
                    `Provider: ${preview.label}. Inspect the displayed facts. Do not consent if they contain confidential content. Suggestions may be incorrect.`,
                ),
                node(
                    "p",
                    {},
                    kind === "group"
                        ? "This reviews a reusable group and its exact selected course publications. Numeric positions connect courses to rules; they are not database IDs. Student records, descriptions, internal identifiers and publication reasons are excluded. Verify institutional policy separately."
                        : "This reviews saved minimums, policies and exact selected group/course publications. Numeric course positions identify overlaps without sending database IDs. Groups without a selected publication have no supplied contents. Student records, descriptions, publication reasons and unsaved edits are excluded. Verify coverage and institutional policy separately.",
                ),
                node(
                    "details",
                    {},
                    node("summary", {}, `Inspect saved ${kind} facts to be sent`),
                    node("pre", { class: "text-wrap text-break" }, JSON.stringify(preview.draft, null, 2)),
                ),
                controls,
                progress,
                results,
            );
        });
    }

    function groupEditor(saved, back, state = null) {
        if (!state && !saved.definition.requirement_type) {
            const body = screen("Update course group settings");
            body.append(
                node(
                    "p",
                    {},
                    "This earlier group records a credit minimum and an optional average group GPA. Choose the updated credit/course quantity and per-course grade-point threshold explicitly; its published history stays intact.",
                ),
                node(
                    "p",
                    {},
                    `Earlier average group GPA: ${saved.definition.min_gpa_milli == null ? "No minimum recorded" : text(saved.definition.min_gpa_milli)}. This value is not copied into the per-course grade-point field.`,
                ),
                actions(
                    button(
                        "Use credit/course settings",
                        () => {
                            const definition = structuredClone(saved.definition);
                            delete definition.min_gpa_milli;
                            Object.assign(definition, {
                                requirement_type: "credits",
                                min_courses: 0,
                                min_course_grade_points_milli: null,
                                max_course_grade_points_milli: saved.grade_point_scale.maximum_milli,
                                grade_scale_program_id: null,
                            });
                            groupEditor({ ...saved, definition }, back);
                        },
                        "btn-primary",
                    ),
                    button(back.returnLabel || "Back to library", back),
                ),
            );
            return;
        }

        let scale = state?.scale || saved.grade_point_scale;
        const model = state?.model || {
            ...structuredClone(saved.definition),
            rules: saved.definition.rules.map((rule) => ({
                ...structuredClone(rule),
                ...(rule.mode === "credits" ? { minimum_credits_milli: text(rule.minimum_credits_milli) } : {}),
                ...(Object.hasOwn(rule, "min_course_grade_points_milli")
                    ? { min_course_grade_points_milli: rule.min_course_grade_points_milli == null ? "" : text(rule.min_course_grade_points_milli) } : {}),
            })),
            max_course_grade_points_milli: scale.maximum_milli,
            min_credits_milli: text(saved.definition.min_credits_milli),
            min_courses: String(saved.definition.min_courses),
            min_course_grade_points_milli: text(saved.definition.min_course_grade_points_milli),
            min_gpa_milli: text(saved.definition.min_gpa_milli),
            max_pass_fail_credits_milli: text(saved.definition.max_pass_fail_credits_milli),
            max_transfer_credits_milli: text(saved.definition.max_transfer_credits_milli),
            sequences: structuredClone(saved.definition.sequences || []),
        };
        const details = state?.details || structuredClone(saved.course_details || {});
        let active = state?.active || model.rules[0]?.id || null;
        const availableCourses = new Map();
        const body = screen("Course group builder", "INDEPENDENT LIBRARY BLOCK"),
            status = node("p", { role: "status", class: "audit-status" });
        const restore = () => groupEditor(saved, back, { model, details, active, scale });
        body.append(
            actions(
                button(back.returnLabel || "Back to library", back),
                button("Requirements preview", () =>
                    preview({ definition: normalGroup(model), course_details: details }, "group", restore),
                ),
                readinessButton(
                    "group",
                    body,
                    () => saved,
                    () => normalGroup(model),
                ),
                button("Save group draft", async () => {
                    saved = await save();
                    status.textContent = "Course group draft saved.";
                }),
                button(
                    "Save & review publication",
                    async () => {
                        saved = await save();
                        reasonScreen("group", saved, restore, back);
                    },
                    "btn-primary",
                ),
            ),
            status,
        );
        const [source, canvas, inspector] = workbench(body, [
            [
                "1 · Choose courses",
                "Check a published course version, then add it to a requirement. You can also drag a version card.",
            ],
            [
                "2 · Build requirements",
                "Select a requirement card to add courses. Use the buttons to reorder; dragging works too.",
            ],
            [
                "3 · Group settings",
                "This block is reusable across all programs. Publishing freezes the reviewed definition.",
            ],
        ]);
        const plan = planningPanel(true);
        function updatePlan() {
            plan.update(groupPlan(model, details, true));
        }
        const creditsField = field(
                "Group required credits",
                model.min_credits_milli,
                (v) => {
                    model.min_credits_milli = v;
                    updatePlan();
                },
                { inputmode: "decimal" },
            ),
            coursesField = field(
                "Number of courses required",
                model.min_courses,
                (v) => {
                    model.min_courses = v;
                    updatePlan();
                },
                { type: "number", min: 0, max: 200 },
            );
        const creditMode = button("Require credits", () => {
                model.requirement_type = "credits";
                quantity();
            }),
            courseMode = button("Require courses", () => {
                model.requirement_type = "courses";
                quantity();
            });
        function quantity() {
            creditsField.hidden = model.requirement_type !== "credits";
            coursesField.hidden = model.requirement_type !== "courses";
            limitFields.hidden = model.requirement_type !== "credits";
            creditMode.setAttribute("aria-pressed", String(model.requirement_type === "credits"));
            courseMode.setAttribute("aria-pressed", String(model.requirement_type === "courses"));
            updatePlan();
        }
        const limitFields = node("fieldset", { class: "mt-3" },
            node("legend", { class: "h6" }, "Credit limits (optional)"),
            field("Most pass/fail credits that count (optional)", model.max_pass_fail_credits_milli,
                (v) => (model.max_pass_fail_credits_milli = v), { inputmode: "decimal" }),
            node("p", { class: "form-text" }, "Pass/fail credit is passing credit whose grade definition does not count toward GPA, such as P, S or CR. Credit over the limit stays earned and can count in other groups."),
            field("Most transfer credits that count (optional)", model.max_transfer_credits_milli,
                (v) => (model.max_transfer_credits_milli = v), { inputmode: "decimal" }),
            node("p", { class: "form-text" }, "Institutional credit always counts in full; only transfer credit over the limit is left out. Leave a limit blank for none, or enter 0 to count none of that credit. Each limit must be below the group total."));
        const sequenceList = node("ul", { class: "list-unstyled", "aria-live": "polite" });
        const firstCourse = node("select", { id: `audit-sequence-first-${++sequence}`, class: "form-select" });
        const thenCourse = node("select", { id: `audit-sequence-then-${++sequence}`, class: "form-select" });
        const sameTerm = node("input", { id: `audit-sequence-same-${++sequence}`, type: "checkbox", class: "form-check-input" });
        const courseName = (id) => (details[id] ? courseLabel(details[id]) : "Selected course");
        function sequenceOptions() {
            for (const select of [firstCourse, thenCourse]) {
                const current = select.value;
                select.replaceChildren(node("option", { value: "" }, "Choose a course"),
                    ...model.courses.map((c) => node("option", { value: c.course_id }, courseName(c.course_id))));
                select.value = model.courses.some((c) => c.course_id === current) ? current : "";
            }
        }
        function renderSequences() {
            sequenceList.replaceChildren(...(model.sequences || []).map((item, index) => node("li", { class: "mb-2" },
                `${courseName(item.first_course_id)} before ${courseName(item.then_course_id)}${item.same_term ? ", or in the same term" : ""}. `,
                button(`Remove sequence ${courseName(item.first_course_id)} before ${courseName(item.then_course_id)}`, () => {
                    model.sequences.splice(index, 1);
                    renderSequences();
                    firstCourse.focus();
                }))));
            if (!model.sequences?.length) sequenceList.append(node("li", { class: "form-text" }, "No required course sequences."));
        }
        const sequenceFields = node("fieldset", { class: "mt-3" },
            node("legend", { class: "h6" }, "Required course sequences (optional)"),
            node("p", { class: "form-text" }, "The first course must be completed in an earlier term before the second can count in this group. Order comes from recorded terms and transfer completion dates; missing dates go to registrar review."),
            sequenceList,
            node("label", { for: firstCourse.id, class: "form-label" }, "Complete first"), firstCourse,
            node("label", { for: thenCourse.id, class: "form-label mt-2" }, "Before this course counts"), thenCourse,
            node("div", { class: "form-check mt-2" }, sameTerm,
                node("label", { for: sameTerm.id, class: "form-check-label" }, "Also allow both in the same term")),
            button("Add course sequence", async () => {
                if (!firstCourse.value || !thenCourse.value || firstCourse.value === thenCourse.value)
                    throw new Error("Choose two different courses from this group for the sequence.");
                if ((model.sequences || []).some((item) => item.first_course_id === firstCourse.value && item.then_course_id === thenCourse.value))
                    throw new Error("That course sequence is already listed.");
                if ((model.sequences || []).length >= 20) throw new Error("Use at most 20 course sequences in a group.");
                model.sequences = [...(model.sequences || []), { id: await op(), first_course_id: firstCourse.value,
                    then_course_id: thenCourse.value, same_term: sameTerm.checked }];
                sameTerm.checked = false;
                renderSequences();
            }));
        sequenceFields.addEventListener("focusin", (event) => {
            if (event.target === firstCourse || event.target === thenCourse) sequenceOptions();
        });
        sequenceOptions();
        renderSequences();
        const eligibility = model.work_eligibility || { credit_origin: "any", completed_from: null, completed_through: null };
        const origin = node("select", { id: `audit-origin-${++sequence}`, class: "form-select" },
            ...Object.entries({ any: "Institutional or transfer work", institutional: "Institutional work only", transfer: "Transfer work only" })
                .map(([value, label]) => node("option", { value }, label)));
        origin.value = eligibility.credit_origin;
        const eligibilityHelp = node("p", { class: "form-text", role: "status", "aria-live": "polite" });
        function changeEligibility(key, value) {
            eligibility[key] = value === "" ? null : value;
            model.work_eligibility = eligibility;
            eligibilityHelp.textContent = window.degreeGroupEligibilityText(eligibility);
        }
        origin.addEventListener("change", () => changeEligibility("credit_origin", origin.value));
        const sinceStart = node('input', { type: 'checkbox', class: 'form-check-input',
            id: `audit-since-start-${++sequence}`, checked: eligibility.completed_since_pursuit_start ?? false,
            'aria-describedby': `audit-since-start-help-${sequence}` });
        sinceStart.addEventListener('change', () => changeEligibility('completed_since_pursuit_start', sinceStart.checked));
        const selectedInstitutions = node("div", { class: "record-section" });
        const institutionResults = node("div", { class: "record-section", role: "region", "aria-label": "Sending institution search results", "aria-live": "polite" });
        const institutionSearch = node("input", { type: "search", maxlength: 80, class: "form-control" });
        institutionSearch.id = `audit-transfer-institution-${++sequence}`;
        let institutionCursor = null, institutionSerial = 0;
        function institutionSelection() {
            const selected = eligibility.transfer_institutions || [];
            selectedInstitutions.replaceChildren(...(selected.length ? selected.map(item =>
                node("div", { class: "d-flex flex-wrap gap-2 align-items-center my-2" },
                    node("span", {}, `${item.code} — ${item.name}`),
                    button(`Remove institution ${item.code}`, () => {
                        changeEligibility("transfer_institutions", selected.filter(old => old.id !== item.id));
                        institutionSelection();
                    }))) : [node("p", { class: "form-text" }, "No sending-institution restriction.")]));
        }
        async function findInstitutions(after = null) {
            const token = ++institutionSerial;
            const response = await request("/sis/course-groups/transfer-institutions/", "POST", {
                search: institutionSearch.value, after,
            });
            if (!institutionResults.isConnected || token !== institutionSerial) return;
            institutionCursor = response.next_after;
            const rows = response.items.map(item => node("div", { class: "my-2" },
                node("p", {}, `${item.code} — ${item.name}`), button(`Use institution ${item.code}`, () => {
                    const selected = eligibility.transfer_institutions || [];
                    const exists = selected.some(old => old.id === item.id);
                    if (!exists && selected.length >= 20) throw new Error("Choose at most 20 sending institutions.");
                    const snapshot = { id: item.id, code: item.code, name: item.name };
                    changeEligibility("transfer_institutions", exists
                        ? selected.map(old => old.id === item.id ? snapshot : old) : [...selected, snapshot]);
                    institutionSelection();
                })));
            institutionResults.replaceChildren(...(rows.length ? rows : [node("p", {}, "No sending institutions match.")]));
            institutionMore.hidden = !institutionCursor;
        }
        const institutionMore = button("More sending institutions", () => findInstitutions(institutionCursor));
        institutionMore.hidden = true;
        institutionSearch.addEventListener("input", () => {
            institutionSerial++;
            institutionCursor = null;
            institutionMore.hidden = true;
            institutionResults.replaceChildren();
        });
        institutionSelection();
        eligibilityHelp.textContent = window.degreeGroupEligibilityText(eligibility);
        const eligibilityFields = node("fieldset", { class: "mt-3" },
            node("legend", { class: "h6" }, "Coursework eligibility"),
            node("label", { for: origin.id, class: "form-label" }, "Count coursework from"), origin,
            node('div', { class: 'form-check mt-3' }, sinceStart,
                node('label', { for: sinceStart.id, class: 'form-check-label' }, window.degreeEligibilityLabels.since_start)),
            node('p', { id: sinceStart.getAttribute('aria-describedby'), class: 'form-text' }, window.degreeEligibilityLabels.since_start_help),
            field("Completed on or after (optional)", eligibility.completed_from, v => changeEligibility("completed_from", v), { type: "date" }),
            field("Completed on or before (optional)", eligibility.completed_through, v => changeEligibility("completed_through", v), { type: "date" }),
            field("Maximum age before pursuit start (months, optional)", eligibility.max_age_months_at_pursuit_start,
                v => changeEligibility("max_age_months_at_pursuit_start", v === "" ? null : Number(v)),
                { type: "number", min: 1, max: 1200, step: 1 }),
            field("Maximum age at review (months, optional)", eligibility.max_age_months_at_evaluation,
                v => changeEligibility("max_age_months_at_evaluation", v === "" ? null : Number(v)),
                { type: "number", min: 1, max: 1200, step: 1 }),
            node("p", { class: "form-text" }, "Review-date expiration uses each progress review's date. Recorded reviews keep their original date and result; this does not reverse credit or confer a degree."),
            node("label", { for: institutionSearch.id, class: "form-label" }, "Find sending institutions (optional)"),
            institutionSearch,
            button("Find sending institutions", () => findInstitutions()), institutionMore,
            selectedInstitutions, institutionResults,
            node("p", { class: "form-text" }, "A selected list restricts transfer work in this group only. Leave the list empty for any sending institution. Use a search result again to refresh a changed label; institutional work follows the origin rule above."),
            eligibilityHelp,
            node("p", { class: "form-text" }, "Use actual recorded completion dates. These rules restrict this group; they do not change awarded credits or cumulative GPA."));
        inspector.append(
            field("Course group name", model.name, (v) => (model.name = v), { maxlength: 191 }),
            node(
                "div",
                { role: "group", "aria-label": "Group requirement type", class: "audit-segments" },
                creditMode,
                courseMode,
            ),
            creditsField,
            coursesField,
            eligibilityFields,
            field(
                "Minimum grade points for each course (optional)",
                model.min_course_grade_points_milli,
                (v) => (model.min_course_grade_points_milli = v),
                {
                    type: "number",
                    inputmode: "decimal",
                    min: 0,
                    max: scale.maximum_milli / 1000,
                    step: "0.001",
                },
            ),
            field(
                "Minimum average GPA for courses applied to this group (optional)",
                model.min_gpa_milli,
                (v) => (model.min_gpa_milli = v),
                {
                    type: "number",
                    inputmode: "decimal",
                    min: 0.001,
                    max: scale.maximum_milli / 1000,
                    step: "0.001",
                },
            ),
            node("p", { class: "form-text" }, "Averages the grade points of the courses placed in this group, weighted by attempted credits. Only grades that count toward GPA are used. This is separate from the per-course minimum and from cumulative GPA."),
            limitFields,
            sequenceFields,
            button("Choose grading context", () =>
                gradingContext((program, chosen) => {
                    model.grade_scale_program_id = program;
                    model.max_course_grade_points_milli = chosen.maximum_milli;
                    scale = chosen;
                    restore();
                }, restore),
            ),
            node(
                "output",
                { "aria-label": "Maximum grade points", class: "form-text" },
                `Out of ${scaleText(scale.maximum_milli)} grade points${scale.is_default ? " · Default until grade definitions are configured" : scale.source === "program" ? " · Program grading scale" : " · From grade definitions"}`,
            ),
            node(
                "p",
                { class: "form-text" },
                "Choose the institution’s required minimum for each applied course, or leave it blank. The scale maximum is automatic; each grade definition supplies the course’s grade-point value.",
            ),
            plan.element,
            badge(`Working draft · revision ${saved.revision}`),
        );
        quantity();
        const cards = node("div", { class: "audit-canvas" });
        const versionReview = node("section", {
            class: "audit-version-review audit-tree",
            role: "group",
            "aria-label": "Review course version changes",
            tabindex: "-1",
            hidden: true,
        });
        canvas.append(
            button(
                "Add requirement",
                async () => {
                    const r = {
                        id: await op(),
                        mode: "pool",
                        minimum_courses: 0,
                        course_ids: [],
                    };
                    model.rules.push(r);
                    active = r.id;
                    render();
                },
                "btn-primary",
            ),
            versionReview,
            cards,
        );
        async function save() {
            return post(`/sis/course-groups/${saved.id}/save/`, {
                revision: saved.revision,
                definition: normalGroup(model),
            });
        }
        async function pickRule(rule, query = "", after = null, stack = []) {
            const previous = dialog;
            const data = await post("/sis/course-rules/page/", { search: query, ...(after ? { after } : {}) });
            if (dialog !== previous) return;
            const body = screen("Choose a saved course rule", "EXPLICIT REVISION SELECTION");
            body.append(
                search("Find a course rule by code", query, (q) => pickRule(rule, q)),
                node(
                    "p",
                    {},
                    "Browse a rule's saved revisions. Selecting one retains its conditions in this group; later rule edits do not replace it.",
                ),
            );
            for (const item of data.items) body.append(button(`Browse ${item.code} revisions`, () => revisions(item)));
            if (!data.items.length)
                body.append(
                    node("p", {}, "No matching saved course rules. Create a rule in Rules → Course eligibility first."),
                );
            pager(body, data, after, stack, (a, s) => pickRule(rule, query, a, s));
            body.append(button("Back to group draft", restore));
            async function revisions(item, before = null, history = []) {
                const previous = dialog;
                const page = await post(`/sis/course-rules/${item.rule_id}/revisions/`, before ? { before } : {});
                if (dialog !== previous) return;
                const body = screen("Choose a course-rule revision");
                for (const version of page.items)
                    body.append(
                        button(`Use ${version.code} revision ${version.revision} — ${version.title}`, async () => {
                            const previous = dialog;
                            const selected = await request(`/sis/course-rules/${version.id}/`);
                            if (dialog !== previous) return;
                            rule.eligibility = selected;
                            rule.course_ids = [];
                            if (rule.mode === "all") {
                                rule.mode = "credits";
                                rule.minimum_courses = 0;
                                rule.minimum_credits_milli = "3";
                            }
                            const used = new Set(model.rules.flatMap((r) => r.course_ids));
                            model.courses = model.courses.filter((c) => used.has(c.course_id));
                            restore();
                        }),
                    );
                if (history.length)
                    body.append(
                        button("Newer saved-rule revisions", () =>
                            revisions(item, history.at(-1), history.slice(0, -1)),
                        ),
                    );
                if (page.next_before)
                    body.append(
                        button("Earlier saved-rule revisions", () =>
                            revisions(item, page.next_before, [...history, before]),
                        ),
                    );
                body.append(
                    button("Back to saved rules", () => pickRule(rule, query, after, stack)),
                    button("Back to group draft", restore),
                );
            }
        }
        function add(picks, confirmed = false, targetId = active) {
            const r = model.rules.find((rule) => rule.id === targetId);
            if (!r) throw new Error("Add or select a requirement card first.");
            if (r.eligibility)
                throw new Error("Choose Use listed courses on this requirement before adding individual courses.");
            if (new Set(picks.map((p) => p.course_id)).size !== picks.length)
                throw new Error("Choose one published version of each course.");
            const replacements = picks.filter((p) =>
                model.courses.some((c) => c.course_id === p.course_id && c.version_id !== p.version_id),
            );
            if (replacements.length && !confirmed) {
                versionReview.hidden = false;
                versionReview.replaceChildren(
                    node("h3", { class: "h5" }, "Review course version changes"),
                    node(
                        "p",
                        {},
                        "Adopting a version replaces this course reference throughout this working group. Published groups and degrees keep their earlier versions. The previous required publication is not automatically added to the accepted list.",
                    ),
                );
                for (const p of replacements) {
                    const affected = model.rules
                        .map((rule, i) => (rule.course_ids.includes(p.course_id) ? i + 1 : null))
                        .filter(Boolean);
                    versionReview.append(
                        node(
                            "p",
                            {},
                            `${p.detail.code}: ${details[p.course_id]?.title || "Current course"} → ${p.detail.title}. ${text(details[p.course_id]?.credits_milli || 0)} → ${text(p.detail.credits_milli)} credits. Used in requirements ${affected.join(", ")}.`,
                        ),
                    );
                }
                versionReview.append(
                    actions(
                        button(
                            "Adopt selected course versions",
                            () => {
                                add(picks, true, targetId);
                                versionReview.hidden = true;
                                cards.querySelector("button")?.focus({ preventScroll: true });
                            },
                            "btn-primary",
                        ),
                        button("Keep current course versions", () => {
                            versionReview.hidden = true;
                            status.textContent = "Current course references kept.";
                            cards.querySelector("button")?.focus({ preventScroll: true });
                        }),
                    ),
                );
                versionReview.focus();
                return;
            }
            for (const pick of picks) {
                const existing = model.courses.find((c) => c.course_id === pick.course_id);
                const accepted = (existing?.accepted_version_ids || []).filter((v) => v !== pick.version_id);
                const acceptedDetails = (details[pick.course_id]?.accepted_versions || []).filter((v) =>
                    accepted.includes(v.version_id),
                );
                if (existing) {
                    existing.version_id = pick.version_id;
                    if (accepted.length) existing.accepted_version_ids = accepted;
                    else delete existing.accepted_version_ids;
                } else model.courses.push({ course_id: pick.course_id, version_id: pick.version_id });
                details[pick.course_id] = {
                    ...pick.detail,
                    ...(acceptedDetails.length ? { accepted_versions: acceptedDetails } : {}),
                };
                if (!r.course_ids.includes(pick.course_id)) r.course_ids.push(pick.course_id);
            }
            render();
            status.textContent = "Selected course versions applied to the working group.";
        }
        function render() {
            updatePlan();
            const focusedLabel = cards.contains(document.activeElement) ? document.activeElement.textContent : null;
            cards.replaceChildren();
            if (!model.rules.length)
                cards.append(
                    node(
                        "p",
                        { class: "audit-empty" },
                        "Start with a requirement, then choose its courses. Try an all-courses core, a choose-two list, or an elective pool.",
                    ),
                );
            model.rules.forEach((r, i) => {
                const card = node("article", {
                    class: `audit-rule-card${active === r.id ? " selected" : ""}`,
                });
                card.append(
                    button(
                        `Select requirement ${i + 1}`,
                        () => {
                            active = r.id;
                            render();
                        },
                        active === r.id ? "btn-primary" : "btn-outline-primary",
                    ),
                    node(
                        "div",
                        {
                            class: "audit-segments",
                            role: "group",
                            "aria-label": `Requirement ${i + 1} type`,
                        },
                        [
                            ["all", "All of these"],
                            ["choose", "Choose a number"],
                            ["credits", "Take credits"],
                            ["pool", "Eligible courses"],
                        ]
                            .filter(([mode]) => !r.eligibility || mode !== "all")
                            .map(([mode, label]) => {
                                const b = button(label, () => {
                                    r.mode = mode;
                                    r.minimum_courses = mode === "choose" ? 1 : 0;
                                    if (mode === "credits") r.minimum_credits_milli = "3";
                                    else delete r.minimum_credits_milli;
                                    render();
                                });
                                b.setAttribute("aria-pressed", String(r.mode === mode));
                                return b;
                            }),
                    ),
                );
                card.append(
                    ...[
                        r.eligibility
                            ? courseRuleTree(r.eligibility)
                            : node("p", { class: "form-text" }, "Source: selected published courses"),
                        ui.can("sis:rules:manage")
                            ? button(`Choose saved rule for requirement ${i + 1}`, () => pickRule(r))
                            : null,
                        r.eligibility
                            ? button(`Use listed courses for requirement ${i + 1}`, () => {
                                  delete r.eligibility;
                                  r.mode = "all";
                                  r.minimum_courses = 0;
                                  delete r.minimum_credits_milli;
                                  render();
                              })
                            : null,
                    ].filter(Boolean),
                );
                const ruleOrigin = node("select", { class: "form-select" },
                    ...[["any", "Institutional or transfer work"], ["institutional", "Institutional work only"], ["transfer", "Transfer work only"]]
                        .map(([value, label]) => node("option", { value, selected: (r.credit_origin || "any") === value }, label)));
                ruleOrigin.id = `requirement-origin-${++sequence}`;
                ruleOrigin.addEventListener("change", () => { r.credit_origin = ruleOrigin.value; updatePlan(); });
                card.append(node("label", { for: ruleOrigin.id, class: "form-label" }, `Requirement ${i + 1} coursework origin`), ruleOrigin,
                    node("p", { class: "form-text" }, "This limits contributions to this card. Other cards and the group total still follow their own rules."));
                card.append(field(`Requirement ${i + 1} minimum grade points (optional)`, r.min_course_grade_points_milli ?? "",
                    value => { r.min_course_grade_points_milli = value; updatePlan(); },
                    {type: "number", min: "0", max: String(model.max_course_grade_points_milli / 1000), step: "0.001"}),
                    node("p", {class: "form-text"}, "This is the per-course grade-point value on the retained grading scale, not GPA or weighted quality points. The group minimum still applies."));
                if (r.mode === "choose")
                    card.append(
                        field(
                            `Requirement ${i + 1} number of courses`,
                            r.minimum_courses,
                            (v) => (r.minimum_courses = v),
                            {
                                type: "number",
                                min: 1,
                                max: r.eligibility ? 200 : 50,
                            },
                        ),
                    );
                if (r.mode === "credits")
                    card.append(
                        field(
                            `Requirement ${i + 1} credits ${r.eligibility ? "matching this rule" : "from this list"}`,
                            r.minimum_credits_milli,
                            (v) => (r.minimum_credits_milli = v),
                            { type: "number", min: "0.001", max: "9999.999", step: "0.001" },
                        ),
                        node(
                            "p",
                            { class: "form-text" },
                            "Only eligible earned credits from this list meet this requirement. The group minimum still applies separately.",
                        ),
                    );
                const list = node("ul", { class: "audit-course-list" });
                for (const id of r.course_ids)
                    list.append(
                        node(
                            "li",
                            {},
                            node("span", {}, details[id] ? courseLabel(details[id]) : "Selected course"),
                            button(`Manage accepted publications for ${details[id]?.code || "course"}`, () =>
                                acceptedVersions(id),
                            ),
                            ...(details[id]?.accepted_versions?.length ? [acceptedPublicationList(details[id])] : []),
                            button(
                                `Remove ${details[id]?.code || "course"} from requirement ${i + 1}`,
                                () => {
                                    r.course_ids = r.course_ids.filter((c) => c !== id);
                                    if (!model.rules.some((rule) => rule.course_ids.includes(id)))
                                        model.courses = model.courses.filter((c) => c.course_id !== id);
                                    render();
                                },
                                "btn-outline-secondary",
                            ),
                        ),
                    );
                card.append(
                    list,
                    r.eligibility
                        ? node(
                              "p",
                              { class: "form-text" },
                              "Eligibility comes from the retained rule. This card has no hardcoded course list.",
                          )
                        : r.course_ids.length
                          ? badge(`${r.course_ids.length} selected courses`)
                          : node(
                                "p",
                                { class: "form-text" },
                                "Drop published course versions here, or add checked courses.",
                            ),
                    actions(
                        button(`Move requirement ${i + 1} up`, () => {
                            move(model.rules, i, -1);
                            render();
                        }),
                        button(`Move requirement ${i + 1} down`, () => {
                            move(model.rules, i, 1);
                            render();
                        }),
                        button(
                            `Remove requirement ${i + 1}`,
                            () => {
                                model.rules.splice(i, 1);
                                model.courses = model.courses.filter((c) =>
                                    model.rules.some((rule) => rule.course_ids.includes(c.course_id)),
                                );
                                active = model.rules[0]?.id || null;
                                render();
                            },
                            "btn-outline-secondary",
                        ),
                    ),
                );
                draggable(card, { kind: "rule", id: r.id });
                dropzone(card, async (data) => {
                    if (data.kind === "course") {
                        active = r.id;
                        const pick = availableCourses.get(`${data.course_id}/${data.version_id}`);
                        if (!pick) throw new Error("Choose a version from this course panel first.");
                        add([pick]);
                    } else if (data.kind === "rule") {
                        const j = model.rules.findIndex((x) => x.id === data.id);
                        if (j >= 0) {
                            const [moving] = model.rules.splice(j, 1);
                            model.rules.splice(i, 0, moving);
                            render();
                        }
                    }
                });
                cards.append(card);
            });
            if (focusedLabel) {
                const target =
                    [...cards.querySelectorAll("button")].find((b) => b.textContent === focusedLabel) ||
                    cards.querySelector("button") ||
                    cards;
                target.tabIndex = target === cards ? -1 : target.tabIndex;
                target.focus({ preventScroll: true });
            }
        }
        async function acceptedVersions(id, cursor = null, stack = [], state = null) {
            const reference = model.courses.find((c) => c.course_id === id);
            const choices = state || {
                chosen: new Set(reference.accepted_version_ids || []),
                details: new Map((details[id]?.accepted_versions || []).map((v) => [v.version_id, v])),
            };
            const previous = dialog;
            const data = await post(`/sis/courses/${id}/publication/page/`, cursor ? { cursor } : {});
            if (dialog !== previous) return;
            const body = screen(
                `Accepted publications · ${details[id]?.code || "Course"}`,
                "EXPLICIT CURRICULUM ALLOWANCES",
            );
            body.append(
                node(
                    "p",
                    {},
                    `Required publication: ${courseLabel(details[id])}. This remains the curriculum label and planning reference.`,
                ),
                node(
                    "p",
                    {},
                    "Choose up to ten additional publications of this course. They can satisfy its named requirements; actual course labels, credits, grades and saved-rule conditions still come from the student's retained work. Save and publish the group to make these choices available to a degree.",
                ),
            );
            const selected = node("section"),
                versions = node("div"),
                limitNotice = node("p", { role: "status" });
            const apply = button(
                "Apply accepted publications to draft",
                () => {
                    if (choices.chosen.size > 10) throw new Error("Choose at most ten additional course publications.");
                    const ids = [...choices.chosen].sort();
                    if (ids.length) {
                        reference.accepted_version_ids = ids;
                        details[id].accepted_versions = ids.map((v) => choices.details.get(v));
                    } else {
                        delete reference.accepted_version_ids;
                        delete details[id].accepted_versions;
                    }
                    restore();
                },
                "btn-primary",
            );
            function selectedList() {
                selected.replaceChildren(
                    node("h2", { class: "h5" }, `${choices.chosen.size} additional publications selected`),
                );
                for (const version of choices.chosen) {
                    const v = choices.details.get(version);
                    selected.append(
                        node(
                            "p",
                            {},
                            `${v.version ? `Version ${v.version} · ` : ""}${courseLabel(v)} · ${text(v.credits_milli)} credits`,
                            button(`Remove accepted publication ${v.version || courseLabel(v)}`, () => {
                                choices.chosen.delete(version);
                                selectedList();
                                versions
                                    .querySelectorAll("input")
                                    .forEach((input) => (input.checked = choices.chosen.has(input.dataset.version)));
                                apply.focus();
                            }),
                        ),
                    );
                }
            }
            for (const v of data.items) {
                const d = {
                    ...v.definition,
                    version_id: v.version_id,
                    version: v.version,
                    title: v.definition.transcript_title || v.definition.title,
                };
                choices.details.set(v.version_id, d);
                if (v.version_id === reference.version_id) {
                    versions.append(node("p", {}, `Version ${v.version} · ${courseLabel(d)} · Required publication`));
                    continue;
                }
                const control = checkbox(
                    `Accept version ${v.version} · ${courseLabel(d)} · ${text(d.credits_milli)} credits`,
                    (on) => {
                        if (on && choices.chosen.size >= 10) {
                            control.querySelector("input").checked = false;
                            limitNotice.textContent = "Choose at most ten additional course publications.";
                            return;
                        }
                        limitNotice.textContent = "";
                        if (on) choices.chosen.add(v.version_id);
                        else choices.chosen.delete(v.version_id);
                        selectedList();
                    },
                );
                control.querySelector("input").checked = choices.chosen.has(v.version_id);
                control.querySelector("input").dataset.version = v.version_id;
                versions.append(control);
            }
            selectedList();
            body.append(
                selected,
                limitNotice,
                versions,
                actions(apply, button("Keep current accepted publications", restore)),
            );
            pager(body, data, cursor, stack, (c, h) => acceptedVersions(id, c, h, choices), "next_cursor");
        }
        async function courseSource(query = "", after = null, stack = []) {
            const data = await post("/sis/ui/data/courses/", {
                search: query,
                limit: 20,
                ...(after ? { after } : {}),
            });
            source.replaceChildren(
                node("h2", { class: "h5" }, "1 · Choose courses"),
                node(
                    "p",
                    { class: "form-text" },
                    "Check exact published versions. Drag a version or use Add checked courses.",
                ),
                search("Course search", query, (q) => courseSource(q)),
            );
            for (const c of data.items) {
                const card = node("details", { class: "audit-source-card" }, node("summary", {}, courseLabel(c)));
                const choices = node("div", { class: "audit-version-list" });
                let loaded = false;
                card.append(choices);
                card.addEventListener("toggle", () => {
                    if (card.open && !loaded) {
                        loaded = true;
                        task(async () => {
                            try {
                                await courseVersions(c, choices);
                            } catch (error) {
                                loaded = false;
                                fail(error);
                            }
                        }, card);
                    }
                });
                source.append(card);
            }
            if (!data.items.length)
                source.append(
                    node(
                        "p",
                        {},
                        "No matching courses. Publish a course in the Academic catalog before using it here.",
                    ),
                );
            pager(source, data, after, stack, (a, s) => courseSource(query, a, s));
        }
        async function courseVersions(c, target, cursor = null, stack = []) {
            const data = await post(`/sis/courses/${c.id}/publication/page/`, cursor ? { cursor } : {}),
                selected = new Map();
            target.replaceChildren();
            for (const v of data.items) {
                const pick = {
                    course_id: c.id,
                    version_id: v.version_id,
                    detail: { ...v.definition, title: v.definition.transcript_title || v.definition.title },
                };
                availableCourses.set(`${c.id}/${v.version_id}`, pick);
                const card = node(
                    "div",
                    { class: "audit-version-card" },
                    checkbox(
                        `Version ${v.version} · ${courseLabel(v.definition)} · ${text(v.definition.credits_milli)} credits`,
                        (on) => (on ? selected.set(v.version_id, pick) : selected.delete(v.version_id)),
                    ),
                );
                draggable(card, {
                    kind: "course",
                    course_id: c.id,
                    version_id: v.version_id,
                });
                target.append(card);
            }
            target.append(
                button("Add checked courses", () => {
                    if (!selected.size) throw new Error("Check a published course version first.");
                    add([...selected.values()]);
                    selected.clear();
                    target.querySelectorAll('input[type="checkbox"]').forEach((el) => (el.checked = false));
                }),
            );
            pager(target, data, cursor, stack, (a, s) => courseVersions(c, target, a, s), "next_cursor");
        }
        render();
        courseSource().catch(fail);
    }
    function auditTrial(saved, definition, back, state = null) {
        const snapshot = definition === null ? null : structuredClone(definition);
        const model = state || { student: null, pursuit: null, drafts: false, source: "draft", publication: null };
        trialContext = model;
        const leave = run => {
            trialContext = retireTrial = null;
            trialPrivacy?.clear();
            return run();
        };
        const published = model.source === "publication" ? model.publication : null;
        if (!published) model.includeExceptions = false;
        model.companions ||= [];
        model.sharing ||= "one_component";
        let choiceRequest = 0,
            companionRequest = 0,
            sourceRequest = 0;
        const body = screen(
            saved.specialization_id ? "Test a specialization audit" : "Test a degree audit",
            "RUNTIME ONLY · NO SAVED RESULTS",
        );
        const restore = () => auditTrial(saved, snapshot, back, model);
        restore.returnLabel = "Back to test setup";
        body.append(
            node(
                "p",
                { class: "alert alert-info" },
                model.includeExceptions
                    ? "This temporary test includes approved exceptions only for the student's exact assigned publications. It saves no result or academic change. Single-component comparisons remain independent; include every assigned specialization to test course routing and published component sharing."
                    : "This temporary test does not save an audit, publish definitions, or change the student's assigned requirements. Approved student-specific exceptions are not applied to this comparison. Results disappear when you close the workspace.",
            ),
            node("h2", { class: "h5" }, published ? published.definition.name : snapshot.name),
            node(
                "p",
                {},
                published
                    ? `${published.context.program_title} · ${published.context.academic_year_code} · Published audit version ${published.version}. Retained group and grading definitions.`
                    : `${saved.context.program_title} · ${saved.context.academic_year_code} · Current editor snapshot, including unsaved degree edits.`,
            ),
            actions(
                button(
                    snapshot === null
                        ? "Return to audit versions"
                        : saved.specialization_id
                          ? "Return to specialization builder"
                          : "Return to degree builder",
                    () => leave(back),
                ),
                button(
                    saved.specialization_id ? "Choose another specialization audit" : "Choose another degree audit",
                    () => leave(() => launch(saved.program_id, null, [], saved.specialization_id || null)),
                ),
            ),
        );
        const sourceChoices = node("section", { class: "audit-panel", "aria-label": "Audit source" });
        sourceChoices.append(
            node("h2", { class: "h5" }, "Choose audit source"),
            actions(
                button("Use working degree draft", async () => {
                    if (snapshot !== null) {
                        model.source = "draft";
                        model.publication = null;
                        restore();
                    } else {
                        const target = dialog;
                        const draft = await request(`/sis/degree-audits/${saved.id}/`);
                        if (dialog === target) {
                            model.source = "draft";
                            model.publication = null;
                            auditTrial(draft, draft.definition, back, model);
                        }
                    }
                }),
                button("Choose published audit version", () => versions()),
            ),
        );
        const sourceList = node("div", { class: "audit-library-grid" });
        sourceChoices.append(sourceList);
        if (!published) {
            const choice = checkbox("Use current working drafts for all course groups", (on) => {
                model.drafts = on;
            });
            choice.querySelector("input").checked = model.drafts;
            sourceChoices.append(
                choice,
                node(
                    "p",
                    { class: "form-text" },
                    "Otherwise use each selected group publication; groups without a publication use their saved working draft. Test source revisions appear with the result.",
                ),
            );
        } else {
            const include = checkbox("Include approved exceptions for exact assigned publications", (on) => {
                model.includeExceptions = on;
                restore();
            });
            include.querySelector('input').checked = !!model.includeExceptions;
            sourceChoices.append(
                include,
                node(
                    "p",
                    { class: "form-text" },
                    "Published tests use the exact retained degree, group, course and grading definitions. Working drafts cannot replace them.",
                ),
            );
        }
        body.append(sourceChoices);
        if (!saved.specialization_id) {
            const panel = node(
                "section",
                { class: "audit-panel", "aria-label": "Specializations in this test" },
                node("h2", { class: "h5" }, "Test with specializations"),
                node(
                    "p",
                    {},
                    model.includeExceptions
                        ? "Choose every specialization publication currently assigned within this pursuit. The test includes applicable exceptions, course routing and the published program sharing policy. It cannot change assignments or override that policy."
                        : "Optionally combine saved specialization drafts or exact publications from this program and academic year. This hypothetical combination does not approve specialization selection limits, select specializations for the student or apply individual exceptions.",
                ),
            );
            const selectedSources = node("div", { class: "audit-library-grid" }),
                found = node("div", { class: "audit-library-grid" });
            const sharing = checkbox(
                "Allow a completed course in more than one component for this temporary test",
                (on) => {
                    model.sharing = on ? "multiple_components" : "one_component";
                },
            );
            sharing.querySelector("input").checked = model.sharing === "multiple_components";
            sharing.querySelector("input").disabled = !!model.includeExceptions;
            sharing.hidden = !!model.includeExceptions;
            panel.append(
                selectedSources,
                sharing,
                node(
                    "p",
                    { class: "form-text" },
                    model.includeExceptions
                        ? "Sharing comes from the student's retained program publication when approved exceptions are included. No test override is sent."
                        : "Unchecked means one component. This is an explicit test assumption, not a change to institutional or published program policy. Each plan keeps its own within-group sharing policy.",
                ),
                search("Find specializations by code or name", "", (query) => findSpecializations(query)),
                button("Browse specialization audits", () => findSpecializations("")),
                found,
            );
            body.append(panel);
            function selectedCompanions() {
                selectedSources.replaceChildren();
                for (const source of model.companions) {
                    const card = node(
                        "article",
                        { class: "audit-card" },
                        node("h3", { class: "h6" }, source.label),
                        node(
                            "p",
                            {},
                            source.source === "draft"
                                ? "Saved specialization draft"
                                : `Exact publication ${source.version}`,
                        ),
                        button(`Remove ${source.label} from test`, () => {
                            model.companions = model.companions.filter((item) => item !== source);
                            selectedCompanions();
                        }),
                    );
                    if (source.source === "draft") {
                        const drafts = checkbox(
                            `Use working course groups · ${source.label}`,
                            (on) => (source.use_group_drafts = on),
                        );
                        drafts.querySelector("input").checked = source.use_group_drafts;
                        card.append(drafts);
                    }
                    selectedSources.append(card);
                }
                if (!model.companions.length)
                    selectedSources.append(node("p", {}, "No specialization added; the audit runs independently."));
            }
            function addSource(row, specialization, publication = null) {
                const source = {
                    template_id: row.id,
                    source: publication ? "publication" : "draft",
                    label: `${specialization.code} · ${specialization.title}`,
                    specialization_id: specialization.id,
                    ...(publication
                        ? { version_id: publication.version_id, version: publication.version }
                        : { use_group_drafts: false }),
                };
                model.companions = model.companions.filter((item) => item.specialization_id !== specialization.id);
                if (model.companions.length >= 24) throw new Error("Test at most 24 specialization components.");
                model.companions.push(source);
                selectedCompanions();
                found.replaceChildren(node("p", { role: "status" }, `${source.label} added to the temporary test.`));
            }
            async function findSpecializations(query, after = null, stack = []) {
                const target = dialog,
                    token = ++companionRequest;
                const data = await post(`/sis/programs/${saved.program_id}/specializations/page/`, {
                    search: query,
                    ...(after ? { after } : {}),
                });
                if (dialog !== target || token !== companionRequest) return;
                found.replaceChildren();
                for (const item of data.items)
                    found.append(button(`Choose specialization ${item.code}`, () => plans(item)));
                if (!data.items.length)
                    found.append(
                        node(
                            "p",
                            {},
                            "No specialization found. Set up its requirements separately, then return to this test.",
                        ),
                    );
                pager(found, data, after, stack, (next, previous) => findSpecializations(query, next, previous));
            }
            async function plans(specialization, after = null, stack = []) {
                const target = dialog,
                    token = ++companionRequest;
                const data = await post(
                    auditScopePath(saved.program_id, specialization.id) + "page/",
                    after ? { after } : {},
                );
                if (dialog !== target || token !== companionRequest) return;
                found.replaceChildren();
                const matching = data.items.filter((row) => row.academic_year_id === saved.academic_year_id);
                for (const row of matching)
                    found.append(
                        node(
                            "article",
                            { class: "audit-card" },
                            node("h3", { class: "h6" }, `${specialization.code} · ${saved.context.academic_year_code}`),
                            button(`Use saved draft · ${specialization.code}`, () => addSource(row, specialization)),
                            button(`Choose publication · ${specialization.code}`, () =>
                                companionVersions(row, specialization),
                            ),
                        ),
                    );
                if (!matching.length)
                    found.append(
                        node(
                            "p",
                            {},
                            "No saved audit for this academic year on this page. Set it up separately or check the next page.",
                        ),
                    );
                pager(found, data, after, stack, (next, previous) => plans(specialization, next, previous));
            }
            async function companionVersions(row, specialization, cursor = null, stack = []) {
                const target = dialog,
                    token = ++companionRequest;
                const data = await post(`/sis/degree-audits/${row.id}/versions/`, cursor ? { cursor } : {});
                if (dialog !== target || token !== companionRequest) return;
                found.replaceChildren();
                for (const publication of data.items)
                    found.append(
                        button(`Use ${specialization.code} publication ${publication.version}`, () =>
                            addSource(row, specialization, publication),
                        ),
                    );
                if (!data.items.length)
                    found.append(
                        node("p", {}, "No publications. Browse specializations again to choose the saved draft."),
                    );
                pager(
                    found,
                    data,
                    cursor,
                    stack,
                    (next, previous) => companionVersions(row, specialization, next, previous),
                    "next_cursor",
                );
            }
            selectedCompanions();
        }
        async function versions(cursor = null, stack = []) {
            const target = dialog,
                token = ++sourceRequest;
            const data = await post(`/sis/degree-audits/${saved.id}/versions/`, cursor ? { cursor } : {});
            if (dialog !== target || token !== sourceRequest) return;
            sourceList.replaceChildren();
            for (const version of data.items)
                sourceList.append(
                    button(`Test published version ${version.version} — ${version.definition.name}`, () => {
                        model.source = "publication";
                        model.publication = version;
                        restore();
                    }),
                );
            if (!data.items.length)
                sourceList.append(node("p", {}, "No published versions. The working draft can still be tested."));
            pager(sourceList, data, cursor, stack, (next, previous) => versions(next, previous), "next_cursor");
        }
        const students = node("section", { class: "audit-panel" }, node("h2", { class: "h5" }, "Choose a student"));
        const choices = node("div", { class: "audit-library-grid" });
        students.append(
            search("Find a student by name or assigned ID", "", async (query) => {
                if (!query) throw new Error("Enter a student name or assigned ID first.");
                await findStudents(query);
            }),
            choices,
        );
        body.append(students);
        const selection = node("section", { class: "audit-panel", "aria-label": "Selected student pursuit" });
        body.append(selection);
        function selected() {
            selection.replaceChildren();
            if (!model.student || !model.pursuit) {
                selection.append(
                    node(
                        "p",
                        {},
                        "Choose a student and a pursuit to authorize access to their academic work. The test may use a degree from any program.",
                    ),
                );
                return;
            }
            selection.append(
                node(
                    "h2",
                    { class: "h5" },
                    `${model.student.given_name} ${model.student.family_name} · ${model.student.institutional_id}`,
                ),
                node("p", {}, `${model.pursuit.program_title} · ${model.pursuit.term_code} · ${model.pursuit.status}`),
                button("Run temporary audit", run, "btn-primary"),
            );
        }
        function clearSelected() {
            model.student = model.pursuit = null;
            selected();
            syncTrialPrivacy();
        }
        function retireSelection() {
            choices.replaceChildren();
            clearSelected();
            if (!workActive(selection)) restore();
        }
        const trialDenied = () => Object.assign(new Error(ui.recoveryLabels.denied), { status: 403 });
        function refuseTrial() {
            retireSelection();
            throw trialDenied();
        }
        retireTrial = () => { retireSelection(); fail(trialDenied()); };
        async function findStudents(query, after = null, stack = []) {
            clearSelected();
            const target = dialog,
                token = ++choiceRequest;
            let data;
            try {
                data = await post("/sis/ui/data/students/", { search: query, ...(after ? { after } : {}) });
            } catch (error) {
                if (dialog !== target || token !== choiceRequest) return;
                if ([401, 403, 404].includes(error.status)) refuseTrial();
                throw error;
            }
            if (dialog !== target || token !== choiceRequest) return;
            choices.replaceChildren();
            for (const student of data.items)
                choices.append(
                    button(`${student.given_name} ${student.family_name} · ${student.institutional_id}`, () =>
                        pursuits(student),
                    ),
                );
            if (!data.items.length) choices.append(node("p", {}, "No matching students."));
            pager(choices, data, after, stack, (a, s) => findStudents(query, a, s));
        }
        async function pursuits(student, after = null, stack = []) {
            if (model.student?.id !== student.id) clearSelected();
            const target = dialog,
                token = ++choiceRequest;
            let data;
            try {
                data = await post(`/sis/students/${student.id}/programs/`, after ? { after } : {});
            } catch (error) {
                if (dialog !== target || token !== choiceRequest) return;
                if ([401, 403, 404].includes(error.status)) refuseTrial();
                throw error;
            }
            if (dialog !== target || token !== choiceRequest) return;
            if (data?.student_id !== student.id || data.after !== after || !Array.isArray(data.items)
                || data.items.length > 50 || !data.items.every((row, index) =>
                    /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(row?.id)
                    && (index === 0 ? !after || row.id < after : row.id < data.items[index - 1].id)
                    && [row.program_title, row.term_code, row.status].every(value => typeof value === 'string'))
                || (data.next_after !== null && (data.items.length !== 50 || data.next_after !== data.items.at(-1)?.id))) {
                refuseTrial();
            }
            choices.replaceChildren(
                node("h3", { class: "h6" }, `Choose a pursuit for ${student.given_name} ${student.family_name}`),
            );
            const matches = data.items;
            for (const pursuit of matches)
                choices.append(
                    button(`${pursuit.program_title} · ${pursuit.term_code} · ${pursuit.status}`, () => {
                        model.student = student;
                        model.pursuit = pursuit;
                        selected();
                        syncTrialPrivacy();
                        selection.querySelector("button")?.focus();
                    }),
                );
            if (!matches.length)
                choices.append(
                    node("p", {}, "No pursuits on this page. Choose another student or check the next page."),
                );
            pager(choices, data, after, stack, (a, s) => pursuits(student, a, s));
        }
        async function run() {
            const target = dialog;
            const student = model.student,
                pursuit = model.pursuit,
                drafts = model.drafts,
                source = model.source,
                version = model.publication?.version_id,
                includeExceptions = !!model.includeExceptions,
                combinedState = JSON.stringify([model.companions, model.sharing, includeExceptions]);
            if (includeExceptions && model.companions.some((item) => item.source !== "publication"))
                throw new Error("Choose exact assigned specialization publications, or turn off approved exceptions to test drafts.");
            const command = {
                source,
                ...(source === "publication"
                    ? { version_id: version }
                    : { definition: snapshot, use_group_drafts: drafts }),
                student_id: student.id,
                assignment_id: pursuit.id,
                ...(includeExceptions ? { include_exceptions: true } : {}),
                ...(model.companions.length
                    ? {
                          companions: model.companions.map(({ template_id, source, use_group_drafts, version_id }) => ({
                              template_id,
                              source,
                              ...(source === "draft" ? { use_group_drafts } : { version_id }),
                          })),
                          ...(includeExceptions ? {} : { sharing: model.sharing }),
                      }
                    : {}),
            };
            const stale = () =>
                dialog !== target ||
                model.student !== student ||
                model.pursuit !== pursuit ||
                model.drafts !== drafts ||
                model.source !== source ||
                model.publication?.version_id !== version ||
                JSON.stringify([model.companions, model.sharing, !!model.includeExceptions]) !== combinedState;
            let data;
            try {
                data = await post(`/sis/degree-audits/${saved.id}/test/`, command);
            } catch (error) {
                if (stale()) return;
                if ([401, 403, 404].includes(error.status)) refuseTrial();
                throw error;
            }
            if (stale()) return;
            const scope = data?.trial_scope;
            if (scope?.template_id !== saved.id || scope.student_id !== student.id || scope.assignment_id !== pursuit.id
                || scope.source !== source || scope.version_id !== (version ?? null)
                || scope.include_exceptions !== includeExceptions
                || data.mode !== (command.companions ? 'runtime_combined_test' : 'runtime_test')) {
                refuseTrial();
            }
            const trial = {
                setup: restore,
                run,
                student: `${student.given_name} ${student.family_name} · ${student.institutional_id}`,
                // Same authorized test as a PDF marked "Test audit — not a student record"; nothing is saved.
                pdf: ui.requestFile ? () => ui.requestFile(`/sis/degree-audits/${saved.id}/test/pdf/`, command,
                    "test-degree-audit.pdf", { type: "application/pdf", maximum: 8 * 1024 * 1024 }) : null,
            };
            if (data.mode === "runtime_combined_test") renderCombinedProgress(null, restore, data, trial);
            else renderDegreeProgress(null, restore, data, null, trial);
        }
        selected();
    }
    function normalDegree(model) {
        const d = structuredClone(model);
        d.name = d.name.trim();
        d.length_months = d.length_months === "" ? null : Number(d.length_months);
        for (const key of ["min_credits_milli", "min_resident_milli"]) d[key] = milli(d[key]);
        for (const key of ["min_cumulative_gpa_milli", "min_overall_gpa_milli"]) d[key] = milli(d[key], true);
        // Saved only when entered, so compositions without it keep their original definition.
        const final = d.min_final_resident_milli == null ? null : milli(String(d.min_final_resident_milli), true);
        if (final === null) delete d.min_final_resident_milli;
        else if (final < 1 || final > d.min_credits_milli)
            throw new Error("Enter final institutional credits above zero and no more than the total credits, or leave it blank.");
        else d.min_final_resident_milli = final;
        return d;
    }
    function degreeEditor(saved, state = null, back = null) {
        const specialization = saved.specialization_id || null;
        const directory = back || (() => launch(saved.program_id, null, [], specialization));
        if (Object.hasOwn(saved.definition, "courses")) return legacy(saved);
        const model = state?.model || structuredClone(saved.definition),
            details = state?.details || structuredClone(saved.group_details || {});
        if (!state) {
            for (const k of [
                "min_credits_milli",
                "min_resident_milli",
                "min_cumulative_gpa_milli",
                "min_overall_gpa_milli",
                "min_final_resident_milli",
            ])
                model[k] = text(model[k]);
            model.length_months = model.length_months == null ? "" : String(model.length_months);
        }
        const restore = () => degreeEditor(saved, { model, details }, directory),
            body = screen(
                specialization ? "Specialization audit builder" : "Degree audit builder",
                `${saved.context.academic_year_code} · ${saved.context.program_title}`,
            ),
            status = node("p", { role: "status", class: "audit-status" });
        restore.returnLabel = specialization ? "Return to specialization draft" : "Return to degree draft";
        if (specialization)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    `${componentType(saved.specialization)}: ${saved.specialization.code} — ${saved.specialization.title}. Publish the program’s offered choice for this academic year before publishing these requirements. Runtime tests evaluate this component independently.`,
                ),
            );
        body.append(
            actions(
                button("Back to requirement drafts", directory),
                button("Course group library", () => library("", null, [], restore)),
                button("Requirements preview", () =>
                    preview(
                        {
                            definition: normalDegree(model),
                            group_details: details,
                            grade_scale: saved.grade_scale,
                            specialization: saved.specialization,
                        },
                        "degree",
                        restore,
                    ),
                ),
                ui.can("sis:student:read")
                    ? button("Test with a student", () => auditTrial(saved, normalDegree(model), restore))
                    : null,
                button("Program grading scale", () =>
                    gradingScale(saved.program_id, async () => {
                        saved.grade_scale = (await request(`/sis/programs/${saved.program_id}/grading-scale/`)).scale;
                        restore();
                    }),
                ),
                readinessButton(
                    "degree",
                    body,
                    () => saved,
                    () => normalDegree(model),
                ),
                button(specialization ? "Save specialization draft" : "Save degree draft", async () => {
                    saved = await save();
                    status.textContent = specialization ? "Specialization draft saved." : "Degree draft saved.";
                }),
                button(
                    "Save & review publication",
                    async () => {
                        saved = await save();
                        reasonScreen("degree", saved, restore, directory);
                    },
                    "btn-primary",
                ),
            ),
            status,
        );
        const [source, canvas, inspector] = workbench(body, [
            [
                "1 · Choose library blocks",
                "Reuse a published group or attach a working draft for testing. Publish the groups before publishing the degree.",
            ],
            [
                "2 · Compose the degree",
                "Arrange published versions and working drafts into a requirement tree. Testing does not publish them.",
            ],
            [
                "3 · Degree settings",
                "These minimums and institutional policies belong to this degree and requirement year.",
            ],
        ]);
        const cards = node("div", { class: "audit-canvas" });
        canvas.append(cards);
        inspector.append(
            field("Requirement title", model.name, (v) => (model.name = v), {
                maxlength: 191,
            }),
            field("Total earned credits required", model.min_credits_milli, (v) => (model.min_credits_milli = v), {
                inputmode: "decimal",
            }),
            field(
                "Institutional resident credits required",
                model.min_resident_milli,
                (v) => (model.min_resident_milli = v),
                { inputmode: "decimal" },
            ),
            field(
                "Final credits that must be institutional (optional)",
                model.min_final_resident_milli,
                (v) => (model.min_final_resident_milli = v),
                { inputmode: "decimal" },
            ),
            node("p", { class: "form-text" }, "For a rule such as “the last 30 credits must be earned here”. Institutional credits completed after the most recent transfer award count, by actual completion date. Missing dates require review."),
        );
        const more = node("details", { class: "audit-tree" }, node("summary", {}, "GPA & program length"));
        more.append(
            field(
                "Minimum cumulative GPA (optional)",
                model.min_cumulative_gpa_milli,
                (v) => (model.min_cumulative_gpa_milli = v),
            ),
            field(
                "Minimum overall GPA (optional)",
                model.min_overall_gpa_milli,
                (v) => (model.min_overall_gpa_milli = v),
            ),
            field("Expected length in months (optional)", model.length_months, (v) => (model.length_months = v), {
                type: "number",
                min: 1,
                max: 240,
            }),
        );
        inspector.append(more);
        const policies = node(
            "details",
            { class: "audit-tree", open: true },
            node("summary", {}, "Institutional audit policies"),
        );
        let orderingPolicy = null;
        for (const [key, choices] of Object.entries(policyChoices)) {
            const group = node(
                "fieldset",
                { class: "audit-policy" },
                node("legend", { class: "h6" }, policyLabels[key]),
            );
            if (key === "repeat_attempt_order") {
                orderingPolicy = group;
                group.hidden = model.policies.repeat_gpa !== "latest_eligible";
                group.append(
                    node(
                        "p",
                        { class: "form-text" },
                        "Academic-period ordering uses the retained instructional start date, so posting or correcting an older grade later does not make it the latest period. Completion-date ordering needs actual retained completion dates; missing dates stay unknown.",
                    ),
                );
            }
            for (const [value, label] of choices) {
                const input = node("input", {
                    type: "radio",
                    name: `policy-${key}`,
                    value,
                    checked: model.policies[key] === value,
                });
                input.addEventListener("change", () => {
                    model.policies[key] = value;
                    if (key === "repeat_gpa" && orderingPolicy) {
                        orderingPolicy.hidden = value !== "latest_eligible";
                    }
                });
                group.append(node("label", {}, input, " ", label));
            }
            policies.append(group);
        }
        policies.append(
            node(
                "p",
                { class: "form-text" },
                "Group sharing never authorizes counting an award twice in overall credit or GPA totals. Repeat policies remain separate. A waiver creates no credit or GPA; minimum reductions require separate approvals.",
            ),
        );
        inspector.append(policies);
        async function save() {
            return post(`/sis/degree-audits/${saved.id}/save/`, {
                revision: saved.revision,
                definition: normalDegree(model),
            });
        }
        async function attach(picks) {
            // Resolve all versions before mutating the draft, so a failed request cannot partially attach a selection.
            const resolved = await Promise.all(
                picks.map((p) =>
                    request(
                        p.version_id
                            ? `/sis/course-groups/${p.group_id}/versions/${p.version_id}/`
                            : `/sis/course-groups/${p.group_id}/`,
                    ),
                ),
            );
            picks.forEach((p, i) => {
                const existing = model.groups.find((g) => g.group_id === p.group_id);
                if (existing) existing.version_id = p.version_id;
                else model.groups.push({ group_id: p.group_id, version_id: p.version_id });
                details[p.group_id] = resolved[i];
            });
            render();
            status.textContent = "Selected library blocks attached to this degree draft. Other degrees are unchanged.";
        }
        function render() {
            const focusedLabel = cards.contains(document.activeElement) ? document.activeElement.textContent : null;
            cards.replaceChildren();
            if (!model.groups.length)
                cards.append(
                    node(
                        "p",
                        { class: "audit-empty" },
                        "Your degree starts here. Add published blocks from the library, then arrange them in the order students should see them.",
                    ),
                );
            model.groups.forEach((g, i) => {
                const item = details[g.group_id],
                    card = node("article", { class: "audit-rule-card" });
                card.append(
                    badge(
                        g.version_id
                            ? `Pinned version ${item?.version || ""}`
                            : "Working group draft · test before publishing",
                    ),
                    item ? groupTree(item) : node("p", {}, "Course group"),
                    actions(
                        button(`Move block ${i + 1} up`, () => {
                            move(model.groups, i, -1);
                            render();
                        }),
                        button(`Move block ${i + 1} down`, () => {
                            move(model.groups, i, 1);
                            render();
                        }),
                        button(
                            `Remove block ${i + 1}`,
                            () => {
                                model.groups.splice(i, 1);
                                render();
                            },
                            "btn-outline-secondary",
                        ),
                        button(`Edit block ${i + 1} in library`, async () =>
                            groupEditor(await request(`/sis/course-groups/${g.group_id}/`), restore),
                        ),
                    ),
                );
                card.append(
                    node(
                        "p",
                        { class: "form-text" },
                        "Replace a block explicitly from the library panel. Working drafts can be tested; choose a published version before publishing this degree.",
                    ),
                );
                draggable(card, { kind: "block", id: g.group_id });
                dropzone(card, async (data) => {
                    if (data.kind === "group") await attach([data]);
                    else if (data.kind === "block") {
                        const j = model.groups.findIndex((x) => x.group_id === data.id);
                        if (j >= 0) {
                            const [moving] = model.groups.splice(j, 1);
                            model.groups.splice(i, 0, moving);
                            render();
                        }
                    }
                });
                cards.append(card);
            });
            if (focusedLabel) {
                const target =
                    [...cards.querySelectorAll("button")].find((b) => b.textContent === focusedLabel) ||
                    cards.querySelector("button") ||
                    cards;
                target.tabIndex = target === cards ? -1 : target.tabIndex;
                target.focus({ preventScroll: true });
            }
        }
        dropzone(canvas, async (data) => {
            if (data.kind === "group" && data.group_id && data.version_id) await attach([data]);
        });
        async function groupSource(query = "", after = null, stack = []) {
            const data = await post("/sis/course-groups/page/", {
                published_only: false,
                ...(query ? { search: query } : {}),
                ...(after ? { after } : {}),
            });
            source.replaceChildren(
                node("h2", { class: "h5" }, "1 · Choose library blocks"),
                node(
                    "p",
                    { class: "form-text" },
                    "Choose a published version or a working draft for testing. Publication still requires a published version for every group.",
                ),
                search("Search library groups", query, (q) => groupSource(q)),
            );
            for (const g of data.items) {
                const card = node(
                        "details",
                        { class: "audit-source-card" },
                        node("summary", {}, g.published_name || g.name),
                    ),
                    versions = node("div", { class: "audit-version-list" });
                let loaded = false;
                card.append(versions);
                card.addEventListener("toggle", () => {
                    if (card.open && !loaded) {
                        loaded = true;
                        task(async () => {
                            try {
                                await groupVersions(g, versions);
                            } catch (error) {
                                loaded = false;
                                fail(error);
                            }
                        }, card);
                    }
                });
                source.append(card);
            }
            if (!data.items.length)
                source.append(
                    node(
                        "p",
                        {},
                        "No matching groups. Build a working group in the library; it can be tested before publication.",
                    ),
                    button("Build library groups", () => library("", null, [], restore)),
                );
            pager(source, data, after, stack, (a, s) => groupSource(query, a, s));
        }
        async function groupVersions(g, target, cursor = null, stack = []) {
            const data = await post(`/sis/course-groups/${g.id}/versions/`, cursor ? { cursor } : {}),
                selected = new Map();
            target.replaceChildren(
                button("Use working draft for testing", () => attach([{ group_id: g.id, version_id: null }])),
            );
            for (const v of data.items) {
                const pick = {
                        kind: "group",
                        group_id: g.id,
                        version_id: v.version_id,
                    },
                    card = node(
                        "div",
                        { class: "audit-version-card" },
                        checkbox(`Version ${v.version} · ${v.definition.name} · ${count(v.definition)}`, (on) =>
                            on ? selected.set(v.version_id, pick) : selected.delete(v.version_id),
                        ),
                    );
                draggable(card, pick);
                target.append(card);
            }
            target.append(
                button("Add checked blocks", async () => {
                    if (!selected.size) throw new Error("Check a published group version first.");
                    if (selected.size > 1) throw new Error("Choose one version of this group for the degree.");
                    await attach([...selected.values()]);
                    selected.clear();
                    target.querySelectorAll('input[type="checkbox"]').forEach((el) => (el.checked = false));
                }),
            );
            pager(target, data, cursor, stack, (a, s) => groupVersions(g, target, a, s), "next_cursor");
        }
        render();
        groupSource().catch(fail);
    }
    function legacy(saved) {
        const body = screen("Move existing draft groups into the library");
        body.append(
            node(
                "p",
                {},
                "This working draft contains embedded groups from the earlier builder. Move them into independent library drafts before composing new degree requirements. Published history remains unchanged; this step publishes nothing.",
            ),
            degreeTree(saved),
            actions(
                button(
                    "Move draft groups into the library",
                    async () =>
                        degreeEditor(
                            await post(`/sis/degree-audits/${saved.id}/reuse-groups/`, {
                                revision: saved.revision,
                            }),
                        ),
                    "btn-primary",
                ),
                button("Back to requirement drafts", () => launch(saved.program_id)),
            ),
        );
    }
    function preview(item, kind, back) {
        const body = screen("Requirements preview");
        body.append(kind === "group" ? groupTree(item) : degreeTree(item), button("Back to builder", back));
    }
    function reasonScreen(kind, saved, back, directory) {
        const body = screen(
            kind === "group"
                ? "Review course group publication"
                : saved.specialization_id
                  ? "Review specialization publication"
                  : "Review degree publication",
        );
        let reason = "";
        body.append(
            node(
                "p",
                {},
                "Review saves no publication until you confirm the exact definition. Published versions are retained; later changes create new versions.",
            ),
            field("Reason for publication", "", (v) => (reason = v), {
                maxlength: 1000,
            }),
            actions(
                button(
                    "Prepare publication",
                    async function prepare() {
                        const path =
                                kind === "group"
                                    ? `/sis/course-groups/${saved.id}/`
                                    : `/sis/degree-audits/${saved.id}/`,
                            reviewed = await post(`${path}review/`, { reason });
                        const content = screen("Confirm reviewed publication");
                        content.append(
                            kind === "group" ? groupTree(reviewed) : degreeTree(reviewed),
                            ...(kind === "group"
                                ? []
                                : [
                                      node(
                                          "p",
                                          { class: "alert alert-info", role: "status" },
                                          reviewed.program_publication
                                              ? `Linked program: ${reviewed.program_publication.definition.code} — ${reviewed.program_publication.definition.title}. These requirements retain this exact published program revision.`
                                              : "No program definition is published for this academic year. This requirement version will have no inferred program-publication link.",
                                      ),
                                  ]),
                            node(
                                "p",
                                { class: "form-text" },
                                "Confirm within 20 minutes, or refresh this review. Publication takes effect when you confirm it.",
                            ),
                            node("p", {}, `Reason: ${reviewed.reason}`),
                            actions(
                                button(
                                    "Publish reviewed version",
                                    async () => {
                                        await post(`${path}publish/`, {
                                            review_token: reviewed.review_token,
                                        });
                                        await history(kind, saved.id, saved.program_id, directory);
                                    },
                                    "btn-primary",
                                ),
                                button("Refresh publication review", prepare),
                                button("Back to builder", back),
                            ),
                        );
                    },
                    "btn-primary",
                ),
                button("Back to builder", back),
            ),
        );
    }
    async function history(kind, id, program, back, cursor = null, stack = []) {
        const pendingView = screen("Published requirement versions");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const base = kind === "group" ? `/sis/course-groups/${id}/` : `/sis/degree-audits/${id}/`,
            result = await post(`${base}versions/`, cursor ? { cursor } : {});
        if (!pendingView.isConnected) return;
        const body = screen("Published requirement versions");
        if (ui.historyChecks && ['sis:catalog:manage', 'sis:history:verify', 'sis:audit:read'].every(key => ui.can(key))) {
            body.append(actions(ui.historyChecks().publicationAction(kind === 'group' ? 'group' : 'curriculum', id,
                () => history(kind, id, program, back, cursor, stack), close)));
        }
        body.append(
            node(
                "p",
                {},
                "Retained versions preserve the original requirements. Editing a working draft never rewrites these publications.",
            ),
        );
        for (const row of result.items)
            body.append(
                node(
                    "article",
                    { class: "audit-library-card" },
                    node("h2", { class: "h5" }, `Version ${row.version} · ${row.definition.name}`),
                    actions(
                        button(`Inspect version ${row.version}`, async () =>
                            preview(await request(`${base}versions/${row.version_id}/`), kind, () =>
                                history(kind, id, program, back, cursor, stack),
                            ),
                        ),
                        kind === "degree" && ui.can("sis:student:read")
                            ? button(`Test version ${row.version} with a student`, () =>
                                  auditTrial(
                                      { id, program_id: program, context: row.context },
                                      null,
                                      () => history(kind, id, program, back, cursor, stack),
                                      {
                                          student: null,
                                          pursuit: null,
                                          drafts: false,
                                          source: "publication",
                                          publication: row,
                                      },
                                  ),
                              )
                            : null,
                        kind === "degree"
                            ? button(`Clone version ${row.version} to another academic year`, () =>
                                  years(program, {
                                      id,
                                      version: row.version_id,
                                      specialization_id: row.specialization_id,
                                  }),
                              )
                            : null,
                    ),
                ),
            );
        if (!result.items.length) body.append(node("p", {}, "No published versions yet."));
        pager(body, result, cursor, stack, (a, s) => history(kind, id, program, back, a, s), "next_cursor");
        body.append(button("Back", back));
    }
    const pursuitLabel = (p) => `${p.program_code} · ${p.program_title} · Entry ${p.entry_term_code} · ${p.status}`;
    function workReference(operation) {
        return node("p", { class: "text-break" }, ui.academicWorkLabels.receipt_reference, " ",
            node("code", { class: "text-reset" }, operation));
    }
    async function readWorkReceipt(base, operation, { receiving, credit, action, target, ids }) {
        const grouped = !credit;
        const result = await post(base + (grouped ? "reuse" : credit) + "/receipt/", {
            operation_id: operation, ...(grouped ? { assignment_id: receiving } : {}),
        });
        const saved = result?.receipt;
        if (!saved) throw new Error(ui.academicWorkLabels.receipt_missing);
        if (saved.student_id !== studentFromPath(base) || !decisionId(saved.target?.id)
            || (receiving && saved.target.id !== receiving) || (target && saved.target.id !== target)) {
            denyStudentContext(dialog);
            throw Object.assign(new Error(ui.recoveryLabels.denied), { status: 403 });
        }
        const items = saved.items;
        if (saved.operation_id !== operation || saved.grouped !== grouped
            || !Array.isArray(items) || !items.length || items.length > (grouped ? 20 : 1)
            || items.some((row, index) => !decisionId(row?.credit_id) || row.assignment_id !== saved.target.id
                || (credit && row.credit_id !== credit) || (index && row.credit_id <= items[index - 1].credit_id)
                || (grouped && row.action !== "approve_reuse") || (action && row.action !== action)
                || !Object.hasOwn(ui.academicWorkLabels.receipt_actions, row.action)
                || typeof row.applies_now !== "boolean" || !Number.isSafeInteger(row.version) || row.version < 1
                || typeof row.course_code !== "string" || typeof row.course_title !== "string"
                || !Number.isFinite(Date.parse(row.recorded_at)))
            || (ids && (ids.size !== items.length || items.some(row => !ids.has(row.credit_id))))) {
            throw new Error(ui.academicWorkLabels.receipt_missing);
        }
        return saved;
    }
    function workReceiptFinder(body, base, scope, back) {
        const labels = ui.academicWorkLabels;
        body.append(window.privateReceiptFinder({
            node, task, body, labels: scope.credit ? labels : { ...labels, receipt_find: labels.group_find },
            read: operation => readWorkReceipt(base, operation, scope),
            show: saved => {
                if (!workActive(body)) return;
                const view = screen(labels.receipt_title);
                const heading = node("h2", { tabindex: "-1" }, pursuitLabel(saved.target));
                view.append(heading, workReference(saved.operation_id), node("p", {}, labels.receipt_labels));
                for (const item of saved.items) {
                    view.append(node("section", { class: "record-section" },
                        node("h3", {}, item.course_code + " · " + item.course_title),
                        node("p", {}, labels.receipt_actions[item.action] + " · " + item.recorded_at),
                        node("p", {}, item.applies_now ? labels.receipt_applies : labels.receipt_excluded)));
                }
                view.append(button(labels.receipt_back, () => back()));
                heading.focus();
            },
        }));
    }

    async function workPursuits(student, receiving, back, after = null, stack = [], state = null) {
        const pendingView = screen("Work attribution & reuse", "REGISTRAR REVIEW");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        state ||= { selected: new Map(), reason: "", backLabel: "Back to requirements" };
        const base = `/sis/students/${student}/academic-work-pursuits/`;
        const data = await decisions.guard(pendingView, () => post(base, { assignment_id: receiving, ...(after ? { after } : {}) }));
        if (!workActive(pendingView)) return;
        if (data?.student_id !== student || data.after !== after || data.receiving?.id !== receiving
            || !Array.isArray(data.items)) return denyStudentContext(dialog);
        const body = screen("Work attribution & reuse", "REGISTRAR REVIEW");
        body.append(node("p", {}, "Each academic record belongs to one program pursuit. Earlier coursework can support another pursuit only after a separate reuse approval. Attribution and reuse do not change grades, earned credits, bills or the original record."));
        const canApprove = data.receiving?.status === "active";
        if (data.receiving) body.append(node("h2", {}, `Receiving pursuit: ${pursuitLabel(data.receiving)}`));
        if (!canApprove) body.append(node("p", { class: "alert alert-info", role: "status" },
            "This receiving pursuit is closed. Existing decisions remain available; new reuse approvals require an active pursuit."));
        const restore = () => workPursuits(student, receiving, back, after, stack, state);
        workReceiptFinder(body, base, { receiving }, restore);
        const selection = node("section", { class: "record-section", "aria-label": "Selected earlier coursework" });
        const selectionStatus = node("p", { role: "status", "aria-live": "polite" });
        const selectedRows = node("div");
        const reviewSelected = button("Review selected coursework", () => reuseReason(base, receiving, state, restore), "btn-primary");
        const controls = new Map();
        function renderSelection() {
            selectionStatus.textContent = `${state.selected.size} of 20 records selected for reuse.`;
            reviewSelected.disabled = !canApprove || !state.selected.size;
            selectedRows.replaceChildren(...[...state.selected.values()].map(work =>
                node("p", {}, `${work.course_code} · ${work.course_title} `,
                    button(`Remove ${work.course_code} from selection`, async () => {
                        state.selected.delete(work.id);
                        if (controls.has(work.id)) controls.get(work.id).checked = false;
                        renderSelection();
                        selectionStatus.tabIndex = -1;
                        selectionStatus.focus();
                    }, "btn-link"))));
        }
        selection.append(node("h2", {}, "Review several records together"),
            node("p", { class: "form-text" }, "Select up to 20 records across pages. One reason and confirmation approves the selected records together. Records without an original pursuit need attribution first."),
            selectionStatus, selectedRows, reviewSelected);
        body.append(selection);
        if (!data.items.length) body.append(node("p", {}, "No current academic work on this page."));
        for (const work of data.items) {
            const card = node("section", { class: "record-section" },
                node("h2", {}, `${work.course_code} · ${work.course_title}`),
                node("p", {}, `${work.credit_type} · ${work.term_code || "Term not recorded"}`),
                node("p", {}, work.owner ? `Belongs to ${pursuitLabel(work.owner)}` : "Pursuit not recorded. Review source evidence before assigning it."));
            card.append(button("Attribution & reuse history", () => scopeHistory(student, base, work, restore)));
            if (work.transfer_required) {
                state.selected.delete(work.id);
                card.append(node("p", { class: "alert alert-info" }, ui.graduationLabels.transfer_required));
                if (work.reuse_assignment_ids.includes(receiving)) card.append(button("Revoke reuse for this pursuit",
                    () => scopeReason(base, work, "revoke_reuse", receiving, restore)));
            } else if (!work.owner) {
                card.append(button("Attribute this work", () => scopeTarget(student, base, work, "attribute", restore)));
            } else {
                card.append(button("Correct attribution", () => scopeTarget(student, base, work, "correct_attribution", restore)));
                if (work.owner.id !== receiving) {
                    const reused = work.reuse_assignment_ids.includes(receiving);
                    if (!reused && canApprove) {
                        const check = node("input", { type: "checkbox", class: "form-check-input", id: `reuse-${work.id}` });
                        check.checked = state.selected.has(work.id);
                        check.addEventListener("change", () => {
                            if (check.checked && !state.selected.has(work.id) && state.selected.size >= 20) {
                                check.checked = false;
                                fail(new Error("Choose at most 20 records for one review."));
                                return;
                            }
                            if (check.checked) state.selected.set(work.id, work);
                            else state.selected.delete(work.id);
                            renderSelection();
                        });
                        controls.set(work.id, check);
                        card.append(node("div", { class: "form-check mb-3" }, check,
                            node("label", { class: "form-check-label", for: check.id }, `Select ${work.course_code} · ${work.course_title} for reuse`)));
                    }
                    if (reused || canApprove) card.append(button(reused ? "Revoke reuse for this pursuit" : "Approve reuse for this pursuit",
                        () => scopeReason(base, work, reused ? "revoke_reuse" : "approve_reuse", receiving, restore)));
                } else card.append(node("p", { class: "form-text" }, "This work belongs to the pursuit you opened."));
            }
            body.append(card);
        }
        renderSelection();
        pager(body, data, after, stack, (a, st) => workPursuits(student, receiving, back, a, st, state), "next_after");
        body.append(button(state.backLabel, back));
        return body;
    }

    async function scopeHistory(student, base, work, back, cursor = null, stack = []) {
        const origin = dialog, requestId = ++scopeHistoryRequest;
        let data;
        try {
            data = await post(`${base}${work.id}/history/`, cursor ? { cursor } : {});
        } catch (error) {
            if (dialog === origin && origin?.isConnected && requestId === scopeHistoryRequest) throw error;
            return;
        }
        if (dialog !== origin || !origin?.isConnected || requestId !== scopeHistoryRequest) return;
        if (data?.student_id !== student || data.credit_id !== work.id || data.cursor !== cursor
            || !Array.isArray(data.items) || (data.next_cursor !== null
                && (typeof data.next_cursor !== "string" || !data.next_cursor
                    || data.next_cursor === cursor || stack.includes(data.next_cursor)))) return denyStudentContext(origin);
        const body = screen("Attribution & reuse history", "REGISTRAR DECISION HISTORY");
        body.append(node("h2", {}, `${work.course_code} · ${work.course_title}`),
            node("p", {}, "Recorded attribution, corrections, reuse approvals and revocations remain here. This view does not include protected reasons or staff identities. Earlier decisions that were never recorded cannot be reconstructed."),
            node("p", { class: "form-text" }, "Program names, entry terms and status identify the current pursuit records. They are not labels captured when each decision was made."));
        workReceiptFinder(body, base, { credit: work.id }, back);
        const labels = ui.academicWorkLabels.receipt_actions;
        if (data.through_version) body.append(node("p", { class: "form-text" },
            `Showing recorded decisions through decision ${data.through_version}. Refresh to include later decisions.`));
        for (const item of data.items) body.append(node("article", { class: "audit-library-card" },
            node("h3", { class: "h5" }, `Decision ${item.version} · ${labels[item.action] || "Recorded decision"}`),
            node("p", {}, `Pursuit: ${pursuitLabel(item.pursuit)}`),
            node("p", {}, `Effective ${item.effective_at || "time not recorded"}. Recorded ${item.recorded_at}.`)));
        if (!data.items.length) body.append(node("p", { role: "status" },
            "No pursuit decisions have been recorded for this current academic record. Attribution requires institutional evidence."));
        pager(body, data, cursor, stack, (next, previous) => scopeHistory(student, base, work, back, next, previous), "next_cursor");
        body.append(actions(button("Refresh decision history", () => scopeHistory(student, base, work, back)),
            button("Back to work selection", back)));
    }

    async function reuseReason(base, receiving, state, back) {
        const body = screen("Review selected coursework", "REGISTRAR REUSE APPROVAL");
        const reason = node("textarea", { id: "reuse-selection-reason", class: "form-control", required: true, maxlength: "1000", rows: "4" });
        reason.value = state.reason;
        let reviewVersion = 0;
        reason.addEventListener("input", () => { state.reason = reason.value; reviewVersion++; });
        const form = node("form", {},
            node("p", {}, `${state.selected.size} selected records. These approvals allow the records to be considered for this pursuit. Published requirements and grade rules still determine what counts.`),
            ...[...state.selected.values()].map(work => node("p", {}, `${work.course_code} · ${work.course_title}`)),
            node("label", { for: reason.id, class: "form-label" }, "Reason and evidence for the selected coursework"), reason);
        const submit = node("button", { type: "submit", class: "btn btn-primary mt-3" }, "Review reuse approvals");
        form.append(submit);
        form.addEventListener("submit", event => {
            event.preventDefault();
            task(async () => {
                try {
                    if (!workActive(body) || !form.reportValidity()) return;
                    const entered = reason.value, selectedVersion = ++reviewVersion;
                    state.reason = entered;
                    const ids = new Set(state.selected.keys());
                    const reviewed = await decisions.guard(body, () => post(`${base}reuse/review/`, { assignment_id: receiving,
                        credit_ids: [...ids], reason: entered }));
                    if (!workActive(body) || selectedVersion !== reviewVersion) return;
                    if (!decisionId(reviewed?.operation_id) || reviewed.target?.id !== receiving
                        || !Array.isArray(reviewed.items) || reviewed.items.length !== ids.size
                        || new Set(reviewed.items.map(row => row?.id)).size !== ids.size
                        || reviewed.items.some(row => !ids.has(row?.id))) return denyStudentContext(dialog);
                    const reviewBody = screen("Confirm selected coursework", "REVIEWED REUSE APPROVALS");
                    reviewBody.append(node("h2", {}, `Receiving pursuit: ${pursuitLabel(reviewed.target)}`),
                        node("p", {}, entered),
                        node("p", { class: "form-text" }, "Confirmation records all selected approvals together. The original pursuits, grades, credits and charges remain intact. If any reviewed record changed, the whole selection needs another review."));
                    for (const item of reviewed.items) reviewBody.append(node("section", { class: "record-section" },
                        node("h3", {}, `${item.course_code} · ${item.course_title}`),
                        node("p", {}, `${item.credit_type} · ${item.term_code || "Term not recorded"}`),
                        node("p", {}, `Original pursuit: ${pursuitLabel(item.owner)}`)));
                    const revise = button("Revise reason", () => reuseReason(base, receiving, state, back));
                    const selection = button("Change work selection", back);
                    reviewBody.append(workReference(reviewed.operation_id),
                        node("p", {}, ui.academicWorkLabels.receipt_keep), actions(revise, selection));
                    decisions.mount(reviewBody, {
                        label: "Confirm selected reuse approvals", revise: [revise, selection],
                        checkSaved: {
                            label: ui.academicWorkLabels.receipt_check, failed: ui.academicWorkLabels.receipt_missing,
                            read: async () => {
                                const saved = await readWorkReceipt(base, reviewed.operation_id, { receiving, ids });
                                return { approved: saved.items.length };
                            },
                        },
                        commit: async () => {
                            const result = await post(`${base}reuse/commit/`, { review_token: reviewed.review_token });
                            if (result.operation_id !== reviewed.operation_id || result.assignment_id !== receiving
                                || result.approved !== ids.size) throw new Error(ui.academicWorkLabels.receipt_missing);
                            return result;
                        },
                        saved: async result => {
                            state.selected.clear();
                            state.reason = "";
                            const restored = await back();
                            if (restored && workActive(restored)) restored.prepend(
                                node("p", { class: "alert alert-success", role: "status" }, `${result.approved} reuse approvals recorded.`));
                        },
                    });
                } catch (error) { fail(error); }
            }, submit);
        });
        body.append(form, button("Back to work selection", back));
    }
    async function scopeTarget(student, base, work, action, back, after = null, stack = []) {
        const pendingView = screen(action === "attribute" ? "Choose the original pursuit" : "Correct the original pursuit", "WORK ATTRIBUTION");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const data = await decisions.guard(pendingView, () => post(`${base}pursuits/`, after ? { after } : {}));
        if (!workActive(pendingView)) return;
        if (data?.student_id !== student || data.after !== after || !Array.isArray(data.items)) {
            return denyStudentContext(dialog);
        }
        const body = screen(action === "attribute" ? "Choose the original pursuit" : "Correct the original pursuit", "WORK ATTRIBUTION");
        body.append(node("p", {}, `${work.course_code} · ${work.course_title}`),
            node("p", {}, "Use the student's academic evidence to choose the pursuit this record belongs to. Closed and completed pursuits remain available. Today's primary program is not evidence of earlier ownership."));
        for (const p of data.items.filter((p) => p.id !== work.owner?.id)) {
            body.append(node("section", { class: "record-section" }, node("h2", {}, pursuitLabel(p)),
                button("Choose this pursuit", () => scopeReason(base, work, action, p.id, back))));
        }
        pager(body, data, after, stack, (a, st) => scopeTarget(student, base, work, action, back, a, st), "next_after");
        body.append(button("Back to work attribution", back));
    }
    async function scopeReason(base, work, action, assignment, back, savedReason = "") {
        const labels = { attribute: "Attribute work", correct_attribution: "Correct attribution",
            approve_reuse: "Approve reuse", revoke_reuse: "Revoke reuse" };
        const body = screen(labels[action], "REASONED ACADEMIC DECISION");
        const reason = node("textarea", { id: "work-pursuit-reason", class: "form-control", required: true, maxlength: "1000", rows: "4" });
        reason.value = savedReason;
        let reviewVersion = 0;
        reason.addEventListener('input', () => { reviewVersion++; });
        const form = node("form", {}, node("p", {}, `${work.course_code} · ${work.course_title}`),
            node("label", { for: "work-pursuit-reason", class: "form-label" }, "Reason and supporting evidence"), reason);
        const submit = node("button", { type: "submit", class: "btn btn-primary mt-3" }, "Review decision");
        form.append(submit);
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            task(async () => {
                try {
                    if (!workActive(body) || !form.reportValidity()) return;
                    const entered = reason.value, selectedVersion = ++reviewVersion;
                    const review = await decisions.guard(body, () => post(`${base}${work.id}/review/`, { action, assignment_id: assignment, reason: entered }));
                    if (!workActive(body) || selectedVersion !== reviewVersion) return;
                    if (!decisionId(review?.operation_id) || review.credit_id !== work.id
                        || review.action !== action || review.target?.id !== assignment) return denyStudentContext(dialog);
                    const reviewBody = screen("Review academic-work decision", "CONFIRM PURSUIT APPLICABILITY");
                    reviewBody.append(node("h2", {}, `${review.course_code} · ${review.course_title}`),
                        node("p", {}, `${labels[action]}: ${pursuitLabel(review.target)}`),
                        node("p", {}, entered),
                        node("p", { class: "form-text" }, "This records a new decision and retains earlier facts. Reuse affects future prerequisite checks and audits; it does not register, charge, or award the course again."));
                    const revise = button("Change review", () => scopeReason(base, work, action, assignment, back, entered));
                    const cancel = button("Cancel", back);
                    reviewBody.append(workReference(review.operation_id),
                        node("p", {}, ui.academicWorkLabels.receipt_keep), actions(revise, cancel));
                    decisions.mount(reviewBody, { label: "Confirm reviewed decision", revise: [revise, cancel],
                        checkSaved: {
                            label: ui.academicWorkLabels.receipt_check, failed: ui.academicWorkLabels.receipt_missing,
                            read: () => readWorkReceipt(base, review.operation_id, { credit: work.id, action, target: assignment }),
                        },
                        commit: async () => {
                            const result = await post(`${base}${work.id}/commit/`, { review_token: review.review_token });
                            if (result.operation_id !== review.operation_id) throw new Error(ui.academicWorkLabels.receipt_missing);
                            return result;
                        },
                        saved: back });
                } catch (error) { fail(error); }
            }, submit);
        });
        body.append(form, button("Back to work attribution", back));
    }
    function recordedProgress(student, pursuit, back, recordId = null, source = undefined) {
        const base = `/sis/students/${student}/programs/${pursuit}/degree-requirements/`;
        const target = screen("Recorded progress reviews");
        const canCheck = ['sis:history:verify', 'sis:audit:read', 'sis:student:read', 'sis:degree-audit:record']
            .every(permission => ui.can?.(permission));
        const reopen = (id, originalPage) => studentEntry(student, () =>
            recordedProgress(student, pursuit, back, id, originalPage));
        const records = window.createRecordedDegreeProgress({
            node, request, student, pursuit, labels: ui.historyCheckLabels, decisionLabels: exceptionLabels,
            currentProgressPath: base + "combined/",
            exceptions: ui.graduationLabels?.evaluation_summary?.exceptions,
            readLabels: ui.recordedProgressReadLabels,
            onDecision: (root, controls) => { exceptionDecision = { root, controls }; },
            checkHistory: canCheck ? (id, originalPage) => {
                close();
                return ui.historyChecks().open('progress', id, () => reopen(id, originalPage), { studentId: student });
            } : null,
            graduation: ui.can?.('sis:student:read') && ui.can?.('sis:graduation:review') && ui.graduationFromProgress
                ? {
                    label: ui.graduationLabels.use_recorded_progress,
                    open: (saved, originalPage) => {
                        if (decisionPending()) return;
                        close();
                        return ui.graduationFromProgress(student, pursuit, saved, () =>
                            reopen(saved.id, originalPage));
                    },
                }
                : null,
        }, base + "records/", true);
        target.append(button("Back to requirements", back), records.element);
        return records.start(recordId, source);
    }

    let degreeReadRecovery = null;
    function degreeReads() {
        return degreeReadRecovery ??= window.createStudentDegreeReads({ node, screen, request, post, task,
            active: workActive, deny: () => denyStudentContext(dialog), onError: fail });
    }
    function studentRequirements(studentId, assignmentId, back) {
        const base = `/sis/students/${studentId}/programs/${assignmentId}/degree-requirements/`;
        return degreeReads().open(base, async () => { close(); return back(); },
            data => renderStudentRequirements(studentId, assignmentId, back, data));
    }
    function renderStudentRequirements(studentId, assignmentId, back, data) {
        const base = `/sis/students/${studentId}/programs/${assignmentId}/degree-requirements/`;
        const body = screen("Student degree requirements", "RETAINED PROGRAM REQUIREMENTS");
        const sourceButton = (...args) => degreeReads().button(body, ...args);
        const restore = () => studentRequirements(studentId, assignmentId, back);
        body.append(
            node(
                "p",
                {},
                "This is the published baseline selected for this program pursuit. Preview with approvals to see the combined requirements, or open Student exceptions to review approvals. This view does not calculate completion or degree eligibility.",
            ),
        );
        if (data.cohort_changed)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "The matriculation cohort changed after this selection. The retained requirements remain in place until an authorized registrar reviews a new assignment.",
                ),
            );
        if (data.selection) {
            body.append(
                node(
                    "p",
                    {},
                    `${data.requirements.context.program_title} · ${data.requirements.context.academic_year_code} · Version ${data.requirements.version}`,
                ),
                node(
                    "p",
                    {},
                    `Pursuit began ${data.selection.pursuit_started_on}. Anticipated completion: ${data.anticipated_completion_on || "Not specified; program length is unknown"}.`,
                ),
                degreeTree(data.requirements),
            );
        } else
            body.append(
                node(
                    "div",
                    { class: "audit-empty" },
                    "No published requirements have been assigned to this program. Publishing a degree does not automatically assign requirements to existing students.",
                ),
            );
        body.append(
            actions(
                sourceButton("Degree progress", () => degreeProgress(base, restore), "btn-primary"),
                sourceButton("Recorded progress reviews", () => recordedProgress(studentId, assignmentId, restore)),
                ui.can?.("sis:student:read")
                    ? sourceButton("Combined curriculum progress", () => combinedProgress(base, restore))
                    : null,
                sourceButton("Academic work", () => academicWork(base, restore)),
                ui.can?.("sis:academic-work:scope") && ui.can?.("sis:student:read")
                    ? sourceButton("Work attribution & reuse", () => workPursuits(studentId, assignmentId, restore))
                    : null,
                sourceButton("Credits & GPA", () => academicCalculations(base, restore)),
                sourceButton("Review course placement", () => groupAllocation(base, restore)),
                sourceButton("Assignment history", () => studentHistory(base, restore, { person: data.person_id, program: data.scope.program_id })),
                ['sis:history:verify', 'sis:audit:read', 'sis:student:read', 'sis:degree-audit:assign']
                    .every(permission => ui.can?.(permission))
                    ? sourceButton(ui.historyCheckLabels.check_requirements, () => {
                        close();
                        ui.historyChecks().open('requirements', assignmentId, restore, { studentId });
                    }) : null,
                data.selection
                    ? sourceButton("Preview with approvals", () =>
                          adjustedRequirements(
                              base.replace("degree-requirements/", "degree-adjustments/"),
                              restore,
                              true,
                              "Back to degree requirements",
                          ),
                      )
                    : null,
                data.selection
                    ? sourceButton("Student exceptions", () => studentExceptions(studentId, assignmentId, restore))
                    : null,
                ui.can?.("sis:degree-audit:assign") && ui.can?.("sis:student:read") && data.scope.status === "active"
                    ? sourceButton("Assign published requirements", () => studentChoices(base, data, restore), "btn-primary")
                    : null,
                sourceButton("Back to student", async () => {
                    close();
                    await back();
                }),
            ),
        );
        if (ui.can?.("sis:degree-audit:assign") && ui.can?.("sis:student:read") && data.selection) {
            studentChoices(base, data, restore, body);
        }
        return body;
    }
    const degreeMinimumLabels = {
        min_credits_milli: "Total earned credits",
        min_resident_milli: "Resident credits (institutional origin)",
        min_cumulative_gpa_milli: "Cumulative GPA",
        min_overall_gpa_milli: "Overall GPA",
        min_final_resident_milli: "Final credits earned here",
    };
    const degreeMinimumStatuses = {
        satisfied: "Minimum met",
        below_minimum: "Below minimum",
        unknown: "Needs review",
        not_required: "No minimum required",
    };
    let specializationProgressRecovery = null;
    async function degreeProgress(base, back) {
        if (/\/specializations\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/requirements\/$/.test(base)) {
            specializationProgressRecovery ??= window.createSpecializationProgressRead({ node, screen, post, button,
                active: workActive, deny: () => denyStudentContext(dialog), render: renderDegreeProgress });
            return specializationProgressRecovery.open(base, back);
        }
        const data = await post(`${base}progress/`, {});
        renderDegreeProgress(base, back, data);
    }
    async function combinedProgress(base, back) {
        const data = await post(`${base}combined/`, {});
        renderCombinedProgress(base, back, data);
    }
    function renderCombinedProgress(base, back, data, trial = null) {
        const body = screen(
            trial ? "Temporary combined audit result" : "Combined curriculum progress",
            trial ? "RUNTIME AUDIT TEST · NOT SAVED" : "DEGREE & SELECTED SPECIALIZATIONS",
        );
        const restore = () => renderCombinedProgress(base, back, data, trial);
        restore.refresh = trial ? trial.run : () => combinedProgress(base, back);
        restore.groupReturnLabel = "Back to combined progress";
        body.append(
            node(
                "p",
                {},
                trial
                    ? data.exception_mode === "assigned_publications"
                        ? "Temporary test of the student's exact assigned publications, including approved exceptions and course routes under the retained program sharing policy. No result or academic change is saved; this is not a graduation decision."
                        : "Temporary test of the chosen degree and specialization sources. Component sharing is an explicit test assumption. No student-specific exceptions or course routes apply. No result, publication, specialization selection or assignment is saved; this is not a graduation decision."
                    : "Review the selected degree and specializations together using their retained requirements and program sharing policy. This checks current work; it saves no academic result or graduation decision.",
            ),
            actions(
                button(trial ? "Run combined test again" : "Refresh combined review", restore.refresh),
                button(trial ? "Back to test setup" : "Back to degree requirements", trial ? trial.setup : back),
            ),
        );
        if (trial) body.append(node("p", { class: "audit-status" }, trial.student));
        // One PDF covers every tested component; it is marked as a test and saves nothing.
        if (trial?.pdf && data.status === "review" && data.components?.some((part) => part.progress?.report))
            body.append(node("p", { class: "degree-audit-note degree-audit-note--test", "data-degree-audit-test": "" },
                node("strong", {}, ui.degreeAuditLabels?.test_notice ?? "Test audit — not a student record."),
                " ", button(ui.degreeAuditLabels?.download_pdf ?? "Download PDF", async () => trial.pdf(), "btn-sm btn-primary ms-2")));
        if (data.status !== "review") {
            const issues = {
                cohort_changed:
                    "The cohort changed. Review the degree and specialization assignments before running a combined review.",
                program_publication_unknown:
                    "A component has no matching retained program publication. Ask the registrar to review its assignment.",
                sharing_policy_unknown:
                    "Course sharing was not recorded in this earlier program publication. Ask the registrar to review the retained curriculum; today's setting cannot replace it.",
                component_selection_missing: "Review the pursuit’s major/minor selections against its retained program type requirements.",
                specialization_requirements_missing:
                    "Each selected specialization needs an assigned requirements publication before a combined review.",
                component_routing_changed:
                    "Curriculum assignments changed after a course routing approval. Review or revoke that approval in Course routing before running the combined review.",
                component_inputs_need_review:
                    "At least one component has unsupported or unresolved requirement inputs. No combined placement or partial component results are shown.",
            };
            const messages =
                data.status === "needs_selection"
                    ? ["Assign published degree requirements before running a combined review."]
                    : data.status === "limited"
                      ? [
                            "The combined review reached its work limit. No partial totals or placements are shown. Ask the registrar to arrange a controlled review.",
                        ]
                      : data.status === "inconsistent"
                        ? ["The academic inputs or source definitions could not be verified. No partial results are shown. Review the records and selected sources before trying again."]
                        : (data.issues || []).map(
                              (code) => issues[code] || "The selected curriculum needs registrar review.",
                          );
            for (const message of messages)
                body.append(node("p", { role: "status", class: "alert alert-info" }, message));
            return;
        }
        body.append(
            node(
                "h2",
                {},
                data.outcome === "feasible"
                    ? "A combined course-group placement was found"
                    : "No complete combined placement was found",
            ),
            node(
                "p",
                { role: "status" },
                data.outcome === "feasible"
                    ? "The proposed placements satisfy the supplied group constraints across all components. General minimums and remaining institutional conditions still need review."
                    : "The joint search could not satisfy every component with the available eligible work. No partial placements are presented as completed requirements.",
            ),
            node(
                "p",
                {},
                data.sharing === "multiple_components"
                    ? `${trial && data.sharing_source !== "published_program" ? "Test assumption" : "Published sharing policy"}: a completed course may satisfy more than one component.`
                    : `${trial && data.sharing_source !== "published_program" ? "Test assumption" : "Published sharing policy"}: a completed course may apply to one component.`,
            ),
            node(
                "p",
                {},
                trial
                    ? "Each tested source keeps its own group, grading and repeat policies. Overall credit and GPA figures are not added across components. Review the listed draft revisions or exact publications before changing curriculum."
                    : "Each component keeps its own group, grading and repeat policies. Overall credit and GPA figures are not added across components. Degree-specific approvals stay with the degree; pursuit-wide course waivers also apply to specializations. Specialization-specific approvals and reviewed course routes apply to their retained assignments.",
            ),
            node(
                "p",
                {},
                `${data.current_record_count} current academic records checked once against available sources.`,
            ),
        );
        const competition = window.createCurriculumCompetition({ node, button }, data, (componentIndex, groupIndex) => {
            const progress = data.components[componentIndex].progress;
            groupPlacementDetails(
                { ...progress.allocation, context: progress.context, mode: progress.mode },
                progress.allocation.groups[groupIndex],
                restore,
            );
        });
        if (competition) body.append(competition);
        // One unofficial PDF of the degree and every selected specialization from the same combined read.
        if (!trial && window.createCombinedDegreeAuditPdfLink && data.components?.some((part) => part.progress?.report)
            && /^\/sis\/students\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/programs\/[0-7][0-9A-HJKMNP-TV-Z]{25}\/degree-requirements\/$/.test(base || ""))
            body.append(window.createCombinedDegreeAuditPdfLink(`${base}combined/pdf/`));
        const cards = node("div", { class: "audit-library-grid" });
        for (const component of data.components) {
            const progress = component.progress,
                context = progress.context;
            const label = component.kind === "degree" ? "Degree" : `${componentType(context.specialization)} ${context.specialization.code}`;
            const card = node(
                "article",
                { class: "audit-card" },
                node("h2", { class: "h4" }, label),
                node("h3", { class: "h5" }, context.name),
                context.program_ownership ? node('p', { class: 'form-text' }, window.curriculumOrganizationText(context.program_ownership)) : null,
                context.specialization ? node("p", { class: "form-text" }, window.curriculumOrganizationText(context.specialization)) : null,
                context.specialization ? node("p", { class: "form-text" }, window.curriculumMajorText(context.specialization)) : null,
                node(
                    "p",
                    {},
                    `${context.academic_year_code} · ${context.test_source === "draft" ? "Working draft" : `Publication ${context.version}`}`,
                ),
                node("p", {}, `${progress.allocation.groups.length} ${trial ? "tested" : "retained"} course groups`),
                button(`Inspect ${label.toLowerCase()} component`, () => renderDegreeProgress(base, restore, progress)),
            );
            cards.append(card);
        }
        body.append(cards);
    }
    function progressVersionLabel(context) {
        if (context.test_source)
            return context.test_source === "draft"
                ? "Working draft · Temporary combined test"
                : `Publication ${context.version} · Temporary combined test`;
        if (context.mode === "runtime_test")
            return context.source === "publication"
                ? `Published audit version ${context.version} · Temporary test`
                : "Unpublished trial";
        return `Version ${context.version}`;
    }
    const degreeProgressGuide = (...args) => window.createDegreeProgressGuide({ node, button, actions }, ...args);
    const progressNextSteps = (data) => window.createDegreeProgressNextSteps(node, data);
    function ruleAllocationNotices(issues) {
        const messages = {
            rule_facts_unknown:
                "Some potentially usable work lacks the retained course facts needed by a saved rule. No complete placement is shown.",
            rule_publication_conflict:
                "A named requirement and a saved rule use incompatible course publications for the same course. Review the retained definitions.",
        };
        return node(
            "div",
            {},
            (issues || [])
                .filter((code) => messages[code])
                .map((code) => node("p", { class: "alert alert-info", role: "status" }, messages[code])),
        );
    }
    function renderDegreeProgress(base, back, data, guideState = null, trial = null) {
        const combined = data.mode === "combined_component";
        const component =
            data.mode === "assigned_specialization" || (combined && data.context?.kind === "specialization");
        const shell = screen(
            combined
                ? component
                    ? "Specialization component progress"
                    : "Degree component progress"
                : component
                  ? "Specialization progress review"
                  : trial
                    ? data.context?.specialization
                        ? "Temporary specialization audit result"
                        : "Temporary degree audit result"
                    : "Degree progress review",
            combined
                ? "CAPTURED COMBINED REVIEW"
                : component
                  ? "ASSIGNED SPECIALIZATION · INDEPENDENT REVIEW"
                  : trial
                    ? "RUNTIME AUDIT TEST · NOT SAVED"
                    : "GENERAL MINIMUMS & COURSE GROUPS",
        );
        const state = guideState || { open: false, side: "right", topic: "steps" };
        const layout = node("div", { class: "progress-guide-layout" });
        const body = node("div", { class: "progress-guide-review" });
        if (data.context?.specialization)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    combined
                        ? `${componentType(data.context.specialization)} ${data.context.specialization.code} — ${data.context.specialization.title}. These placements come from the joint search and ${data.context.test_source && !data.context.exceptions_applied ? "explicit test sharing assumption" : "published component-sharing policy"}.`
                        : `${componentType(data.context.specialization)} only · ${data.context.specialization.code} — ${data.context.specialization.title}. ${component ? "This review uses the assigned publication." : "This test evaluates this component independently."} Combined degree/specialization sharing and exclusions are not applied.`,
                ),
            );
        if (data.context?.specialization) body.append(
            node("p", { class: "form-text" }, window.curriculumOrganizationText(data.context.specialization)),
            node("p", { class: "form-text" }, window.curriculumMajorText(data.context.specialization)),
        );
        layout.append(body);
        shell.append(layout);
        // Readable audit (degree-audit-report.js) for assigned, specialization, combined-component and runtime-test views.
        if (data.status === "review" && data.report && window.createDegreeAuditReport) {
            const ulid = "[0-7][0-9A-HJKMNP-TV-Z]{25}";
            const pdfUrl = trial || combined ? null
                : !component && new RegExp(`^/sis/students/${ulid}/programs/${ulid}/degree-requirements/$`).test(base || "")
                    ? `${base}audit/pdf/`
                    // An assigned specialization reviewed on its own gets its own unofficial audit PDF.
                    : data.mode === "assigned_specialization"
                        && new RegExp(`^/sis/students/${ulid}/programs/${ulid}/specializations/${ulid}/requirements/$`).test(base || "")
                        ? `${base}progress/pdf/` : null;
            body.append(window.createDegreeAuditReport({ report: data.report, pdfUrl, onDownload: trial?.pdf ?? null, level: 2 }),
                window.createDegreeAuditDetailsHeading(2));
        }
        const restore = () => renderDegreeProgress(base, back, data, state, trial);
        restore.returnLabel = combined
            ? "Back to component progress"
            : component
              ? "Back to specialization progress"
              : "Back to degree progress";
        const steps = progressNextSteps(data);
        const slot = node("div", { class: "progress-guide-inline" }, steps);
        const guide =
            trial || component || combined
                ? null
                : degreeProgressGuide(layout, steps, slot, data, state, {
                      minimums: () => body.querySelector("[data-progress-minimums]")?.focus(),
                      contributions: () => degreeProgressContributions(data, restore),
                      groups: () =>
                          renderGroupAllocation(base, restore, {
                              status: "review",
                              input_status: data.input_status,
                              current_record_count: data.current_record_count,
                              ...data.allocation,
                              context: data.context,
                          }),
                  });
        body.append(
            node(
                "p",
                {},
                combined
                    ? data.context?.test_source
                        ? data.context?.exceptions_applied
                            ? "Temporary comparison of this exact assigned publication with approved exceptions. Placements belong to the joint test under the published program sharing policy. Figures are not added to other components; no result or academic change is saved."
                            : "Temporary comparison using this component's chosen draft or exact publication. Group placements belong to the single combined test plan. Figures are not added to other components, no individual exceptions apply, and no result or academic change is saved."
                        : "Minimum checks use this component's retained policies. Group placements are its part of the single combined plan. Figures are not added to another component's totals. No result or academic change is saved."
                    : component
                      ? "Compare verified current work with the exact assigned specialization requirements. Approved exceptions for this assignment and pursuit-wide waivers are included. Cross-component routing is evaluated in combined curriculum progress. Credits and GPA are calculated once within this review, not added to the degree's totals. No result or academic change is saved; this does not establish combined completion or graduation eligibility."
                      : trial
                        ? data.exceptions_applied
                            ? "Temporary test of this exact assigned publication with approved exceptions. It remains an independent component comparison; combined testing evaluates course routing. No result, publication or academic change is saved, and this does not establish graduation eligibility."
                            : "Temporary test of the selected audit requirements against verified student work. No result is saved. No definition is published and no student assignment changes. Student-specific exceptions approved for published requirements are not applied. This does not establish graduation eligibility."
                        : "Review current work against the selected degree's general minimums and course groups, including approved exceptions. All checks use one verified read. This is not a completed degree audit or graduation decision, and it saves no academic changes.",
            ),
        );
        body.append(
            actions(
                guide,
                combined
                    ? button(data.context?.test_source ? "Run combined test again" : "Refresh combined review", back.refresh)
                    : trial
                      ? button("Back to test setup", trial.setup)
                      : button(component ? "Refresh specialization review" : "Refresh degree progress", () =>
                            degreeProgress(base, back),
                        ),
                trial
                    ? null
                    : button(
                          combined
                              ? "Back to combined progress"
                              : component
                                ? "Back to specialization requirements"
                                : (back.returnLabel || "Back to degree requirements"),
                          back,
                      ),
            ),
        );
        if (!trial && !component && !combined) body.append(slot);
        if (trial) body.append(node("p", { class: "audit-status" }, trial.student));
        if (trial && data.context?.program_title)
            body.append(
                node(
                    "p",
                    {},
                    `Tested program: ${data.context.program_code} — ${data.context.program_title}. This does not change the student's program.`,
                ),
            );
        if ((trial || data.context?.test_source) && data.sources) {
            body.append(node("h2", { class: "h5" }, "Tested group sources"));
            for (const source of data.sources)
                body.append(
                    node(
                        "p",
                        {},
                        `${source.name} · ${source.source === "draft" ? "Working draft revision" : "Published version"} ${source.revision}`,
                    ),
                );
        }
        if (data.status !== "review") {
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    data.status === "needs_selection"
                        ? component
                            ? "Assign published requirements to this specialization before reviewing its progress."
                            : "Select published degree requirements for this pursuit before reviewing degree progress."
                        : data.status === "inconsistent"
                          ? "The academic inputs could not be verified. No partial minimum checks, records or placements are shown. Ask the registrar to review the records."
                          : "The review reached its work limit. No partial minimum checks, records or placements are shown. Ask the registrar to arrange a controlled review.",
                ),
            );
            return;
        }
        body.append(
            node(
                "p",
                { class: "audit-status" },
                `${data.context.name} · ${data.context.academic_year_code} · ${progressVersionLabel(data.context)}`,
            ),
            data.context.program_ownership ? node('p', { class: 'form-text' }, window.curriculumOrganizationText(data.context.program_ownership)) : null,
        );
        body.append(
            node(
                "p",
                {},
                `${data.current_record_count} current academic records checked against available sources. This does not certify that the historical archive is complete.`,
            ),
        );
        if (data.input_status === "history_gaps")
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "Earlier history is unknown for some records. These checks use known current facts and do not reconstruct earlier totals.",
                ),
            );
        if (data.context.cohort_changed)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    component
                        ? "The cohort changed after this specialization assignment. This comparison shows the earlier retained requirements. Ask the registrar to review the specialization choices and requirements for the current cohort."
                        : "The matriculation cohort changed. The retained degree selection still applies; ask the registrar to review it.",
                ),
            );
        body.append(
            node(
                "h2",
                { tabindex: "-1", "data-progress-minimums": "" },
                component ? "General specialization minimums" : "General degree minimums",
            ),
        );
        const cards = node("div", { class: "audit-library-grid" });
        for (const check of data.minimums) {
            const gpa =
                check.key === "min_cumulative_gpa_milli"
                    ? data.gpa.cumulative
                    : check.key === "min_overall_gpa_milli"
                      ? data.gpa.overall
                      : null;
            const actual =
                check.actual_minimum_milli === null
                    ? "Unavailable"
                    : check.actual_minimum_milli === check.actual_maximum_milli
                      ? text(check.actual_minimum_milli)
                      : `${text(check.actual_minimum_milli)}–${text(check.actual_maximum_milli)}`;
            const card = node(
                "article",
                { class: "audit-card" },
                node("h3", {}, degreeMinimumLabels[check.key]),
                node(
                    "p",
                    { class: "audit-status" },
                    gpa?.ready && gpa.credits_milli === 0 && check.status === "unknown"
                        ? "GPA not yet established"
                        : degreeMinimumStatuses[check.status],
                ),
                node("p", { class: "h3" }, actual),
                node(
                    "p",
                    {},
                    check.required_milli == null
                        ? trial
                            ? "No draft minimum"
                            : "No published minimum"
                        : `Required: ${text(check.required_milli)}`,
                ),
            );
            if (check.adjusted)
                card.append(
                    node("p", {}, `Approved minimum reduction · Published minimum: ${text(check.published_milli)}`),
                );
            const gap = window.degreeEarnedCreditGap(node, check, text, data.work_summary);
            if (gap) card.append(gap);
            const residency = window.degreeResidencyNote(node, check, text);
            if (residency) card.append(residency);
            const finalResidency = window.degreeFinalResidencyNote(node, check, text);
            if (finalResidency) card.append(finalResidency);
            if (gpa) {
                card.append(
                    node(
                        "p",
                        {},
                        check.key === "min_cumulative_gpa_milli"
                            ? "Institutional work only; transfer attempts are excluded before repeat selection."
                            : "Uses the retained transfer-GPA policy and each grade's recorded GPA treatment.",
                    ),
                );
                card.append(
                    node(
                        "p",
                        {},
                        !gpa.ready
                            ? "Required GPA inputs are missing or conflicting. No partial GPA is shown."
                            : gpa.credits_milli === 0
                              ? "No eligible GPA credits are recorded. This is not a zero GPA."
                              : `${text(gpa.credits_milli)} GPA credits · ${text(gpa.quality_points_milli)} quality points. GPA is not rounded upward at minimum boundaries.`,
                    ),
                );
            }
            cards.append(card);
        }
        body.append(cards);
        body.append(
            node(
                "section",
                { class: "audit-preview" },
                node("h2", {}, "Unused and pending work"),
                node(
                    "p",
                    {},
                    `${data.work_summary.awaiting_grade_count} institutional records awaiting final grades · ${data.work_summary.awaiting_grade_milli === null ? "Credit total unavailable within the supported numeric limit" : `${text(data.work_summary.awaiting_grade_milli)} attempted credits`}.`,
                ),
                node(
                    "p",
                    {},
                    "Pending credits cover all posting terms in this review. They are not earned credits, completed requirements or a current-term enrollment-load calculation.",
                ),
                node(
                    "p",
                    {},
                    data.work_summary.placement_established
                        ? `${data.work_summary.unused_completed_count} completed records are unused in this proposed group placement. Their earned-credit and GPA treatment remains separate; another valid plan may use different courses.`
                        : "Unused courses cannot be identified until a complete group placement is established. No unplaced course is treated as unnecessary.",
                ),
                actions(button("Review unused and pending work", () => degreeProgressContributions(data, restore))),
            ),
        );
        const blockers = window.createDegreeProgressBlockers({ node, button, milli: text }, data);
        if (blockers) body.append(blockers);
        if (data.rule_eligibility?.length)
            body.append(
                node(
                    "section",
                    { class: "audit-preview" },
                    node("h2", {}, "Saved-rule course eligibility"),
                    node(
                        "p",
                        {},
                        "These checks compare retained course facts with the selected rule revision. Grades, repeat-credit policy and sharing are applied separately in the course-group placement review below.",
                    ),
                    button("Inspect saved-rule eligibility", () => ruleEligibility(data, restore)),
                ),
            );
        body.append(ruleAllocationNotices(data.allocation.issues));
        const outcomes = {
            feasible: "A complete course-group placement was found",
            infeasible: "No complete course-group placement found",
            undetermined: "The course-group search reached its limit",
            needs_review: "Course-group inputs need review",
            unsupported: "Some retained course-group rules are not yet supported",
        };
        body.append(
            node(
                "section",
                { class: "audit-preview" },
                node("h2", {}, "Course groups"),
                node(
                    "p",
                    { role: "status" },
                    outcomes[data.allocation.outcome] || "Course-group placement needs review",
                ),
                node(
                    "p",
                    {},
                    "General minimums and course-group placement are separate checks. Missing equivalence, unsupported rules, specialization exclusions and retained final evaluations still need completion.",
                ),
                actions(
                    button("Inspect course-group placement", () =>
                        renderGroupAllocation(base, restore, {
                            status: "review",
                            input_status: data.input_status,
                            current_record_count: data.current_record_count,
                            ...data.allocation,
                            context: data.context,
                        }),
                    ),
                ),
            ),
        );
        const allocation = { ...data.allocation, context: data.context };
        const returnToProgress = () => restore();
        returnToProgress.groupReturnLabel = window.degreeCompetitionLabels.back_progress;
        const competition = groupCompetition(allocation, (group) =>
            groupPlacementDetails(allocation, group, returnToProgress),
        );
        if (competition) body.append(competition);
        const policies = node(
            "details",
            { class: "audit-tree-section" },
            node("summary", {}, "Retained calculation policies"),
        );
        for (const key of ["repeat_credit", "repeat_gpa", "transfer_overall_gpa"])
            policies.append(
                node(
                    "p",
                    {},
                    `${policyLabels[key]}: ${policyChoices[key].find(([value]) => value === data.policy[key])?.[1] || "Not recorded"}`,
                ),
            );
        policies.append(
            node(
                "p",
                {},
                "Repeat ordering: " +
                    ({
                        academic_period: "Academic term / instructional period",
                        completion_date: "Actual completion date",
                    }[data.policy.attempt_order] || "Not recorded"),
            ),
        );
        body.append(
            policies,
            actions(button("Inspect credit and GPA contributions", () => degreeProgressContributions(data, restore))),
        );
    }
    const degreeWorkStates = {
        awaiting_grade: "Awaiting a final grade",
        completed: "Completed passing work",
        grade_unknown: "Retained grade evidence needs review",
        not_passing: "Non-passing grade",
        late_drop: "Late drop",
        voided: "Voided transfer award",
        no_earned_credit: "No completed earned award",
    };
    const degreeWorkPlacements = {
        proposed: "Proposed course-group placement",
        alternative: "Equivalent evidence alternative; no single award chosen",
        not_used: "Unused in this proposed course-group placement",
        unplaced: "No proposed course-group placement",
        not_established: "Course-group placement not established",
    };
    function ruleEligibility(data, back, offset = 0) {
        const body = screen("Saved-rule eligibility", "COURSE CONDITIONS · NOT COMPLETION");
        const values = data.rule_eligibility;
        body.append(
            node(
                "p",
                {},
                "Only course conditions are checked here. Grades, repeated awards, substitutions, waivers and final placement remain separate. These results are temporary.",
            ),
        );
        for (const row of values.slice(offset, offset + 20))
            body.append(
                node(
                    "article",
                    { class: "audit-card" },
                    node("h2", { class: "h5" }, `${row.course_code} — ${row.course_title}`),
                    node("p", {}, `${row.group_name} · ${row.rule_code} · Revision ${row.rule_revision}`),
                    node(
                        "p",
                        { class: "audit-status" },
                        row.outcome === "matches"
                            ? "Matches course rule"
                            : row.outcome === "does_not_match"
                              ? "Does not match course rule"
                              : "Unknown: required retained course facts are missing",
                    ),
                ),
            );
        body.append(
            node(
                "p",
                { role: "status" },
                `Showing ${offset + 1}–${Math.min(offset + 20, values.length)} of ${values.length} eligibility checks`,
            ),
        );
        if (offset) body.append(button("Previous eligibility checks", () => ruleEligibility(data, back, offset - 20)));
        if (offset + 20 < values.length)
            body.append(button("Next eligibility checks", () => ruleEligibility(data, back, offset + 20)));
        body.append(button(back.returnLabel || "Back to degree progress", back));
    }
    function degreeProgressContributions(data, back, offset = 0, filter = "all", term = "all") {
        const body = screen(
            data.mode === "combined_component"
                ? "Component progress contributions"
                : data.mode === "assigned_specialization"
                  ? "Specialization progress contributions"
                  : "Degree progress contributions",
            "SAME VERIFIED CURRENT WORK",
        );
        body.append(
            node(
                "p",
                {},
                "Earned credit, cumulative GPA and overall GPA have separate retained rules. A course-group placement does not create another contribution to these totals.",
            ),
            actions(button(back.returnLabel || "Back to degree progress", back)),
        );
        const termRecords = data.records.filter((r) => term === "all" || r.term_id === term);
        const filters = {
            all: ["All work", () => true],
            unused: ["Unused completed", (r) => r.academic_state === "completed" && r.placement === "not_used"],
            pending: ["Awaiting grades", (r) => r.academic_state === "awaiting_grade"],
            placed: ["Placed or alternatives", (r) => ["proposed", "alternative"].includes(r.placement)],
            other: ["Other outcomes", (r) => !["completed", "awaiting_grade"].includes(r.academic_state)],
        };
        const controls = actions();
        controls.setAttribute("role", "group");
        controls.setAttribute("aria-label", "Filter academic work");
        for (const [key, [label, test]] of Object.entries(filters)) {
            const count = termRecords.filter(test).length;
            const control = button(
                `${label} (${count})`,
                () => {
                    degreeProgressContributions(data, back, 0, key, term);
                    dialog.querySelector(`[data-work-filter="${key}"]`)?.focus();
                },
                key === filter ? "btn-primary" : "btn-outline-primary",
            );
            control.setAttribute("data-work-filter", key);
            control.setAttribute("aria-pressed", String(key === filter));
            if (["unused", "placed"].includes(key) && !data.work_summary.placement_established) control.disabled = true;
            controls.append(control);
        }
        body.append(controls);
        const terms = new Map();
        for (const record of data.records) {
            if (!terms.has(record.term_id)) terms.set(record.term_id, new Set());
            terms.get(record.term_id).add(record.term_code || "Label not retained");
        }
        if (terms.size > 1) {
            const select = node(
                "select",
                { id: "degree-work-term", class: "form-select" },
                node("option", { value: "all" }, "All posting terms"),
            );
            for (const [id, labels] of terms)
                select.append(node("option", { value: id }, [...labels].sort().join(" / ")));
            select.value = term;
            select.addEventListener("change", () => {
                degreeProgressContributions(data, back, 0, filter, select.value);
                dialog.querySelector("#degree-work-term")?.focus();
            });
            body.append(
                node(
                    "div",
                    { class: "mb-3" },
                    node("label", { for: "degree-work-term", class: "form-label" }, "Posting term"),
                    select,
                ),
            );
        }
        if (!data.work_summary.placement_established)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "No complete placement was established. Unused and placed filters are unavailable; pending grades and recorded outcomes can still be inspected.",
                ),
            );
        body.append(
            node(
                "p",
                {},
                "Unused means not used in this proposed group plan. Repeat and grading rules still govern totals. Equal-credit placement alternatives remain alternatives, and no future credit or GPA is projected.",
            ),
        );
        const records = termRecords.filter(filters[filter][1]);
        const names = new Map(data.allocation.groups.map((g) => [g.id, g.name]));
        const cards = node("div", { class: "audit-library-grid" });
        for (const record of records.slice(offset, offset + 20)) {
            const repeat = window.degreeProgressRepeatDate(record, data.policy);
            cards.append(
                node(
                    "article",
                    { class: "audit-card" },
                    node("h2", {}, `${record.course_code} · ${record.course_title}`),
                    node("p", {}, degreeWorkStates[record.academic_state]),
                    node('p', {}, window.degreeProgressWorkOrigin(record)),
                    node("p", {}, window.degreeProgressGradeText(record, text)),
                    ...(repeat ? [node('p', {}, repeat)] : []),
                    ...(record.recorded_earned_milli == null
                        ? []
                        : [
                              node(
                                  "p",
                                  {},
                                  `${text(record.recorded_earned_milli)} recorded earned credits before overall repeat-policy treatment.`,
                              ),
                          ]),
                    node(
                        "p",
                        {},
                        `${text(record.attempted_milli)} recorded attempted credits · ${record.term_label_retained ? "Retained posting term" : "Posting term label not retained"}${record.term_code ? `: ${record.term_code}` : ""}.`,
                    ),
                    node("p", {}, degreeWorkPlacements[record.placement]),
                    ...record.uses.map((use) =>
                        node(
                            "p",
                            {},
                            `${use.alternative ? "Eligible evidence alternative for" : "Proposed placement in"} ${names.get(use.group_id)}.`,
                        ),
                    ),
                    node("p", {}, `Earned credit: ${calculationReasons[record.credit] || "Needs review"}.`),
                    node(
                        "p",
                        {},
                        `Cumulative GPA: ${record.cumulative_gpa === "transfer_excluded" ? "Transfer attempts are outside cumulative GPA" : calculationReasons[record.cumulative_gpa] || "Needs review"}.`,
                    ),
                    node("p", {}, `Overall GPA: ${calculationReasons[record.overall_gpa] || "Needs review"}.`),
                ),
            );
        }
        body.append(
            cards,
            node(
                "p",
                { role: "status" },
                records.length
                    ? `Showing ${offset + 1}–${Math.min(offset + 20, records.length)} of ${records.length} records.`
                    : "No records match this view. This does not establish degree completion.",
            ),
        );
        const pages = actions();
        if (offset > 0)
            pages.append(
                button("Previous contribution records", () =>
                    degreeProgressContributions(data, back, offset - 20, filter, term),
                ),
            );
        if (offset + 20 < records.length)
            pages.append(
                button("Next contribution records", () =>
                    degreeProgressContributions(data, back, offset + 20, filter, term),
                ),
            );
        body.append(pages);
    }
    const placementIssues = {
        policy_unknown: "A required sharing or repeat-credit policy was not recorded.",
        grade_unknown: "A relevant retained grade definition is unknown.",
        course_version_unknown: "Relevant earned work has no retained course publication. Review its equivalence.",
        course_version_differs:
            "Relevant work uses a different course publication. Review its equivalence before placement.",
        scale_unknown: "A required retained grading publication is unknown.",
        scale_differs:
            "A group grade minimum and the work use different grading publications. No conversion is assumed.",
        approval_conflict: "Resolve conflicting course waivers or substitutions in Student exceptions.",
        placement_restricted:
            "An approved placement preference reserves this course for another group in this pursuit.",
        preferred_work_unavailable:
            "The specifically selected coursework is unavailable or cannot contribute under the retained eligibility and repeat policies. Review its placement exception; no other attempt was substituted.",
        group_average_gpa_unsupported:
            "An earlier group uses an average-GPA rule. This placement review cannot yet evaluate that constraint.",
        group_average_gpa_review:
            "A group's minimum average GPA could not be decided from this placement. Each affected group explains why.",
        sequence_order_unknown:
            "A required course order could not be confirmed from the recorded terms. Verify the term or completion dates of the affected courses.",
        credit_limit_alternatives_differ:
            "Equally eligible attempts differ in grading basis or origin, so a group's credit limit depends on which attempt counts. Review the repeat policy.",
    };
    const placementStatuses = {
        component_excluded: "Reserved for another curriculum component by an approved course route",
        candidate: "Eligible after course-publication and group-grade checks",
        in_progress: "No final grade recorded",
        insufficient_grade: "Below a group's minimum course grade points",
        not_passing: "The retained grade is not passing",
        no_credit: "No eligible completed award",
        dropped: "Dropped work cannot satisfy completed-course requirements",
        voided: "Voided award",
        repeat_not_selected: "Another eligible repeat supplies the credit contribution",
        placement_work_not_selected: "The placement exception selects different supporting coursework",
        sequence_not_followed: "A course this group requires first was not completed in an earlier term",
    };
    let placementReads = null;
    function placementButton(label, run, style = "btn-outline-primary") {
        const surface = dialog, context = studentContext;
        return button(label, () => surface === dialog && context === studentContext && !context?.denied
            ? run() : undefined, style);
    }
    function groupAllocation(base, back, offset = 0) {
        placementReads ??= window.createStudentCoursePlacement({ node, screen, post, button: placementButton,
            active: workActive, deny: () => denyStudentContext(dialog), render: renderGroupAllocation });
        return placementReads.open(base, back, offset);
    }
    function renderGroupAllocation(base, back, data, offset = 0, target = null) {
        const button = placementButton;
        const combined = data.context?.mode === "combined_component";
        const component = data.context?.mode === "assigned_specialization";
        const body = target || screen(
            combined
                ? "Combined component course-group placement"
                : component
                  ? "Specialization course-group placement"
                  : "Course-group placement",
            component
                ? "ASSIGNED SPECIALIZATION · INDEPENDENT REVIEW"
                : data.context?.mode === "runtime_test"
                  ? "TEMPORARY AUDIT TEST · NOT SAVED"
                  : "RETAINED REQUIREMENTS & APPROVALS",
        );
        const restore = () => renderGroupAllocation(base, back, data, offset);
        body.append(
            node(
                "p",
                {},
                combined
                    ? "These are this component's placements from the joint curriculum search. Sharing follows the retained program policy and each component's group policy. No independent refresh or partial plan is substituted here."
                    : component
                      ? "Independent placement against the assigned specialization requirements. Approved exceptions for this assignment are included. Use combined curriculum progress to review cross-component sharing and routing. This is a current comparison, not a retained result or a graduation decision."
                      : data.context?.mode === "runtime_test"
                        ? data.context?.exceptions_applied
                            ? "Temporary placement against this exact assigned publication with approved exceptions. No result or academic change is saved, and this is not a graduation decision."
                            : "Temporary placement against the tested audit requirements. Approved student-specific exceptions are not applied. No result or academic change is saved, and this is not a graduation decision."
                        : "Review a proposed placement of current work against course-group quantities and required courses, including approved exceptions. Overall GPA, residency, specialization rules and graduation eligibility are not evaluated here. This review saves no academic changes or audit result.",
            ),
        );
        body.append(
            actions(
                data.context?.mode === "runtime_test" || component || combined
                    ? null
                    : button("Refresh course placement", () => groupAllocation(base, back, offset)),
                button(back.returnLabel || "Back to previous screen", back),
            ),
        );
        if (data.status === "needs_selection" || data.status === "limited") {
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    data.status === "needs_selection"
                        ? "Select published degree requirements for this pursuit before reviewing course placement."
                        : "The review reached its work limit. No partial placements or records are shown. Ask the registrar to arrange a controlled review; this is not an academic failure.",
                ),
            );
            return;
        }
        body.append(ruleAllocationNotices(data.issues));
        const headings = {
            feasible: "A complete group placement was found",
            infeasible: "No complete group placement found",
            undetermined: "The placement search reached its limit",
            needs_review: "Some academic inputs need review",
            unsupported: "These retained rules need additional support",
        };
        body.append(node("h2", {}, headings[data.outcome] || "Placement needs review"));
        body.append(
            node(
                "p",
                { role: "status" },
                data.outcome === "feasible"
                    ? "The proposed placements meet the supplied course-group constraints. This is not a completed degree audit."
                    : "No placements have been assigned. A missing, uncertain or incomplete plan does not change the student's academic status.",
            ),
        );
        body.append(
            node(
                "p",
                { class: "audit-status" },
                `${data.context.name} · ${data.context.academic_year_code} · ${progressVersionLabel(data.context)}`,
            ),
        );
        body.append(
            node(
                "p",
                {},
                `${data.current_record_count} current academic records checked against available sources. This does not certify a complete historical archive.`,
            ),
        );
        body.append(
            node(
                "p",
                {},
                data.context.group_reuse === "multiple_groups"
                    ? "A completed course may satisfy multiple groups. Overall earned credit and GPA still count actual work once under their own policies."
                    : "A completed course can be placed in one group. The search considers the groups together.",
            ),
        );
        if (data.input_status === "history_gaps")
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "Earlier history is unknown for some current work. Only supplied verified facts are used.",
                ),
            );
        if (data.context.cohort_changed)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "The matriculation cohort changed. This review uses the retained degree selection; ask the registrar to review it.",
                ),
            );
        for (const issue of data.issues)
            body.append(
                node("p", { class: "alert alert-info" }, placementIssues[issue] || "A retained input needs review."),
            );
        const competition = groupCompetition(data, (group) => groupPlacementDetails(data, group, restore));
        if (competition) body.append(competition);
        body.append(node("h2", {}, "Course groups"));
        const groups = node("div", { class: "audit-library-grid" });
        for (const group of data.groups)
            groups.append(
                node(
                    "article",
                    { class: "audit-card" },
                    node("h3", {}, group.name),
                    ...window.degreeGroupReductionNotes(node, group, ui.graduationLabels?.evaluation_summary?.exceptions),
                    node("p", { class: "form-text" }, [window.degreeGroupEligibilityText(group.work_eligibility, group.work_eligibility_context, group.work_evaluation_context), window.degreeRequirementPoliciesText(group)].filter(Boolean).join(" ")),
                    ...[window.degreeGroupAverageNote(node, group, text)].filter(Boolean),
                    ...window.degreeGroupLimitNotes(node, group, text),
                    node(
                        "p",
                        {},
                        group.requirement_type === "courses"
                            ? `${group.required_courses} required courses`
                            : `${text(group.required_credits_milli)} required credits`,
                    ),
                    node(
                        "p",
                        {},
                        data.outcome === "feasible"
                            ? group.coverage
                                ? `${text(group.coverage.applied_credits_milli)} applied credits · ${group.coverage.applied_courses} distinct course${group.coverage.applied_courses === 1 ? "" : "s"} in this proposed plan`
                                : `${group.placements.length} proposed course placements`
                            : "Placement not established",
                    ),
                    node("p", {}, groupGapSummary(group, data.outcome)),
                    button(`Inspect group ${group.name}`, () => groupPlacementDetails(data, group, restore)),
                ),
            );
        body.append(groups, node("h2", {}, "How current work was considered"));
        const names = new Map(data.groups.map((g) => [g.id, g.name]));
        const records = node("div", { class: "audit-library-grid" });
        for (const record of data.records.slice(offset, offset + 20)) {
            const card = node(
                "article",
                { class: "audit-card" },
                node("h3", {}, `${record.course_code} · ${record.course_title}`),
            );
            if (record.preferred_group_id)
                card.append(
                    node(
                        "p",
                        { class: "form-text" },
                        `Approved placement preference: ${names.get(record.preferred_group_id) || "Retained group"}. Eligibility and requirement rules still apply.`,
                    ),
                );
            for (const use of record.uses)
                card.append(
                    node(
                        "p",
                        {},
                        `${use.alternative ? "Equivalent eligible evidence for" : "Proposed placement in"} ${names.get(use.group_id)}.`,
                    ),
                );
            if (!record.uses.length)
                card.append(
                    node(
                        "p",
                        {},
                        data.outcome !== "feasible"
                            ? "No partial placement is assigned."
                            : record.statuses.includes("candidate")
                              ? "Eligible work not used in this complete placement; repeat and sharing rules still apply."
                              : "No eligible completed placement in these groups.",
                    ),
                );
            for (const status of record.statuses)
                card.append(
                    node(
                        "p",
                        {},
                        placementStatuses[status] || placementIssues[status] || "Review this record's eligibility.",
                    ),
                );
            records.append(card);
        }
        body.append(records);
        if (!data.records.length) body.append(node("p", {}, "No current contribution records to display."));
        else
            body.append(
                node(
                    "p",
                    { role: "status" },
                    `Showing ${offset + 1}–${Math.min(offset + 20, data.records.length)} of ${data.records.length} records.`,
                ),
            );
        const pages = actions();
        if (offset > 0)
            pages.append(button("Previous work records", () => renderGroupAllocation(base, back, data, offset - 20)));
        if (offset + 20 < data.records.length)
            pages.append(button("Next work records", () => renderGroupAllocation(base, back, data, offset + 20)));
        body.append(pages);
    }
    function groupCompetition(data, inspect) {
        const button = placementButton;
        if (
            data.outcome !== "infeasible" ||
            data.context.group_reuse !== "one_group" ||
            (!data.competition?.conflicts.length && !data.competition?.analysis_limited)
        )
            return null;
        const names = new Map(data.groups.map((group) => [group.id, group.name]));
        const hasConflicts = data.competition.conflicts.length > 0;
        const labels = window.degreeCompetitionLabels;
        const heading = hasConflicts ? "Groups competing for completed courses" : labels.limit_heading;
        const section = node(
            "section",
            { class: "record-section", "aria-label": heading },
            node("h2", {}, heading),
            node(
                "p",
                {},
                hasConflicts
                    ? "These groups compete for eligible work under the retained one-group policy. Their combined requirements exceed the shared evidence available. No partial placements have been assigned."
                    : labels.no_bound,
            ),
        );
        if (data.competition.analysis_limited)
            section.append(node("p", { class: "alert alert-info", role: "status" }, labels.limited));
        const creditUnits = (value) => `${text(value)} credit${value === 1000 ? "" : "s"}`;
        for (const conflict of data.competition.conflicts) {
            const card = node(
                "article",
                { class: "audit-card" },
                node("h3", {}, conflict.group_ids.map((id) => names.get(id)).join(" · ")),
            );
            if (conflict.credit_shortfall_milli > 0)
                card.append(
                    node(
                        "p",
                        {},
                        `Together these groups require ${creditUnits(conflict.required_credits_milli)}. Their eligible courses can supply at most ${creditUnits(conflict.credit_upper_bound_milli)} when each course is used once. The combined credit shortfall is at least ${creditUnits(conflict.credit_shortfall_milli)}.`,
                    ),
                );
            if (conflict.course_shortfall > 0)
                card.append(
                    node(
                        "p",
                        {},
                        `Together these groups need at least ${conflict.required_courses} distinct course contributions. Only ${conflict.course_upper_bound} eligible course${conflict.course_upper_bound === 1 ? " is" : "s are"} available across them. The combined shortfall is at least ${conflict.course_shortfall} course contribution${conflict.course_shortfall === 1 ? "" : "s"}.`,
                    ),
                );
            card.append(
                node(
                    "p",
                    { class: "form-text" },
                    "Review the retained requirements and approved alternatives before planning additional work. These bounds do not select a course to take or change an academic record.",
                ),
            );
            const links = node("div", { class: "d-flex flex-wrap gap-2" });
            for (const id of conflict.group_ids)
                links.append(button(`Inspect group ${names.get(id)}`, () =>
                    inspect(data.groups.find((group) => group.id === id)),
                ));
            card.append(links);
            section.append(card);
        }
        if (data.competition.more_conflicts)
            section.append(
                node(
                    "p",
                    { role: "status" },
                    "More shared-course shortages were found. Showing the first 10 explanations.",
                ),
            );
        section.append(
            node(
                "p",
                { class: "form-text" },
                "These explanations cover supported shared shortages. Other rule conflicts may still require registrar review.",
            ),
        );
        return section;
    }
    const groupGapSummary = (group, outcome) => window.degreeGroupSupportSummary(group, outcome);
    function groupGapDetails(group, outcome) {
        return window.createDegreeGroupSupport({ node, button: placementButton, milli: text }, group, outcome, { cards: false });
    }
    function ruleCoverageSummary(coverage) {
        if (coverage.mode === "pool")
            return `Eligible pool · ${text(coverage.applied_credits_milli)} credits from ${coverage.applied_courses} distinct course${coverage.applied_courses === 1 ? "" : "s"} applied; this card has no separate minimum.`;
        if (coverage.mode === "credits")
            return `Met in proposed plan · ${text(coverage.applied_credits_milli)} of ${text(coverage.required_credits_milli)} required credits applied.`;
        return `Met in proposed plan · ${coverage.covered_courses} of ${coverage.required_courses} required courses covered.${coverage.waived_courses ? ` ${coverage.waived_courses} course requirement${coverage.waived_courses === 1 ? "" : "s"} waived; no credit created.` : ""}`;
    }
    function groupPlacementDetails(data, group, back, offset = 0, ruleOffset = 0) {
        const button = placementButton;
        const body = screen(group.name, "PROPOSED COURSE-GROUP PLACEMENT");
        body.append(...window.degreeGroupReductionNotes(node, group, ui.graduationLabels?.evaluation_summary?.exceptions));
        body.append(node("p", {}, [window.degreeGroupEligibilityText(group.work_eligibility, group.work_eligibility_context, group.work_evaluation_context), window.degreeRequirementPoliciesText(group)].filter(Boolean).join(" ")));
        const average = window.degreeGroupAverageNote(node, group, text);
        if (average) body.append(average);
        body.append(...window.degreeGroupLimitNotes(node, group, text));
        body.append(
            node(
                "p",
                {},
                `${group.requirement_type === "courses" ? `${group.required_courses} required courses` : `${text(group.required_credits_milli)} required credits`}${group.minimum_grade_points_milli == null ? "" : ` · Minimum course grade points: ${text(group.minimum_grade_points_milli)}`}`,
            ),
        );
        body.append(
            node(
                "p",
                {},
                `${group.waived_courses.length} approved course waivers in this group. Waivers create no earned credit and do not reduce quantity minimums.`,
            ),
        );
        body.append(actions(button(back.groupReturnLabel || "Back to course groups", back)));
        if (data.outcome !== "feasible")
            body.append(
                node(
                    "p",
                    { role: "status" },
                    "No complete placement was established. No speculative partial plan is shown.",
                ),
            );
        if (data.outcome === "feasible" && group.coverage)
            body.append(
                node(
                    "p",
                    { class: "alert alert-success", role: "status" },
                    `Group quantity met in this proposed plan: ${text(group.coverage.applied_credits_milli)} applied credits · ${group.coverage.applied_courses} distinct course${group.coverage.applied_courses === 1 ? "" : "s"}. These group contributions do not add to overall earned credit or GPA.`,
                ),
            );
        const namedRecords = new Map(data.records.map((record) => [record.id, record]));
        body.append(
            window.createDegreeNamedCourseReview({ node, button, milli: text }, group, (attempt) =>
                namedRecords.get(attempt.work_id),
            ),
            groupGapDetails(group, data.outcome),
            node("h2", {}, "Retained course requirements"),
        );
        for (const rule of group.rules.slice(ruleOffset, ruleOffset + 20)) {
            const gap = ["feasible", "infeasible"].includes(data.outcome)
                ? group.gaps?.rules.find((r) => r.id === rule.id)
                : null;
            const coverage = data.outcome === "feasible" ? group.coverage?.rules[rule.id] : null;
            const detail = node(
                "details",
                { class: "audit-tree-section" },
                node(
                    "summary",
                    {},
                    rule.eligibility
                        ? `${rule.mode === "choose" ? `Choose ${rule.minimum_courses} matching courses` : rule.mode === "credits" ? `Take ${text(rule.minimum_credits_milli)} matching credits` : "Eligible course pool"} · ${rule.eligibility.code} · Revision ${rule.eligibility.revision}`
                        : `${rule.mode === "all" ? "All listed courses" : rule.mode === "choose" ? `Choose ${rule.minimum_courses} courses` : rule.mode === "credits" ? `Take ${text(rule.minimum_credits_milli)} credits from this list` : "Eligible course pool"} · ${rule.course_ids.length} listed`,
                ),
            );
            if (coverage) {
                detail
                    .querySelector("summary")
                    .append(node("span", { class: "d-block audit-status" }, ruleCoverageSummary(coverage)));
                detail.append(
                    node(
                        "p",
                        {},
                        `Applied to this card: ${text(coverage.applied_credits_milli)} credits · ${coverage.applied_courses} distinct course${coverage.applied_courses === 1 ? "" : "s"}. A course can support overlapping cards while counting once in the group.`,
                    ),
                );
            }
            if (rule.eligibility) detail.append(courseRuleTree(rule.eligibility));
            if (!coverage && gap) {
                const support = window.createDegreeRuleSupport({ node, milli: text }, rule.mode, {
                    ...gap,
                    eligible_count: rule.eligibility ? gap.eligible_course_ids.length : gap.eligible_target_count,
                });
                if (support) detail.append(support);
            }
            let loaded = false;
            detail.addEventListener("toggle", () => {
                if (!detail.open || loaded) return;
                loaded = true;
                const list = node("ul", {});
                for (const id of rule.course_ids) {
                    const course = group.courses[id];
                    const waived = !rule.eligibility && group.waived_courses.includes(id);
                    const placed =
                        data.outcome === "feasible" &&
                        group.placements.some(
                            (p) =>
                                (rule.eligibility ? p.course_id : p.target_course_id) === id &&
                                (!p.rule_credits_milli || Object.hasOwn(p.rule_credits_milli, rule.id)),
                        );
                    const eligible = (rule.eligibility ? gap?.eligible_course_ids : gap?.eligible_target_ids)?.includes(
                        id,
                    );
                    list.append(
                        node(
                            "li",
                            {},
                            `${course.code} · ${course.title}${waived ? " · Course requirement waived" : placed ? " · Proposed placement" : ""}${gap ? (eligible ? " · Eligible completed evidence available" : " · No eligible completed evidence") : ""}`,
                        ),
                    );
                }
                detail.append(list);
            });
            body.append(detail);
        }
        const rulePages = actions();
        if (ruleOffset > 0)
            rulePages.append(
                button("Previous requirement cards", () =>
                    groupPlacementDetails(data, group, back, offset, ruleOffset - 20),
                ),
            );
        if (ruleOffset + 20 < group.rules.length)
            rulePages.append(
                button("Next requirement cards", () =>
                    groupPlacementDetails(data, group, back, offset, ruleOffset + 20),
                ),
            );
        body.append(rulePages, node("h2", {}, "Proposed placements"));
        const cards = node("div", { class: "audit-library-grid" });
        const records = new Map(data.records.map((record) => [record.id, record]));
        for (const p of group.placements.slice(offset, offset + 20)) {
            const article = node(
                "article",
                { class: "audit-card" },
                node("h2", {}, `${p.course_code} · ${p.course_title}`),
                node("p", {}, `${text(p.credits_milli)} actual earned credits · One distinct course`),
                node(
                    "p",
                    {},
                    p.via_substitution && p.course_id === p.target_course_id
                        ? window.degreeEligibilityLabels.accepted_course_publication
                            .replace("{course}", () => `${p.target_code} · ${p.target_title}`)
                        : `${p.via_substitution ? "Approved alternative for" : "Supports requirement"} ${p.target_code} · ${p.target_title}`,
                ),
                node(
                    "p",
                    {},
                    p.work_options.length > 1
                        ? `${p.work_options.length} equivalent earned-credit evidence alternatives remain available. No overall credit or GPA winner is selected here.`
                        : `${p.work_options[0].length} eligible award${p.work_options[0].length === 1 ? "" : "s"} support this placement.`,
                ),
            );
            article.append(
                window.createDegreeProgressEvidence({ node, button, milli: text }, p.work_options, (id) =>
                    records.get(id),
                ),
            );
            if (p.rule_credits_milli) {
                const contributions = node("details", {}, node("summary", {}, "Requirement contributions"));
                let loaded = false;
                contributions.addEventListener("toggle", () => {
                    if (!contributions.open || loaded) return;
                    loaded = true;
                    const list = node("ul", {});
                    for (const [id, credits] of Object.entries(p.rule_credits_milli)) {
                        const rule = group.rules.find((r) => r.id === id);
                        if (!rule) continue;
                        const label = rule.eligibility
                            ? `${rule.eligibility.code} · Revision ${rule.eligibility.revision}`
                            : `${rule.mode === "all" ? "All listed courses" : rule.mode === "choose" ? `Choose ${rule.minimum_courses} listed courses` : rule.mode === "credits" ? `Take ${text(rule.minimum_credits_milli)} listed credits` : "Eligible listed course pool"} · ${p.target_code}`;
                        list.append(
                            node("li", {}, `${label}: ${text(credits)} eligible credits · One distinct course`),
                        );
                    }
                    contributions.append(list);
                });
                article.append(contributions);
            }
            cards.append(article);
        }
        body.append(cards);
        if (group.placements.length)
            body.append(
                node(
                    "p",
                    { role: "status" },
                    `Showing ${offset + 1}–${Math.min(offset + 20, group.placements.length)} of ${group.placements.length} placements.`,
                ),
            );
        const pages = actions();
        if (offset > 0)
            pages.append(
                button("Previous placements", () => groupPlacementDetails(data, group, back, offset - 20, ruleOffset)),
            );
        if (offset + 20 < group.placements.length)
            pages.append(
                button("Next placements", () => groupPlacementDetails(data, group, back, offset + 20, ruleOffset)),
            );
        body.append(pages);
    }

    const calculationReasons = window.degreeProgressCalculationReasons;
    const calculationIssues = {
        policy_unknown: "A required calculation policy was not recorded.",
        grade_unknown: "A retained grade definition is unavailable.",
        grading_policy_unknown: "A required grading publication is unknown.",
        grading_policy_differs:
            "Some grades use a different grading publication. Compatibility must be established before combining them.",
        ordering_policy_unknown:
            "The institutional choice for ordering repeat attempts was not retained. Current defaults cannot replace that missing choice.",
        chronology_unknown: "Retained academic-period or completion dates needed to compare repeats are unavailable.",
        ambiguous_repeat: "Tied repeat attempts have different GPA weights; no winner has been assumed.",
        arithmetic_limit: "The calculation reached its supported numeric limit.",
    };
    let academicReadRecoveryStudio = null;
    function academicReads() {
        return academicReadRecoveryStudio ??= window.createStudentAcademicReads({ node, screen, post,
            active: workActive, deny: () => denyStudentContext(dialog),
            button: (...args) => degreeReads().button(...args),
            renderWork: renderAcademicWork, renderVerification: renderAcademicVerification,
            renderCalculations });
    }
    function academicCalculations(base, back) {
        return academicReads().calculations(base, back);
    }

    function renderCalculations(base, back, data, offset = 0) {
        const body = screen("Credits & GPA", "RETAINED ACADEMIC POLICIES");
        const calculationButton = (...args) => degreeReads().button(body, ...args);
        body.append(
            node(
                "p",
                {},
                "Review current academic work using this pursuit's selected degree policies. These totals do not apply courses to requirements or determine degree completion, academic standing or graduation eligibility. This is not an issued transcript or a saved evaluation.",
            ),
        );
        body.append(
            actions(
                calculationButton("Refresh credits & GPA", () => academicCalculations(base, back)),
                calculationButton("Back to previous screen", back),
            ),
        );
        if (data.status === "needs_selection") {
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "Select published degree requirements for this pursuit before calculating credits and GPA. The system will use that publication's retained policies.",
                ),
            );
            return body;
        }
        if (data.status === "limited") {
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "The review reached its work limit. No partial totals or records are shown. This is not a failed academic requirement; ask the registrar to arrange a controlled review.",
                ),
            );
            return body;
        }
        const context = data.context,
            totals = data.totals;
        body.append(
            node(
                "p",
                { class: "audit-status" },
                `${context.name} · ${context.academic_year_code} · Version ${context.version}`,
            ),
        );
        body.append(
            node(
                "p",
                {},
                `${data.current_record_count} current academic records checked against available sources. This check does not certify that the historical archive is complete.`,
            ),
        );
        if (context.cohort_changed)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "The matriculation cohort changed. This review still uses the retained degree selection; ask the registrar to review it.",
                ),
            );
        if (data.input_status === "history_gaps")
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "Earlier history is unknown for some current records. These are current-work calculations using known facts, not reconstructed earlier totals.",
                ),
            );
        const institutional =
            totals.institutional_minimum_milli === null
                ? "Undetermined"
                : totals.institutional_minimum_milli === totals.institutional_maximum_milli
                  ? text(totals.institutional_minimum_milli)
                  : `${text(totals.institutional_minimum_milli)}–${text(totals.institutional_maximum_milli)}`;
        body.append(
            node(
                "div",
                { class: "audit-library-grid" },
                node(
                    "article",
                    { class: "audit-card" },
                    node("h2", {}, "Earned credits"),
                    node("p", { class: "h3" }, totals.credit_ready ? text(totals.earned_milli) : "Undetermined"),
                    node(
                        "p",
                        {},
                        "After the retained repeat-credit policy. Course sharing and waivers create no additional credit.",
                    ),
                ),
                node(
                    "article",
                    { class: "audit-card" },
                    node("h2", {}, "GPA"),
                    node(
                        "p",
                        { class: "h3" },
                        !totals.gpa_ready
                            ? "Undetermined"
                            : totals.gpa_milli === null
                              ? "Not applicable"
                              : text(totals.gpa_milli),
                    ),
                    node(
                        "p",
                        {},
                        !totals.gpa_ready
                            ? "Review the missing or conflicting inputs below. No partial GPA is shown."
                            : totals.gpa_milli === null
                              ? "There are no eligible GPA credits. This is not a zero GPA."
                              : `${text(totals.gpa_credits_milli)} GPA credits · ${text(totals.quality_points_milli)} quality points. Displayed to three decimals without rounding upward.`,
                    ),
                ),
                node(
                    "article",
                    { class: "audit-card" },
                    node("h2", {}, "Institutional-origin credits"),
                    node("p", { class: "h3" }, institutional),
                    node(
                        "p",
                        {},
                        "An interval preserves tied institutional and transfer alternatives. This is not a final residency-policy determination.",
                    ),
                ),
            ),
        );
        const policies = node(
            "details",
            { class: "audit-tree-section" },
            node("summary", {}, "Policies used for this review"),
        );
        for (const key of ["repeat_credit", "repeat_gpa", "transfer_overall_gpa"])
            policies.append(
                node(
                    "p",
                    {},
                    `${policyLabels[key]}: ${policyChoices[key].find(([value]) => value === data.policy[key])?.[1] || "Not recorded"}`,
                ),
            );
        policies.append(
            node(
                "p",
                {},
                "Repeat ordering: " +
                    ({
                        academic_period: "Academic term / instructional period",
                        completion_date: "Actual completion date",
                    }[data.policy.attempt_order] || "Not recorded"),
            ),
        );
        body.append(policies);
        if (data.issues.length) {
            const issues = node("section", { class: "audit-preview" }, node("h2", {}, "What needs review"));
            for (const issue of data.issues)
                issues.append(
                    node(
                        "p",
                        {},
                        `${issue.component === "credit" ? "Earned credits" : "GPA"}: ${calculationIssues[issue.code] || "A retained input needs review."}`,
                    ),
                );
            body.append(issues);
        }
        body.append(node("h2", {}, "How current records contribute"));
        const cards = node("div", { class: "audit-library-grid" });
        for (const record of data.records.slice(offset, offset + 20))
            cards.append(
                node(
                    "article",
                    { class: "audit-card" },
                    node("h3", {}, `${record.course_code} · ${record.course_title}`),
                    record.ordering_on
                        ? node(
                              "p",
                              {},
                              `${data.policy.attempt_order === "academic_period" ? (record.credit_type === "transfer" ? "Retained source period start" : "Retained instructional start") : "Retained completion date"}: ${record.ordering_on}.`,
                          )
                        : null,
                    node("p", {}, `Earned credit: ${calculationReasons[record.credit] || "Needs review"}.`),
                    node("p", {}, `GPA: ${calculationReasons[record.gpa] || "Needs review"}.`),
                    record.grading_republication_verified
                        ? node(
                              "p",
                              {},
                              "The recorded grading publication was verified as identical to this degree's scale. Its original reference is preserved.",
                          )
                        : null,
                ),
            );
        body.append(cards);
        if (!data.records.length) body.append(node("p", {}, "No current academic work is recorded."));
        body.append(
            node(
                "p",
                { role: "status" },
                data.records.length
                    ? `Showing ${offset + 1}–${Math.min(offset + 20, data.records.length)} of ${data.records.length} records.`
                    : "No contribution records to display.",
            ),
        );
        const pages = actions();
        if (offset > 0)
            pages.append(calculationButton("Previous contributions", () => renderCalculations(base, back, data, offset - 20)));
        if (offset + 20 < data.records.length)
            pages.append(calculationButton("Next contributions", () => renderCalculations(base, back, data, offset + 20)));
        body.append(pages);
        return body;
    }
    function verifyAcademicInputs(base, back) {
        return academicReads().verify(base, back);
    }
    function renderAcademicVerification(base, back, data) {
        const body = screen("Academic input verification", "STUDENT ACADEMIC RECORDS");
        const verificationButton = (...args) => degreeReads().button(body, ...args);
        const limited = data.status === "limited";
        const gaps = data.status === "history_gaps";
        body.append(
            node(
                "p",
                {},
                "Check current academic records against available registration, academic and transfer history references. This does not calculate degree completion, GPA or graduation eligibility, or certify a complete historical archive.",
            ),
            node(
                "article",
                { class: "audit-card" },
                node(
                    "h2",
                    {},
                    limited
                        ? "Verification reached its work limit"
                        : gaps
                          ? "Earlier history is unknown"
                          : "Available references checked",
                ),
                node(
                    "p",
                    { role: "status" },
                    limited
                        ? "No complete input set was produced. This is not a failed academic requirement. Ask the registrar to arrange a larger, controlled review."
                        : `${data.current_record_count} current academic record${data.current_record_count === 1 ? "" : "s"} checked.`,
                ),
                node(
                    "p",
                    {},
                    limited
                        ? "Verification has limits on records and history replay to keep requests responsive. A partial count or partial calculation is never shown."
                        : gaps
                          ? "Current records and their available references agree, but some earlier history was not recorded. Missing history has not been invented."
                          : "The checked records agree with their available history references. Grading, repeat and degree-allocation policies still need evaluation.",
                ),
            ),
            actions(
                verificationButton("Refresh verification", () => verifyAcademicInputs(base, back)),
                verificationButton("Back to academic work", back),
            ),
        );
        return body;
    }
    function academicWork(base, back, after = null, stack = [], matching = false) {
        return academicReads().work(base, back, after, stack, matching);
    }
    function renderAcademicWork(body, base, data, matching, resume) {
        const workButton = (...args) => degreeReads().button(body, ...args);
        body.append(
            node(
                "p",
                {},
                "Review this student's institutional and transfer work. These records have not been allocated to this program's requirements. This view does not calculate completion, GPA or graduation eligibility.",
            ),
            node(
                "p",
                {},
                "Grades and credits use retained record facts. Earlier records may have unknown history. Term labels marked current are navigation labels, not retained historical definitions. The list is not ordered by completion date.",
            ),
            actions(
                workButton("Credits & GPA", () =>
                    academicCalculations(base, resume),
                ),
                workButton("Review course placement", () =>
                    groupAllocation(base, resume),
                ),
                workButton("Verify academic inputs", () =>
                    verifyAcademicInputs(base, resume),
                ),
            ),
        );
        if (matching) {
            const context = data.matches_context;
            body.append(
                node(
                    "p",
                    {},
                    "Matches identify potential uses of this page's work. Repeat, sharing, quantity, residency and GPA rules still need evaluation. No course is applied, no totals are calculated and no requirement is marked complete.",
                ),
            );
            if (context) {
                body.append(
                    node(
                        "p",
                        { class: "audit-status" },
                        `${context.name} · ${context.academic_year_code} · Version ${context.version}`,
                    ),
                );
                if (context.cohort_changed)
                    body.append(
                        node(
                            "p",
                            { class: "alert alert-info", role: "status" },
                            "The matriculation cohort changed. These matches still use the retained requirement selection; ask the registrar to review it.",
                        ),
                    );
                if (context.approval_conflicts)
                    body.append(
                        node(
                            "p",
                            { class: "alert alert-warning", role: "status" },
                            "Some course approvals conflict. Review Student exceptions before applying work.",
                        ),
                    );
            } else
                body.append(
                    node(
                        "p",
                        { class: "alert alert-info", role: "status" },
                        "Select published degree requirements for this pursuit before checking course matches.",
                    ),
                );
        }
        const cards = node("div", { class: "audit-library-grid" });
        for (const item of data.items) {
            const grade = item.grade;
            const status =
                item.status === "V"
                    ? "Voided award"
                    : item.status === "W"
                      ? "Late drop"
                      : item.grade_recorded
                        ? "Grade recorded"
                        : item.credit_type === "transfer"
                          ? "Transfer award"
                          : "No final grade recorded";
            cards.append(
                node(
                    "article",
                    { class: "audit-card" },
                    node("h2", {}, `${item.course_code} · ${item.course_title}`),
                    node("p", {}, `${window.degreeProgressWorkOrigin(item)} · ${status}`),
                    node(
                        "p",
                        {},
                        `Term: ${item.term_code || "Unknown"}${item.term_code ? (item.term_label_retained ? " (retained)" : " (current label)") : ""}${item.completed_on ? ` · Completed ${item.completed_on}` : ""}${item.credit_type === "transfer" && item.academic_on ? ` · Sending period began ${item.academic_on}` : ""}`,
                    ),
                    node(
                        "p",
                        {},
                        `Attempted credits: ${text(item.attempted_milli)} · Awarded credits: ${text(item.completed_milli)}`,
                    ),
                    node(
                        "p",
                        {},
                        grade
                            ? `Retained grade: ${grade.code} · Grade points per course: ${text(grade.points_milli)}`
                            : item.grade_recorded
                              ? "Grade recorded; retained grade definition is unavailable."
                              : "No retained final grade.",
                    ),
                    grade
                        ? node(
                              "p",
                              {},
                              `Grade definition: ${grade.passes ? "passing" : "not passing"}; ${grade.counts_gpa ? "GPA eligible" : "excluded from GPA"}. Credit-weighted quality points: ${text(item.quality_points_milli)}.`,
                          )
                        : null,
                    node(
                        "p",
                        {},
                        `Course publication: ${item.course_version_id ? "retained reference" : "unknown"}.${item.credit_type === "institutional" ? ` Section publication: ${item.section_version_id ? "retained reference" : "unknown"}.` : ""}`,
                    ),
                    node(
                        "p",
                        {},
                        item.history_recorded
                            ? "Recorded history verified."
                            : "No recorded history; these are observed current facts.",
                    ),
                    item.earlier_history_unknown
                        ? node(
                              "p",
                              { class: "audit-status" },
                              "Earlier history is unknown. This record cannot establish all prior academic facts.",
                          )
                        : null,
                    matching && data.matches_context ? workMatches(item, data.match_limit) : null,
                ),
            );
        }
        body.append(cards);
        if (!data.items.length)
            body.append(node("p", { class: "audit-empty" }, "No current academic work on this page."));
    }
    function namedCardChecks(match) {
        if (!match.named_card_checks?.length) return null;
        const L = window.degreeEligibilityLabels;
        const origins = {
            any: L.named_card_origin_any,
            institutional: L.named_card_origin_institutional,
            transfer: L.named_card_origin_transfer,
        };
        return node('details', {class: 'mb-3'},
            node('summary', {}, L.named_card_checks),
            node('ul', {}, match.named_card_checks.map(check => node('li', {class: 'mb-2'},
                node('strong', {}, L.named_card_number.replace('{number}', () => check.requirement)),
                node('div', {}, L.named_card_origin.replace('{origin}', () => origins[check.credit_origin])),
                check.minimum_points_milli > 0 ? node('div', {}, L.named_card_points.replace(
                    '{points}', () => text(check.minimum_points_milli)
                )) : null,
                node('div', {}, check.explanation),
            ))),
            match.more_named_card_checks ? node('p', {}, L.more_named_card_checks) : null,
        );
    }
    function workMatches(item, limit) {
        const section = node(
            "section",
            { class: "audit-tree-section", "aria-label": "Course requirement matches" },
            node("h3", { class: "h6" }, "Requirement matches"),
        );
        if (item.saved_rule_matches_pending)
            section.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "This list covers named-course matches. Use Degree progress for saved-rule eligibility and complete course-group placement.",
                ),
            );
        const matches = item.requirement_matches || [];
        if (!matches.length)
            section.append(
                node(
                    "p",
                    {},
                    "Not listed in the selected requirements or their approved alternatives. This does not decide whether the work counts toward overall credits or GPA.",
                ),
            );
        for (const match of matches)
            section.append(
                node(
                    "div",
                    { class: "mb-3" },
                    node("h4", { class: "h6" }, match.group_name),
                    node("p", { class: "form-text" }, window.degreeGroupEligibilityText(match.work_eligibility, match.work_eligibility_context, match.work_evaluation_context)),
                    node(
                        "p",
                        {},
                        match.via_substitution && item.course_id === match.required_course_id
                            ? window.degreeEligibilityLabels.accepted_course_publication
                                .replace("{course}", () => `${match.required_course_code} · ${match.required_course_title}`)
                            : `${match.via_substitution ? "Approved alternative for" : "Listed course:"} ${match.required_course_code} · ${match.required_course_title}`,
                    ),
                    node("p", {}, match.explanation),
                    match.minimum_grade_points_milli != null
                        ? node(
                              "p",
                              { class: "form-text" },
                              `Group minimum per-course grade points: ${text(match.minimum_grade_points_milli)}`,
                          )
                        : null,
                    namedCardChecks(match),
                ),
            );
        if (item.more_requirement_matches)
            section.append(
                node(
                    "p",
                    { class: "audit-status" },
                    `Showing the first ${limit} matches for this record. More matches exist; this is not a complete allocation.`,
                ),
            );
        return section;
    }
    let degreeAssignmentRecovery = null;
    function studentChoices(base, current, back, finderHost = null) {
        degreeAssignmentRecovery ??= window.createStudentDegreeAssignment({ node, screen, post, request, task,
            active: workActive, controls: exceptionControls,
            onDecision: (root, controls) => { exceptionDecision = { root, controls }; },
            deny: () => denyStudentContext(dialog), tree: item => degreeTree(item), history: studentHistory });
        return degreeAssignmentRecovery.open(base, current, back, finderHost);
    }
    function studentHistory(base, back, expected = {}) {
        return degreeReads().history(base, back, expected);
    }

    const minimumLabels = {
        min_credits_milli: "Required credits",
        min_resident_milli: "Resident credits",
        min_cumulative_gpa_milli: "Cumulative GPA",
        min_overall_gpa_milli: "Overall GPA",
        min_final_resident_milli: "Final credits earned here",
        min_gpa_milli: "Minimum GPA",
        min_courses: "Required courses",
        min_course_grade_points_milli: "Minimum grade points per course",
        max_pass_fail_credits_milli: "Most pass/fail credits that count",
        max_transfer_credits_milli: "Most transfer credits that count",
    };
    const isLimit = (key) => key === "max_pass_fail_credits_milli" || key === "max_transfer_credits_milli";
    const isSequence = (key) => /^sequence:[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(String(key));
    const minimumLabel = (key, target = null) => isSequence(key)
        ? (target?.sequence ? `Course sequence · ${target.sequence.first_code} before ${target.sequence.then_code}` : "Course sequence")
        : minimumLabels[key];
    function groupMinimums(data, title = "Group minimums for this student") {
        const entries = Object.entries(data.effective_minimums.groups || {});
        if (!entries.length) return null;
        const section = node(
            "section",
            { class: "audit-tree", role: "group", "aria-label": "Group minimums" },
            node("h2", { class: "h5" }, title),
        );
        for (const [id, group] of entries) {
            const name =
                data.group_labels?.[id] ||
                data.targets?.find((target) => target.group_id === id)?.label ||
                "Course group";
            const detail = node(
                "details",
                { open: (data.affected_groups || []).includes(name) },
                node("summary", {}, name),
            );
            for (const [key, value] of Object.entries(group)) {
                if (
                    !Object.hasOwn(minimumLabels, key) ||
                    (key === "min_courses" && group.requirement_type !== "courses") ||
                    (key === "min_credits_milli" && group.requirement_type === "courses")
                )
                    continue;
                const amount = value == null ? "No minimum" : key === "min_courses" ? String(value) : text(value);
                detail.append(
                    node(
                        "p",
                        {},
                        `${minimumLabels[key]}: ${amount}${key === "min_course_grade_points_milli" && value != null ? ` out of ${scaleText(data.grade_scale?.maximum_milli ?? group.max_course_grade_points_milli)}` : ""}`,
                    ),
                );
            }
            section.append(detail);
        }
        return section;
    }
    function adjustmentLabel(p, data) {
        const d = p.definition;
        if (d.kind === "component_route") {
            const course = data?.substitution_details?.[p.adjustment_id];
            const target = data?.routing_components?.find((c) => c.version_id === d.target_version_id);
            return `${p.subject_label || `Course routing · ${course ? courseLabel(course) : "Retained course"}`} → ${p.scope_label || (target ? `${target.specialization ? `Specialization ${target.specialization.code}` : "Degree"} · ${target.name}` : "Retained curriculum component")}`;
        }
        if (d.kind === "placement") {
            if (p.subject_label) return `${p.subject_label} → ${p.scope_label}`;
            if (p.applicable === false) return "Course placement · retained approval for an earlier degree publication";
            const course = (data?.placement_courses || data?.courses)?.find(
                (c) => c.course_id === d.course_id && c.substitution_adjustment_id === d.substitution_adjustment_id,
            );
            const retained = data?.substitution_details?.[p.adjustment_id];
            const group = course?.placement_groups?.find((g) => g.id === d.group_id);
            if (retained)
                return `Course placement · ${courseLabel(retained)} → ${group?.name || data?.group_labels?.[d.group_id] || "Retained group"}`;
            return `Course placement · ${group ? `${group.course_code} · ${group.course_title}` : "Retained course"} → ${group?.name || data?.group_labels?.[d.group_id] || "Retained group"}`;
        }
        if (d.kind === "course_version") {
            const version = data?.substitution_details?.[p.adjustment_id];
            const required = data?.courses?.find((c) => c.course_id === d.course_id);
            return `${p.subject_label || `Course publication acceptance · ${required ? courseLabel(required) : "Retained course"}`} → ${p.replacement_label || (version ? `Version ${version.version} · ${courseLabel(version)}` : "Selected retained publication")}`;
        }
        if (d.kind === "substitution") {
            const required = data?.courses?.find((c) => c.course_id === d.course_id),
                replacement = data?.substitution_details?.[p.adjustment_id];
            return `${p.subject_label || `Course substitution · ${required ? courseLabel(required) : "Retained required course"}`} → ${p.replacement_label || (replacement ? courseLabel(replacement) : "Selected replacement publication")}`;
        }
        if (d.kind === "waiver") {
            if (p.subject_label) return p.subject_label;
            const c = data?.courses?.find((c) => c.course_id === d.course_id);
            return `Course waiver · ${c ? courseLabel(c) : "Retained course reference"}`;
        }
        const t = data?.targets?.find((t) => t.group_id === d.group_id && t.minimum === d.minimum);
        if (isSequence(d.minimum))
            return `${p.scope_label || t?.label || "Course group"} · ${p.subject_label || minimumLabel(d.minimum, t)} · waived`;
        return `${p.scope_label || t?.label || (d.group_id ? "Course group" : "Degree")} · ${minimumLabels[d.minimum]}: ${text(d.original_milli)} → ${text(d.required_milli)}`;
    }
    function previewCourseApprovals(data) {
        const replacements = {},
            publications = {};
        for (const item of data.items) {
            const d = item.definition;
            if (
                item.applicable &&
                d.kind === "course_version" &&
                data.effective_minimums.accepted_course_versions?.[d.course_id]?.[d.version_id]
            ) {
                (publications[d.course_id] ||= []).push(data.substitution_details[item.adjustment_id]);
            }
            if (!item.applicable || d.kind !== "substitution") continue;
            const effective = data.effective_minimums.substitutions[d.course_id];
            if (effective?.course_id === d.replacement_course_id && effective?.version_id === d.replacement_version_id)
                replacements[d.course_id] = data.substitution_details[item.adjustment_id];
        }
        return { waived_course_ids: data.effective_minimums.waived_course_ids, replacements, publications };
    }
    async function adjustedRequirements(base, back, withApprovals = true, backLabel = "Back to student exceptions") {
        const pendingView = screen("Requirements with approvals", "ONE STUDENT · ONE PROGRAM PURSUIT");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const data = await exceptionControls(pendingView).guard(async () => verifiedExceptionContext(await request(`${base}preview/`), base));
        if (!data || !workActive(pendingView)) return;
        const body = screen("Requirements with approvals", "ONE STUDENT · ONE PROGRAM PURSUIT");
        body.append(
            node(
                "p",
                {},
                "Inspect the selected publication with approved exceptions. This preview does not calculate completed coursework or degree eligibility.",
            ),
            actions(
                button("Refresh preview", () => adjustedRequirements(base, back, withApprovals, backLabel)),
                button(backLabel, back),
            ),
        );
        if (!data.requirements) {
            body.append(
                node(
                    "p",
                    { class: "audit-empty" },
                    "Assign published requirements before previewing this program pursuit.",
                ),
            );
            return;
        }
        const active = data.items.filter((item) => item.applicable),
            kinds = (kind) => active.filter((item) => item.definition.kind === kind).length,
            summary = [
                ["waiver", "course waiver"],
                ["substitution", "substitution approval"],
                ["course_version", "course-publication approval"],
                ["minimum", "minimum reduction"],
            ]
                .map(([kind, label]) => `${kinds(kind)} ${label}${kinds(kind) === 1 ? "" : "s"}`)
                .join(" · ");
        body.append(
            node("p", { class: "form-text" }, `Selected publication ${data.requirements.version} · ${summary}.`),
            node(
                "p",
                { class: "form-text" },
                "Waivers create no earned credit and do not lower group quantities or choose-count rules. Approved minimum reductions are shown separately.",
            ),
        );
        if (data.cohort_changed)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info", role: "status" },
                    "The matriculation cohort changed after this selection. The retained requirements stay selected until an authorized review changes them.",
                ),
            );
        const conflicts = [...new Set(Object.values(data.effective_minimums.substitution_conflicts || {}))];
        if (conflicts.length)
            body.append(
                node(
                    "section",
                    { class: "alert alert-info", role: "status" },
                    node("h2", { class: "h5" }, "Registrar review needed"),
                    node(
                        "p",
                        {},
                        "Conflicting substitutions are omitted from the adjusted preview. The published course requirement remains visible.",
                    ),
                    ...conflicts.map((message) => node("p", {}, message)),
                ),
            );
        const panel = node("section", { "aria-label": "Requirement preview" }),
            baseline = button("Published baseline", () => show(false)),
            adjusted = button("With approved exceptions", () => show(true));
        body.append(
            node(
                "div",
                { class: "audit-actions", role: "group", "aria-label": "Requirement view" },
                baseline,
                adjusted,
            ),
            panel,
        );
        function show(value) {
            withApprovals = value;
            baseline.setAttribute("aria-pressed", String(!value));
            adjusted.setAttribute("aria-pressed", String(value));
            panel.replaceChildren(
                node(
                    "p",
                    { role: "status", class: "audit-status" },
                    value ? "Viewing requirements with approved exceptions." : "Viewing the published baseline.",
                ),
                degreeTree(data.requirements, value ? data : null),
            );
        }
        show(withApprovals);
    }
    const decisionId = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    function exceptionReference(operation) {
        return node("p", { class: "text-break" }, exceptionLabels.receipt_reference, " ",
            node("code", { class: "text-reset" }, operation));
    }
    async function exceptionReceipt(base, operation, review = null) {
        const result = await post(base + "receipt/", { operation_id: operation });
        const saved = result?.receipt;
        const expected = review?.action === "revoke" ? review.previous : review?.adjustment;
        if (saved) verifiedExceptionContext(saved, base);
        if (!saved || saved.operation_id !== operation || !decisionId(saved.adjustment_id)
            || !["grant", "revoke"].includes(saved.action) || !Object.hasOwn(exceptionLabels.kinds, saved.kind)
            || (saved.action === "grant" ? saved.adjustment_id !== operation : saved.active || saved.adjustment_id === operation)
            || !Number.isSafeInteger(saved.version) || saved.version < 1 || typeof saved.active !== "boolean"
            || ![saved.recorded_at, saved.effective_at].every(date => typeof date === "string" && Number.isFinite(Date.parse(date)))
            || (review && (review.action !== saved.action || saved.adjustment_id !== expected?.adjustment_id
                || saved.kind !== expected?.definition?.kind))) {
            throw new Error(exceptionLabels.receipt_missing);
        }
        if (saved.kind === "minimum" && (!(Object.hasOwn(minimumLabels, saved.minimum) || isSequence(saved.minimum))
            || !Number.isSafeInteger(saved.original_milli) || !Number.isSafeInteger(saved.required_milli)
            || saved.required_milli < 0
            || (isLimit(saved.minimum) ? saved.original_milli >= saved.required_milli : saved.original_milli <= saved.required_milli)
            || (expected && ["minimum", "original_milli", "required_milli"]
                .some(key => expected.definition[key] !== saved[key])))) {
            throw new Error(exceptionLabels.receipt_missing);
        }
        return saved;
    }
    function showExceptionReceipt(saved, back) {
        const labels = exceptionLabels;
        const body = screen(labels.receipt_heading);
        const heading = node("h2", { class: "h4", tabindex: "-1" },
            saved.action === "grant" ? labels.grant : labels.revoke_receipt);
        body.append(heading, node("p", {}, labels.kinds[saved.kind]), exceptionReference(saved.operation_id));
        for (const line of [saved.component_label, saved.scope_label, saved.subject_label, saved.replacement_label]) {
            if (typeof line === "string" && line) body.append(node("p", { class: "text-break" }, line));
        }
        if (saved.kind === "minimum" && isSequence(saved.minimum)) {
            body.append(node("p", {}, "Course sequence waived for this student."));
        } else if (saved.kind === "minimum") {
            body.append(node("p", {}, minimumLabels[saved.minimum], " · ", (isLimit(saved.minimum)
                ? "Raised from {published} to {required}." : labels.reduction)
                .replaceAll("{published}", text(saved.original_milli))
                .replaceAll("{required}", text(saved.required_milli))));
        }
        if (saved.action === "revoke") {
            body.append(node("p", { class: "text-break" }, labels.original, " ", node("code", {}, saved.adjustment_id)));
        }
        body.append(node("p", {}, labels.version, " ", String(saved.version)),
            node("p", {}, labels.recorded_at, " ", saved.recorded_at),
            node("p", {}, labels.effective_at, " ", saved.effective_at),
            node("p", {}, saved.active ? labels.active : labels.inactive),
            button(labels.back, () => back()));
        heading.focus();
    }
    async function studentExceptions(studentId, assignmentId, back, componentBase = null, routing = false, observed = null) {
        const pendingView = screen(routing ? "Course routing" : "Student exceptions", "ONE STUDENT · ONE PROGRAM PURSUIT");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const base = componentBase || `/sis/students/${studentId}/programs/${assignmentId}/degree-adjustments/`,
            data = await exceptionControls(pendingView).guard(async () => verifiedExceptionContext(
                observed ?? await request(routing ? `${base}routing/` : base), base));
        const restore = current => studentExceptions(studentId, assignmentId, back, componentBase, routing, current);
        if (!data || !workActive(pendingView)) return;
        const body = screen(routing ? "Course routing" : "Student exceptions", "ONE STUDENT · ONE PROGRAM PURSUIT");
        if (data.component)
            body.append(node("h2", { class: "h4" }, `Specialization ${data.component.code} · ${data.component.title}`));
        if (routing)
            body.append(
                node(
                    "p",
                    {},
                    "Choose the degree or specialization that may use a course. Other components exclude that course identity, even when the program permits sharing. Grades, repeat rules and earned totals still apply. Changed curriculum assignments require a fresh routing approval or revocation.",
                ),
            );
        body.append(
            node(
                "p",
                {},
                "A course waiver removes the requirement to take that course throughout this program, across every group where it appears. It creates no earned credits or GPA points. A separate degree or dual-degree pursuit has its own approvals.",
            ),
            actions(
                ui.can?.("sis:degree-audit:adjust") && ui.can?.("sis:student:read") && data.selection
                    ? button(
                          routing ? "Route a course" : "Approve an exception",
                          () => exceptionEditor(base, data, restore),
                          "btn-primary",
                      )
                    : null,
                ...(data.selection && !routing
                    ? [button("Preview requirements with approvals", () => adjustedRequirements(base, restore))]
                    : []),
                ...(!componentBase && !routing && ui.can?.("sis:student:read")
                    ? [button("Course routing", () => studentExceptions(studentId, assignmentId, restore, null, true))]
                    : []),
                button("Exception history", () => exceptionHistory(base, restore)),
                button(
                    componentBase
                        ? "Back to assigned requirements"
                        : routing
                          ? "Back to student exceptions"
                          : "Back to degree requirements",
                    back,
                ),
            ),
        );
        if (ui.can?.("sis:degree-audit:adjust") && ui.can?.("sis:student:read")) {
            body.append(window.privateReceiptFinder({
                node, task, body, labels: exceptionLabels,
                read: operation => exceptionReceipt(base, operation),
                show: saved => showExceptionReceipt(saved, restore),
            }));
        }
        const degree = data.effective_minimums.degree;
        if (Object.keys(degree).length)
            body.append(
                node(
                    "section",
                    { class: "audit-tree" },
                    node("h2", { class: "h5" }, "Current minimums for this student"),
                    ...Object.entries(degree).map(([k, v]) =>
                        node("p", {}, `${minimumLabels[k]}: ${v === null ? "No minimum" : text(v)}`),
                    ),
                ),
            );
        const groups = groupMinimums(data);
        if (groups) body.append(groups);
        const conflicts = Object.values(data.effective_minimums.substitution_conflicts || {});
        if (conflicts.length)
            body.append(
                node(
                    "section",
                    { class: "alert alert-info", role: "status" },
                    node("h2", { class: "h5" }, "Registrar review needed"),
                    node(
                        "p",
                        {},
                        "Overlapping approvals need review before applying a substitution. An authorized registrar can review revocation below.",
                    ),
                    ...[...new Set(conflicts)].map((message) => node("p", {}, message)),
                ),
            );
        if (!data.items.length)
            body.append(
                node(
                    "p",
                    { class: "audit-empty" },
                    "No active exceptions. Published requirements remain the baseline.",
                ),
            );
        for (const p of data.items) {
            const card = node(
                "article",
                { class: "audit-library-card" },
                badge(p.applicable ? "Applies to this pursuit" : "Retained approval · outside current requirements"),
                node("h2", { class: "h5 mt-3" }, adjustmentLabel(p, data)),
            );
            if (p.component_label) card.append(node("p", { class: "fw-semibold" }, p.component_label));
            if (p.definition.kind === "component_route")
                card.append(
                    node(
                        "p",
                        {},
                        "This route reserves the course for its reviewed component. If the assignments changed, review a replacement or revoke this retained approval before combined progress can allocate work.",
                    ),
                );
            else if (p.definition.kind === "waiver")
                card.append(
                    node(
                        "p",
                        {},
                        "This course waiver follows the course throughout this program pursuit, without lowering credit or GPA minimums.",
                    ),
                );
            else if (p.definition.kind === "placement")
                card.append(
                    node(
                        "p",
                        {},
                        "Eligible work for this course is reserved for the chosen group. Its grade, publication, substitution and repeat requirements still apply.",
                    ),
                );
            else if (["substitution", "course_version"].includes(p.definition.kind))
                card.append(
                    node(
                        "p",
                        {},
                        "This approval uses the chosen course publication and applies to the reviewed degree version. It creates no earned credit or grade.",
                    ),
                );
            else
                card.append(
                    node(
                        "p",
                        {},
                        "This minimum exception applies to its reviewed curriculum component and publication.",
                    ),
                );
            if (ui.can?.("sis:degree-audit:adjust") && ui.can?.("sis:student:read"))
                card.append(button("Review revocation", () => exceptionRevoke(base, p, data, restore)));
            body.append(card);
        }
    }
    function exceptionEditor(base, data, back) {
        let body = screen("Review a student exception", "REGISTRAR APPROVAL"),
            kind = data.routing_components ? "component_route" : "waiver",
            selected = null,
            value = "",
            reason = "",
            query = "",
            page = 0,
            replacement = null,
            placementGroup = null,
            supportingWork = null,
            workSerial = 0,
            replacementSerial = 0,
            ruleSelectionSerial = 0,
            editRevision = 0,
            denied = false;
        const live = element => !denied && workActive(element);
        const purge = () => {
            denied = true; editRevision++; workSerial++; replacementSerial++; ruleSelectionSerial++;
            selected = null; replacement = null; supportingWork = null; placementGroup = null;
            value = ""; reason = "";
        };
        const post = (path, payload = {}) => exceptionControls(body, purge).guard(() => request(path, "POST", payload));
        const watch = () => {
            for (const event of ["input", "change", "click"]) body.addEventListener(event, () => { editRevision++; }, true);
        };
        watch();
        const restore = current => {
            data = current;
            if (selected && kind !== "rule_placement") {
                const choices = kind === "component_route" ? data.routing_components
                    : kind === "minimum" ? data.targets : kind === "placement" ? data.placement_courses || data.courses : data.courses;
                selected = choices.find(item => kind === "minimum"
                    ? item.group_id === selected.group_id && item.minimum === selected.minimum
                    : kind === "component_route" ? item.version_id === selected.version_id : item.course_id === selected.course_id
                        && (kind !== "placement" || item.substitution_adjustment_id === selected.substitution_adjustment_id)) || null;
            }
            if (placementGroup && !selected?.placement_groups?.some(item => item.id === placementGroup)) placementGroup = null;
            const old = body;
            body = screen("Review a student exception", "REGISTRAR APPROVAL");
            body.append(...old.childNodes);
            watch(); render();
            if (selected) selectTarget(selected, true);
        };
        body.append(
            node(
                "p",
                {},
                data.routing_components
                    ? "Choose a receiving component, select a published course, and review the restriction before approving. A route can be prepared before the student takes the course. It does not make ineligible work eligible."
                    : "Choose the course or minimum, explain the approval, and review its exact effect before confirming. Waivers target the whole pursuit; other exceptions apply to the selected degree or specialization and its groups. Substitutions use an explicit published replacement.",
            ),
        );
        const [source, inspector] = workbench(body, [
            [
                "1 · Choose an exception",
                data.routing_components
                    ? "Choose which assigned curriculum component may use the course."
                    : "Search the assigned published requirements. A waiver targets the course throughout the pursuit.",
            ],
            ["2 · Explain and review", "The approval applies only to this student-program pursuit."],
        ]);
        source.parentElement.classList.add("audit-adjustment-grid");
        const list = node("div"),
            description = node("p", { role: "status", class: "audit-status" }, "Choose a course or minimum to begin."),
            valueField = field("New required minimum", "", (v) => (value = v), { inputmode: "decimal" });
        valueField.hidden = true;
        const waiverButton = button("Course waiver", () => {
                kind = "waiver";
                selected = null;
                page = 0;
                render();
            }),
            minimumButton = button("Requirement minimum", () => {
                kind = "minimum";
                selected = null;
                page = 0;
                render();
            });
        const placementPanel = panel(
                "Choose the preferred group",
                "This reserves eligible work for this course identity to one group. You can optionally include a particular completed attempt; retained repeat, grade and publication rules still apply.",
            ),
            placementChoices = node("div", { class: "audit-version-list" });
        placementPanel.append(placementChoices);
        const workStatus = node("p", { role: "status", class: "audit-status" }, "Any policy-eligible coursework."),
            workChoices = node("div", { class: "audit-version-list" }),
            workPanel = panel("Supporting coursework (optional)", "A selected attempt must remain eligible. Under all-eligible repeats, other eligible awards still contribute. Overall earned credit and GPA are unchanged.");
        workPanel.append(
            workStatus,
            button("Choose supporting coursework", async () => {
                if (!selected) throw new Error("Choose a course first.");
                const course = selected.course_id,
                    serial = ++workSerial,
                    result = await post(`${base}placement-work/`, { course_id: course });
                if (serial !== workSerial || selected?.course_id !== course || !live(workPanel)) return;
                showWork(result.items);
            }),
            button("Use any eligible coursework", () => resetWork()),
            workChoices,
        );
        placementPanel.append(workPanel);
        function resetWork() {
            workSerial++;
            supportingWork = null;
            workStatus.textContent = "Any policy-eligible coursework.";
            workChoices.replaceChildren();
        }
        function showWork(items, offset = 0) {
            workChoices.replaceChildren();
            if (!items.length) workChoices.append(node("p", {}, "No current verified passing attempts are available for this course. You can keep the preference open to future eligible work."));
            for (const item of items.slice(offset, offset + 10)) {
                const choose = button(`Include ${item.label}`, () => {
                    supportingWork = item;
                    workStatus.textContent = `Selected: ${item.label}`;
                    showWork(items, offset);
                });
                choose.setAttribute("aria-pressed", String(supportingWork?.id === item.id));
                workChoices.append(node("article", { class: "audit-source-card" }, choose));
            }
            if (offset) workChoices.append(button("Previous attempts", () => showWork(items, offset - 10)));
            if (offset + 10 < items.length) workChoices.append(button("More attempts", () => showWork(items, offset + 10)));
        }
        placementPanel.hidden = true;
        const placementButton = button("Course placement", () => {
            kind = "placement";
            selected = null;
            placementGroup = null;
            page = 0;
            render();
        });
        const rulePlacementButton = button("Find a rule-matched course", async () => {
            kind = "rule_placement";
            selected = null;
            replacement = null;
            placementGroup = null;
            render();
            await replacementCourses();
        });
        function renderPlacementGroups() {
            placementChoices.replaceChildren();
            workPanel.hidden = !selected;
            if (!selected) {
                placementChoices.append(
                    node(
                        "p",
                        {},
                        "Choose a curriculum course or approved substitute first. No group is selected automatically.",
                    ),
                );
                return;
            }
            for (const group of selected.placement_groups || []) {
                const choose = button(`Use in ${group.name}`, () => {
                    placementGroup = group.id;
                    renderPlacementGroups();
                });
                choose.setAttribute("aria-pressed", String(placementGroup === group.id));
                placementChoices.append(
                    node(
                        "article",
                        { class: "audit-source-card" },
                        node("p", {}, `${group.course_code} · ${group.course_title}`),
                        ...(selected.substitution_adjustment_id
                            ? [
                                  node(
                                      "p",
                                      {},
                                      `Approved substitute version ${selected.version} for ${group.required_course_code} · ${group.required_course_title}.`,
                                  ),
                              ]
                            : []),
                        ...(group.rules
                            ? [
                                  node(
                                      "p",
                                      {},
                                      `Matches: ${group.rules
                                          .slice(0, 5)
                                          .map((r) => `${r.code} · ${r.title} (revision ${r.revision})`)
                                          .join(
                                              "; ",
                                          )}${group.rules.length > 5 ? `; ${group.rules.length - 5} more retained rule cards` : ""}`,
                                  ),
                              ]
                            : []),
                        choose,
                    ),
                );
            }
        }
        const replacementPanel = panel(
                "Choose the course publication",
                "Choose an exact published version. A course-publication approval stays on the same course; a substitution uses a different course. This does not require completed student work.",
            ),
            replacementList = node("div"),
            replacementStatus = node(
                "p",
                { role: "status", class: "audit-status" },
                "No replacement publication selected.",
            );
        replacementPanel.hidden = true;
        replacementPanel.append(replacementStatus, replacementList);
        const substitutionButton = button("Course substitution", async () => {
            kind = "substitution";
            selected = null;
            replacement = null;
            page = 0;
            render();
            await replacementCourses();
        });
        const versionButton = button("Accept course publication", () => {
            kind = "course_version";
            selected = null;
            replacement = null;
            page = 0;
            render();
            replacementList.replaceChildren(node("p", {}, "Choose a curriculum course, then browse its publications."));
        });
        const targetSearch = search("Search exception targets", "", (q) => {
            query = q;
            page = 0;
            render();
        });
        source.append(
            ...(data.routing_components
                ? []
                : [
                      actions(
                          waiverButton,
                          substitutionButton,
                          versionButton,
                          placementButton,
                          rulePlacementButton,
                          minimumButton,
                      ),
                  ]),
            targetSearch,
            list,
        );
        inspector.append(
            description,
            valueField,
            replacementPanel,
            placementPanel,
            node(
                "p",
                { class: "form-text" },
                "Enter the new required value, not the amount to subtract. A waiver never creates earned credit or changes other requirement minimums.",
            ),
            field("Reason for student exception", "", (v) => (reason = v), { maxlength: 1000 }),
            actions(
                button(
                    "Review exception",
                    async () => {
                        if (!selected || !reason.trim())
                            throw new Error("Choose an exception target and enter its approval reason.");
                        if (["placement", "rule_placement"].includes(kind) && !placementGroup)
                            throw new Error("Choose the group that should receive this course's eligible work.");
                        if (["substitution", "course_version", "component_route"].includes(kind) && !replacement)
                            throw new Error(
                                kind === "course_version"
                                    ? "Choose an explicit published version of this course."
                                    : "Choose an explicit published replacement course version.",
                            );
                        if (kind === "minimum" && selected.minimum === "min_courses" && !/^\d{1,3}$/.test(value))
                            throw new Error("Use a whole number of courses for this minimum.");
                        const definition =
                            kind === "rule_placement"
                                ? {
                                      kind: "placement",
                                      course_id: selected.course_id,
                                      group_id: placementGroup,
                                      rule_course_version_id: replacement.version_id,
                                  }
                                : kind === "component_route"
                                  ? {
                                        kind,
                                        course_id: replacement.course_id,
                                        course_version_id: replacement.version_id,
                                        target_version_id: selected.version_id,
                                    }
                                  : kind === "waiver"
                                    ? { kind, course_id: selected.course_id }
                                    : kind === "course_version"
                                      ? { kind, course_id: selected.course_id, version_id: replacement.version_id }
                                      : kind === "placement"
                                        ? {
                                              kind,
                                              course_id: selected.course_id,
                                              group_id: placementGroup,
                                              ...(selected.substitution_adjustment_id
                                                  ? { substitution_adjustment_id: selected.substitution_adjustment_id }
                                                  : {}),
                                          }
                                        : kind === "substitution"
                                          ? {
                                                kind,
                                                course_id: selected.course_id,
                                                replacement_course_id: replacement.course_id,
                                                replacement_version_id: replacement.version_id,
                                            }
                                          : {
                                                kind,
                                                group_id: selected.group_id,
                                                minimum: selected.minimum,
                                                required_milli: isSequence(selected.minimum) ? 0 : milli(value),
                                            };
                        if (["placement", "rule_placement"].includes(kind) && supportingWork)
                            definition.work_id = supportingWork.id;
                        const revision = ++editRevision;
                        const reviewed = await post(`${base}review/`, { definition, reason });
                        if (!live(body) || revision !== editRevision) return;
                        exceptionConfirmation(base, reviewed, data, back, restore);
                    },
                    "btn-primary",
                ),
                button("Back to student exceptions", back),
            ),
        );
        function selectTarget(t, preserve = false) {
            selected = t;
            if (!preserve) resetWork();
            if (kind === "course_version" && !preserve) {
                replacement = null;
                replacementStatus.textContent = "No course publication selected.";
                task(() => replacementVersions({ id: t.course_id }, replacementList), replacementPanel);
            }
            if (!preserve) placementGroup = null;
            renderPlacementGroups();
            description.textContent =
                kind === "component_route"
                    ? `Route eligible course work only to ${t.name}. This does not change earned credits, GPA or course eligibility.`
                    : kind === "waiver"
                      ? `Waive ${courseLabel(t)} for this program. Appears in: ${t.groups.join(", ")}.`
                      : kind === "placement"
                        ? `Choose which retained group may use eligible ${courseLabel(t)} work. Other groups will not use this course identity while the preference is active.`
                        : kind === "course_version"
                          ? `Accept an additional publication of ${courseLabel(t)} for this student's selected degree. The course record and earlier publications remain unchanged.`
                          : kind === "substitution"
                            ? `Replace required ${courseLabel(t)}. Appears in: ${t.groups.join(", ")}.`
                            : isSequence(t.minimum)
                              ? `${t.label} · ${minimumLabel(t.minimum, t)}. Waive this required order for this student. The courses, grades and credits stay as recorded.`
                              : isLimit(t.minimum)
                                ? `${t.label} · ${minimumLabels[t.minimum]}. Published limit: ${text(t.original_milli)}. Enter a higher limit; enter the group total to remove the limit for this student.`
                                : `${t.label} · ${minimumLabels[t.minimum]}. Published minimum: ${text(t.original_milli)}.`;
            valueField.hidden = kind !== "minimum" || isSequence(t.minimum);
            if (kind === "minimum" && isLimit(t.minimum)) {
                if (!preserve) value = text(t.original_milli + 1000);
                const input = valueField.querySelector("input");
                input.type = "number";
                input.min = text(t.original_milli + 1);
                input.removeAttribute("max");
                input.step = "0.001";
                input.inputMode = "decimal";
                input.value = value;
                input.focus();
            } else if (kind === "minimum" && !isSequence(t.minimum)) {
                if (!preserve) value = text(t.original_milli);
                const input = valueField.querySelector("input");
                input.type = "number";
                input.min = "0";
                input.step = t.minimum === "min_courses" ? "1" : "0.001";
                input.max =
                    t.minimum === "min_courses"
                        ? String(t.original_milli / 1000 - 1)
                        : text(t.original_milli);
                input.inputMode = t.minimum === "min_courses" ? "numeric" : "decimal";
                input.value = value;
                input.focus();
            }
        }
        function render() {
            ruleSelectionSerial++;
            if (!selected) resetWork();
            const ruleMode = kind === "rule_placement";
            targetSearch.hidden = ruleMode;
            list.hidden = ruleMode;
            if (ruleMode) source.append(replacementPanel);
            else inspector.insertBefore(replacementPanel, placementPanel);
            replacementPanel.hidden = !["substitution", "course_version", "component_route", "rule_placement"].includes(
                kind,
            );
            rulePlacementButton.setAttribute("aria-pressed", String(ruleMode));
            versionButton.setAttribute("aria-pressed", String(kind === "course_version"));
            placementPanel.hidden = !["placement", "rule_placement"].includes(kind);
            placementButton.setAttribute("aria-pressed", String(kind === "placement"));
            renderPlacementGroups();
            substitutionButton.setAttribute("aria-pressed", String(kind === "substitution"));
            waiverButton.setAttribute("aria-pressed", String(kind === "waiver"));
            minimumButton.setAttribute("aria-pressed", String(kind === "minimum"));
            if (!selected) {
                valueField.hidden = true;
                description.textContent = ruleMode
                    ? "Find a published course on the left, then choose a matching group. This checks retained course classifications, not grades or earned work. No group is selected automatically."
                    : "Choose a course or minimum to begin.";
            }
            list.replaceChildren();
            if (ruleMode) return;
            const sourceChoices =
                kind === "component_route"
                    ? data.routing_components
                    : kind === "placement"
                      ? data.placement_courses || data.courses
                      : kind !== "minimum"
                        ? data.courses
                        : data.targets;
            const all = sourceChoices.filter((t) =>
                (kind === "component_route"
                    ? `${t.name} ${t.specialization?.code || "Degree"}`
                    : kind !== "minimum"
                      ? `${t.code} ${t.title}`
                      : `${t.label} ${minimumLabel(t.minimum, t)}`
                )
                    .toLowerCase()
                    .includes(query.toLowerCase()),
            );
            for (const t of all.slice(page * 30, (page + 1) * 30)) {
                const label =
                    kind === "component_route"
                        ? `${t.specialization ? `Specialization ${t.specialization.code}` : "Degree"} · ${t.name}`
                        : kind !== "minimum"
                          ? `${courseLabel(t)}${t.substitution_adjustment_id ? ` · Approved substitute version ${t.version} for ${t.required_course_code}` : ""}`
                          : isSequence(t.minimum)
                            ? `${t.label} · ${minimumLabel(t.minimum, t)}`
                            : `${t.label} · ${minimumLabels[t.minimum]} · ${text(t.original_milli)}`;
                list.append(
                    node(
                        "article",
                        { class: "audit-source-card" },
                        button(label, () => selectTarget(t)),
                    ),
                );
            }
            if (!all.length)
                list.append(node("p", {}, "No matching requirements. Review the selected degree publication."));
            const pages = actions();
            if (page)
                pages.append(
                    button("Previous targets", () => {
                        page--;
                        render();
                    }),
                );
            if ((page + 1) * 30 < all.length)
                pages.append(
                    button("More targets", () => {
                        page++;
                        render();
                    }),
                );
            list.append(pages);
        }
        async function replacementCourses(query = "", after = null, stack = []) {
            const serial = ++replacementSerial;
            const result = await post(`${base}replacement-courses/`, {
                ...(query ? { search: query } : {}),
                ...(after ? { after } : {}),
            });
            if (serial !== replacementSerial || !live(replacementPanel)) return;
            replacementList.replaceChildren(
                search(kind === "rule_placement" ? "Rule course search" : "Replacement course search", query, (q) =>
                    replacementCourses(q),
                ),
            );
            replacementStatus.textContent = replacement
                ? `Chosen version ${replacement.version} · ${courseLabel(replacement)} · ${text(replacement.credits_milli)} credits`
                : "No replacement publication selected.";
            for (const course of result.items) {
                const versions = node("div", { class: "audit-version-list" }),
                    card = node(
                        "details",
                        { class: "audit-source-card" },
                        node("summary", {}, `${courseLabel(course)} · catalog entry`),
                        versions,
                    );
                let loaded = false;
                card.addEventListener("toggle", () => {
                    if (card.open && !loaded) {
                        loaded = true;
                        task(async () => {
                            try {
                                await replacementVersions(course, versions);
                            } catch (error) {
                                loaded = false;
                                fail(error);
                            }
                        }, card);
                    }
                });
                replacementList.append(card);
            }
            if (!result.items.length)
                replacementList.append(
                    node("p", {}, "No matching catalog entries. Try a different course code or title."),
                );
            pager(replacementList, result, after, stack, (next, previous) => replacementCourses(query, next, previous));
        }
        async function replacementVersions(course, target, cursor = null, stack = []) {
            const expectedCourse = kind === "course_version" ? selected?.course_id : null;
            const result = await post(`${base}replacement-courses/${course.id}/versions/`, cursor ? { cursor } : {});
            if (
                !live(target) ||
                (expectedCourse !== null && (kind !== "course_version" || selected?.course_id !== expectedCourse))
            )
                return;
            target.replaceChildren();
            for (const version of result.items)
                target.append(
                    node(
                        "article",
                        { class: "audit-version-card" },
                        node("p", {}, `${courseLabel(version)} · ${text(version.credits_milli)} credits`),
                        button(
                            `${kind === "course_version" ? "Accept publication" : ["component_route", "rule_placement"].includes(kind) ? "Select course" : "Select replacement"} version ${version.version}`,
                            async () => {
                                replacement = version;
                                if (kind === "rule_placement") {
                                    selected = null;
                                    placementGroup = null;
                                    renderPlacementGroups();
                                    const generation = ++ruleSelectionSerial;
                                    let result;
                                    try {
                                        result = await post(`${base}placement-groups/`, {
                                            course_id: version.course_id,
                                            course_version_id: version.version_id,
                                        });
                                    } catch (error) {
                                        if (
                                            generation === ruleSelectionSerial &&
                                            kind === "rule_placement" &&
                                            live(replacementPanel)
                                        )
                                            throw error;
                                        return;
                                    }
                                    if (
                                        generation !== ruleSelectionSerial ||
                                        kind !== "rule_placement" ||
                                        !live(replacementPanel)
                                    )
                                        return;
                                    resetWork();
                                    selected = result;
                                    description.textContent = `${courseLabel(result)} · Publication ${version.version}. Reviewed against ${result.requirements_name}. ${result.placement_groups.length ? "Choose a matching group below." : "No retained saved-rule group matches this publication. Choose another course or publication."}`;
                                    renderPlacementGroups();
                                }
                                replacementStatus.textContent = `Chosen version ${version.version} · ${courseLabel(version)} · ${text(version.credits_milli)} credits`;
                            },
                        ),
                    ),
                );
            if (!result.items.length)
                target.append(
                    node(
                        "p",
                        {},
                        "No published versions. Catalog staff must approve a course publication before it can be a replacement.",
                    ),
                );
            pager(
                target,
                result,
                cursor,
                stack,
                (next, previous) => replacementVersions(course, target, next, previous),
                "next_cursor",
            );
        }
        render();
        if (data.routing_components) task(() => replacementCourses(), replacementPanel);
    }
    function exceptionConfirmation(base, reviewed, data, back, change) {
        const body = screen(
            reviewed.action === "revoke" ? "Confirm exception revocation" : "Confirm student exception",
        );
        const p = reviewed.action === "revoke" ? reviewed.previous : reviewed.adjustment;
        body.append(
            node(
                "h2",
                { class: "h4" },
                adjustmentLabel(p, {
                    ...data,
                    substitution_details: { ...data.substitution_details, ...reviewed.substitution_details },
                }),
            ),
            node("p", {}, `Reason: ${reviewed.reason}`),
        );
        if (p.component_label) body.append(node("p", { class: "fw-semibold" }, p.component_label));
        if (reviewed.previous && reviewed.action === "grant")
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "This replaces the earlier active approval for this target. Its decision history is retained.",
                ),
            );
        if (p.definition.kind === "component_route")
            body.append(
                node(
                    "p",
                    {},
                    reviewed.action === "revoke"
                        ? "Revoking this route restores normal component choices under the retained sharing policy. Earned totals are preserved."
                        : "Only the chosen curriculum component may use eligible work for this course. This restricts all publications and retakes of that course identity, without granting eligibility, credit or GPA points. A changed set of assigned requirements needs another review.",
                ),
            );
        if (p.definition.kind === "waiver")
            body.append(
                node(
                    "p",
                    {},
                    reviewed.action === "revoke"
                        ? "Revoking this waiver restores the course requirement wherever it applies in this program."
                        : `This course waiver applies throughout this program. It currently appears in: ${reviewed.affected_groups.join(", ")}. Earned credit, grades and GPA points stay unchanged.`,
                ),
            );
        if (p.definition.kind === "placement")
            body.append(
                node(
                    "p",
                    {},
                    reviewed.action === "revoke"
                        ? "Revoking this preference restores normal eligible group choices under the retained sharing policy. No course is applied automatically."
                        : "Eligible work for this course will be considered only in the chosen group for this selected degree publication. Other courses retain their normal sharing rules. This does not guarantee a complete placement, override a grade/publication requirement, or change earned credits, GPA or charges. The same rule applies to eligible retake evidence; it does not select a particular attempt.",
                ),
            );
        if (p.definition.kind === "placement" && p.definition.rule_ids)
            body.append(
                node(
                    "p",
                    {},
                    `This course publication matched ${p.definition.rule_ids.length} retained rule card${p.definition.rule_ids.length === 1 ? "" : "s"} in the chosen group. This preference grants no publication acceptance or course substitution. Each actual attempt still needs to match the group's rules and grade requirements.`,
                ),
            );
        if (p.definition.kind === "placement" && p.definition.work_label)
            body.append(node("p", {}, `Supporting coursework: ${p.definition.work_label}. This restricts policy-eligible evidence and cannot change earned totals or GPA. If that attempt becomes unavailable, another attempt is not substituted automatically.`));
        if (p.definition.kind === "placement" && p.definition.substitution_adjustment_id)
            body.append(
                node(
                    "p",
                    {},
                    "This placement was reviewed against an existing substitution approval. Course eligibility still requires a current approval; this separate group restriction remains until replaced or revoked. It never approves a substitute by itself.",
                ),
            );
        if (["substitution", "course_version"].includes(p.definition.kind)) {
            const selected =
                reviewed.substitution_details?.[p.adjustment_id] || data.substitution_details?.[p.adjustment_id];
            body.append(
                node(
                    "p",
                    {},
                    p.definition.kind === "course_version"
                        ? reviewed.action === "revoke"
                            ? "This decision removes only this student's additional publication allowance. It preserves the accepted course record and earlier approval."
                            : "This publication may satisfy the same course's named requirements in this selected degree. Other publication approvals remain separate. Course awards, credits, grades and transcript labels are preserved."
                        : reviewed.action === "revoke"
                          ? "Revoking this substitution restores the original course requirement. Earned coursework and grades are preserved."
                          : "This replacement may satisfy the original course requirement in the reviewed program. Earned credit and grades come from actual coursework; this approval creates neither.",
                ),
            );
            if (selected)
                body.append(
                    node(
                        "p",
                        {},
                        `Chosen ${p.definition.kind === "course_version" ? "course" : "replacement"} publication: version ${selected.version} · ${courseLabel(selected)} · ${text(selected.credits_milli)} credits`,
                    ),
                );
        }
        body.append(
            node(
                "section",
                { class: "audit-tree" },
                node(
                    "h2",
                    { class: "h5" },
                    data.component
                        ? "Specialization minimums after this decision"
                        : "Degree minimums after this decision",
                ),
                ...Object.entries(reviewed.effective_minimums.degree).map(([k, v]) =>
                    node("p", {}, `${minimumLabels[k]}: ${v === null ? "No minimum" : text(v)}`),
                ),
            ),
            ...[
                groupMinimums(reviewed, "Group minimums after this decision"),
                p.definition?.minimum === "min_courses"
                    ? node(
                          "p",
                          { class: "form-text" },
                          "Required course lists and choose-count rules remain in force. This changes only the group's course-count minimum.",
                      )
                    : p.definition?.minimum === "min_course_grade_points_milli"
                      ? node(
                            "p",
                            { class: "form-text" },
                            "This changes the per-course grade-point threshold for this group. Recorded grades, grading scales and other groups retain their own values.",
                        )
                      : null,
            ].filter(Boolean),
        );
        const operation = reviewed.action === "revoke"
            ? reviewed.adjustment.decision_id : reviewed.adjustment.adjustment_id;
        if (decisionId(operation)) {
            body.append(exceptionReference(operation), node("p", { class: "form-text" }, exceptionLabels.keep));
        }
        const controls = exceptionControls(body);
        exceptionDecision = { root: body, controls };
        const contextPath = data.routing_components ? `${base}routing/` : base;
        const currentContext = async () => verifiedExceptionContext(await request(contextPath), base);
        const revise = button(exceptionLabels.change, async () => {
            if (controls.pending || !workActive(body)) return;
            const current = await controls.guard(currentContext);
            if (current && workActive(body)) await change(current);
        });
        const cancel = button(exceptionLabels.back, () => { if (!controls.pending) return back(); });
        body.append(actions(revise, cancel));
        controls.mount(body, {
            label: reviewed.action === "revoke" ? exceptionLabels.revoke : exceptionLabels.approve,
            revise: [revise, cancel],
            checkSaved: {
                label: exceptionLabels.check,
                failed: exceptionLabels.receipt_missing,
                available: () => decisionId(operation),
                read: () => controls.guard(async () => {
                    await exceptionReceipt(base, operation, reviewed);
                    if (workActive(body)) return currentContext();
                }),
            },
            commit: () => controls.guard(async () => {
                await post(`${base}commit/`, { review_token: reviewed.review_token });
                if (!workActive(body)) return null;
                try { return await currentContext(); }
                catch (error) {
                    if (![401, 403, 404].includes(error.status)) error.status = 503;
                    throw error;
                }
            }),
            saved: current => { if (workActive(body)) return back(current); },
        });
    }
    function exceptionRevoke(base, p, data, back) {
        let reason = "",
            body = screen("Review exception revocation");
        let revision = 0;
        const restore = current => {
            const active = current.items.find(item => item.adjustment_id === p.adjustment_id);
            if (!active) return back(current);
            p = active; data = current;
            const old = body;
            body = screen("Review exception revocation");
            body.append(...old.childNodes);
        };
        body.append(
            node("h2", { class: "h4" }, adjustmentLabel(p, data)),
            node(
                "p",
                {},
                "Revocation retains the approval and records a new decision. Published requirements and other student programs remain unchanged.",
            ),
            field("Reason for revocation", "", (v) => { reason = v; revision++; }, { maxlength: 1000 }),
            actions(
                button(
                    "Prepare revocation",
                    async () => {
                        if (!reason.trim()) throw new Error("Enter a reason for revocation.");
                        const current = ++revision;
                        const reviewed = await exceptionControls(body).guard(() =>
                            post(`${base}revoke-review/`, { adjustment_id: p.adjustment_id, reason }));
                        if (!workActive(body) || current !== revision) return;
                        exceptionConfirmation(
                            base,
                            reviewed,
                            data,
                            back,
                            restore,
                        );
                    },
                    "btn-primary",
                ),
                button("Back to student exceptions", back),
            ),
        );
    }
    async function exceptionHistory(base, back, cursor = null, stack = []) {
        const pendingView = screen("Student exception history");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        let data;
        try {
            data = verifiedExceptionContext(await post(`${base}history/`, cursor ? { cursor } : {}), base);
        } catch (error) {
            if (!workActive(pendingView) || studentContext?.denied) return;
            const notice = node('p', { role: 'alert', tabindex: '-1' }, exceptionLabels.history_failed);
            pendingView.replaceChildren(notice, actions(button(exceptionLabels.history_retry,
                () => exceptionHistory(base, back, cursor, stack)), button('Back to student exceptions', back)));
            notice.focus();
            return;
        }
        if (!workActive(pendingView)) return;
        if (data.cursor !== cursor || !Array.isArray(data.items) || data.items.length > 10
            || data.items.some((item, index) => !Number.isSafeInteger(item?.version) || item.version < 1
                || (index > 0 && item.version <= data.items[index - 1].version)
                || !['grant', 'revoke'].includes(item.action))
            || (data.next_cursor !== null && (typeof data.next_cursor !== 'string' || data.next_cursor === ''
                || data.next_cursor === cursor || stack.includes(data.next_cursor)))) {
            denyStudentContext(dialog);
            return;
        }
        const body = screen("Student exception history");
        body.append(
            node(
                "p",
                {},
                "Approvals, replacements and revocations remain recorded. This view contains decision references without protected approval narratives.",
            ),
        );
        for (const p of data.items)
            body.append(
                node(
                    "article",
                    { class: "audit-library-card" },
                    node(
                        "h2",
                        { class: "h5" },
                        `Decision ${p.version} · ${p.action === "grant" ? "Approved" : "Revoked"}`,
                    ),
                    p.definition ? node("p", {}, adjustmentLabel(p, null)) : null,
                    node("p", {}, `Effective ${p.effective_at}. Recorded ${p.recorded_at}.`),
                ),
            );
        if (!data.items.length) body.append(node("p", {}, "No exception decisions yet."));
        pager(
            body,
            data,
            cursor,
            stack,
            (next, previous) => exceptionHistory(base, back, next, previous),
            "next_cursor",
        );
        body.append(button("Back to student exceptions", back));
    }
    async function gradingContext(select, back, query = "") {
        const pendingView = screen("Choose a grading context");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const rows = await post("/sis/ui/data/programs/", query ? { search: query } : {});
        if (!pendingView.isConnected) return;
        const body = screen("Choose a grading context");
        body.append(
            node(
                "p",
                {},
                "This only selects the scale used to author this reusable group. The group has no program owner; each degree uses its own resolved scale.",
            ),
            button("Use global grading scale", async () =>
                select(null, (await request("/sis/grading-scales/global/")).scale),
            ),
            search("Find a program grading context", query, (q) => gradingContext(select, back, q)),
        );
        for (const p of rows.items)
            body.append(
                button(`Use ${p.code} grading context`, async () =>
                    select(p.id, (await request(`/sis/programs/${p.id}/grading-scale/`)).scale),
                ),
            );
        body.append(button("Back to group draft", back));
    }
    async function gradingScale(program = null, back = null, state = null, accepted = null) {
        const pendingView = screen(program ? "Program grading scale" : "Global grading scale", "GRADING POLICY");
        pendingView.append(node("p", { role: "status", class: "form-text" }, "Loading academic requirements…"));
        const base = program ? `/sis/programs/${program}/grading-scale/` : "/sis/grading-scales/global/";
        const labels = ui.scaleLabels;
        const approval = window.createGradingScaleApproval({
            node, button, post, base, program, labels, active: workActive, controls: exceptionControls,
        });
        let data;
        try {
            data = state?.data || await exceptionControls(pendingView).guard(() => request(base));
            if (!workActive(pendingView)) return;
            if (data?.program_id !== program || !/^[a-f0-9]{64}$/.test(data.revision)) throw new Error();
        } catch (error) {
            if (!workActive(pendingView) || [401, 403, 404].includes(error.status)) return;
            const retry = button(labels.scale_current, () => gradingScale(program, back, null, accepted));
            pendingView.replaceChildren(retry);
            approval.lookup(pendingView, accepted);
            if (!accepted) retry.focus();
            return;
        }
        let rows =
            state?.rows ||
            data.scale.definition.grades.map((g) => ({
                ...g,
                min_score_milli: text(g.min_score_milli),
                max_score_milli: text(g.max_score_milli),
                points_milli: text(g.points_milli),
            }));
        let inherit = state?.inherit ?? Boolean(program && data.scale.source !== "program");
        let reason = state?.reason || "",
            active = state?.active ?? 0;
        const restore = () => gradingScale(program, back, { data, rows, inherit, reason, active });
        if (!pendingView.isConnected) return;
        const body = screen(program ? "Program grading scale" : "Global grading scale", "GRADING POLICY");
        let validationErrors = [];
        function markScaleErrors() {
            for (const input of dialog.querySelectorAll("input[name]")) {
                const errorId = `${input.id}-scale-error`;
                document.getElementById(errorId)?.remove();
                input.classList.remove("is-invalid");
                input.removeAttribute("aria-invalid");
                const descriptions = (input.getAttribute("aria-describedby") || "")
                    .split(" ")
                    .filter((id) => id && id !== errorId);
                const error = validationErrors.find((entry) => entry.field === input.name);
                if (error) {
                    input.classList.add("is-invalid");
                    input.setAttribute("aria-invalid", "true");
                    descriptions.push(errorId);
                    input.parentElement.append(
                        node("p", { id: errorId, class: "invalid-feedback d-block audit-field-error" }, error.message),
                    );
                }
                if (descriptions.length) input.setAttribute("aria-describedby", descriptions.join(" "));
                else input.removeAttribute("aria-describedby");
            }
        }
        function clearScaleErrors() {
            validationErrors = [];
            markScaleErrors();
            dialog.querySelector('[role="alert"]').hidden = true;
        }
        function showScaleErrors(error) {
            validationErrors = error.fields || [];
            const firstGrade = validationErrors
                .map((entry) => /^definition\.grades\.(\d+)\./.exec(entry.field))
                .find(Boolean);
            if (firstGrade && rows[Number(firstGrade[1])]) {
                active = Number(firstGrade[1]);
                render();
            } else markScaleErrors();
            fail(error);
        }

        body.append(
            node(
                "p",
                {},
                program
                    ? "This program uses the global scale until you approve a complete program override. Other programs are unaffected."
                    : "The global scale applies to programs without an override. Grade-point maximums are derived from the grade definitions.",
            ),
        );
        const [source, canvas, inspector] = workbench(body, [
            ["Grades", "Select a grade to edit its score range and GPA treatment."],
            [
                "Scale preview",
                "Score percentages and GPA points are separate values. Ranges are inclusive; gaps require manual grading.",
            ],
            [
                "Grade settings",
                "Leave both score boundaries blank for administrative grades without a percentage range.",
            ],
        ]);
        const preview = node("div", { class: "audit-tree" });
        canvas.append(preview);
        function render() {
            source.replaceChildren(node("h2", { class: "h5" }, "Grades"));
            const limit = 20,
                start = Math.floor(active / limit) * limit;
            for (let i = start; i < Math.min(rows.length, start + limit); i++)
                source.append(
                    button(`Edit grade ${rows[i].code || i + 1}`, () => {
                        active = i;
                        render();
                    }),
                );
            if (start)
                source.append(
                    button("Previous grades", () => {
                        active = start - limit;
                        render();
                    }),
                );
            if (start + limit < rows.length)
                source.append(
                    button("Next grades", () => {
                        active = start + limit;
                        render();
                    }),
                );
            source.append(
                button("Add grade", () => {
                    if (rows.length >= 200) throw new Error("A scale supports at most 200 grades.");
                    inherit = false;
                    rows.push({
                        code: "",
                        min_score_milli: "",
                        max_score_milli: "",
                        points_milli: "",
                        passes: false,
                        counts_gpa: true,
                    });
                    active = rows.length - 1;
                    render();
                }),
            );
            if (program)
                source.append(
                    button(inherit ? "Create program override" : "Use global scale", () => {
                        inherit = !inherit;
                        if (!inherit && !rows.length)
                            rows = data.global_scale.definition.grades.map((g) => ({
                                ...g,
                                min_score_milli: text(g.min_score_milli),
                                max_score_milli: text(g.max_score_milli),
                                points_milli: text(g.points_milli),
                            }));
                        render();
                    }),
                );
            inspector.replaceChildren(node("h2", { class: "h5" }, "Grade settings"));
            const grade = rows[active];
            if (grade && !inherit) {
                for (const [key, label, options] of [
                    ["code", "Grade", { maxlength: 12 }],
                    ["min_score_milli", "Minimum score (%)", { inputmode: "decimal" }],
                    ["max_score_milli", "Maximum score (%)", { inputmode: "decimal" }],
                    ["points_milli", "Grade points", { inputmode: "decimal" }],
                ])
                    inspector.append(
                        field(
                            label,
                            grade[key],
                            (v) => {
                                grade[key] = key === "code" ? v.toUpperCase() : v;
                                clearScaleErrors();
                                summary();
                            },
                            {
                                ...options,
                                name: `definition.grades.${active}.${key}`,
                                required: key === "code" || key === "points_milli",
                            },
                        ),
                    );
                for (const [key, label] of [
                    ["passes", "Earns course credit"],
                    ["counts_gpa", "Count in GPA"],
                ]) {
                    const ident = `scale-choice-${++sequence}`;
                    inspector.append(
                        node(
                            "div",
                            { class: "form-check mb-3" },
                            node("input", {
                                type: "checkbox",
                                id: ident,
                                class: "form-check-input",
                                checked: grade[key],
                                onchange: (e) => {
                                    grade[key] = e.target.checked;
                                    summary();
                                },
                            }),
                            node("label", { for: ident, class: "form-check-label" }, label),
                        ),
                    );
                }
                inspector.append(
                    button("Remove selected grade", () => {
                        rows.splice(active, 1);
                        active = Math.max(0, active - 1);
                        render();
                    }),
                );
            }
            summary();
            markScaleErrors();
        }
        function summary() {
            const visible = inherit
                ? data.global_scale.definition.grades.map((g) => ({
                      ...g,
                      min_score_milli: text(g.min_score_milli),
                      max_score_milli: text(g.max_score_milli),
                      points_milli: text(g.points_milli),
                  }))
                : rows;
            const maximum = rows.length ? Math.max(...rows.map((g) => Number(g.points_milli) || 0)) : 4;
            preview.replaceChildren(
                node(
                    "p",
                    {},
                    inherit
                        ? "Using the institution’s global scale."
                        : `Draft maximum: ${maximum.toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 3 })} grade points.`,
                ),
            );
            for (const g of visible.slice(Math.floor(active / 20) * 20, Math.floor(active / 20) * 20 + 20))
                preview.append(
                    node(
                        "p",
                        {},
                        `${g.code || "New grade"}: ${g.min_score_milli === "" ? "No percentage range" : `${g.min_score_milli}–${g.max_score_milli}%`} · ${g.points_milli || "0"} grade points · ${g.counts_gpa ? "Counts in GPA" : "Excluded from GPA"} · ${g.passes ? "Earns credit" : "No earned credit"}`,
                    ),
                );
        }
        body.append(
            field(
                "Reason for grading scale change",
                reason,
                (v) => {
                    reason = v;
                    clearScaleErrors();
                },
                { maxlength: 1000, required: true, name: "reason", "aria-describedby": "scale-reason-help" },
            ),
            node(
                "p",
                { id: "scale-reason-help", class: "form-text" },
                "Required. Briefly explain why this grading policy is being set or changed.",
            ),
            actions(
                button(
                    "Review grading scale",
                    async () => {
                        let reviewed;
                        try {
                            clearScaleErrors();
                            if (!reason.trim()) {
                                const error = new Error("Enter a reason for this grading policy change.");
                                error.fields = [{ field: "reason", message: error.message }];
                                throw error;
                            }
                            const definition = inherit
                                ? null
                                : {
                                      grades: rows.map((g) => ({
                                          code: g.code.trim(),
                                          min_score_milli: milli(g.min_score_milli, true),
                                          max_score_milli: milli(g.max_score_milli, true),
                                          points_milli: milli(g.points_milli),
                                          passes: g.passes,
                                          counts_gpa: g.counts_gpa,
                                      })),
                                  };
                            reviewed = await exceptionControls(body).guard(() =>
                                post(base + "review/", { definition, reason, revision: data.revision }));
                            if (!workActive(body)) return;
                            if (!approval.matches(reviewed, data.revision, definition, reason))
                                throw Object.assign(new Error(), { status: 409 });
                        } catch (error) {
                            if (!workActive(body) || [401, 403, 404].includes(error.status)) return;
                            if (error.status === 409) {
                                const alert = node('p', { role: 'alert', tabindex: '-1' }, labels.scale_changed);
                                const stale = node('div', { class: 'scale-reload' }, alert,
                                    button(labels.scale_current, () => gradingScale(program, back)));
                                body.querySelector('.scale-reload')?.remove();
                                body.prepend(stale);
                                alert.focus();
                                return;
                            }
                            showScaleErrors(error);
                            return;
                        }
                        const confirmation = screen("Review grading scale");
                        confirmation.append(
                            node(
                                "p",
                                {},
                                "Approve only after checking every grade and range. Published degree requirements retain their previous scale.",
                            ),
                        );
                        if (!reviewed.definition) {
                            confirmation.append(node("p", {}, labels.scale_inherit_review));
                            if (!data.global_scale.definition.grades.length)
                                confirmation.append(node("p", {}, labels.scale_empty_global));
                        }
                        for (const g of (reviewed.definition ?? data.global_scale.definition).grades) {
                            const range = g.min_score_milli == null ? labels.scale_no_range
                                : `${text(g.min_score_milli)}–${text(g.max_score_milli)}%`;
                            const points = labels.scale_points.replace('{points}', text(g.points_milli));
                            confirmation.append(node('p', {}, [g.code + ': ' + range, points,
                                g.counts_gpa ? labels.scale_gpa : labels.scale_no_gpa,
                                g.passes ? labels.scale_passes : labels.scale_no_credit].join(' · ')));
                        }
                        confirmation.append(node("p", {}, reviewed.reason));
                        const controls = exceptionControls(confirmation);
                        exceptionDecision = { root: confirmation, controls };
                        approval.confirm(confirmation, reviewed, button(labels.scale_revise, restore),
                            button(labels.scale_current, () => gradingScale(program, back)), controls,
                            receipt => gradingScale(program, back, null, receipt));
                    },
                    "btn-primary",
                ),
                back ? button("Back to degree draft", back) : null,
            ),
        );
        render();
        approval.lookup(body, accepted);
    }
    return {
        launch: (...args) => referenceEntry(() => launch(...args)),
        library: (...args) => referenceEntry(() => library(...args)),
        studentRequirements: (student, ...args) => studentEntry(student, () => studentRequirements(student, ...args)),
        studentProgress: (student, pursuit, back, returnLabel = "Back to student") => {
            const restore = () => { close(); return back(); };
            restore.returnLabel = returnLabel;
            return studentEntry(student, () => degreeProgress(`/sis/students/${student}/programs/${pursuit}/degree-requirements/`, restore));
        },
        reviewEarlierWork: (student, assignment, back) => studentEntry(student, () => workPursuits(student, assignment, () => {
            close();
            return back();
        }, null, [], { selected: new Map(), reason: "", backLabel: "Back to student" })),
        gradingScale: (...args) => referenceEntry(() => gradingScale(...args)),
        specializationExceptions: (base, back) => studentEntry(studentFromPath(base), () =>
            studentExceptions(
                null,
                null,
                () => {
                    close();
                    return back();
                },
                base.replace(/requirements\/$/, "adjustments/"),
            )),
        specializationProgress: (base, back) => studentEntry(studentFromPath(base), () =>
            degreeProgress(base, () => {
                close();
                return back();
            })),
        requirementsTree: item => degreeTree(item),
        inspectRequirements: (item, back) => referenceEntry(() =>
            preview(item, "degree", () => {
                close();
                return back();
            })),
    };
};
