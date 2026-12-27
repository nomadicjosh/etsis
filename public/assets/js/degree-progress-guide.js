/* Display only the retained group restriction; dates are inclusive actual-completion boundaries. */
window.degreeGroupEligibilityText = function (facts, context = null, evaluation = null) {
    const origin = { any: "Institutional or transfer work", institutional: "Institutional work only", transfer: "Transfer work only" };
    const institutions = facts?.transfer_institutions || [];
    const transfer = institutions.length ? `Transfer work must come from: ${institutions.map(item => `${item.code} — ${item.name}`).join("; ")}. Institutional work remains subject to the origin rule. ` : "";
    return `${origin[facts?.credit_origin || "any"]}. ` + transfer +
        (facts?.completed_from || facts?.completed_through
            ? `Actual completion ${[facts.completed_from ? `on or after ${facts.completed_from}` : "", facts.completed_through ? `on or before ${facts.completed_through}` : ""].filter(Boolean).join(" and ")}. Missing completion dates require review.`
            : (facts?.max_age_months_at_pursuit_start != null || facts?.max_age_months_at_evaluation != null || facts?.completed_since_pursuit_start) ? "No fixed completion-date window." : "No completion-date restriction.") +
        (facts?.completed_since_pursuit_start
            ? ` ${window.degreeEligibilityLabels.since_start_rule} ` +
                (context?.pursuit_started_on
                    ? window.degreeEligibilityLabels.since_start_date.replace('{date}', context.pursuit_started_on)
                    : context ? window.degreeEligibilityLabels.start_unknown : '') : '') +
        (facts?.max_age_months_at_pursuit_start != null
            ? ` Maximum age: ${facts.max_age_months_at_pursuit_start} calendar months before the recorded pursuit start. ` +
                (context?.pursuit_started_on
                    ? `Pursuit began ${context.pursuit_started_on}; actual completion must be on or after ${context.earliest_completion_on}, inclusive.`
                    : context ? "The recorded pursuit start is unavailable; review is required."
                        : "The inclusive boundary uses the pursuit start; a shorter month ends on its last valid day.")
            : "") +
        (facts?.max_age_months_at_evaluation != null
            ? ` Maximum age at review: ${facts.max_age_months_at_evaluation} calendar months. ` +
                (evaluation?.evaluated_on
                    ? `Reviewed on ${evaluation.evaluated_on}; actual completion must be on or after ${evaluation.earliest_completion_on}, inclusive.`
                    : evaluation ? "The review date is unavailable; review is required."
                        : "The inclusive boundary uses the date of each progress review; shorter months end on their last valid day.")
            : "");
};
/* Public requirement ordinals and policies; each retained card keeps its own gates. */
window.degreeRequirementPoliciesText = function (group) {
    const labels = { any: "Institutional or transfer work", institutional: "Institutional work only", transfer: "Transfer work only" };
    const origins = group?.requirement_origins || (group?.rules || []).flatMap((rule, i) =>
        Object.hasOwn(rule, "credit_origin") ? [{ requirement: i + 1, credit_origin: rule.credit_origin }] : []);
    const grades = group?.requirement_grade_floors || (group?.rules || []).flatMap((rule, i) =>
        Object.hasOwn(rule, "min_course_grade_points_milli") ? [{requirement: i + 1, minimum_points_milli: rule.min_course_grade_points_milli}] : []);
    const average = group?.minimum_average_gpa_milli;
    const averageLabel = window.degreeEligibilityLabels?.group_average_gpa_review;
    return [...(Number.isSafeInteger(average) && average > 0 && averageLabel
        ? [averageLabel.replace('{gpa}', new Intl.NumberFormat(undefined, { maximumFractionDigits: 3 }).format(average / 1000))]
        : []),
        ...origins.map(item => `Requirement ${item.requirement}: ${labels[item.credit_origin] || "Review credit origin"}.`),
        ...grades.map(item => item.minimum_points_milli == null
            ? `Requirement ${item.requirement}: No additional per-course grade minimum. A passing grade is still required.`
            : `Requirement ${item.requirement}: Per-course minimum ${item.minimum_points_milli / 1000} grade points.`)].join(" ");
};
/* A current group's minimum average GPA and its result; GPA keeps three decimals so nothing rounds up. */
window.degreeGroupAverageNote = function (node, group, amount) {
    const average = group?.average_gpa;
    const labels = window.degreeEligibilityLabels || {};
    if (!average || average.status === 'not_required' || !labels.group_average_required) return null;
    const gpa = (milli) => milli == null ? '' : (milli / 1000).toFixed(3);
    const fill = (template) => String(template || '')
        .replace('{required}', gpa(average.required_milli))
        .replace('{gpa}', gpa(average.gpa_milli))
        .replace('{best}', gpa(average.best_possible_milli))
        .replace('{credits}', average.credits_milli == null ? '' : amount(average.credits_milli))
        .replace('{points}', average.quality_points_milli == null ? '' : amount(average.quality_points_milli));
    const result = average.status === 'satisfied' ? labels.group_average_satisfied
        : average.status === 'below_minimum' ? labels.group_average_below
            : labels['group_average_' + (average.reason || 'placement_incomplete')];
    return node('p', { class: 'form-text', 'data-group-average': average.status },
        [fill(labels.group_average_required), fill(result), labels.group_average_basis].filter(Boolean).join(' '));
};
/* A group's pass/fail and transfer credit limits and required course order, from the retained explanation. */
window.degreeGroupLimitNotes = function (node, group, amount) {
    const labels = window.degreeEligibilityLabels || {};
    const fill = (template, values) => String(template || '').replace(/\{(\w+)\}/g, (_, key) => values[key] ?? '');
    const notes = [];
    const limits = group?.credit_limits;
    if (limits && labels.credit_limit_pass_fail) {
        for (const kind of ['pass_fail', 'transfer']) {
            const entry = limits[kind];
            if (!entry) continue;
            const values = { limit: amount(entry.limit_milli), published: amount(entry.published_milli),
                kind: labels['credit_limit_kind_' + kind], eligible: amount(entry.eligible_milli),
                placed: entry.placed_milli == null ? '' : amount(entry.placed_milli),
                counted: entry.counted_milli == null ? '' : amount(entry.counted_milli),
                surplus: entry.placed_milli == null ? '' : amount(entry.placed_milli - entry.counted_milli) };
            const parts = [fill(labels['credit_limit_' + kind], values)];
            if (entry.adjusted) parts.push(fill(labels.credit_limit_raised, values));
            if (entry.placed_milli != null && entry.placed_milli > 0) {
                parts.push(fill(labels.credit_limit_counted, values));
                if (entry.placed_milli > entry.counted_milli) parts.push(fill(labels.credit_limit_surplus, values));
            } else if (entry.placed_milli == null && entry.eligible_milli > entry.limit_milli) {
                parts.push(fill(labels.credit_limit_eligible, values));
            }
            notes.push(node('p', { class: 'form-text', 'data-credit-limit': kind }, parts.join(' ')));
        }
        if (limits.transfer) notes.push(node('p', { class: 'form-text' }, labels.credit_limit_institutional_first));
    }
    for (const sequence of group?.sequences || []) {
        const values = { first: `${sequence.first_code} · ${sequence.first_title}`,
            then: `${sequence.then_code} · ${sequence.then_title}` };
        const result = sequence.status === 'met'
            ? (sequence.same_term ? labels.sequence_met_same_term : labels.sequence_met)
            : labels['sequence_' + sequence.status];
        notes.push(node('p', { class: 'form-text', 'data-course-sequence': sequence.status },
            [fill(sequence.same_term ? labels.sequence_rule_same_term : labels.sequence_rule, values),
                fill(result, values)].filter(Boolean).join(' ')));
    }
    return notes;
};
/* Retained curriculum labels, shared by staff and private student progress. */
window.curriculumOrganizationText = function (choice) {
    const labels = window.curriculumOwnershipLabels || {};
    const t = (key, fallback) => labels[key] || fallback;
    const department = choice?.department;
    const describe = (owner) =>
        `${owner.code} — ${owner.title}` +
        (owner.school
            ? ` (${t("school", "School/college")}: ${owner.school.code} — ${owner.school.title})`
            : "");
    const primary =
        !choice || !Object.hasOwn(choice, "department")
            ? t("unknown", "not recorded in this publication")
            : department
                ? `${department.code} — ${department.title}. ${t("school", "School/college")}: ` +
                    (!Object.hasOwn(department, 'school') ? t('unknown', 'not recorded in this publication') : department.school
                        ? `${department.school.code} — ${department.school.title}`
                        : t("unassigned", "not assigned"))
                : t("unassigned", "not assigned");
    const additional =
        !choice || !Object.hasOwn(choice, "additional_departments")
            ? t("unknown", "not recorded in this publication")
            : choice.additional_departments.length
                ? choice.additional_departments.map(describe).join("; ")
                : t("none", "none");
    return `${t("primary", "Responsible department")}: ${primary}. ${t("additional", "Additional responsible departments")}: ${additional}`;
};
window.programOrganizationText = function (classifications) {
    const department = classifications?.department;
    return window.curriculumOrganizationText({
        department: department ? { ...department,
            ...Object.hasOwn(classifications, 'department_school') ? { school: classifications.department_school } : {},
        } : null,
        ...classifications && Object.hasOwn(classifications, 'additional_departments')
            ? { additional_departments: classifications.additional_departments } : {},
    });
};
window.degreeGpaInputs = function (node, check, totals, amount) {
    const scope = check.key === 'min_cumulative_gpa_milli' ? 'cumulative'
        : check.key === 'min_overall_gpa_milli' ? 'overall' : null;
    const gpa = scope && totals?.[scope];
    const labels = window.degreeEligibilityLabels;
    if (!gpa?.ready || !labels.gpa_inputs || gpa.milli !== check.actual_minimum_milli
        || gpa.milli !== check.actual_maximum_milli) return null;
    const { credits_milli: credits, quality_points_milli: points } = gpa;
    if (![credits, points].every(value => Number.isSafeInteger(value) && value >= 0)) return null;
    if (credits === 0 ? points !== 0 || gpa.milli !== null
        : gpa.milli !== Number(BigInt(points) * 1000n / BigInt(credits))) return null;
    const basis = credits === 0 ? labels.gpa_unweighted
        : labels.gpa_inputs.replace('{credits}', amount(credits)).replace('{points}', amount(points));
    return node('p', { class: 'form-text' }, labels['gpa_' + scope + '_scope'] + ' ' + basis);
};
window.degreeEarnedCreditGap = function (node, check, amount, summary) {
    if (check.key !== 'min_credits_milli' || check.status !== 'below_minimum'
        || !Number.isSafeInteger(check.required_milli) || !Number.isSafeInteger(check.actual_minimum_milli)
        || check.actual_minimum_milli !== check.actual_maximum_milli
        || check.actual_minimum_milli < 0 || check.actual_minimum_milli >= check.required_milli) return null;
    const labels = window.degreeEligibilityLabels;
    const gap = amount(check.required_milli - check.actual_minimum_milli);
    return node('p', { class: 'form-text' }, [
        labels.credits_shortfall?.replace('{credits}', gap),
        summary?.awaiting_grade_count > 0 ? labels.pending_credits : null,
    ].filter(Boolean).join(' '));
};
/* The final-credits rule: institutional credits completed after the most recent transfer award. */
window.degreeFinalResidencyNote = function (node, check, amount) {
    const labels = window.degreeEligibilityLabels;
    if (check.key !== 'min_final_resident_milli' || !labels.final_residency_basis) return null;
    const detail = check.status === 'unknown'
        ? (check.actual_minimum_milli == null || check.actual_maximum_milli == null
            ? labels.final_residency_missing : labels.final_residency_range
                .replace('{minimum}', amount(check.actual_minimum_milli))
                .replace('{maximum}', amount(check.actual_maximum_milli)))
        : check.status === 'below_minimum'
            ? labels.final_residency_shortfall.replace('{credits}', amount(check.required_milli - check.actual_maximum_milli))
            : null;
    return node('p', { class: 'form-text' }, [labels.final_residency_basis, detail].filter(Boolean).join(' '));
};
window.degreeResidencyNote = function (node, check, amount) {
    if (check.key !== 'min_resident_milli' || !window.degreeEligibilityLabels.residency_basis) return null;
    const labels = window.degreeEligibilityLabels;
    const detail = check.status === 'unknown'
        ? (check.actual_minimum_milli == null || check.actual_maximum_milli == null ? labels.residency_missing : labels.residency_range)
        : check.status === 'below_minimum'
            ? labels.residency_shortfall?.replace('{credits}', amount(check.required_milli - check.actual_maximum_milli))
            : null;
    return node('p', { class: 'form-text' }, [labels.residency_basis, detail].filter(Boolean).join(' '));
};

