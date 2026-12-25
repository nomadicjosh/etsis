/* Shared, text-only registration readiness, timetable and price review for staff and students. */
window.createRegistrationSchedule = function (ui) {
    "use strict";
    const { node } = ui;
    const configElement = typeof document === 'undefined' ? null :
        document.getElementById('workspace-config') || document.getElementById('campus-config');
    const auditLabels = configElement ? JSON.parse(configElement.textContent).course_auditing_labels || {} : {};
    const originLabels = ui.prerequisiteOriginLabels ||
        (configElement ? JSON.parse(configElement.textContent).prerequisite_origin_labels : null) || {};
    const originDefaults = { matched_courses: 'Verified course matches', matched_by: 'Satisfied by',
        matched_directly: 'Completed as listed',
        match_unavailable: 'Course match details are unavailable. Refresh the registration review.',
        equivalents_title: 'Equivalent courses',
        equivalents_counting: 'Within one requirement, one completed course can fill only one named course slot. The same course may still satisfy separate requirements.',
        max_age_months: 'Maximum age before section starts (months)', recency_start: 'Published section start',
        recency_earliest: 'Earliest completion under age limit',
        recency_unknown: 'The published section start is unavailable. Select a published offering to assess this age limit.',
        completion_from: 'Completed from', completion_through: 'Completed through', field: 'Qualifying prerequisite coursework', either: 'Institutional or transfer',
        institutional: 'Institutional work only', transfer: 'Transfer work only',
        scope: 'This rule does not change earned credits or decide which work counts toward a degree.' };
    const originText = key => originLabels[key] || originDefaults[key];
    const windowLabels = { window: 'Registration window:', through: 'through', through_end: 'through the end of',
        course_limit: 'Maximum {count} courses.', published: 'Published policy verified.',
        earlier: 'Earlier setup; no publication recorded.', midnight_of: '{date} (midnight {zone})',
        your_time: '({time} your time)',
        ...(configElement ? JSON.parse(configElement.textContent).registration_window_labels : null) };
    // The window is shown in the institution's time zone, named; a close at midnight there ends the previous day, and
    // the student's own time is added when their device is set to another zone (campus-time.js).
    const windowTimes = (range) => {
        // A window without readable instants shows only its limit rather than an invalid time.
        if (!Number.isFinite(Date.parse(range.opens_at)) || !Number.isFinite(Date.parse(range.closes_at))) return [];
        const clock = typeof globalThis.window === 'object' ? globalThis.window.campusTime : undefined;
        if (!clock) {
            return [`${windowLabels.window} ${new Date(range.opens_at).toLocaleString()} ${windowLabels.through} `
                + `${new Date(range.closes_at).toLocaleString()}. `];
        }
        const yours = (at) => {
            const local = clock.yourTime(at, range.timezone, windowLabels.your_time);
            return local === null ? [] : [node('span', { class: 'registration-window-local' }, ` ${local}`)];
        };
        const ended = clock.endOfDay(range.closes_at, range.timezone, windowLabels.midnight_of);
        return [`${windowLabels.window} `, node('time', { datetime: range.opens_at }, clock.instant(range.opens_at, range.timezone)),
            ...yours(range.opens_at), ` ${ended === null ? windowLabels.through : windowLabels.through_end} `,
            node('time', { datetime: range.closes_at }, ended ?? clock.instant(range.closes_at, range.timezone)),
            ...yours(range.closes_at), '. '];
    };

    const text = (value) => {
        if (!value?.status || value.status === "not_recorded") return "Timetable check not recorded";
        if (value.status === "not_rechecked") return "Existing enrollment — unchanged";
        if (value.conflict_count)
            return value.blocked ? "Meetings overlap — registration blocked" : "Meetings overlap — warning";
        if (value.unpublished_count) return "Unpublished schedules — not fully checked";
        return "No overlaps in published meetings";
    };
    const panel = (value) =>
        node(
            "section",
            {
                class: `alert ${value?.blocked ? "alert-danger" : value?.conflict_count || value?.unpublished_count ? "alert-warning" : "alert-info"}`,
                role: "status",
                "aria-live": "polite",
                "aria-label": "Registration timetable check",
                "data-timetable-attention": String(Boolean(value?.blocked || value?.conflict_count || value?.unpublished_count)),
            },
            node("h3", { class: "h6" }, text(value)),
            value?.unpublished_count
                ? node(
                      "p",
                      {},
                      `${value.unpublished_count} section ${value.unpublished_count === 1 ? "schedule is" : "schedules are"} unpublished. These meetings could not be checked.`,
                  )
                : null,
            value?.conflicts?.length
                ? node(
                      "ul",
                      {},
                      value.conflicts.map((item) =>
                          node(
                              "li",
                              {},
                              `${item.section_code}: ${item.starts_at.replace("T", " ").replace("Z", " UTC")} through ${item.ends_at.replace("T", " ").replace("Z", " UTC")}`,
                          ),
                      ),
                  )
                : null,
            node(
                "p",
                { class: "small mb-0" },
                "The check uses published meeting plans, including online meetings. Registration checks the timetable again when you confirm.",
            ),
        );
    const canConfirm = (review) => {
        const fresh = review.students.filter((student) => !student.enrollment_id);
        return (
            (!fresh.length || (review.section.active && review.section.seats_remaining >= fresh.length)) &&
            review.students.every(
                (student) =>
                    !student.issues.length &&
                    student.prerequisites.status !== "missing" &&
                    student.corequisites?.status !== "missing" &&
                    !student.schedule.blocked &&
                    !student.charges.problems.length &&
                    student.charges.total_minor != null,
            )
        );
    };
    function canReviewWaitlist(section, student) {
        const queue = student.waitlist;
        const entry = typeof queue?.entry_id === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(queue.entry_id);
        return !student.enrollment_id && section.active && (queue?.enabled === true || entry)
            && (section.seats_remaining === 0 || queue.can_register === false || entry);
    }
    function readiness(checks = []) {
        if (!checks.length) return null;
        const details = node("details", { class: "mb-3",
            'data-checks-attention': String(checks.some(check => !['met', 'not_applicable'].includes(check.status))),
        }, node("summary", {}, "Registration checks"));
        let rendered = false;
        details.addEventListener("toggle", () => {
            if (!details.open || rendered) return;
            rendered = true;
            details.append(
                node(
                    "ul",
                    {},
                    checks.map((check) =>
                        node(
                            "li",
                            {},
                            node("strong", {}, `${check.label}: `),
                            `${check.status === "met" ? "Passed" : check.status === "not_applicable" ? "Not applicable" : "Needs attention"}${check.status === "met" ? "" : `. ${check.message}`}`,
                            check.next_step ? node("p", { class: "mb-2" }, check.next_step) : null,
                        ),
                    ),
                ),
            );
        });
        return details;
    }

    function courseMatches(group, courses) {
        if (!group.completed_count) return null;
        const unavailable = () => node('p', { class: 'form-text' }, originText('match_unavailable'));
        if (!Array.isArray(group.matches) || group.matches.length !== group.completed_count) return unavailable();
        const named = new Set(), used = new Set();
        const list = node('ul', { class: 'ps-3 text-break' });
        for (const match of group.matches) {
            const required = match?.required_position, actual = match?.course_position;
            if (!Number.isInteger(required) || !Number.isInteger(actual) || !group.positions.includes(required)
                || named.has(required) || used.has(actual) || !courses[required]?.code || !courses[actual]?.code
                || (required !== actual && !group.equivalents?.some(choice =>
                    choice.required_position === required && choice.positions.includes(actual)))) return unavailable();
            named.add(required);
            used.add(actual);
            const course = courses[actual];
            const result = required === actual ? originText('matched_directly')
                : `${originText('matched_by')} ${course.code}${course.title ? ` · ${course.title}` : ''}`;
            list.append(node('li', {}, node('strong', {}, courses[required].code), ' · ', result));
        }
        return node('div', { class: 'mt-2' }, node('strong', {}, originText('matched_courses')), list);
    }

    function prerequisites(value, courses = []) {
        if (!courses.length || !value?.course_statuses?.length) return null;
        const nested = value.group_policy?.rule;
        const details = node("details", { class: "mb-3" }, node("summary", {}, nested ? "Prerequisite rule" : value.group_policy?.required_count < value.group_policy?.total_count ? "Prerequisite options" : "Required courses"));
        if (value.group_policy?.credit_origin) details.append(
            node('p', { class: 'form-text' }, `${originText('field')}: ${originText(value.group_policy.credit_origin)}`),
            node('p', { class: 'form-text' }, originText('scope')));
        if (value.permission) details.append(node("p", { class: "alert alert-info" }, `Registration permitted by a registrar prerequisite exception until ${new Date(value.permission.expires_at).toLocaleString()}. Courses below still show the academic requirements; no completion or credit is awarded by this exception.`));
        let rendered = false;
        details.addEventListener("toggle", () => {
            if (!details.open || rendered) return;
            rendered = true;
            if (value.groups) {
                if (nested) {
                    const tree = branch => branch.requirement != null
                        ? node("span", {}, `Requirement ${branch.requirement + 1} · ${branch.met ? "Met" : "Not met"}`)
                        : node("div", { class: "border-start ps-2 mb-2" }, node("strong", {},
                            `${branch.required_count === branch.children.length ? "Complete all" : branch.required_count === 1 ? "Complete any one" : `Complete at least ${branch.required_count}`} · ${branch.met ? "Met" : "Not met"}`),
                            node("ul", { class: "ps-3" }, ...branch.children.map(child => node("li", {}, tree(child)))));
                    details.append(tree(nested));
                }
                details.append(node("p", { class: "form-text" }, nested ? "Follow the rule above. Unmet alternatives may remain when another route qualifies. Each requirement keeps its course count and grade minimum; only verified coursework allowed for this program pursuit counts." : value.group_policy ? `Meet ${value.group_policy.required_count} of ${value.group_policy.total_count} prerequisite requirements; ${value.group_policy.completed_count} verified. Each requirement retains its own course count and grade minimum. Labels are current; only coursework allowed for this program pursuit counts.` : "Meet each requirement using verified coursework allowed for this program pursuit. Labels are from the current catalog. A course may satisfy more than one prerequisite requirement."),
                    node("ol", {}, ...value.groups.map(group => node("li", {},
                        node("strong", {}, group.met ? "Met: " : nested || value.group_policy?.required_count < value.group_policy?.total_count ? "Not met: " : "Needs attention: "),
                        (group.required_count || 1) > 1 ? `At least ${group.required_count} distinct courses required · ${group.completed_count} verified: ` : "",
                        group.minimum_grade_points_milli != null ? `Minimum ${group.minimum_grade_points_milli / 1000} grade points per counted course · ${group.completed_count} verified: ` : "",
                        group.completion_window ? node('p', { class: 'form-text' },
                            `${originText('completion_from')}: ${group.completion_window.from || '—'} · ${originText('completion_through')}: ${group.completion_window.through || '—'}`) : null,
                        group.completion_window?.max_age_months != null ? node('p', { class: 'form-text' },
                            `${originText('max_age_months')}: ${group.completion_window.max_age_months} · ` +
                            (group.completion_anchor
                                ? `${originText('recency_start')}: ${group.completion_anchor.starts_on} · ${originText('recency_earliest')}: ${group.completion_anchor.earliest_completion_on}`
                                : originText('recency_unknown'))) : null,
                        group.credit_origin ? node('p', { class: 'form-text' },
                            `${originText('field')}: ${originText(group.credit_origin)}`) : null,
                        group.equivalents?.length ? node('div', { class: 'record-section mb-2' },
                            node('p', { class: 'form-text' }, originText('equivalents_counting')),
                            ...group.equivalents.map(choice => node('p', { class: 'form-text text-break' },
                                `${courses[choice.required_position]?.code || '—'} · ${originText('equivalents_title')}: ` +
                                choice.positions.map(position => {
                                    const item = courses[position];
                                    return item ? `${item.code || '—'}${item.title ? ` · ${item.title}` : ''}` : '—';
                                }).join('; ')))) : null,
                        group.positions.map(position => {
                            const course = courses[position];
                            return `${course?.code || "Course label unavailable"}${course?.title ? ` · ${course.title}` : ""}`;
                        }).join((group.required_count || 1) > 1 ? "; " : " OR "),
                        courseMatches(group, courses)))));
                return;
            }
            details.append(
                node(
                    "p",
                    { class: "form-text" },
                    "Current catalog labels. Checks use verified coursework allowed for this program pursuit.",
                ),
                node(
                    "ul",
                    {},
                    courses.map((course, position) =>
                        node(
                            "li",
                            {},
                            `${course.code || "Course label unavailable"}${course.title ? ` · ${course.title}` : ""}: ${value.course_statuses[position] === "met" ? "Verified completed coursework" : "Passing coursework not verified for this pursuit"}`,
                        ),
                    ),
                ),
            );
        });
        return details;
    }

    function corequisites(value, courses = []) {
        if (!courses.length || !value?.courses) return null;
        const meanings = { completed: "Satisfied by qualifying completed coursework — no new registration or charge",
            concurrent: "Supported by a current registration in this term", planned: "Included in this selected schedule",
            coordinated: "Registered together", missing: "Select a section of this course for the same term" };
        return node("section", { class: "border rounded p-3 my-3", "aria-label": "Co-requisite readiness" },
            node("h4", { class: "h6" }, "Co-requisites"),
            node("p", { class: "form-text" }, value.prior_completion ?
                "Qualifying completion in this program pursuit can satisfy these requirements." : "These courses must be taken in the same academic term."),
            node("ul", { class: "mb-0" }, ...courses.map((course, index) => node("li", {},
                `${course.code || "Course"}${course.title ? ` · ${course.title}` : ""}: ${meanings[value.courses[index]] || "Not checked"}`))));
    }
    function charges(value, money) {
        const pendingLabels = JSON.parse(document.querySelector("#workspace-config, #campus-config")?.textContent || "{}").tuition_labels;
        return node(
            "section",
            { class: "border rounded p-3 mb-3", "aria-label": "Registration charges",
                'data-charges-attention': String(value.total_minor == null || value.problems.length > 0) },
            node("h3", { class: "h6" }, value.mode === "pending" && pendingLabels ? pendingLabels.pending_total : "New registration charges"),
            value.mode === "pending" && pendingLabels ? node("p", { class: "alert alert-info" }, pendingLabels.pending_notice) : null,
            node(
                "p",
                { class: "fw-semibold" },
                value.total_minor == null ? "Pricing needs review" : money(value.mode === "pending" ? value.pending_total_minor : value.total_minor, value.currency),
            ),
            value.items.length
                ? node(
                      "ul",
                      { class: "mb-2" },
                      value.items.map((item) =>
                          node(
                              "li",
                              {},
                              `${item.name} · ${money(item.minor, item.currency)}${item.basis === "registered_credit" ? ` · ${item.credits_milli / 1000} credits at ${money(item.rate_minor, item.currency)} per credit` : ""} · ${item.minor === 0 ? "No charge" : item.status === "new" ? "Added on confirmation" : item.status === "included_in_schedule" ? "Included once in this schedule" : "Not added with this registration"}`,
                          ),
                      ),
                  )
                : node("p", {}, "No new charges for this registration."),
            value.problems.length
                ? node(
                      "ul",
                      { class: "text-danger" },
                      value.problems.map((problem) => node("li", {}, problem)),
                  )
                : null,
            node(
                "p",
                { class: "small mb-0" },
                "These are the charges created by this registration, not an account balance, aid award or payment request.",
            ),
        );
    }
    function registration(review, money, { guide = true } = {}) {
        const student = review.students[0];
        const body = node(
            "div",
            {},
            node("h3", { class: "h5" }, `${review.section.course_code} · ${review.section.course_title}`),
            review.basis === 'audit' ? node('p', { class: 'alert alert-info', role: 'status' }, auditLabels.review_help) : null,
            node(
                "p",
                {},
                `Section ${review.section.code} · ${(review.basis === 'audit' ? 0 : (student.credits_milli ?? review.section.credits_milli)) / 1000} credits · ${review.section.seats_remaining} seats remaining`,
            ),
            node(
                "p",
                {},
                `Academic term: ${review.section.term_starts_on} through ${review.section.term_ends_on}`,
            ),
            review.section.registration_window
                ? node(
                      "p",
                      { class: "form-text" },
                      ...windowTimes(review.section.registration_window),
                      windowLabels.course_limit.replace('{count}', String(review.section.registration_window.course_limit)) + ' ' +
                          (review.section.registration_window.published ? windowLabels.published : windowLabels.earlier),
                  )
                : null,
            typeof review.section.web_registration === "boolean"
                ? node(
                      "p",
                      { class: "form-text" },
                      `Student self-registration: ${review.section.web_registration ? "Allowed" : "Staff registration only"}. ` +
                          (review.section.self_registration_recorded
                              ? "Retained in this offering publication."
                              : "Not recorded in the earlier publication; current setup applies."),
                  )
                : null,
            ["A", "N"].includes(student.enrollment_status)
                ? node(
                      "p",
                      { class: "alert alert-info" },
                      "This registration is already recorded. Confirming keeps it unchanged and creates no new charges.",
                  )
                : null,
            node(
                "p",
                {},
                `Prerequisites: ${{ permission: "Prerequisite exception approved", met: "Verified for this program pursuit", missing: "Required coursework is missing", not_required: "No course prerequisites", not_rechecked: "Not rechecked for this record" }[student.prerequisites.status]}`,
            ),
            prerequisites(student.prerequisites, review.section.prerequisite_courses),
            corequisites(student.corequisites, review.section.corequisite_courses),
            readiness(student.readiness),
            student.issues.length
                ? node(
                      "ul",
                      { class: "alert alert-warning" },
                      student.issues.map((issue) => node("li", {}, issue)),
                  )
                : null,
            !review.section.active && !student.enrollment_id
                ? node("p", { class: "alert alert-warning" }, "This course or section is inactive.")
                : null,
            review.section.seats_remaining < 1 && !student.enrollment_id
                ? node("p", { class: "alert alert-warning" }, "No seats remain in this section.")
                : null,
            panel(student.schedule),
            charges(student.charges, money),
            node(
                "p",
                { class: "form-text" },
                "Review expires after 20 minutes. Changes to pricing, eligibility or the selected academic definitions require another review. Confirmation saves registration, academic credit and applicable charges together.",
            ),
        );
        if (guide) body.append(guidance(review, false, body));
        return body;
    }
    function guidance(review, planned, body) {
        return window.createReviewGuidance({ node }, window.capturedReviewGuidance.registration(review, planned), {
            checks: { label: 'Show registration checks', find: () => {
                const summary = body.querySelector('[data-checks-attention="true"] > summary')
                    || [...body.querySelectorAll('summary')].find(item => item.textContent === 'Registration checks');
                return summary || null;
            } },
            timetable: { label: 'Show timetable details', find: () => {
                const target = body.querySelector('[data-schedule-conflicts]')
                    || body.querySelector('[data-timetable-attention="true"]')
                    || body.querySelector('[aria-label="Registration timetable check"]')
                    || body.querySelector('[aria-label="Reviewed registration group"]');
                if (target) target.tabIndex = -1;
                return target;
            } },
            charges: { label: 'Show proposed charges', find: () => {
                const target = body.querySelector('[data-charges-attention="true"]')
                    || body.querySelector('[data-charge-review]')
                    || body.querySelector('[aria-label="Registration charges"]');
                if (target?.tagName === 'DETAILS') return target.querySelector('summary');
                if (target) target.tabIndex = -1;
                return target;
            } },
        });
    }
    function plan(review, money, sectionAction = null) {
        const body = node(
            "div",
            {},
            node("h3", { class: "h5" }, "Review your selected schedule"),
            node(
                "p",
                {},
                "Seats are not reserved until confirmation. All selected registrations and charges save together.",
            ),
        );
        const person = review.sections[0]?.student;
        if (person?.given_name || person?.family_name)
            body.append(
                node(
                    "p",
                    { class: "fw-semibold" },
                    [person.given_name, person.family_name, person.institutional_id]
                        .filter(Boolean)
                        .join(" · "),
                ),
            );
        if (review.issues.length)
            body.append(
                node(
                    "ul",
                    { class: "alert alert-warning" },
                    review.issues.map((issue) => node("li", {}, issue)),
                ),
            );
        const L = window.degreeEligibilityLabels;
        body.append(node('section', { class: 'mb-3', 'aria-label': L.plan_course_limits },
            node('h4', { class: 'h6' }, L.plan_course_limits),
            node('ul', {}, review.term_course_limits.map(limit => {
                const section = review.sections.find(row => row.section.term_id === limit.term_id).section;
                const excess = limit.projected_courses - limit.course_limit;
                const count = L.plan_course_limit_count
                    .replace('{registered}', () => limit.registered_courses)
                    .replace('{selected}', () => limit.selected_courses)
                    .replace('{projected}', () => limit.projected_courses)
                    .replace('{limit}', () => limit.course_limit);
                return node('li', { class: 'mb-2' },
                    node('strong', {}, L.plan_course_limit_dates.replace('{date}', () => section.term_starts_on)),
                    node('div', {}, count),
                    excess > 0 ? node('div', {}, L.plan_course_limit_exceeded.replace('{count}', () => excess)) : null,
                );
            })),
        ));
        const planned = review.planned_schedule;
        if (planned.unpublished_count)
            body.append(
                node(
                    "p",
                    { class: "alert alert-info" },
                    "Some selected sections have unpublished meeting schedules and cannot be fully checked.",
                ),
            );
        if (planned.conflicts.length)
            body.append(
                node(
                    "ul",
                    { class: planned.blocked ? "alert alert-danger" : "alert alert-warning",
                        'data-schedule-conflicts': '', 'aria-label': 'Proposed schedule overlaps' },
                    planned.conflicts.map((item) =>
                        node(
                            "li",
                            {},
                            `${item.section_code} overlaps ${item.other_section_code}. ${planned.blocked ? "Choose another section." : "Institution policy permits registration with this warning."}`,
                        ),
                    ),
                ),
            );
        for (const row of review.sections) {
            const action = sectionAction?.(row);
            body.append(
                node(
                    "details",
                    { class: "border rounded p-3 mb-3", open: Boolean(action) },
                    node(
                        "summary",
                        {},
                        `${row.section.course_code} · ${row.section.code} · ${row.student.charges.total_minor === null ? "Pricing needs review" : money(row.student.charges.total_minor, row.student.charges.currency)}`,
                    ),
                    registration({ section: row.section, students: [row.student] }, money, { guide: false }),
                    action,
                ),
            );
        }
        body.append(
            node("h4", { class: "h6" }, "New charges for this schedule"),
            ...Object.entries(review.totals).map(([currency, minor]) =>
                node(
                    "p",
                    {},
                    minor === null ? `${currency}: total needs pricing review` : money(minor, currency),
                ),
            ),
            node(
                "p",
                { class: "form-text" },
                "Term-wide fees are counted once. Each section and registered-credit price is included separately. These totals do not show your account balance. This review expires after 20 minutes.",
            ),
        );
        body.append(guidance(review, true, body));
        return body;
    }
    return { text, panel, charges, registration, prerequisites, corequisites, readiness, canConfirm, canReviewWaitlist, plan, guidance };
};

