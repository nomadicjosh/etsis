const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const job = '01K00000000000000000000001';
const person = '01K00000000000000000000002';
const record = '01K00000000000000000000003';
const axe = page => new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
const body = request => request.method() === 'POST'
    ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : {};

test('student import review links an existing person only by choice, stays paged and private, and queues a proof', async ({ page }) => {
    const errors = [], writes = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const data = body(route.request());
        if (route.request().method() === 'POST') writes.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/imports/students/preview/') {
            const mapped = Object.keys(data.mapping).length > 0;
            const linked = (data.choices || []).some(choice => choice.action === 'link' && choice.person_id === person);
            const plan = mapped ? Array.from({ length: 27 }, (_, i) => ({
                row: i + 2, external_id: `L-${1000 + i}`, action: 'create', message: 'Create a new person and an unverified imported student record.',
                values: { given_name: `Fictional${i}`, family_name: 'Student', email: `student${i}@example.test`, program_code: 'BSCS', start_term_code: '2026FA', status: 'active' },
            })) : [];
            if (mapped) plan[0] = { ...plan[0], action: linked ? 'link' : 'conflict',
                message: linked ? 'Link the existing person and create an unverified imported student record.' : 'An existing person uses this email.',
                match: { person_id: person, name: 'Existing Person', institutional_id: 'T-100' } };
            result = { headers: ['stuID', 'fname', 'lname', 'email', 'acadProgCode', 'startTerm', 'endTerm', 'currStatus'],
                plan, summary: { create: 26, link: linked ? 1 : 0, update: 0, skip: 0, omitted: 0, conflict: linked ? 0 : 1, invalid: 0 },
                ready: mapped && linked, job_id: mapped && linked ? job : null, target: 'students',
                review_token: mapped && linked ? 'private-fictional-proof' : null, mode: data.mode };
        }
        if (path === '/sis/imports/students/commit/') result = { id: job, target: 'students', state: 'queued', total: 27 };
        if (path === `/sis/imports/jobs/${job}/`) result = { id: job, target: 'students', state: 'queued', total: 27, processed: 0, imported: 0, linked: 0, skipped: 0, omitted: 0 };
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#import-students').click();
    await page.getByLabel('CSV file', { exact: true }).setInputFiles({ name: 'legacy.csv', mimeType: 'text/csv',
        buffer: Buffer.from('stuID,fname,lname,email,acadProgCode,startTerm,endTerm,currStatus\nL-1,Avery,Quill,avery.quill@example.test,BSCS,2026FA,,A\n') });
    await page.getByLabel('Reason for this import').fill('Fictional move from the older system');
    await page.getByRole('button', { name: 'Read columns', exact: true }).click();
    const labels = ['Source ID', 'Given name', 'Family name', 'Email', 'Program code', 'Start term code'];
    for (const [index, label] of labels.entries()) await page.getByLabel(label, { exact: true }).selectOption(String(index));
    await page.getByLabel('Status (optional)').selectOption('7');
    await page.getByRole('button', { name: 'Review students', exact: true }).click();
    await expect(page.locator('#drawer-body tbody tr')).toHaveCount(25);
    await expect(page.locator('#drawer-body')).toContainText('Existing person: Existing Person · T-100');
    await expect(page.getByRole('button', { name: 'Queue student import' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Link this person 2 L-1000', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Link existing person');
    await page.getByRole('button', { name: 'Next', exact: true }).click();
    await expect(page.locator('#drawer-body tbody tr')).toHaveCount(2);
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await axe(page)).violations.map(item => item.id)).toEqual([]);
    await page.getByRole('button', { name: 'Queue student import', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Import progress');
    const previews = writes.filter(call => call.path === '/sis/imports/students/preview/');
    expect(previews.at(-1).data.choices).toEqual([{ external_id: 'L-1000', action: 'link', person_id: person }]);
    expect(previews.at(-1).data.mapping.status).toBe(7);
    expect(writes.filter(call => call.path.endsWith('/commit/')).map(call => call.data)).toEqual([{ review_token: 'private-fictional-proof' }]);
    expect(writes.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('imported students are verified one at a time or per import with a reason, and the list is accessible at 320px', async ({ page }) => {
    const errors = [], writes = [];
    let verified = false;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const url = new URL(route.request().url());
        const data = body(route.request());
        if (route.request().method() === 'POST') writes.push({ path: url.pathname, data });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (url.pathname === '/sis/imports/students/records/') {
            const state = url.searchParams.get('state');
            const jobFilter = url.searchParams.get('job');
            const items = state === 'unverified' && !verified ? [{ id: record, job_id: job, source: 'legacy-sis', external_id: 'L-1001',
                given_name: 'Avery', family_name: 'Quill', institutional_id: 'T-200', directory_restricted: true, person_created: true,
                program_code: 'BSCS', program_title: 'Computer Science', start_term_code: '2026FA', end_term_code: null,
                status: 'active', state: 'unverified', version: 1, student_id: null }] : [];
            result = { state, job_id: jobFilter, after: null, items, next_after: null, can_decide: true,
                job_unverified: jobFilter ? items.length : null };
        }
        if (url.pathname === `/sis/imports/students/records/${record}/verify/`) {
            verified = true;
            result = { id: record, state: 'verified', version: 2, student_id: '01K00000000000000000000004' };
        }
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#imported-students').click();
    await expect(page.locator('#drawer-body')).toContainText('Directory restricted');
    await page.getByRole('button', { name: 'Show this import Avery Quill', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Verify 1 records from this import');
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await axe(page)).violations.map(item => item.id)).toEqual([]);
    await page.getByRole('button', { name: 'Verify Avery Quill', exact: true }).click();
    await page.locator('#drawer-body table').getByLabel('Reason for verifying').fill('Fictional check against the source');
    await page.getByRole('button', { name: 'Confirm verification', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('There are no imported records in this list.');
    expect(writes).toEqual([{ path: `/sis/imports/students/records/${record}/verify/`,
        data: { version: 1, reason: 'Fictional check against the source' } }]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('the catalog wizard offers update mode and shows each change before and after', async ({ page }) => {
    const writes = [];
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const data = body(route.request());
        if (route.request().method() === 'POST') writes.push({ path, data });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/imports/preview/') {
            const mapped = Object.keys(data.mapping).length > 0;
            result = { headers: ['ID', 'Code', 'Name'], samples: [['D-1', 'HIST', 'History and Archives']], row_count: 1, ready: mapped, errors: [], fingerprint: 'x',
                plan: mapped ? [{ row: 2, external_id: 'D-1', code: 'HIST', title: 'History and Archives', action: 'update',
                    message: 'Update this working definition from the source.', references: {}, source_references: {},
                    reference_errors: [], matched_department: { id: '01K00000000000000000000005', code: 'HIST', title: 'History', active: true },
                    changes: [{ field: 'title', before: 'History', after: 'History and Archives' }] }] : [],
                summary: mapped ? { create: 0, link: 0, update: 1, skip: 0, omitted: 0, match: 0, conflict: 0 } : null,
                job_id: mapped ? job : null, target: 'department', review_token: mapped ? 'private-catalog-proof' : null, mode: 'update' };
        }
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#import-target').selectOption('department');
    await page.getByLabel('Import mode').selectOption('update');
    await page.locator('#import-file').setInputFiles({ name: 'departments.csv', mimeType: 'text/csv', buffer: Buffer.from('ID,Code,Name\nD-1,HIST,History and Archives\n') });
    await page.locator('#import-inspect').click();
    await page.getByRole('combobox', { name: /^External ID/ }).selectOption({ label: 'ID' });
    await page.getByRole('combobox', { name: /^Department code/ }).selectOption({ label: 'Code' });
    await page.getByRole('combobox', { name: /^Department name/ }).selectOption({ label: 'Name' });
    await page.locator('#import-review').click();
    await expect(page.locator('#import-plan-table')).toContainText('Title or name: History → History and Archives');
    expect(writes.filter(call => call.path === '/sis/imports/preview/').every(call => call.data.mode === 'update')).toBe(true);
    await page.setViewportSize({ width: 320, height: 812 });
    expect((await axe(page)).violations.map(item => item.id)).toEqual([]);
});
