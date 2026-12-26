"use strict";
const test = require("node:test"),
    assert = require("node:assert/strict");
const fs = require("node:fs"),
    vm = require("node:vm");
const { node, walk } = require("./support/elements.cjs");
const operation = '3'.padStart(26, '0'), revision = 'a'.repeat(64), sectionId = '4'.padStart(26, '0');
const studentId = "00000000000000000000000002";
const { workflows, messages } = require('./support/workflows.cjs');
const { document } = workflows({});
const presentation = fs.readFileSync("public/assets/js/campus-time.js", "utf8") + "\n"
    + fs.readFileSync("public/assets/js/review-guidance.js", "utf8") + "\n"
    + fs.readFileSync("public/assets/js/registration-schedule.js", "utf8") + "\n"
    + fs.readFileSync("public/assets/js/private-workflow-actions.js", "utf8") + "\n"
    + fs.readFileSync("public/assets/js/registration-pursuit-choices.js", "utf8");
const conflict = (blocked) => ({
    status: "conflict",
    mode: blocked ? "block" : "warn",
    blocked,
    conflict_count: 1,
    unpublished_count: 0,
    conflicts: [
        {
            section_code: "TEST.101 <img>",
            starts_at: "2026-09-01T16:30:00Z",
            ends_at: "2026-09-01T17:00:00Z",
        },
    ],
});
const registrationReview = (schedule) => ({
    operation_id: operation,
    revision: revision,
    review_token: "private-proof",
    section: {
        id: sectionId,
        active: true,
        seats_remaining: 20,
        code: "A",
        course_code: "TEST.101",
        course_title: "Fictional course",
        credits_milli: 3000,
        term_starts_on: "2026-08-01",
        term_ends_on: "2026-12-31",
    },
    students: [
        {
            id: studentId,
            given_name: "Fictional",
            family_name: "Student",
            institutional_id: "TEST-42",
            active: true,
            enrollment_id: null,
            issues: [],
            prerequisites: { status: "not_required" },
            schedule,
            charges: {
                currency: "USD",
                total_minor: 1000,
                items: [
                    { name: "Section fee", basis: "section", minor: 1000, currency: "USD", status: "new" },
                ],
                problems: [],
            },
        },
    ],
});
function presenter() {
    const window = {};
    vm.runInNewContext(presentation, { window, document });
    return window.createRegistrationSchedule({ node });
}
test("shared text distinguishes blocking, warnings, unpublished schedules and earlier unknown history", () => {
    const p = presenter();
    assert.match(p.panel(conflict(true)).textContent, /registration blocked/);
    assert.match(p.panel(conflict(false)).textContent, /warning/);
    assert.match(
        p.panel({ status: "not_fully_checked", unpublished_count: 2 }).textContent,
        /2 section schedules are unpublished/,
    );
    assert.match(p.text({ status: "not_recorded" }), /not recorded/);
    assert.match(p.text({ status: "clear" }), /No overlaps in published/);
    assert.equal(
        walk(p.panel(conflict(true))).some((e) => e.tag === "img"),
        false,
    );
});
async function staff(blocked, group = false) {
    // These peripheral workflows are constructed by the registration studio, but never invoked here.
    const unused = () => { throw new Error('Unexpected peripheral workflow invocation.'); };
    const window = { createRegisteredCreditCorrection: () => unused, createSectionChange: () => unused, createEnrollmentReinstatement: () => ({ history: unused }) },
        sent = [];
    let body, pending;
    vm.runInNewContext(presentation, { window, document });
    vm.runInNewContext(fs.readFileSync("public/assets/js/student-directory-privacy.js", "utf8"), { window, document });
    vm.runInNewContext(fs.readFileSync("public/assets/js/workspace-registration.js", "utf8"), workflows(window));
    const component = window.createWorkspaceRegistration({
        node,
        can: () => false,
        table: (headers, rows) => node("table", {}, rows.flat()),
        recordSummary: (rows) => node("dl", {}, rows.flat()),
        openDrawer: () => {
            body = node("div");
            return body;
        },
        task: (run) => {
            pending = Promise.resolve().then(run);
            return pending;
        },
        money: (minor, currency) => `${minor / 100} ${currency}`,
        refreshDirectory: async () => {},
        buildForm: async (fields, values) => {
            const form = node("form");
            form.elements = {};
            for (const [name] of fields) {
                const field = node("input", {
                    name,
                    value: values[name] ?? "",
                });
                form.elements[name] = field;
                form.append(field);
            }
            return form;
        },
        request: async (path, method, data) => {
            sent.push({ path, method, data });
            if (path.endsWith('/review/')) return registrationReview(conflict(blocked));
            return { batch_id: operation, section_id: sectionId, created: 1, existing: 0, registrations: [
                { student_id: studentId, enrollment_id: '5'.padStart(26, '0'), created: true, status: 'A' },
            ] };
        },
    });
    let returned = false;
    if (group)
        await component.start(sectionId, [
            { id: studentId, name: "Fictional Student", institutional_id: "TEST-42" },
        ]);
    else
        await component.single(studentId, async () => {
            returned = true;
        });
    const form = walk(body).find((e) => e.tag === "form");
    form.elements.section_id.value = sectionId;
    form.events.submit({ preventDefault() {} });
    await pending;
    await new Promise(setImmediate);
    return {
        get body() { return body; },
        sent,
        returned: () => returned,
        find: (text) => walk(body).find((e) => e.tag === "button" && e.textContent === text),
    };
}
test("staff single registration previews overlaps and disables only a blocked confirmation", async () => {
    const blocked = await staff(true);
    assert.equal(blocked.find("Confirm registration").disabled, true);
    assert.equal(
        blocked.sent.some((r) => r.path === "/sis/registrations/"),
        false,
    );
    const warn = await staff(false);
    const confirm = warn.find("Confirm registration");
    assert.equal(confirm.disabled, false);
    await confirm.events.click({ currentTarget: confirm });
    assert.equal(warn.returned(), false);
    assert.ok(warn.body.textContent.includes(messages('registration-change-labels').staff_registration_created));
    assert.equal(walk(warn.body).find(element => element.tag === 'code').textContent, operation);
    const back = warn.find(messages('registration-change-labels').staff_drop_back);
    await back.attributes.onclick({ currentTarget: back });
    assert.equal(warn.returned(), true);
    assert.equal(warn.sent.find((r) => r.path === "/sis/registrations/").data.by_staff, true);
});
async function portal({ result = conflict(true), gate = null } = {}) {
    const source = fs.readFileSync("public/assets/js/portal.js", "utf8");
    const code = source.slice(
        source.indexOf("    function confirmRegistration("),
        source.indexOf("    const transcriptCopies ="),
    );
    const window = { addEventListener() {}, removeEventListener() {}, degreeEligibilityLabels: { pursuit: 'Program pursuit', pursuit_more: 'More programs',
        pursuit_choose: 'Choose a pursuit', pursuit_loading: 'Loading pursuits', pursuit_failed: 'Pursuits unavailable' } },
        sent = [];
    let form, pending;
    const context = {
        window,
        document,
        config: { course_auditing_labels: {} },
        graduateRegistration: null,
        registrationParentActive: () => true,
        registrationDenied: null,
        enrollmentReference: value => /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value),
        registrationLabels: {}, notificationLabels: messages('notification-labels'),
        registrationChangeLabels: messages('registration-change-labels'),
        MutationObserver: class { observe() {} disconnect() {} },
        requestAnimationFrame: callback => queueMicrotask(callback),
        el: node,
        me: { students: [{ id: studentId, primary_program_id: "program" }] },
        feedbackText: (key, fallback) => fallback,
        pageLeaving: false,
        portalDialogGeneration: 0,
        programName: () => "Fictional Program",
        amount: () => "10.00 USD",
        button: (label, run) => node('button', { onclick: run }, label),
        control: (f, name, label, type, options = {}) => {
            const e = node(type === 'select' ? 'select' : 'input', { name, ...options });
            f.append(e);
            return e;
        },
        selectOptions: (element, options) => {
            element.value = '';
            element.replaceChildren(...options.map(item => node('option', { value: item.id }, item.label)));
        },
        dialog: (title, value) => {
            form = value;
        },
        task: (run) => {
            pending = Promise.resolve().then(run);
            return pending;
        },
        one: (selector, value) => (value ? walk(value).find((e) => e.attributes.type === "submit") : node('div')),
        bootstrap: { Modal: { getInstance: () => ({ hide() {} }) } },
        notice() {},
        renderService: async () => {},
        request: async (path, method, data) => {
            sent.push({ path, method, data });
            if (path.endsWith('/degree-programs/')) return { student_id: studentId, after: data.after, items: [{ id: '00000000000000000000000001', status: 'active',
                program_code: 'TEST', program_title: 'Fictional program', term_code: '26/FA' }], next_after: null };
            if (gate) await gate;
            if (path.endsWith('/review/')) {
                const review = registrationReview(result);
                review.students[0].assignment_id = data.assignment_id;
                return review;
            }
            return {};
        },
    };
    workflows(window);
    vm.createContext(context);
    vm.runInContext(presentation, context);
    vm.runInContext(code, context);
    context.confirmRegistration({
        id: sectionId,
        course_code: "TEST.101",
        title: "Fictional",
        section_code: "A",
        fee_minor: 1000,
        currency: "USD",
    });
    return {
        get form() {
            return form;
        },
        sent,
        context,
        ready: async () => {
            // The real pursuit reader starts after attachment and then requests the selected review.
            for (let turn = 0; turn < 10; turn++) await Promise.resolve();
            await pending;
        },
        submit: async () => {
            form.events.submit({ preventDefault() {} });
            await pending;
        },
    };
}
test("student registration waits for the owner-specific review before enabling confirmation", async () => {
    const f = await portal();
    assert.equal(walk(f.form).find((e) => e.attributes.type === "submit").disabled, true);
    await f.ready();
    assert.equal(walk(f.form).find((e) => e.attributes.type === "submit").disabled, true);
    assert.equal(f.sent.filter(row => row.path.endsWith('/review/')).length, 1);
    assert.equal(f.sent.find(row => row.path.endsWith('/review/')).data.student_id, studentId);
    assert.match(f.form.textContent, /registration blocked/);
    const warn = await portal({ result: conflict(false) });
    await warn.ready();
    assert.equal(walk(warn.form).find((e) => e.attributes.type === "submit").disabled, false);
    await warn.submit();
    assert.equal(warn.sent.at(-1).path, "/portal/api/register/");
});
test("an unpublished student schedule is explained without claiming a clear timetable", async () => {
    const f = await portal({
        result: {
            status: "not_fully_checked",
            unpublished_count: 1,
            blocked: false,
        },
    });
    await f.ready();
    assert.match(f.form.textContent, /unpublished/);
    assert.equal(f.form.textContent.includes("No overlaps"), false);
    assert.equal(walk(f.form).find((e) => e.attributes.type === "submit").disabled, false);
});
test("a dismissed student dialog ignores a late private review response", async () => {
    let finish;
    const gate = new Promise((resolve) => {
        finish = resolve;
    });
    const f = await portal({ gate });
    await Promise.resolve();
    f.context.portalDialogGeneration++;
    finish();
    await f.ready();
    assert.equal(walk(f.form).find((e) => e.attributes.type === "submit").disabled, true);
    assert.equal(f.form.textContent.includes("TEST.101 <img>"), false);
    assert.equal(
        f.sent.some((r) => r.path === "/portal/api/register/"),
        false,
    );
});