window.matchesRegistrationCredits = (section, student, requested) => {
    if (requested == null || student.enrollment_id) return true;
    return Number.isSafeInteger(requested) && requested >= 0
        && section.student_selectable_credits === true && student.credits_milli === requested;
};

window.validRegisteredQuantity = (row, requested = null) => {
    if (!Object.hasOwn(row, 'registered_milli')) return true;
    const quantity = row.registered_milli;
    return row.created !== false && Number.isSafeInteger(quantity) && quantity >= 0 && quantity <= 999999
        && (row.basis !== 'audit' || quantity === 0) && (requested == null || quantity === requested);
};
window.registeredQuantityText = (row, labels) => row.registered_milli === undefined ? ''
    : labels.registered_quantity.replace('{credits}', String(row.registered_milli / 1000));

window.validSingleRegistrationReceipt = function (result, student, operation, requested = null) {
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const item = result?.registrations?.[0];
    return result?.batch_id === operation && id(operation) && id(result.section_id)
        && Array.isArray(result.registrations) && result.registrations.length === 1
        && item?.student_id === student && typeof item.created === 'boolean'
        && result.created === Number(item.created) && result.existing === Number(!item.created)
        && id(item.enrollment_id) && ['standard', 'audit'].includes(item.basis ?? 'standard')
        && window.validRegisteredQuantity(item, requested) && ['A', 'N'].includes(item.status);
};

