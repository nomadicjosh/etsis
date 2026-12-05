const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id,
    credit: f.credit_id, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?ceus=1'); await register(page);
    const registered = await facts(page), office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    return { ids, office, registered, base: `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${registered.enrollment_id}/` };
}
async function openCeus(state) {
    const { office } = state; await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Earned CEU records');
    await office.getByRole('button', { name: new RegExp(`^${state.ids.course_code.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} ·`) }).click();
}
async function review(office, value, completion = '2026-08-09') {
    const revoke = value === null;
    await office.getByLabel('Earned CEU decision', { exact: true }).selectOption(revoke ? 'revoke' : 'value');
    if (!revoke) await office.getByLabel('Earned continuing education units (CEUs)', { exact: true }).fill(value);
    await office.getByLabel('Verified CEU completion date', { exact: true }).fill(completion);
    await office.getByLabel('Reason and institutional completion evidence', { exact: true }).fill('Fictional confidential independent CEU evidence.');
    await office.getByRole('checkbox', { name: 'I verified the institutional evidence and the separate academic-credit and billing consequences.', exact: true }).check();
    await office.getByRole('button', { name: 'Review earned CEUs', exact: true }).click();
}
async function recover(office, loseRead = false) {
    let original, receipt, attempts = 0, failRead = false;
    if (loseRead) await office.route('**/earned-ceus/view/', async route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current CEU read.' } }); }
        await route.continue();
    });
    await office.route('**/earned-ceus/confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            original = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!loseRead) return route.abort('failed');
            failRead = true; return route.fulfill({ response });
        }
        expect(data).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled(); await expect(office.getByRole('button', { name: 'Change CEU decision', exact: true })).toBeDisabled();
    await office.keyboard.press('Escape'); await expect(office.locator('#record-drawer')).toBeVisible();
    await retry.focus(); await office.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    await expect(office.locator('#drawer-body')).toContainText('Earned CEU decision recorded.');
    await office.unroute('**/earned-ceus/confirm/'); if (loseRead) await office.unroute('**/earned-ceus/view/');
    expect(attempts).toBe(2); return { original, receipt };
}
async function ownerRecord(page, state, value) {
    await page.goto('/portal/student/transcripts/'); await page.getByRole('button', { name: 'View CEU record', exact: true }).click();
    const dialog = page.getByRole('dialog'); await expect(dialog).toContainText('Unofficial continuing education record');
    if (value !== null) await expect(dialog).toContainText(value + ' CEUs');
    expect(await dialog.innerText()).not.toMatch(/confidential|Credits earned|GPA|review_token/);
    const record = await json(page, `/portal/api/students/${state.ids.student}/transcript/?purpose=continuing_education`, undefined, {});
    expect(JSON.stringify(record)).not.toMatch(/confidential|actor_id|review_token|grade_points_milli/);
    return record;
}
async function blockedDrop(page, state) {
    await page.goto('/portal/student/registration/');
    const planned = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/drop-review/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const response = await planned;
    if (response.status() === 200) {
        const command = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/drop/');
        await page.getByRole('dialog').getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
        expect((await command).status()).toBe(422);
    } else expect(response.status()).toBe(422);
}
async function drop(page) {
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const done = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/drop/');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    expect((await done).status()).toBe(200); await expect(page.getByRole('dialog')).toBeHidden();
}
async function reinstatement(state) {
    const { office } = state; await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Registration history');
    await office.getByRole('button', { name: 'Reinstate this withdrawal', exact: true }).click();
    await office.getByLabel('Reason for reinstating this withdrawal').fill('Fictional verified registration and independent CEU histories.');
    await office.getByRole('button', { name: 'Review reinstatement', exact: true }).click();
}

