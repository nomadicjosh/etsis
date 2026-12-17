const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const { start, facts, post, register, admit } = require('./student-workflows-helpers.cjs');
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const fs = require('node:fs/promises');

async function timetableStudent(page, query = '') {
    const ids = await start(page, '?timetable=1' + query);
    let command;
    page.on('request', request => {
        if (new URL(request.url()).pathname === '/portal/api/register/') command = JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
    });
    await register(page);
    return { ids, original: () => command };
}

test('a real meeting-plan publication requires a fresh student review before download', async ({ page }) => {
    const { ids } = await timetableStudent(page, '&later_meeting=1');
    await page.goto('/portal/timetable/');
    const academic = page.locator('.academic-timetable');
    await expect(academic).toContainText('1 published meetings');
    const staff = { 'X-Fictional-Staff': '1' };
    const plan = `/sis/sections/${ids.section}/meeting-plan/`;
    const review = await post(page, plan + 'review/', { reason: 'Fictional second approved meeting publication.' }, staff);
    expect(review.status()).toBe(200);
    const { review_token } = await review.json();
    const published = await post(page, plan + 'publish/', { review_token }, staff);
    expect(published.status()).toBe(200);
    const afterPublication = await facts(page);
    const control = academic.getByRole('button', { name: 'Download class calendar (.ics)', exact: true });
    const refused = page.waitForResponse(response => response.url().endsWith('/timetable/export/'));
    await control.click();
    expect((await refused).status()).toBe(409);
    await expect(control).toHaveCount(0);
    await academic.getByRole('button', { name: 'Retry timetable view', exact: true }).press('Enter');
    await expect(academic).toContainText('2 published meetings');
    const arrival = page.waitForEvent('download');
    await control.click();
    const file = await fs.readFile(await (await arrival).path(), 'utf8');
    expect(file.match(/BEGIN:VEVENT/g)).toHaveLength(2);
    expect(file).toContain('CLASS:PRIVATE');
    expect(file).not.toContain('private additional timetable');
    expect(await facts(page)).toEqual(afterPublication);
});

test('timetable recovery connects a billed registration, exact read retries, a private calendar and later removed access', async ({ page }) => {
    const work = await timetableStudent(page), before = await facts(page), reads = [];
    page.on('request', request => { if (new URL(request.url()).pathname.startsWith('/portal/api/')) reads.push(new URL(request.url()).pathname); });
    await page.route('**/portal/api/timetable/context/', route => route.fulfill({ status: 409, json: { error: 'Fictional temporary context failure.' } }), { times: 1 });
    await page.route('**/portal/api/timetable/view/', route => route.fulfill({ status: 409, json: { error: 'Fictional temporary class read failure.' } }), { times: 1 });
    await page.goto('/portal/timetable/');
    await page.getByRole('button', { name: 'Retry timetable context', exact: true }).click();
    await page.getByRole('button', { name: 'Retry timetable view', exact: true }).click();
    const academic = page.locator('.academic-timetable');
    await expect(academic).toContainText('JOURNEY.101'); await expect(academic).toContainText('1 published meetings');
    await expect(academic).not.toContainText('private timetable planning purpose');
    expect(await facts(page)).toEqual(before);
    await page.route('**/portal/api/timetable/export/', route => route.fulfill({ status: 409, json: { error: 'Fictional temporary calendar failure.' } }), { times: 1 });
    const control = page.getByRole('button', { name: 'Download class calendar (.ics)', exact: true }); await control.click();
    await expect(academic).toContainText('The class calendar could not be prepared.');
    await expect(control).toHaveCount(0);
    await academic.getByRole('button', { name: 'Retry timetable view', exact: true }).press('Enter');
    const arrival = page.waitForEvent('download'); await control.click(); const downloaded = await arrival;
    const file = await fs.readFile(await downloaded.path(), 'utf8');
    expect(file).toContain('CLASS:PRIVATE'); expect(file).toContain('TRANSP:OPAQUE'); expect(file).toContain('JOURNEY.101');
    expect(file).not.toContain('planning purpose'); expect(file).not.toContain(work.ids.student); expect(file).not.toContain(work.ids.person);
    expect(await facts(page)).toEqual(before);
    expect(reads).not.toContain('/portal/api/me/'); expect(reads.some(path => path.startsWith('/portal/api/accounts/'))).toBe(false);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click(); await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden(); const dropped = await facts(page);
    expect(dropped).toMatchObject({ persons: before.persons, students: before.students, credits: 0, balance_minor: 0 });
    await page.goto('/portal/timetable/'); await expect(academic).toContainText('active course registration or teaching assignment');
    const denied = await post(page, '/portal/api/timetable/view/', { term_id: work.ids.term, date: work.ids.timetable_date, view: 'week' });
    expect(denied.status()).toBe(403); expect(denied.headers()['cache-control']).toContain('no-store'); expect(denied.headers()['phpdebugbar-id']).toBeUndefined();
    expect((await post(page, '/portal/api/register/', work.original())).status()).toBe(200); expect(await facts(page)).toEqual(dropped);
    expect(await fs.readFile(await downloaded.path(), 'utf8')).toBe(file);
});