test("the shared registration review explains exact new prices without rendering tokens or markup", () => {
    const p = presenter();
    const review = registrationReview({ status: "clear", blocked: false });
    review.students[0].charges = {
        currency: "USD",
        total_minor: 1375,
        problems: [],
        items: [
            {
                name: "Tuition <script>",
                basis: "registered_credit",
                minor: 375,
                currency: "USD",
                status: "new",
                rate_minor: 125,
                credits_milli: 3000,
                term_starts_on: "2026-08-01",
                term_ends_on: "2026-12-31",
            },
            { name: "Term fee", basis: "term", minor: 500, currency: "USD", status: "not_due" },
            { name: "Section fee", basis: "section", minor: 1000, currency: "USD", status: "new" },
        ],
    };
    const panel = p.registration(review, (minor, currency) => `${(minor / 100).toFixed(2)} ${currency}`);
    assert.match(panel.textContent, /13.75 USD/);
    assert.match(panel.textContent, /3 credits at 1.25 USD per credit/);
    assert.match(panel.textContent, /Not added with this registration/);
    assert.match(panel.textContent, /not an account balance/);
    assert.equal(panel.textContent.includes(review.review_token), false);
    assert.equal(
        walk(panel).some((e) => e.tag === "script"),
        false,
    );
});
test("pricing, holds, missing requirements and insufficient seats disable the shared confirmation", () => {
    const p = presenter();
    for (const problem of ["price", "hold", "prerequisite", "seat", "section"]) {
        const review = registrationReview({ status: "clear", blocked: false });
        if (problem === "price") review.students[0].charges.problems.push("Resolve pricing.");
        if (problem === "prerequisite") review.students[0].prerequisites.status = "missing";
        if (problem === "hold")
            review.students[0].issues.push("An active restriction prevents registration.");
        if (problem === "seat") review.section.seats_remaining = 0;
        if (problem === "section") review.section.active = false;
        assert.equal(p.canConfirm(review), false, problem);
    }
    const existing = registrationReview({ status: "not_rechecked", blocked: false });
    existing.students[0].enrollment_id = "existing";
    existing.students[0].enrollment_status = "N";
    existing.students[0].charges = { currency: "USD", total_minor: 0, items: [], problems: [] };
    existing.section.seats_remaining = 0;
    existing.section.active = false;
    assert.equal(p.canConfirm(existing), true);
    assert.match(p.registration(existing, String).textContent, /creates no new charges/);
});
test("staff and student confirmations send the exact reviewed operation, revision and private proof", async () => {
    const f = await staff(false);
    await f
        .find("Confirm registration")
        .events.click({ currentTarget: f.find("Confirm registration") });
    const payload = f.sent.find((entry) => entry.path === "/sis/registrations/").data;
    assert.equal(payload.operation_id, operation);
    assert.equal(payload.revision, revision);
    assert.equal(payload.review_token, "private-proof");
    const own = await portal({ result: { status: "clear", blocked: false } });
    await own.ready();
    await own.submit();
    assert.equal(own.sent.at(-1).data.review_token, "private-proof");
    assert.equal(own.sent.at(-1).data.by_staff, undefined);
    assert.ok(walk(own.form).some((e) => e.tag === "button" && e.textContent === "Refresh review"));
});

