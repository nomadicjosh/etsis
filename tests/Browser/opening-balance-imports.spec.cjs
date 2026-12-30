const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const job = '01K00000000000000000000021';
const student = '01K00000000000000000000022';
const record = '01K00000000000000000000023';
const axe = page => new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
const body = request => request.method() === 'POST'
    ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : {};
const fields = {
    required: ['external_id', 'term_code', 'currency', 'amount', 'as_of'],
    optional: ['student_source_id', 'institutional_id', 'memo'],
};
const headers = ['balID', 'stuID', 'termCode', 'currency', 'balance', 'asOf', 'memo'];

test('opening balance import checks worksheet totals, verifies as imported only by choice, and queues a private proof', async ({ page }) => {
    const errors = [], writes = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const data = body(route.request());
        if (route.request().method() === 'POST') writes.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/imports/balances/preview/') {
            const mapped = Object.keys(data.mapping).length > 0;
            const matches = data.total_owed === '27.00';
            const plan = mapped ? Array.from({ length: 27 }, (_, i) => ({
                row: i + 2, external_id: `B-${i + 1}`, action: 'create', hold: i === 1,
                message: i === 1 ? 'This student already has an imported opening balance for this term. Review before verifying.' : 'Import and verify.',
                values: { student_source_id: 'L-1001', term_code: `T${i}`, amount: '1.00' },
                facts: { amount_minor: 100, currency: 'USD' },
            })) : [];
            const ready = mapped && matches;
            result = { headers, fields, plan, totals: { owed_minor: mapped ? 2700 : 0, credit_minor: 0, currency: 'USD', matches },
                summary: { create: mapped ? 27 : 0, hold: mapped ? 1 : 0, update: 0, skip: 0, omitted: 0, conflict: 0, invalid: 0 },
                ready, job_id: ready ? job : null, target: 'opening_balances', verify: data.verify,
                review_token: ready ? 'private-fictional-proof' : null, mode: data.mode };
        }
        if (path === '/sis/imports/balances/commit/') result = { id: job, target: 'opening_balances', state: 'queued', total: 27 };
        if (path === `/sis/imports/jobs/${job}/`) result = { id: job, target: 'opening_balances', state: 'queued', total: 27, processed: 0, imported: 0, linked: 0, skipped: 0, omitted: 0 };
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#import-balances').click();
    await page.getByLabel('CSV file', { exact: true }).setInputFiles({ name: 'balances.csv', mimeType: 'text/csv',
        buffer: Buffer.from(`${headers.join(',')}\nB-1,L-1001,2026FA,USD,1.00,2026-12-15,\n`) });
    await page.getByLabel('Reason for this import').fill('Fictional move of opening balances');
    await page.getByLabel('Total owed').fill('26.00');
    await page.getByLabel('Worksheet reference').fill('WS-2026-12');
    await page.getByLabel('Verify these balances as they\'re imported').check();
    await page.getByRole('button', { name: 'Read columns', exact: true }).click();
    const labels = ['Source row ID', 'Term code', 'Currency', 'Balance', 'Balance as of'];
    for (const [index, column] of [0, 2, 3, 4, 5].entries()) {
        await page.getByLabel(labels[index], { exact: true }).selectOption(String(column));
    }
    await page.getByLabel('Student source ID', { exact: true }).selectOption('1');
    await page.getByRole('button', { name: 'Review opening balances', exact: true }).click();
    await expect(page.locator('#drawer-body [role="status"]').first()).toContainText('do not match the worksheet totals');
    await expect(page.getByRole('button', { name: 'Queue opening balance import', exact: true })).toHaveCount(0);
    await page.getByLabel('Total owed').fill('27.00');
    await page.getByRole('button', { name: 'Review opening balances', exact: true }).click();
    await expect(page.locator('#drawer-body tbody tr')).toHaveCount(25);
    await expect(page.locator('#drawer-body')).toContainText('Import, held for review');
    await expect(page.locator('#drawer-body')).toContainText('$27.00');
    await expect(page.locator('#drawer-body [role="status"]').first()).toContainText('posted as brought forward');
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await axe(page)).violations.map(item => item.id)).toEqual([]);
    await page.getByRole('button', { name: 'Queue opening balance import', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Import progress');
    const previews = writes.filter(call => call.path === '/sis/imports/balances/preview/');
    expect(previews.at(-1).data).toMatchObject({ verify: true, currency: 'USD', total_owed: '27.00', total_credit: '0',
        worksheet: 'WS-2026-12' });
    expect(previews.at(-1).data.mapping.student_source_id).toBe(1);
    expect(writes.filter(call => call.path.endsWith('/commit/')).map(call => call.data)).toEqual([{ review_token: 'private-fictional-proof' }]);
    expect(writes.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('imported opening balances are verified per student beside current balances and are accessible at 320px', async ({ page }) => {
    const errors = [], writes = [];
    let verified = false;
    page.on('pageerror', error => errors.push(error.message));
    const item = { id: record, job_id: job, source: 'legacy-sis', external_id: 'B-1', student_id: student,
        given_name: 'Avery', family_name: 'Quill', institutional_id: 'T-200', directory_restricted: false, term_code: '2026FA',
        currency: 'USD', amount_minor: 123450, as_of: '2026-12-15', memo: 'Fictional fall balance', worksheet: 'WS-2026-12',
        counterpart_code: null, state: 'unverified', version: 1, account_id: null };
    await page.route('**/sis/**', async route => {
        const url = new URL(route.request().url());
        const data = body(route.request());
        if (route.request().method() === 'POST') writes.push({ path: url.pathname, data });
        let result = { items: [], cards: [], intake: [], pipeline: [], queue: [] };
        if (url.pathname === '/sis/imports/balances/records/') {
            const state = url.searchParams.get('state');
            result = { state, job_id: null, student_id: null, items: state === 'unverified' && !verified ? [item] : [],
                next_after: null, job_students: null, can_verify: true };
        }
        if (url.pathname === `/sis/imports/balances/students/${student}/`) {
            result = { student_id: student, job_id: null, items: verified ? [] : [item], pending: verified ? {} : { USD: 123450 },
                balances: verified ? [{ account_id: record, term_code: '2026FA', currency: 'USD', balance_minor: 123450 }] : [],
                can_verify: true };
        }
        if (url.pathname === `/sis/imports/balances/students/${student}/verify/`) {
            verified = true;
            result = { student_id: student, job_id: null, items: [], pending: {}, balances: [], can_verify: true };
        }
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="imports"]').click();
    await page.locator('#imported-balances').click();
    await expect(page.locator('#drawer-body')).toContainText('legacy-sis · B-1');
    await expect(page.locator('#drawer-body')).toContainText('$1,234.50');
    await page.getByRole('button', { name: 'Review student Avery Quill 2026FA', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('This student has no accounts yet.');
    await page.setViewportSize({ width: 320, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await axe(page)).violations.map(entry => entry.id)).toEqual([]);
    await page.getByLabel('Reason for verifying').fill('Fictional check against the closing worksheet');
    await page.getByRole('button', { name: 'Confirm verification', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Current account balances');
    await expect(page.locator('#drawer-body')).toContainText('There are no imported balances in this list.');
    expect(writes).toEqual([{ path: `/sis/imports/balances/students/${student}/verify/`,
        data: { expected: 1, reason: 'Fictional check against the closing worksheet' } }]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});