window.degreeEligibilityLabels = JSON.parse(
    document.getElementById('degree-eligibility-labels')?.textContent || '{}',
);
window.curriculumOwnershipLabels = JSON.parse(
    document.getElementById("curriculum-ownership-labels")?.textContent || "{}",
);
window.curriculumChoiceLabels = JSON.parse(
    document.getElementById('curriculum-choice-labels')?.textContent || '{}',
);
window.degreeCompetitionLabels = JSON.parse(
    document.getElementById("degree-competition-labels")?.textContent || "{}",
);
window.curriculumExclusionPairs = function (snapshot, selected = null) {
    const choices = new Map((snapshot?.offered || []).map(choice => [choice.id, choice]));
    return (snapshot?.component_exclusions || [])
        .filter(pair => selected === null || pair.every(id => selected.has(id)))
        .map(pair => pair.map(id => choices.has(id)
            ? `${choices.get(id).code} — ${choices.get(id).title}`
            : window.curriculumChoiceLabels.unavailable).join(' / '));
};
window.curriculumExclusionSummary = function (node, snapshot) {
    const labels = window.curriculumChoiceLabels;
    if (snapshot?.component_exclusions == null) return node('p', { class: 'form-text' }, labels.unknown);
    const pairs = window.curriculumExclusionPairs(snapshot);
    if (!pairs.length) return node('p', { class: 'form-text' }, labels.none);
    return node('details', { class: 'surface p-3 my-3' },
        node('summary', { class: 'fw-semibold' }, `${labels.heading} (${pairs.length})`),
        node('ul', { class: 'mt-2 mb-0' }, ...pairs.map(pair => node('li', {}, pair))));
};
window.curriculumMajorText = function (choice) {
    if (!choice || !Object.hasOwn(choice, "parent_major")) return "Required-major relationship: not recorded in this publication";
    return choice.parent_major ? `Requires major: ${choice.parent_major.code} — ${choice.parent_major.title}` : "Required major: none";
};
/* Shared local guidance: no network calls, storage or academic calculations. */
window.createDegreeProgressGuide = function (ui, layout, steps, slot, data, state, links) {
    const { node, button, actions } = ui;
    const heading = node(
        "h2",
        { id: "degree-progress-guide-title", tabindex: "-1" },
        "Degree progress guide",
    );
    const panel = node("aside", {
        class: "progress-guide-panel",
        "aria-labelledby": heading.id,
        "data-progress-guide": "",
    });
    const content = node("div", { class: "progress-guide-answer", "aria-live": "polite" });
    const announcement = node("p", { class: "visually-hidden", role: "status" });
    const launch = button("Open degree progress guide", () => open(true));
    launch.setAttribute("aria-controls", "degree-progress-guide");
    launch.setAttribute("aria-expanded", "false");
    panel.id = "degree-progress-guide";
    const topics = [
        ["steps", "What should I review next?"],
        ...(data.status === "review"
            ? [
                  ["credits", "Understand credits and GPA"],
                  ["groups", "Understand course placement"],
                  ["work", "Understand unused and pending work"],
              ]
            : []),
        ["meaning", "What can this review confirm?"],
    ];
    if (!topics.some(([key]) => key === state.topic)) state.topic = "steps";
    const localButton = (label, run) =>
        node("button", { type: "button", class: "btn btn-outline-primary", onclick: run }, label);
    const choices = new Map();
    const topicsBox = node("div", {
        class: "progress-guide-topics",
        role: "group",
        "aria-label": "Degree guide topics",
    });
    const paragraph = (value) => node("p", {}, value);
    function answer() {
        steps.remove();
        for (const [key, choice] of choices) choice.setAttribute("aria-pressed", String(key === state.topic));
        if (state.topic === "steps") {
            steps.open = true;
            content.replaceChildren(steps);
        } else if (state.topic === "credits") {
            content.replaceChildren(
                node("h3", {}, "Credits and GPA answer different questions"),
                paragraph(
                    "Earned credits, residency credits and GPA are separate checks. A course may affect one without satisfying a course group.",
                ),
                paragraph(
                    "Cumulative GPA uses institutional work. Overall GPA uses the retained transfer-GPA policy. Each grade's recorded treatment and the selected repeat rules determine its contribution.",
                ),
                paragraph(
                    data.minimums.some((check) => check.status === "unknown")
                        ? "Some minimum checks need review. Missing evidence or a GPA not yet established must not be treated as zero."
                        : "Use the minimum cards to compare this review's results with the retained requirements. GPA is not rounded upward to meet a minimum.",
                ),
                button("Show minimum cards", links.minimums),
                button("Open credit and GPA detail", links.contributions),
            );
        } else if (state.topic === "groups") {
            const explanations = {
                feasible:
                    "This review found a complete placement for the supported course-group rules. Another valid plan may use different courses.",
                infeasible:
                    "This review did not find a complete placement. Inspect the recorded shortfalls and competing course uses with the registrar.",
                undetermined:
                    "The placement search reached its limit. This does not prove that completing the groups is impossible.",
                needs_review:
                    "Course-group evidence needs review. The review does not offer a speculative partial placement.",
                unsupported:
                    "Some retained rules are not supported by the current placement review. Ask the registrar to review those requirements.",
            };
            content.replaceChildren(
                node("h3", {}, "Placement follows the selected requirements"),
                paragraph(explanations[data.allocation.outcome] || explanations.needs_review),
                paragraph(
                    "Approved waivers, substitutions, grade thresholds, repeat treatment and course-sharing rules affect placement. Earned-credit and GPA treatment remains separate.",
                ),
                button("Open course-group detail", links.groups),
            );
        } else if (state.topic === "work") {
            content.replaceChildren(
                node("h3", {}, "Unused does not mean unnecessary"),
                paragraph(
                    data.work_summary.placement_established
                        ? "Unused completed work was not selected in this proposed complete group plan. It may still count toward earned credits or GPA, and another valid plan may use it."
                        : "Unused completed work cannot be identified until a complete placement is established. Unplaced courses are not treated as unnecessary.",
                ),
                paragraph(
                    "Attempts awaiting a final grade do not predict earned credits, GPA or completed requirements. Their attempted-credit summary covers all posting terms in this review, not current-term enrollment load.",
                ),
                button("Open unused and pending work", links.contributions),
            );
        } else {
            content.replaceChildren(
                node("h3", {}, "A review supports the next conversation"),
                paragraph(
                    data.status === "review"
                        ? "This review compares available recorded work with selected general minimums and supported course groups. It does not certify that earlier academic history is complete."
                        : "This review is not ready to provide completion comparisons. Follow the next steps to resolve the missing selection or arrange a controlled review.",
                ),
                paragraph(
                    "Meeting displayed minimums or finding a group placement is not a graduation decision. The registrar must verify remaining institutional requirements and the final award process.",
                ),
            );
        }
    }
    topics.forEach(([key, label]) => {
        const choice = localButton(label, () => {
            state.topic = key;
            answer();
        });
        choices.set(key, choice);
        topicsBox.append(choice);
    });
    const move = localButton("", () => {
        state.side = state.side === "left" ? "right" : "left";
        dock();
        announcement.textContent = `Guide moved to the ${state.side} of the review. On narrow screens it appears ${state.side === "left" ? "before" : "after"} the review.`;
        move.focus({ preventScroll: true });
    });
    function dock() {
        layout.dataset.guideSide = state.side;
        if (state.side === "left") layout.prepend(panel);
        else layout.append(panel);
        move.textContent = state.side === "left" ? "Move guide right" : "Move guide left";
    }
    function open(focus) {
        if (!state.open) state.inlineOpen = steps.open;
        state.open = true;
        launch.setAttribute("aria-expanded", "true");
        dock();
        answer();
        if (focus) heading.focus();
    }
    function dismiss() {
        state.open = false;
        steps.open = Boolean(state.inlineOpen);
        slot.append(steps);
        panel.remove();
        delete layout.dataset.guideSide;
        launch.setAttribute("aria-expanded", "false");
        launch.focus({ preventScroll: true });
    }
    panel.addEventListener("keydown", (event) => {
        if (event.key !== "Escape") return;
        event.preventDefault();
        event.stopPropagation();
        dismiss();
    });
    panel.append(
        node("p", { class: "progress-guide-eyebrow" }, "YOUR REVIEW · LOCAL GUIDANCE"),
        heading,
        paragraph(
            "Uses the review already on this screen. Refresh degree progress after records change. Nothing is sent to an AI provider.",
        ),
        actions(move, button("Close progress guide", dismiss)),
        announcement,
        topicsBox,
        content,
    );
    if (state.open) open(true);
    return launch;
};

