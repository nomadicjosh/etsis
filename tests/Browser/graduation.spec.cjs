'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const { fixture, open, id, student, pursuit, term, proposal } = require('./support/graduation-fixture.cjs');
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
}

test('eligibility form retains explicit institutional checks and returns to the program record', async ({ page }) => {
    const state = await fixture(page, { eligible: false });
    await open(page);
    await page.getByRole('button', { name: 'Review eligibility', exact: true }).click();
    await page.getByLabel('Credential title', { exact: false }).fill(proposal.title);
    await page.getByLabel('Graduation date', { exact: false }).fill('2026-08-10');
    await page.getByLabel('Graduation term', { exact: false }).selectOption(term);
    await page.getByLabel('I verified the institution’s other graduation requirements and release clearances.', { exact: true }).check();
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional completed academic and office review.');
    await accessible(page);
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional English requirements');
    expect(state.calls.find(c => c.path.endsWith('/graduation/review/')).data.request.attested).toBe(true);
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Eligible for conferral');
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student programs', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

test('a selected group is reviewed and conferred together with CSRF and narrow-screen reflow', async ({ page }) => {
    const state = await fixture(page);
    await open(page);
    await page.getByRole('button', { name: 'Group conferral queue', exact: true }).click();
    await page.getByLabel('Fictional Graduate 1 · S-FIX-1', { exact: true }).check();
    await page.getByLabel('Fictional Graduate 2 · S-FIX-2', { exact: true }).check();
    await page.getByLabel('Reason and supporting evidence', { exact: true }).fill('Fictional reviewed August ceremony.');
    await page.getByRole('button', { name: 'Credential details', exact: true }).first().click();
    await page.getByRole('button', { name: 'Back to conferral queue', exact: true }).click();
    await expect(page.getByLabel('Fictional Graduate 2 · S-FIX-2', { exact: true })).toBeChecked();
    await expect(page.getByLabel('Reason and supporting evidence', { exact: true })).toHaveValue('Fictional reviewed August ceremony.');
    await page.getByRole('button', { name: 'Review selected conferrals', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional Graduate 2');
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    await page.getByRole('button', { name: 'Confer selected group', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('No recorded eligible candidates');
    const call = state.calls.find(c => c.path === '/sis/graduation-conferral/confirm/');
    expect(call.data.reviews).toHaveLength(2);
    expect(call.csrf).toBe('fictional-test-token');
    expect(await page.evaluate(() => Object.keys(localStorage).filter(k => /graduation|credential/i.test(k)))).toEqual([]);
    expect(state.errors).toEqual([]);
});

test('stale group confirmation discards its proof and preserves the selection for a fresh review', async ({ page }) => {
    const state = await fixture(page, { stale: true });
    await open(page);
    await page.getByRole('button', { name: 'Group conferral queue', exact: true }).click();
    await page.getByLabel('Fictional Graduate 1 · S-FIX-1', { exact: true }).check();
    await page.getByLabel('Reason and supporting evidence', { exact: true }).fill('Fictional ceremony.');
    await page.getByRole('button', { name: 'Review selected conferrals', exact: true }).click();
    await page.getByRole('button', { name: 'Confer selected group', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('This review is no longer current');
    await expect(page.getByRole('button', { name: 'Confer selected group', exact: true })).toBeDisabled();
    expect(state.awarded).toBe(false);
    await page.getByRole('button', { name: 'Revise review', exact: true }).click();
    await expect(page.getByLabel('Reason and supporting evidence', { exact: true })).toHaveValue('Fictional ceremony.');
    await expect(page.getByLabel('Fictional Graduate 1 · S-FIX-1', { exact: true })).toBeChecked();
    expect(state.errors).toEqual([]);
});

test('portal owners read credentials and curated decisions without staff actions', async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await expect(page.locator('.campus-student-main')).toContainText('Bachelor of Arts <b>fictional</b>');
    await expect(page.getByRole('button', { name: 'Review eligibility', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Credential conferred', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});


test('credential correction and revocation show the selected award and preserve separate confirmations', async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    await open(page);
    await page.getByRole('button', { name: 'Correct title or honors', exact: true }).click();
    await page.getByLabel('Credential title', { exact: false }).fill('Bachelor of Arts in English');
    await page.getByLabel('Honors (optional)', { exact: true }).fill('With distinction');
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional verified wording correction.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('With distinction');
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Bachelor of Arts in English');
    await page.getByRole('button', { name: 'Revoke credential', exact: true }).click();
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional authorized revocation.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Bachelor of Arts in English');
    await expect(page.locator('#drawer-body')).toContainText('This does not reopen the pursuit');
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('No current credential');
    expect(state.calls.filter(c => c.path.endsWith('/graduation/confirm/')).map(c => c.data.action)).toEqual(['correct', 'revoke']);
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    const evaluationRead = page.waitForResponse(response => response.url().endsWith('/graduation/evaluation/'));
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    const originalEvaluation = await evaluationRead;
    expect(originalEvaluation.status()).toBe(200);
    expect(await originalEvaluation.json()).toMatchObject({
        student_id: student, pursuit_id: pursuit, channel: 'staff', version: 1, eligible: true,
        summary: { as_of_date: '2026-08-10', outcome: 'feasible', current_record_count: 1 },
    });
    await expect(page.getByRole('heading', { name: 'Recorded graduation evaluation', exact: true })).toBeVisible();
    await expect(page.locator('#drawer-body')).toContainText(`Credential title: ${proposal.title}`);
    expect(state.errors).toEqual([]);
});

test('revising eligibility preserves the draft and explicit confirmations', async ({ page }) => {
    const state = await fixture(page, { eligible: false });
    await open(page);
    await page.getByRole('button', { name: 'Review eligibility', exact: true }).click();
    await page.getByLabel('Credential title', { exact: false }).fill('Bachelor of Arts');
    await page.getByLabel('Graduation date', { exact: false }).fill('2026-08-10');
    await page.getByLabel('Graduation term', { exact: false }).selectOption(term);
    await page.getByLabel('I verified the institution’s other graduation requirements and release clearances.', { exact: true }).check();
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional retained review draft.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await page.getByRole('button', { name: 'Revise review', exact: true }).click();
    await expect(page.getByLabel('Credential title', { exact: false })).toHaveValue('Bachelor of Arts');
    await expect(page.getByLabel('Graduation term', { exact: false })).toHaveValue(term);
    await expect(page.getByLabel('I verified the institution’s other graduation requirements and release clearances.', { exact: true })).toBeChecked();
    await expect(page.getByLabel('Reason and supporting evidence', { exact: false })).toHaveValue('Fictional retained review draft.');
    expect(state.calls.filter(c => c.path.endsWith('/graduation/confirm/'))).toHaveLength(0);
    expect(state.errors).toEqual([]);
});


test('a changed group reason invalidates the pending review and retains the working draft', async ({ page }) => {
    const state = await fixture(page);
    let release;
    state.reviewGate = new Promise(resolve => { release = resolve; });
    await open(page);
    await page.getByRole('button', { name: 'Group conferral queue', exact: true }).click();
    await page.getByLabel('Fictional Graduate 1 · S-FIX-1', { exact: true }).check();
    const reason = page.getByLabel('Reason and supporting evidence', { exact: true });
    await reason.fill('Fictional reviewed evidence.');
    await page.getByRole('button', { name: 'Review selected conferrals', exact: true }).click();
    await expect.poll(() => state.calls.filter(c => c.path === '/sis/graduation-conferral/review/').length).toBe(1);
    await reason.fill('Fictional working revision while loading.');
    const returned = page.waitForResponse(r => r.url().endsWith('/graduation-conferral/review/')); release(); await returned;
    await page.waitForLoadState('networkidle');
    await expect(reason).toHaveValue('Fictional working revision while loading.');
    await expect(page.getByRole('button', { name: 'Confer selected group', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});


test('staff inspect a lazy original evaluation with keyboard focus and enlarged narrow-screen explanations', async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    await open(page);
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    expect(state.calls.filter(c => c.path.endsWith('/evaluation/'))).toHaveLength(0);
    const launch = page.getByRole('button', { name: 'View recorded evaluation', exact: true });
    await launch.focus();
    await launch.press('Enter');
    await expect(page.getByRole('heading', { name: 'Recorded graduation evaluation', exact: true })).toBeFocused();
    const result = page.getByRole('region', { name: 'Retained academic evaluation', exact: true });
    await expect(result).toContainText('Evaluation date: 2026-08-10. 1 academic records checked.');
    await expect(result).toContainText('Earned credits: required 3; observed 3. Satisfied.');
    await expect(result).toContainText('1 courses / 3 credits in the recorded placement.');
    await expect(page.locator('#drawer-body')).toContainText('clearances.: Confirmed');
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    await page.getByRole('button', { name: 'Close recorded evaluation', exact: true }).click();
    await expect(result).toHaveCount(0);
    await expect(launch).toBeFocused();
    expect(state.calls.find(c => c.path.endsWith('/evaluation/'))).toMatchObject({ data: { version: 1 }, csrf: 'fictional-test-token' });
    expect(state.calls.filter(c => /graduation\/(review|confirm)\//.test(c.path))).toHaveLength(0);
    expect(state.errors).toEqual([]);
});

test('owners read the retained evaluation separately from a current credential without staff clearance details', async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Retained academic evaluation', exact: true })).toContainText('original eligibility evidence');
    await expect(page.locator('.campus-student-main')).not.toContainText('clearances.: Confirmed');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    const scan = await new AxeBuilder({ page }).include('.campus-student-main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    expect(await page.locator('.campus-student-main').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(state.calls.filter(c => c.path.endsWith('/evaluation/'))[0].path).toMatch(/^\/portal\/api\//);
    expect(state.errors).toEqual([]);
});

for (const channel of ['staff', 'owner']) test(`${channel} denied evaluation clears private graduation context and focuses a local notice`, async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    state.evaluationStatus = channel === 'staff' ? 403 : 404;
    if (channel === 'staff') await open(page);
    else {
        await page.goto('/portal/student/progress/');
        await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    }
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    const notice = page.getByRole('alert').filter({ hasText: channel === 'staff' ? 'This graduation record is no longer available to you.' : 'Your pursuit choices and selected private details have been cleared.' });
    await expect(notice).toBeFocused();
    const scope = page.locator(channel === 'staff' ? '#drawer-body' : '.campus-student-main');
    await expect(scope).not.toContainText(proposal.title);
    await expect(page.getByRole('button', { name: 'View recorded evaluation', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('transient evaluation errors retry locally and closed requests cannot reintroduce original evidence', async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    state.evaluationStatus = 503;
    await open(page);
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'The recorded evaluation could not be loaded.' })).toBeFocused();
    await expect(page.locator('#drawer-body')).toContainText(proposal.title);
    state.evaluationStatus = null;
    let release;
    state.evaluationGate = new Promise(resolve => { release = resolve; });
    await page.getByRole('button', { name: 'Retry recorded evaluation', exact: true }).click();
    await expect.poll(() => state.calls.filter(c => c.path.endsWith('/evaluation/')).length).toBe(2);
    await page.getByRole('button', { name: 'Close recorded evaluation', exact: true }).click();
    const settled = page.waitForResponse(response => response.url().endsWith('/graduation/evaluation/'));
    release();
    await settled;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.getByRole('heading', { name: 'Recorded graduation evaluation', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Recorded graduation evaluation', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

test('a delayed denial after navigation does not clear the new student record', async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    let release;
    state.evaluationGate = new Promise(resolve => { release = resolve; });
    state.evaluationStatus = 403;
    await open(page);
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    await expect.poll(() => state.calls.filter(c => c.path.endsWith('/evaluation/')).length).toBe(1);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    const settled = page.waitForResponse(response => response.url().endsWith('/graduation/evaluation/'));
    release();
    await settled;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.getByRole('region', { name: 'Student programs', exact: true })).toBeVisible();
    await expect(page.getByText('This graduation record is no longer available to you.', { exact: false })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

for (const group of [false, true]) {
    async function ready(page) {
        const state = await fixture(page);
        await open(page);
        if (group) {
            await page.getByRole('button', { name: 'Group conferral queue', exact: true }).click();
            await page.getByLabel('Fictional Graduate 1 · S-FIX-1', { exact: true }).check();
        } else await page.getByRole('button', { name: 'Review conferral', exact: true }).click();
        await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional reviewed conferral.');
        await page.getByRole('button', { name: group ? 'Review selected conferrals' : 'Review decision', exact: true }).click();
        return state;
    }
    const label = group ? 'group' : 'individual';
    const accept = group ? 'Confer selected group' : 'Confirm decision';
    test(`${label} uncertain confirmation freezes revisions and retries its original operation`, async ({ page }) => {
        const state = await ready(page);
        state.confirmStatus = 503;
        await page.getByRole('button', { name: accept, exact: true }).click();
        await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
        await expect(page.getByRole('button', { name: 'Revise review', exact: true })).toBeDisabled();
        await page.setViewportSize({ width: 320, height: 900 });
        await accessible(page);
        state.confirmStatus = null;
        await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText(group ? 'No recorded eligible candidates' : proposal.title);
        const commands = state.calls.filter(c => c.path.endsWith('/confirm/'));
        expect(commands).toHaveLength(2);
        expect(commands[1].data).toEqual(commands[0].data);
        expect(state.errors).toEqual([]);
    });
    test(`${label} denied confirmation removes private summaries and reusable controls`, async ({ page }) => {
        const state = await ready(page);
        state.confirmStatus = 403;
        await page.getByRole('button', { name: accept, exact: true }).click();
        await expect(page.getByRole('alert').filter({ hasText: 'Private workflow details have been cleared' })).toBeFocused();
        await expect(page.locator('#drawer-body')).not.toContainText(proposal.title);
        await expect(page.getByRole('button', { name: accept, exact: true })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Revise review', exact: true })).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
    test(`${label} delayed confirmation cannot replace a newly opened student record`, async ({ page }) => {
        const state = await ready(page);
        let release;
        state.confirmGate = new Promise(resolve => { release = resolve; });
        state.confirmStatus = 403;
        await page.getByRole('button', { name: accept, exact: true }).click();
        await expect.poll(() => state.calls.filter(c => c.path.endsWith('/confirm/')).length).toBe(1);
        await page.locator('#drawer-body').evaluate(root => root.replaceChildren());
        await page.locator('#record-drawer').evaluate(root => bootstrap.Offcanvas.getInstance(root).hide());
        await page.getByRole('button', { name: 'Fictional Learner', exact: true }).click();
        await recordAction(page, 'Graduation & credentials');
        const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/confirm/'));
        release();
        await response;
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await expect(page.locator('#drawer-body')).toContainText('Eligible for conferral');
        await expect(page.getByText('Private workflow details have been cleared', { exact: false })).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}