test("group registration lazily presents each price and carries the reviewed proof into confirmation", async () => {
    const f = await staff(false, true);
    const details = walk(f.body).find((e) => e.tag === "details");
    assert.ok(details);
    assert.equal(details.textContent.includes("New registration charges"), false);
    details.open = true;
    details.events.toggle();
    assert.match(details.textContent, /New registration charges/);
    assert.match(details.textContent, /Section fee/);
    details.open = false;
    details.events.toggle();
    assert.equal(details.textContent.includes("New registration charges"), false);
    const confirm = f.find("Confirm group registration");
    assert.equal(confirm.disabled, false);
    await confirm.events.click({ currentTarget: confirm });
    const saved = f.sent.find((entry) => entry.path.endsWith("/commit/"));
    assert.equal(saved.data.review_token, "private-proof");
    assert.equal(saved.data.operation_id, operation);
    assert.equal(saved.data.revision, revision);
});

test("prerequisite details render lazily from captured labels and omit private support", () => {
    const window = {};
    vm.runInNewContext(presentation, { window });
    const ui = window.createRegistrationSchedule({ node });
    const details = ui.prerequisites({ course_statuses: ["met", "missing"] }, [
        { code: "MATH.101", title: "Fictional <img> algebra" },
        { code: "ENG.101", title: "Fictional writing" },
    ]);
    assert.equal(details.textContent, "Required courses");
    details.open = true;
    details.events.toggle();
    assert.match(details.textContent, /MATH.101.*Verified completed coursework/);
    assert.match(details.textContent, /ENG.101.*Passing coursework not verified for this pursuit/);
    assert.equal(
        walk(details).some((e) => e.tag === "img"),
        false,
    );
    const length = details.textContent.length;
    details.events.toggle();
    assert.equal(details.textContent.length, length);
    assert.equal(ui.prerequisites({ course_statuses: [] }, []), null);
});