test('independent CEUs remain separate from ungraded academic work and explicit zero blocks early removal until revocation', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state;
    await openCeus(state); await review(office, '1');
    const award = await recover(office); const before = await facts(page); expect(identity(before)).toEqual(identity(state.registered));
    const current = await json(office, base + 'earned-ceus/view/', {});
    expect(current).toMatchObject({ completed_on: null, earned_ceus: { earned_milli: 1000, completed_on: '2026-08-09' } });
    await ownerRecord(page, state, '1');
    const academic = await json(page, `/portal/api/students/${ids.student}/transcript/`, undefined, {});
    expect(academic.items[0]).toMatchObject({ grade_code: null, completed_milli: 0 });
    expect(JSON.stringify(academic)).not.toMatch(/earned_ceus|ceu_milli/);
    await blockedDrop(page, state); expect(await facts(page)).toEqual(before);
    await review(office, '0'); const zero = await recover(office, true);
    const zeroFacts = await facts(page); expect(identity(zeroFacts)).toEqual(identity(before));
    expect((await ownerRecord(page, state, '0')).items).toHaveLength(1);
    await blockedDrop(page, state); expect(await facts(page)).toEqual(zeroFacts);
    await review(office, null); const revoked = await recover(office);
    expect((await ownerRecord(page, state, null)).items).toEqual([]);
    await drop(page); const removed = await facts(page);
    expect(removed).toMatchObject({ enrollment_id: null, credit_id: null, student_credits: 0, balance_minor: 0 });
    for (const accepted of [award, zero, revoked]) expect(await json(office, base + 'earned-ceus/confirm/', accepted.original)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(removed); expect((await ownerRecord(page, state, null)).items).toEqual([]);
    expect((await post(page, base + 'earned-ceus/confirm/', award.original)).status()).toBe(403);
    expect((await post(office, base + 'earned-ceus/confirm/', award.original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('withdrawn CEUs require closed-record authority and a fresh reinstatement review preserves later zero and revocation decisions', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state;
    await page.request.post('/fixture/advance/?phase=withdrawal'); await drop(page);
    const withdrawn = await facts(page); expect(withdrawn.enrollment_status).toBe('W');
    await openCeus(state); await review(office, '1', '2026-08-19');
    await page.request.post('/fixture/ceu-authority/?closed=1');
    await office.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await office.locator('#drawer-body').innerText()).not.toContain('confidential'); expect(await facts(page)).toEqual(withdrawn);
    await page.request.post('/fixture/ceu-authority/?closed=1&restore=1');
    await openCeus(state); await review(office, '1', '2026-08-19'); const first = await recover(office);
    const old = await json(office, base + 'reinstatement/review/', { reason: 'Fictional original independent CEU basis.' });
    expect(old.ceu_preservation).toMatchObject({ decision_count: 1, award: { earned_milli: 1000 } });
    await review(office, '0', '2026-08-19'); const zero = await recover(office, true); const zeroFacts = await facts(page);
    await json(office, base + 'reinstatement/confirm/', old, staff, 409); expect(await facts(page)).toEqual(zeroFacts);
    await reinstatement(state);
    await office.setViewportSize({ width: 320, height: 950 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    let restored;
    await office.route('**/reinstatement/confirm/', async route => {
        restored = payload(route.request()); const response = await route.fetch(); expect(response.status()).toBe(200); await route.abort('failed');
    }, { times: 1 });
    await office.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect.poll(async () => (await facts(page)).enrollment_status).toBe(state.registered.enrollment_status);
    await office.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Enrollment reinstated.');
    expect(identity(await facts(page))).toEqual(identity(withdrawn));
    await ownerRecord(page, state, '0');
    await openCeus(state); await review(office, null, '2026-08-19'); const revoked = await recover(office);
    const final = await facts(page);
    await json(office, base + 'reinstatement/confirm/', restored);
    for (const accepted of [first, zero, revoked]) expect(await json(office, base + 'earned-ceus/confirm/', accepted.original)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(final); expect((await ownerRecord(page, state, null)).items).toEqual([]);
    const history = await json(office, base + 'earned-ceus/history/', {});
    expect(history.items.map(item => item.after.earned_milli)).toEqual([1000, 0, null]);
});
