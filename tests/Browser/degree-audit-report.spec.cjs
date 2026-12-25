const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const report = require('./support/degree-audit-report-sample.cjs');
const { fixture: workspaceFixture, accessible: workspaceAccessible } = require('./support/student-degree-fixture.cjs');

const id = n => `01K${String(n).padStart(23, '0')}`;
const student = id(41), pursuit = id(43);
const shots = process.env.ETSIS_DEGREE_AUDIT_SHOTS || null;
const noticePaths = ['admissions', 'academic', 'transcript', 'standing', 'graduation', 'registration', 'advising', 'enrollment']
    .map(kind => `/portal/api/${kind}-updates/`).concat(['/portal/api/announcements/', '/portal/api/registration-open/']);

async function portal(page, options = {}) {
    const calls = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/portal/api/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        calls.push({ path, method: request.method() });
        if (path.endsWith('/degree-audit/pdf/')) {
            return route.fulfill({ status: 200, body: '%PDF-1.7 fictional', headers: {
                'Content-Type': 'application/pdf', 'Cache-Control': 'private, no-store',
                'Content-Disposition': 'attachment; filename="unofficial-degree-audit.pdf"' } });
        }
        let data;
        if (path === '/portal/api/student-links/') data = { students: [{ id: student }] };
        else if (path.endsWith('/degree-programs/')) data = { student_id: student, after: null, items: [{ id: pursuit,
            program_code: 'BSCS', program_title: 'Computing', term_code: '26/FA', status: 'active', catalog_year: '2026-2027' }],
            next_after: null };
        else if (path === '/portal/api/notification-preferences/') data = { desktop: false, sound: false, sound_file: '', volume: 50 };
        else if (noticePaths.includes(path)) data = { items: [], next_after: null };
        else if (path.endsWith('/standing/')) data = { items: [], as_of: '2026-08-10', student_id: student, pursuit_id: pursuit, pursuit_status: 'active' };
        else if (path.endsWith('/advisors/')) data = { items: [], pursuit_status: 'active', as_of: '2026-08-10', student_id: student, pursuit_id: pursuit };
        else if (path.endsWith('/degree-progress/')) {
            data = { status: 'review', input_status: 'verified', current_record_count: 2,
                context: { name: 'B.S. Computing <b>fictional</b>', academic_year_code: '2026-2027', version: 1, cohort_changed: false },
                minimums: [{ key: 'min_credits_milli', required_milli: 120000, actual_minimum_milli: 45000,
                    actual_maximum_milli: 45000, status: 'below_minimum' }],
                gpa: { cumulative: { ready: true, milli: 3500, credits_milli: 45000 }, overall: { ready: true, milli: 3500, credits_milli: 45000 } },
                work_summary: { placement_established: false, unused_completed_count: null, awaiting_grade_count: 1, awaiting_grade_milli: 3000 },
                allocation: { outcome: 'infeasible', groups: [] },
                records: [],
                ...(options.noReport ? {} : { report: structuredClone(options.report ?? report) }),
            };
            data.review_scope = require('node:crypto').createHash('sha256').update(`degree-progress:${student}:${pursuit}`).digest('hex');
        } else throw new Error(`Unexpected private request ${path}`);
        await route.fulfill({ json: data, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Review progress · BSCS · 26/FA', exact: true }).click();
    return { calls, errors };
}

/** A settled placement: applied, shared, surplus and excluded courses plus the "not applied anywhere" list. */
function settledReport() {
    const settled = structuredClone(report);
    const course = (course_code, status, explanation, extra = {}) => ({ course_code, course_title: `Fictional ${course_code}`,
        term_code: '25/FA', grade: 'B', credits_milli: 3000, transfer: false, status, explanation, ...extra });
    Object.assign(settled, { outcome: 'feasible', placement_established: true, still_needed: [] });
    settled.groups = [{ ...settled.groups[0], rows: [
        course('ENG.101', 'completed', { code: 'applied', credits_milli: 3000 }),
        course('ENG.102', 'applied_elsewhere', { code: 'used_elsewhere', group: 'Writing <b>intensive</b>' },
            { applied_to: 'Writing <b>intensive</b>' }),
        course('ENG.103', 'not_needed', { code: 'not_needed' }),
        course('ENG.104', 'not_counted', { code: 'needs_review', detail: 'scale_differs' }, { match_status: 'scale_differs' }),
        course('ENG.105', 'waived', { code: 'waived' }, { term_code: null, grade: null, credits_milli: null }),
    ] }];
    settled.unused = [
        course('ENG.103', 'not_applied', { group: 'General education', code: 'not_needed' }),
        course('ART.120', 'not_applied', { code: 'not_on_any_list' }),
        course('MTH.090', 'not_applied', { group: 'General education', code: 'grade_below_minimum', grade: 'D' }),
    ];
    return settled;
}

async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('student degree audit shows group status, applied courses and what is still needed', async ({ page }) => {
    const f = await portal(page);
    const audit = page.getByRole('region', { name: 'Degree audit', exact: true });
    await expect(audit).toBeVisible();
    await expect(audit).toContainText('B.S. Computing <b>fictional</b>');
    await expect(audit).toContainText('2026-2027 catalog · Version 1');
    await expect(audit).toContainText('Unofficial degree audit');
    await expect(audit.locator('b')).toHaveCount(0);
    await expect(audit.getByRole('progressbar')).toHaveCount(2);
    const needed = audit.getByRole('region', { name: 'What you still need', exact: true });
    await expect(needed).toContainText('Major core <b>fictional</b>: 6 more credits');
    await expect(needed).toContainText('Required courses still needed: CS.301 Fictional Systems');
    await expect(needed).toContainText('Electives: 2 more courses');
    await expect(needed).toContainText('Earned credits: 45 of 120 required');

    const groups = audit.locator('[data-degree-audit-group]');
    await expect(groups).toHaveCount(3);
    await expect(groups.nth(0)).toContainText('Completed');
    await expect(groups.nth(0)).toContainText('6 of 6 credits applied');
    await expect(groups.nth(0)).toContainText('Exception applied');
    await expect(groups.nth(0).getByRole('table', { name: 'Courses for General education' })).toBeVisible();
    await expect(groups.nth(0)).toContainText('Fulfills HIS.101');
    await expect(groups.nth(1)).toContainText('In progress');
    await expect(groups.nth(1)).toContainText('12 credits required');
    await expect(groups.nth(1).getByRole('row', { name: /CS\.201/ })).toContainText('In progress');
    await expect(groups.nth(1).getByRole('row', { name: /CS\.301/ })).toContainText('Still needed');
    await expect(groups.nth(1).getByRole('row', { name: /CS\.150/ })).toContainText('Does not count');
    await expect(groups.nth(2)).toContainText('Not started');
    await expect(groups.nth(2)).toContainText('No courses apply to this group yet.');
    await expect(audit.getByRole('region', { name: 'Substitutions, waivers and exceptions' })).toContainText('HIS.110 Fictional History');
    await expect(page.getByRole('heading', { name: 'How this review was calculated', exact: true })).toBeVisible();
    expect(f.errors).toEqual([]);
});

test('course filter and collapsible groups work by keyboard and announce their state', async ({ page }) => {
    const f = await portal(page);
    const audit = page.getByRole('region', { name: 'Degree audit', exact: true });
    const core = audit.locator('[data-degree-audit-group]').nth(1);
    const filter = audit.getByRole('group', { name: 'Show courses' });
    const notCompleted = filter.getByRole('button', { name: 'Not completed', exact: true });
    await notCompleted.focus();
    await page.keyboard.press('Enter');
    await expect(notCompleted).toHaveAttribute('aria-pressed', 'true');
    await expect(core.getByRole('row', { name: /CS\.101/ })).toBeHidden();
    await expect(core.getByRole('row', { name: /CS\.301/ })).toBeVisible();
    await expect(audit.locator('[data-degree-audit-group]').nth(0)).toContainText('No courses match this filter.');
    await expect(audit.getByRole('status').filter({ hasText: 'Showing not completed courses.' })).toHaveCount(1);
    await filter.getByRole('button', { name: 'Completed', exact: true }).click();
    await expect(core.getByRole('row', { name: /CS\.101/ })).toBeVisible();
    await expect(core.getByRole('row', { name: /CS\.301/ })).toBeHidden();
    await filter.getByRole('button', { name: 'All', exact: true }).click();

    const toggle = core.getByRole('button', { name: 'Hide courses for Major core <b>fictional</b>', exact: true });
    await toggle.focus();
    await page.keyboard.press('Space');
    const reopened = core.getByRole('button', { name: 'Show courses for Major core <b>fictional</b>', exact: true });
    await expect(reopened).toHaveAttribute('aria-expanded', 'false');
    await expect(core.getByRole('table')).toBeHidden();
    await expect(reopened).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(core.getByRole('table')).toBeVisible();
    await accessible(page);
    if (shots) await audit.screenshot({ path: `${shots}/portal-desktop.png` });
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    if (shots) await audit.screenshot({ path: `${shots}/portal-narrow.png` });
    expect(f.errors).toEqual([]);
});

test('print and owner PDF download use the private audit route', async ({ page }) => {
    const f = await portal(page);
    const audit = page.getByRole('region', { name: 'Degree audit', exact: true });
    const link = audit.getByRole('link', { name: 'Download PDF', exact: true });
    await expect(link).toHaveAttribute('href', `/portal/api/students/${student}/programs/${pursuit}/degree-audit/pdf/`);
    const pending = page.waitForEvent('download');
    await link.click();
    const download = await pending;
    expect(download.suggestedFilename()).toBe('unofficial-degree-audit.pdf');
    // A browser download is a plain GET of the private route; nothing else is requested for it.
    expect(new URL(download.url()).pathname).toBe(`/portal/api/students/${student}/programs/${pursuit}/degree-audit/pdf/`);
    expect(f.calls.filter(call => call.path.endsWith('/degree-audit/pdf/') && call.method !== 'GET')).toEqual([]);
    await page.evaluate(() => { window.print = () => { window.__printed = document.documentElement.classList.contains('degree-audit-printing'); }; });
    await audit.getByRole('button', { name: 'Print', exact: true }).click();
    expect(await page.evaluate(() => window.__printed)).toBe(true);
    await page.emulateMedia({ media: 'print' });
    await page.evaluate(() => {
        document.documentElement.classList.add('degree-audit-printing');
        document.querySelector('[data-degree-audit-report]').classList.add('is-printing');
    });
    await expect(audit.getByRole('link', { name: 'Download PDF', exact: true })).toBeHidden();
    await expect(audit.getByRole('table', { name: 'Courses for General education' })).toBeVisible();
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('reviews without a report keep the existing progress screen unchanged', async ({ page }) => {
    const f = await portal(page, { noReport: true });
    await expect(page.getByRole('region', { name: 'Degree audit', exact: true })).toHaveCount(0);
    await expect(page.locator('#campus-service-content')).toContainText('Earned credits');
    expect(f.errors).toEqual([]);
});

test('staff degree progress shows the same readable audit with a staff PDF route', async ({ page }) => {
    const f = await workspaceFixture(page, { assigned: true, readOnly: true, auditReport: report });
    await page.getByRole('button', { name: 'Degree progress', exact: true }).click();
    const studio = page.locator('dialog.degree-audit-studio');
    const audit = studio.getByRole('region', { name: 'Degree audit', exact: true });
    await expect(audit).toBeVisible();
    await expect(audit.locator('[data-degree-audit-group]')).toHaveCount(3);
    await expect(audit.getByRole('link', { name: 'Download PDF', exact: true }))
        .toHaveAttribute('href', `${f.base}audit/pdf/`);
    await expect(studio.getByRole('heading', { name: 'How this review was calculated', exact: true })).toBeVisible();
    await expect(studio).toContainText('All checks use one verified read');
    if (shots) await audit.screenshot({ path: `${shots}/workspace-desktop.png` });
    await workspaceAccessible(page);
    await page.setViewportSize({ width: 375, height: 812 });
    await expect(audit).toBeVisible();
    await workspaceAccessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    if (shots) await audit.screenshot({ path: `${shots}/workspace-narrow.png` });
});

test('staff combined progress offers one combined PDF and each component keeps its readable audit', async ({ page }) => {
    const f = await workspaceFixture(page, { assigned: true, readOnly: true, auditReport: report });
    await page.getByRole('button', { name: 'Combined curriculum progress', exact: true }).click();
    const studio = page.locator('dialog.degree-audit-studio');
    await expect(studio.getByRole('heading', { name: 'Combined curriculum progress', exact: true })).toBeVisible();
    const link = studio.getByRole('link', { name: 'Download combined PDF', exact: true });
    await expect(link).toHaveAttribute('href', `${f.base}combined/pdf/`);
    await expect(link).toHaveAccessibleDescription(
        'Saves an unofficial copy of the degree and every selected specialization as one PDF file.');
    await page.setViewportSize({ width: 320, height: 800 });
    await workspaceAccessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.setViewportSize({ width: 1280, height: 900 });
    await studio.getByRole('button', { name: /data component$/i }).click();
    const audit = studio.getByRole('region', { name: 'Degree audit', exact: true });
    await expect(audit).toBeVisible();
    // A component inside the joint review has no separate PDF; the combined PDF covers it.
    await expect(audit.getByRole('link', { name: 'Download PDF', exact: true })).toHaveCount(0);
    await expect(audit.getByRole('button', { name: 'Print', exact: true })).toBeVisible();
    expect(f.calls.filter(call => call.path.endsWith('/pdf/'))).toEqual([]);
});

test('each course row explains why it counts or does not, with the group shortfall in plain text', async ({ page }) => {
    const f = await portal(page);
    const audit = page.getByRole('region', { name: 'Degree audit', exact: true });
    const groups = audit.locator('[data-degree-audit-group]');
    await expect(groups.nth(0).getByRole('row', { name: /ENG\.101/ })).toContainText('Counts toward this group (3 credits).');
    await expect(groups.nth(0).getByRole('row', { name: /HIS\.110/ }))
        .toContainText('Counts in place of HIS.101 through an approved substitution.');
    await expect(groups.nth(0).locator('[data-degree-audit-group-needed]')).toHaveCount(0);
    const core = groups.nth(1);
    await expect(core.locator('[data-degree-audit-group-needed]')).toHaveText('Still needed: 6 more credits.');
    await expect(core.getByRole('row', { name: /CS\.101/ })).toContainText('Can count toward this group.');
    await expect(core.getByRole('row', { name: /CS\.201/ }))
        .toContainText('Not graded yet. It counts here if you complete it with the required grade.');
    await expect(core.getByRole('row', { name: /CS\.150/ }))
        .toContainText('Grade D (1 grade points) is below the 2 grade points this requirement needs.');
    await expect(core.getByRole('row', { name: /CS\.160/ }))
        .toContainText('Too old: this course is past the age limit this group allows.');
    await expect(core.getByRole('row', { name: /CS\.301/ })).toContainText('Required for this group and not completed yet.');
    await expect(groups.nth(2).locator('[data-degree-audit-group-needed]')).toHaveText('Still needed: 2 more courses.');
    // Explanations are text in the existing status cell; the six-column table layout is unchanged.
    await expect(core.locator('thead th')).toHaveCount(6);
    await accessible(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await expect(core.getByRole('row', { name: /CS\.150/ }).locator('[data-degree-audit-explanation]')).toBeVisible();
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('a settled audit explains shared, surplus and review courses and lists courses not applied anywhere', async ({ page }) => {
    const f = await portal(page, { report: settledReport() });
    const audit = page.getByRole('region', { name: 'Degree audit', exact: true });
    const group = audit.locator('[data-degree-audit-group]').first();
    // The status already names the other group, so its repeated "instead" sentence is not shown.
    await expect(group.getByRole('row', { name: /ENG\.102/ })).toContainText('Applied to Writing <b>intensive</b>');
    await expect(group.getByRole('row', { name: /ENG\.102/ })).not.toContainText('instead');
    await expect(group.locator('b')).toHaveCount(0);
    await expect(group.getByRole('row', { name: /ENG\.103/ })).toContainText('Not needed here: other courses already meet this group.');
    await expect(group.getByRole('row', { name: /ENG\.104/ }))
        .toContainText('Graded under a different grading scale. The registrar needs to compare it; no conversion is assumed.');
    await expect(group.getByRole('row', { name: /ENG\.105/ }))
        .toContainText('This requirement is waived for this program. A waiver earns no credit.');
    const unused = audit.getByRole('region', { name: 'Courses not applied anywhere', exact: true });
    await expect(unused.getByRole('row', { name: /ART\.120/ }))
        .toContainText('Not on the list for any course group. It may still count toward total credits and GPA.');
    await expect(unused.getByRole('row', { name: /ENG\.103/ }))
        .toContainText('General education: Not needed here: other courses already meet this group.');
    await expect(unused.getByRole('row', { name: /MTH\.090/ }))
        .toContainText('General education: The grade is below the minimum this requirement needs.');
    if (shots) await page.screenshot({ path: `${shots}/student-explanations.png`, fullPage: true });
    await accessible(page);
    expect(f.errors).toEqual([]);
});