test("registration next steps use captured checks and render only when opened", () => {
    const ui = presenter();
    const details = ui.readiness([
        {
            code: "restrictions",
            label: "Registration restrictions",
            status: "blocked",
            message: "An active restriction prevents registration.",
            next_step: "Fictional help <img>.",
        },
    ]);
    assert.equal(details.textContent, "Registration checks");
    details.open = true;
    details.events.toggle();
    assert.match(details.textContent, /Needs attention/);
    assert.match(details.textContent, /Fictional help <img>/);
    assert.equal(
        walk(details).some((e) => e.tag === "img"),
        false,
    );
    assert.equal(ui.readiness([]), null);
});

test("prerequisite alternatives are explained as one requirement rather than separate missing courses", () => {
    const window = {};
    vm.runInNewContext(presentation, { window });
    const ui = window.createRegistrationSchedule({ node });
    const details = ui.prerequisites({ course_statuses: ["met", "missing", "met"], groups: [
        { positions: [0, 1], met: true }, { positions: [2], met: true },
    ] }, [{ code: "MATH.101", title: "Algebra <b>fictional</b>" },
        { code: "MATH.110", title: "Foundations" }, { code: "ENG.101", title: "Writing" }]);
    details.open = true;
    details.events.toggle();
    assert.match(details.textContent, /MATH.101.*OR MATH.110/);
    assert.equal(walk(details).filter(e => e.tag === "li").length, 2);
    assert.equal(details.textContent.includes("Needs attention"), false);
    assert.equal(walk(details).some(e => e.tag === "b"), false);
});