window.createDegreeProgressNextSteps = function (node, data) {
    const steps = [];
    const add = (title, description) =>
        steps.push(
            node(
                "li",
                { class: "list-group-item" },
                node("strong", {}, title),
                node("p", { class: "mb-0 mt-1" }, description),
            ),
        );
    if (data.status === "needs_selection") {
        add(
            "Arrange a requirements selection",
            "Ask an authorized registrar to review and select published requirements for this program pursuit, then refresh degree progress.",
        );
    } else if (data.status !== "review") {
        add(
            "Arrange a controlled record review",
            data.status === "inconsistent"
                ? "The academic facts could not be verified. Ask the registrar to resolve the discrepancy before relying on progress results."
                : "This review reached its work limit. Ask the registrar to arrange a bounded review; no partial results should be used to make a decision.",
        );
    } else {
        if (data.input_status === "history_gaps")
            add(
                "Verify earlier history",
                "Ask the registrar to check missing earlier evidence. Available current records do not establish that the historical archive is complete.",
            );
        if (data.context?.cohort_changed)
            add(
                "Confirm the selected requirements",
                "The matriculation context changed. Ask an authorized registrar to review the retained requirements selection; do not assume today's program requirements apply.",
            );
        const checks = data.minimums || [];
        if (checks.some((check) => check.status === "unknown"))
            add(
                "Resolve unavailable minimum checks",
                "Review the affected minimum cards and credit/GPA contributions with the registrar. Missing evidence or a GPA not yet established must not be treated as zero.",
            );
        if (checks.some((check) => check.status === "below_minimum"))
            add(
                "Review minimum shortfalls",
                "Use the minimum cards and credit/GPA contributions to discuss the known shortfalls with the appropriate academic office. This guide does not prescribe courses or override institutional policy.",
            );
        if (data.allocation?.outcome !== "feasible")
            add(
                "Review course-group placement",
                "Open course-group details to review shortages, competing uses or unavailable evidence. A search limit or unsupported rule does not prove that completion is impossible.",
            );
        const placementEvidence = new Set([...(data.allocation?.issues || []), ...(data.allocation?.eligibility_issues || [])]);
        if (placementEvidence.has("course_version_unknown"))
            add(
                "Review the missing course publication",
                "Ask the registrar to verify which published course applies to the recorded work. Today's catalog cannot establish the earlier course publication.",
            );
        if (placementEvidence.has("course_version_differs"))
            add(
                "Review course publication equivalence",
                "Ask the registrar whether the publication recorded for this work meets the selected requirement. A matching course code alone does not establish equivalence.",
            );
        if (placementEvidence.has("completion_date_unknown"))
            add("Review actual completion dates", "Ask the registrar to verify actual completion dates for this group's retained date or course-age rule. Posting terms and catalog dates cannot replace missing completion evidence.");
        if (placementEvidence.has("evaluation_date_unknown"))
            add("Refresh the dated progress review", "Ask the registrar to refresh progress with its explicit review date. A recorded review keeps its original date; today's date cannot replace missing historical context.");
        if (placementEvidence.has("pursuit_start_unknown"))
            add("Review the recorded pursuit start", "Ask the registrar to review the actual pursuit start selected with degree requirements. Today's date, term starts and anticipated completion cannot replace it. Temporary tests use that same recorded date.");
        if (placementEvidence.has("transfer_institution_unknown"))
            add("Review retained transfer-source evidence", "Ask the registrar to review the award's recorded sending institution. Today's catalog or equivalency labels cannot replace missing retained evidence.");
        if (placementEvidence.has("rule_facts_unknown")) {
            const labels = window.degreeEligibilityLabels;
            add(labels.course_rule_review_title, labels.course_rule_review_help);
        }
        if (placementEvidence.has("origin_unknown"))
            add("Review coursework origin", "Ask the registrar to verify the recorded institutional or transfer origin before applying this group's restriction.");
        if ((data.work_summary?.awaiting_grade_count || 0) > 0)
            add(
                "Review pending grades",
                "Open unused and pending work to inspect recorded ungraded attempts. Refresh after grades are posted; attempted credits do not predict earned credits or GPA.",
            );
        if ((data.work_summary?.unused_completed_count || 0) > 0)
            add(
                "Inspect unused completed work",
                "These records were not used in the proposed complete group plan. They may still count toward earned credits or GPA, and another valid plan may use them.",
            );
        add(
            "Confirm remaining requirements with the registrar",
            "Review group contents, specializations, residency policy and final award requirements with the appropriate office. Meeting displayed minimums or finding a group plan is not a graduation decision.",
        );
    }
    return node(
        "details",
        { class: "record-section", "data-progress-next-steps": "" },
        node("summary", { class: "h5" }, "Next steps for this review"),
        node(
            "p",
            {},
            "Local guidance from this captured review. No AI provider is used, no extra records are loaded and no academic changes are saved.",
        ),
        node("ol", { class: "list-group list-group-numbered" }, ...steps),
    );
};

window.degreeProgressCalculationReasons = Object.freeze({
    included: "Included once in this total",
    no_earned_credit: "No eligible earned credit",
    not_included: "Not included in GPA",
    in_progress: "No final grade recorded",
    grade_unknown: "The retained grade definition is unavailable",
    late_drop: "Late drop earns no credit",
    voided: "Voided award",
    transfer_excluded: "Transfer awards are excluded by the selected policy",
    default_drop_marker: "Ungraded drop marker adds no GPA weight",
    grade_excludes_gpa: "The retained grade is excluded from GPA",
    no_gpa_credits: "No attempted credits to weight in GPA",
    policy_unknown: "The required policy choice was not recorded",
    grading_policy_unknown: "The retained grading publication is unknown",
    grading_policy_differs: "The grade uses a different publication; compatibility has not been established",
    repeat_not_selected: "Another eligible repeat supplies the contribution",
    placement_work_not_selected: "A reviewed placement selects different supporting coursework",
    equivalent_credit_alternative: "Tied earned-credit alternative; counted once for this course",
    equivalent_gpa_alternative: "Equivalent repeat alternative; one GPA contribution",
    chronology_unknown: "Dates required by the retained repeat-ordering policy are unavailable",
    ordering_policy_unknown: "The retained repeat-ordering choice is unavailable",
    ambiguous_repeat: "Tied repeat attempts have different GPA weights",
    arithmetic_limit: "The calculation reached its supported numeric limit",
    undetermined: "The complete total cannot be established",
    eligible: "Eligible for review",
});

/* Shared presentation of captured evidence; no reads, calculations, storage or academic decisions. */
window.degreeProgressRepeatDate = function (record, policy) {
    if (policy?.repeat_gpa !== 'latest_eligible' || !Object.hasOwn(record, 'ordering_on')) return '';
    const labels = window.degreeEligibilityLabels;
    const date = record.ordering_on;
    if (policy.attempt_order === 'academic_period') {
        return date ? labels.repeat_period.replace('{date}', date) : labels.missing_period;
    }
    if (policy.attempt_order === 'completion_date') {
        return date ? labels.repeat_completion.replace('{date}', date) : labels.missing_completion;
    }
    return '';
};

window.degreeProgressTransferSource = record => record?.credit_type === 'transfer'
    && record.transfer_source === 'same_institution' ? window.degreeEligibilityLabels.internal_transfer : null;

window.degreeProgressWorkOrigin = record => {
    const labels = window.degreeEligibilityLabels;
    if (record.credit_type === 'institutional') return labels.institutional_work;
    if (record.credit_type === 'transfer') return window.degreeProgressTransferSource(record) || labels.transfer_work;
    return labels.unknown_origin;
};

window.degreeProgressGradeText = function (record, milli) {
    if (record?.grade_state === "retained" && record.retained_grade) {
        const grade = record.retained_grade;
        return `Recorded grade: ${grade.code} · ${milli(grade.points_milli)} grade points${grade.grading_publication_retained ? "" : " · Grading publication not retained"}${record.grading_republication_verified ? " · Unchanged grading re-publication verified" : ""}`;
    }
    return record?.grade_state === "awaiting_grade" ? "Awaiting a final grade" : "Grade evidence unavailable";
};

