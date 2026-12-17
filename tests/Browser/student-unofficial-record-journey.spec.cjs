const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const modal = page => page.locator('#campus-dialog');
const gate = () => { let release; const promise = new Promise(resolve => { release = resolve; }); return { promise, release }; };
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = {}) {
    const response = data === undefined ? await page.request.get(path, { headers }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(200); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page, query) {
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    const ids = await start(page, query); await register(page); const registered = await facts(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    office.on('pageerror', error => errors.push(error.message)); return { ids, office, registered, errors };
}
async function open(page, ceu = false) {
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: ceu ? 'View CEU record' : /^View unofficial record ·/, exact: ceu }).click();
    await expect(modal(page).getByRole('table')).toBeVisible();
}
async function copy(page, ceu = false, scope = null, retryScope = false) {
    const view = modal(page);
    await view.getByRole('button', { name: ceu ? 'Print or download CEU record' : 'Print or download', exact: true }).click();
    const layout = view.getByLabel('Choose an unofficial layout', { exact: true }); await expect(layout).toBeVisible();
    const layoutCode = ceu ? 'ceu-a4' : 'modern-a4';
    await layout.selectOption(layoutCode);
    if (scope) {
        const scopeControl = view.getByLabel('Academic work to include', { exact: true });
        if (retryScope) await page.route('**/portal/api/students/*/transcript/layouts/**',
            route => route.fulfill({ status: 503 }), { times: 1 });
        await scopeControl.selectOption(scope);
        if (retryScope) {
            await expect(view.getByRole('link', { name: 'View printable copy', exact: true })).toHaveCount(0);
            await view.getByRole('button', { name: 'Reload copy choices', exact: true }).press('Enter');
        }
        await expect(scopeControl).toHaveValue(scope);
        await expect(layout).toHaveValue(layoutCode);
    }
    const href = await view.getByRole('link', { name: 'View printable copy', exact: true }).getAttribute('href');
    const html = await page.request.get(href), pdf = await page.request.get(href + '&format=pdf');
    for (const response of [html, pdf]) {
        expect(response.status()).toBe(200); expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    }
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
    const text = await html.text(); expect(text).toMatch(/Unofficial/i); return { href, text };
}
test('private academic records recover a closed read and connect original-pursuit HTML/PDF copies to a later genuine grade', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page, '?transcript_routing=1'); const before = await facts(page);
    await page.goto('/portal/student/transcripts/'); const g = gate(); let reads = 0;
    await page.route('**/portal/api/students/*/transcript/', async route => {
        reads++; const response = await route.fetch(); expect(response.status()).toBe(200); await g.promise; await route.fulfill({ response });
    }, { times: 1 });
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click(); await expect(modal(page)).toBeVisible();
    await expect.poll(() => reads).toBe(1); await page.keyboard.press('Escape'); await expect(modal(page)).toBeHidden();
    g.release(); await page.waitForLoadState('networkidle'); await expect(page.locator('#campus-dialog-body')).toBeEmpty();
    await open(page); await expect(modal(page)).toContainText('Not yet graded');
    for (const suffix of ['', 'layouts/', 'view/', 'view/?format=pdf']) {
        const path = '/students/' + s.ids.student + '/transcript/' + suffix;
        expect((await page.request.get('/portal/api' + path, { headers: staff })).status()).toBe(403);
        expect((await page.request.get('/sis' + path)).status()).toBe(403);
    }
    const staffChoices = await json(page, '/sis/students/' + s.ids.student + '/transcript/layouts/', undefined, staff);
    expect(staffChoices).toMatchObject({ student_id: s.ids.student, purpose: 'academic', audience: 'staff' });
    const available = await json(page, `/portal/api/students/${s.ids.student}/transcript/layouts/?purpose=academic`);
    expect(available.pursuits).toHaveLength(1); const scope = available.pursuits[0].id;
    const original = await copy(page, false, scope, true); expect(original.href).toContain(`assignment_ids[]=${scope}`);
    expect(original.href).toContain('layout_code=modern-a4');
    expect(original.text).toContain(s.ids.course_code); expect(await facts(page)).toEqual(before);
    const base = `/sis/sections/${s.ids.section}/`, grades = await json(s.office, base + `students/${s.ids.student}/grade-choices/`, { enrollment_id: s.registered.enrollment_id }, staff);
    const review = await json(s.office, base + 'final-grades/review/', { student_id: s.ids.student, enrollment_id: before.enrollment_id,
        grade_id: grades.items.find(item => item.code === 'P').id, version: 0, reason: 'Fictional private verified academic completion evidence.' }, staff);
    await json(s.office, base + 'final-grades/commit/', { student_id: s.ids.student, review_token: review.review_token }, staff);
    const graded = await facts(page); expect(graded.financial_digest).toBe(before.financial_digest); expect(graded.credit_id).toBe(before.credit_id);
    await open(page); await expect(modal(page).getByRole('cell', { name: 'P', exact: true })).toBeVisible();
    const current = await copy(page, false, scope); expect(current.text).toContain(s.ids.course_code); expect(current.text).not.toContain('private verified');
    await s.office.goto('/admin/workspace/students/'); await s.office.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await s.office.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await s.office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await s.office.getByRole('button', { name: 'View transcript', exact: true }).click();
    const waiting = gate(); let choices = 0;
    await s.office.route('**/sis/students/*/transcript/layouts/**', async route => {
        choices++; const response = await route.fetch(); expect(response.status()).toBe(200); await waiting.promise; await route.fulfill({ response });
    }, { times: 1 });
    await s.office.getByRole('button', { name: 'Print or download', exact: true }).click(); await expect.poll(() => choices).toBe(1);
    await s.office.keyboard.press('Escape'); await expect(s.office.locator('#record-drawer')).toBeHidden(); waiting.release();
    await s.office.waitForLoadState('networkidle'); await expect(s.office.locator('#drawer-body')).toBeEmpty();
    const me = await json(page, '/portal/api/transcript-context/'); expect(me.transcript_requests).toEqual([]);
    expect((await json(page, '/portal/api/service-fees/page/', { purpose: 'transcript', person_id: me.person.id })).items).toEqual([]); expect(await facts(page)).toEqual(graded);
    expect((await page.request.get(`/portal/api/students/${'0'.repeat(25)}9/transcript/`)).status()).toBe(404);
    expect((await page.request.get(`/sis/students/${s.ids.student}/transcript/layouts/`, { headers: { 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});
test('independent CEU copies preserve an explicit zero then reflect revocation without changing academic or financial facts', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page, '?ceus=1');
    const base = `/sis/students/${s.ids.student}/sections/${s.ids.section}/enrollments/${s.registered.enrollment_id}/earned-ceus/`;
    async function decide(milli) {
        const current = await json(s.office, base + 'view/', {}, staff);
        const reviewed = await json(s.office, base + 'review/', { expected_version: current.expected_version, expected_position: current.expected_position,
            earned_milli: milli, effective_on: current.today, completed_on: '2026-08-09', acknowledged: true,
            reason: 'Fictional confidential independent CEU completion evidence.' }, staff);
        await json(s.office, base + 'confirm/', { command: reviewed.command, review_token: reviewed.review_token }, staff); return reviewed;
    }
    const award = await decide(1000); const awarded = await facts(page); await open(page, true);
    await expect(modal(page)).toContainText('Total earned CEUs · 1 CEUs'); const first = await copy(page, true);
    await expect(modal(page).getByRole('table').first()).toContainText('Current term label');
    expect(first.text).toContain('Current term label at preparation');
    expect(first.text).toContain(s.ids.course_code); expect(first.text).not.toMatch(/confidential|<dt>GPA|grade_points_milli/);
    await expect(modal(page).getByLabel('Transcript calculation profile', { exact: true })).toHaveCount(0);
    await expect(modal(page).getByLabel('Academic work to include', { exact: true })).toHaveCount(0); expect(await facts(page)).toEqual(awarded);
    const zero = await decide(0); const zeroFacts = await facts(page); await open(page, true);
    await expect(modal(page)).toContainText('Total earned CEUs · 0 CEUs'); expect((await copy(page, true)).text).toContain(s.ids.course_code);
    expect(await facts(page)).toEqual(zeroFacts);
    const revoked = await decide(null); const final = await facts(page); await open(page, true);
    await expect(modal(page)).toContainText('No earned CEU awards are recorded'); const empty = await copy(page, true);
    await expect(modal(page)).not.toContainText('Total earned CEUs');
    expect(empty.text).not.toContain(s.ids.course_code);
    for (const accepted of [award, zero, revoked]) await json(s.office, base + 'confirm/', { command: accepted.command, review_token: accepted.review_token }, staff);
    expect(await facts(page)).toEqual(final); expect(final.financial_digest).toBe(s.registered.financial_digest); expect(final.credit_id).toBe(s.registered.credit_id);
    await open(page); await expect(modal(page)).toContainText('Not yet graded'); expect((await copy(page)).text).not.toMatch(/CEUs|confidential/);
    expect((await json(page, '/portal/api/transcript-context/')).transcript_requests).toEqual([]); expect(await facts(page)).toEqual(final);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});