test("counted prerequisites show distinct-course progress while sharing course labels across requirements", () => {
    const window = {};
    vm.runInNewContext(presentation, { window });
    const ui = window.createRegistrationSchedule({ node });
    const details = ui.prerequisites({ course_statuses: ["met", "missing", "missing"], groups: [
        { positions: [0, 1, 2], met: false, required_count: 2, completed_count: 1 },
        { positions: [0], met: true, required_count: 1, completed_count: 1 },
    ] }, [{ code: "MATH.101", title: "Algebra" }, { code: "MATH.110", title: "Foundations" },
        { code: "MATH.120", title: "Geometry" }]);
    details.open = true;
    details.events.toggle();
    assert.match(details.textContent, /At least 2 distinct courses required · 1 verified/);
    assert.match(details.textContent, /Needs attention/);
    assert.equal(details.textContent.includes(" OR "), false);
    assert.equal(walk(details).filter(e => e.tag === "li").length, 2);
    assert.equal((details.textContent.match(/MATH.101/g) || []).length, 2);
});

test("grade-point prerequisite details distinguish a zero minimum from an absent one", () => {
    const window = {};
    vm.runInNewContext(presentation, { window });
    const ui = window.createRegistrationSchedule({ node });
    const details = ui.prerequisites({ course_statuses: ["met"], groups: [
        { positions: [0], met: false, required_count: 1, completed_count: 0, minimum_grade_points_milli: 2675 },
        { positions: [0], met: true, required_count: 1, completed_count: 1, minimum_grade_points_milli: 0 },
    ] }, [{ code: "MATH.101", title: "Fictional <script> course" }]);
    details.open = true; details.events.toggle();
    assert.match(details.textContent, /Minimum 2.675 grade points per counted course · 0 verified/);
    assert.match(details.textContent, /Minimum 0 grade points per counted course · 1 verified/);
    assert.match(details.textContent, /Needs attention/);
    assert.equal(walk(details).some(e => e.tag === "script"), false);
});

test("co-requisite readiness distinguishes prior completion from selected and missing companions", () => {
    const ui = presenter(), review = registrationReview({ status: "clear", blocked: false });
    review.section.corequisite_courses = [{ code: "LAB.101", title: "Fictional <script> lab" }];
    review.students[0].corequisites = { status: "met", prior_completion: true, courses: ["completed"] };
    const details = ui.registration(review, (value, currency) => `${value} ${currency}`);
    assert.match(details.textContent, /no new registration or charge/);
    assert.equal(walk(details).some(element => element.tag === "script"), false);
    assert.equal(ui.canConfirm(review), true);
    review.students[0].corequisites = { status: "missing", prior_completion: false, courses: ["missing"] };
    assert.equal(ui.canConfirm(review), false);
    assert.match(ui.corequisites(review.students[0].corequisites, review.section.corequisite_courses).textContent,
        /same academic term/);
    review.students[0].corequisites = { status: "met", prior_completion: false, courses: ["planned"] };
    assert.match(ui.corequisites(review.students[0].corequisites, review.section.corequisite_courses).textContent,
        /Included in this selected schedule/);
});