window.createDegreeProgressEvidence = function (ui, options, resolve) {
    const { node, button, milli } = ui;
    if (!options?.length) return null;
    const detail = node("details", { class: "my-2" }, node("summary", { class: "py-2" }, "Supporting coursework"));
    let loaded = false;
    detail.addEventListener("toggle", () => {
        if (!detail.open || loaded) return;
        loaded = true;
        const content = node("div");
        detail.append(
            node(
                "p",
                {},
                options.length > 1
                    ? "These are equally eligible earned-credit evidence alternatives for this placement. No overall GPA or residency winner is selected here."
                    : "These recorded awards support the proposed placement under the retained repeat-credit policy. Recorded credit is not necessarily applied to every requirement card.",
            ),
            content,
        );
        function show(alternative = 0, offset = 0, focus = false) {
            content.replaceChildren();
            const rows = options[alternative];
            const status = node(
                "p",
                { role: "status", tabindex: "-1" },
                `${options.length > 1 ? `Evidence alternative ${alternative + 1} of ${options.length} · ` : ""}Showing supporting records ${offset + 1}–${Math.min(offset + 20, rows.length)} of ${rows.length}.`,
            );
            const table = node(
                "table",
                { class: "table table-striped align-middle" },
                node("caption", {}, "Retained course records supporting this proposed placement"),
                node(
                    "thead",
                    {},
                    node(
                        "tr",
                        {},
                        ...[
                            "Course",
                            "Posting term",
                            "Source",
                            "Recorded grade",
                            "Recorded earned credits",
                            "Completion date",
                        ].map((label) => node("th", { scope: "col" }, label)),
                    ),
                ),
            );
            const body = node("tbody");
            for (const reference of rows.slice(offset, offset + 20)) {
                const record = resolve(reference);
                if (!record) {
                    body.append(
                        node(
                            "tr",
                            {},
                            node(
                                "td",
                                { colspan: "6" },
                                "Supporting record unavailable. Ask the registrar to review this record.",
                            ),
                        ),
                    );
                    continue;
                }
                body.append(
                    node(
                        "tr",
                        {},
                        ...[
                            `${record.course_code} · ${record.course_title}`,
                            record.term_label_retained && record.term_code
                                ? record.term_code
                                : "Posting term label not retained",
                            record.credit_type === "institutional"
                                ? "Institutional"
                                : record.credit_type === "transfer"
                                  ? window.degreeProgressTransferSource(record) || "Transfer"
                                  : "Source not retained",
                            window.degreeProgressGradeText(record, milli),
                            record.recorded_earned_milli == null
                                ? "Unavailable"
                                : milli(record.recorded_earned_milli),
                            record.completed_on || "Not recorded",
                        ].map((value) => node("td", {}, value)),
                    ),
                );
            }
            table.append(body);
            const controls = node("div", { class: "d-flex flex-wrap gap-2 mb-3" });
            if (alternative > 0)
                controls.append(
                    button("Previous evidence alternative", () => show(alternative - 1, 0, true)),
                );
            if (alternative + 1 < options.length)
                controls.append(button("Next evidence alternative", () => show(alternative + 1, 0, true)));
            if (offset > 0)
                controls.append(
                    button("Previous supporting records", () => show(alternative, offset - 20, true)),
                );
            if (offset + 20 < rows.length)
                controls.append(
                    button("More supporting records", () => show(alternative, offset + 20, true)),
                );
            content.append(
                status,
                node(
                    "div",
                    {
                        class: "table-responsive",
                        tabindex: "0",
                        role: "region",
                        "aria-label": "Supporting coursework table",
                    },
                    table,
                ),
                controls,
            );
            if (focus) status.focus();
        }
        show();
    });
    return detail;
};

window.degreeCompletionEvidence = function (record, group) {
    const labels = window.degreeEligibilityLabels;
    const policy = group.work_eligibility;
    const start = group.work_eligibility_context;
    const review = group.work_evaluation_context;
    const dates = [record.completed_on
        ? labels.completion_recorded.replace('{date}', () => record.completed_on) : labels.completion_missing];
    const add = (label, date) => {
        if (date) dates.push(label.replace('{date}', () => date));
    };
    add(labels.completion_from, policy?.completed_from);
    add(labels.completion_through, policy?.completed_through);
    if (policy?.completed_since_pursuit_start) add(labels.completion_start, start?.pursuit_started_on);
    if (policy?.max_age_months_at_pursuit_start != null && start?.pursuit_started_on) {
        add(labels.completion_start_age, start.earliest_completion_on);
    }
    if (policy?.max_age_months_at_evaluation != null && review?.evaluated_on) {
        add(labels.completion_review_age.replace('{review}', () => review.evaluated_on), review.earliest_completion_on);
    }
    if (dates.length > 1) dates.push(labels.completion_inclusive);
    return dates.join(' · ');
};

/* Named obligations and their captured attempts; eligibility is separate from complete placement. */
window.createDegreeNamedCourseReview = function (ui, group, resolve) {
    const rows = group.course_review;
    const { node, button, milli } = ui;
    const detail = node(
        "details",
        { class: "record-section my-3" },
        node("summary", { class: "h5" }, "Named-course review"),
    );
    const labels = window.degreeEligibilityLabels;
    const reasons = labels.match_reasons;
    let loaded = false;
    detail.addEventListener("toggle", () => {
        if (!detail.open || loaded) return;
        loaded = true;
        detail.append(
            node(
                "p",
                {},
                "Required courses and course options use the retained group definition. Matching attempts explain eligibility; they do not establish a partial placement or predict future credits. Saved-rule requirements are inspected separately.",
            ),
        );
        if (rows == null || !rows.length) {
            detail.append(
                node(
                    "p",
                    {},
                    rows == null
                        ? "Named-course evidence is unavailable for this review."
                        : "This group has no named course list.",
                ),
            );
            return;
        }
        const content = node("div");
        detail.append(content);
        if (ui.catalogLinks && rows.some(row => row.catalog_url)) {
            detail.append(node('p', { class: 'form-text' }, window.degreeEligibilityLabels.sections_help));
        }
        function attempts(row) {
            if (!row.attempts.length) return node("p", {}, "No matching current work in this review.");
            const box = node(
                "details",
                {},
                node(
                    "summary",
                    {},
                    `${row.attempts.length} matching attempt${row.attempts.length === 1 ? "" : "s"}`,
                ),
            );
            let ready = false;
            box.addEventListener("toggle", () => {
                if (!box.open || ready) return;
                ready = true;
                const list = node("div");
                box.append(list);
                function show(offset = 0, focus = false) {
                    const heading = node(
                        "p",
                        { role: "status", tabindex: "-1" },
                        `Matching attempts ${offset + 1}–${Math.min(offset + 10, row.attempts.length)} of ${row.attempts.length}`,
                    );
                    list.replaceChildren(heading);
                    for (const attempt of row.attempts.slice(offset, offset + 10)) {
                        const record = resolve(attempt);
                        if (!record) {
                            list.append(
                                node("p", {}, "Matching record unavailable. Ask the registrar to review it."),
                            );
                            continue;
                        }
                        list.append(
                            node(
                                "div",
                                { class: "border rounded p-2 my-2" },
                                node(
                                    "p",
                                    { class: "fw-semibold mb-1" },
                                    `${record.course_code} · ${record.course_title}`,
                                ),
                                node(
                                    "p",
                                    {},
                                    record.term_label_retained && record.term_code
                                        ? `Posting term: ${record.term_code}`
                                        : "Posting term label not retained",
                                ),
                                window.degreeProgressTransferSource(record)
                                    ? node("p", {}, window.degreeProgressTransferSource(record)) : null,
                                node('p', {}, window.degreeCompletionEvidence(record, group)),
                                node("p", {}, window.degreeProgressGradeText(record, milli)),
                                node(
                                    "p",
                                    {},
                                    record.recorded_earned_milli == null
                                        ? "Recorded earned credits unavailable"
                                        : `Recorded earned credits: ${milli(record.recorded_earned_milli)}`,
                                ),
                                node(
                                    "p",
                                    {},
                                    attempt.status === 'transfer_institution_excluded' && window.degreeProgressTransferSource(record)
                                        ? labels.internal_transfer_excluded : reasons[attempt.status] || labels.match_unknown,
                                ),
                                attempt.via_substitution
                                    ? node(
                                          "p",
                                          {},
                                          labels['attempt_approved_' + (attempt.approval_kind || 'alternative')
                                              + (attempt.status === 'candidate' ? '' : '_excluded')],
                                      )
                                    : null,
                                node(
                                    "p",
                                    {},
                                    attempt.selected === true
                                        ? "Supports this proposed placement, possibly as an alternative attempt. Earned credits and GPA retain their own repeat rules."
                                        : attempt.selected === null
                                          ? "Placement not established."
                                          : "Not selected for this named course in the proposed plan.",
                                ),
                            ),
                        );
                    }
                    const controls = node("div", { class: "d-flex flex-wrap gap-2" });
                    if (offset > 0)
                        controls.append(button("Previous matching attempts", () => show(offset - 10, true)));
                    if (offset + 10 < row.attempts.length)
                        controls.append(button("More matching attempts", () => show(offset + 10, true)));
                    list.append(controls);
                    if (focus) heading.focus();
                }
                show();
            });
            return box;
        }
        function courseLinks(row) {
            const course = ui.catalogLinks
                ? /^\/portal\/courses\/\?course=([0-7][0-9A-HJKMNP-TV-Z]{25})$/.exec(row.catalog_url || '')?.[1]
                : null;
            if (!course) return null;
            return node('div', { class: 'mt-2 d-flex flex-wrap gap-2' },
                node('a', { href: `/portal/student/registration/?course=${course}`, class: 'btn btn-sm campus-button-outline' },
                    labels.plan_course.replace('{course}', () => row.course_code)),
                node('a', { href: row.catalog_url, class: 'btn btn-sm campus-button-outline' },
                    labels.find_sections.replace('{course}', () => row.course_code)));
        }
        function show(offset = 0, focus = false) {
            const heading = node(
                "p",
                { role: "status", tabindex: "-1" },
                `Named courses ${offset + 1}–${Math.min(offset + 20, rows.length)} of ${rows.length}`,
            );
            content.replaceChildren(heading);
            const table = node(
                "table",
                { class: "table table-striped align-middle" },
                node("caption", {}, "Named course requirements and matching recorded work"),
                node(
                    "thead",
                    {},
                    node(
                        "tr",
                        {},
                        ...["Course", "Requirement", "Matching recorded work", "Placement"].map((label) =>
                            node("th", { scope: "col" }, label),
                        ),
                    ),
                ),
            );
            const body = node("tbody");
            for (const row of rows.slice(offset, offset + 20)) {
                body.append(
                    node(
                        "tr",
                        {},
                        node("th", { scope: "row" }, `${row.course_code} · ${row.course_title}`,
                            ui.catalogLinks && row.catalog_url && row.attempts.length
                                ? node('p', { class: 'form-text mb-0' }, labels.grade_plan_help) : null,
                            courseLinks(row),
                            row.approved_alternative ? node('div', { class: 'mt-2 fw-normal' },
                                node('p', { class: 'mb-0' }, labels.approved_alternative.replace('{course}', () =>
                                    `${row.approved_alternative.course_code} · ${row.approved_alternative.course_title}`)),
                                row.approved_alternative.catalog_url
                                    ? node('p', { class: 'form-text mb-0' }, labels.approved_alternative_help) : null,
                                courseLinks(row.approved_alternative)) : null),
                        node(
                            "td",
                            {},
                            row.required ? "Required course" : "Course option",
                            row.waived
                                ? node(
                                      "p",
                                      {},
                                      "Course requirement waived. No earned credit is created and quantity minimums still apply.",
                                  )
                                : null,
                        ),
                        node("td", {}, attempts(row)),
                        node(
                            "td",
                            {},
                            row.placement === "proposed"
                                ? "Evidence in proposed placement"
                                : row.placement === "not_used"
                                  ? "Not used in proposed placement"
                                  : "Placement not established",
                        ),
                    ),
                );
            }
            table.append(body);
            content.append(
                node(
                    "div",
                    {
                        class: "table-responsive",
                        tabindex: "0",
                        role: "region",
                        "aria-label": "Named-course review table",
                    },
                    table,
                ),
            );
            const controls = node("div", { class: "d-flex flex-wrap gap-2" });
            if (offset > 0) controls.append(button("Previous named courses", () => show(offset - 20, true)));
            if (offset + 20 < rows.length)
                controls.append(button("More named courses", () => show(offset + 20, true)));
            content.append(controls);
            if (focus) heading.focus();
        }
        show();
    });
    return detail;
};

