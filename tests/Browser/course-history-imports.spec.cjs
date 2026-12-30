const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const job = '01K00000000000000000000011';
const student = '01K00000000000000000000012';
const record = '01K00000000000000000000013';
const axe = page => new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
const body = request => request.method() === 'POST'
    ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : {};
const fields = {
    required: ['external_id', 'term_code', 'course_code', 'credits', 'grade'],
    optional: ['student_source_id', 'institutional_id', 'program_code', 'credits_earned', 'section_code'],
};

test('course history import reviews rows, verifies as imported only by choice, and queues a private proof', async ({ page }) => {
    const errors = [], writes = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const data = body(route.request());
        if (route.request().method() === 'POST') writes.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/imports/history/preview/') {
            const mapped = Object.keys(data.mapping).length > 0;
            const plan = mapped ? Array.from({ length: 27 }, (_, i) => ({
                row: i + 2, external_id: `C-${i + 1}`, action: 'create', hold: i === 1,
                message: i === 1 ? 'The source\'s earned credits differ from this grade\'s rules. Review before verifying.' : 'Import and verify.',
                values: { student_source_id: 'L-1001', term_code: '2025FA', course_code: `HIST-${100 + i}`, credits_milli: 3000, grade: 'A' },
            })) : [];
            result = { headers: ['stacID', 'stuID', 'termCode', 'courseCode', 'sectionCode', 'attCred', 'compCred', 'grade'], fields,
                plan, summary: { create: mapped ? 27 : 0, hold: mapped ? 1 : 0, update: 0, skip: 0, omitted: 0, conflict: 0, invalid: 0 },
                ready: mapped, job_id: mapped ? job : null, target: 'course_history', verify: data.verify,
                review_token: mapped ? 'private-fictional-proof' : null, mode: data.mode };
        }
        if (path === '/sis/imports/history/commit/') result = { id: job, target: 'course_history', state: 'queued', total: 27 };
        if (path === `/sis/imports/jobs/${job}/`) result = { id: job, target: 'course_history', state: 'queued', total: 27, processed: 0, imported: 0, linked: 0, skipped: 0, omitted: 0 };
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#import-history').click();
    await page.getByLabel('CSV file', { exact: true }).setInputFiles({ name: 'stac.csv', mimeType: 'text/csv',
        buffer: Buffer.from('stacID,stuID,termCode,courseCode,sectionCode,attCred,compCred,grade\nC-1,L-1001,2025FA,HIST-101,01,3,3,A\n') });
    await page.getByLabel('Reason for this import').fill('Fictional move of course history');
    await page.getByLabel('Verify these records as they\'re imported').check();
    await page.getByRole('button', { name: 'Read columns', exact: true }).click();
    const labels = ['Source row ID', 'Term code', 'Course code', 'Credits attempted', 'Grade'];
    for (const [index, label] of [0, 2, 3, 5, 7].entries()) await page.getByLabel(labels[index], { exact: true }).selectOption(String(label));
    await page.getByLabel('Student source ID', { exact: true }).selectOption('1');
    await page.getByRole('button', { name: 'Review course history', exact: true }).click();
    await expect(page.locator('#drawer-body tbody tr')).toHaveCount(25);
    await expect(page.locator('#drawer-body')).toContainText('Import, held for review');
    await expect(page.locator('#drawer-body [role="status"]').first()).toContainText('verified as they are imported');
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await axe(page)).violations.map(item => item.id)).toEqual([]);
    await page.getByRole('button', { name: 'Queue course history import', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Import progress');
    const previews = writes.filter(call => call.path === '/sis/imports/history/preview/');
    expect(previews.at(-1).data.verify).toBe(true);
    expect(previews.at(-1).data.target).toBe('course_history');
    expect(previews.at(-1).data.mapping.student_source_id).toBe(1);
    expect(writes.filter(call => call.path.endsWith('/commit/')).map(call => call.data)).toEqual([{ review_token: 'private-fictional-proof' }]);
    expect(writes.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('imported course history is verified per student with a GPA estimate and is accessible at 320px', async ({ page }) => {
    const errors = [], writes = [];
    let verified = false;
    page.on('pageerror', error => errors.push(error.message));
    const item = { id: record, kind: 'course', job_id: job, source: 'legacy-sis', external_id: 'C-1', student_id: student,
        given_name: 'Avery', family_name: 'Quill', institutional_id: 'T-200', directory_restricted: false, term_code: '2025FA',
        course_code: 'HIST-101', course_title: 'World History', attempted_milli: 3000, grade_code: 'A', institution_name: null,
        external_course_code: null, recorded_grade: null, state: 'unverified', version: 1, credit_id: null };
    await page.route('**/sis/**', async route => {
        const url = new URL(route.request().url());
        const data = body(route.request());
        if (route.request().method() === 'POST') writes.push({ path: url.pathname, data });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (url.pathname === '/sis/imports/history/records/') {
            const state = url.searchParams.get('state');
            result = { state, job_id: null, student_id: null, items: state === 'unverified' && !verified ? [item] : [],
                next_after: null, job_students: null, can_verify: true, can_verify_transfer: true };
        }
        if (url.pathname === `/sis/imports/history/students/${student}/`) {
            result = { student_id: student, job_id: null, items: verified ? [] : [{ ...item, completed_milli: 3000, counts_gpa: true }],
                totals: {}, gpa_before: null, gpa_after: verified ? null : '4.000', can_verify: true, can_verify_transfer: true };
        }
        if (url.pathname === `/sis/imports/history/students/${student}/verify/`) {
            verified = true;
            result = { student_id: student, job_id: null, items: [], gpa_before: '4.000', gpa_after: '4.000', can_verify: true };
        }
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#imported-history').click();
    await expect(page.locator('#drawer-body')).toContainText('Imported grade · legacy-sis · C-1');
    await page.getByRole('button', { name: 'Review student Avery Quill HIST-101 2025FA', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Estimated GPA after verifying');
    await expect(page.locator('#drawer-body')).toContainText('4.000');
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await axe(page)).violations.map(entry => entry.id)).toEqual([]);
    await page.getByLabel('Reason for verifying').fill('Fictional check against the source transcript');
    await page.getByRole('button', { name: 'Confirm verification', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('There are no imported rows in this list.');
    expect(writes).toEqual([{ path: `/sis/imports/history/students/${student}/verify/`,
        data: { expected: 1, reason: 'Fictional check against the source transcript' } }]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('the student import offers verification as imported and sends it only in add mode', async ({ page }) => {
    const writes = [];
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        if (route.request().method() === 'POST') writes.push({ path, data: body(route.request()) });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/imports/students/preview/') {
            result = { headers: ['stuID', 'fname', 'lname', 'email', 'acadProgCode', 'startTerm'], plan: [], summary: {}, ready: false,
                review_token: null, mode: 'add' };
        }
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#import-students').click();
    await page.getByLabel('CSV file', { exact: true }).setInputFiles({ name: 'legacy.csv', mimeType: 'text/csv',
        buffer: Buffer.from('stuID,fname,lname,email,acadProgCode,startTerm\nL-1,Avery,Quill,avery.quill@example.test,BSCS,2026FA\n') });
    await page.getByLabel('Reason for this import').fill('Fictional move from the older system');
    await page.getByLabel('Verify these records as they\'re imported').check();
    await page.getByRole('button', { name: 'Read columns', exact: true }).click();
    const labels = ['Source ID', 'Given name', 'Family name', 'Email', 'Program code', 'Start term code'];
    for (const [index, label] of labels.entries()) await page.getByLabel(label, { exact: true }).selectOption(String(index));
    await page.getByRole('button', { name: 'Review students', exact: true }).click();
    await expect.poll(() => writes.length).toBe(2);
    expect(writes.at(-1).data.verify).toBe(true);
    await page.setViewportSize({ width: 320, height: 812 });
    expect((await axe(page)).violations.map(item => item.id)).toEqual([]);
});