test("readiness explains the accepted window and distinguishes published self-registration from earlier setup", () => {
    const review = registrationReview({ status: "clear", blocked: false });
    review.section.registration_window = {
        opens_at: "2026-08-01T16:00:00+00:00",
        closes_at: "2026-08-31T07:00:00+00:00",
        course_limit: 6,
        published: true,
        timezone: "America/Los_Angeles",
    };
    review.section.web_registration = false;
    review.section.self_registration_recorded = true;
    const p = presenter();
    const details = p.registration(review, (minor, currency) => `${minor} ${currency}`).textContent;
    assert.match(details, /Maximum 6 courses/);
    assert.match(details, /Published policy verified/);
    // The window names the institution's zone; a midnight close ends the previous day there.
    assert.match(details, /Registration window: Aug 1, 2026, 9:00\sAM Pacific Daylight Time/);
    assert.match(details, /through the end of Aug 30, 2026 \(midnight Pacific Daylight Time\)/);
    if (Intl.DateTimeFormat().resolvedOptions().timeZone === "Asia/Tokyo") {
        assert.match(details, /Pacific Daylight Time \(Aug 2, 2026, 1:00\sAM Japan Standard Time your time\)/);
        assert.match(details, /Pacific Daylight Time\) \(Aug 31, 2026, 4:00\sPM Japan Standard Time your time\)/);
    } else if (Intl.DateTimeFormat().resolvedOptions().timeZone === "America/Los_Angeles") {
        assert.doesNotMatch(details, /your time/);
    }
    assert.match(details, /Staff registration only/);
});

test("prerequisite readiness explains alternative requirements without labelling every unmet route mandatory", () => {
    const view = presenter();
    const details = view.prerequisites({ course_statuses: ["missing", "met"],
        group_policy: { required_count: 1, total_count: 2, completed_count: 1 },
        groups: [{ positions: [0], met: false }, { positions: [1], met: true }] },
        [{ code: "MATH.101", title: "Fictional math" }, { code: "STAT.101", title: "Fictional statistics" }]);
    details.open = true;
    details.events.toggle();
    assert.match(details.textContent, /Meet 1 of 2 prerequisite requirements; 1 verified/);
    assert.match(details.textContent, /Not met:/);
    assert.doesNotMatch(details.textContent, /Meet each requirement/);
});

test("nested prerequisite readiness shows the qualifying route without a misleading flat count", () => {
    const view = presenter();
    const details = view.prerequisites({ course_statuses: ["met", "met", "missing"],
        group_policy: { rule: { required_count: 2, met: true, children: [
            { requirement: 0, met: true }, { required_count: 1, met: true, children: [
                { requirement: 1, met: true }, { requirement: 2, met: false },
            ] },
        ] } }, groups: [0, 1, 2].map(i => ({ positions: [i], met: i < 2 })) },
        ["A", "B", "C"].map(code => ({ code, title: "Fictional course" })));
    details.open = true;
    details.events.toggle();
    assert.match(details.textContent, /Complete all · Met/);
    assert.match(details.textContent, /Complete any one · Met/);
    assert.match(details.textContent, /Requirement 3 · Not met/);
    assert.match(details.textContent, /Unmet alternatives may remain/);
    assert.doesNotMatch(details.textContent, /undefined|Meet each requirement|Needs attention:/);
});

test('source-specific prerequisite guidance is minimized and translated using semantic keys', () => {
    const window = {};
    vm.runInNewContext(presentation, { window, Intl });
    const ui = window.createRegistrationSchedule({ node, prerequisiteOriginLabels: {
        field: 'Travaux préalables', transfer: '<img> Transfert', scope: 'La politique du diplôme reste distincte.',
    } });
    const detail = ui.prerequisites({ course_statuses: ['missing'],
        groups: [{ positions: [0], required_count: 1, completed_count: 0, met: false }],
        group_policy: { credit_origin: 'transfer', required_count: 1, completed_count: 0, total_count: 1 },
    }, [{ code: 'HIST 101', title: 'Fictional history' }]);
    assert.ok(detail.textContent.includes('Travaux préalables: <img> Transfert'));
    assert.ok(detail.textContent.includes('La politique du diplôme reste distincte.'));
    assert.equal(walk(detail).some(element => element.tag === 'img'), false);
});