window.validRegistrationPlanReceipt = function (result, student, operation, sections = null, choices = {}) {
    const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    return result?.plan_id === operation && id(operation) && result.student_id === student
        && Array.isArray(result.registrations) && result.registrations.length > 0
        && result.registrations.length <= 10 && result.created === result.registrations.length
        && (sections === null || sections.length === result.created)
        && new Set(result.registrations.map(row => row?.section_id)).size === result.created
        && new Set(result.registrations.map(row => row?.enrollment_id)).size === result.created
        && result.registrations.every(row => row && id(row.section_id) && id(row.enrollment_id)
            && window.validRegisteredQuantity(row, choices[row.section_id])
            && (sections === null || sections.includes(row.section_id)) && ['A', 'N'].includes(row.status));
};

/* The same reviewed confirmation for staff and owned student schedules. Drafts remain in memory. */
window.createRegistrationPlanReview = function (ui) {
    const { node, request, money, open, button, isCurrent = () => true } = ui;
    const presenter = window.createRegistrationSchedule({ node });
    return async function reviewPlan({
        student,
        sections,
        reviewUrl,
        commitUrl,
        onComplete,
        onRevise,
        creditChoices = {},
        unfinished = {},
        assignment = null,
        assignmentLabel = '',
        expectedPursuit = assignment,
        onDenied = () => {},
        recoveryOptions = null,
        waitlist = null,
        focusReview = false,
    }) {
        const labels = window.degreeEligibilityLabels;
        const command = { student_id: student, section_ids: [...sections], credit_choices: { ...creditChoices },
            ...(assignment ? { assignment_id: assignment } : {}) };
        const body = open(labels.plan_review);
        let retired = false;
        const controls = new Map();
        const reopen = (retained, focus = false, pursuit = expectedPursuit, pendingInputs = {}) => reviewPlan({
            student, sections: command.section_ids, reviewUrl, commitUrl, onComplete, expectedPursuit: pursuit,
            onRevise, creditChoices: retained, unfinished: pendingInputs, assignment, assignmentLabel, onDenied, recoveryOptions, waitlist,
            focusReview: focus });
        function deny() {
            retired = true;
            const message = node('p', { role: 'alert', tabindex: '-1' }, labels.plan_denied);
            body.replaceChildren(message);
            onDenied(body);
            if (message.isConnected) message.focus();
        }
        function revise() {
            if (retired || !body.isConnected || !isCurrent()) return;
            retired = true;
            if (!controls.size) return onRevise({ creditChoices, unfinished });
            const valid = {}, incomplete = {};
            for (const [id, control] of controls) {
                const milli = control.read(false);
                if (milli === null) incomplete[id] = control.input.value;
                else valid[id] = milli;
            }
            return onRevise({ creditChoices: valid, unfinished: incomplete });
        }
        body.append(
            node("p", { role: "status" }, labels.plan_checking),
            button(labels.plan_revise, revise),
        );
        let review;
        try {
            review = await request(reviewUrl, "POST", command);
        } catch (error) {
            if (retired || !body.isConnected || !isCurrent()) return;
            if ([401, 403, 404].includes(error.status)) {
                deny();
                return;
            }
            const message = node('p', { role: 'alert', tabindex: '-1', 'data-registration-alert': '' },
                error.status === 409 ? labels.plan_stale : labels.plan_review_unavailable);
            body.replaceChildren(message, node('div', { class: 'd-flex flex-wrap gap-2' },
                button(labels.plan_refresh, () => {
                    if (retired || !body.isConnected || !isCurrent()) return;
                    retired = true;
                    return reopen(command.credit_choices, true, expectedPursuit, unfinished);
                }),
                button(labels.plan_revise, revise)));
            message.focus();
            return;
        }
        if (retired || !body.isConnected || !isCurrent()) return;
        if (review?.student_id !== student || !Array.isArray(review.sections)
            || review.sections.length !== sections.length
            || review.sections.some(row => row?.student?.id !== student || !sections.includes(row.section?.id)
                || !window.matchesRegistrationCredits(row.section, row.student, command.credit_choices[row.section.id]))
            || new Set(review.sections.map(row => row.section.id)).size !== sections.length) {
            deny();
            return;
        }
        const termCounts = new Map();
        for (const {section} of review.sections) {
            const limit = section.registration_window?.course_limit;
            const term = termCounts.get(section.term_id) ?? { selected: 0, limit };
            if (typeof section.term_id !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(section.term_id)
                || typeof section.term_starts_on !== 'string' || !Number.isSafeInteger(limit)
                || limit < 1 || limit > 1000 || term.limit !== limit) {
                deny();
                return;
            }
            term.selected++;
            termCounts.set(section.term_id, term);
        }
        if (!Array.isArray(review.term_course_limits)
            || review.term_course_limits.length !== termCounts.size
            || new Set(review.term_course_limits.map(row => row?.term_id)).size !== termCounts.size
            || review.term_course_limits.some(row => {
                const term = termCounts.get(row?.term_id);
                return !term || row.selected_courses !== term.selected || row.course_limit !== term.limit
                    || !Number.isSafeInteger(row.registered_courses) || row.registered_courses < 0
                    || !Number.isSafeInteger(row.projected_courses)
                    || row.projected_courses !== row.registered_courses + term.selected
                    || (review.can_confirm && row.projected_courses > term.limit);
            })) {
            deny();
            return;
        }
        if (expectedPursuit && review.sections.some(row => row.student.assignment_id !== expectedPursuit)) {
            deny();
            return;
        }
        const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        body.replaceChildren(presenter.plan(review, money, row => {
            const actions = [];
            const available = () => !retired && body.isConnected && isCurrent() && state === 'ready';
            if (waitlist && !review.can_confirm && presenter.canReviewWaitlist(row.section, row.student)) {
                actions.push(button(waitlist.label.replace('{section}', () => row.section.code), () => {
                    if (!available()) return;
                    const retained = choices();
                    return waitlist.open(row, retained[row.section.id] ?? row.student.credits_milli ?? null,
                        () => reopen(retained, true, row.student.assignment_id || expectedPursuit));
                }));
            }
            if (ui.approvals && validId(row.student.assignment_id) && row.student.readiness?.some(check =>
                ['graduate_advisor', 'graduate_registrar'].includes(check.code))) {
                actions.push(button(ui.approvals.label.replace('{section}', () => row.section.code), () => {
                    if (!available()) return;
                    const retained = choices();
                    return ui.approvals.open(row, () => reopen(retained, true, row.student.assignment_id));
                }));
            }
            return actions.length ? node('div', { class: 'd-flex flex-wrap gap-2' }, ...actions) : null;
        }));
        if (assignment) body.prepend(node('p', { class: 'form-text' },
            `${labels.plan_pursuit}: ${assignmentLabel}`));
        let state = 'ready', frozen = null, protection = null;
        const locked = new Map();
        function unlock() {
            frozen = null;
            body.removeAttribute('data-private-confirmation-pending');
            for (const [control, disabled] of locked) control.disabled = disabled;
            locked.clear();
        }
        const recovery = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const sectionLabels = new Map(review.sections.map(row => [row.section.id, row.section.code]));
        const validReceipt = result => window.validRegistrationPlanReceipt(result, student, review.operation_id, sections, command.credit_choices);
        const reference = recoveryOptions && review.can_confirm && validId(review.operation_id)
            ? node('section', { 'aria-label': recoveryOptions.labels.schedule_reference },
                node('h3', { class: 'h6' }, recoveryOptions.labels.schedule_reference),
                node('p', { class: 'text-break' }, node('code', {}, review.operation_id)),
                node('p', {}, recoveryOptions.labels.receipt_reference_help)) : null;
        function clearDenied() {
            unlock();
            state = 'denied';
            deny();
        }
        function uncertain(message = labels.plan_uncertain) {
            state = 'uncertain';
            if (checkSaved) { checkSaved.hidden = false; checkSaved.disabled = false; }
            recovery.textContent = message;
            recovery.setAttribute('role', 'alert'); recovery.focus();
        }
        async function finish(result) {
            unlock();
            state = 'complete';
            await onComplete(result, sectionLabels);
        }
        const checkSaved = recoveryOptions ? button(recoveryOptions.labels.schedule_check, async () => {
            if (!body.isConnected || !isCurrent() || state !== 'uncertain' || frozen === null) return;
            state = 'checking'; checkSaved.disabled = confirm.disabled = true;
            recovery.setAttribute('role', 'status'); recovery.textContent = recoveryOptions.labels.schedule_lookup_loading;
            let result;
            try {
                result = await request(recoveryOptions.path(frozen.operation_id));
            } catch (error) {
                if (!body.isConnected || !isCurrent()) return;
                if ([401, 403].includes(error.status)) { clearDenied(); return; }
                confirm.disabled = false;
                uncertain(recoveryOptions.labels.schedule_lookup_failed);
                return;
            }
            if (!body.isConnected || !isCurrent()) return;
            if (!validReceipt(result)) { clearDenied(); return; }
            await finish(result);
        }) : null;
        if (checkSaved) checkSaved.hidden = true;
        const confirm = button(
            labels.plan_confirm,
            async () => {
                if (!body.isConnected || !isCurrent() || !['ready', 'uncertain'].includes(state)) return;
                state = 'confirming';
                if (frozen === null) {
                    frozen = structuredClone({ ...command, operation_id: review.operation_id,
                        revision: review.revision, review_token: review.review_token });
                    if (protection === null) {
                        protection = window.createPrivateDecisionControls({ node, task: ui.task, root: body, status: recovery });
                        protection.protect(() => frozen === null, { navigation: true });
                    }
                    for (const control of body.querySelectorAll('input, select, textarea, button')) {
                        if (control === confirm || control === checkSaved) continue;
                        locked.set(control, control.disabled); control.disabled = true;
                    }
                    body.setAttribute('data-private-confirmation-pending', '');
                }
                if (checkSaved) checkSaved.disabled = true;
                recovery.setAttribute('role', 'status'); recovery.textContent = labels.plan_saving;
                let result;
                try {
                    result = await request(commitUrl, "POST", frozen);
                } catch (error) {
                    if (!body.isConnected || !isCurrent()) return;
                    if ([401, 403, 404].includes(error.status)) { clearDenied(); return; }
                    if ([400, 409, 410, 422].includes(error.status)) {
                        unlock();
                        state = 'stale'; confirm.hidden = true; reference?.remove();
                        if (checkSaved) checkSaved.hidden = true;
                        recovery.textContent = labels.plan_stale;
                        recovery.setAttribute('role', 'alert'); recovery.focus();
                    } else uncertain();
                    return;
                }
                if (!body.isConnected || !isCurrent()) return;
                if (!validReceipt(result)) { uncertain(); return; }
                await finish(result);
            },
            true,
        );
        confirm.disabled = !review.can_confirm || (Boolean(recoveryOptions) && !reference);
        for (const row of review.sections) {
            const control = window.createRegistrationCreditInput(ui, row.section,
                creditChoices[row.section.id] ?? row.student.credits_milli,
                () => { confirm.disabled = true; reference?.remove(); }, '', row.student.waitlist);
            if (!control) continue;
            if (Object.hasOwn(unfinished, row.section.id)) {
                control.input.value = unfinished[row.section.id];
                confirm.disabled = true;
                reference?.remove();
            }
            controls.set(row.section.id, control);
            body.append(control.card);
        }
        const choices = () => Object.fromEntries([...controls].map(([id, control]) => [id, control.read()]));
        body.append(
            ...(reference && !confirm.disabled ? [reference] : []),
            node(
                "div",
                { class: "d-flex flex-wrap gap-2 my-3" },
                confirm, ...(checkSaved ? [checkSaved] : []),
                button(labels.plan_refresh, () => {
                    if (retired || !body.isConnected || !isCurrent() || !['ready', 'stale'].includes(state)) return;
                    return reopen(choices());
                }),
                button(labels.plan_revise, () => { if (frozen === null) return revise(); }),
            ),
            recovery,
            node(
                "p",
                { class: "form-text" },
                labels.plan_retry,
            ),
        );
        if (focusReview) {
            const heading = body.querySelector('h3');
            heading.tabIndex = -1;
            heading.focus();
        }
    };
};