test('My timetable coursework refresh stays tied to the original enrollment after a real drop and re-registration', async ({ page }) => {
    const { ids } = await timetableStudent(page);
    const headers = { 'X-Fictional-Staff': '1' };
    const registered = await facts(page);
    const created = await post(page, `/sis/sections/${ids.section}/assignments/`, {
        title: 'Fictional timetable exercise', possible_hundredths: 1000, due_on: ids.timetable_date,
    }, headers);
    expect(created.status()).toBe(201);
    const assignment = (await created.json()).id;
    const definition = await page.request.get(`/sis/assignments/${assignment}/`, { headers });
    expect(definition.status()).toBe(200);
    const revision = (await definition.json()).revision;
    expect((await post(page, `/sis/assignments/${assignment}/scores/`, {
        student_id: ids.student, earned_hundredths: 800, version: 0,
        assignment_revision: revision, enrollment_id: registered.enrollment_id,
    }, headers)).status()).toBe(200);

    const before = await facts(page);
    const saved = `/portal/student/coursework/${ids.section}/`;
    const api = `/portal/api/coursework/${ids.section}/`;
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).click();
    const plan = page.getByRole('region', { name: 'Your planned schedule', exact: true });
    const query = page.getByLabel('Course code or title', { exact: true });
    await query.fill('Fictional unsent catalog query');
    const enrollment = page.getByRole('table', { name: 'Your course registrations', exact: true });
    const openScores = enrollment.getByRole('button', { name: /assignment scores$/ });
    const modal = page.getByRole('dialog');
    const modalReads = [];
    const track = request => modalReads.push(new URL(request.url()).pathname);
    page.on('request', track);
    await page.route('**' + api, route => route.fulfill({ status: 503 }), { times: 1 });
    await openScores.press('Enter');
    await expect(modal.getByRole('alert')).toBeFocused();
    await modal.getByRole('button', { name: 'Retry assignment scores', exact: true }).press('Enter');
    await expect(modal.getByRole('table', { name: 'Your assignment scores', exact: true })).toContainText('Fictional timetable exercise');
    await modal.getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await expect(openScores).toBeFocused();
    expect(modalReads.filter(path => path === api)).toHaveLength(2);
    expect(modalReads).not.toContain('/portal/api/me/');
    page.off('request', track);
    await expect(plan).toContainText('1 of 10 sections selected');
    await expect(query).toHaveValue('Fictional unsent catalog query');
    expect(await facts(page)).toEqual(before);
    await page.goto('/portal/timetable/');
    const date = page.getByLabel('Calendar date', { exact: true });
    const selectedDate = ids.timetable_date.slice(0, 8) + '15';
    await date.fill(selectedDate);
    await page.getByRole('button', { name: 'Month', exact: true }).click();
    const dayLabel = new Date(`${selectedDate}T12:00:00Z`).toLocaleDateString('en-US',
        { timeZone: 'UTC', weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' });
    await page.locator('.academic-timetable-day').filter({ hasText: dayLabel }).click();
    const course = page.getByRole('link', { name: /^Assignment scores for / });
    const courseUrl = `${saved}#timetable-${ids.term}-${selectedDate}-month-${registered.enrollment_id}`;
    await expect(course).toHaveAttribute('href', courseUrl);
    expect(saved).not.toContain(ids.student);
    const reads = [];
    page.on('request', request => reads.push(new URL(request.url()).pathname));
    await page.route('**' + api, route => route.fulfill({ status: 503, json: { error: 'Fictional coursework failure' } }), { times: 1 });
    await course.click();
    const content = page.locator('#campus-service-content');
    const backToTimetable = content.getByRole('link', { name: 'Back to My timetable', exact: true });
    await expect(content.getByRole('alert')).toContainText('Assignment scores could not be read');
    await expect(backToTimetable).toHaveAttribute('href', '/portal/timetable/');
    await content.getByRole('button', { name: 'Retry assignment scores', exact: true }).press('Enter');
    const scores = content.getByRole('table', { name: 'Your assignment scores', exact: true });
    await expect(scores).toContainText('Fictional timetable exercise');
    await expect(scores.getByRole('cell', { name: '8', exact: true })).toBeVisible();
    await expect(content).toContainText('official final grade is recorded separately');
    expect(reads.filter(path => path === api)).toHaveLength(2);
    expect(reads).not.toContain('/portal/api/me/');
    expect(reads.some(path => path.endsWith('/transcript/'))).toBe(false);
    const response = await page.request.get(api, { headers: { Accept: 'application/json' } });
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const payload = await response.json();
    expect(payload.enrollment_id).toBe(registered.enrollment_id);
    expect(JSON.stringify(payload)).not.toMatch(/institutional_id|person_id|student_id|assignment_id/);
    expect((await page.request.get(api, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(before);
    const timetableReturn = `/portal/timetable/#class-${ids.section}-${ids.term}-${selectedDate}-month-${registered.enrollment_id}`;
    await expect(backToTimetable).toHaveAttribute('href', timetableReturn);
    await backToTimetable.press('Enter');
    await expect(course).toBeFocused();
    await expect(date).toHaveValue(selectedDate);
    await expect(page.getByRole('button', { name: 'Month', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await expect(page).toHaveURL(/\/portal\/timetable\/$/);
    await course.press('Enter');
    await expect(scores).toContainText('Fictional timetable exercise');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);

    const other = await page.context().newPage();
    await other.goto('/portal/student/registration/');
    await other.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await other.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(other.getByRole('dialog')).toBeHidden();
    const dropped = await facts(other);
    expect(dropped).toMatchObject({ credits: 0, balance_minor: 0 });
    await other.goto(timetableReturn);
    await expect(other.getByRole('status').filter({ hasText: 'The previous class could not be selected in your timetable.' })).toBeFocused();
    await expect(await facts(other)).toEqual(dropped);
    await register(other);
    const replacement = await facts(other);
    expect(replacement.enrollment_id).not.toBe(registered.enrollment_id);
    const staleScores = page.waitForResponse(response => response.url().endsWith(api));
    await content.getByRole('button', { name: 'Refresh assignment scores', exact: true }).press('Enter');
    const refusal = await staleScores;
    expect(refusal.status()).toBe(409);
    expect(JSON.parse(new URLSearchParams(refusal.request().postData()).get('_workspace_json')))
        .toEqual({ enrollment_id: registered.enrollment_id });
    await expect(content.getByRole('alert')).toContainText('The registration may have changed.');
    await expect(scores).toHaveCount(0);
    await expect(backToTimetable).toHaveAttribute('href', timetableReturn);
    await backToTimetable.press('Enter');
    await expect(page.getByRole('status').filter({ hasText: 'The previous class could not be selected in your timetable.' })).toBeFocused();
    await expect(course).not.toBeFocused();
    await expect(course).toHaveAttribute('href', new RegExp(replacement.enrollment_id + '$'));
    await expect(date).toHaveValue(selectedDate);
    await page.goto(courseUrl);
    await expect(content.getByRole('alert')).toContainText('The registration may have changed.');
    await expect(scores).toHaveCount(0);
    await page.goto(saved);
    await expect(scores.getByText('Not yet graded', { exact: true })).toBeVisible();
    await expect(scores.getByRole('cell', { name: '8', exact: true })).toHaveCount(0);
    await other.close();
});

test('timetable recovery rejects an older accepted period after a genuine later drop removes current class access', async ({ page, context }) => {
    const work = await timetableStudent(page); await page.goto('/portal/timetable/');
    const academic = page.locator('.academic-timetable'); await expect(academic).toContainText('JOURNEY.101');
    let release, entered;
    const gate = new Promise(resolve => { release = resolve; }), reached = new Promise(resolve => { entered = resolve; });
    let held = false, reviewedRevision;
    await page.route('**/portal/api/timetable/view/', async route => {
        if (held) return route.continue(); held = true;
        const response = await route.fetch(); expect(response.status()).toBe(200);
        reviewedRevision = (await response.json()).revision;
        entered(); await gate; return route.fulfill({ response });
    });
    await page.getByRole('button', { name: 'Next', exact: true }).click(); await reached;
    const other = await context.newPage(); await other.goto('/portal/student/registration/');
    await other.getByRole('button', { name: 'Drop / withdraw', exact: true }).click(); await other.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(other.getByRole('dialog')).toBeHidden(); const dropped = await facts(other);
    const refusal = page.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/timetable/view/' && response.status() === 403);
    await page.getByLabel('Calendar date', { exact: true }).fill(work.ids.timetable_date); await page.getByRole('button', { name: 'View timetable', exact: true }).click(); await refusal;
    await expect(academic.getByRole('alert')).toContainText('Your timetable is unavailable for this account.');
    const late = page.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/timetable/view/' && response.status() === 200);
    release(); await late; await expect(academic).not.toContainText('JOURNEY.101');
    await expect(page.getByLabel('Academic term', { exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(dropped);
    const exportReply = await post(page, '/portal/api/timetable/export/', {
        term_id: work.ids.term, date: work.ids.timetable_date, view: 'week', revision: reviewedRevision,
    });
    expect(exportReply.status()).toBe(403); expect(await facts(page)).toEqual(dropped);
    await other.close();
});

test('an unmet course leads through exact discovery to reviewed registration for the chosen non-primary pursuit', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?progress_registration=1');
    await page.goto('/portal/student/progress/');
    const before = await facts(page);
    const me = await (await page.request.get('/portal/api/grade-context/')).json();
    const choices = await (await post(page, `/portal/api/students/${ids.student}/degree-programs/`, {})).json();
    const target = choices.items.find(item => item.id === ids.target_pursuit);
    const openProgress = async () => {
        await page.getByRole('button', { name: `Review progress · ${target.program_code} · ${target.term_code}`, exact: true }).click();
        await page.getByText('Course-group details', { exact: true }).click();
        await page.getByText('Named-course review', { exact: true }).click();
    };
    await openProgress();
    const publicCourse = await page.getByRole('link', { name: `Find sections for ${ids.course_code}`, exact: true })
        .getAttribute('href');
    const course = new URL(publicCourse, page.url()).searchParams.get('course');
    const privateLink = page.getByRole('link', { name: `Plan registration for ${ids.course_code}`, exact: true });
    await expect(privateLink).toHaveAttribute('href', `/portal/student/registration/?course=${course}`);
    const queries = [];
    let fault = true;
    await page.route('**/portal/api/courses/**', route => {
        queries.push(new URL(route.request().url()).searchParams);
        if (fault) {
            fault = false;
            return route.fulfill({ status: 409, json: { error: 'Fictional course discovery failure.' } });
        }
        return route.continue();
    });
    await privateLink.click();
    expect(new URL(page.url()).searchParams.get('course')).toMatch(/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/);
    expect(page.url()).not.toContain(ids.student);
    expect(page.url()).not.toContain(ids.target_pursuit);
    await page.getByRole('button', { name: 'Retry course search', exact: true }).press('Enter');
    await expect(page.locator('.campus-course-card')).toHaveCount(1);
    expect(queries.map(query => query.get('course'))).toEqual([course, course]);
    expect(queries.every(query => !query.has('student_id') && !query.has('assignment_id'))).toBe(true);
    await page.unroute('**/portal/api/courses/**');
    await expect(page.getByRole('button', { name: 'Show all courses', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const confirm = page.getByRole('button', { name: 'Confirm registration', exact: true });
    await expect(confirm).toBeDisabled();
    const reviewReply = page.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/registration/review/');
    await page.getByLabel('Program pursuit for this registration', { exact: true }).selectOption(ids.target_pursuit);
    const review = await (await reviewReply).json();
    expect(review.students[0].assignment_id).toBe(ids.target_pursuit);
    await expect(confirm).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const acceptedRequest = page.waitForRequest(request => new URL(request.url()).pathname === '/portal/api/register/');
    await confirm.click();
    const accepted = JSON.parse(new URLSearchParams((await acceptedRequest).postData()).get('_workspace_json'));
    await expect(page.getByRole('dialog')).toBeHidden();
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: before.persons, students: before.students, credits: 1, balance_minor: 10000 });
    expect(registered.events).toBeGreaterThan(before.events);
    expect((await (await page.request.get('/portal/api/grade-context/')).json()).students[0].primary_program_id).toBe(me.students[0].primary_program_id);
    expect((await post(page, '/portal/api/register/', accepted)).status()).toBe(200);
    expect(await facts(page)).toEqual(registered);
    expect((await post(page, '/portal/api/register/', { ...accepted, assignment_id: ids.primary_pursuit })).status()).toBe(409);
    expect(await facts(page)).toEqual(registered);
    await page.goto('/portal/student/progress/');
    await openProgress();
    await expect(page.getByRole('link', { name: `Find sections for ${ids.course_code}`, exact: true })).toHaveCount(0);
    await expect(page.getByRole('link', { name: `Plan registration for ${ids.course_code}`, exact: true })).toHaveCount(0);
    await page.getByText('1 matching attempt', { exact: true }).click();
    await expect(page.locator('main')).toContainText('Awaiting a final grade');
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => ({ local: localStorage.length, session: sessionStorage.length }))).toEqual({ local: 0, session: 0 });
});

test('an owner confirms a secondary-pursuit schedule and recovers the exact accepted plan after a lost reply', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?progress_registration=1');
    await page.goto('/portal/student/progress/');
    const before = await facts(page);
    const me = await (await page.request.get('/portal/api/grade-context/')).json();
    const programs = await (await post(page, `/portal/api/students/${ids.student}/degree-programs/`, {})).json();
    const target = programs.items.find(item => item.id === ids.target_pursuit);
    await page.getByRole('button', { name: `Review progress · ${target.program_code} · ${target.term_code}`, exact: true }).click();
    await page.getByText('Course-group details', { exact: true }).click();
    await page.getByText('Named-course review', { exact: true }).click();
    await page.getByRole('link', { name: `Plan registration for ${ids.course_code}`, exact: true }).click();
    const add = page.getByRole('button', { name: 'Add to schedule', exact: true });
    await expect(add).toHaveCount(1);
    await add.click();
    await page.getByRole('button', { name: 'Show all courses', exact: true }).press('Enter');
    await expect(add).toHaveCount(2);
    expect(new URL(page.url()).searchParams.has('course')).toBe(false);
    await expect(page.getByRole('region', { name: 'Your planned schedule' })).toContainText('1 of 10 sections selected');
    await page.locator('.campus-course-card').filter({ hasText: ids.course_code + '.EXTRA' })
        .getByRole('button', { name: 'Add to schedule', exact: true }).click();
    const reviewButton = page.getByRole('button', { name: 'Review schedule', exact: true });
    await expect(page.getByRole('region', { name: 'Your planned schedule' })).toContainText('2 of 10 sections selected');
    await expect(reviewButton).toBeDisabled();
    await page.getByLabel('Program pursuit for this schedule', { exact: true }).selectOption(ids.target_pursuit);
    const reply = page.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/registration-plan/review/');
    await reviewButton.click();
    const reviewed = await (await reply).json();
    expect(reviewed.sections.map(row => row.student.assignment_id)).toEqual([ids.target_pursuit, ids.target_pursuit]);
    expect(new Set(reviewed.sections.map(row => row.section.id))).toEqual(new Set([ids.section, ids.planning_section]));
    expect(reviewed.term_course_limits).toEqual([expect.objectContaining({
        term_id: ids.term, registered_courses: 0, selected_courses: 2, projected_courses: 2,
    })]);
    await expect(page.getByRole('region', { name: 'Term course limits', exact: true }))
        .toContainText('0 registered + 2 selected = 2 of');
    await page.getByRole('button', { name: 'Refresh schedule review', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm schedule', exact: true })).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const reference = await page.getByRole('region', { name: 'Schedule reference' }).locator('code').textContent();
    expect(reference).not.toBe(reviewed.operation_id);
    const receiptPath = `/portal/api/students/${ids.student}/schedule-receipts/${reference}/`;
    expect((await page.request.get(receiptPath, { headers: { Accept: 'application/json' } })).status()).toBe(404);
    let accepted = null, original = null, lost = false, writes = 0;
    await page.route('**/portal/api/registration-plan/commit/', async route => {
        writes++;
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true;
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            accepted = await response.json(); original = command;
            return route.abort('failed');
        }
        expect(command).toEqual(original);
        await route.continue();
    });
    const confirm = page.getByRole('button', { name: 'Confirm schedule', exact: true });
    await confirm.click();
    await expect(page.getByRole('alert').filter({ hasText: 'The schedule confirmation outcome is uncertain.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Refresh schedule review', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Revise selection', exact: true })).toBeDisabled();
    await expect(confirm).toBeEnabled();
    expect(original.assignment_id).toBe(ids.target_pursuit);
    expect(accepted.created).toBe(2);
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: before.persons, students: before.students, credits: 2, balance_minor: 20000 });
    expect(accepted.plan_id).toBe(reference);
    const check = page.getByRole('button', { name: 'Check saved schedule', exact: true });
    await page.route('**' + receiptPath, route => route.fulfill({ status: 404, json: { error: 'Fictional pending receipt.' } }), { times: 1 });
    await check.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'The saved schedule could not be read.' })).toBeFocused();
    await expect(confirm).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Refresh schedule review', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toBeVisible();
    const receiptRead = page.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const saved = await receiptRead;
    expect(saved.request().method()).toBe('GET');
    expect(await saved.json()).toEqual(accepted);
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(registered);
    expect((await (await page.request.get('/portal/api/grade-context/')).json()).students[0].primary_program_id).toBe(me.students[0].primary_program_id);
    expect((await post(page, '/portal/api/registration-plan/commit/', { ...original, assignment_id: ids.primary_pursuit })).status()).toBe(409);
    expect(await facts(page)).toEqual(registered);
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a lost single-registration reply recovers the exact enrollment after a later drop', async ({ page, context }) => {
    const ids = await start(page);
    await page.goto('/portal/student/registration/');
    const dialog = page.getByRole('dialog');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    let original, receipt, commits = 0;
    await page.route('**/portal/api/register/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++commits === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200);
            receipt = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original);
        if (commits === 2) {
            const response = await route.fetch(); expect(response.status()).toBe(200);
            return route.fulfill({ response, json: { ...receipt, section_id: '00000000000000000000000001' } });
        }
        return route.continue();
    });
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    const uncertain = dialog.getByRole('alert').filter({ hasText: 'The registration result is uncertain.' });
    const retry = dialog.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(uncertain).toBeFocused();
    await expect(dialog.getByRole('button', { name: 'Refresh review', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(dialog).toBeVisible();
    const registered = await facts(page);
    expect(registered).toMatchObject({ enrollment_id: receipt.registrations[0].enrollment_id, credits: 1, balance_minor: 10000 });
    const other = await context.newPage(); await other.goto('/portal/student/registration/');
    await other.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await other.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(other.getByRole('dialog')).toBeHidden(); await other.close();
    const dropped = await facts(page); expect(dropped).toMatchObject({ credits: 0, balance_minor: 0 });
    await retry.press('Enter'); await expect(uncertain).toBeFocused();
    const confirmation = page.locator('[data-enrollment-receipt]');
    await expect(confirmation).toHaveCount(0);
    const receiptPath = `/portal/api/students/${ids.student}/registration-receipts/${original.operation_id}/`;
    let reads = 0;
    await page.route('**' + receiptPath, route => ++reads === 1
        ? route.fulfill({ status: 404, json: { error: 'Fictional unavailable receipt.' } }) : route.continue());
    const check = dialog.getByRole('button', { name: 'Check saved registration', exact: true });
    await check.press('Enter');
    await expect(dialog.getByRole('alert').filter({ hasText: 'The saved registration could not be verified yet.' })).toBeFocused();
    await expect(dialog.getByRole('button', { name: 'Refresh review', exact: true })).toBeDisabled();
    await expect(retry).toBeEnabled();
    const accepted = page.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const response = await accepted;
    expect(response.request().method()).toBe('GET');
    const { status, ...saved } = receipt;
    expect(status).toBe('registered');
    expect(await response.json()).toEqual(saved);
    await expect(dialog).toBeHidden();
    expect(commits).toBe(2);
    expect(reads).toBe(2);
    const action = confirmation.getByRole('button', { name: /^View enrollment status for / });
    const current = page.waitForResponse(response => new URL(response.url()).pathname
        === `/portal/api/students/${ids.student}/enrollment-outcomes/${registered.enrollment_id}/`);
    await action.press('Enter');
    expect(await (await current).json()).toMatchObject({ enrollment_id: registered.enrollment_id, status: 'dropped' });
    await expect(dialog).toContainText('Course dropped');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(action).toBeFocused();
    expect(await facts(page)).toEqual(dropped);
});

test('a student reopens a course-registration receipt after tab loss and a later drop', async ({ page, context }) => {
    const ids = await start(page);
    await page.goto('/portal/student/registration/');
    const changing = await context.newPage();
    await changing.goto('/portal/student/registration/');
    const reviewRead = changing.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/registration/review/');
    await changing.getByRole('button', { name: 'Review & register', exact: true }).click();
    const reviewed = await (await reviewRead).json();
    const dialog = changing.getByRole('dialog');
    const panel = dialog.getByRole('region', { name: 'Registration reference' });
    const reference = await panel.locator('code').textContent();
    expect(reference).toBe(reviewed.operation_id);
    await expect(panel).toContainText('A reference by itself does not mean the decision was saved.');
    await expect(dialog).not.toContainText(reviewed.review_token);
    const path = `/portal/api/students/${ids.student}/registration-receipts/${reference}/`;
    const headers = { Accept: 'application/json' };
    expect((await page.request.get(path, { headers })).status()).toBe(404);
    let saved, writes = 0;
    await changing.route('**/portal/api/register/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        saved = await response.json();
        await route.abort('failed');
    });
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(dialog.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await changing.close();
    await page.reload();
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    const later = await facts(page);
    expect(later).toMatchObject({ credits: 0, balance_minor: 0 });
    expect((await page.request.get(path, { headers: { ...headers, 'X-Fictional-Outsider': '1' } })).status()).toBe(404);
    await page.getByText('Find your saved course registration', { exact: true }).press('Enter');
    const field = page.getByLabel('Registration reference', { exact: true });
    await field.fill(reference);
    let reads = 0;
    await page.route('**' + path, route => ++reads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable original registration.' } }) : route.continue());
    const check = page.getByRole('button', { name: 'Check saved registration', exact: true });
    await check.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'The saved registration could not be read.' })).toBeFocused();
    await expect(field).toHaveValue(reference);
    const recovered = page.waitForResponse(response => new URL(response.url()).pathname === path);
    await check.press('Enter');
    const receipt = await recovered;
    expect(receipt.request().method()).toBe('GET');
    expect(receipt.headers()['cache-control']).toContain('no-store');
    expect(receipt.headers()['phpdebugbar-id']).toBeUndefined();
    const { status, ...expected } = saved;
    expect(status).toBe('registered');
    expect(await receipt.json()).toEqual(expected);
    const panelAfter = page.locator('[data-enrollment-receipt]').filter({ hasText: reference });
    await expect(panelAfter.getByRole('status')).toBeFocused();
    await expect(panelAfter).toContainText('The original confirmation registered you for this course.');
    const action = panelAfter.getByRole('button', { name: 'View saved enrollment status', exact: true });
    const outcome = page.waitForResponse(response => new URL(response.url()).pathname
        === `/portal/api/students/${ids.student}/enrollment-outcomes/${saved.registrations[0].enrollment_id}/`);
    await action.press('Enter');
    expect(await (await outcome).json()).toMatchObject({ enrollment_id: saved.registrations[0].enrollment_id, status: 'dropped' });
    await page.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await expect(action).toBeFocused();
    expect(reads).toBe(2);
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(later);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('owner registration, billing, early drop and re-registration share actual protected decisions', async ({ page }) => {
    const ids = await start(page, '?registration=withdrawal');
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/portal/courses/');
    await expect(page.getByText(ids.course_code, { exact: false }).first()).toBeVisible();
    await page.getByRole('link', { name: 'View registration options', exact: true }).click();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('$100.00');
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(dialog).toBeHidden();
    const first = await facts(page);
    expect(first).toMatchObject({ credits: 1, persons: 1, students: 1, balance_minor: 10000 });
    const target = `/portal/student/${ids.student}/enrollments/${first.enrollment_id}/`;
    const api = `/portal/api/students/${ids.student}/enrollment-outcomes/${first.enrollment_id}/`;
    const content = page.locator('#campus-service-content');
    const refresh = content.getByRole('button', { name: 'Refresh enrollment status', exact: true });
    const feed = page.locator('.workspace-notification-dialog');
    const requests = [];
    const track = request => requests.push(new URL(request.url()).pathname);
    page.on('request', track);
    let failed = false;
    await page.route('**' + api, route => {
        if (failed) return route.continue();
        failed = true;
        return route.fulfill({ status: 409, json: { error: 'Fictional private status read error' } });
    });
    await page.locator('#campus-notifications-open').click();
    await feed.getByRole('button', { name: 'View enrollment status', exact: true }).click();
    await expect(page).toHaveURL(new RegExp(target + '$'));
    await expect(content.getByRole('alert')).toContainText('could not be loaded');
    const returnToRegistration = content.getByRole('link', { name: 'Back to registration', exact: true });
    await expect(returnToRegistration).toHaveAttribute('href', '/portal/student/registration/');
    await refresh.press('Enter');
    await expect(content).toContainText('Course registration accepted');
    expect(requests.filter(path => path === api)).toHaveLength(2);
    expect(requests).not.toContain('/portal/api/me/');
    expect(requests).not.toContain('/portal/api/registration/context/');
    page.off('request', track);
    await page.unroute('**' + api);
    await expect(returnToRegistration).toHaveAttribute('href', `/portal/student/registration/#enrollment-${first.enrollment_id}`);
    await returnToRegistration.press('Enter');
    const currentRow = page.getByRole('table', { name: 'Your course registrations', exact: true })
        .getByRole('button', { name: /^View enrollment status for / });
    await expect(currentRow).toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/registration\/$/);
    expect(await facts(page)).toEqual(first);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$100.00');
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await expect(dialog).toContainText('does not issue a cash refund');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(dialog).toBeHidden();
    const dropped = await facts(page);
    expect(dropped).toMatchObject({ enrollment_id: null, credits: 0, balance_minor: 0 });
    expect(dropped.events).toBeGreaterThan(first.events);
    await page.locator('#campus-notifications-open').click();
    const droppedNotice = feed.locator('.notification-feed-card').filter({ hasText: 'Course dropped' });
    await droppedNotice.getByRole('button', { name: 'View enrollment status', exact: true }).click();
    await expect(page).toHaveURL(new RegExp(target + '$'));
    await expect(content).toContainText('Course dropped');
    await page.locator('#campus-notifications-open').click();
    await droppedNotice.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(droppedNotice).toHaveCount(0);
    expect(await facts(page)).toEqual(dropped);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$0.00');
    await page.goto('/portal/courses/');
    await page.getByRole('link', { name: 'View registration options', exact: true }).click();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(dialog).toBeHidden();
    const second = await facts(page);
    expect(second).toMatchObject({ credits: 1, persons: 1, students: 1, balance_minor: 10000 });
    expect(second.enrollment_id).not.toBe(first.enrollment_id);
    const shell = await page.goto(target);
    expect(shell.headers()['cache-control']).toContain('no-store');
    expect(shell.headers()['referrer-policy']).toBe('no-referrer');
    await expect(content).toContainText('Course dropped');
    await expect(content).not.toContainText('Course registration accepted');
    await expect(content.getByRole('button', { name: 'Drop / withdraw', exact: true })).toHaveCount(0);
    const response = await page.request.get(api, { headers: { Accept: 'application/json' } });
    expect(response.status()).toBe(200);
    const status = await response.json();
    expect(Object.keys(status).sort()).toEqual(['course_code', 'course_title', 'effective_at', 'enrollment_id', 'label_source',
        'section_code', 'status', 'student_id', 'term_code']);
    expect(status).toMatchObject({ enrollment_id: first.enrollment_id, status: 'dropped', label_source: 'accepted' });
    expect((await page.request.get(api, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    await page.setViewportSize({ width: 320, height: 800 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.setViewportSize({ width: 1280, height: 900 });
    expect(await facts(page)).toEqual(second);
    await returnToRegistration.press('Enter');
    const missing = page.getByRole('status').filter({ hasText: 'That enrollment is not in your current registration list.' });
    await expect(missing).toBeFocused();
    await expect(currentRow).toBeVisible();
    await expect(currentRow).not.toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/registration\/$/);
    expect(await facts(page)).toEqual(second);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$100.00');
    await page.setViewportSize({ width: 320, height: 800 });
    expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => ({ local: localStorage.length, session: sessionStorage.length }))).toEqual({ local: 0, session: 0 });
    expect(errors).toEqual([]);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    await office.goto('/admin/');
    await office.locator('.workspace-nav-link[data-workspace="students"]').click();
    await office.locator('#directory-search').fill('Browser Student');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await office.getByRole('button', { name: 'Registration history', exact: true }).click();
    const drawer = office.locator('#drawer-body');
    const historyPath = `/sis/students/${ids.student}/registration-history/`;
    let reads = 0;
    await office.route('**' + historyPath, route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!data.enrollment_id) return route.continue();
        expect(data).toEqual({ enrollment_id: first.enrollment_id });
        return ++reads === 1 ? route.fulfill({ status: 409, json: { error: 'Fictional lookup interruption.' } }) : route.continue();
    });
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(first.enrollment_id);
    await drawer.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
    await expect(drawer.getByRole('alert')).toBeFocused();
    await drawer.getByRole('button', { name: 'Retry registration history page', exact: true }).press('Enter');
    await expect(drawer.locator(`[data-enrollment-history="${first.enrollment_id}"]`)).toBeFocused();
    await expect(drawer.locator('[data-enrollment-history]')).toHaveCount(1);
    await expect(drawer).toContainText('Current records removed during add/drop');
    await expect(drawer).toContainText('Add/drop deadline at closure: 2026-08-15. Published revision 0');
    await expect(drawer.getByRole('button', { name: 'Reinstate this withdrawal', exact: true })).toHaveCount(0);
    expect(reads).toBe(2);
    await drawer.getByRole('button', { name: 'Back to history page', exact: true }).press('Enter');
    await expect(drawer.locator(`[data-enrollment-history="${second.enrollment_id}"]`)).toBeVisible();
    expect((await post(page, historyPath, { enrollment_id: first.enrollment_id })).status()).toBe(403);
    expect((await post(office, historyPath, { enrollment_id: first.enrollment_id }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(second);
    await drawer.getByRole('button', { name: 'Back to student', exact: true }).click();
    await office.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const reference = await drawer.getByRole('region', { name: 'Drop or withdrawal reference' }).locator('code').textContent();
    const receiptPath = `/sis/students/${ids.student}/drop-receipts/${reference}/`;
    const staffHeaders = { Accept: 'application/json', 'X-Fictional-Staff': '1' };
    expect((await office.request.get(receiptPath, { headers: staffHeaders })).status()).toBe(404);
    let dropWrites = 0, acceptedDrop;
    await office.route('**/sis/registrations/drop/', async route => {
        dropWrites++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        acceptedDrop = await response.json();
        expect(acceptedDrop).toMatchObject({ operation_id: reference, enrollment_id: second.enrollment_id, course_charge: 'reversed' });
        return route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm course drop', exact: true }).click();
    await office.getByRole('button', { name: 'Check saved drop', exact: true }).click();
    await expect(office.locator('#workspace-status')).toContainText('The original course charge was reversed.');
    await expect(office.locator('#workspace-status')).toContainText('This decision did not issue a cash refund.');
    expect(dropWrites).toBe(1);
    expect(await facts(page)).toMatchObject({ enrollment_id: null, credits: 0, balance_minor: 0 });
    await office.unroute('**' + historyPath);
    const exactHistory = office.waitForRequest(req => new URL(req.url()).pathname === historyPath);
    await office.getByRole('button', { name: 'View this enrollment in registration history', exact: true }).press('Enter');
    const historyRequest = await exactHistory;
    expect(JSON.parse(new URLSearchParams(historyRequest.postData()).get('_workspace_json')))
        .toEqual({ enrollment_id: second.enrollment_id });
    await expect(drawer.locator(`[data-enrollment-history="${second.enrollment_id}"]`)).toBeFocused();
    await expect(drawer.locator(`[data-enrollment-history="${first.enrollment_id}"]`)).toHaveCount(0);
    expect(dropWrites).toBe(1);

    await drawer.getByRole('button', { name: 'Back to saved course drop', exact: true }).press('Enter');
    await expect(drawer.getByRole('button', { name: 'View this enrollment in registration history', exact: true })).toBeFocused();
    expect((await page.request.get(receiptPath, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    const wrongStudent = await office.request.get(receiptPath.replace(ids.student, ids.section), { headers: staffHeaders });
    const unknown = await office.request.get(receiptPath.replace(reference, ids.section), { headers: staffHeaders });
    expect(wrongStudent.status()).toBe(404);
    expect(unknown.status()).toBe(404);
    expect(await wrongStudent.json()).toEqual(await unknown.json());
    const after = await facts(page);
    await office.reload();
    await office.locator('.workspace-nav-link[data-workspace="students"]').click();
    await office.locator('#directory-search').fill('Browser Student');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await drawer.getByRole('button', { name: 'Find saved course drop or withdrawal', exact: true }).click();
    const field = drawer.getByLabel('Drop or withdrawal reference', { exact: true });
    await field.fill(reference);
    let receiptReads = 0;
    await office.route('**' + receiptPath, route => ++receiptReads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable receipt.' } }) : route.continue());
    const check = drawer.getByRole('button', { name: 'Check saved drop or withdrawal', exact: true });
    await check.press('Enter');
    await expect(drawer.getByRole('alert')).toBeFocused();
    await expect(field).toHaveValue(reference);
    const receiptRead = office.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const saved = await receiptRead;
    expect(saved.request().method()).toBe('GET');
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(saved.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await saved.json()).toEqual(acceptedDrop);
    await expect(drawer.getByRole('heading', { name: 'Saved course drop', exact: true })).toBeFocused();
    await expect(drawer).toContainText('The original course charge was reversed.');
    const savedHistory = drawer.getByRole('button', { name: 'View this enrollment in registration history', exact: true });
    await savedHistory.press('Enter');
    await expect(drawer.locator(`[data-enrollment-history="${second.enrollment_id}"]`)).toBeVisible();
    await expect(drawer.locator(`[data-enrollment-history="${first.enrollment_id}"]`)).toHaveCount(0);
    await drawer.getByRole('button', { name: 'Back to saved course drop', exact: true }).press('Enter');
    await expect(savedHistory).toBeFocused();
    expect(dropWrites).toBe(1);
    expect(receiptReads).toBe(2);
    expect(await facts(page)).toEqual(after);
    await office.close();
});

test('an applicant submits, accepts the required offer and becomes the same student before registration', async ({ page }) => {
    const ids = await start(page, '?applicant=1&earlier_programs=1');
    await page.goto('/portal/apply/?' + new URLSearchParams({ program: ids.program, term: ids.term }));
    await expect(page.getByLabel('Choose your academic program')).toHaveValue(ids.program);
    await expect(page.getByLabel('When would you like to begin?')).toHaveValue(ids.term);
    await admit(page, ids, true);
    await register(page);
    expect(await facts(page)).toMatchObject({ persons: 1, students: 1, credits: 1, balance_minor: 10000 });
});

test('missing CSRF and another owner cannot mutate or read the student’s records', async ({ page }) => {
    const ids = await start(page);
    await register(page);
    const before = await facts(page);
    const body = { student_id: ids.student, section_id: ids.section, enrollment_id: before.enrollment_id };
    const withoutToken = await post(page, '/portal/api/drop-review/', body, { 'X-CSRF-Token': '' });
    expect(withoutToken.status()).toBe(403);
    for (const path of ['/portal/api/drop-review/', '/portal/api/registration/review/']) {
        const denied = await post(page, path, body, { 'X-Fictional-Outsider': '1' });
        expect(denied.status()).toBe(404);
        expect(denied.headers()['cache-control']).toContain('no-store');
        expect(denied.headers()['phpdebugbar-id']).toBeUndefined();
    }
    const statement = await page.request.get(`/portal/api/accounts/${before.account_id}/`, {
        headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' },
    });
    expect(statement.status()).toBe(404);
    expect(await statement.text()).not.toContain(ids.student);
    expect(await facts(page)).toEqual(before);
});

test('a lost accepted drop reply recovers its original receipt and cannot undo re-registration', async ({ page }) => {
    await start(page);
    await register(page);
    const first = await facts(page);
    let original;
    await page.route('**/portal/api/drop/', async route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    }, { times: 1 });
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect.poll(async () => (await facts(page)).balance_minor).toBe(0);
    await dialog.getByRole('button', { name: 'Check saved drop', exact: true }).click();
    await expect(dialog).toBeHidden();
    await register(page);
    const readded = await facts(page);
    expect(readded.enrollment_id).not.toBe(first.enrollment_id);
    const retried = await post(page, '/portal/api/drop/', original);
    expect(retried.status()).toBe(200);
    expect(await retried.json()).toMatchObject({ academic_records_removed: true, cash_refund_issued: false });
    expect(await facts(page)).toEqual(readded);
    await page.reload();
    await expect(page.getByRole('table', { name: 'Your course registrations' })).toContainText('Registered');
});

test('individual-change recovery retries the original single drop after a genuine later re-registration', async ({ page, context }) => {
    await start(page); await register(page);
    const registered = await facts(page);
    let original = null, accepted = null, lost = false;
    await page.route('**/portal/api/drop/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true; original = command;
            const reply = await route.fetch(); expect(reply.status()).toBe(200); accepted = await reply.json();
            return route.abort('failed');
        }
        expect(command).toEqual(original); return route.continue();
    });
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Refresh review', exact: true })).toBeDisabled();
    expect(await facts(page)).toMatchObject({ credits: 0, balance_minor: 0 });
    const other = await context.newPage(); await register(other);
    const replacement = await facts(other);
    expect(replacement).toMatchObject({ persons: registered.persons, students: registered.students, credits: 1, balance_minor: 10000 });
    expect(replacement.enrollment_id).not.toBe(registered.enrollment_id);
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(page.getByRole('table', { name: 'Your course registrations', exact: true })).toContainText('Registered');
    const affected = page.getByRole('button', { name: 'View dropped or withdrawn enrollment status', exact: true });
    await expect(affected).toBeVisible();
    const path = `/portal/api/students/${original.student_id}/enrollment-outcomes/${registered.enrollment_id}/`;
    const outcome = page.waitForResponse(response => new URL(response.url()).pathname === path);
    await affected.press('Enter');
    expect(await (await outcome).json()).toMatchObject({ enrollment_id: registered.enrollment_id, status: 'dropped' });
    await expect(page.getByRole('dialog')).toContainText('Course dropped');
    await page.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(affected).toBeFocused();
    expect(await facts(page)).toEqual(replacement);
    const saved = await page.request.get(`/portal/api/drop-receipts/${original.operation_id}/`);
    expect(saved.status()).toBe(200); expect(await saved.json()).toEqual(accepted);
    expect((await post(page, '/portal/api/drop/', original)).status()).toBe(200); expect(await facts(page)).toEqual(replacement);
    await other.close();
});

test('individual-change recovery reopens an original drop after tab loss and later re-registration', async ({ page, context }) => {
    await start(page);
    await register(page);
    const registered = await facts(page);
    const reviewed = page.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/drop-review/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const review = await (await reviewed).json();
    const referencePanel = page.getByRole('region', { name: 'Drop or withdrawal reference' });
    await expect(referencePanel).toContainText('A reference by itself does not mean the decision was saved.');
    const reference = await referencePanel.locator('code').textContent();
    expect(reference).toBe(review.operation_id);
    const receiptPath = `/portal/api/drop-receipts/${reference}/`;
    const headers = { Accept: 'application/json' };
    expect((await page.request.get(receiptPath, { headers })).status()).toBe(404);
    let accepted, writes = 0;
    await page.route('**/portal/api/drop/', async route => {
        writes++;
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(command.operation_id).toBe(reference);
        const reply = await route.fetch();
        expect(reply.status()).toBe(200);
        accepted = await reply.json();
        await route.abort('failed');
    });
    await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Refresh review', exact: true })).toBeDisabled();
    expect(await facts(page)).toMatchObject({ credits: 0, balance_minor: 0 });
    await page.close();
    const other = await context.newPage();
    await register(other);
    const replacement = await facts(other);
    expect(replacement).toMatchObject({ persons: registered.persons, students: registered.students, credits: 1, balance_minor: 10000 });
    expect(replacement.enrollment_id).not.toBe(registered.enrollment_id);
    const foreign = await other.request.get(receiptPath, { headers: { ...headers, 'X-Fictional-Outsider': '1' } });
    expect(foreign.status()).toBe(403);
    await other.getByText('Find your saved course drop or withdrawal', { exact: true }).press('Enter');
    const referenceField = other.getByLabel('Drop or withdrawal reference', { exact: true });
    await referenceField.fill(reference);
    let reads = 0;
    await other.route('**' + receiptPath, route => ++reads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable drop receipt.' } }) : route.continue());
    const check = other.getByRole('button', { name: 'Check saved drop or withdrawal', exact: true });
    await check.press('Enter');
    await expect(other.getByRole('alert').filter({ hasText: 'The saved drop or withdrawal could not be read.' })).toBeFocused();
    await expect(referenceField).toHaveValue(reference);
    const savedRead = other.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const saved = await savedRead;
    expect(saved.request().method()).toBe('GET');
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(await saved.json()).toEqual(accepted);
    const confirmation = other.locator('[data-enrollment-receipt]').filter({ hasText: reference });
    await expect(confirmation.getByRole('status')).toBeFocused();
    await expect(confirmation).toContainText('The original course charge was reversed.');
    await expect(confirmation).toContainText('This decision did not issue a cash refund.');
    const affected = confirmation.getByRole('button', { name: 'View dropped or withdrawn enrollment status', exact: true });
    const path = `/portal/api/students/${review.student_id}/enrollment-outcomes/${registered.enrollment_id}/`;
    const outcome = other.waitForResponse(response => new URL(response.url()).pathname === path);
    await affected.press('Enter');
    expect(await (await outcome).json()).toMatchObject({ enrollment_id: registered.enrollment_id, status: 'dropped' });
    await expect(other.getByRole('dialog')).toContainText('Course dropped');
    await other.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(affected).toBeFocused();
    expect(await facts(other)).toEqual(replacement);
    expect(writes).toBe(1);
    expect(reads).toBe(2);
    expect(await other.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
    await other.close();
});

test('individual-change recovery preserves a later real drop when retrying an uncertain section replacement', async ({ page, context }) => {
    const ids = await start(page, '?registration_change=1');
    await page.goto('/portal/student/registration/');
    // The additional reference offering is deliberately selected only after registering the original.
    const originalReview = await post(page, '/portal/api/registration/review/', { student_id: ids.student, section_id: ids.section });
    expect(originalReview.status()).toBe(200);
    const reviewed = await originalReview.json();
    const registered = await post(page, '/portal/api/register/', { student_id: ids.student, section_id: ids.section,
        operation_id: reviewed.operation_id, revision: reviewed.revision, review_token: reviewed.review_token });
    expect(registered.status()).toBe(200);
    await page.reload(); const before = await facts(page);
    let original = null, accepted = null, lost = false;
    await page.route('**/portal/api/section-changes/choices/', async route => {
        if (!original && !lost) { lost = true; return route.fulfill({ status: 409, json: { error: 'Fictional temporary search failure.' } }); }
        return route.continue();
    });
    await page.getByRole('button', { name: 'Change section', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Replacement sections could not be read.' })).toBeVisible();
    const choicesReply = page.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/section-changes/choices/');
    await page.getByRole('button', { name: 'Retry replacement sections', exact: true }).click();
    const choices = await choicesReply;
    expect({ status: choices.status(), data: await choices.json() }).toMatchObject({ status: 200,
        data: { items: expect.arrayContaining([expect.objectContaining({ id: ids.replacement_section })]) } });
    await page.getByRole('button', { name: `Review ${ids.replacement_section_code}`, exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('$150.00');
    lost = false;
    let confirmations = 0;
    await page.route('**/portal/api/section-changes/commit/', async route => {
        confirmations++;
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true; original = command; const reply = await route.fetch(); expect(reply.status()).toBe(200); accepted = await reply.json();
            return route.abort('failed');
        }
        expect(command).toEqual(original); return route.continue();
    });
    await page.getByRole('button', { name: 'Confirm section change', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Choose another section', exact: true })).toBeDisabled();
    const changed = await facts(page);
    expect(changed).toMatchObject({ persons: before.persons, students: before.students, credits: 1, balance_minor: 15000 });
    const other = await context.newPage(); await other.goto('/portal/student/registration/');
    const review = await post(other, '/portal/api/drop-review/', {
        student_id: ids.student, section_id: ids.replacement_section, enrollment_id: accepted.enrollment_id,
    });
    expect(review.status()).toBe(200);
    const drop = await review.json();
    const dropped = await post(other, '/portal/api/drop/', Object.fromEntries(
        ['student_id', 'section_id', 'enrollment_id', 'version', 'operation_id', 'revision', 'effective_on'].map(key => [key, drop[key]])
    ));
    expect(dropped.status()).toBe(200);
    const later = await facts(other); expect(later).toMatchObject({ credits: 0, balance_minor: 0 });
    const checkSaved = page.getByRole('dialog').getByRole('button', { name: 'Check saved section change', exact: true });
    const lookup = `/portal/api/students/${ids.student}/section-change-receipts/${accepted.change_id}/`;
    await page.route('**' + lookup, route => route.fulfill({ status: 404, json: { error: 'Fictional delayed receipt.' } }), { times: 1 });
    await checkSaved.press('Enter');
    await expect(page.getByRole('dialog').getByRole('alert').filter({ hasText: 'The saved section change could not be verified yet.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Choose another section', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    expect(confirmations).toBe(1);
    const receiptReply = page.waitForResponse(response => new URL(response.url()).pathname === lookup);
    await checkSaved.press('Enter');
    const saved = await receiptReply;
    expect(saved.request().method()).toBe('GET');
    expect(saved.status()).toBe(200);
    expect(await saved.json()).toEqual(accepted);
    await expect(page.getByRole('dialog')).toBeHidden();
    await expect(page.getByRole('button', { name: 'Drop / withdraw', exact: true })).toHaveCount(0);
    const confirmation = page.getByRole('region', { name: 'Charge outcome at the original section change' });
    expect(accepted.registered_credits).toEqual({ from_milli: 3000, to_milli: 3000 });
    await expect(page.locator('[data-enrollment-receipt]')).toContainText(
        'Original registration carried 3 academic credits. Replacement carried 3.');
    await expect(confirmation).toContainText('Original course-charge credit: $100.00');
    await expect(confirmation).toContainText('Replacement charges: $150.00');
    await expect(confirmation).toContainText('Account change: $50.00');
    await expect(confirmation).toContainText('This section change did not issue a cash refund.');
    const originalStatus = page.getByRole('button', { name: 'View original enrollment status', exact: true });
    const originalPath = `/portal/api/students/${ids.student}/enrollment-outcomes/${before.enrollment_id}/`;
    expect(accepted.removed_enrollment_id).toBe(before.enrollment_id);
    let originalReads = 0;
    await page.route('**' + originalPath, route => ++originalReads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable enrollment status.' } })
        : route.continue());
    await originalStatus.press('Enter');
    const statusDialog = page.getByRole('dialog');
    await expect(statusDialog.getByRole('alert')).toBeFocused();
    const originalOutcome = page.waitForResponse(response => new URL(response.url()).pathname === originalPath);
    await statusDialog.getByRole('button', { name: 'Refresh enrollment status', exact: true }).press('Enter');
    expect(await (await originalOutcome).json()).toMatchObject({ enrollment_id: before.enrollment_id, status: 'dropped' });
    await expect(statusDialog).toContainText('Course dropped');
    await statusDialog.getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await expect(originalStatus).toBeFocused();
    expect(originalReads).toBe(2);
    const replacementStatus = page.getByRole('button', { name: 'View replacement enrollment status', exact: true });
    await expect(replacementStatus).toBeVisible();
    const outcomePath = `/portal/api/students/${ids.student}/enrollment-outcomes/${accepted.enrollment_id}/`;
    const outcome = page.waitForResponse(response => new URL(response.url()).pathname === outcomePath);
    await replacementStatus.press('Enter');
    expect(await (await outcome).json()).toMatchObject({
        enrollment_id: accepted.enrollment_id, section_code: ids.replacement_section_code, status: 'dropped',
    });
    await expect(page.getByRole('dialog')).toContainText('Course dropped');
    await page.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(replacementStatus).toBeFocused();
    await expect(confirmation).toContainText('Account change: $50.00');
    expect(confirmations).toBe(1);
    await page.setViewportSize({ width: 320, height: 800 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    const receiptPanel = page.locator('[data-enrollment-receipt]');
    expect(await receiptPanel.evaluate(panel => panel.scrollWidth <= panel.clientWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('[data-enrollment-receipt]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await facts(page)).toEqual(later);
    const retried = await post(page, '/portal/api/section-changes/commit/', original);
    expect(retried.status()).toBe(200); expect(await retried.json()).toEqual(accepted); expect(await facts(page)).toEqual(later);
    await page.reload();
    await expect(page.locator('[data-enrollment-receipt]')).toHaveCount(0);
    const foreign = await page.request.get(lookup, { headers: { 'X-Fictional-Outsider': '1', Accept: 'application/json' } });
    expect(foreign.status()).toBe(403);
    const unknown = await page.request.get(lookup.replace(accepted.change_id, ids.section), { headers: { Accept: 'application/json' } });
    expect(unknown.status()).toBe(404);
    await page.getByText('Find your saved section change', { exact: true }).press('Enter');
    const input = page.getByLabel('Section change reference', { exact: true });
    await input.fill(accepted.change_id);
    let receiptReads = 0;
    await page.route('**' + lookup, route => ++receiptReads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable confirmation.' } }) : route.continue());
    const check = page.getByRole('button', { name: 'Check saved section change', exact: true });
    await check.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'The saved section change could not be read.' })).toBeFocused();
    await expect(input).toHaveValue(accepted.change_id);
    const savedRead = page.waitForResponse(response => new URL(response.url()).pathname === lookup);
    await check.press('Enter');
    const savedResponse = await savedRead;
    expect(savedResponse.status()).toBe(200);
    expect(savedResponse.headers()['cache-control']).toContain('no-store');
    expect(savedResponse.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await savedResponse.json()).toEqual(accepted);
    await expect(page.locator('[data-enrollment-receipt] [role="status"]')).toBeFocused();
    await expect(confirmation).toContainText('Account change: $50.00');
    await expect(page.locator('[data-enrollment-receipt]')).toContainText(accepted.change_id);
    await replacementStatus.press('Enter');
    await expect(page.getByRole('dialog')).toContainText('Course dropped');
    await page.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await expect(replacementStatus).toBeFocused();
    expect(receiptReads).toBe(2);
    expect(confirmations).toBe(1);
    expect(await facts(page)).toEqual(later);
    await other.close();
});

test('a paid early drop leaves account credit until a separately authorized recorded refund', async ({ page }) => {
    await start(page);
    await register(page);
    const initial = await facts(page);
    const accountPath = `/sis/accounts/${initial.account_id}`;
    const staff = { 'X-Fictional-Staff': '1' };
    const account = async () => {
        const response = await page.request.get(`${accountPath}/`, { headers: { Accept: 'application/json', ...staff } });
        expect(response.status()).toBe(200);
        return response.json();
    };
    const payment = await post(page, `${accountPath}/entries/review/`, {
        type: 'payment', amount_minor: 10000, currency: 'USD', position: (await account()).position,
        reason: 'Fictional payment already received.', payment_method: 'cash', payment_reference: 'FICT-BROWSER-PAYMENT',
    }, staff);
    expect(payment.status()).toBe(200);
    const paid = await post(page, `${accountPath}/entries/commit/`, { review_token: (await payment.json()).review_token }, staff);
    expect(paid.status()).toBe(200);
    const paymentId = (await paid.json()).operation_id;
    expect((await facts(page)).balance_minor).toBe(0);
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(dialog).toBeHidden();
    expect(await facts(page)).toMatchObject({ credits: 0, balance_minor: -10000 });
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('cash refund');
    const refundPath = `${accountPath}/entries/${paymentId}/refund`;
    const refundInput = {
        amount_minor: 2500, currency: 'USD', position: (await account()).position,
        reason: 'Fictional completed partial refund.', payment_method: 'check', payment_reference: 'FICT-BROWSER-REFUND',
    };
    expect((await post(page, `${refundPath}/review/`, refundInput)).status()).toBe(403);
    const refund = await post(page, `${refundPath}/review/`, refundInput, staff);
    expect(refund.status()).toBe(200);
    const original = { review_token: (await refund.json()).review_token };
    const refunded = await post(page, `${refundPath}/commit/`, original, staff);
    expect(refunded.status()).toBe(200);
    const refundId = (await refunded.json()).operation_id;
    expect((await facts(page)).balance_minor).toBe(-7500);
    const historyPath = `${accountPath}/entries/${paymentId}/history/`;
    expect((await post(page, historyPath, { after: 0 })).status()).toBe(403);
    const historyResponse = await post(page, historyPath, { after: 0 }, staff);
    expect(historyResponse.status()).toBe(200);
    expect(historyResponse.headers()['cache-control']).toContain('no-store');
    const captured = await historyResponse.json();
    expect(captured).toMatchObject({ account_id: initial.account_id, operation_id: paymentId, after: 0 });
    expect(captured.items.map(item => item.operation_id)).toEqual([refundId, paymentId]);
    await register(page);
    expect((await facts(page)).balance_minor).toBe(2500);
    const beforeRetry = await facts(page);
    expect((await post(page, `${refundPath}/commit/`, original, staff)).status()).toBe(200);
    const reread = await post(page, historyPath, { after: 0, through_position: captured.through_position }, staff);
    expect(reread.status()).toBe(200);
    expect(await reread.json()).toEqual(captured);
    expect(await facts(page)).toEqual(beforeRetry);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$25.00');
});

test('the same applicant completes published requirements, graduates and receives a retained official transcript', async ({ page }) => {
    test.setTimeout(180000);
    const pageErrors = [], serverErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    page.on('response', response => {
        const path = new URL(response.url()).pathname;
        if (response.status() >= 500 && /^\/(?:portal|sis)\//.test(path)) serverErrors.push(path);
    });
    const ids = await start(page, '?applicant=1&academic=1');
    const me = await admit(page, ids);
    const student = me.students[0].id;
    const staff = { 'X-Fictional-Staff': '1' };
    const read = async (path, headers = staff) => {
        const response = await page.request.get(path, { headers: { Accept: 'application/json', ...headers } });
        expect(response.status(), path).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        return response.json();
    };
    const command = async (path, body, status = 200, headers = staff) => {
        const response = await post(page, path, body, headers);
        expect(response.status(), path).toBe(status);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        return response.json();
    };
    const pursuit = (await command(`/sis/students/${student}/programs/`, {})).items[0].id;
    const base = `/sis/students/${student}/programs/${pursuit}`;
    const requirement = await command(`${base}/degree-requirements/review/`, {
        template_id: ids.degree, requirements_version_id: ids.requirements_version,
        pursuit_started_on: '2027-08-10', reason: 'Fictional assigned published requirements.',
    });
    await command(`${base}/degree-requirements/assign/`, { review_token: requirement.review_token });
    await register(page);
    const registered = await facts(page);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await expect(page.locator('main')).toContainText('Fictional introductory requirement');
    await page.request.post('/fixture/advance/');
    const gradeBase = `/sis/sections/${ids.section}`;
    const choices = await command(`${gradeBase}/students/${student}/grade-choices/`, { enrollment_id: registered.enrollment_id });
    const grade = await command(`${gradeBase}/final-grades/review/`, {
        student_id: student, enrollment_id: registered.enrollment_id, grade_id: choices.items.find(item => item.code === 'A').id,
        version: 0, initial_only: true, reason: 'Fictional reviewed final grade.',
    });
    await command(`${gradeBase}/final-grades/commit/`, { student_id: student, review_token: grade.review_token });
    const completion = await command(`${gradeBase}/students/${student}/completion-date/review/`, {
        enrollment_id: registered.enrollment_id, completed_on: '2027-12-15', version: 1,
        reason: 'Fictional verified actual completion.',
    });
    await command(`${gradeBase}/students/${student}/completion-date/commit/`, { review_token: completion.review_token });
    await page.reload();
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await expect(page.locator('main')).toContainText('Recorded grade: A · 4 grade points');
    const proposal = { title: 'Fictional introductory certificate', awarded_on: '2027-12-20', term_id: ids.term, honors: '' };
    const records = base + '/degree-requirements/records/';
    const progress = await command(records + 'review/', { reason: 'Fictional verified final degree progress.' });
    const recorded = await command(records + 'confirm/', progress);
    const eligibility = await command(`${base}/graduation/review/`, {
        action: 'eligibility', request: { proposal, attested: true, history_acknowledged: true, progress_reference: progress.operation_id },
        reason: 'Fictional reviewed completion evidence.',
    });
    expect(eligibility.summary.eligible).toBe(true);
    expect(eligibility.request.progress_reference).toBe(progress.operation_id);
    await command(`${base}/graduation/confirm/`, eligibility);
    const conferral = await command(`${base}/graduation/review/`, {
        action: 'confer', request: [], reason: 'Fictional authorized conferral.',
    });
    const evaluationReceipt = base + '/graduation/evaluation-receipts/' + eligibility.operation_id + '/';
    expect(await read(evaluationReceipt)).toMatchObject({
        progress_reference: progress.operation_id, evaluation_reference: eligibility.operation_id, eligible: true,
    });
    await command(`${base}/graduation/confirm/`, conferral);
    const graduated = await facts(page);
    await command(`${base}/graduation/confirm/`, conferral);
    expect(await facts(page)).toEqual(graduated);
    expect((await command(`/sis/students/${student}/programs/`, {})).items[0].status).toBe('closed');
    await page.reload();
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await expect(page.locator('main')).toContainText(proposal.title);
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    const feeList = await command('/portal/api/service-fees/page/', { purpose: 'transcript', person_id: me.person.id }, 200, {});
    const fee = feeList.items.find(item => item.purpose === 'transcript');
    expect(fee).toBeTruthy();
    expect((await read('/portal/api/transcript-context/', {})).transcript_requests).toHaveLength(0);
    const payment = await command(`/sis/service-fees/${fee.fee_id}/review/`, {
        action: 'payment', details: { minor: 2500, method: 'cash', reference: 'FICT-BROWSER-TRANSCRIPT' },
        reason: 'Fictional transcript fee payment already received.',
    });
    await command(`/sis/service-fees/${fee.fee_id}/confirm/`, payment);
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).first().click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const request = (await read('/portal/api/transcript-context/', {})).transcript_requests[0].id;
    const transcriptBase = `/sis/transcript-requests/${request}`;
    const review = await command(`${transcriptBase}/review/`, {});
    const prepared = await command(`${transcriptBase}/prepare/`, { ...review, release_reviewed: true }, 201);
    const document = review.operation_id;
    const documentBase = `${transcriptBase}/documents/${document}`;
    const original = await page.request.get(`${documentBase}/view/`, { headers: staff });
    expect(original.status()).toBe(200);
    const originalHtml = await original.text();
    expect(originalHtml).toContain(proposal.title);
    expect(originalHtml).toContain('4.000');
    const pdf = await post(page, `${documentBase}/pdf/`, {}, staff);
    expect(pdf.status()).toBe(200);
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
    const deliveryInput = { version: 1, delivered_at: '2027-12-20T17:59:00Z', evidence: 'Fictional verified pickup.' };
    const delivery = await command(`${documentBase}/delivery-review/`, deliveryInput);
    await command(`${documentBase}/deliver/`, { ...deliveryInput, ...delivery });
    const fulfilled = await facts(page);
    await command(`${transcriptBase}/prepare/`, { ...review, release_reviewed: true }, 201);
    await command(`${documentBase}/deliver/`, { ...deliveryInput, ...delivery });
    expect(await facts(page)).toEqual(fulfilled);
    await page.reload();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('fulfilled');
    expect(await facts(page)).toMatchObject({ persons: 1, students: 1, credits: 1, balance_minor: 10000 });

    // A second request pays its own fee and retains a delivery review before the academic correction.
    const secondFee = await command('/portal/api/service-fees/prepare/', {
        purpose: 'transcript', student_id: student,
    }, 200, {});
    expect(secondFee.fee_id).not.toBe(fee.fee_id);
    const secondPayment = await command(`/sis/service-fees/${secondFee.fee_id}/review/`, {
        action: 'payment', details: { minor: 2500, method: 'cash', reference: 'FICT-BROWSER-SECOND-TRANSCRIPT' },
        reason: 'Fictional second transcript fee payment already received.',
    });
    await command(`/sis/service-fees/${secondFee.fee_id}/confirm/`, secondPayment);
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect.poll(async () => (await read('/portal/api/transcript-context/', {})).transcript_requests.length).toBe(2);
    const secondRequest = (await read('/portal/api/transcript-context/', {})).transcript_requests.find(item => item.id !== request).id;
    const secondBase = `/sis/transcript-requests/${secondRequest}`;
    const secondReview = await command(`${secondBase}/review/`, {});
    await command(`${secondBase}/prepare/`, { ...secondReview, release_reviewed: true }, 201);
    const secondDocument = `${secondBase}/documents/${secondReview.operation_id}`;
    const pendingDelivery = await command(`${secondDocument}/delivery-review/`, deliveryInput);
    const correction = await command(`${gradeBase}/final-grades/review/`, {
        student_id: student, enrollment_id: registered.enrollment_id, grade_id: choices.items.find(item => item.code === 'B').id,
        version: 2, reason: 'Fictional attributed correction after conferral.', effective_on: '2027-12-20',
    });
    await command(`${gradeBase}/final-grades/commit/`, { student_id: student, review_token: correction.review_token });
    const corrected = await facts(page);
    await command(`${secondDocument}/deliver/`, { ...deliveryInput, ...pendingDelivery }, 409);
    expect(await facts(page)).toEqual(corrected);
    const secondCurrent = await read(`${secondBase}/fulfillment/`);
    expect(secondCurrent.status).toBe('ready');

    // Issued originals and original accepted confirmations remain exact after the newer academic fact.
    expect(await (await page.request.get(`${documentBase}/view/`, { headers: staff })).text()).toBe(originalHtml);
    expect(await (await post(page, `${documentBase}/pdf/`, {}, staff)).body()).toEqual(await pdf.body());
    expect(await command(`${transcriptBase}/prepare/`, { ...review, release_reviewed: true }, 201)).toEqual(prepared);
    await command(`${documentBase}/deliver/`, { ...deliveryInput, ...delivery });
    await command(`${base}/graduation/confirm/`, conferral);
    expect(await facts(page)).toEqual(corrected);
    expect((await read(evaluationReceipt)).progress_reference).toBe(progress.operation_id);
    expect(await command(records + 'confirm/', progress)).toEqual(recorded);
    expect(await facts(page)).toEqual(corrected);
    const refreshedReview = await command(`${secondBase}/review/`, {});
    await command(`${secondBase}/prepare/`, { ...refreshedReview, release_reviewed: true }, 201);
    const refreshedDocument = `${secondBase}/documents/${refreshedReview.operation_id}`;
    const refreshedHtml = await page.request.get(`${refreshedDocument}/view/`, { headers: staff });
    expect(refreshedHtml.status()).toBe(200);
    expect(await refreshedHtml.text()).toContain('3.000');
    const refreshedDeliveryInput = { ...deliveryInput, version: 2 };
    const refreshedDelivery = await command(`${refreshedDocument}/delivery-review/`, refreshedDeliveryInput);
    await command(`${refreshedDocument}/deliver/`, { ...refreshedDeliveryInput, ...refreshedDelivery });
    expect((await read(`${secondBase}/fulfillment/`)).status).toBe('fulfilled');
    expect((await read(`${secondDocument}/`)).academic_changed).toBe(true);
    const evaluation = await command(`/portal/api/students/${student}/programs/${pursuit}/graduation/evaluation/`, {
        version: 1,
    }, 200, {});
    expect(JSON.stringify(evaluation)).not.toContain(progress.operation_id);
    expect(originalHtml).not.toContain(progress.operation_id);
    expect(evaluation.summary.components[0].gpa.cumulative.milli).toBe(4000);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await expect(page.locator('main')).toContainText('Recorded grade: B · 3 grade points');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Retained academic evaluation', exact: true })).toContainText('Fictional introductory requirement');
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('.campus-student-main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('.campus-student-main').evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true);
    const denied = await page.request.get(`${documentBase}/view/`, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(403);
    expect(await denied.text()).not.toContain(proposal.title);
    expect(prepared).toBeTruthy();
    expect(pageErrors).toEqual([]);
    expect(serverErrors).toEqual([]);
    expect(await page.evaluate(() => ({ local: localStorage.length, session: sessionStorage.length }))).toEqual({ local: 0, session: 0 });
});

test('discovery recovery retains the secondary-pursuit draft through read failures and an original schedule retry after later drop', async ({ page }) => {
    test.setTimeout(180000); const ids = await start(page, '?progress_registration=1'), before = await facts(page);
    const failed = new Set(); const failures = ['/portal/api/registration-context/', '/portal/api/courses/'];
    for (const path of failures) await page.route('**' + path + '**', route => {
        if (!failed.has(path)) { failed.add(path); return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current source.' } }); }
        return route.continue();
    });
    const programs = `/portal/api/students/${ids.student}/degree-programs/`;
    await page.route('**' + programs, route => {
        if (!failed.has(programs)) { failed.add(programs); return route.fulfill({ status: 409, json: { error: 'Fictional interrupted owned pursuits.' } }); }
        return route.continue();
    });
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Retry registration overview', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Your planned schedule', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Retry course search', exact: true }).click();
    const adds = page.getByRole('button', { name: 'Add to schedule', exact: true }); await expect(adds).toHaveCount(2);
    for (const button of await adds.all()) await button.click();
    const plan = page.getByRole('region', { name: 'Your planned schedule', exact: true }); await expect(plan).toContainText('2 of 10 sections selected');
    await expect(page.getByRole('button', { name: 'Review schedule', exact: true })).toBeDisabled();
    await plan.getByRole('button', { name: 'Retry program choices', exact: true }).click();
    await page.getByLabel('Program pursuit for this schedule', { exact: true }).selectOption(ids.target_pursuit);
    const search = page.getByLabel('Course code or title', { exact: true });
    await search.fill('Fictional unsubmitted search text');
    const inspect = plan.locator(`[data-planned-section="${ids.planning_section}"]`);
    const seen = [];
    await page.route('**/portal/api/courses/**', route => {
        const target = new URL(route.request().url());
        seen.push(target.search);
        if (seen.length === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted section read' } });
        return route.fallback();
    });
    await inspect.press('Enter');
    const catalog = page.getByRole('region', { name: 'Find your next course', exact: true });
    await expect(catalog.getByRole('alert')).toBeFocused();
    await catalog.getByRole('button', { name: 'Retry course search', exact: true }).press('Enter');
    await expect(catalog.locator('article')).toHaveCount(1);
    await expect(catalog.locator('article')).toContainText(ids.course_code + '.EXTRA');
    await expect(catalog.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('.registration-discovery')
        .withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await catalog.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(seen[0]).toBe(seen[1]);
    expect(new URLSearchParams(seen[0]).get('section')).toBe(ids.planning_section);
    await catalog.getByRole('button', { name: 'Back to planned schedule', exact: true }).press('Enter');
    await expect(inspect).toBeFocused();
    await expect(search).toHaveValue('Fictional unsubmitted search text');
    await expect(adds).toHaveCount(2);
    expect(new URLSearchParams(seen.at(-1)).get('q')).toBe('');
    await expect(page.getByLabel('Program pursuit for this schedule', { exact: true })).toHaveValue(ids.target_pursuit);
    expect(await facts(page)).toEqual(before);
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    let original, receipt, calls = 0;
    await page.route('**/portal/api/registration-plan/commit/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++calls === 1) { original = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(data).toEqual(original);
        if (calls === 2) {
            const response = await route.fetch(); expect(response.status()).toBe(200);
            const result = await response.json();
            result.registrations[1].enrollment_id = result.registrations[0].enrollment_id;
            return route.fulfill({ response, json: result });
        }
        return route.continue();
    });
    const confirm = page.getByRole('button', { name: 'Confirm schedule', exact: true }); await confirm.click();
    await expect(page.getByRole('alert').filter({ hasText: 'The schedule confirmation outcome is uncertain.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Refresh schedule review', exact: true })).toBeDisabled();
    const registered = await facts(page); expect(registered).toMatchObject({ persons: before.persons, students: before.students, credits: 2, balance_minor: 20000 });
    expect(original.assignment_id).toBe(ids.target_pursuit);
    const other = await page.context().newPage(); await other.goto('/portal/student/registration/');
    await other.getByRole('button', { name: 'Drop / withdraw', exact: true }).first().click();
    const dropReply = other.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/drop/');
    await other.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    const drop = await (await dropReply).json();
    await expect(other.getByRole('dialog')).toBeHidden();
    await other.close();
    const dropped = await facts(page); expect(dropped).toMatchObject({ credits: 1, balance_minor: 10000 });
    const confirmation = page.locator('[data-enrollment-receipt]');
    await confirm.click();
    await expect(page.getByRole('alert').filter({ hasText: 'The schedule confirmation outcome is uncertain.' })).toBeFocused();
    await expect(confirmation).toHaveCount(0);
    expect(await facts(page)).toEqual(dropped);
    await confirm.click(); await expect(page.getByRole('dialog')).toBeHidden(); expect(calls).toBe(3);
    await expect(confirmation.getByRole('status')).toHaveText('2 course sections registered together.');
    const actions = confirmation.getByRole('button', { name: /^View enrollment status for / });
    await expect(actions).toHaveCount(2);
    for (const [index, enrollment] of receipt.registrations.entries()) {
        const outcomePath = `/portal/api/students/${ids.student}/enrollment-outcomes/${enrollment.enrollment_id}/`;
        const outcome = page.waitForResponse(response => new URL(response.url()).pathname === outcomePath);
        const action = actions.nth(index);
        await action.press('Enter');
        const removed = enrollment.enrollment_id === drop.enrollment_id;
        expect(await (await outcome).json()).toMatchObject({
            enrollment_id: enrollment.enrollment_id, status: removed ? 'dropped' : 'registered',
        });
        const modal = page.getByRole('dialog');
        await expect(modal).toContainText(removed ? 'Course dropped' : 'Course registration accepted');
        await modal.getByRole('button', { name: 'Close details', exact: true }).click();
        await expect(action).toBeFocused();
    }
    const replay = await post(page, '/portal/api/registration-plan/commit/', original); expect(replay.status()).toBe(200);
    expect(await replay.json()).toEqual(receipt); expect(await facts(page)).toEqual(dropped);
    expect(replay.headers()['cache-control']).toContain('no-store'); expect(replay.headers()['phpdebugbar-id']).toBeUndefined();
    await page.reload();
    const lookup = `/portal/api/students/${ids.student}/schedule-receipts/${receipt.plan_id}/`;
    expect((await page.request.get(lookup, { headers: { 'X-Fictional-Outsider': '1', Accept: 'application/json' } })).status()).toBe(404);
    await page.getByText('Find your saved schedule', { exact: true }).press('Enter');
    const reference = page.getByLabel('Schedule reference', { exact: true });
    await reference.fill(receipt.plan_id);
    let reads = 0;
    await page.route('**' + lookup, route => ++reads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional interrupted schedule lookup.' } }) : route.continue());
    const check = page.getByRole('button', { name: 'Check saved schedule', exact: true });
    await check.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'The saved schedule could not be read.' })).toBeFocused();
    await expect(reference).toHaveValue(receipt.plan_id);
    const receiptRead = page.waitForResponse(response => new URL(response.url()).pathname === lookup);
    await check.press('Enter');
    const saved = await receiptRead;
    expect(saved.request().method()).toBe('GET');
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(saved.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await saved.json()).toEqual(receipt);
    await expect(confirmation.getByRole('status')).toBeFocused();
    for (const [index, enrollment] of receipt.registrations.entries()) {
        const action = confirmation.getByRole('button', { name: `View saved enrollment status for section ${index + 1}`, exact: true });
        const outcome = page.waitForResponse(response => new URL(response.url()).pathname
            === `/portal/api/students/${ids.student}/enrollment-outcomes/${enrollment.enrollment_id}/`);
        await action.press('Enter');
        expect(await (await outcome).json()).toMatchObject({ enrollment_id: enrollment.enrollment_id,
            status: enrollment.enrollment_id === drop.enrollment_id ? 'dropped' : 'registered' });
        await page.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).press('Enter');
        await expect(action).toBeFocused();
    }
    expect(reads).toBe(2);
    expect(calls).toBe(3);
    expect(await facts(page)).toEqual(dropped);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('discovery recovery clears a refused owned pursuit while a real accepted course search is held and later resumes only with fresh context', async ({ page }) => {
    test.setTimeout(180000); const ids = await start(page, '?progress_registration=1'); await page.goto('/portal/student/registration/');
    const before = await facts(page), adds = page.getByRole('button', { name: 'Add to schedule', exact: true }); await expect(adds).toHaveCount(2); await adds.first().click();
    await page.getByLabel('Program pursuit for this schedule', { exact: true }).selectOption(ids.target_pursuit);
    let release, accepted; const held = new Promise(resolve => { release = resolve; });
    await page.route('**/portal/api/courses/**', async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json(); await held; return route.fulfill({ response });
    });
    await page.getByLabel('Course code or title', { exact: true }).fill(ids.course_code + '.EXTRA'); await page.getByRole('button', { name: 'Find sections', exact: true }).click();
    await expect.poll(() => accepted?.items?.length).toBe(1);
    const programs = `/portal/api/students/${ids.student}/degree-programs/`;
    await page.route('**' + programs, async route => {
        const response = await route.fetch({ headers: { ...route.request().headers(), 'X-Fictional-Outsider': '1' } }); expect(response.status()).toBe(404);
        expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return route.fulfill({ response });
    });
    await page.getByRole('region', { name: 'Your planned schedule', exact: true }).getByLabel('Student record', { exact: true }).selectOption(ids.student);
    await expect(page.getByRole('alert')).toContainText('Private registration details and your schedule draft have been cleared'); release(); await page.waitForTimeout(100);
    await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(0); await expect(page.getByLabel('Program pursuit for this schedule', { exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(before); await page.unroute('**/portal/api/courses/**'); await page.unroute('**' + programs);
    await page.reload(); await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(2);
    await page.getByRole('button', { name: 'Review & register', exact: true }).first().click();
    await page.getByLabel('Program pursuit for this registration', { exact: true }).selectOption(ids.target_pursuit);
    await page.getByRole('button', { name: 'Confirm registration', exact: true }).click(); await expect(page.getByRole('dialog')).toBeHidden();
    const registered = await facts(page); expect(registered).toMatchObject({ persons: before.persons, students: before.students, credits: 1, balance_minor: 10000 });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

async function registerDropPair(page, staffPlan = false) {
    const ids = await start(page, '?progress_registration=1' + (staffPlan ? '&staff_drop_plan=1' : ''));
    await page.goto('/portal/student/registration/');
    const adds = page.getByRole('button', { name: 'Add to schedule', exact: true }); await expect(adds).toHaveCount(2);
    for (const control of await adds.all()) await control.click();
    await page.getByLabel('Program pursuit for this schedule', { exact: true }).selectOption(ids.target_pursuit);
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm schedule', exact: true }).click(); await expect(page.getByRole('dialog')).toBeHidden();
    const registered = await facts(page); expect(registered).toMatchObject({ credits: 2, balance_minor: 20000 }); return { ids, registered };
}

async function reopenRegistrationBatch(office, reference) {
    await office.goto('/admin/');
    await office.locator('.workspace-nav-link[data-workspace="registration"]').click();
    const button = name => office.getByRole('button', { name, exact: true });
    await button('Register a group').click();
    await button('Find a completed batch').click();
    await office.getByLabel('Batch reference', { exact: true }).fill(reference);
    await button('Check completed batch').press('Enter');
}

test('registrar grouped drop recovers each original charge outcome without another submission', async ({ page, context }) => {
    const { ids, registered } = await registerDropPair(page, true);
    const office = await context.newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    await office.goto('/admin/');
    await office.locator('.workspace-nav-link[data-workspace="students"]').click();
    await office.locator('#directory-search').fill('Browser Student');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await office.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    const group = office.locator('.registration-drops');
    const choices = group.getByRole('checkbox');
    await expect(choices).toHaveCount(2);
    for (const control of await choices.all()) await control.check();
    await group.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    const reference = await group.getByRole('region', { name: 'Grouped drop reference' }).locator('code').textContent();
    const receiptPath = `/sis/students/${ids.student}/drop-plan-receipts/${reference}/`;
    const staffHeaders = { Accept: 'application/json', 'X-Fictional-Staff': '1' };
    expect((await office.request.get(receiptPath, { headers: staffHeaders })).status()).toBe(404);
    let writes = 0, receipt;
    await office.route('**/sis/drop-plans/commit/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        receipt = await response.json();
        return route.abort('failed');
    });
    await group.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    await group.getByRole('button', { name: 'Check saved drops', exact: true }).click();
    const actions = group.getByRole('button', { name: /^View original charge outcome for / });
    await expect(actions).toHaveCount(2);
    const dropped = await facts(page);
    expect(dropped).toMatchObject({ persons: registered.persons, credits: 0, balance_minor: 0 });
    for (const [index, child] of receipt.drops.entries()) {
        const path = `/sis/course-drops/${child.operation_id}/`;
        let reads = 0;
        await office.route('**' + path, route => ++reads === 1 && index === 0
            ? route.fulfill({ status: 409, json: { error: 'Fictional interrupted child read' } }) : route.continue());
        await actions.nth(index).press('Enter');
        if (index === 0) {
            await expect(group.getByRole('alert')).toBeFocused();
            await group.getByRole('button', { name: 'Retry selected drop confirmation', exact: true }).press('Enter');
        }
        await expect(group).toContainText('The original course charge was reversed.');
        await expect(group).toContainText('This decision did not issue a cash refund.');
        expect(reads).toBe(index === 0 ? 2 : 1);
        const childResponse = await office.request.get(path, { headers: { 'X-Fictional-Staff': '1' } });
        expect(childResponse.status()).toBe(200);
        const acceptedChild = await childResponse.json();
        const historyPath = `/sis/students/${ids.student}/registration-history/`;
        if (index === 0) await office.route('**' + historyPath, route => route.fulfill({
            status: 409, json: { error: 'Fictional interrupted history read' },
        }), { times: 1 });
        const historyRead = office.waitForRequest(req => new URL(req.url()).pathname === historyPath);
        await group.getByRole('button', { name: 'View this enrollment in registration history', exact: true }).press('Enter');
        const query = await historyRead;
        expect(JSON.parse(new URLSearchParams(query.postData()).get('_workspace_json')))
            .toEqual({ enrollment_id: acceptedChild.enrollment_id });
        if (index === 0) {
            await expect(group.getByRole('alert')).toBeFocused();
            const retryHistory = office.waitForRequest(req => new URL(req.url()).pathname === historyPath);
            await group.getByRole('button', { name: 'Retry registration history page', exact: true }).press('Enter');
            expect((await retryHistory).postData()).toBe(query.postData());
        }
        await expect(group.locator(`[data-enrollment-history="${acceptedChild.enrollment_id}"]`)).toBeFocused();
        await expect(group.locator('[data-enrollment-history]')).toHaveCount(1);
        await expect(group.getByRole('button', { name: 'Find enrollment in history', exact: true })).toHaveCount(0);
        await office.getByRole('button', { name: 'Back to grouped drop confirmation', exact: true }).press('Enter');
        await expect(actions.nth(index)).toBeFocused();
        expect((await page.request.get(path)).status()).toBe(403);
    }
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(dropped);
    expect(receipt.drop_plan_id).toBe(reference);
    expect((await page.request.get(receiptPath, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    const wrongStudent = await office.request.get(receiptPath.replace(ids.student, receipt.drops[0].section_id), { headers: staffHeaders });
    const unknown = await office.request.get(receiptPath.replace(reference, ids.student), { headers: staffHeaders });
    expect(wrongStudent.status()).toBe(404);
    expect(unknown.status()).toBe(404);
    expect(await wrongStudent.json()).toEqual(await unknown.json());
    await office.reload();
    await office.locator('.workspace-nav-link[data-workspace="students"]').click();
    await office.locator('#directory-search').fill('Browser Student');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await office.getByRole('button', { name: 'Find saved grouped drop', exact: true }).click();
    const field = group.getByLabel('Grouped drop reference', { exact: true });
    await field.fill(reference);
    let groupReads = 0;
    await office.route('**' + receiptPath, route => ++groupReads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable grouped receipt.' } }) : route.continue());
    const check = group.getByRole('button', { name: 'Check saved drops', exact: true });
    await check.press('Enter');
    await expect(group.getByRole('alert')).toBeFocused();
    await expect(field).toHaveValue(reference);
    const savedRead = office.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const saved = await savedRead;
    expect(saved.request().method()).toBe('GET');
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(saved.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await saved.json()).toEqual(receipt);
    for (const [index, child] of receipt.drops.entries()) {
        const original = await office.request.get(`/sis/course-drops/${child.operation_id}/`, { headers: staffHeaders });
        const { enrollment_id } = await original.json();
        const selected = group.getByRole('button', { name: `View original charge outcome for section ${index + 1}`, exact: true });
        await selected.press('Enter');
        await expect(group).toContainText('The original course charge was reversed.');
        await group.getByRole('button', { name: 'View this enrollment in registration history', exact: true }).press('Enter');
        await expect(group.locator(`[data-enrollment-history="${enrollment_id}"]`)).toBeFocused();
        await expect(group.locator('[data-enrollment-history]')).toHaveCount(1);
        await group.getByRole('button', { name: 'Back to grouped drop confirmation', exact: true }).press('Enter');
        await expect(selected).toBeFocused();
    }
    await reopenRegistrationBatch(office, reference);
    await group.getByRole('button', { name: 'View original charge outcome for section 1' }).press('Enter');
    await expect(group).toContainText('The original course charge was reversed.');
    await office.locator('#record-drawer').getByRole('button', { name: 'Back to grouped drop confirmation', exact: true }).press('Enter');
    await office.locator('#record-drawer').getByRole('button', { name: 'Back to registration', exact: true }).press('Enter');
    await expect(office.getByRole('combobox', { name: /^Course section/ })).toBeVisible();
    expect(groupReads).toBe(2);
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(dropped);
    await office.close();
});
async function reviewDropPair(page) {
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    const choices = page.locator('.registration-drops').getByRole('checkbox'); await expect(choices).toHaveCount(2);
    for (const control of await choices.all()) await control.check();
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toBeEnabled();
}

test('drop-plan recovery keeps its original uncertain receipt after a genuine replacement registration without dropping it', async ({ page }) => {
    test.setTimeout(180000); const { ids, registered } = await registerDropPair(page); let choicesFailed = false;
    await page.route('**/portal/api/drop-plan/choices/', route => {
        if (!choicesFailed) { choicesFailed = true; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted owned course choices.' } }); }
        return route.continue();
    });
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await page.getByRole('button', { name: 'Retry course choices', exact: true }).click();
    const choices = page.locator('.registration-drops').getByRole('checkbox'); await expect(choices).toHaveCount(2);
    for (const control of await choices.all()) await control.check();
    expect(await facts(page)).toEqual(registered); await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    let original, receipt, commits = 0;
    await page.route('**/portal/api/drop-plan/commit/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++commits === 1) { original = command; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(command).toEqual(original); return route.continue();
    });
    const reference = await page.getByRole('region', { name: 'Grouped drop reference' }).locator('code').textContent();
    const groupReceiptPath = `/portal/api/drop-plan/receipts/${reference}/`;
    expect((await page.request.get(groupReceiptPath, { headers: { Accept: 'application/json' } })).status()).toBe(404);
    await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Change selection', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(page.getByRole('dialog')).toBeVisible();
    const dropped = await facts(page); expect(dropped).toMatchObject({ persons: registered.persons, students: registered.students, credits: 0, balance_minor: 0 });
    const replacement = await page.context().newPage(); await replacement.goto('/portal/student/registration/');
    await replacement.getByRole('button', { name: 'Review & register', exact: true }).first().click();
    await replacement.getByLabel('Program pursuit for this registration', { exact: true }).selectOption(ids.target_pursuit);
    await replacement.getByRole('button', { name: 'Confirm registration', exact: true }).click(); await expect(replacement.getByRole('dialog')).toBeHidden();
    const later = await facts(page); expect(later).toMatchObject({ persons: registered.persons, students: registered.students, credits: 1, balance_minor: 10000 });
    await retry.focus(); await page.keyboard.press('Enter'); await expect(page.locator('.registration-drops')).toContainText('2 removed during drop/add; 0 withdrawn');
    expect(await facts(page)).toEqual(later); expect(commits).toBe(2);
    const group = page.locator('.registration-drops');
    const actions = group.getByRole('button', { name: /^View dropped or withdrawn enrollment status for / });
    await expect(actions).toHaveCount(2);
    expect(new Set(await actions.allTextContents()).size).toBe(2);
    for (const [index, row] of receipt.drops.entries()) {
        const childPath = `/portal/api/drop-receipts/${row.operation_id}/`;
        const childResponse = await page.request.get(childPath);
        expect(childResponse.status()).toBe(200);
        const child = await childResponse.json();
        expect(child).toMatchObject({ operation_id: row.operation_id, section_id: row.section_id, student_id: ids.student });
        expect(child.enrollment_id).not.toBe(later.enrollment_id);
        let childReads = 0;
        await page.route('**' + childPath, route => ++childReads === 1 && index === 0
            ? route.fulfill({ status: 409, json: { error: 'Fictional private child receipt error' } }) : route.continue());
        const status = page.waitForResponse(response => new URL(response.url()).pathname
            === `/portal/api/students/${ids.student}/enrollment-outcomes/${child.enrollment_id}/`);
        await actions.nth(index).press('Enter');
        if (index === 0) {
            await expect(group.getByRole('alert')).toBeFocused();
            await expect(group).not.toContainText('Fictional private child receipt error');
            await group.getByRole('button', { name: 'Retry selected drop confirmation', exact: true }).press('Enter');
        }
        expect(await (await status).json()).toMatchObject({ enrollment_id: child.enrollment_id, status: 'dropped' });
        await expect(group).toContainText('Course dropped');
        await expect(group.getByRole('heading', { name: 'Charge outcome at the original drop or withdrawal' })).toBeVisible();
        await expect(group).toContainText('The original course charge was reversed.');
        await expect(group).toContainText('This decision did not issue a cash refund.');
        expect(childReads).toBe(index === 0 ? 2 : 1);
        if (index === 0) {
            await page.route(`**/enrollment-outcomes/${child.enrollment_id}/`, async route => {
                const response = await route.fetch({ headers: { ...route.request().headers(), 'X-Fictional-Outsider': '1' } });
                expect(response.status()).toBe(403);
                return route.fulfill({ response });
            }, { times: 1 });
            await group.getByRole('button', { name: 'Refresh enrollment status', exact: true }).press('Enter');
            await expect(group.getByRole('alert')).toContainText('This enrollment status is unavailable to you.');
            await expect(group.getByRole('heading', { name: 'Charge outcome at the original drop or withdrawal' })).toHaveCount(0);
        }
        await group.getByRole('button', { name: 'Back to grouped drop confirmation', exact: true }).press('Enter');
        await expect(actions.nth(index)).toBeFocused();
        await page.unroute('**' + childPath);
    }
    const again = await post(page, '/portal/api/drop-plan/commit/', original); expect(again.status()).toBe(200); expect(await again.json()).toEqual(receipt); expect(await facts(page)).toEqual(later);
    await page.getByRole('button', { name: 'Return to registrations', exact: true }).click(); await expect(page.getByRole('dialog')).toBeHidden();
    await expect(page.getByRole('table', { name: 'Your course registrations', exact: true }).getByRole('row')).toHaveCount(2);
    await page.reload();
    await page.getByRole('button', { name: 'Find your saved grouped drop', exact: true }).click();
    const field = group.getByLabel('Grouped drop reference', { exact: true });
    await field.fill(reference);
    let recoveredReads = 0;
    await page.route('**' + groupReceiptPath, route => ++recoveredReads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional interrupted receipt lookup.' } }) : route.continue());
    const check = group.getByRole('button', { name: 'Check saved drops', exact: true });
    await check.press('Enter');
    await expect(group.getByRole('alert')).toBeFocused();
    await expect(field).toHaveValue(reference);
    const recovered = page.waitForResponse(response => new URL(response.url()).pathname === groupReceiptPath);
    await check.press('Enter');
    const saved = await recovered;
    expect(saved.request().method()).toBe('GET');
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(await saved.json()).toEqual(receipt);
    await expect(group).toContainText('2 removed during drop/add; 0 withdrawn');
    for (const [index, row] of receipt.drops.entries()) {
        const child = await (await page.request.get(`/portal/api/drop-receipts/${row.operation_id}/`)).json();
        const selected = group.getByRole('button', { name: `View dropped or withdrawn enrollment status for section ${index + 1}`, exact: true });
        const childStatus = page.waitForResponse(response => new URL(response.url()).pathname
            === `/portal/api/students/${ids.student}/enrollment-outcomes/${child.enrollment_id}/`);
        await selected.press('Enter');
        expect(await (await childStatus).json()).toMatchObject({ enrollment_id: child.enrollment_id, status: 'dropped' });
        await expect(group).toContainText('The original course charge was reversed.');
        await group.getByRole('button', { name: 'Back to grouped drop confirmation', exact: true }).press('Enter');
        await expect(selected).toBeFocused();
    }
    expect(recoveredReads).toBe(2);
    expect(commits).toBe(2);
    expect(await facts(page)).toEqual(later);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('drop-plan recovery retains an accepted command through failed receipt reads and clears a genuinely refused private result', async ({ page }) => {
    test.setTimeout(180000); const { registered } = await registerDropPair(page); await reviewDropPair(page);
    let original, receipt, receiptReads = 0;
    await page.route('**/portal/api/drop-plan/commit/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!original) original = command; else expect(command).toEqual(original);
        const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.fulfill({ response });
    });
    await page.route('**/portal/api/drop-plan/receipts/**', async route => {
        if (++receiptReads === 1) return route.fulfill({ status: 409, json: { error: 'Fictional interrupted required saved-result read.' } });
        const response = await route.fetch({ headers: { ...route.request().headers(), 'X-Fictional-Outsider': '1' } }); expect(response.status()).toBe(403);
        expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return route.fulfill({ response });
    });
    await page.getByRole('button', { name: 'Confirm selected drops', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const dropped = await facts(page); expect(dropped).toMatchObject({ persons: registered.persons, students: registered.students, credits: 0, balance_minor: 0 });
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.getByRole('dialog').getByRole('alert')).toContainText('Private registration details and your schedule draft have been cleared');
    await expect(page.getByRole('button', { name: 'Confirm selected drops', exact: true })).toHaveCount(0); expect(await facts(page)).toEqual(dropped);
    await page.getByRole('button', { name: 'Close details', exact: true }).click(); await page.unroute('**/portal/api/drop-plan/receipts/**'); await page.reload();
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await expect(page.locator('.registration-drops')).toContainText('No ungraded active registrations match');
    const result = await page.request.get(`/portal/api/drop-plan/receipts/${original.operation_id}/`); expect(result.status()).toBe(200); expect(await result.json()).toEqual(receipt);
    expect(await facts(page)).toEqual(dropped); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

async function requestDirectoryRestriction(page) {
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
}

async function expectDirectoryRestriction(drawer) {
    await expect(drawer.getByRole('region', { name: 'Student directory privacy' }))
        .toContainText('FERPA directory restriction recorded');
}

test('student reads and compares retained attendance budgets after a temporary conflict and staff withdrawal', async ({ page }) => {
    test.setTimeout(180000);
    await page.setViewportSize({ width: 320, height: 850 });
    const ids = await start(page, '?attendance_budget=1');
    await register(page);
    await requestDirectoryRestriction(page);
    const before = await facts(page);
    const account = (await (await page.request.get('/portal/api/accounts/context/')).json()).accounts[0];
    const staff = { 'X-Fictional-Staff': '1' };
    const base = '/sis/attendance-budgets/';
    const costs = ['tuition', 'fees', 'books', 'housing', 'food', 'transportation', 'personal', 'dependent_care',
        'disability', 'loan_fees', 'licensing'].map(component => ({ component, minor: component === 'tuition' ? 50000 : 0 }));
    async function decide(input) {
        const reviewed = await post(page, base + 'review/', { ...input, reason: 'Fictional private budget reason.' }, staff);
        expect(reviewed.status()).toBe(200);
        const { proposal, operation_id, review_token } = await reviewed.json();
        const accepted = await post(page, base + 'confirm/', {
            ...input, id: proposal.id, operation_id, review_token, reason: 'Fictional private budget reason.',
        }, staff);
        expect(accepted.status()).toBe(200);
        return accepted.json();
    }
    const preset = await decide({ version: 0, name: 'Fictional term estimate', year: 2026, term_id: ids.term,
        currency: account.currency, active: true, costs });
    const assignment = { account_id: account.id, preset_id: preset.id, active: true, costs };
    const budget = await decide({ ...assignment, version: 0 });
    const ownerRead = `/portal/api/attendance-budgets/${budget.id}/`;

    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Cost of attendance', exact: true }).click();
    const modal = page.getByRole('dialog');
    const view = modal.getByRole('button', { name: 'View budget', exact: true });
    await page.route('**' + ownerRead, route => route.fulfill({ status: 409, json: { error: 'Fictional temporary conflict.' } }), { times: 1 });
    await view.click();
    await expect(modal.getByRole('alert')).toContainText('Retry the same request');
    const retry = page.waitForResponse(response => new URL(response.url()).pathname === ownerRead);
    await modal.getByRole('button', { name: 'Retry budget read' }).press('Enter');
    const original = await retry;
    expect(original.status()).toBe(200);
    expect(original.headers()['cache-control']).toContain('no-store');
    expect(original.headers()['phpdebugbar-id']).toBeUndefined();
    const initial = (await original.json()).current;
    await expect(modal.getByText('Estimated educational costs: $500.00', { exact: true }).first()).toBeVisible();
    await modal.getByRole('button', { name: 'Back to attendance budgets' }).press('Enter');
    await expect(view).toBeFocused();

    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const accounts = office.waitForResponse(response => new URL(response.url()).pathname === '/sis/ui/data/accounts/');
    await office.goto('/admin/workspace/accounts/');
    expect((await (await accounts).json()).items.map(row => row.id)).toEqual([account.id]);
    await office.locator('.record-link').click();
    await recordAction(office, 'Cost of attendance');
    const drawer = office.locator('#drawer-body');
    const restricted = () => expect(drawer.getByRole('region', { name: 'Student directory privacy' }))
        .toContainText('FERPA directory restriction recorded');
    async function proceed(name) {
        const button = drawer.getByRole('button', { name, exact: true });
        await expect(button).toBeVisible();
        await restricted();
        await button.press('Enter');
    }
    async function acceptBudget() {
        await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private budget reason.');
        await proceed('Review attendance budget');
        const reference = await drawer.locator('code').last().textContent();
        await proceed('Confirm attendance budget');
        return reference;
    }
    await proceed('View budget');
    await proceed('Revise cost estimate');
    await proceed('Choose a publication');
    await drawer.getByLabel('Books, materials, supplies and equipment', { exact: true }).fill('25.50');
    await drawer.getByLabel('Individual adjustment evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.BUDGET.EVIDENCE');
    const commands = [];
    await office.route('**' + base + 'confirm/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        commands.push(command);
        if (commands.length !== 1) return route.continue();
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    const adjustmentReference = await acceptBudget();
    await expect(drawer.getByLabel('Private staff reason', { exact: true })).toBeDisabled();
    await proceed('Retry original request');
    await proceed('Withdraw estimate');
    expect(commands).toHaveLength(2);
    expect(commands[1]).toEqual(commands[0]);
    await office.route('**' + base + budget.id + '/', route => route.fulfill({
        status: 503, json: { error: 'Fictional interruption after acceptance.' },
    }), { times: 1 });
    await acceptBudget();
    await proceed('Reload recorded budget');
    await expect(drawer.getByText('Retired or withdrawn', { exact: true }).first()).toBeVisible();
    expect(commands).toHaveLength(3);
    await restricted();
    expect(adjustmentReference).toBe(commands[0].operation_id);
    await office.reload();
    await office.locator('.record-link').click();
    await recordAction(office, 'Cost of attendance');
    await proceed('View budget');
    const finder = drawer.locator('details').filter({ hasText: 'Find recorded budget decision' });
    await finder.locator('summary').press('Enter');
    const reference = finder.getByLabel('Budget decision reference');
    await reference.fill(adjustmentReference.toLowerCase());
    await office.route('**' + base + budget.id + '/', route => route.fulfill({
        status: 503, json: { error: 'Fictional interrupted current comparison.' },
    }), { times: 1 });
    await proceed('Find recorded budget decision');
    await expect(finder.getByRole('status')).toContainText('could not be verified');
    await expect(finder).not.toContainText('Original budget decision');
    await proceed('Find recorded budget decision');
    await expect(finder.getByText('Original budget decision', { exact: true })).toBeVisible();
    await expect(finder).toContainText('FICTIONAL.PRIVATE.BUDGET.EVIDENCE');
    await expect(finder).toContainText('$25.50');
    const current = finder.getByRole('heading', { name: 'Current budget details', exact: true });
    await expect(current.locator('xpath=following-sibling::section[1]')).toContainText('Retired or withdrawn');
    await expect(finder.getByText('Available', { exact: true })).toBeVisible();
    await reference.fill(budget.id);
    await reference.press('Enter');
    await expect(finder.getByRole('status')).toContainText('could not be verified');
    await expect(finder).not.toContainText('FICTIONAL.PRIVATE.BUDGET.EVIDENCE');
    await restricted();
    expect(commands).toHaveLength(3);
    const afterStaff = await facts(page);
    expect(afterStaff).toEqual({ ...before, events: before.events + 4, history_digest: afterStaff.history_digest });
    expect(afterStaff.history_digest).not.toBe(before.history_digest);
    await view.press('Enter');
    await expect(modal.getByText('Retired or withdrawn', { exact: true }).first()).toBeVisible();
    await modal.getByText('Budget revisions', { exact: true }).press('Enter');
    await expect(modal.getByText('This revision withdrew the estimate.', { exact: true })).toBeVisible();
    await expect(modal.getByText('Previous amount $0.00 · Revised amount $25.50', { exact: true })).toBeVisible();
    await expect(modal.getByText('Previous amount $500.00 · Revised amount $525.50', { exact: true })).toBeVisible();
    await expect(modal).not.toContainText(/FICTIONAL\.PRIVATE|private budget reason/);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const latest = await page.request.get(ownerRead);
    expect((await latest.json()).history[0]).toEqual(initial);
    const denied = await page.request.get(ownerRead, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(403);
    expect(denied.headers()['cache-control']).toContain('no-store');
    expect(await facts(page)).toEqual(afterStaff);
});

test('student compares real SAP assessment corrections and a void against retained policy publications', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const ids = await start(page, '?sap_assessment=1&sap_delivery=1');
    await register(page);
    await requestDirectoryRestriction(page);
    const initialFacts = await facts(page);
    const staff = { 'X-Fictional-Staff': '1' };
    const base = '/sis/sap-assessments/';
    const choices = await page.request.get(`${base}choices/?kind=pursuits&student_id=${ids.student}`, { headers: staff });
    expect(choices.status()).toBe(200);
    const pursuit = (await choices.json()).items[0].id;
    expect((await page.request.post('/fixture/advance/')).status()).toBe(200);

    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const drawer = office.locator('#drawer-body');
    const action = name => drawer.getByRole('button', { name, exact: true });
    async function studentRecord() {
        await office.goto('/admin/workspace/students/');
        await office.locator('#directory-search').fill('Fictional');
        await office.locator('#directory-search').press('Enter');
        await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
        await recordAction(office, 'Satisfactory academic progress');
    }
    async function policyLibrary() {
        await office.goto('/admin/workspace/students/');
        await workspaceTool(office, 'SAP policies');
    }
    const policyCommands = [], policyReceipts = [];
    async function confirmPolicy(fault = null, schedule = false) {
        await action(schedule ? 'Review program SAP schedule' : 'Review SAP assessment').click();
        let sent, receipt, attempts = 0;
        await office.route('**' + base + 'confirm/', async route => {
            attempts++;
            const input = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            if (sent) {
                expect(input).toEqual(sent);
                return route.continue();
            }
            sent = input;
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            receipt = await accepted.json();
            if (fault === 'receipt') return route.abort('failed');
            if (fault === 'current') await office.route(schedule
                ? '**' + base + `schedule/?program_id=${ids.program}`
                : '**' + base + receipt.id + '/',
                read => read.fulfill({ status: 409, json: { error: 'Fictional delayed policy read.' } }), { times: 1 });
            return route.fulfill({ response: accepted });
        });
        await action(schedule ? 'Confirm program SAP schedule' : 'Confirm SAP record').click();
        if (fault === 'receipt') {
            await expect(action('Retry original request')).toBeEnabled();
            await expect(drawer.getByLabel(schedule ? 'Program schedule name' : 'SAP policy name', { exact: true })).toBeDisabled();
            await action('Check saved SAP publication').press('Enter');
        } else if (fault === 'current') {
            await expect(action(schedule ? 'Retry current SAP schedule' : 'Retry current SAP policy')).toBeEnabled();
            await action(schedule ? 'Retry current SAP schedule' : 'Retry current SAP policy').press('Enter');
        }
        await expect(action(schedule ? 'Revise program SAP schedule' : 'Revise SAP policy')).toBeVisible();
        expect(attempts).toBe(1);
        await office.unroute('**' + base + 'confirm/');
        policyCommands.push(sent);
        policyReceipts.push(receipt);
        return receipt;
    }
    await policyLibrary();
    await action('Publish SAP policy').click();
    await drawer.getByLabel('Program', { exact: true }).selectOption(ids.program);
    for (const [label, value] of [['SAP policy name', 'Fictional undergraduate SAP'], ['Published program length (credits)', '120'],
        ['Minimum cumulative GPA', '2'], ['Pace numerator (for example, 2)', '2'], ['Pace denominator (for example, 3)', '3'],
        ['Maximum timeframe numerator (for example, 3)', '3'], ['Maximum timeframe denominator (for example, 2)', '2'],
        ['Approved written policy reference', 'FICTIONAL.PRIVATE.SAP.POLICY'], ['Private staff reason', 'Fictional first SAP publication.']]) {
        await drawer.getByLabel(label, { exact: true }).fill(value);
    }
    const publication = await confirmPolicy('receipt');
    async function scheduleLibrary() {
        await policyLibrary();
        await action('Program SAP schedules').click();
        await action('View program SAP schedule').click();
    }
    await scheduleLibrary();
    await action('Publish program SAP schedule').click();
    await drawer.getByLabel('Program schedule name', { exact: true }).fill('Fictional program schedule');
    await drawer.getByLabel('Review-period end on or after', { exact: true }).fill('2026-01-01');
    await drawer.getByLabel('Scheduled policy publication', { exact: true }).selectOption(`${publication.id}:1`);
    await drawer.getByLabel('Private publication reason', { exact: true }).fill('Fictional initial schedule publication.');
    const schedule = await confirmPolicy('receipt', true);

    await studentRecord();
    await action('Record SAP assessment').click();
    await expectDirectoryRestriction(drawer);
    await drawer.getByLabel('Program pursuit', { exact: true }).selectOption(pursuit);
    await drawer.getByLabel('Completed review period', { exact: true }).selectOption(ids.term);
    await drawer.getByLabel('Policy selection method', { exact: true }).selectOption('automatic');
    await action('Find applicable SAP policy').click();
    await expect(drawer.getByLabel('Applicable SAP publication', { exact: true })).toHaveValue(`${publication.id}:1`);
    for (const [label, value] of [['Cumulative attempted credits', '30'], ['Cumulative completed credits', '20'],
        ['Credits still required to finish', '100'], ['Cumulative GPA', '1.9'], ['Evaluation date', '2026-12-21'],
        ['Complete cumulative review reference', 'FICTIONAL.PRIVATE.SAP.EVIDENCE'],
        ['Private staff reason', 'Fictional first assessment evidence.']]) {
        await drawer.getByLabel(label, { exact: true }).fill(value);
    }
    await drawer.getByLabel('I reviewed all applicable enrollment periods', { exact: false }).check();
    await action('Review SAP assessment').click();
    let initialCommand, assessment, initialAttempts = 0;
    await office.route('**' + base + 'confirm/', async route => {
        const input = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++initialAttempts === 1) {
            initialCommand = input;
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            assessment = await accepted.json();
            return route.abort('failed');
        }
        expect(input).toEqual(initialCommand);
        return route.continue();
    });
    await action('Confirm SAP record').click();
    await expect(action('Retry original request')).toBeEnabled();
    await expect(drawer.getByLabel('Program pursuit')).toBeDisabled();
    await action('Retry original request').press('Enter');
    await expect(drawer.getByText('Measured standards not met', { exact: true }).first()).toBeVisible();
    expect(initialAttempts).toBe(2);
    await office.unroute('**' + base + 'confirm/');
    const recordPath = `/portal/api/sap-assessments/${assessment.id}/`;
    const original = (await (await page.request.get(recordPath)).json()).current;

    await policyLibrary();
    await action('View SAP record').click();
    await action('Revise SAP policy').click();
    await drawer.getByLabel('Minimum cumulative GPA', { exact: true }).fill('3');
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional revised SAP publication.');
    expect((await confirmPolicy('current')).version).toBe(2);
    await scheduleLibrary();
    await action('Revise program SAP schedule').click();
    await drawer.getByLabel('Review-period end on or after', { exact: true }).fill('2026-02-01');
    await drawer.getByLabel('Scheduled policy publication', { exact: true }).selectOption(`${publication.id}:2`);
    await drawer.getByLabel('Private publication reason', { exact: true }).fill('Fictional schedule now uses revised policy.');
    expect(await confirmPolicy('current', true)).toMatchObject({ id: schedule.id, version: 2 });
    await studentRecord();
    await action('View SAP record').click();
    await action('Correct SAP assessment').click();
    await expectDirectoryRestriction(drawer);
    await drawer.getByLabel('Policy selection method', { exact: true }).selectOption('manual');
    await drawer.getByLabel('Applicable SAP publication', { exact: true }).selectOption(`${publication.id}:2`);
    await drawer.getByLabel('Cumulative GPA', { exact: true }).fill('3.1');
    await drawer.getByLabel('Complete cumulative review reference', { exact: true }).fill('FICTIONAL.PRIVATE.SAP.CORRECTION');
    await drawer.getByLabel('I reviewed all applicable enrollment periods', { exact: false }).check();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private assessment correction.');
    await action('Review SAP assessment').click();

    const commands = [], receipts = [];
    await office.route('**' + base + 'confirm/', async route => {
        const input = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        commands.push(input);
        if (commands.length === 2) {
            expect(input).toEqual(commands[0]);
            return route.continue();
        }
        const accepted = await route.fetch();
        expect(accepted.status()).toBe(200);
        receipts.push(await accepted.json());
        if (commands.length === 1) return route.abort('failed');
        await office.route('**' + base + assessment.id + '/',
            read => read.fulfill({ status: 409, json: { error: 'Fictional delayed assessment read.' } }), { times: 1 });
        return route.fulfill({ response: accepted });
    });
    await action('Confirm SAP record').click();
    await expect(action('Retry original request')).toBeEnabled();
    await expect(drawer.getByLabel('Cumulative GPA', { exact: true })).toBeDisabled();
    await office.keyboard.press('Escape');
    await expect(action('Retry original request')).toBeVisible();
    await action('Retry original request').press('Enter');
    await expect(drawer.getByText('Measured standards met', { exact: true }).first()).toBeVisible();
    await action('Void mistaken assessment').click();
    await expectDirectoryRestriction(drawer);
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private assessment void.');
    await action('Review SAP assessment').click();
    await action('Confirm SAP record').click();
    await expect(action('Retry current SAP assessment')).toBeEnabled();
    await action('Retry current SAP assessment').press('Enter');
    await expect(drawer.getByText('Voided assessment', { exact: true }).first()).toBeVisible();
    expect(commands).toHaveLength(3);
    await scheduleLibrary();
    await action('Revise program SAP schedule').click();
    await drawer.getByLabel('Enable this program schedule', { exact: true }).uncheck();
    await drawer.getByLabel('Private publication reason', { exact: true }).fill('Fictional schedule retirement.');
    expect((await confirmPolicy(null, true)).version).toBe(3);
    await expect(drawer.getByText('Retired schedule', { exact: true }).first()).toBeVisible();
    await policyLibrary();
    await action('View SAP record').click();
    await action('Revise SAP policy').click();
    await drawer.getByLabel('Available for new assessments', { exact: true }).selectOption('false');
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional policy retirement.');
    expect((await confirmPolicy()).version).toBe(3);
    await expect(drawer.getByText('Retired', { exact: true }).first()).toBeVisible();
    async function savedPublication(id, operation, kind) {
        await action('Find a saved SAP publication').click();
        const input = drawer.getByLabel('SAP publication reference', { exact: true });
        await expect(input).toBeFocused();
        await input.fill(operation);
        const reply = office.waitForResponse('**' + base + id + '/publication-receipt/');
        await input.press('Enter');
        const response = await reply;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        const saved = await response.json();
        expect(saved).toMatchObject({ id, operation_id: operation, version: 1,
            definition: { kind, active: true }, current: { version: 3, definition: { kind, active: false } } });
        expect(saved).not.toHaveProperty('reason');
        await expect(drawer.getByRole('heading', { name: 'Saved SAP publication', exact: true })).toBeFocused();
        await expect(drawer.getByRole('heading', { name: 'Original publication 1', exact: true })).toBeVisible();
        await expect(drawer.getByRole('heading', { name: 'Current publication 3', exact: true })).toBeVisible();
    }
    await savedPublication(publication.id, policyCommands[0].operation_id, 'policy');
    await scheduleLibrary();
    await savedPublication(schedule.id, policyCommands[1].operation_id, 'schedule');
    const afterStaff = await facts(page);
    expect(afterStaff).toEqual({ ...initialFacts, events: initialFacts.events + 9, history_digest: afterStaff.history_digest });

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await page.route('**' + recordPath, route => route.fulfill({ status: 409, json: { error: 'Fictional temporarily unavailable.' } }), { times: 1 });
    const record = dialog.getByRole('button', { name: 'View SAP record', exact: true });
    await record.click();
    await expect(dialog.getByRole('alert')).toBeFocused();
    const reply = page.waitForResponse(response => new URL(response.url()).pathname === recordPath);
    await dialog.getByRole('button', { name: 'Retry SAP read' }).press('Enter');
    const response = await reply;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect((await response.json()).history[0]).toEqual(original);
    expect(original.selection.window.from).toBe('2026-01-01');
    await expect(dialog.getByText('Voided assessment', { exact: true }).first()).toBeVisible();
    await dialog.getByText('Retained SAP revisions', { exact: true }).press('Enter');
    await expect(dialog.getByText('Cumulative GPA · Previous 1.9 · Recorded 3.1', { exact: true })).toBeVisible();
    await expect(dialog.getByText('Previous Measured standards met · Recorded Voided assessment', { exact: true })).toBeVisible();
    await expect(dialog.getByText('Minimum cumulative GPA: 2', { exact: true })).toBeVisible();
    await expect(dialog.getByText('Minimum cumulative GPA: 3', { exact: true }).first()).toBeVisible();
    await expect(dialog).not.toContainText(/FICTIONAL\.PRIVATE|private SAP decision reason/);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const outcomes = dialog.getByRole('button', { name: 'SAP decisions and notices', exact: true });
    await outcomes.click();
    await expect(dialog.getByText('No SAP outcome is recorded for this student.', { exact: true })).toBeVisible();
    await dialog.getByRole('button', { name: 'Back to SAP assessments', exact: true }).click();
    await expect(dialog.getByText('Voided assessment', { exact: true }).first()).toBeVisible();
    await dialog.getByRole('button', { name: 'Back to SAP assessments', exact: true }).press('Enter');
    await expect(record).toBeFocused();

    const denied = await page.request.get(recordPath, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(403);
    expect(denied.headers()['cache-control']).toContain('no-store');
    await office.unroute('**' + base + 'confirm/');
    for (const [command, receipt] of [...policyCommands.map((input, i) => [input, policyReceipts[i]]),
        [initialCommand, assessment], [commands[0], receipts[0]], [commands[2], receipts[1]]]) {
        const retried = await post(office, base + 'confirm/', command, staff);
        expect(retried.status()).toBe(200);
        expect(await retried.json()).toEqual(receipt);
    }
    expect(await facts(page)).toEqual(afterStaff);
});

async function prepareSapNotice(page, appeals = false, office = false, createOutcome = true) {
    const ids = await start(page, office ? '?sap_outcome=1&sap_delivery=1' : '?sap_outcome=1');
    await register(page);
    if (office) await requestDirectoryRestriction(page);
    const staff = { 'X-Fictional-Staff': '1' };
    const assessments = '/sis/sap-assessments/', outcomes = '/sis/sap-outcomes/';
    const choices = await page.request.get(`${assessments}choices/?kind=pursuits&student_id=${ids.student}`, { headers: staff });
    expect(choices.status()).toBe(200);
    const pursuit = (await choices.json()).items[0].id;
    expect((await page.request.post('/fixture/advance/?phase=sap_outcome')).status()).toBe(200);
    async function decide(base, input) {
        const reason = 'Fictional confidential SAP evidence.';
        const review = await post(page, base + 'review/', { ...input, reason }, staff);
        const result = await review.json();
        expect(review.status(), result.error ?? input.kind ?? 'SAP review').toBe(200);
        const { proposal, operation_id, review_token } = result;
        const saved = await post(page, base + 'confirm/', { ...input, id: proposal.id, reason, operation_id, review_token }, staff);
        expect(saved.status()).toBe(200);
        return saved.json();
    }
    const policy = await decide(assessments, { version: 0, name: 'Fictional notice policy', program_id: ids.program,
        level: 'undergraduate', unit: 'semester', program_length_milli: 120000, minimum_gpa_milli: 2000, pace_numerator: 2,
        pace_denominator: 3, maximum_numerator: 3, maximum_denominator: 2, frequency: 'payment_period', active: true,
        outcomes_enabled: true, warnings_allowed: true, ...(appeals ? { appeals_configured: true, appeals_enabled: true, allow_plans: true } : {}),
        student_instructions: 'Fictional notice. Contact the financial aid office.',
        policy_reference: 'FICTIONAL.PRIVATE.POLICY' });
    const assessment = await decide(assessments, { version: 0, student_id: ids.student, pursuit_id: pursuit, term_id: ids.term,
        policy_id: policy.id, policy_version: 1, attempted_milli: 30000, completed_milli: 20000, remaining_milli: 100000,
        gpa_milli: 1900, evaluated_on: '2026-12-21', complete_review: true, evidence_reference: 'FICTIONAL.PRIVATE.MEASURES',
        voided: false });
    const decision = { student_id: ids.student, kind: 'decision', assessment_id: assessment.id, period_id: ids.target_term,
        warning: !appeals, prior_status: 'first_evaluation', prior_reference: 'FICTIONAL.PRIVATE.PRIOR', periods_reviewed: true,
        occurred_on: '2026-12-21' };
    const outcome = createOutcome ? await decide(outcomes, { ...decision, version: 0 }) : null;
    const base = '/portal/api/sap-outcomes/', selected = outcome ? base + outcome.id + '/' : null;
    return { base, selected, outcome, decision, decide, outcomes, ids, policy, pursuit, assessments };
}

test('SAP notice acknowledgment recovers the exact accepted receipt without acknowledging a replacement notice', async ({ page }) => {
    const { base, selected, outcome, decision, decide, outcomes } = await prepareSapNotice(page);
    const before = await facts(page);

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click();
    const modal = page.getByRole('dialog');
    const button = name => modal.getByRole('button', { name, exact: true });
    await button('SAP decisions and notices').click();
    await page.route('**' + selected, route => route.fulfill({ status: 409, json: { error: 'Fictional temporary read conflict.' } }), { times: 1 });
    await button('View outcome and notice').click();
    await button('Retry SAP notice read').press('Enter');
    const acknowledge = button('Acknowledge this notice');
    await acknowledge.click();
    expect(await facts(page)).toEqual(before);

    let original, receipt, attempts = 0;
    await page.route('**' + base + 'confirm/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++attempts === 1) {
            original = command;
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            receipt = await accepted.json();
            expect(receipt.operation_id).toBe(original.operation_id);
            return route.fulfill({ response: accepted, json: { ...receipt, operation_id: '00000000000000000000000099' } });
        }
        expect(command).toEqual(original);
        return route.continue();
    });
    await button('Confirm acknowledgment').click();
    await expect(button('Retry original request')).toBeEnabled();
    await expect(button('Back to outcome')).toBeDisabled();
    await page.keyboard.press('Escape');
    await expect(modal).toBeVisible();
    await page.route('**' + selected, route => route.fulfill({ status: 409, json: { error: 'Fictional delayed current notice.' } }), { times: 1 });
    const checked = page.waitForResponse('**' + base + 'receipt/');
    await button('Check saved SAP action').press('Enter');
    const saved = await checked;
    expect(saved.status()).toBe(200);
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(await saved.json()).toEqual(receipt);
    const readAgain = button('Retry current SAP notice');
    await expect(readAgain).toBeEnabled();
    expect(attempts).toBe(1);
    await decide(outcomes, { ...decision, id: outcome.id, version: receipt.version });
    const after = await facts(page);
    expect(after).toEqual({ ...before, events: before.events + 2, history_digest: after.history_digest });

    await readAgain.press('Enter');
    await expect(modal).toContainText('It does not apply to this newer notice.');
    await expect(acknowledge).toBeVisible();
    await expect(modal).not.toContainText('You acknowledged this notice.');
    await expect(modal).not.toContainText(/FICTIONAL\.PRIVATE|confidential SAP evidence/);
    const current = await page.request.get(selected);
    expect(current.headers()['cache-control']).toContain('no-store');
    expect(current.headers()['phpdebugbar-id']).toBeUndefined();
    const data = await current.json();
    expect(data.summary.notice_id).not.toBe(original.notice_id);
    expect(data.summary.acknowledged).toBe(false);
    expect(data.history.map(item => item.kind)).toEqual(['decision', 'acknowledgment', 'decision']);
    await button('Back to SAP decisions').press('Enter');
    await expect(button('View outcome and notice')).toBeFocused();
    const denied = await page.request.get(selected, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(403);
    expect(denied.headers()['cache-control']).toContain('no-store');
    await page.unroute('**' + base + 'confirm/');
    const retried = await post(page, base + 'confirm/', original);
    expect(retried.status()).toBe(200);
    expect(await retried.json()).toEqual(receipt);
    expect((await post(page, base + 'receipt/', original, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, base + 'receipt/', original, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect(await facts(page)).toEqual(after);
});

test('SAP appeal submission, staff offer and correction, and student plan consent keep separate receipts', async ({ page }) => {
    const { base, selected, outcome, outcomes } = await prepareSapNotice(page, true, true);
    const before = await facts(page);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click();
    const modal = page.getByRole('dialog');
    const button = name => modal.getByRole('button', { name, exact: true });
    await button('SAP decisions and notices').click();
    await button('View outcome and notice').click();
    await button('Submit SAP appeal').click();
    const why = modal.getByLabel('Why progress requirements were not met', { exact: true });
    const change = modal.getByLabel('What has changed and how progress can improve', { exact: true });
    await why.fill('Fictional earlier study disruption.');
    await change.fill('Fictional new study schedule.');
    await button('Review this action').click();
    await expect(button('Confirm this action')).toBeEnabled();
    const confirmPath = base + 'confirm/';
    const commands = [];
    let originalReceipt, planReceipt;
    await page.route('**' + confirmPath, async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        commands.push(data);
        if (commands.length === 1) {
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            originalReceipt = await accepted.json();
            return route.abort('failed');
        }
        if (data.kind === 'plan_agreed') {
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            planReceipt = await accepted.json();
            await page.route('**' + selected, read => read.fulfill({ status: 409, json: { error: 'Fictional read conflict.' } }), { times: 1 });
            return route.fulfill({ response: accepted });
        }
        return route.continue();
    });
    await button('Confirm this action').click();
    await expect(button('Retry original request')).toBeEnabled();
    await expect(why).toBeDisabled();
    await expect(change).toHaveValue('Fictional new study schedule.');
    await expect(button('Back to SAP outcome')).toBeDisabled();
    await page.keyboard.press('Escape');
    await expect(modal).toBeVisible();
    await button('Retry original request').press('Enter');
    await expect(modal.getByText('Pending review', { exact: true })).toBeVisible();
    expect(commands).toHaveLength(2);
    expect(commands[1]).toEqual(commands[0]);
    const pending = (await (await page.request.get(selected)).json());
    expect(pending.version).toBe(originalReceipt.version);
    const plan = 'Complete the fictional study plan each payment period.';
    const office = await page.context().newPage();
    const staff = { 'X-Fictional-Staff': '1' };
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Satisfactory academic progress');
    const drawer = office.locator('#drawer-body');
    const staffButton = name => drawer.getByRole('button', { name, exact: true });
    await staffButton('SAP decisions and notices').click();
    await expectDirectoryRestriction(drawer);
    await staffButton('View outcome and notice').click();
    await expectDirectoryRestriction(drawer);
    await staffButton('Review student appeal').click();
    await expectDirectoryRestriction(drawer);
    await drawer.getByLabel('Approve this appeal', { exact: true }).check();
    await drawer.getByLabel('Approved recovery path', { exact: true }).selectOption('academic_plan');
    await drawer.getByLabel('I verified that the documented recovery', { exact: false }).check();
    await drawer.getByLabel('Agreed plan requirements', { exact: true }).fill(plan);
    await drawer.getByLabel('Plan completion date', { exact: true }).fill('2027-08-20');
    await drawer.getByLabel('Approved review evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.PLAN');
    await drawer.getByLabel('Student-facing decision and next steps', { exact: true }).fill('Fictional plan offered for your review.');
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private plan review.');
    const staffPath = outcomes + 'confirm/';
    const staffCommands = [], staffReceipts = [];
    await office.route('**' + staffPath, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        staffCommands.push(command);
        if (staffCommands.length === 2) {
            expect(command).toEqual(staffCommands[0]);
            return route.continue();
        }
        const accepted = await route.fetch();
        expect(accepted.status()).toBe(200);
        staffReceipts.push(await accepted.json());
        if (staffCommands.length === 1) return route.abort('failed');
        await office.route('**' + outcomes + outcome.id + '/',
            read => read.fulfill({ status: 409, json: { error: 'Fictional failed read after staff correction.' } }), { times: 1 });
        return route.fulfill({ response: accepted });
    });
    await staffButton('Review this action').click();
    await staffButton('Confirm this action').click();
    await expect(staffButton('Retry original request')).toBeEnabled();
    await expect(drawer.getByLabel('Agreed plan requirements', { exact: true })).toBeDisabled();
    await staffButton('Retry original request').press('Enter');
    await expect(drawer.getByText('Awaiting student agreement', { exact: true })).toBeVisible();
    const offered = await (await page.request.get(selected)).json();
    expect(offered.summary.plan).toBeUndefined();
    await button('Refresh this notice view').click();
    await expect(modal.getByText('Awaiting student agreement', { exact: true })).toBeVisible();
    await button('Agree to academic plan').click();
    await expect(modal).toContainText(plan);
    await button('Review this action').click();
    await button('Confirm this action').click();
    const current = button('Retry current SAP appeal');
    await expect(current).toBeEnabled();
    expect(commands).toHaveLength(3);
    await current.press('Enter');
    await expect(modal.getByText('Active plan', { exact: true })).toBeVisible();
    expect(commands).toHaveLength(3);
    await expect(modal).not.toContainText('FICTIONAL.PRIVATE.PLAN');
    const planRead = await page.request.get(selected);
    expect(planRead.headers()['cache-control']).toContain('no-store');
    const completed = await planRead.json();
    expect(completed.summary.plan.terms).toBe(plan);
    expect(completed.history.map(item => item.kind)).toEqual(['decision', 'appeal_submitted', 'appeal_decided', 'plan_agreed']);

    await staffButton('Back to SAP decisions').click();
    await staffButton('View outcome and notice').click();
    await expectDirectoryRestriction(drawer);
    await staffButton('Void mistaken appeal entry').click();
    await drawer.getByLabel('Student-facing decision and next steps', { exact: true }).fill('Fictional plan association corrected.');
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private correction evidence.');
    await staffButton('Review this action').click();
    await staffButton('Confirm this action').click();
    await expect(staffButton('Retry current SAP appeal')).toBeEnabled();
    await staffButton('Retry current SAP appeal').press('Enter');
    await expect(drawer).toContainText('Fictional plan association corrected.');
    expect(staffCommands).toHaveLength(3);
    await button('Refresh this notice view').click();
    await expect(modal).toContainText('Fictional plan association corrected.');
    await expect(modal).not.toContainText('Fictional private correction evidence.');
    const corrected = await (await page.request.get(selected)).json();
    expect(corrected.summary.plan.status).toBe('voided');
    expect(corrected.history.slice(0, 4)).toEqual(completed.history);
    expect(corrected.history.at(-1).kind).toBe('appeal_voided');
    const final = await facts(page);
    expect(final).toEqual({ ...before, events: before.events + 4, history_digest: final.history_digest });
    await office.unroute('**' + staffPath);
    for (const [command, receipt] of [[staffCommands[0], staffReceipts[0]], [staffCommands[2], staffReceipts[1]]]) {
        const retry = await post(office, staffPath, command, staff);
        expect(retry.status()).toBe(200);
        expect(await retry.json()).toEqual(receipt);
    }
    await page.unroute('**' + confirmPath);
    for (const [command, receipt] of [[commands[0], originalReceipt], [commands[2], planReceipt]]) {
        const retry = await post(page, confirmPath, command);
        expect(retry.status()).toBe(200);
        expect(await retry.json()).toEqual(receipt);
    }
    const outsider = await page.request.get(selected, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(outsider.status()).toBe(403);
    expect(await facts(page)).toEqual(final);
});

test('staff SAP delivery and correction recover original receipts while the student sees the retained notice history', async ({ page }) => {
    const { selected, outcome, outcomes } = await prepareSapNotice(page, false, true);
    const before = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Satisfactory academic progress');
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('SAP decisions and notices').click();
    await button('View outcome and notice').click();
    const confirmPath = outcomes + 'confirm/';
    const currentPath = outcomes + outcome.id + '/';
    const commands = [], receipts = [];
    await office.route('**' + confirmPath, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        commands.push(command);
        if (commands.length === 2) {
            expect(command).toEqual(commands[0]);
            return route.continue();
        }
        const accepted = await route.fetch();
        expect(accepted.status()).toBe(200);
        receipts.push(await accepted.json());
        if (commands.length === 1) return route.abort('failed');
        await office.route('**' + currentPath,
            read => read.fulfill({ status: 409, json: { error: 'Fictional temporary case conflict.' } }), { times: 1 });
        return route.fulfill({ response: accepted });
    });
    const privateReference = 'FICTIONAL.PRIVATE.DELIVERY';
    await button('Record completed notice delivery').click();
    await expectDirectoryRestriction(drawer);
    await drawer.getByLabel('Delivery method', { exact: true }).selectOption('email');
    await drawer.getByLabel('Delivery evidence reference', { exact: true }).fill(privateReference);
    await drawer.getByLabel('The completed delivery matches this exact outcome', { exact: false }).check();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private delivery evidence.');
    await button('Review outcome action').click();
    await button('Confirm outcome action').click();
    await expect(button('Retry original request')).toBeEnabled();
    await expect(drawer.getByLabel('Delivery evidence reference')).toBeDisabled();
    await office.keyboard.press('Escape');
    await expect(button('Retry original request')).toBeVisible();
    await button('Retry original request').press('Enter');
    await expect(drawer).toContainText('Notice delivery or acknowledgment recorded');

    await button(`Void mistaken delivery record · ${receipts[0].version}`).click();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private receipt correction.');
    await button('Review outcome action').click();
    await button('Confirm outcome action').click();
    await expect(button('Retry current SAP delivery')).toBeEnabled();
    await expect(button('Refresh SAP delivery details')).toBeDisabled();
    await button('Retry current SAP delivery').press('Enter');
    await expect(drawer).toContainText('Notice follow-up required');
    expect(commands).toHaveLength(3);

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click();
    const modal = page.getByRole('dialog');
    await modal.getByRole('button', { name: 'SAP decisions and notices', exact: true }).click();
    await modal.getByRole('button', { name: 'View outcome and notice', exact: true }).click();
    await modal.getByText('Retained outcome and notice history', { exact: true }).press('Enter');
    await expect(modal.getByRole('heading', { name: 'Completed notice delivery', exact: true })).toBeVisible();
    await expect(modal.getByRole('heading', { name: 'Voided delivery record', exact: true })).toBeVisible();
    await expect(modal).not.toContainText(/FICTIONAL\.PRIVATE|private delivery evidence|private receipt correction/);
    const read = await page.request.get(selected);
    expect(read.headers()['cache-control']).toContain('no-store');
    expect(read.headers()['phpdebugbar-id']).toBeUndefined();
    const record = await read.json();
    expect(record.history.map(item => item.kind)).toEqual(['decision', 'delivery', 'delivery_voided']);
    expect(record.summary.notice_pending).toBe(true);
    expect(record.summary.acknowledged).toBe(false);
    const after = await facts(page);
    expect(after).toEqual({ ...before, events: before.events + 2, history_digest: after.history_digest });
    await office.unroute('**' + confirmPath);
    for (const [command, receipt] of [[commands[0], receipts[0]], [commands[2], receipts[1]]]) {
        const retry = await post(office, confirmPath, command, { 'X-Fictional-Staff': '1' });
        expect(retry.status()).toBe(200);
        expect(await retry.json()).toEqual(receipt);
    }
    expect(await facts(page)).toEqual(after);
});

test('staff recovers documented SAP plan completion and the student sees the completed period', async ({ page }) => {
    const { base, selected, outcome, decision, decide, outcomes, ids, policy, pursuit, assessments } = await prepareSapNotice(page, true, true);
    const owner = async input => {
        const reviewed = await post(page, base + 'review/', { ...input, id: outcome.id, student_id: ids.student, reason: 'Fictional owner decision.' });
        expect(reviewed.status()).toBe(200);
        const { operation_id, review_token } = await reviewed.json();
        const accepted = await post(page, base + 'confirm/', { ...input, id: outcome.id, student_id: ids.student,
            reason: 'Fictional owner decision.', operation_id, review_token });
        expect(accepted.status()).toBe(200);
    };
    const readCurrent = async () => (await (await page.request.get(selected)).json());
    const initial = await readCurrent();
    await owner({ version: initial.version, kind: 'appeal_submitted', notice_id: initial.summary.notice_id,
        purpose: 'reconsideration', why_failed: 'Fictional prior difficulty.', what_changed: 'Fictional changed study plan.' });
    const pending = await readCurrent();
    await decide(outcomes, { id: outcome.id, version: pending.version, student_id: decision.student_id,
        kind: 'appeal_decided', appeal_id: pending.summary.appeal.id, occurred_on: '2026-12-21',
        approved: true, recovery: 'academic_plan', feasible: true, reference: 'FICTIONAL.PRIVATE.PLAN',
        message: 'Fictional plan offer.', plan_terms: 'Complete the agreed fictional work.',
        finish_on: '2027-08-20', finish_kind: 'standards' });
    const offer = await readCurrent();
    await owner({ version: offer.version, kind: 'plan_agreed', notice_id: offer.summary.notice_id, appeal_id: offer.summary.appeal.id, accept: true });
    await expect.poll(async () => (await readCurrent()).summary.plan.status).toBe('active');
    expect((await page.request.post('/fixture/advance/?phase=sap_progress')).status()).toBe(200);
    const assessment = await decide(assessments, { version: 0, student_id: ids.student, pursuit_id: pursuit,
        term_id: ids.target_term, policy_id: policy.id, policy_version: 1, attempted_milli: 36000, completed_milli: 30000,
        remaining_milli: 0, gpa_milli: 3000, evaluated_on: '2027-05-21', complete_review: true,
        evidence_reference: 'FICTIONAL.PRIVATE.PROGRESS.SOURCE', voided: false });
    const before = await facts(page), prior = await readCurrent();
    const office = await page.context().newPage();
    const staff = { 'X-Fictional-Staff': '1' };
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Satisfactory academic progress');
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('SAP decisions and notices').click();
    await button('View outcome and notice').click();
    await button('Review academic plan progress').click();
    await drawer.getByLabel('Completed-period SAP assessment', { exact: true }).selectOption(assessment.id);
    await drawer.getByLabel('Close this plan after successful documented completion', { exact: false }).check();
    await expect(drawer.getByLabel('Following enrolled payment period', { exact: true })).toBeDisabled();
    await drawer.getByLabel('The student met the agreed plan requirements', { exact: false }).check();
    await drawer.getByLabel('I reviewed all applicable periods', { exact: false }).check();
    await drawer.getByLabel('Approved review evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.PROGRESS');
    await drawer.getByLabel('Student-facing decision and next steps', { exact: true }).fill('Fictional progress review completed.');
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private completion reason.');
    await button('Review this action').click();
    await expect(drawer).toContainText('Completed-period SAP assessment · FICT.SPRING · 1');

    const confirmPath = outcomes + 'confirm/';
    const commands = [];
    let receipt;
    await office.route('**' + confirmPath, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        commands.push(command);
        if (commands.length === 1) {
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            receipt = await accepted.json();
            return route.abort('failed');
        }
        expect(command).toEqual(commands[0]);
        return route.continue();
    });
    await button('Confirm this action').click();
    await expect(button('Retry original request')).toBeEnabled();
    await expect(button('Refresh SAP appeal details')).toBeDisabled();
    await office.route('**' + outcomes + outcome.id + '/',
        route => route.fulfill({ status: 409, json: { error: 'Fictional current plan read interrupted.' } }), { times: 1 });
    await button('Retry original request').press('Enter');
    await expect(button('Retry current SAP appeal')).toBeEnabled();
    await button('Retry current SAP appeal').press('Enter');
    await expect(drawer.getByRole('heading', { name: 'Academic plan completed', exact: true })).toBeVisible();
    expect(commands).toHaveLength(2);
    expect(commands[0]).toMatchObject({ complete: true, period_id: null, assessment_id: assessment.id });

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click();
    const modal = page.getByRole('dialog');
    await modal.getByRole('button', { name: 'SAP decisions and notices', exact: true }).click();
    await modal.getByRole('button', { name: 'View outcome and notice', exact: true }).click();
    await expect(modal.getByRole('heading', { name: 'Academic plan completed', exact: true })).toBeVisible();
    await expect(modal).toContainText('Fictional progress review completed.');
    await expect(modal).not.toContainText(/FICTIONAL\.PRIVATE|private completion reason/);
    const record = await readCurrent();
    expect(record.summary.period.id).toBe(ids.target_term);
    expect(record.summary.plan.status).toBe('completed');
    expect(record.history.slice(0, -1)).toEqual(prior.history);
    expect(record.history.at(-1)).toMatchObject({ kind: 'plan_reviewed', complete: true });
    const final = await facts(page);
    expect(final).toEqual({ ...before, events: before.events + 1, history_digest: final.history_digest });
    await office.unroute('**' + confirmPath);
    const retry = await post(office, confirmPath, commands[0], staff);
    expect(await retry.json()).toEqual(receipt);
    expect(await facts(page)).toEqual(final);
});

test('staff recovers a first SAP outcome, replaces it, and voids the current notice without rewriting history', async ({ page }) => {
    const { base, outcomes, decision, ids } = await prepareSapNotice(page, false, true, false);
    const before = await facts(page);
    const staff = { 'X-Fictional-Staff': '1' };
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Satisfactory academic progress');
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('SAP decisions and notices').click();
    await button('Record SAP outcome').click();
    await expectDirectoryRestriction(drawer);
    await drawer.getByLabel('Current SAP assessment', { exact: true }).selectOption(decision.assessment_id);
    await drawer.getByLabel('Covered payment period', { exact: true }).selectOption(ids.target_term);
    await drawer.getByLabel('Documented prior SAP position', { exact: true }).selectOption('first_evaluation');
    await drawer.getByLabel('Prior-position evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.PRIOR');
    await drawer.getByLabel('Grant a single payment-period warning', { exact: false }).check();
    await drawer.getByLabel('I verified the policy applies', { exact: false }).check();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private warning evidence.');
    await button('Review outcome action').click();
    const confirmPath = outcomes + 'confirm/';
    const commands = [], receipts = [];
    await office.route('**' + confirmPath, async route => {
        const input = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        commands.push(input);
        if (commands.length === 2) {
            expect(input).toEqual(commands[0]);
            return route.continue();
        }
        const accepted = await route.fetch();
        expect(accepted.status()).toBe(200);
        receipts.push(await accepted.json());
        if (commands.length === 1) return route.abort('failed');
        if (input.kind === 'void') await office.route('**' + outcomes + input.id + '/',
            read => read.fulfill({ status: 409, json: { error: 'Fictional current outcome read conflict.' } }), { times: 1 });
        return route.fulfill({ response: accepted });
    });
    await button('Confirm outcome action').click();
    await expect(button('Retry original request')).toBeEnabled();
    await expect(drawer.getByLabel('Prior-position evidence reference')).toBeDisabled();
    await office.keyboard.press('Escape');
    await expect(button('Retry original request')).toBeVisible();
    await button('Retry original request').press('Enter');
    await expect(drawer).toContainText('One-period financial aid warning');
    const recordPath = base + receipts[0].id + '/';
    const original = await (await page.request.get(recordPath)).json();

    await button('Review the next or corrected outcome').click();
    await expect(drawer.getByLabel('Current SAP assessment', { exact: true })).toHaveValue(decision.assessment_id);
    await drawer.getByLabel('I verified the policy applies', { exact: false }).check();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional reviewed replacement.');
    await button('Review outcome action').click();
    await button('Confirm outcome action').click();
    await expect(drawer).toContainText('SAP requirement not met');
    await button('Void mistaken outcome').click();
    await drawer.getByLabel('Private staff reason', { exact: true }).fill('Fictional private void evidence.');
    await button('Review outcome action').click();
    await button('Confirm outcome action').click();
    await expect(button('Retry current SAP decision')).toBeEnabled();
    await button('Retry current SAP decision').press('Enter');
    await expect(drawer).toContainText('Voided SAP outcome');
    expect(commands).toHaveLength(4);

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Satisfactory academic progress', exact: true }).click();
    const modal = page.getByRole('dialog');
    await modal.getByRole('button', { name: 'SAP decisions and notices', exact: true }).click();
    await modal.getByRole('button', { name: 'View outcome and notice', exact: true }).click();
    await expect(modal.getByRole('heading', { name: 'Voided SAP outcome', exact: true })).toBeVisible();
    await modal.getByText('Retained outcome and notice history', { exact: true }).press('Enter');
    await expect(modal.getByText('One-period financial aid warning', { exact: true })).toBeVisible();
    await expect(modal).not.toContainText(/FICTIONAL\.PRIVATE|private void evidence|private warning evidence/);
    await expect(modal.getByRole('button', { name: 'Acknowledge this notice', exact: true })).toHaveCount(0);
    const fetched = await page.request.get(recordPath);
    expect(fetched.headers()['cache-control']).toContain('no-store');
    const terminal = await fetched.json();
    expect(terminal.history[0]).toEqual(original.history[0]);
    expect(terminal.history.map(item => item.kind)).toEqual(['decision', 'decision', 'void']);
    const after = await facts(page);
    expect(after).toEqual({ ...before, events: before.events + 3, history_digest: after.history_digest });
    await office.unroute('**' + confirmPath);
    for (const [command, receipt] of [[commands[0], receipts[0]], [commands[2], receipts[1]], [commands[3], receipts[2]]]) {
        const retry = await post(office, confirmPath, command, staff);
        expect(retry.status()).toBe(200);
        expect(await retry.json()).toEqual(receipt);
    }
    expect(await facts(page)).toEqual(after);
});

test('registrar recovers a saved section change and inspects each exact attempt independently', async ({ page }) => {
    const ids = await start(page, '?registration_change=1&staff_drop_plan=1');
    await page.goto('/portal/student/registration/');
    const selection = { student_id: ids.student, section_id: ids.section };
    const reviewed = await post(page, '/portal/api/registration/review/', selection);
    expect(reviewed.status()).toBe(200);
    const { operation_id, revision, review_token } = await reviewed.json();
    expect((await post(page, '/portal/api/register/', { ...selection, operation_id, revision, review_token })).status()).toBe(200);
    const original = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    await office.goto('/admin/');
    await office.locator('.workspace-nav-link[data-workspace="students"]').click();
    await office.locator('#directory-search').fill('Browser Student');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Change section').click();
    await button(`Review ${ids.replacement_section_code}`).click();
    let receipt, proof, writes = 0;
    const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
    await office.route('**/sis/section-changes/commit/', async route => {
        if (++writes === 1) {
            proof = payload(route.request());
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            receipt = await accepted.json();
            return route.abort('failed');
        }
        expect(payload(route.request())).toEqual(proof);
        return route.continue();
    });
    await button('Confirm section change').click();
    await expect(button('Retry original request')).toBeVisible();
    const lookup = `/sis/students/${ids.student}/section-change-receipts/${receipt.change_id}/`;
    const checkReply = office.waitForResponse(response => new URL(response.url()).pathname === lookup);
    await button('Check saved section change').press('Enter');
    const originalReceipt = await checkReply;
    expect(originalReceipt.request().method()).toBe('GET');
    expect(originalReceipt.status()).toBe(200);
    expect(await originalReceipt.json()).toEqual(receipt);
    await expect(drawer).toContainText('The original registration and replacement were saved together.');
    const charges = drawer.getByRole('region', { name: 'Charge outcome at the original section change' });
    async function expectOriginalCharges() {
        await expect(drawer).toContainText('Original registration carried 3 academic credits. Replacement carried 3.');
        for (const line of [
            'Original course-charge credit: $100.00',
            'Replacement charges: $150.00',
            'Account change: $50.00',
            'This section change did not issue a cash refund.',
        ]) await expect(charges).toContainText(line);
    }
    await expectOriginalCharges();
    const changed = await facts(page);
    expect(receipt.removed_enrollment_id).toBe(original.enrollment_id);
    const outcome = await page.request.get(`/portal/api/students/${ids.student}/enrollment-outcomes/${receipt.enrollment_id}/`);
    expect(outcome.status()).toBe(200);
    expect(await outcome.json()).toMatchObject({
        enrollment_id: receipt.enrollment_id, section_code: ids.replacement_section_code, status: 'registered',
    });
    expect(changed).toMatchObject({ credits: 1, balance_minor: 15000 });
    const reads = [];
    await office.route(`**/sis/students/${ids.student}/registration-history/`, route => {
        reads.push(payload(route.request()));
        return reads.length === 1 ? route.fulfill({ status: 409, json: { error: 'Fictional history outage.' } }) : route.continue();
    });
    const removed = button('View removed enrollment history');
    const replacement = button('View replacement enrollment history');
    await removed.press('Enter');
    await button('Retry registration history page').press('Enter');
    await expect(drawer).toContainText(`Enrollment reference: ${receipt.removed_enrollment_id}`);
    await expect(drawer).toContainText('Early drop');
    await expect(drawer).not.toContainText(receipt.enrollment_id);
    await expect(button('Find enrollment in history')).toHaveCount(0);
    await button('Back to saved section change').press('Enter');
    await expect(removed).toBeFocused();
    await expect(drawer).toContainText(receipt.change_id);
    await replacement.press('Enter');
    await expect(drawer).toContainText(`Enrollment reference: ${receipt.enrollment_id}`);
    await expect(drawer).not.toContainText(receipt.removed_enrollment_id);
    await expect(drawer).not.toContainText('Early drop');
    await button('Back to saved section change').press('Enter');
    await expect(replacement).toBeFocused();
    expect(reads).toEqual([
        { enrollment_id: receipt.removed_enrollment_id },
        { enrollment_id: receipt.removed_enrollment_id },
        { enrollment_id: receipt.enrollment_id },
    ]);
    expect(await facts(page)).toEqual(changed);
    const dropReview = await post(page, '/portal/api/drop-review/', {
        student_id: ids.student, section_id: ids.replacement_section, enrollment_id: receipt.enrollment_id,
    });
    expect(dropReview.status()).toBe(200);
    const drop = await dropReview.json();
    expect(drop.enrollment_id).toBe(receipt.enrollment_id);
    const laterDrop = await post(page, '/portal/api/drop/', Object.fromEntries(
        ['student_id', 'section_id', 'enrollment_id', 'version', 'operation_id', 'revision', 'effective_on'].map(key => [key, drop[key]])
    ));
    expect(laterDrop.status()).toBe(200);
    const later = await facts(page);
    expect(later).toMatchObject({ credits: 0, balance_minor: 0 });
    const staff = { 'X-Fictional-Staff': '1', Accept: 'application/json' };
    expect((await page.request.get(lookup, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    const wrongStudent = lookup.replace(ids.student, ids.section);
    const foreign = await office.request.get(wrongStudent, { headers: staff });
    const unknown = await office.request.get(lookup.replace(receipt.change_id, ids.section), { headers: staff });
    expect(foreign.status()).toBe(404);
    expect(unknown.status()).toBe(404);
    expect(await foreign.json()).toEqual(await unknown.json());
    await office.reload();
    await office.locator('.workspace-nav-link[data-workspace="students"]').click();
    await office.locator('#directory-search').fill('Browser Student');
    await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await button('Find saved section change').click();
    const search = drawer.getByLabel('Section change reference', { exact: true });
    await search.fill(receipt.change_id);
    let lookups = 0;
    await office.route('**' + lookup, route => ++lookups === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable receipt.' } }) : route.continue());
    await button('Check saved section change').press('Enter');
    await expect(drawer.getByRole('alert')).toBeFocused();
    await expect(search).toHaveValue(receipt.change_id);
    const recovered = office.waitForResponse(response => new URL(response.url()).pathname === lookup);
    await button('Check saved section change').press('Enter');
    const response = await recovered;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toEqual(receipt);
    await expect(drawer.getByRole('status').filter({ hasText: 'The original registration and replacement were saved together.' })).toBeFocused();
    await expectOriginalCharges();
    await replacement.press('Enter');
    await expect(drawer).toContainText(`Enrollment reference: ${receipt.enrollment_id}`);
    await expect(drawer).toContainText('Early drop');
    await expect(charges).toHaveCount(0);
    await button('Back to saved section change').press('Enter');
    await expect(replacement).toBeFocused();
    await expectOriginalCharges();
    await office.setViewportSize({ width: 320, height: 800 });
    await office.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect(await charges.evaluate(panel => panel.scrollWidth <= panel.clientWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page: office }).include('#drawer-body')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(lookups).toBe(2);
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(later);
});

test('a student can use the pre-confirmation section change reference after losing the entire tab', async ({ page }) => {
    const ids = await start(page, '?registration_change=1');
    await page.goto('/portal/student/registration/');
    const selection = { student_id: ids.student, section_id: ids.section };
    const original = await post(page, '/portal/api/registration/review/', selection);
    expect(original.status()).toBe(200);
    const { operation_id, revision, review_token } = await original.json();
    expect((await post(page, '/portal/api/register/', { ...selection, operation_id, revision, review_token })).status()).toBe(200);
    const changing = await page.context().newPage();
    await changing.goto('/portal/student/registration/');
    await changing.getByRole('button', { name: 'Change section', exact: true }).click();
    const reviewed = changing.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/section-changes/review/');
    await changing.getByRole('button', { name: `Review ${ids.replacement_section_code}`, exact: true }).click();
    const review = await (await reviewed).json();
    const referencePanel = changing.getByRole('region', { name: 'Section change reference' });
    await expect(referencePanel).toContainText('A reference by itself does not mean the change was saved.');
    const reference = await referencePanel.locator('code').textContent();
    expect(reference).toBe(review.operation_id);
    await expect(changing.getByRole('dialog')).not.toContainText(review.review_token);
    const receiptPath = `/portal/api/students/${ids.student}/section-change-receipts/${reference}/`;
    const headers = { Accept: 'application/json' };
    expect((await page.request.get(receiptPath, { headers })).status()).toBe(404);
    let accepted;
    await changing.route('**/portal/api/section-changes/commit/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(command.operation_id).toBe(reference);
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        accepted = await response.json();
        await route.abort('failed');
    });
    await changing.getByRole('button', { name: 'Confirm section change', exact: true }).click();
    await expect(changing.getByRole('button', { name: 'Retry original request', exact: true })).toBeVisible();
    await changing.close();
    await page.reload();
    await page.getByText('Find your saved section change', { exact: true }).press('Enter');
    await page.getByLabel('Section change reference', { exact: true }).fill(reference);
    const read = page.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await page.getByRole('button', { name: 'Check saved section change', exact: true }).press('Enter');
    const recovered = await read;
    expect(recovered.request().method()).toBe('GET');
    expect(await recovered.json()).toEqual(accepted);
    await expect(page.locator('[data-enrollment-receipt]')).toContainText(reference);
    expect(await facts(page)).toMatchObject({ credits: 1, balance_minor: 15000 });
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
});

test('owner withdrawal receipt recovery retains the original grade and charge outcome', async ({ page }) => {
    const ids = await start(page, '?registration=withdrawal');
    await register(page);
    const original = await facts(page);
    expect((await page.request.post('/fixture/advance/?phase=withdrawal')).status()).toBe(200);
    await page.reload();
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const referencePanel = page.getByRole('region', { name: 'Drop or withdrawal reference' });
    const reference = await referencePanel.locator('code').textContent();
    await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    const withdrawn = await facts(page);
    expect(withdrawn.balance_minor).toBe(original.balance_minor);
    await page.reload();
    await page.getByText('Find your saved course drop or withdrawal', { exact: true }).press('Enter');
    await page.getByLabel('Drop or withdrawal reference', { exact: true }).fill(reference);
    await page.getByRole('button', { name: 'Check saved drop or withdrawal', exact: true }).press('Enter');
    const confirmation = page.locator('[data-enrollment-receipt]');
    await expect(confirmation).toContainText('Your course stays on your record with grade W and zero earned credits.');
    await expect(confirmation).toContainText('The withdrawal did not reverse a course charge.');
    const current = page.waitForResponse(response => new URL(response.url()).pathname
        === `/portal/api/students/${ids.student}/enrollment-outcomes/${original.enrollment_id}/`);
    await confirmation.getByRole('button', { name: 'View dropped or withdrawn enrollment status', exact: true }).press('Enter');
    expect(await (await current).json()).toMatchObject({ enrollment_id: original.enrollment_id, status: 'withdrawn' });
    expect(await facts(page)).toEqual(withdrawn);
});

test('registrar schedule recovery checks the saved group and reopens each exact history after a later drop', async ({ page }) => {
    const ids = await start(page, '?progress_registration=1&staff_drop_plan=1');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    async function studentRecord() {
        await office.goto('/admin/');
        await office.locator('.workspace-nav-link[data-workspace="students"]').click();
        await office.locator('#directory-search').fill('Browser Student');
        await office.locator('#directory-search').press('Enter');
        await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    }
    await studentRecord();
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Plan registration').click();
    const select = drawer.getByRole('combobox', { name: 'Add a course section', exact: true });
    for (const section of [ids.section, ids.planning_section]) {
        await select.selectOption(section);
        await button('Add section').click();
    }
    await button('Review schedule').click();
    const reference = await drawer.getByRole('region', { name: 'Schedule reference' }).locator('code').textContent();
    const path = `/sis/students/${ids.student}/schedule-receipts/${reference}/`;
    const staff = { Accept: 'application/json', 'X-Fictional-Staff': '1' };
    expect((await office.request.get(path, { headers: staff })).status()).toBe(404);
    let writes = 0, receipt;
    await office.route('**/sis/registration-plans/commit/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        receipt = await response.json();
        await route.abort('failed');
    });
    await button('Confirm schedule').click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'The schedule confirmation outcome is uncertain.' })).toBeFocused();
    expect(receipt.plan_id).toBe(reference);
    const inPlace = office.waitForResponse(response => new URL(response.url()).pathname === path);
    await button('Check saved schedule').press('Enter');
    const accepted = await inPlace;
    expect(accepted.request().method()).toBe('GET');
    expect(await accepted.json()).toEqual(receipt);
    await expect(drawer.getByRole('status').filter({ hasText: 'Saved schedule confirmation.' })).toBeFocused();
    expect((await page.request.get(path, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    expect((await office.request.get(path.replace(ids.student, ids.section), { headers: staff })).status()).toBe(404);
    expect(await facts(page)).toMatchObject({ credits: 2, balance_minor: 20000 });
    await page.goto('/portal/student/registration/');
    const first = receipt.registrations[0];
    const dropReview = await post(page, '/portal/api/drop-review/', {
        student_id: ids.student, section_id: first.section_id, enrollment_id: first.enrollment_id,
    });
    expect(dropReview.status()).toBe(200);
    const drop = await dropReview.json();
    expect(drop.enrollment_id).toBe(first.enrollment_id);
    expect((await post(page, '/portal/api/drop/', Object.fromEntries(
        ['student_id', 'section_id', 'enrollment_id', 'version', 'operation_id', 'revision', 'effective_on'].map(key => [key, drop[key]])
    ))).status()).toBe(200);
    const later = await facts(page);
    expect(later).toMatchObject({ credits: 1, balance_minor: 10000 });
    await studentRecord();
    await button('Find saved schedule').click();
    const field = drawer.getByLabel('Schedule reference', { exact: true });
    await field.fill(reference);
    let reads = 0;
    await office.route('**' + path, route => ++reads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable schedule.' } }) : route.continue());
    await button('Check saved schedule').press('Enter');
    await expect(drawer.getByRole('alert')).toBeFocused();
    await expect(field).toHaveValue(reference);
    const recovered = office.waitForResponse(response => new URL(response.url()).pathname === path);
    await button('Check saved schedule').press('Enter');
    const saved = await recovered;
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(saved.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await saved.json()).toEqual(receipt);
    for (const [index, row] of receipt.registrations.entries()) {
        const action = button(`View registration history for section ${index + 1}`);
        await action.press('Enter');
        await expect(drawer.locator(`[data-enrollment-history="${row.enrollment_id}"]`)).toBeFocused();
        await expect(drawer.locator('[data-enrollment-history]')).toHaveCount(1);
        if (row.enrollment_id === first.enrollment_id) await expect(drawer).toContainText('Early drop');
        else await expect(drawer).not.toContainText('Early drop');
        await button('Back to saved schedule').press('Enter');
        await expect(action).toBeFocused();
    }
    await reopenRegistrationBatch(office, reference);
    const lookup = button('View registration history for section 1');
    await lookup.press('Enter');
    await expect(drawer.locator(`[data-enrollment-history="${receipt.registrations[0].enrollment_id}"]`)).toBeFocused();
    await button('Back to saved schedule').press('Enter');
    await expect(lookup).toBeFocused();
    await button('Back to registration').press('Enter');
    await expect(drawer.getByRole('combobox', { name: /^Course section/ })).toBeVisible();
    expect(reads).toBe(2);
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(later);
});

test('registrar single-course registration recovers an interrupted confirmation and reopens its exact history', async ({ page }) => {
    const ids = await start(page, '?staff_drop_plan=1');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    async function studentRecord() {
        await office.goto('/admin/');
        await office.locator('.workspace-nav-link[data-workspace="students"]').click();
        await office.locator('#directory-search').fill('Browser Student');
        await office.locator('#directory-search').press('Enter');
        await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    }
    await studentRecord();
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await button('Register for a section').click();
    await drawer.getByRole('combobox', { name: 'Course section', exact: true }).selectOption(ids.section);
    await button('Review registration').click();
    const reference = await drawer.getByRole('region', { name: 'Registration reference' }).locator('code').textContent();
    const path = `/sis/students/${ids.student}/registration-receipts/${reference}/`;
    const staff = { Accept: 'application/json', 'X-Fictional-Staff': '1' };
    expect((await office.request.get(path, { headers: staff })).status()).toBe(404);
    let writes = 0, receipt;
    await office.route('**/sis/registrations/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(201);
        receipt = await response.json();
        await route.abort('failed');
    });
    await button('Confirm registration').click();
    await expect(button('Retry original request')).toBeEnabled();
    await expect(button('Refresh review')).toBeDisabled();
    expect(receipt.batch_id).toBe(reference);
    const check = button('Check saved registration');
    await office.route('**' + path, route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    await check.press('Enter');
    await expect(drawer.getByRole('alert').filter({ hasText: 'The saved registration could not be verified yet.' })).toBeFocused();
    await expect(button('Retry original request')).toBeEnabled();
    const accepted = office.waitForResponse(response => new URL(response.url()).pathname === path);
    await check.press('Enter');
    const saved = await accepted;
    expect(saved.request().method()).toBe('GET');
    const { id, status, ...stored } = receipt;
    expect(await saved.json()).toEqual(stored);
    await expect(drawer.getByRole('status').filter({ hasText: 'The original confirmation created this enrollment.' })).toBeFocused();
    expect((await page.request.get(path, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    expect((await office.request.get(path.replace(ids.student, ids.section), { headers: staff })).status()).toBe(404);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    const later = await facts(page);
    expect(later).toMatchObject({ credits: 0, balance_minor: 0 });
    await studentRecord();
    await button('Find saved course registration').click();
    const field = drawer.getByLabel('Registration reference', { exact: true });
    await field.fill(reference);
    let reads = 0;
    await office.route('**' + path, route => ++reads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable receipt.' } }) : route.continue());
    await check.press('Enter');
    await expect(drawer.getByRole('alert')).toBeFocused();
    await expect(field).toHaveValue(reference);
    const recovered = office.waitForResponse(response => new URL(response.url()).pathname === path);
    await check.press('Enter');
    const response = await recovered;
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toEqual(stored);
    const action = button('View saved enrollment history');
    await action.press('Enter');
    await expect(drawer.locator(`[data-enrollment-history="${id}"]`)).toBeFocused();
    await expect(drawer).toContainText('Early drop');
    await button('Back to saved course registration').press('Enter');
    await expect(action).toBeFocused();
    expect(writes).toBe(1);
    expect(reads).toBe(2);
    expect(await facts(page)).toEqual(later);
});

test('a registrar opens each exact enrollment history from a recovered batch registration', async ({ page }) => {
    const ids = await start(page, '?registration=batch');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    async function openGroup() {
        await office.goto('/admin/');
        await office.locator('.workspace-nav-link[data-workspace="registration"]').click();
        await office.getByRole('button', { name: 'Register a group', exact: true }).click();
    }
    await openGroup();
    await drawer.getByRole('combobox', { name: /^Course section/ }).selectOption(ids.section);
    for (const student of [ids.student, ids.occupant_student]) {
        await drawer.getByRole('combobox', { name: /^Find a student/ }).selectOption(student);
        await button('Add student to group').click();
    }
    async function checkPrivacy(expected = null, selection = false, numbered = false) {
        const checks = drawer.getByRole('button', { name: /^Check directory privacy for / });
        await expect(checks).toHaveCount(2);
        const read = office.waitForResponse(response => response.url().endsWith('/directory-privacy/'));
        await checks.first().press('Enter');
        const response = await read;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        const data = await response.json();
        expect([ids.student, ids.occupant_student]).toContain(data.student_id);
        if (expected) expect(data.student_id).toBe(expected);
        const label = numbered ? 'student 1' : selection ? data.name + ' · ' + data.institutional_id : data.name;
        await expect(checks.first()).toHaveAccessibleName('Check directory privacy for ' + label);
        await expect(drawer.getByRole('region', { name: 'Student directory privacy' })).toContainText(data.institutional_id);
        await button('Close privacy notice').press('Enter');
        await expect(checks.first()).toBeFocused();
    }
    await checkPrivacy(ids.student, true);
    await button('Review selected group').click();
    const reference = await drawer.locator('.registration-reference code').textContent();
    await checkPrivacy();
    await expect(drawer.locator('.registration-reference code')).toHaveText(reference);
    let writes = 0, receipt;
    await office.route('**/sis/registration-batches/commit/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        receipt = await response.json();
        return route.abort('failed');
    });
    await button('Confirm group registration').click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'The batch outcome is uncertain.' })).toBeFocused();
    await expect(button('Change selection')).toBeDisabled();
    await expect(button('Refresh review')).toBeDisabled();
    await office.keyboard.press('Escape');
    await expect(office.locator('#record-drawer')).toBeVisible();
    const path = `/sis/registration-batches/${reference}/`;
    await office.route('**' + path, route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    await button('Check batch receipt').press('Enter');
    await expect(drawer.getByRole('alert').filter({ hasText: 'No completed receipt exists yet.' })).toBeFocused();
    await expect(button('Retry original batch')).toBeEnabled();
    await expect(button('Change selection')).toBeDisabled();
    const recovered = office.waitForResponse(response => new URL(response.url()).pathname === path);
    await button('Check batch receipt').click();
    const originalReceipt = await recovered;
    expect(originalReceipt.request().method()).toBe('GET');
    expect(await originalReceipt.json()).toEqual(receipt);
    expect(receipt).toMatchObject({ batch_id: reference, created: 1, existing: 1 });
    await expect(drawer.getByRole('status').filter({ hasText: 'Saved registration batch.' })).toBeFocused();
    await checkPrivacy(receipt.registrations[0].student_id);
    const registered = await facts(page);
    const original = receipt.registrations.find(row => row.student_id === ids.student);
    expect(registered.enrollment_id).toBe(original.enrollment_id);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    const later = await facts(page);
    expect(later).toMatchObject({ credits: registered.credits - 1, balance_minor: 0 });
    await openGroup();
    await button('Find a completed batch').click();
    await drawer.getByLabel('Batch reference', { exact: false }).fill(reference);
    const receiptRead = office.waitForResponse(response => new URL(response.url()).pathname === path);
    await button('Check completed batch').click();
    const saved = await receiptRead;
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(await saved.json()).toEqual(receipt);
    await checkPrivacy(receipt.registrations[0].student_id, false, true);
    for (const [index, row] of receipt.registrations.entries()) {
        const action = button(`View enrollment history for student ${index + 1}`);
        const historyPath = `/sis/students/${row.student_id}/registration-history/`;
        if (index === 0) {
            await office.route('**' + historyPath, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
        }
        const historyRead = office.waitForRequest(req => new URL(req.url()).pathname === historyPath);
        await action.press('Enter');
        const payload = JSON.parse(new URLSearchParams((await historyRead).postData()).get('_workspace_json'));
        expect(payload).toEqual({ enrollment_id: row.enrollment_id });
        if (index === 0) {
            await expect(drawer.getByRole('alert')).toBeFocused();
            await button('Retry registration history page').press('Enter');
        }
        await expect(drawer.locator(`[data-enrollment-history="${row.enrollment_id}"]`)).toBeFocused();
        await expect(drawer.locator('[data-enrollment-history]')).toHaveCount(1);
        if (row.student_id === ids.student) await expect(drawer).toContainText('Early drop');
        else await expect(drawer).not.toContainText('Early drop');
        await button('Back to saved registration batch').press('Enter');
        await expect(action).toBeFocused();
    }
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(later);
});

test('grouped drop refresh keeps only unchanged registrations selected after a new enrollment', async ({ page }) => {
    test.setTimeout(150000);
    const { ids } = await registerDropPair(page);
    const group = page.locator('.registration-drops');
    const button = name => group.getByRole('button', { name, exact: true });
    const choices = group.getByRole('checkbox');
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await expect(choices).toHaveCount(2);
    for (const choice of await choices.all()) await choice.check();

    const other = await page.context().newPage();
    await other.goto('/portal/student/registration/');
    const single = other.waitForResponse(response => response.url().endsWith('/portal/api/drop-review/'));
    await other.getByRole('button', { name: 'Drop / withdraw', exact: true }).first().click();
    const original = await (await single).json();
    await other.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(other.getByRole('dialog')).toBeHidden();
    await other.locator('.campus-course-card').filter({ hasText: 'Section ' + original.section_code }).getByRole('button', { name: 'Review & register', exact: true }).click();
    await other.getByLabel('Program pursuit for this registration', { exact: true }).selectOption(ids.target_pursuit);
    await other.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(other.getByRole('dialog')).toBeHidden();
    const before = await facts(page);
    expect(before).toMatchObject({ credits: 2, balance_minor: 20000 });

    const attempt = async status => {
        const pending = page.waitForResponse(response => response.url().endsWith('/portal/api/drop-plan/review/'));
        await button('Review selected drops').press('Enter');
        const response = await pending;
        expect(response.status()).toBe(status);
        expect(response.headers()['cache-control']).toContain('no-store');
        return JSON.parse(new URLSearchParams(response.request().postData()).get('_workspace_json')).enrollment_ids;
    };
    const first = await attempt(409);
    expect(first[original.section_id]).toBe(original.enrollment_id);
    await expect(button('Confirm selected drops')).toHaveCount(0);
    await button('Refresh drop choices').press('Enter');
    await expect(group.getByRole('alert').filter({ hasText: 'A selected registration changed' })).toBeFocused();
    const replacement = group.locator('#drop-course-' + original.section_id);
    await expect(replacement).not.toBeChecked();
    await expect(group.locator('input:checked')).toHaveCount(1);
    await replacement.check();
    const next = await attempt(200);
    expect(next[original.section_id]).not.toBe(original.enrollment_id);
    expect(next).toEqual({ ...first, [original.section_id]: next[original.section_id] });
    await expect(button('Confirm selected drops')).toBeEnabled();
    expect(await facts(page)).toEqual(before);
});

test('term billing recovers an interrupted posting and reopens the original receipt without applying later fees', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?registration=batch');
    expect((await page.request.post('/fixture/account-authority/?restore=1')).status()).toBe(200);
    const staff = { 'X-Fictional-Staff': '1', Accept: 'application/json' };
    async function office() {
        const tab = await page.context().newPage();
        await tab.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
        await tab.goto('/admin/workspace/accounts/');
        await tab.locator('#directory-tabs [data-workspace="billing"]').click();
        await workspaceTool(tab, 'Review student bills');
        await expect(tab.locator('#record-drawer.show').getByLabel('Billing term')).toBeVisible();
        return tab;
    }
    async function fee(tab, minor) {
        const reference = await tab.request.get('/sis/ui/operation-id/', { headers: staff });
        expect(reference.status()).toBe(200);
        const rule = await post(tab, '/sis/billing-rules/', {
            operation_id: (await reference.json()).id, term_id: ids.term, pricing_basis: 'term',
            kind: 'fee', amount_minor: minor, currency: 'USD', name: 'Fictional term fee ' + minor,
            reason: 'Fictional approved term billing test.',
        }, staff);
        expect(rule.status()).toBe(201);
    }
    const tab = await office();
    await fee(tab, 1250);
    const drawer = tab.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await drawer.getByLabel('Billing term').selectOption(ids.term);
    const search = drawer.getByLabel('Search students options');
    await search.fill('Fictional');
    await search.press('Enter');
    for (const student of [ids.student, ids.occupant_student]) {
        await drawer.getByLabel('Find a student', { exact: false }).selectOption(student);
        await button('Add student to batch').click();
    }
    const reason = drawer.getByLabel('Reason for billing');
    await reason.fill('Fictional reviewed charges for two students.');
    await drawer.getByRole('button', { name: /^Check directory privacy for / }).first().press('Enter');
    await expect(drawer.getByRole('region', { name: 'Student directory privacy' })).toContainText('Fictional Browser Student');
    await button('Close privacy notice').press('Enter');
    await expect(reason).toHaveValue('Fictional reviewed charges for two students.');
    await button('Review selected bills').click();
    const reference = await drawer.locator('code').textContent();
    const path = '/sis/billing-batches/receipts/' + reference + '/';
    expect((await tab.request.get(path, { headers: staff })).status()).toBe(404);
    let writes = 0, original;
    await tab.route('**/sis/billing-batches/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        original = await response.json();
        await route.abort('failed');
    });
    await button('Confirm reviewed charges').click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'billing outcome is uncertain' })).toBeFocused();
    await expect(reason).toBeDisabled();
    await tab.keyboard.press('Escape');
    await expect(tab.locator('#record-drawer')).toBeVisible();
    await button('Check saved billing batch').press('Enter');
    await expect(drawer).toContainText('2 charges posted. 1 account opened.');
    expect(writes).toBe(1);
    expect(original).toMatchObject({ batch_id: reference, posted: 2, totals: [{ currency: 'USD', minor: 2500 }] });
    const first = await facts(page);
    expect(first.balance_minor).toBe(1250);
    await fee(tab, 700);
    await tab.close();
    const fresh = await office();
    const receipt = fresh.locator('#drawer-body');
    await receipt.getByText('Find a saved billing batch', { exact: true }).press('Enter');
    await receipt.getByLabel('Billing batch reference', { exact: true }).fill(reference.toLowerCase());
    const read = fresh.waitForResponse(response => new URL(response.url()).pathname === path);
    await receipt.getByRole('button', { name: 'Check saved billing batch', exact: true }).press('Enter');
    const response = await read;
    expect(response.request().method()).toBe('GET');
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toEqual(original);
    await expect(receipt).toContainText('$25.00');
    await expect(receipt.getByRole('button', { name: /^Open account for student / })).toHaveCount(2);
    const index = original.students.findIndex(row => row.student_id === ids.student);
    expect(index).toBeGreaterThanOrEqual(0);
    await receipt.getByRole('button', { name: 'Open account for student ' + (index + 1), exact: true }).press('Enter');
    await expect(receipt).toContainText('Balance: $12.50');
    expect((await page.request.get(path, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('12.50');
    expect((await facts(page)).balance_minor).toBe(first.balance_minor);
    expect((await page.request.post('/fixture/account-authority/')).status()).toBe(200);
    expect((await fresh.request.get(path, { headers: staff })).status()).toBe(403);
});

test('a billing rule survives an interrupted save and a failed retirement refresh without changing earlier student charges', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?registration=batch');
    expect((await page.request.post('/fixture/account-authority/?restore=1')).status()).toBe(200);
    const tab = await page.context().newPage();
    const staff = { 'X-Fictional-Staff': '1' };
    await tab.setExtraHTTPHeaders(staff);
    await tab.goto('/admin/workspace/accounts/');
    await tab.locator('#directory-tabs [data-workspace="billing"]').click();
    await tab.getByRole('button', { name: 'Define a billing rule', exact: true }).click();
    const drawer = tab.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await drawer.getByRole('combobox', { name: /^Term/ }).selectOption(ids.term);
    await drawer.getByLabel('Rule name').fill('Fictional course materials fee');
    await drawer.getByRole('combobox', { name: /^Type/ }).selectOption('fee');
    const amount = drawer.getByLabel('Amount per term', { exact: false });
    await amount.fill('3.75');
    await drawer.getByLabel('Reason for billing rule').fill('Fictional approved fee.');
    const reference = await drawer.locator('code').textContent();
    const path = '/sis/billing-rules/' + reference + '/';
    let creates = 0, retires = 0;
    await tab.route('**/sis/billing-rules/', async route => {
        creates++;
        const response = await route.fetch();
        expect(response.status()).toBe(201);
        await route.abort();
    });
    await button('Save and continue').click();
    await expect(button('Check saved billing rule')).toBeVisible();
    await expect(amount).toBeDisabled();
    await tab.keyboard.press('Escape');
    await expect(amount).toBeVisible();
    await button('Check saved billing rule').press('Enter');
    await expect(drawer).toContainText('3.75 USD');
    const review = async student => {
        const response = await post(tab, '/sis/billing-batches/review/', {
            term_id: ids.term, students: [{ student_id: student }], reason: 'Fictional billing verification.',
        }, staff);
        expect(response.status()).toBe(200);
        return response.json();
    };
    const before = await review(ids.student);
    expect(before.new_charges).toBe(1);
    const confirmation = await post(tab, '/sis/billing-batches/', { review_token: before.review_token }, staff);
    expect(confirmation.status()).toBe(200);
    expect((await facts(page)).balance_minor).toBe(375);
    await button('Retire billing rule').click();
    const reason = drawer.getByLabel('Reason for rule retirement');
    await reason.fill('Fictional end of fee.');
    await tab.route('**' + path + 'retire/', route => { retires++; return route.continue(); });
    await tab.route('**' + path, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await button('Confirm rule retirement').click();
    await expect(button('Reload saved billing rule')).toBeVisible();
    await expect(reason).toBeDisabled();
    await button('Reload saved billing rule').press('Enter');
    await expect(drawer).toContainText('Retired');
    await expect(button('Retire billing rule')).toHaveCount(0);
    expect([creates, retires]).toEqual([1, 1]);
    expect((await review(ids.occupant_student)).new_charges).toBe(0);
    expect((await facts(page)).balance_minor).toBe(375);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('3.75');
});

test('campus updates open only the current published article without the broader student overview', async ({ page }) => {
    await start(page, '?campus_news=1');
    const paths = [];
    page.on('request', request => paths.push(new URL(request.url()).pathname));
    const base = '/portal/api/campus-news/';
    const first = page.waitForResponse('**' + base);
    await page.goto('/portal/student/updates/');
    const response = await first;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const context = await response.json();
    expect(context.items).toHaveLength(1);
    expect(Object.keys(context.items[0]).sort()).toEqual(['code', 'excerpt', 'id', 'title']);
    expect(JSON.stringify(context)).not.toContain('Fictional office hours have changed.');
    const path = base + context.items[0].code + '/';
    const opened = page.waitForResponse('**' + path);
    await page.getByRole('button', { name: 'Read update', exact: true }).press('Enter');
    const detail = await opened;
    expect(detail.status()).toBe(200);
    expect(detail.request().headers()['x-profile-person']).toBe(context.person_id);
    expect(detail.headers()['cache-control']).toContain('no-store');
    expect(detail.headers()['phpdebugbar-id']).toBeUndefined();
    await expect(page.getByRole('dialog')).toContainText('Fictional office hours have changed.');
    await expect(page.locator("#campus-dialog")).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(page.locator('.campus-article-body')).toHaveCount(0);
    const denied = await page.request.get(path, { headers: { 'X-Profile-Person': context.items[0].id, Accept: 'application/json' } });
    expect(denied.status()).toBe(403);
    expect(await denied.text()).not.toContain('Fictional office hours');
    expect(paths).not.toContain('/portal/api/me/');
    const home = page.waitForResponse('**/portal/api/me/');
    await page.goto('/portal/student/');
    const overview = await (await home).json();
    expect(Object.keys(overview).sort()).toEqual(['contact', 'person', 'students']);
    expect(Object.keys(overview.contact)).toEqual(['preferred_name']);
    expect(Object.keys(overview.students[0])).toEqual(['id']);
    await page.getByRole('button', { name: 'Fictional campus reminder' }).press('Enter');
    await expect(page.getByRole('dialog')).toContainText('Fictional office hours have changed.');
    await expect(page.locator("#campus-dialog")).toBeFocused();
});

test('1098-T confirmations reopen privately by reference after interrupted owner and office actions', async ({ page }) => {
    const ids = await start(page, '?tax_forms=1');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    const owner = page.getByRole('region', { name: '1098-T requests' });
    const desk = office.locator('#drawer-body');
    const button = (panel, name) => panel.getByRole('button', { name, exact: true });
    const path = '/portal/api/students/' + ids.student + '/tax-form-requests/';
    const queue = '/sis/tax-form-requests/';
    const writes = [];
    async function interrupted(actor, panel, endpoint, action) {
        await actor.route('**' + endpoint, async route => {
            writes.push(route.request().url());
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            await route.fulfill({ status: 503, json: {} });
        }, { times: 1 });
        await button(panel, action).press('Enter');
        const pending = panel.locator('[data-tax-check]');
        const reference = await pending.locator('code').innerText();
        await actor.route('**/tax-form-requests/receipts/', async route => {
            const data = await (await route.fetch()).json();
            expect(data.receipt.id).toBe(reference);
            data.receipt.year--;
            await route.fulfill({ json: data });
        }, { times: 1 });
        await button(pending, 'Check saved request').press('Enter');
        await expect(pending.getByText(/No matching confirmation/)).toBeFocused();
        await expect(button(panel, 'Retry original request')).toBeEnabled();
        const verified = actor.waitForResponse('**/tax-form-requests/receipts/');
        await button(pending, 'Check saved request').press('Enter');
        const response = await verified;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        expect(JSON.stringify(await response.json())).not.toMatch(/institutional_id|person_id|resolved_by|owner_user_id/);
        await expect(panel.getByText('Request confirmed', { exact: true })).toBeFocused();
        await expect(panel.getByRole('article')).toContainText(reference);
        return reference;
    }
    await page.goto('/portal/student/accounts/');
    await button(owner, '1098-T requests').click();
    const reference = await interrupted(page, owner, path, 'Request a paper copy');
    await office.goto('/admin/workspace/students/');
    await workspaceTool(office, '1098-T requests');
    await button(desk, 'Review request').click();
    await desk.getByRole('checkbox').check();
    expect(await interrupted(office, desk, queue + reference + '/', 'Record mailing')).toBe(reference);
    await page.reload();
    await button(owner, '1098-T requests').click();
    await office.reload();
    await workspaceTool(office, '1098-T requests');
    for (const panel of [owner, desk]) {
        await panel.locator('summary').filter({ hasText: /Find (a saved 1098-T request|an outcome I recorded)/ }).press('Enter');
        const field = panel.getByLabel('1098-T request reference', { exact: true });
        await field.fill(reference.toLowerCase());
        await field.press('Enter');
        await expect(panel.getByText('Saved request status', { exact: true })).toBeFocused();
        await expect(panel.getByRole('article')).toContainText('Paper copy mailed');
        await expect(panel).not.toContainText('Institutional ID');
        await expect(panel.getByRole('checkbox')).toHaveCount(0);
    }
    expect((await post(page, path + 'receipts/', { id: reference }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, queue + 'receipts/', { id: reference })).status()).toBe(403);
    expect(writes).toHaveLength(2);
});

test('1098-T requests preserve private owner history through lost replies, cancellation and office review', async ({ page }) => {
    const ids = await start(page, '?tax_forms=1');
    await requestDirectoryRestriction(page);
    const before = await facts(page);
    const route = `/portal/api/students/${ids.student}/tax-form-requests/`;
    const queue = '/sis/tax-form-requests/';
    const staff = { 'X-Fictional-Staff': '1', Accept: 'application/json' };
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    const button = (root, name) => root.getByRole('button', { name, exact: true });
    const owner = page.getByRole('region', { name: '1098-T requests' });
    const desk = office.locator('#drawer-body');
    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto('/portal/student/accounts/');
    await button(owner, '1098-T requests').click();
    await expect(owner.getByText('No requests to show.')).toBeVisible();
    const sent = [];
    await page.route('**/tax-form-requests/', async intercept => {
        const req = intercept.request();
        if (req.method() !== 'POST') return intercept.continue();
        sent.push(req.postData());
        const response = await intercept.fetch();
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        if (sent.length === 1) return intercept.fulfill({ status: 503, json: {} });
        return intercept.fulfill({ response });
    });
    await owner.getByLabel('Tax year').fill('2025');
    await button(owner, 'Request a paper copy').click();
    await expect(owner.getByLabel('Tax year')).toBeDisabled();
    await button(owner, 'Retry original request').click();
    await expect(owner.getByText('Request confirmed')).toBeVisible();
    expect(sent[1]).toEqual(sent[0]);
    await button(owner, 'Back to requests').click();
    await expect(owner.getByRole('article')).toHaveCount(1);
    const json = async (url, headers = {}) => {
        const response = await page.request.get(url, { headers: { Accept: 'application/json', ...headers } });
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        return response.json();
    };
    const copy = (await json(route)).items[0];
    expect(copy).toMatchObject({ year: 2025, kind: 'copy', student_id: ids.student, status: 'open' });
    expect(copy).not.toHaveProperty('owner_user_id');
    expect((await page.request.get(queue, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    expect((await page.request.get(route, { headers: staff })).status()).toBe(403);
    expect((await json(queue, staff)).items).toEqual([copy]);
    const resolution = { student_id: ids.student, year: 2025, kind: 'copy', action: 'mailed' };
    expect((await post(page, route, { ...resolution, id: copy.id })).status()).toBe(403);
    expect((await page.request.post(route, { form: { _workspace_json: JSON.stringify({
        id: copy.id, year: 2025, kind: 'copy', action: 'cancelled',
    }) }, headers: { Accept: 'application/json' } })).ok()).toBeFalsy();
    await office.goto('/admin/workspace/students/');
    await workspaceTool(office, '1098-T requests');
    await button(desk, 'Review request').click();
    await expect(desk.getByText(/Institutional ID /)).toBeVisible();
    await expectDirectoryRestriction(desk);
    await button(owner, 'Cancel request').click();
    await expect(owner.getByText(/Cancelled/)).toBeVisible();
    await desk.getByRole('checkbox').check();
    await button(desk, 'Record mailing').click();
    await expect(desk.getByRole('alert')).toContainText('changed');
    await expect(desk.getByText(/Institutional ID /)).toHaveCount(0);
    await expect(desk.getByRole('region', { name: 'Student directory privacy' })).toHaveCount(0);
    await button(owner, 'Back to requests').click();
    await owner.getByLabel('Tax year').fill('2025');
    await button(owner, 'Request a correction review').click();
    await expect(owner.getByText('Request confirmed')).toBeVisible();
    await button(desk, 'Reload requests').click();
    await button(desk, 'Review request').click();
    await desk.getByRole('checkbox').check();
    await expectDirectoryRestriction(desk);
    const replies = [];
    await office.route('**/sis/tax-form-requests/*/', async intercept => {
        replies.push(intercept.request().postData());
        const response = await intercept.fetch();
        expect(response.status()).toBe(200);
        if (replies.length === 1) {
            const saved = await response.json();
            const stale = new Date(Date.parse(saved.requested_at) - 1000).toISOString().replace('.000Z', 'Z');
            return intercept.fulfill({ response, json: { ...saved, requested_at: stale } });
        }
        return intercept.fulfill({ response });
    });
    await button(desk, 'Record completed review').click();
    await expect(button(desk, 'Close and ask student to contact the office')).toBeDisabled();
    await button(desk, 'Retry original request').press('Enter');
    await expect(desk.getByText('Request confirmed')).toBeVisible();
    expect(replies[1]).toBe(replies[0]);
    await page.reload();
    await button(owner, '1098-T requests').click();
    await expect(owner.getByText(/Review completed/)).toBeVisible();
    await expect(owner.getByRole('article')).toHaveCount(2);
    expect(await owner.evaluate(el => el.scrollWidth <= el.clientWidth)).toBeTruthy();
    expect((await json(queue, staff)).items).toEqual([]);
    const audit = await new AxeBuilder({ page }).include('section[aria-label="1098-T requests"]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations.map(item => item.id)).toEqual([]);
    const after = await facts(page);
    for (const key of ['persons', 'students', 'balance_minor', 'financial_digest', 'enrollment_id', 'credit_id']) {
        expect(after[key]).toEqual(before[key]);
    }
});

test('1098-T paging retries the selected page and staff refuse a mismatched request', async ({ page }) => {
    const ids = await start(page, '?tax_forms=1');
    const path = `/portal/api/students/${ids.student}/tax-form-requests/`;
    const owner = page.getByRole('region', { name: '1098-T requests' });
    const button = (root, name) => root.getByRole('button', { name, exact: true });
    await page.goto('/portal/student/accounts/');
    for (let year = 2015; year <= 2025; year++) {
        const data = await (await page.request.get(path, { headers: { Accept: 'application/json' } })).json();
        const saved = await post(page, path, { id: data.new_id, year, kind: 'copy', action: 'open' });
        expect(saved.status()).toEqual(200);
    }
    await button(owner, '1098-T requests').press('Enter');
    await expect(owner.getByRole('article')).toHaveCount(10);
    const pages = [];
    await page.route('**/tax-form-requests/?after=*', async route => {
        pages.push(route.request().url());
        const data = await (await route.fetch()).json();
        if (pages.length === 1) data.after = null;
        await route.fulfill({ json: data });
    });
    await button(owner, 'Next requests').press('Enter');
    await expect(owner.getByRole('article')).toHaveCount(0);
    await button(owner, 'Retry this page').press('Enter');
    await expect(owner.getByRole('article')).toHaveCount(1);
    expect(pages[1]).toEqual(pages[0]);
    await button(owner, 'Previous requests').press('Enter');
    await expect(owner.getByRole('article')).toHaveCount(10);
    await button(owner, 'Next requests').press('Enter');
    await expect(owner.getByRole('heading', { name: '1098-T requests, page 2' })).toBeFocused();
    expect(pages[2]).toEqual(pages[0]);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders({ 'X-Fictional-Staff': '1' });
    await office.goto('/admin/workspace/students/');
    await workspaceTool(office, '1098-T requests');
    const desk = office.locator('#drawer-body');
    await button(desk, 'Next requests').click();
    await expect(button(desk, 'Review request')).toHaveCount(1);
    await office.route('**/sis/tax-form-requests/*/', async route => {
        const data = await (await route.fetch()).json();
        await route.fulfill({ json: { ...data, student_id: data.person_id, institutional_id: 'WRONG' } });
    }, { times: 1 });
    await button(desk, 'Review request').click();
    await expect(desk.getByRole('alert')).toBeVisible();
    await expect(desk).not.toContainText('WRONG');
    await expect(desk.getByRole('checkbox')).toHaveCount(0);
    await button(desk, 'Retry this page').click();
    await button(desk, 'Back to requests').press('Enter');
    await expect(button(desk, 'Review request')).toBeFocused();
    await expect(desk.getByRole('region', { name: 'Student directory privacy' })).toHaveCount(0);
    await button(desk, 'Review request').press('Enter');
    await button(desk, 'Record mailing').click();
    await expect(desk.getByRole('checkbox')).not.toBeChecked();
    await desk.getByRole('checkbox').check();
    await button(desk, 'Record mailing').click();
    await expect(desk.getByText(/Paper copy mailed/)).toBeVisible();
    await button(desk, 'Back to requests').press('Enter');
    await expect(desk.getByRole('heading', { name: '1098-T requests, page 2' })).toBeFocused();
    await expect(desk).toContainText('No requests to show.');
    await button(desk, 'Previous requests').press('Enter');
    await expect(button(desk, 'Review request')).toHaveCount(10);
    await button(owner, 'Cancel request').press('Enter');
    await expect(owner.getByText('Request confirmed')).toBeFocused();
    await button(owner, 'Back to requests').press('Enter');
    await expect(owner.getByRole('article').getByRole('heading')).toBeFocused();
    await expect(owner.getByRole('article')).toContainText('Cancelled');
    await button(owner, 'Reload requests').click();
    await expect(owner.getByText(/Paper copy mailed/)).toBeVisible();
});
