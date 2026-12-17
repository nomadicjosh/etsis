const { test, expect } = require('@playwright/test');
const { fixture } = require('./support/earned-ceu-fixture.cjs');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');


async function enter(page) {
    await page.getByLabel('Earned continuing education units (CEUs)', { exact: true }).fill('1.234');
    await page.getByLabel('Verified CEU completion date', { exact: true }).fill('2026-08-01');
    await page.getByLabel('Reason and institutional completion evidence', { exact: true }).fill('Fictional reviewed completion evidence.');
    await page.getByRole('checkbox', { name: /I verified the institutional evidence/ }).check();
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
}

test('earned CEU review keeps drafts through paged history, revision and a rejected confirmation', async ({ page }) => {
    const f = await fixture(page, { reject: true }); await enter(page);
    await page.getByRole('button', { name: 'Earned CEU history', exact: true }).click();
    await expect(page.getByText('No earned CEU decisions appear on this history page.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Older history', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional earlier evidence.');
    await page.getByRole('button', { name: 'Return to CEU decision', exact: true }).click();
    await expect(page.getByLabel('Earned continuing education units (CEUs)', { exact: true })).toHaveValue('1.234');
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    await page.screenshot({ path: '/tmp/etsis-earned-ceu-mobile.png', fullPage: true });
    const rootSize = await page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).fontSize));
    const fontSize = await page.getByRole('button', { name: 'Review earned CEUs', exact: true })
        .evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.route('**/fixtures/earned-ceu-enlarged.css', route => route.fulfill({ contentType: 'text/css',
        body: `html {font-size:${rootSize * 2}px!important;}` }));
    await page.addStyleTag({ url: '/fixtures/earned-ceu-enlarged.css' });
    await expect.poll(() => page.getByRole('button', { name: 'Review earned CEUs', exact: true })
        .evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(fontSize * 2);
    await accessible(page);
    const review = page.getByRole('button', { name: 'Review earned CEUs', exact: true });
    await review.focus(); await page.keyboard.press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('1.234 CEUs');
    await page.getByRole('button', { name: 'Change CEU decision', exact: true }).click();
    await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue('Fictional reviewed completion evidence.');
    await review.click();
    await page.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('This review is no longer current');
    await expect(page.getByRole('button', { name: 'Confirm CEU decision', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Change CEU decision', exact: true }).click();
    await expect(page.getByLabel('Earned continuing education units (CEUs)', { exact: true })).toHaveValue('1.234');
    await page.getByRole('button', { name: 'Review earned CEUs', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Earned CEU decision recorded.');
    expect(f.calls.find(c => c.path.endsWith('/review/')).data).toMatchObject({ earned_milli: 1234, expected_version: 2,
        expected_position: 3, acknowledged: true });
    expect(f.calls.every(c => c.csrf === 'fictional-test-token')).toBe(true);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Alex Example');
    expect(f.errors).toEqual([]);
});

test('lost CEU authority clears the private editor without losing the record return', async ({ page }) => {
    const f = await fixture(page, { denied: true }); await enter(page);
    await page.getByRole('button', { name: 'Review earned CEUs', exact: true }).click();
    await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toBeVisible();
    expect(f.errors).toEqual([]);
});

test('a late CEU read cannot replace the returned student record', async ({ page }) => {
    const f = await fixture(page, { delayed: true });
    await page.getByRole('button', { name: 'Back to record', exact: true }).click(); f.release();
    await expect(page.locator('#drawer-title')).toHaveText('Alex Example');
    await expect(page.getByLabel('Earned continuing education units (CEUs)', { exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('read-only CEU context has no award form or protected-history action', async ({ page }) => {
    const f = await fixture(page, { readOnly: true });
    await expect(page.locator('#drawer-body')).toContainText('No earned CEU decision recorded');
    await expect(page.getByRole('button', { name: 'Review earned CEUs', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Earned CEU history', exact: true })).toHaveCount(0);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('owner academic records omit CEUs and a separate CEU record has no academic-credit or GPA totals', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/portal/api/**', route => {
        const url = new URL(route.request().url());
        let json = { items: [] };
        if (['/portal/api/me/', '/portal/api/transcript-context/'].includes(url.pathname)) json = {
            person: { id: id(1), given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' },
            contact: { preferred_name: 'Alex', phone: '', address: '', version: 0 },
            students: [{ id: id(2), primary_program_id: id(3), entry_term_id: id(4), active: 1, enrollments: [] }],
            applications: [], restrictions: [], accounts: [], news: [], transcript_requests: [], request_id: id(5),
        };
        else if (url.pathname.endsWith('/transcript/')) json = { student_id: id(2), purpose: url.searchParams.get('purpose') || 'academic',
            ...(url.searchParams.get('purpose') === 'continuing_education' ? { award_count: 2, earned_ceu_milli: 2251 } : {}),
            items: [{ term_code: '26/FA', course_code: 'CE.101',
            course_title: 'Fictional continuing education', ...(url.searchParams.get('purpose') === 'continuing_education'
                ? { term_label_retained: false, earned_ceus: { earned_milli: 1250, completed_on: '2026-08-01' } }
                : { id: id(7), student_id: id(2), credit_type: 'institutional', completed_milli: 3000, grade_code: 'P' }) },
            ...(url.searchParams.get('purpose') === 'continuing_education' ? [{
                term_code: '25/SP', term_label_retained: true, course_code: 'CE.102', course_title: 'Fictional second award',
                earned_ceus: { earned_milli: 1001, completed_on: '2025-05-05' },
            }] : [])] };
        return route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /View unofficial record/ }).click();
    await expect(page.locator('#campus-dialog')).toContainText('Credits earned');
    await expect(page.locator('#campus-dialog')).not.toContainText('Earned CEUs');
    await page.getByRole('button', { name: 'Close details', exact: true }).click();
    await page.getByRole('button', { name: 'View CEU record', exact: true }).click();
    await expect(page.locator('#campus-dialog')).toContainText('Unofficial continuing education record');
    await expect(page.locator('#campus-dialog')).toContainText('1.25 CEUs');
    await expect(page.locator('#campus-dialog')).toContainText('Total earned CEUs · 2.251 CEUs');
    await expect(page.getByRole('cell', { name: '26/FA · Current term label', exact: true })).toBeVisible();
    await expect(page.getByRole('cell', { name: '25/SP', exact: true })).toBeVisible();
    await expect(page.locator('#campus-dialog')).not.toContainText('Credits earned');
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(errors).toEqual([]);
});

test('student-read staff can browse CEU attempts and return without registration or gradebook grants', async ({ page }) => {
    const f = await fixture(page, { list: true, readOnly: true });
    await expect(page.getByRole('button', { name: /CE.101 · Fictional continuing education/ })).toBeVisible();
    await page.getByRole('button', { name: 'More CEU records', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('No CEU-bearing attempts appear on this page.');
    await page.getByRole('button', { name: 'Previous CEU records', exact: true }).click();
    await page.getByRole('button', { name: /CE.101 · Fictional continuing education/ }).click();
    await expect(page.getByRole('button', { name: 'Review earned CEUs', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to CEU records', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Earned CEU records');
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Alex Example');
    expect(f.errors).toEqual([]);
});

for (const layout of ['phone', 'enlarged text']) {
    test(`withdrawn CEUs keep a separate completion date through review and history (${layout})`, async ({ page }) => {
        const f = await fixture(page, { withdrawn: true, list: true });
        await page.getByRole('button', { name: /CE.101 · Fictional continuing education/ }).click();
        await expect(page.locator('#drawer-body')).toContainText('enrollment stays withdrawn and academic earned credit stays zero');
        await enter(page);
        await page.getByLabel('Verified CEU completion date', { exact: true }).fill('2026-08-02');
        await page.getByRole('button', { name: 'Earned CEU history', exact: true }).click();
        await page.getByRole('button', { name: 'Return to CEU decision', exact: true }).click();
        await expect(page.getByLabel('Verified CEU completion date', { exact: true })).toHaveValue('2026-08-02');
        await page.setViewportSize({ width: layout === 'phone' ? 320 : 1280, height: 812 });
        if (layout === 'enlarged text') {
            const rootSize = await page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).fontSize));
            await page.route('**/fixtures/withdrawn-ceu-enlarged.css', route => route.fulfill({ contentType: 'text/css',
                body: `html {font-size:${rootSize * 2}px!important;}` }));
            await page.addStyleTag({ url: '/fixtures/withdrawn-ceu-enlarged.css' });
        }
        await accessible(page);
        await page.getByRole('button', { name: 'Review earned CEUs', exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('2026-08-02');
        expect(f.calls.find(c => c.path.endsWith('/review/')).data).toMatchObject({ completed_on: '2026-08-02', earned_milli: 1234 });
        await page.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('Earned CEU decision recorded.');
        await page.getByRole('button', { name: 'Back to CEU records', exact: true }).click();
        await expect(page.locator('#drawer-title')).toHaveText('Earned CEU records');
        expect(f.errors).toEqual([]);
    });
}

test('withdrawn CEU authority explains the extra duty without exposing protected history', async ({ page }) => {
    const f = await fixture(page, { withdrawn: true, readOnly: true });
    await expect(page.locator('#drawer-body')).toContainText('both earned-CEU and closed-record permissions');
    await expect(page.getByLabel('Verified CEU completion date', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Earned CEU history', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toBeVisible();
    expect(f.errors).toEqual([]);
});

for (const ungraded of [true, false]) test(`${ungraded ? 'ungraded' : 'graded'} CEUs use an independent completion date and preserve it through review`, async ({ page }) => {
    const f = await fixture(page, { ungraded, academicDate: '2026-08-03' });
    const completion = page.getByLabel('Verified CEU completion date', { exact: true });
    await expect(completion).toHaveValue(ungraded ? '' : '2026-08-03');
    await expect(page.locator('#drawer-body')).toContainText('An academic grade is not required');
    await page.getByLabel('Earned continuing education units (CEUs)', { exact: true }).fill('1.000');
    await page.getByLabel('Reason and institutional completion evidence', { exact: true })
        .fill('Fictional verified professional development completion.');
    await page.getByRole('checkbox', { name: /I verified the institutional evidence/ }).check();
    if (ungraded) {
        await page.getByRole('button', { name: 'Review earned CEUs', exact: true }).click();
        expect(f.calls.filter(call => call.path.endsWith('/review/'))).toHaveLength(0);
    }
    await completion.fill('2026-08-02');
    await page.getByLabel('Effective date of this CEU decision', { exact: true }).fill('2026-08-02');
    await page.getByRole('button', { name: 'Review earned CEUs', exact: true }).click();
    expect(f.calls.find(call => call.path.endsWith('/review/')).data)
        .toMatchObject({ earned_milli: 1000, completed_on: '2026-08-02', effective_on: '2026-08-02' });
    await page.getByRole('button', { name: 'Change CEU decision', exact: true }).click();
    await expect(completion).toHaveValue('2026-08-02');
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    await page.getByRole('button', { name: 'Review earned CEUs', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Earned CEU decision recorded.');
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Alex Example');
    expect(f.errors).toEqual([]);
});