/* Shared exact academic-credit choice. Drafts live only in the current private task. */
window.createRegistrationCreditInput = function ({ node }, section, value, changed, suffix = '', waitlist = null) {
    if (!section.student_selectable_credits || !section.credit_policy) return null;
    const configNode = document.getElementById('workspace-config') || document.getElementById('campus-config');
    const labels = configNode ? JSON.parse(configNode.textContent).credit_policy_labels || {} : {};
    const text = (key, fallback) => labels[key] || fallback;
    const policy = section.credit_policy;
    const sequence = (window.createRegistrationCreditInput.sequence || 0) + 1;
    window.createRegistrationCreditInput.sequence = sequence;
    const id = `registration-credits-${section.id || section.section_id}-${sequence}`;
    const helpId = `${id}-help`;
    const input = node('input', { id, name: 'credits_milli', type: 'number', class: 'form-control', required: true,
        min: String(policy.minimum_milli / 1000), max: String(policy.maximum_milli / 1000),
        step: String(policy.increment_milli / 1000), value: String((value ?? section.credits_milli) / 1000),
        'aria-describedby': helpId });
    input.addEventListener('input', changed);
    const card = node('fieldset', { class: 'record-form-section bg-white mb-3', 'data-credit-choice': '' },
        node('legend', { class: 'h6' }, text('student_choice', 'Academic credits for this registration')),
        node('label', { for: id, class: 'form-label' }, suffix || section.code || section.section_code || ''), input,
        node('p', { id: helpId, class: 'form-text' }, text('range_help',
            'Allowed: {min}–{max} academic credits, in increments of {step}.')
            .replace('{min}', policy.minimum_milli / 1000).replace('{max}', policy.maximum_milli / 1000)
            .replace('{step}', policy.increment_milli / 1000)),
        node('p', { class: 'form-text' }, text('choice_review',
            'Choose credits, then refresh the review to calculate fees before confirming. Editing credits requires a new review.')));
    const requested = waitlist?.credits_milli;
    if (/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(waitlist?.entry_id ?? '') && Number.isSafeInteger(requested)
        && requested >= policy.minimum_milli && requested <= policy.maximum_milli
        && (requested - policy.minimum_milli) % policy.increment_milli === 0) {
        const amount = String(requested / 1000);
        const restore = node('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary mt-2' },
            labels.restore_waitlist_credits.replace('{credits}', amount));
        restore.addEventListener('click', () => {
            if (!card.isConnected || input.disabled || input.readOnly) return;
            input.value = amount;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus();
        });
        card.append(restore);
    }
    return { card, input, read(report = true) {
        const [whole, fraction = ''] = input.value.split('.');
        const milli = Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
        if (!input.validity.valid || !/^\d+(?:\.\d{1,3})?$/.test(input.value)
            || milli < policy.minimum_milli || milli > policy.maximum_milli
            || (milli - policy.minimum_milli) % policy.increment_milli !== 0) {
            if (!report) return null;
            input.reportValidity();
            throw new Error(text('invalid', 'Use a nonnegative credit value with up to three decimal places, at most 999.999.'));
        }
        return milli;
    } };
};