/* Captured combined-review explanations; no network calls, storage or academic calculations. */
window.createCurriculumCompetition = function (ui, data, inspect) {
    if (data.status !== "review" || data.outcome !== "infeasible" ||
        (!data.competition?.conflicts?.length && !data.competition?.analysis_limited)) return null;
    const { node, button } = ui;
    const hasConflicts = data.competition.conflicts.length > 0;
    const labels = window.degreeCompetitionLabels;
    const heading = hasConflicts ? "Shared-course shortages" : labels.limit_heading;
    const section = node(
        "section",
        { class: "border rounded-3 p-3 mb-3", "aria-label": heading },
        node("h2", {}, heading),
        node(
            "p",
            {},
            hasConflicts
                ? "These groups compete for eligible work under the retained sharing rules. The figures describe requirement contributions, not additional earned credits or GPA. No partial placements have been assigned."
                : labels.no_bound,
        ),
    );
    if (data.competition.analysis_limited)
        section.append(node("p", { class: "alert alert-info", role: "status" }, labels.limited));
    const credits = (value) => `${value / 1000} credit contribution${value === 1000 ? "" : "s"}`;
    for (const conflict of data.competition.conflicts) {
        const references = conflict.groups.map((reference) => {
            const component = data.components[reference.component],
                group = component.progress.allocation.groups[reference.group];
            const label =
                component.label ||
                (component.kind === "degree"
                    ? "Degree"
                    : `${component.progress.context.specialization.kind || "Component (type not recorded)"} ${component.progress.context.specialization.code}`);
            return { ...reference, label: `${label} · ${group.name}` };
        });
        const card = node(
            "article",
            { class: "mb-3" },
            node("h3", { class: "h5" }, references.map((r) => r.label).join(" / ")),
        );
        if (conflict.credit_shortfall_milli > 0)
            card.append(
                node(
                    "p",
                    {},
                    `Together these groups need ${credits(conflict.required_credits_milli)}. Under their sharing rules, current eligible work can supply at most ${credits(conflict.credit_upper_bound_milli)}. At least ${credits(conflict.credit_shortfall_milli)} more are needed.`,
                ),
            );
        if (conflict.course_shortfall > 0)
            card.append(
                node(
                    "p",
                    {},
                    `Together these groups need at least ${conflict.required_courses} course contributions. Current eligible courses can supply at most ${conflict.course_upper_bound} under their sharing rules. The shortfall is at least ${conflict.course_shortfall} course contribution${conflict.course_shortfall === 1 ? "" : "s"}.`,
                ),
            );
        const links = node("div", { class: "d-flex flex-wrap gap-2" });
        for (const reference of references)
            links.append(button(`Inspect ${reference.label}`, () => inspect(reference.component, reference.group)));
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
    if (hasConflicts) section.append(
        node(
            "p",
            { class: "form-text" },
            "These are minimum shortages from the available evidence, not a recommended number of new courses or a complete diagnosis. Review eligible alternatives and other requirements with the registrar.",
        ),
    );
    return section;
};


/* Display captured bounds only; never calculate an assignment or future earned credit. */
window.createDegreeRuleSupport = function (ui, mode, gap) {
    if (!gap || mode === "pool") return null;
    const { node, milli } = ui;
    const text =
        mode === "credits"
            ? `At most ${milli(gap.credit_upper_bound_milli)} eligible credits toward this list's ${milli(gap.required_credits_milli)}-credit minimum.${gap.credit_shortfall_milli > 0 ? ` At least ${milli(gap.credit_shortfall_milli)} more eligible credits from this list are needed.` : " This bound does not establish completion; courses may compete for other requirements."}`
            : `Required course contributions: ${gap.required_courses} · ${mode === "all" ? "Required courses" : "Listed options"} with eligible evidence: ${gap.eligible_count}. At most ${gap.course_upper_bound} distinct eligible course contributions can be used.${gap.shortfall_courses > 0 ? ` At least ${gap.shortfall_courses} more distinct eligible course contribution${gap.shortfall_courses === 1 ? " is" : "s are"} needed.` : " Eligible choices may still compete for the same actual course or another group."}`;
    return node("p", {}, text);
};

window.degreeGroupSupportSummary = function (group, outcome) {
    const gaps = ["feasible", "infeasible"].includes(outcome) ? group.gaps : null;
    return !gaps
        ? "Shortfalls cannot be assessed until the retained inputs and rules are verified."
        : gaps.has_shortfall
          ? "Current eligible work falls short of this group's requirements."
          : outcome === "feasible"
            ? "The proposed placement meets this group's supported requirements."
            : "No simple shortage found. Courses must still fit together in a complete placement.";
};

window.createDegreeGroupSupport = function (ui, group, outcome, options = {}) {
    const { node, button, milli } = ui;
    const heading = options.heading || "h2";
    const gaps = ["feasible", "infeasible"].includes(outcome) ? group.gaps : null;
    const labels = window.degreeEligibilityLabels;
    const summary = options.recorded && gaps
        ? (gaps.has_shortfall ? labels.recorded_shortfall : labels.recorded_no_simple_shortfall)
        : window.degreeGroupSupportSummary(group, outcome);
    const section = node(
        "section",
        { class: "border rounded-3 p-3 mb-3", "data-group-support": "" },
        node(heading, {}, options.recorded ? labels.recorded_availability_heading : "What current work can support"),
        node("p", {}, summary),
    );
    if (!gaps) return section;
    section.append(
        node(
            "p",
            {},
            options.recorded ? labels.recorded_availability_help
                : "These are optimistic bounds on eligible completed evidence, not applied credits or a partial placement. Alternatives, target collisions and sharing can reduce what can actually be placed. In-progress, insufficient-grade, dropped and voided work supply no completed contribution.",
        ),
    );
    if (group.required_credits_milli > 0)
        section.append(
            node(
                "p",
                {},
                `At most ${milli(gaps.credit_upper_bound_milli)} credits toward the ${milli(group.required_credits_milli)}-credit minimum.${gaps.credit_shortfall_milli > 0 ? ` At least ${milli(gaps.credit_shortfall_milli)} more eligible credits are needed.` : " This bound does not establish completion."}`,
            ),
        );
    if (group.required_courses > 0)
        section.append(
            node(
                "p",
                {},
                `At most ${gaps.course_upper_bound} distinct course contributions toward the ${group.required_courses}-course minimum.${gaps.course_shortfall > 0 ? ` At least ${gaps.course_shortfall} more eligible course contributions are needed.` : " This bound does not establish completion."}`,
            ),
        );
    section.append(
        node(
            "p",
            {},
            "Course waivers remove named obligations only. They create no credits, completed courses or reduction to choose counts. Approved quantity reductions are already included in the required minimums above.",
        ),
    );
    if (options.cards === false || outcome === "feasible" || !gaps.rules?.length) return section;
    const details = node("details", {}, node("summary", {},
        options.recorded ? labels.recorded_availability : "Requirement availability"));
    const content = node("div");
    details.append(content);
    section.append(details);
    let loaded = false;
    details.addEventListener("toggle", () => {
        if (!details.open || loaded) return;
        loaded = true;
        function show(offset = 0, focus = false) {
            const label = node(
                "p",
                { role: "status", tabindex: "-1" },
                `Requirements ${offset + 1}–${Math.min(offset + 20, gaps.rules.length)} of ${gaps.rules.length}`,
            );
            content.replaceChildren(label);
            for (const [index, rule] of gaps.rules.slice(offset, offset + 20).entries()) {
                const card = node(
                    "article",
                    { class: "border-top pt-2" },
                    node(
                        "p",
                        { class: "fw-semibold" },
                        `Requirement ${offset + index + 1} · ${rule.mode === "all" ? "All required courses" : rule.mode === "choose" ? "Choose courses" : rule.mode === "credits" ? "Take credits" : "Eligible course pool"}`,
                    ),
                );
                const support = window.createDegreeRuleSupport(ui, rule.mode, rule);
                card.append(
                    support ||
                        node(
                            "p",
                            {},
                            "Eligible pool · No separate minimum on this card. Eligible courses must still fit the group's requirements.",
                        ),
                );
                content.append(card);
            }
            const controls = node("div", { class: "d-flex flex-wrap gap-2" });
            if (offset > 0)
                controls.append(button("Previous availability requirements", () => show(offset - 20, true)));
            if (offset + 20 < gaps.rules.length)
                controls.append(button("More availability requirements", () => show(offset + 20, true)));
            content.append(controls);
            if (focus) label.focus();
        }
        show();
    });
    return section;
};

/* Explain only captured calculation blockers. Positions are local to this response. */
window.degreeProgressCalculationBlockers = function (data) {
  if (data?.status !== "review") return [];
  const definitions = {
    policy_unknown: [
      "Calculation policy not retained",
      "Ask the registrar to review the selected requirements and their retained repeat-credit, repeat-GPA and transfer-GPA choices. Today's defaults cannot replace a missing historical choice.",
    ],
    grade_unknown: [
      "Grade evidence unavailable",
      "Ask the registrar to verify the recorded grade and its retained definition. An unavailable definition is different from awaiting a final grade.",
    ],
    grading_policy_unknown: [
      "Grading publication unknown",
      "Ask the registrar to verify the grading publication for the selected requirements and affected grades. Matching grade labels or maximum points do not establish compatibility.",
    ],
    grading_policy_differs: [
      "Grading publications differ",
      "Ask the registrar to review compatibility with the selected requirements. No grade-scale conversion or replacement of the recorded grade has been assumed.",
    ],
    ordering_policy_unknown: [
      "Repeat ordering not retained",
      "Ask the registrar to verify the retained choice for ordering repeated attempts. A current default or correction timestamp cannot establish the missing choice.",
    ],
    chronology_unknown: [
      "Repeat dates need review",
      data.policy?.attempt_order === "completion_date"
        ? "Ask the registrar to verify actual completion dates for these competing attempts. Posting dates and grade-correction times cannot substitute for completion dates."
        : data.policy?.attempt_order === "academic_period"
          ? "Ask the registrar to verify source academic-period starts for these competing attempts. A local posting-term label cannot substitute for the retained instructional or sending-institution period."
          : "Ask the registrar to verify the retained repeat-ordering choice and the academic-period or completion dates it requires.",
    ],
    ambiguous_repeat: [
      "Repeat weights are ambiguous",
      "Tied eligible attempts have different attempted credits or quality points. Ask the registrar to review the retained repeat policy; no favorable winner has been chosen.",
    ],
    arithmetic_limit: [
      "Calculation limit reached",
      "Ask the registrar for a controlled review of these inputs. The supported numeric limit was reached; this does not mean the academic minimum was failed.",
    ],
  };
  const scopes = {
    credits: ["Earned credits", "credit"],
    institutional: ["Cumulative GPA", "cumulative_gpa"],
    overall: ["Overall GPA", "overall_gpa"],
  };
  const records = data.records || [];
  const result = [];
  for (const [scope, [label, field]] of Object.entries(scopes)) {
    for (const [code, [title, guidance]] of Object.entries(definitions)) {
      const positions = [];
      records.forEach((record, index) => {
        if (record[field] === code) positions.push(index);
      });
      if (
        !positions.length &&
        !(data.issues || []).some(
          (issue) => issue.component === scope && issue.code === code,
        )
      )
        continue;
      result.push({ scope, label, code, title, guidance, positions });
    }
  }
  return result;
};

window.createDegreeProgressBlockers = function (ui, data, headingLevel = 2) {
  const issues = window.degreeProgressCalculationBlockers(data);
  if (!issues.length) return null;
  const { node, button, milli } = ui;
  const section = node(
    "section",
    { class: "audit-preview portal-progress-detail" },
    node(`h${headingLevel}`, {}, "Why calculations need review"),
    node(
      "p",
      {},
      "These checks explain unavailable totals in this captured review. Other independently verified checks keep their own results. No partial total or graduation decision is supplied.",
    ),
  );
  for (const issue of issues) {
    const card = node(
      "article",
      { class: "my-3" },
      node(`h${headingLevel + 1}`, {}, `${issue.label}: ${issue.title}`),
      node("p", {}, issue.guidance),
    );
    if (!issue.positions.length) {
      card.append(
        node(
          "p",
          {},
          "This check concerns the retained policy or calculation as a whole; no individual coursework is identified here.",
        ),
      );
    } else {
      const detail = node(
        "details",
        {},
        node(
          "summary",
          { class: "py-2" },
          `Affected coursework (${issue.positions.length})`,
        ),
      );
      let loaded = false;
      const content = node("div");
      detail.addEventListener("toggle", () => {
        if (!detail.open || loaded) return;
        loaded = true;
        detail.append(content);
        show();
      });
      function show(offset = 0, focus = false) {
        content.replaceChildren();
        const status = node(
          "p",
          { role: "status", tabindex: "-1" },
          `Showing affected records ${offset + 1}–${Math.min(offset + 20, issue.positions.length)} of ${issue.positions.length}.`,
        );
        content.append(status);
        for (const position of issue.positions.slice(offset, offset + 20)) {
          const record = data.records[position];
          const repeat = window.degreeProgressRepeatDate(record, data.policy);
          content.append(
            node(
              "article",
              { class: "my-3" },
              node(
                `h${headingLevel + 2}`,
                {},
                `${record.course_code} · ${record.course_title}`,
              ),
              node(
                "p",
                {},
                record.term_label_retained && record.term_code
                  ? `Retained posting term: ${record.term_code}`
                  : "Posting term label not retained",
              ),
              ...(window.degreeProgressTransferSource(record) ? [node("p", {}, window.degreeProgressTransferSource(record))] : []),
              node("p", {}, window.degreeProgressGradeText(record, milli)),
              node(
                "p",
                {},
                repeat && data.policy.attempt_order === 'completion_date'
                  ? repeat : `Completion date: ${record.completed_on || "Not recorded"}`,
              ),
              ...(repeat && data.policy.attempt_order === 'academic_period' ? [node('p', {}, repeat)] : []),
            ),
          );
        }
        const pages = node("div", { class: "d-flex flex-wrap gap-2 my-2" });
        if (offset)
          pages.append(
            button("Previous affected records", () => show(offset - 20, true)),
          );
        if (offset + 20 < issue.positions.length)
          pages.append(
            button("More affected records", () => show(offset + 20, true)),
          );
        content.append(pages);
        if (focus) status.focus();
      }
      card.append(detail);
    }
    section.append(card);
  }
  return section;
};

window.degreeGroupReductionNotes = function (node, group, labels) {
    const notes = [];
    for (const change of group.minimum_reductions || []) {
        const template = labels?.group_minimums?.[change.key];
        if (typeof template === "string") {
            notes.push(node("p", {}, template
                .replaceAll("{published}", String(change.published_milli / 1000))
                .replaceAll("{required}", String(change.required_milli / 1000))));
        }
    }
    return notes;
};

/* Render a curated retained result without fetching or recalculating academic work. */
window.createDegreeRequirementChecklist = function (node, rules, recorded = false) {
    if (!rules?.length) return null;
    const labels = window.degreeEligibilityLabels;
    const detail = node('details', {}, node('summary', {}, recorded ? labels.recorded_checklist : labels.live_checklist));
    const format = (template, values) => template.replace(/\{(\w+)\}/g, (_, key) => String(values[key]));
    const milli = value => value / 1000;
    const pageSize = 20;
    detail.addEventListener('toggle', () => {
        if (!detail.open || detail.children.length > 1) return;
        const list = node('div');
        detail.append(list);
        function show(offset, focus = false) {
            const heading = node('h5', { tabindex: '-1' }, recorded ? labels.recorded_checklist_heading : labels.live_checklist_heading);
            list.replaceChildren(heading);
            rules.slice(offset, offset + pageSize).forEach((rule, i) => {
                const status = rule.mode === 'pool' ? labels.checklist_pool
                    : rule.mode === 'credits' ? format(recorded ? labels.recorded_checklist_credits : labels.live_checklist_credits, {
                        applied: milli(rule.applied_credits_milli), required: milli(rule.required_credits_milli),
                    }) : format(recorded ? labels.recorded_checklist_courses : labels.live_checklist_courses, {
                        applied: rule.covered_courses, required: rule.required_courses,
                    });
                const waivers = rule.waived_courses === 1 ? labels.checklist_waiver
                    : format(labels.checklist_waivers, { count: rule.waived_courses });
                list.append(node('article', {},
                    node('h6', {}, format(labels.named_card_number, { number: offset + i + 1 })),
                    node('p', {}, status + (rule.waived_courses ? ' ' + waivers : '')),
                    node('p', {}, format(rule.applied_courses === 1 ? labels.checklist_total_one : labels.checklist_total, {
                        credits: milli(rule.applied_credits_milli), courses: rule.applied_courses,
                    })),
                ));
            });
            const controls = node('div', { class: 'd-flex flex-wrap gap-2' });
            const pageButton = (title, target) => node('button', {
                type: 'button', class: 'btn btn-outline-primary', onclick: () => show(target, true),
            }, title);
            if (offset > 0) controls.append(pageButton(labels.checklist_previous, offset - pageSize));
            if (offset + pageSize < rules.length) controls.append(pageButton(labels.checklist_more, offset + pageSize));
            list.append(controls);
            if (focus) heading.focus();
        }
        show(0);
    });
    return detail;
};

/* Plain-language list of what a retained summary still lacks; derived from that summary only. */
window.renderRecordedUnmetRequirements = function (node, items, t, amount, format) {
    if (!Array.isArray(items)) return null;
    const u = {
        unmet_title: "What remains", unmet_none: "No unmet requirement was found in this recorded summary.",
        unmet_minimum: "{label}: {name} is below the required {required}; observed {observed}, short by {shortfall}.",
        unmet_minimum_unconfirmed: "{label}: {name} (required {required}) could not be confirmed from the recorded evidence.",
        unmet_group_credits: "{label}: {group} needs {credits} more credits.",
        unmet_group_courses: "{label}: {group} needs {courses} more courses.",
        unmet_group_both: "{label}: {group} needs {credits} more credits and {courses} more courses.",
        unmet_placement: "A complete course-group placement was not established, so remaining group requirements could not be listed.",
        unmet_group_gpa: "{label}: {group} averages {observed}, below the required group GPA of {required}; its highest eligible grade is {best}.",
        ...t,
    };
    const list = node("ul");
    for (const item of items) {
        const name = t[item.key] || t.minimum || item.key;
        let text;
        if (item.kind === "minimum") {
            text = format(u.unmet_minimum, { label: item.label, name, required: amount(item.required_milli), observed: amount(item.observed_milli), shortfall: amount(item.shortfall_milli) });
        } else if (item.kind === "minimum_unconfirmed") {
            text = format(u.unmet_minimum_unconfirmed, { label: item.label, name, required: amount(item.required_milli) });
        } else if (item.kind === "group") {
            const template = item.credit_shortfall_milli > 0 && item.course_shortfall > 0 ? u.unmet_group_both
                : item.course_shortfall > 0 ? u.unmet_group_courses : u.unmet_group_credits;
            text = format(template, { label: item.label, group: item.group, credits: amount(item.credit_shortfall_milli), courses: item.course_shortfall });
        } else if (item.kind === "group_gpa") {
            const gpa = (milli) => (milli / 1000).toFixed(3);
            text = format(u.unmet_group_gpa, { label: item.label, group: item.group, observed: gpa(item.observed_milli), required: gpa(item.required_milli), best: gpa(item.best_possible_milli) });
        } else if (item.kind === "placement_unconfirmed") {
            text = u.unmet_placement;
        } else {
            continue;
        }
        list.append(node("li", {}, text));
    }
    const section = node("section", { class: "mb-3", "aria-label": u.unmet_title }, node("h4", {}, u.unmet_title));
    section.append(list.childNodes.length ? list : node("p", {}, u.unmet_none));
    return section;
};

window.renderRecordedDegreeProgress = function ({ node, labels = {} }, data) {
    const t = {
        title: "Recorded progress summary", date: "Review date: {date}. {count} academic records checked.",
        feasible: "A complete course-group placement was found.",
        incomplete: "A complete course-group placement was not found.",
        help: "A progress review does not certify graduation or award a credential. Individual historical coursework is withheld from this summary.",
        needs_review: "Needs review", version: "Version", minimum: "Minimum",
        min_credits_milli: "Earned credits", min_resident_milli: "Institutional credits",
        min_cumulative_gpa_milli: "Cumulative GPA", min_overall_gpa_milli: "Overall GPA",
        min_final_resident_milli: "Final credits earned here",
        check: "{name}: required {required}; observed {actual}. {status}.",
        history_gaps: "Earlier history was unknown for some work at this review.",
        gpa: "Cumulative GPA: {cumulative}. Overall GPA: {overall}.",
        courses: "{count} required courses", credits: "{count} required credits",
        coverage: "{courses} courses / {credits} credits in the recorded placement.",
        no_coverage: "Placement not established.",
        explanations_not_recorded: "Explanations were not recorded for this saved review. The current degree audit explains why each course counts or does not.",
        help_saved: "A progress review does not certify graduation or award a credential. Courses in progress at this review are not listed individually.",
        explanations_omitted: "Explanations were not kept for this saved review because the audit was too large to store with it.",
        ...labels
    };
    const format = (template, values) => template.replace(/\{(\w+)\}/g, (_, key) => String(values[key]));
    const amount = n => n == null ? t.needs_review : String(n / 1000);
    // Explanations frozen when the review was saved; earlier reviews have none and are never rebuilt.
    const explanations = data.explanations;
    const frozen = explanations?.status === "recorded" && Array.isArray(explanations.components)
        && typeof window.createDegreeAuditReport === "function";
    const box = node("section", { class: "text-break", "aria-label": t.title }, node("h3", {}, t.title),
        node("p", {}, format(t.date, { date: data.as_of_date, count: data.current_record_count })),
        node("p", {}, data.outcome === "feasible" ? t.feasible : t.incomplete), node("p", {}, frozen ? t.help_saved : t.help));
    if (!frozen) {
        box.append(explanations?.status === "omitted_size"
            ? node("p", { "data-explanations-omitted": "" }, t.explanations_omitted)
            : node("p", { "data-explanations-not-recorded": "" }, t.explanations_not_recorded));
    }
    const unmet = window.renderRecordedUnmetRequirements(node, data.unmet, { ...t, ...(t.exceptions?.unmet || {}) }, amount, format);
    if (unmet) box.append(unmet);
    for (const component of data.components) {
        const card = node("section", { class: "mb-3" }, node("h4", {}, component.label),
            node("p", {}, `${component.context.name} · ${component.context.academic_year_code} · ${t.version} ${component.context.version}`));
        const checks = node("ul");
        for (const check of component.minimums) {
            const actual = check.actual_minimum_milli == null ? t.needs_review :
                check.actual_minimum_milli === check.actual_maximum_milli ? amount(check.actual_minimum_milli) : `${amount(check.actual_minimum_milli)}–${amount(check.actual_maximum_milli)}`;
            const item = node("li", {}, format(t.check, { name: t[check.key] || t.minimum,
                required: amount(check.required_milli), actual,
                status: t.statuses?.[check.status] || String(check.status).replaceAll("_", " ") }));
            if (check.adjusted && check.published_milli != null && t.exceptions?.minimum) {
                item.append(" ", format(t.exceptions.minimum, {
                    published: amount(check.published_milli), required: amount(check.required_milli),
                }));
            }
            const inputs = window.degreeGpaInputs(node, check, component.gpa, amount);
            if (inputs) item.append(inputs);
            const gap = window.degreeEarnedCreditGap(node, check, amount);
            if (gap) item.append(gap);
            const residency = window.degreeResidencyNote(node, check, amount);
            if (residency) item.append(residency);
            const final = window.degreeFinalResidencyNote(node, check, amount);
            if (final) item.append(final);
            checks.append(item);
        }
        if (component.input_status === "history_gaps") card.append(node("p", {}, t.history_gaps));
        card.append(checks, node("p", {}, format(t.gpa, {
            cumulative: component.gpa.cumulative.ready ? amount(component.gpa.cumulative.milli) : t.needs_review,
            overall: component.gpa.overall.ready ? amount(component.gpa.overall.milli) : t.needs_review })));
        for (const group of component.groups) {
            if (group.work_eligibility || group.requirement_origins?.length || group.requirement_grade_floors?.length) card.append(node("p", {}, [window.degreeGroupEligibilityText(group.work_eligibility, group.work_eligibility_context, group.work_evaluation_context), window.degreeRequirementPoliciesText(group)].filter(Boolean).join(" ")));
            const average = window.degreeGroupAverageNote(node, group, amount);
            if (average) card.append(average);
            card.append(...window.degreeGroupLimitNotes(node, group, amount));
            card.append(node("p", {}, `${group.name}: ${group.requirement_type === "courses" ? format(t.courses, { count: group.required_courses }) : format(t.credits, { count: amount(group.required_credits_milli) })}. ${group.coverage ? format(t.coverage, { courses: group.coverage.applied_courses, credits: amount(group.coverage.applied_credits_milli) }) : t.no_coverage}`));
            const checklist = window.createDegreeRequirementChecklist(node, group.coverage?.rules, true);
            if (checklist) card.append(checklist);
            if (data.outcome === 'infeasible' && group.gaps) {
                const button = (label, run) => node('button', {
                    type: 'button', class: 'btn btn-outline-primary', onclick: run,
                }, label);
                card.append(window.createDegreeGroupSupport(
                    { node, button, milli: amount }, group, data.outcome, { heading: 'h5', recorded: true },
                ));
            }
            card.append(...window.degreeGroupReductionNotes(node, group, t.exceptions));
            if (group.waived_course_count > 0 && t.exceptions?.waivers) {
                card.append(node("p", {}, format(t.exceptions.waivers, { count: group.waived_course_count })));
            }
            if (group.approval_check_reasons) {
                const labels = window.degreeEligibilityLabels;
                const checks = node('ul');
                for (const [kind, reasons] of Object.entries(group.approval_check_reasons)) {
                    for (const [reason, count] of Object.entries(reasons)) {
                        checks.append(node('li', {}, format(labels.approval_check_count, {
                            kind: labels['approval_kind_' + kind], reason: labels.match_reasons[reason] || labels.match_unknown, count,
                        })));
                    }
                }
                card.append(node('details', {}, node('summary', {}, labels.approval_check_title),
                    node('p', {}, labels.approval_check_help), checks));
            }
            if (group.substitution_placement_count > 0 && t.exceptions?.substitutions) {
                card.append(node("p", {}, format(t.exceptions.substitutions, { count: group.substitution_placement_count })));
            }
            if (group.course_publication_acceptance_count > 0 && t.exceptions?.course_publication_acceptances) {
                card.append(node("p", {}, format(t.exceptions.course_publication_acceptances, {
                    count: group.course_publication_acceptance_count,
                })));
            }
        }
        box.append(card);
        // The readable audit exactly as saved with this review (in-progress courses are only counted).
        const saved = frozen ? explanations.components[data.components.indexOf(component)]?.report : null;
        if (saved) box.append(window.createDegreeAuditReport({ report: saved, level: 4, saved: { date: data.as_of_date } }));
    }
    return box;
};

/* Shared private, summary-only recorded progress workflow. Drafts and proofs stay in page memory. */
window.createRecordedDegreeProgress = function ({ node, request, student, pursuit, buttonClass = "btn-outline-primary", checkHistory = null, graduation = null, currentProgressPath = null, labels = {}, readLabels = {}, exceptions = {}, decisionLabels = {}, onDecision = () => {} }, base, allowRecording = false) {
    const element = node("section", { class: "record-section", "aria-label": "Recorded progress reviews" });
    const notice = node("p", { role: "status", "aria-live": "polite", tabindex: "-1" });
    const content = node("div");
    element.append(notice, content);
    let generation = 0, reason = "", review = null;
    const controls = window.createPrivateDecisionControls({ node, root: element, status: notice,
        task: action => run(action), onDenied: () => { generation++; reason = ""; review = null; },
    });
    const valid = current => current === generation && window.privateWorkflowActive(element);
    const id = value => typeof value === "string" && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const first = { after: null, previous: [] };
    const button = (label, action) => {
        const b = node("button", { type: "button", class: `btn ${buttonClass} me-2 mb-2` }, label);
        b.addEventListener("click", () => {
            if (!b.disabled && b.isConnected && window.privateWorkflowActive(element)) return run(action, b);
        });
        return b;
    };
    async function run(action, control) {
        if (control) control.disabled = true;
        try { await action(); }
        catch (error) {
            if (window.privateWorkflowActive(element) && (!control || control.isConnected)) {
                if ([401, 403, 404].includes(error.status)) {
                    ++generation;
                    reason = "";
                    review = null;
                    content.replaceChildren();
                }
                notice.textContent = error.message || "This request could not be completed. Your draft is retained.";
            }
        }
        finally { if (control?.isConnected) control.disabled = false; }
    }
    const reference = value => node("p", { class: "text-break" }, readLabels.reference, " ", node("code", { class: "text-reset" }, value));
    const inScope = data => data?.student_id === student && data?.pursuit_id === pursuit;
    function validateRecord(data, key) {
        if (!inScope(data) || data?.id !== key || typeof data.recorded_at !== "string" || !Number.isFinite(Date.parse(data.recorded_at))
            || !Array.isArray(data.summary?.components)) {
            throw Object.assign(new Error(), { status: 403 });
        }
        return data;
    }
    async function exactRead(key) {
        if (!id(key)) throw Object.assign(new Error(), { status: 403 });
        return validateRecord(await request(base + key + "/"), key);
    }
    const summary = data => window.renderRecordedDegreeProgress({ node, labels: { exceptions } }, data);
    function comparison(saved) {
        const section = node("section", { class: "my-3", "aria-label": readLabels.comparison });
        const message = node("p", { role: "status", "aria-live": "polite" });
        const result = node("dl", { class: "record-summary" });
        const outcomes = ["feasible", "infeasible"];
        const validCount = value => Number.isSafeInteger(value) && value >= 0 && value <= 200;
        const control = button(readLabels.compare, async () => {
            const token = generation;
            result.replaceChildren();
            message.textContent = readLabels.comparison_loading;
            let data;
            try {
                data = await request(currentProgressPath, "POST", {});
            } catch (error) {
                if (!valid(token)) return;
                if ([401, 403, 404].includes(error.status)) throw Object.assign(new Error(readLabels.denied), { status: 403 });
                message.textContent = error.status === 409 ? readLabels.comparison_unavailable : readLabels.comparison_failed;
                return;
            }
            if (!valid(token)) return;
            const input = new TextEncoder().encode(`degree-progress:${student}:${pursuit}`);
            const digest = new Uint8Array(await crypto.subtle.digest("SHA-256", input));
            if (!valid(token)) return;
            const scope = Array.from(digest, byte => byte.toString(16).padStart(2, "0")).join("");
            const outcome = data?.outcome ?? data?.allocation?.outcome;
            if (data?.review_scope !== scope || !["review", "needs_selection", "needs_review", "inconsistent", "limited"].includes(data.status)
                || (data.status === "review" && (!outcomes.includes(outcome) || !validCount(data.current_record_count)))) {
                throw Object.assign(new Error(readLabels.denied), { status: 403 });
            }
            if (data.status !== "review") {
                message.textContent = readLabels.comparison_unavailable;
                return;
            }
            const heading = node("h4", { tabindex: "-1" }, readLabels.comparison);
            result.replaceChildren(...[
                [readLabels.comparison_saved.replace("{date}", saved.as_of_date), saved.outcome, saved.current_record_count],
                [readLabels.comparison_current, outcome, data.current_record_count],
            ].map(([title, placement, count]) => node("div", {}, node("dt", {}, title),
                node("dd", {}, node("p", {}, readLabels[`comparison_${placement}`]),
                    node("p", { class: "mb-0" }, readLabels.comparison_count.replace("{count}", count))))));
            message.replaceChildren(heading);
            heading.focus();
        });
        if (!outcomes.includes(saved.outcome) || !validCount(saved.current_record_count)) return null;
        section.append(control, message, result);
        return section;
    }
    async function read(fetch, render, retry, back = null) {
        const current = ++generation;
        notice.setAttribute("role", "status");
        notice.textContent = readLabels.loading;
        content.replaceChildren();
        notice.focus();
        try {
            const data = await fetch();
            if (!valid(current)) return;
            notice.textContent = "";
            render(data);
            return true;
        } catch (error) {
            if (!valid(current)) return;
            const denied = [401, 403, 404].includes(error.status);
            notice.setAttribute("role", "alert");
            notice.textContent = denied ? readLabels.denied : readLabels.failed;
            content.replaceChildren(...(denied ? [] : [button(readLabels.retry, retry),
                ...(back ? [button(readLabels.back, back)] : [])]));
            notice.focus();
        }
    }
    async function page(source = first, selected = null, focusLookup = false) {
        const { after, previous } = source;
        return read(() => request(base + "page/", "POST", after ? { after } : {}), data => {
            if (!inScope(data) || data.after !== after) throw Object.assign(new Error(), { status: 403 });
            if (!Array.isArray(data?.items) || data.items.length > 5 || !data.items.every((item, index) =>
                id(item?.id) && (index ? item.id < data.items[index - 1].id : !after || item.id < after)
                && typeof item.as_of_date === "string" && typeof item.recorded_at === "string"
                && Number.isSafeInteger(item.component_count) && item.component_count >= 0)
                || (data.next_after !== null && (data.items.length !== 5 || data.next_after !== data.items.at(-1).id))) {
                throw new Error();
            }
            const heading = node("h3", { tabindex: "-1" }, "Recorded progress reviews");
            let selectedControl = null;
            content.replaceChildren(heading,
                node("p", {}, "These dated reviews preserve earlier results. Open current degree progress for a fresh calculation."));
            const find = button(readLabels.find, () => lookup(source));
            content.append(find);
            if (allowRecording && data.can_record) content.append(button("Record a new progress review", () => editor(source)));
            if (!data.items.length) content.append(node("p", {}, "No progress review has been recorded."));
            for (const item of data.items) {
                const open = button(`Open review · ${item.as_of_date}`, () => show(item.id, null, source));
                if (item.id === selected) selectedControl = open;
                content.append(node("div", {},
                    node("p", {}, `${item.as_of_date} · ${item.component_count} curriculum components · Recorded ${item.recorded_at}`), open));
            }
            if (previous.length) content.append(button(readLabels.previous,
                () => page({ after: previous.at(-1), previous: previous.slice(0, -1) })));
            if (after) content.append(button("First page", () => page()));
            if (data.next_after && previous.length < 49) content.append(button("More recorded reviews",
                () => page({ after: data.next_after, previous: [...previous, after] })));
            if (data.next_after && previous.length === 49) content.append(node("p", {}, readLabels.limit));
            if (selected && !selectedControl) notice.textContent = readLabels.missing;
            (focusLookup ? find : selectedControl || heading).focus();
        }, () => page(source, selected, focusLookup), after ? () => page() : null);
    }
    function lookup(source = first) {
        const current = ++generation;
        const fieldId = `progress-record-reference-${++window.recordedProgressSequence}`;
        const input = node("input", { id: fieldId, type: "text", required: true, maxlength: 26,
            autocomplete: "off", spellcheck: "false", class: "form-control" });
        const submit = node("button", { type: "submit", class: "btn btn-primary mt-2" }, readLabels.check);
        const form = node("form", {}, node("label", { for: fieldId, class: "form-label" }, readLabels.reference), input, submit);
        const back = () => page(source, null, true);
        const alert = message => {
            notice.setAttribute("role", "alert"); notice.textContent = message; notice.focus();
        };
        notice.setAttribute("role", "status"); notice.textContent = "";
        content.replaceChildren(node("h3", {}, readLabels.find), form, button(readLabels.back, back));
        input.focus();
        form.addEventListener("submit", event => {
            event.preventDefault();
            if (!valid(current) || submit.disabled) return;
            const key = input.value.trim().toUpperCase();
            if (!id(key)) { alert(readLabels.invalid_reference); return; }
            input.value = key;
            input.disabled = true;
            notice.setAttribute("role", "status"); notice.textContent = readLabels.loading;
            return run(async () => {
                try {
                    const data = await exactRead(key);
                    if (valid(current)) await show(key, data, source, true);
                } catch (error) {
                    if (!valid(current)) return;
                    if ([401, 403].includes(error.status)) {
                        ++generation;
                        reason = ""; review = null; content.replaceChildren();
                        alert(readLabels.denied);
                    } else {
                        alert(error.status === 404 ? readLabels.not_found : readLabels.lookup_failed);
                    }
                } finally { input.disabled = false; }
            }, submit);
        });
    }
    async function show(key, observed = null, source = first, fromLookup = false) {
        const back = () => page(source, fromLookup ? null : key, fromLookup);
        return read(() => observed ? validateRecord(observed, key) : exactRead(key), data => {
            content.replaceChildren(node("p", {}, `Recorded ${data.recorded_at}`), reference(data.id),
                summary(data.summary), button(readLabels.back, back));
            if (currentProgressPath) {
                const compare = comparison(data.summary);
                if (compare) content.append(compare);
            }
            if (checkHistory) {
                const check = button(labels.check_progress || "Check recorded progress history", () => checkHistory(key, source));
                check.prepend(node("i", { class: "bi bi-shield-check me-1", "aria-hidden": "true" }));
                content.append(check);
            }
            if (graduation) content.append(button(graduation.label, () => graduation.open(data, source)));
            const heading = content.querySelector("h3");
            heading.tabIndex = -1;
            heading.focus();
        }, () => show(key, observed, source, fromLookup), back);
    }
    function editor(source = first) {
        ++generation;
        review = null;
        notice.textContent = "";
        const id = `progress-record-reason-${++window.recordedProgressSequence}`;
        const input = node("textarea", { id, class: "form-control", required: true, maxlength: 1000, rows: 3 });
        input.value = reason;
        input.addEventListener("input", () => { reason = input.value; ++generation; });
        const submit = node("button", { type: "submit", class: "btn btn-primary my-3" }, "Review progress to record");
        const form = node("form", {}, node("label", { for: id, class: "form-label" }, "Reason for recording this review"), input, submit,
            button(readLabels.back, () => page(source)));
        form.addEventListener("submit", event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            const current = ++generation;
            const submitted = reason;
            run(async () => {
                const data = await request(base + "review/", "POST", { reason: submitted });
                if (!valid(current) || submitted !== reason) return;
                review = data;
                confirmation(source);
            }, submit);
        });
        content.replaceChildren(form);
        input.focus();
    }
    function confirmation(source) {
        const current = ++generation;
        const original = { operation_id: review.operation_id, revision: review.revision,
            reason: review.reason, review_token: review.review_token };
        const revise = button(decisionLabels.revise_record, () => { if (!controls.pending) editor(source); });
        content.replaceChildren(summary(review.summary), node("p", {}, `Staff reason: ${review.reason}`),
            reference(original.operation_id), node("p", {}, readLabels.keep_reference), revise);
        onDecision(element, controls);
        controls.protect();
        controls.mount(content, {
            label: decisionLabels.record, revise: [revise], beforeConfirm: () => valid(current),
            checkSaved: { label: readLabels.check, failed: readLabels.check_failed,
                read: async () => ({ observed: await exactRead(original.operation_id), found: true }) },
            commit: () => controls.guard(async () => {
                const accepted = await request(base + "confirm/", "POST", original);
                if (!valid(current)) return null;
                if (accepted?.status !== "recorded" || accepted.operation_id !== original.operation_id) {
                    throw Object.assign(new Error(), { status: 403 });
                }
                try { return { observed: await exactRead(original.operation_id) }; }
                catch (error) {
                    if (![401, 403, 404].includes(error.status)) error.status = 503;
                    throw error;
                }
            }),
            saved: async result => {
                if (!valid(current) || !result) return;
                review = null;
                if (await show(original.operation_id, result.observed, source, result.found === true)) {
                    notice.textContent = decisionLabels.recorded;
                }
            },
        });
    }
    return { element, start: (id = null, source = first) => run(() => id ? show(id, null, source) : page(source)) };
};
window.recordedProgressSequence = 0;
