const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register, drop } = require('./student-workflows-helpers.cjs');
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
async function setup(page, drafts = false) {
    const ids = await start(page, '?ceus=1' + (drafts ? '&ceu_drafts=1' : '')); await register(page);
    const registered = await facts(page), office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    return { ids, office, registered, base: `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${registered.enrollment_id}/` };
}
async function openCeuList(state) {
    const { office } = state; await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Earned CEU records');
}
async function openCeus(state) {
    await openCeuList(state);
    const { office } = state;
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
    const archive = `/sis/students/${ids.student}/earned-ceus/records/`;
    const historyPath = base + 'earned-ceus/history/';
    let archiveReads = 0;
    await office.route('**' + archive, route => {
        if (payload(route.request()).removed && ++archiveReads === 1) {
            return route.fulfill({ status: 503, json: { error: 'Fictional unavailable removed CEU read.' } });
        }
        return route.continue();
    });
    await openCeuList(state);
    await expect(office.locator('[data-ceu-record]')).toHaveCount(0);
    await office.getByRole('button', { name: 'Removed attempts with CEU history', exact: true }).click();
    await office.getByRole('button', { name: 'Retry CEU evidence read', exact: true }).press('Enter');
    await expect(office.locator('[data-ceu-record]')).toHaveCount(1);
    expect(archiveReads).toBe(2);
    await office.locator('[data-ceu-record]').press('Enter');
    const drawer = office.locator('#drawer-body');
    const archivedView = await json(office, base + 'earned-ceus/view/', { removed: true });
    expect(archivedView.removed_at).toMatch(/^2026-08-10T/);
    expect(archivedView.earned_ceus.completed_on).toBe('2026-08-09');
    await expect(drawer).toContainText('Effective enrollment removal');
    await expect(drawer).toContainText('Award revoked before removal');
    await expect(drawer.getByRole('button', { name: 'Review earned CEUs', exact: true })).toHaveCount(0);
    await drawer.getByRole('button', { name: 'Earned CEU history', exact: true }).press('Enter');
    await expect(drawer).toContainText('Fictional confidential independent CEU evidence.');
    const retained = await json(office, historyPath,{ removed:true });
    expect(retained.items.map(row => row.after.earned_milli)).toEqual([1000,0,null]);
    expect(retained).toMatchObject({removed:true,student_id:ids.student,enrollment_id:state.registered.enrollment_id,cursor:null});
    await drawer.getByRole('button', { name: 'Return to removed attempt', exact: true }).press('Enter');
    await drawer.getByRole('button', { name: 'Back to CEU records', exact: true }).press('Enter');
    await expect(drawer.locator('[data-ceu-record]')).toBeFocused();
    await page.request.post('/fixture/ceu-authority/?closed=1');
    await json(office,archive,{ removed:true },staff,403);
    await json(office,base+'earned-ceus/view/',{ removed:true },staff,403);
    await json(office,historyPath,{ removed:true },staff,403);
    expect((await json(office,archive,{})).can_read_removed).toBe(false);
    await page.request.post('/fixture/ceu-authority/?closed=1&restore=1');
    const oldRevision = await json(office,base+'earned-ceus/view/',{ removed:true });
    await json(office, base + 'earned-ceus/review/', { expected_version: oldRevision.expected_version,
        expected_position: oldRevision.expected_position, earned_milli:1000, effective_on:'2026-08-10',
        completed_on:'2026-08-09', reason:'Fictional attempt to change the removed entry.', acknowledged:true },staff,404);
    await office.unroute('**' + archive);
    for (const accepted of [award, zero, revoked]) expect(await json(office, base + 'earned-ceus/confirm/', accepted.original)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(removed); expect((await ownerRecord(page, state, null)).items).toEqual([]);
    expect((await post(page, base + 'earned-ceus/confirm/', award.original)).status()).toBe(403);
    expect((await post(office, base + 'earned-ceus/confirm/', award.original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).not.toBe(state.registered.enrollment_id);
    expect(await json(office, base + 'earned-ceus/view/', { removed: true })).toEqual(archivedView);
    expect((await ownerRecord(page, state, null)).items).toEqual([]);
    expect(await facts(page)).toEqual(replacement);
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
    await office.getByRole('button', { name: 'Retry original request', exact: true }).click();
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

async function decideCeus(state, amount, reason) {
    const base = state.base + 'earned-ceus/';
    const source = await json(state.office, base + 'view/', {});
    const plan = await json(state.office, base + 'review/', { expected_version: source.expected_version, expected_position: source.expected_position,
        earned_milli: amount, effective_on: source.today, completed_on: '2026-08-09', reason, acknowledged: true });
    const original = { command: plan.command, review_token: plan.review_token };
    return { original, receipt: await json(state.office, base + 'confirm/', original) };
}

test('original CEU confirmation and required-current recovery preserve later genuine zero and revocation decisions', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state; await openCeus(state); await review(office, '1');
    let original, receipt, attempts = 0, failRead = false;
    await office.route('**/earned-ceus/confirm/', async route => {
        const instruction = payload(route.request());
        if (++attempts === 1) { original = instruction; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(instruction).toEqual(original); await route.continue();
    });
    await office.route('**/earned-ceus/view/', async route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current CEU source.' } }); }
        await route.continue();
    });
    await office.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    const check = office.getByRole('button', { name: 'Check saved CEU decision', exact: true });
    const receiptPath = base + 'earned-ceus/receipts/' + original.command.operation_id + '/';
    await json(page, receiptPath, undefined, {}, 403);
    expect(await json(office, receiptPath, undefined)).toEqual(receipt);
    const zero = await decideCeus(state, 0, 'Fictional independently reviewed zero CEU correction.');
    const afterZero = await facts(page); failRead = true;
    const failed = office.waitForResponse(response => new URL(response.url()).pathname === base + 'earned-ceus/view/' && response.status() === 409);
    await check.click(); await failed; await expect(retry).toBeEnabled();
    await expect(office.getByRole('button', { name: 'Change CEU decision', exact: true })).toBeDisabled();
    await office.keyboard.press('Escape'); await office.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(retry).toBeVisible();
    expect(await facts(page)).toEqual(afterZero);
    const revoked = await decideCeus(state, null, 'Fictional later evidenced CEU revocation.'); const afterRevocation = await facts(page);
    await check.press('Enter'); await expect(retry).toHaveCount(0); await expect(office.locator('#drawer-body')).toContainText('The original CEU decision is confirmed.');
    await expect(office.locator('#drawer-body')).toContainText('No earned CEUs'); expect(attempts).toBe(1);
    await expect(office.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue('');
    await expect(office.getByRole('checkbox')).not.toBeChecked();
    for (const accepted of [{ original, receipt }, zero, revoked]) expect(await json(office, base + 'earned-ceus/confirm/', accepted.original)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(afterRevocation); expect(identity(afterRevocation)).toEqual(identity(state.registered));
    expect((await ownerRecord(page, state, null)).items).toEqual([]);
    const current = await json(office, base + 'earned-ceus/view/', {});
    expect(current).toMatchObject({ completed_on: null, earned_ceus: { earned_milli: null, completed_on: '2026-08-09' } });
    const history = await json(office, base + 'earned-ceus/history/', {}); expect(history.items.map(item => item.after.earned_milli)).toEqual([1000, 0, null]);
    await office.getByLabel('Reason and institutional completion evidence', { exact: true }).fill('Fictional unfinished CEU evidence after recovery.');
    await page.request.post('/fixture/ceu-authority/'); await office.getByRole('button', { name: 'Reload current academic evidence', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await page.request.post('/fixture/ceu-authority/?restore=1'); await openCeus(state);
    await expect(office.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue(''); expect(await facts(page)).toEqual(afterRevocation);
    expect((await post(office, base + 'earned-ceus/confirm/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await office.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('earned CEU receipt recovery after tab closure finds the original decision on a removed attempt', async ({ page }) => {
    const state = await setup(page), { office, base } = state;
    await openCeus(state); await review(office, '1');
    const drawer = office.locator('#drawer-body');
    const operation = await drawer.getByText('CEU decision reference', { exact: true }).locator('..').locator('dd').textContent();
    const path = base + 'earned-ceus/receipts/' + operation + '/';
    await json(office, path, undefined, staff, 404);
    let receipt;
    await office.route('**/earned-ceus/confirm/', async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        receipt = await response.json();
        await route.abort('failed');
    });
    await drawer.getByRole('button', { name: 'Confirm CEU decision', exact: true }).click();
    await expect(drawer.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    expect(receipt.operation_id).toBe(operation);
    await office.close();
    const fresh = await page.context().newPage();
    await fresh.setExtraHTTPHeaders(staff);
    await fresh.goto('/admin/');
    const context = { ...state, office: fresh };
    await decideCeus(context, null, 'Fictional independently reviewed revocation before removal.');
    await drop(page);
    const removed = await facts(page);
    expect(removed).toMatchObject({ enrollment_id: null, credit_id: null, balance_minor: 0 });
    let confirmations = 0;
    fresh.on('request', request => { if (request.url().endsWith('/earned-ceus/confirm/')) confirmations++; });
    const archive = `/sis/students/${state.ids.student}/earned-ceus/records/`;
    expect((await json(fresh, archive, { removed: true, enrollment_id: state.registered.enrollment_id })).items)
        .toHaveLength(1);
    let unavailableExact = true;
    await fresh.route('**/earned-ceus/records/', async route => {
        const input = payload(route.request());
        if (!input.removed) return route.continue();
        if (!input.enrollment_id) {
            const response = await route.fetch();
            const data = await response.json();
            return route.fulfill({ response, json: { ...data, items: [], next_after: null } });
        }
        if (unavailableExact) {
            unavailableExact = false;
            return route.fulfill({ status: 409, json: {} });
        }
        expect(input).toEqual({ removed: true, enrollment_id: state.registered.enrollment_id });
        return route.continue();
    });
    await openCeuList(context);
    await fresh.getByRole('button', { name: 'Removed attempts with CEU history', exact: true }).click();
    const search = fresh.getByLabel('Enrollment attempt reference', { exact: true });
    const attempt = fresh.locator(`[data-ceu-record][aria-describedby="ceu-attempt-${state.registered.enrollment_id}"]`);
    await expect(search).toBeVisible();
    await expect(attempt).toHaveCount(0);
    await search.fill(state.registered.enrollment_id.toLowerCase());
    await fresh.getByRole('button', { name: 'Find CEU attempt', exact: true }).press('Enter');
    const retryExact = fresh.getByRole('button', { name: 'Retry CEU evidence read', exact: true });
    await expect(retryExact).toBeEnabled();
    const found = fresh.waitForResponse(response => response.url().endsWith(archive) && response.status() === 200);
    await retryExact.press('Enter');
    expect((await (await found).json()).items).toHaveLength(1);
    await expect(attempt).toBeFocused();
    await attempt.press('Enter');
    const current = fresh.locator('#drawer-body');
    const finder = current.getByRole('button', { name: 'Find saved CEU decision', exact: true });
    await finder.press('Enter');
    const field = current.getByLabel('CEU decision reference', { exact: true });
    await expect(field).toBeFocused();
    await field.fill(state.registered.enrollment_id);
    const check = current.getByRole('button', { name: 'Check saved CEU decision', exact: true });
    await check.press('Enter');
    await expect(current).toContainText('No saved CEU decision was found');
    await field.fill(operation.toLowerCase());
    await fresh.route('**/earned-ceus/receipts/**', route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    await check.press('Enter');
    await expect(current).toContainText('Check the same reference again');
    await expect(field).toHaveValue(operation);
    const compared = fresh.waitForResponse(response => response.url().endsWith(path + '?compare=1'));
    await check.press('Enter');
    const comparison = await compared;
    expect(comparison.status()).toBe(200);
    expect(comparison.headers()['cache-control']).toContain('no-store');
    expect(await comparison.json()).toMatchObject({ student_id: state.ids.student,
        enrollment_id: state.registered.enrollment_id, removed: true,
        original_award: { earned_milli: 1000 }, current_award: { earned_milli: null } });
    await expect(current).toContainText('The original CEU decision is confirmed');
    await expect(current).toContainText(operation);
    await expect(current.getByText('CEUs on the original decision', { exact: true }).locator('..')).toContainText('1 CEUs');
    await expect(current.getByText('Current earned CEUs', { exact: true }).locator('..')).toContainText('No earned CEUs');
    await expect(current).not.toContainText('Fictional confidential independent CEU evidence.');
    expect(await json(fresh, path, undefined)).toEqual(receipt);
    await current.getByRole('button', { name: 'Return to CEU evidence', exact: true }).press('Enter');
    await expect(finder).toBeFocused();
    await expect(current).toContainText('Award revoked before removal');
    await current.getByRole('button', { name: 'Back to CEU records', exact: true }).press('Enter');
    await expect(attempt).toBeFocused();
    await current.getByRole('button', { name: 'Return to CEU records page', exact: true }).press('Enter');
    await expect(search).toHaveValue('');
    await expect(attempt).toHaveCount(0);
    await search.fill(state.registered.enrollment_id);
    await fresh.getByRole('button', { name: 'Find CEU attempt', exact: true }).press('Enter');
    await expect(attempt).toBeFocused();
    await attempt.press('Enter');
    await finder.press('Enter');
    await field.fill(operation);
    await page.request.post('/fixture/ceu-authority/?closed=1');
    await check.press('Enter');
    await expect(current).toContainText('Private workflow details have been cleared');
    await expect(field).toHaveCount(0);
    expect(confirmations).toBe(0);
    expect(await facts(page)).toEqual(removed);
});

test('genuine CEU attempt and history reads recover exact pages while actual duty loss retires an earlier accepted history reply', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state;
    const accepted = [];
    for (let n = 0; n < 11; n++) accepted.push(await decideCeus(state, n % 2 === 0 ? 1000 : 0, `Fictional separately evidenced CEU decision ${n + 1}.`));
    const before = await facts(page); let recordReads = 0;
    await office.route('**/earned-ceus/records/', async route => {
        if (++recordReads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted attempt discovery.' } });
        await route.continue();
    });
    await office.goto('/admin/workspace/students/'); await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click(); await recordAction(office, 'Earned CEU records');
    await office.getByRole('button', { name: 'Retry CEU evidence read', exact: true }).click(); expect(recordReads).toBe(2); await office.unroute('**/earned-ceus/records/');
    await office.locator('[data-ceu-record]').click();
    await office.getByLabel('Reason and institutional completion evidence', { exact: true }).fill('  Fictional unfinished private CEU draft.  ');
    await office.getByRole('button', { name: 'Earned CEU history', exact: true }).click();
    let failedCursor, pageReads = 0;
    await office.route('**/earned-ceus/history/', async route => {
        const input = payload(route.request());
        if (input.cursor) {
            if (++pageReads === 1) { failedCursor = input; return route.fulfill({ status: 503, json: { error: 'Fictional interrupted retained CEU page.' } }); }
            expect(input).toEqual(failedCursor);
        }
        await route.continue();
    });
    await office.getByRole('button', { name: 'Older history', exact: true }).click(); await office.getByRole('button', { name: 'Retry CEU evidence read', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Previous history page', exact: true })).toBeVisible(); expect(pageReads).toBe(2); await office.unroute('**/earned-ceus/history/');
    let release, arrived; const gate = new Promise(resolve => { release = resolve; }), held = new Promise(resolve => { arrived = resolve; });
    await office.route('**/earned-ceus/history/', async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200); arrived(); await gate; await route.fulfill({ response });
    }, { times: 1 });
    await office.getByRole('button', { name: 'Previous history page', exact: true }).click(); await held;
    await office.getByRole('button', { name: 'Return to CEU decision', exact: true }).click();
    await expect(office.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue('  Fictional unfinished private CEU draft.  ');
    await page.request.post('/fixture/ceu-authority/'); await office.getByRole('button', { name: 'Earned CEU history', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    const retired = office.waitForResponse(response => new URL(response.url()).pathname === base + 'earned-ceus/history/' && response.status() === 200);
    release(); await retired; await office.waitForLoadState('networkidle');
    await expect(office.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveCount(0);
    await expect(office.locator('#drawer-body')).not.toContainText('unfinished private CEU draft');
    const minimized = await json(office, base + 'earned-ceus/view/', {}); expect(minimized).toMatchObject({ can_manage: false, can_record: false, earned_ceus: { earned_milli: 1000 } });
    expect(await facts(page)).toEqual(before); await page.request.post('/fixture/ceu-authority/?restore=1');
    await openCeus(state); await expect(office.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue('');
    expect(await json(office, base + 'earned-ceus/confirm/', accepted[0].original)).toEqual(accepted[0].receipt); expect(await facts(page)).toEqual(before);
    await expect(office.getByRole('region', { name: 'Student directory privacy', exact: true })).toContainText('Fictional Browser Student');
});


const draftButton = (page, name) => page.getByRole('button', { name, exact: true });
const draftMode = page => page.getByLabel('CEU declaration', { exact: true });
const draftValue = page => page.getByLabel('Continuing education units (CEUs)', { exact: true });
const draftPath = (state, kind) => `/sis/ui/catalog/${kind}/${kind === 'courses' ? state.ids.ceu_course : state.ids.section}/ceus/`;
async function openDeclaration(state, kind = 'sections') {
    const { office, ids } = state; await office.goto(`/admin/workspace/${kind}/`);
    await draftButton(office, kind === 'courses' ? 'Computing' : `${ids.course_code}-01`).click();
    await recordAction(office, kind === 'courses' ? 'Course CEUs' : 'Offered CEUs');
}
async function saveDeclaration(state, kind, mode, milli) {
    const path = draftPath(state, kind), current = await json(state.office, path);
    return json(state.office, path, { mode, ceu_milli: milli, revision: current.revision });
}
async function publishCeuCourse(state) {
    const base = `/sis/courses/${state.ids.ceu_course}/publication/`;
    const review = await json(state.office, base + 'review/', { reason: 'Fictional separate CEU declaration publication.' });
    return json(state.office, base + 'commit/', { review_token: review.review_token });
}

test('offered CEU draft recovery preserves actual independent awards through later settings and future offering publication', async ({ page }) => {
    test.setTimeout(180000); const state = await setup(page, true), { office, ids, base } = state;
    await openCeus(state); await review(office, '0.75');
    const awardResponse = office.waitForResponse(response => new URL(response.url()).pathname.endsWith('/earned-ceus/confirm/'));
    await draftButton(office, 'Confirm CEU decision').click(); expect((await awardResponse).status()).toBe(200);
    await expect(office.locator('#drawer-body')).toContainText('Earned CEU decision recorded.');
    const awarded = await facts(page); await openDeclaration(state); await draftMode(office).selectOption('fixed'); await draftValue(office).fill('0.000');
    let writes = 0; await office.route('**/catalog/sections/*/ceus/', async route => {
        if (route.request().method() !== 'POST') return route.continue(); writes++; const response = await route.fetch(); expect(response.status()).toBe(200); await route.abort('failed');
    });
    await draftButton(office, 'Save CEU draft').click(); await expect(office.locator('#drawer-body')).toContainText('The save result is unknown'); await office.unroute('**/catalog/sections/*/ceus/');
    expect(await facts(page)).toEqual(awarded); await saveDeclaration(state, 'sections', 'fixed', 2500);
    let reads = 0; await office.route('**/catalog/sections/*/ceus/', async route => {
        if (route.request().method() === 'GET' && ++reads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional private interrupted CEU declaration read.' } }); await route.continue();
    });
    await draftButton(office, 'Compare current CEU settings').click(); await draftButton(office, 'Retry CEU settings read').click();
    await expect(office.getByRole('region', { name: 'Current saved CEU settings' })).toContainText('2.5 CEUs');
    await expect(office.getByRole('region', { name: 'Your unfinished CEU draft' })).toContainText('0.000 CEUs');
    await draftButton(office, 'Replace CEU draft with current settings').click(); await draftButton(office, 'Review publication').click();
    await expect(office.locator('#drawer-title')).toHaveText('Published section details'); await draftButton(office, 'Back to section').click(); await recordAction(office, 'Offered CEUs');
    await expect(draftValue(office)).toHaveValue('2.5'); expect(writes).toBe(1); expect(await facts(page)).toEqual(awarded);
    const publication = `/sis/sections/${ids.section}/publication/`, source = await json(office, publication + 'setup/', {});
    const planned = await json(office, publication + 'review/', { instruction_starts_on: source.term.starts_on,
        instruction_ends_on: source.term.ends_on, reason: 'Fictional future offered CEU declaration.', create_in_moodle: false });
    const published = await json(office, publication + 'commit/', { review_token: planned.review_token });
    const amendment = await json(office, publication + 'amendment-review/', { version_id: published.operation_id, reason: 'Fictional future CEU offering references.' });
    await json(office, publication + 'amend/', { review_token: amendment.review_token }); const amended = await facts(page);
    expect(identity(amended)).toEqual(identity(awarded));
    const retained = await json(office, base + 'earned-ceus/view/', {});
    expect(retained).toMatchObject({ offered_milli: 1250, earned_ceus: { earned_milli: 750, completed_on: '2026-08-09' }, completed_on: null });
    await ownerRecord(page, state, '0.75');
    const academic = await json(page, `/portal/api/students/${ids.student}/transcript/`, undefined, {});
    expect(academic.items[0]).toMatchObject({ attempted_milli: 3000, completed_milli: 0, grade_code: null });
    const discovery = await json(page, '/portal/api/courses/', undefined, {});
    expect(discovery.items.find(item => item.id === ids.section).continuing_education).toEqual({ ceu_milli: 2500 });
    expect((await page.request.get(draftPath(state, 'sections'))).status()).toBe(403);
    expect((await page.request.post(draftPath(state, 'sections'), { headers: staff, form: { _workspace_json: '{}' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(amended);
});

test('course CEU draft recovery preserves explicit zero and no-CEU publications while stale sources and actual duty loss retain accepted student facts', async ({ page }) => {
    test.setTimeout(180000); const state = await setup(page, true), { office, ids } = state;
    const award = await decideCeus(state, 750, 'Fictional independent prior CEU completion evidence.'), before = await facts(page);
    await openDeclaration(state, 'courses'); await draftMode(office).selectOption('fixed'); await draftValue(office).fill('0.000');
    await office.route('**/catalog/courses/*/ceus/', async route => {
        if (route.request().method() !== 'POST') return route.continue(); const response = await route.fetch(); expect(response.status()).toBe(200); await route.abort('failed');
    });
    await draftButton(office, 'Save CEU draft').click(); await expect(office.locator('#drawer-body')).toContainText('The save result is unknown'); await office.unroute('**/catalog/courses/*/ceus/');
    await saveDeclaration(state, 'courses', 'none', null); await draftButton(office, 'Compare current CEU settings').click();
    await expect(office.getByRole('region', { name: 'Current saved CEU settings' })).toContainText('No CEUs'); await expect(office.getByRole('region', { name: 'Your unfinished CEU draft' })).toContainText('0.000 CEUs');
    await draftButton(office, 'Use current source and keep my CEU draft').click(); await expect(draftValue(office)).toHaveValue('0.000');
    await draftButton(office, 'Save CEU draft').click(); await expect(draftButton(office, 'Review publication')).toBeVisible(); const zero = await publishCeuCourse(state);
    await saveDeclaration(state, 'courses', 'fixed', 2000);
    await draftMode(office).selectOption('none'); await draftButton(office, 'Save CEU draft').click();
    await expect(office.locator('#drawer-body')).toContainText('Compare current settings before saving again');
    await draftButton(office, 'Compare current CEU settings').click(); await draftButton(office, 'Use current source and keep my CEU draft').click();
    await draftButton(office, 'Save CEU draft').click(); await expect(draftButton(office, 'Review publication')).toBeVisible(); const none = await publishCeuCourse(state);
    const publications = await json(office, `/sis/courses/${ids.ceu_course}/publication/page/`, { cursor: null });
    expect(publications.items.find(item => item.version_id === zero.operation_id).definition.continuing_education).toEqual({ ceu_milli: 0 });
    expect(publications.items.find(item => item.version_id === none.operation_id).definition.continuing_education).toEqual({ ceu_milli: null });
    const accepted = await facts(page); expect(identity(accepted)).toEqual(identity(before));
    await draftMode(office).selectOption('fixed'); await expect(draftValue(office)).toHaveValue('0.000'); await draftValue(office).fill('3.500');
    let release, arrive; const gate = new Promise(resolve => { release = resolve; }), requested = new Promise(resolve => { arrive = resolve; }); let count = 0;
    await office.route('**/catalog/courses/*/ceus/', async route => {
        if (route.request().method() === 'GET' && ++count === 1) { const response = await route.fetch(); expect(response.status()).toBe(200); arrive(); await gate; return route.fulfill({ response }); } await route.continue();
    });
    await draftButton(office, 'Compare current CEU settings').click(); await requested; await draftButton(office, 'Return to CEU draft').click();
    await page.request.post('/fixture/ceu-draft-authority/'); await draftButton(office, 'Compare current CEU settings').click(); await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared'); release();
    await expect(office.locator('#drawer-body input')).toHaveCount(0); expect(await facts(page)).toEqual(accepted); await page.request.post('/fixture/ceu-draft-authority/?restore=1');
    await openDeclaration(state, 'courses'); await expect(draftMode(office)).toHaveValue('none'); await expect(draftValue(office)).toHaveValue('');
    expect((await json(office, draftPath(state, 'sections'))).course_continuing_education).toEqual({ ceu_milli: 1250 });
    expect(await json(office, state.base + 'earned-ceus/confirm/', award.original)).toEqual(award.receipt);
    await ownerRecord(page, state, '0.75'); expect(await facts(page)).toEqual(accepted);
});

test('staff correct an archived CEU award and recover its receipt after response loss', async ({ page }) => {
    const state = await setup(page);
    const { office } = state;
    await openCeus(state);
    await review(office, '1');
    const drawer = office.locator('#drawer-body');
    const reference = () => drawer.getByText('CEU decision reference', { exact: true }).locator('..').locator('dd');
    const click = name => drawer.getByRole('button', { name, exact: true }).press('Enter');
    const original = await reference().textContent();
    await click('Confirm CEU decision');
    await expect(drawer.getByLabel('Earned continuing education units (CEUs)', { exact: true })).toHaveValue('1');
    await decideCeus(state, null, 'Fictional revocation before removal.');
    await drop(page);
    const removed = await facts(page);
    await openCeuList(state);
    await click('Removed attempts with CEU history');
    await drawer.locator('[data-ceu-record]').press('Enter');
    await click('Earned CEU history');
    await click('Find archived CEU decision by reference');
    await drawer.getByLabel('CEU decision reference', { exact: true }).fill(original);
    await click('Find archived CEU decision by reference');
    await click('Correct archived CEU award');
    await expect(drawer.getByLabel('Verified CEU completion date', { exact: true })).toHaveAttribute('max', '2026-08-10');
    await json(office, state.base + `earned-ceus/archived-awards/${original}/review/`, {
        expected_version: 0,
        earned_milli: 750,
        completed_on: '2026-08-11',
        reason: 'Fictional evidence dated after the original award.',
    }, staff, 422);
    expect(await facts(page)).toEqual(removed);
    await drawer.getByLabel('Earned continuing education units (CEUs)', { exact: true }).fill('0.75');
    await drawer.getByLabel('Verified CEU completion date', { exact: true }).fill('2026-08-08');
    await drawer.getByLabel('Reason and institutional completion evidence', { exact: true }).fill('Fictional archive correction.');
    await click('Review earned CEUs');
    const archivePath = state.base + `earned-ceus/archived-awards/${original}/`;
    const competing = {
        expected_version: 0,
        earned_milli: 500,
        completed_on: '2026-08-09',
        reason: 'Fictional independently reviewed correction.',
    };
    const competingReview = await json(office, archivePath + 'review/', competing);
    await json(office, archivePath + 'confirm/', {
        ...competing,
        operation_id: competingReview.operation_id,
        review_token: competingReview.review_token,
    });
    const staleConfirmation = office.waitForResponse(response => response.url().endsWith('/archived-awards/' + original + '/confirm/'));
    await click('Confirm CEU decision');
    expect((await staleConfirmation).status()).toBe(409);
    await expect(drawer.getByRole('button', { name: 'Confirm CEU decision', exact: true })).toBeDisabled();
    await click('Change CEU decision');
    await expect(drawer).toContainText('0.5');
    await expect(drawer.getByLabel('Earned continuing education units (CEUs)', { exact: true })).toHaveValue('0.75');
    await expect(drawer.getByLabel('Verified CEU completion date', { exact: true })).toHaveValue('2026-08-08');
    await expect(drawer.getByLabel('Reason and institutional completion evidence', { exact: true }))
        .toHaveValue('Fictional archive correction.');
    expect(await office.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage })))
        .not.toContain('Fictional archive correction.');
    await click('Review earned CEUs');
    const operation = await reference().textContent();
    await office.setViewportSize({ width: 320, height: 950 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer.evaluate(element => element.scrollWidth <= element.clientWidth)).toBe(true);
    let accepted;
    await office.route('**/archived-awards/*/confirm/', async route => {
        accepted = await route.fetch();
        await route.abort('failed');
    }, { times: 1 });
    await click('Confirm CEU decision');
    await expect(drawer.getByRole('button', { name: 'Check saved CEU decision', exact: true })).toBeEnabled();
    expect(accepted.status()).toBe(200);
    await expect(drawer.getByRole('button', { name: 'Change CEU decision', exact: true })).toBeDisabled();
    await office.keyboard.press('Escape');
    await expect(office.locator('#record-drawer')).toBeVisible();
    await expect(drawer.getByRole('button', { name: 'Check saved CEU decision', exact: true })).toBeEnabled();
    const laterInput = { ...competing, expected_version: 2, earned_milli: 625 };
    const laterReview = await json(office, archivePath + 'review/', laterInput);
    await json(office, archivePath + 'confirm/', {
        ...laterInput,
        operation_id: laterReview.operation_id,
        review_token: laterReview.review_token,
    });
    await click('Check saved CEU decision');
    await expect(drawer.getByRole('heading', { name: 'The archived CEU correction is confirmed.' })).toBeFocused();
    await expect(drawer).toContainText(operation);
    await expect(drawer).toContainText('0.75');
    await expect(drawer).toContainText('2026-08-08');
    await expect(drawer).not.toContainText('Current archived quantity');
    await expect(drawer).not.toContainText('0.625');
    await click('Return to CEU evidence');
    await expect(drawer.getByLabel('Earned continuing education units (CEUs)', { exact: true })).toHaveValue('0.625');
    const { history_digest: digest, events, ...currentFacts } = await facts(page);
    const { history_digest: originalDigest, events: originalEvents, ...removedFacts } = removed;
    expect(currentFacts).toEqual(removedFacts);
    expect(events).toBe(originalEvents + 3);
    expect(digest).not.toBe(originalDigest);
    await drawer.getByLabel('Verified CEU completion date', { exact: true }).fill('2026-08-07');
    await drawer.getByLabel('Reason and institutional completion evidence', { exact: true })
        .fill('Fictional evidence supporting a later date-only correction.');
    await click('Review earned CEUs');
    const later = await reference().textContent();
    expect(later).not.toBe(operation);
    const laterConfirmation = office.waitForResponse(response => response.url().endsWith('/confirm/'));
    await click('Confirm CEU decision');
    expect((await laterConfirmation).status()).toBe(200);
    await expect(drawer).toContainText(later);
    await office.route('**/archived-awards/*/history/', async route => {
        const response = await route.fetch();
        const history = await response.json();
        expect(history.items).toHaveLength(4);
        expect(history.through_version).toBe(4);
        history.items.pop();
        await route.fulfill({ response, json: history });
    }, { times: 1 });
    await click('Archived CEU correction history');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('0.625');
    await office.close();
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).not.toBe(state.registered.enrollment_id);
    expect(replacement.enrollment_status).toBe(state.registered.enrollment_status);
    const fresh = await page.context().newPage();
    await fresh.setExtraHTTPHeaders(staff);
    let writes = 0;
    fresh.on('request', request => {
        if (/archived-awards.*\/(review|confirm)\/$/.test(request.url())) writes++;
    });
    await openCeuList({ ...state, office: fresh });
    const reopened = fresh.locator('#drawer-body');
    const press = name => reopened.getByRole('button', { name, exact: true }).press('Enter');
    const direct = `/sis/students/${state.ids.student}/earned-ceus/archived-corrections/receipt/`;
    await press('Find saved archived CEU correction');
    const directInput = reopened.getByLabel('CEU decision reference', { exact: true });
    await expect(directInput).toBeFocused();
    await directInput.fill(original);
    await press('Check saved CEU decision');
    await expect(reopened).toContainText('No saved archived CEU correction was found for this student.');
    await directInput.fill(operation.toLowerCase());
    const found = fresh.waitForResponse(response => response.url().endsWith(direct));
    await press('Check saved CEU decision');
    const reply = await found;
    expect(reply.status()).toBe(200);
    expect(reply.headers()['cache-control']).toContain('no-store');
    expect(reply.headers()['phpdebugbar-id']).toBeUndefined();
    expect(payload(reply.request())).toEqual({ operation_id: operation });
    await expect(reopened.getByRole('status').filter({ hasText: 'The archived CEU correction is confirmed.' })).toBeFocused();
    await expect(reopened).toContainText(original);
    await expect(reopened).toContainText(state.registered.enrollment_id);
    await expect(reopened).not.toContainText(replacement.enrollment_id);
    await expect(reopened).toContainText('2026-08-08');
    await expect(reopened).not.toContainText(/2026-08-07|Fictional archive correction/);
    expect(await facts(page)).toEqual(replacement);
    expect((await post(fresh, direct, { operation_id: operation }, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await press('Back to CEU records');
    await press('Removed attempts with CEU history');
    await reopened.locator('[data-ceu-record]').press('Enter');
    await press('Earned CEU history');
    await press('Find archived CEU decision by reference');
    await reopened.getByLabel('CEU decision reference', { exact: true }).fill(original);
    await press('Find archived CEU decision by reference');
    await press('Correct archived CEU award');
    await expect(reopened.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveValue('');
    await press('Archived CEU correction history');
    await expect(reopened.getByRole('heading', { name: 'Archived CEU correction history', exact: true })).toBeFocused();
    await expect(reopened).toContainText('0.75');
    await expect(reopened).toContainText('2026-08-07');
    await expect(reopened).not.toContainText('Fictional archive correction.');
    await press('Correct archived CEU award');
    await press('Find saved archived CEU correction');
    const lookup = reopened.getByLabel('CEU decision reference', { exact: true });
    await expect(lookup).toBeFocused();
    await lookup.fill(original);
    await press('Check saved CEU decision');
    await expect(reopened).toContainText('No saved CEU decision was found');
    await lookup.fill(operation.toLowerCase());
    await press('Check saved CEU decision');
    await expect(reopened).toContainText('The archived CEU correction is confirmed.');
    await expect(reopened.getByRole('status').filter({ hasText: 'The archived CEU correction is confirmed.' }))
        .toBeFocused();
    await expect(reopened).toContainText(operation);
    await expect(reopened).toContainText('0.75');
    await expect(reopened).toContainText('2026-08-08');
    await expect(reopened).not.toContainText('2026-08-07');
    expect(writes).toBe(0);
    expect(await facts(page)).toEqual(replacement);
    await press('Return to CEU evidence');
    await expect(reopened.getByRole('button', { name: 'Archived CEU correction history', exact: true })).toBeVisible();
    const history = state.base + `earned-ceus/archived-awards/${original}/history/`;
    expect((await page.request.post('/fixture/ceu-authority/?closed=1')).ok()).toBe(true);
    await json(fresh, history, {}, staff, 403);
    await json(fresh, direct, { operation_id: operation }, staff, 403);
    expect((await page.request.post('/fixture/ceu-authority/?closed=1&restore=1')).ok()).toBe(true);
    await press('Find saved archived CEU correction');
    await reopened.getByLabel('CEU decision reference', { exact: true }).fill(operation);
    await fresh.route(`**/archived-awards/*/receipts/${operation}/`, async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        const receipt = await response.json();
        await route.fulfill({ response, json: { ...receipt, enrollment_id: replacement.enrollment_id } });
    }, { times: 1 });
    await press('Check saved CEU decision');
    await expect(reopened).toContainText('Private workflow details have been cleared');
    await expect(reopened).not.toContainText('0.75');
    expect(writes).toBe(0);
    expect(await facts(page)).toEqual(replacement);
    expect((await ownerRecord(page, state, null)).items).toEqual([]);
});
